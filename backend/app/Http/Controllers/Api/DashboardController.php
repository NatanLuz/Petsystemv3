<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Pet;
use Carbon\CarbonImmutable;

class DashboardController extends Controller
{
    public function overview()
    {
        $today = CarbonImmutable::now('America/Sao_Paulo')->toDateString();
        return response()->json([
            'clients' => Client::count(),
            'pets' => Pet::count(),
            'appointments_today' => Appointment::whereDate('scheduled_at', $today)
                ->whereIn('status', [Appointment::STATUS_SCHEDULED, Appointment::STATUS_CONFIRMED])->count(),
            'date' => $today,
        ]);
    }

    public function metrics()
    {
        $timeZone = 'America/Sao_Paulo';
        $now = CarbonImmutable::now($timeZone);
        $start = $now->startOfMonth();
        $revenue = Attendance::query()
            ->where('status', Attendance::STATUS_COMPLETED)
            ->whereNotNull('completed_at')
            ->where('completed_at', '>=', $start->utc()->format('Y-m-d H:i:s'))
            ->where('completed_at', '<=', $now->utc()->format('Y-m-d H:i:s'))
            ->sum('amount_charged');

        return response()->json([
            'revenue' => number_format((float) $revenue, 2, '.', ''),
            'currency' => 'BRL',
            'time_zone' => $timeZone,
            'period' => [
                'from' => $start->toDateString(),
                'through' => $now->toDateString(),
            ],
        ]);
    }
}
