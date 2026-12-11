<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('education_stream')->nullable()->after('email_alerts_enabled');
            $table->string('interest_track')->nullable()->after('education_stream');
            $table->json('preferred_test_names')->nullable()->after('interest_track');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['education_stream', 'interest_track', 'preferred_test_names']);
        });
    }
};
