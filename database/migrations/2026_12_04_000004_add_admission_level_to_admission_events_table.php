<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admission_events', function (Blueprint $table) {
            $table->string('admission_level', 32)->nullable()->after('event_type');
        });
    }

    public function down(): void
    {
        Schema::table('admission_events', function (Blueprint $table) {
            $table->dropColumn('admission_level');
        });
    }
};
