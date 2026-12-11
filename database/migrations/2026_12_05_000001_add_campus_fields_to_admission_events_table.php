<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admission_events', function (Blueprint $table) {
            $table->string('campus_city')->nullable()->after('admission_level');
            $table->string('campus_name')->nullable()->after('campus_city');
        });
    }

    public function down(): void
    {
        Schema::table('admission_events', function (Blueprint $table) {
            $table->dropColumn(['campus_city', 'campus_name']);
        });
    }
};
