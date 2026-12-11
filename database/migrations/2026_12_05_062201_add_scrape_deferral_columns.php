<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scrape_batches', function (Blueprint $table) {
            $table->timestamp('deadline_at')->nullable()->after('started_at');
        });

        Schema::table('scrape_batch_items', function (Blueprint $table) {
            $table->timestamp('deferred_until')->nullable()->after('finished_at');
        });
    }

    public function down(): void
    {
        Schema::table('scrape_batch_items', function (Blueprint $table) {
            $table->dropColumn('deferred_until');
        });

        Schema::table('scrape_batches', function (Blueprint $table) {
            $table->dropColumn('deadline_at');
        });
    }
};
