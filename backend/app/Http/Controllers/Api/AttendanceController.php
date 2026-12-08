<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAttendanceRequest;
use App\Http\Requests\UpdateAttendanceRequest;
use App\Models\Appointment;
use App\Models\AuditEvent;
use App\Models\Attendance;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceController extends Controller
{
    public function index()
    {
        $attendances = Attendance::with(['appointment', 'client', 'pet', 'services', 'responsibleVeterinarian'])
            ->latest('started_at')->get();

        return response()->json($attendances->map(fn (Attendance $attendance) => $this->serializeAttendance($attendance)));
    }

    public function store(StoreAttendanceRequest $request)
    {
        $data = $request->validated();

        $attendance = DB::transaction(function () use ($data, $request): Attendance {
            $appointment = isset($data['appointment_id'])
                ? Appointment::with('pet')->lockForUpdate()->findOrFail($data['appointment_id'])
                : null;
            if ($appointment && Attendance::where('appointment_id', $appointment->id)->exists()) {
                throw ValidationException::withMessages(['appointment_id' => 'Este agendamento já possui um atendimento iniciado.']);
            }
            if ($appointment && $appointment->status !== Appointment::STATUS_CONFIRMED) {
                throw ValidationException::withMessages(['appointment_id' => 'Confirme o agendamento antes de iniciar o atendimento.']);
            }
            $serviceIds = $appointment ? [$appointment->service_id] : array_values(array_unique($data['service_ids']));
            $services = Service::whereIn('id', $serviceIds)->get()->keyBy('id');
            $amount = $appointment?->price ?? $services->sum(fn (Service $service) => (float) $service->price);
            $veterinarianId = $request->user()->role === User::ROLE_VETERINARIAN ? $request->user()->id : null;

            if ($veterinarianId && $appointment?->veterinarian_id && (int) $appointment->veterinarian_id !== $veterinarianId) {
                abort(409, 'O agendamento pertence a outro veterinário.');
            }

            $attendance = Attendance::create([
                'appointment_id' => $appointment?->id,
                'client_id' => $appointment?->pet->client_id ?? $data['client_id'],
                'pet_id' => $appointment?->pet_id ?? $data['pet_id'],
                'responsible_veterinarian_id' => $veterinarianId,
                'status' => Attendance::STATUS_IN_PROGRESS,
                'amount_charged' => $data['amount_charged'] ?? $amount,
                'payment_method' => $data['payment_method'] ?? null,
                'notes' => $data['notes'] ?? null,
                'evolution' => $data['evolution'] ?? null,
                'started_at' => now(),
            ]);

            $sync = [];
            foreach ($services as $service) {
                $sync[$service->id] = ['price' => $appointment?->price ?? $service->price, 'duration_minutes' => $appointment?->duration_minutes ?? $service->duration_minutes];
            }
            $attendance->services()->sync($sync);

            if ($appointment) {
                $appointment->update(['status' => Appointment::STATUS_IN_PROGRESS]);
            }

            AuditEvent::record('attendance.started', $attendance);
            return $attendance;
        });

        $attendance->load(['appointment', 'client', 'pet', 'services', 'responsibleVeterinarian']);

        return response()->json($this->serializeAttendance($attendance), 201);
    }

    public function show(Attendance $attendance)
    {
        $attendance->load(['appointment', 'client', 'pet', 'services', 'responsibleVeterinarian']);

        return response()->json($this->serializeAttendance($attendance));
    }

    public function update(UpdateAttendanceRequest $request, Attendance $attendance)
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $attendance, $request): void {
            $record = Attendance::lockForUpdate()->findOrFail($attendance->id);
            $actor = $request->user();
            $completed = $record->status === Attendance::STATUS_COMPLETED;
            if ($actor->role === User::ROLE_RECEPTIONIST && ! $completed) {
                throw ValidationException::withMessages(['payment_method' => 'Conclua o atendimento antes de registrar o pagamento.']);
            }
            if ($completed && array_diff(array_keys($data), ['amount_charged', 'payment_method'])) {
                throw ValidationException::withMessages(['status' => 'O registro clínico já foi concluído.']);
            }
            if ($actor->role === User::ROLE_VETERINARIAN) {
                $this->assignVeterinarian($record, $actor);
            }
            if (isset($data['service_ids'])) {
                $keep = $record->services()->allRelatedIds()->map(fn ($id) => (int) $id)->all();
                $requested = array_unique(array_map('intval', $data['service_ids']));
                $record->services()->detach(array_diff($keep, $requested));
                $newIds = array_diff($requested, $keep);
                $services = Service::whereIn('id', $newIds)->lockForUpdate()->get();
                foreach ($services as $service) {
                    if (! $service->active) {
                        throw ValidationException::withMessages(['service_ids' => 'Selecione apenas novos serviços ativos.']);
                    }
                    $record->services()->attach($service->id, ['price' => $service->price, 'duration_minutes' => $service->duration_minutes]);
                }
                unset($data['service_ids']);
            }
            if (($data['status'] ?? null) === Attendance::STATUS_COMPLETED) {
                if ($actor->role === User::ROLE_VETERINARIAN && blank(array_key_exists('evolution', $data) ? $data['evolution'] : $record->evolution)) {
                    throw ValidationException::withMessages(['evolution' => 'Registre a evolução antes de concluir.']);
                }
                $data['completed_at'] = now();
                $record->appointment()->update(['status' => Appointment::STATUS_COMPLETED]);
            }
            $record->fill($data)->save();
            $event = isset($data['completed_at']) ? 'attendance.completed' : 'attendance.updated';
            if ($completed) $event = 'attendance.billing_updated';
            AuditEvent::record($event, $record);
        }, 3);

        $attendance->refresh()->load(['appointment', 'client', 'pet', 'services', 'responsibleVeterinarian']);

        return response()->json($this->serializeAttendance($attendance));
    }

    public function claim(Attendance $attendance)
    {
        $actor = request()->user();
        abort_unless($actor->role === User::ROLE_VETERINARIAN, 403);
        DB::transaction(function () use ($attendance, $actor) {
            $record = Attendance::lockForUpdate()->findOrFail($attendance->id);
            abort_unless($record->status === Attendance::STATUS_IN_PROGRESS, 409, 'Atendimento concluído.');
            $this->assignVeterinarian($record, $actor);
            $record->save();
        }, 3);
        return $this->show($attendance->refresh());
    }

    private function assignVeterinarian(Attendance $record, User $actor): void
    {
        $assigned = $record->responsible_veterinarian_id ?? $record->appointment?->veterinarian_id;
        abort_if($assigned && (int) $assigned !== $actor->id, 409, 'O atendimento pertence a outro veterinário.');
        if (! $record->responsible_veterinarian_id) {
            $record->responsible_veterinarian_id = $actor->id;
            AuditEvent::record('attendance.claimed', $record);
        }
    }

    public function destroy(Attendance $attendance)
    {
        return response()->json([
            'message' => 'Atendimentos são registros permanentes e não podem ser excluídos.',
        ], 409);
    }

    /** @return array<string, mixed> */
    private function serializeAttendance(Attendance $attendance): array
    {
        $data = $attendance->toArray();
        return $data;
    }
}
