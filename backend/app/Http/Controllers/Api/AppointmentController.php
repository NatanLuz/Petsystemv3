<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAppointmentRequest;
use App\Http\Requests\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\Pet;
use App\Models\User;
use App\Models\AuditEvent;
use Illuminate\Http\Request;
use App\Models\Service;
use App\Http\Requests\AppointmentOverlap;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'veterinarian_id' => ['sometimes', 'integer', 'min:1'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $query = Appointment::with(['pet.client', 'service', 'veterinarian'])
            ->when(isset($filters['veterinarian_id']), fn ($q) => $q->where('veterinarian_id', $filters['veterinarian_id']))
            ->when(isset($filters['date']), fn ($q) => $q->whereDate('scheduled_at', $filters['date']))
            ->orderBy('scheduled_at')->orderBy('id');
        if (filled($filters['q'] ?? null)) {
            $term = trim($filters['q']);
            $like = '%'.$term.'%';
            $labels = ['scheduled' => 'Agendado', 'confirmed' => 'Confirmado', 'in_progress' => 'Em atendimento',
                'completed' => 'Concluído', 'cancelled' => 'Cancelado', 'no_show' => 'Faltou'];
            $statuses = array_keys(array_filter($labels, fn ($label) => mb_stripos($label, $term) !== false));
            $dateTerm = preg_replace('~^(\d{2})/(\d{2})/(\d{4})~', '$3-$2-$1', $term);
            $query->where(function ($q) use ($like, $statuses, $dateTerm) {
                $q->where('status', 'like', $like)->orWhereIn('status', $statuses)->orWhere('scheduled_at', 'like', '%'.$dateTerm.'%')
                    ->orWhereHas('pet', fn ($p) => $p->where('name', 'like', $like)->orWhere('public_code', 'like', $like))
                    ->orWhereHas('pet.client', fn ($c) => $c->where('name', 'like', $like))
                    ->orWhereHas('service', fn ($s) => $s->where('name', 'like', $like))
                    ->orWhereHas('veterinarian', fn ($v) => $v->where('name', 'like', $like));
            });
        }
        $serialize = fn (Appointment $item) => $this->serializeAppointment($item);
        if (isset($filters['page']) || isset($filters['per_page'])) {
            return response()->json($query->paginate($filters['per_page'] ?? 15)->through($serialize));
        }
        return response()->json($query->get()->map($serialize));
    }

    public function store(StoreAppointmentRequest $request)
    {
        $validated = $request->validated();
        $appointment = DB::transaction(function () use ($validated): Appointment {
            $this->lockPets([(int) $validated['pet_id']]);
            $this->lockVeterinarian($validated['veterinarian_id'] ?? null);
            $service = Service::lockForUpdate()->findOrFail($validated['service_id']);
            if (! $service->active) {
                throw ValidationException::withMessages(['service_id' => 'O serviço selecionado está inativo.']);
            }
            if (AppointmentOverlap::exists((int) $validated['pet_id'], (string) $validated['scheduled_at'], (int) $service->duration_minutes, null, $validated['veterinarian_id'] ?? null)) {
                throw ValidationException::withMessages(['scheduled_at' => 'O pet ou o veterinário já possui um agendamento nesse período. Escolha outro horário.']);
            }
            $record = Appointment::create(array_merge($validated, [
                'price' => $service->price,
                'duration_minutes' => $service->duration_minutes,
                'status' => $validated['status'] ?? Appointment::STATUS_SCHEDULED,
            ]));
            AuditEvent::record('appointment.created', $record);
            return $record;
        }, 3);

        $appointment->load(['pet.client', 'service', 'veterinarian']);

        return response()->json($this->serializeAppointment($appointment), 201);
    }

    public function show(Appointment $appointment)
    {
        $appointment->load(['pet.client', 'service', 'veterinarian']);

        return response()->json($this->serializeAppointment($appointment));
    }

    public function update(UpdateAppointmentRequest $request, Appointment $appointment)
    {
        $validated = $request->validated();

        DB::transaction(function () use ($appointment, $validated): void {
            $lockedAppointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            if (in_array($lockedAppointment->status, [Appointment::STATUS_IN_PROGRESS, Appointment::STATUS_COMPLETED], true)) {
                throw ValidationException::withMessages(['status' => 'O atendimento já começou. Altere o registro de atendimento.']);
            }
            if (isset($validated['service_id']) && (int) $validated['service_id'] !== (int) $lockedAppointment->service_id) {
                $service = Service::lockForUpdate()->findOrFail($validated['service_id']);
                if (! $service->active) {
                    throw ValidationException::withMessages(['service_id' => 'O serviço selecionado está inativo.']);
                }
                $validated['price'] = $service->price;
                $validated['duration_minutes'] = $service->duration_minutes;
            }
            $vet = array_key_exists('veterinarian_id', $validated) ? $validated['veterinarian_id'] : $lockedAppointment->veterinarian_id;
            $petId = (int) ($validated['pet_id'] ?? $lockedAppointment->pet_id);
            $this->lockPets([(int) $lockedAppointment->pet_id, $petId]);
            $this->lockVeterinarian($vet, $vet !== null && (int) $vet === (int) $lockedAppointment->veterinarian_id);
            $scheduledAt = (string) ($validated['scheduled_at'] ?? $lockedAppointment->getRawOriginal('scheduled_at'));
            $duration = (int) ($validated['duration_minutes'] ?? $lockedAppointment->duration_minutes);
            $status = (string) ($validated['status'] ?? $lockedAppointment->status);

            if (! UpdateAppointmentRequest::isAllowedTransition($lockedAppointment->status, $status)) {
                throw ValidationException::withMessages(['status' => 'A transição de status solicitada não é permitida.']);
            }

            if (in_array($status, [Appointment::STATUS_SCHEDULED, Appointment::STATUS_CONFIRMED], true)
                && AppointmentOverlap::exists($petId, $scheduledAt, $duration, (int) $lockedAppointment->id, $vet)) {
                throw ValidationException::withMessages([
                    'scheduled_at' => 'O pet ou o veterinário já possui um agendamento nesse período. Escolha outro horário.',
                ]);
            }

            $lockedAppointment->update($validated);
            AuditEvent::record('appointment.updated', $lockedAppointment);
        }, 3);
        $appointment->refresh();
        $appointment->load(['pet.client', 'service', 'veterinarian']);

        return response()->json($this->serializeAppointment($appointment));
    }

    public function destroy(Appointment $appointment)
    {
        DB::transaction(function () use ($appointment) {
            $record = Appointment::lockForUpdate()->findOrFail($appointment->id);
            abort_if(\App\Models\Attendance::where('appointment_id', $record->id)->exists(), 409, 'Este agendamento possui atendimento.');
            $record->delete();
            AuditEvent::record('appointment.deleted', $record);
        });

        return response()->noContent();
    }

    /**
     * Keep scheduled_at as the clinic's timezone-free operational wall time.
     * Other model timestamps retain Laravel's standard UTC JSON serialization.
     *
     * @return array<string, mixed>
     */
    private function serializeAppointment(Appointment $appointment): array
    {
        $data = $appointment->toArray();
        $data['scheduled_at'] = $appointment->getRawOriginal('scheduled_at');

        return $data;
    }

    private function lockVeterinarian(?int $id, bool $existing = false): void
    {
        if ($id === null) return;
        $vet = User::lockForUpdate()->find($id);
        if (! $vet || (! $existing && (! $vet->active || $vet->role !== User::ROLE_VETERINARIAN))) {
            throw ValidationException::withMessages(['veterinarian_id' => 'Selecione um veterinário ativo.']);
        }
    }

    /** @param array<int> $petIds */
    private function lockPets(array $petIds): void
    {
        Pet::query()
            ->whereIn('id', array_values(array_unique($petIds)))
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
    }
}
