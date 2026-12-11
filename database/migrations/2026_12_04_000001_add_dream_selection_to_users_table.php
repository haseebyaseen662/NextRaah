<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('dream_selection_locked_at')->nullable()->after('remember_token');
            $table->boolean('email_alerts_enabled')->default(true)->after('dream_selection_locked_at');
        });

        Schema::create('user_dream_university', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('university_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'university_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_dream_university');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['dream_selection_locked_at', 'email_alerts_enabled']);
        });
    }
};
