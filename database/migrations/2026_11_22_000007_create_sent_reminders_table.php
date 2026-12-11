<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sent_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscriber_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_event_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('lead_days');
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->unique(['subscriber_id', 'admission_event_id', 'lead_days'], 'sent_reminders_unique_delivery');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sent_reminders');
    }
};
