<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AuditEvent
{
    public static function record(string $event, Model $subject): void
    {
        DB::table('audit_events')->insert([
            'actor_id' => auth()->id(),
            'event' => $event,
            'subject_type' => $subject->getTable(),
            'subject_id' => $subject->getKey(),
            'created_at' => now(),
        ]);
    }
}
