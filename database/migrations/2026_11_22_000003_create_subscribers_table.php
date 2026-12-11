<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('device_token')->unique();
            $table->string('platform');
            $table->json('university_ids')->nullable();
            $table->json('cities')->nullable();
            $table->json('tiers')->nullable();
            $table->json('dream_university_ids')->nullable();
            $table->json('reminder_lead_days')->nullable()->default('[7,2,1]');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscribers');
    }
};
