<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('veterinarian_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['veterinarian_id', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex(['veterinarian_id', 'scheduled_at']);
            $table->dropConstrainedForeignId('veterinarian_id');
        });
    }
};
