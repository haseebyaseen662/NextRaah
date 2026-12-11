<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scrape_batches', function (Blueprint $table) {
            $table->id();
            $table->string('status', 32)->default('running');
            $table->string('trigger', 32)->default('scheduled');
            $table->unsignedInteger('total_items')->default(0);
            $table->unsignedInteger('succeeded_items')->default(0);
            $table->unsignedInteger('failed_items')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('scrape_batch_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scrape_batch_id')->constrained('scrape_batches')->cascadeOnDelete();
            $table->foreignId('university_id')->constrained()->cascadeOnDelete();
            $table->string('status', 32)->default('pending');
            $table->text('error')->nullable();
            $table->json('pages_json')->nullable();
            $table->unsignedInteger('events_created')->default(0);
            $table->string('artifact_path')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['scrape_batch_id', 'university_id']);
        });

        Schema::table('universities', function (Blueprint $table) {
            $table->string('last_scrape_status', 32)->nullable()->after('last_checked_at');
            $table->text('last_scrape_error')->nullable()->after('last_scrape_status');
            $table->unsignedInteger('consecutive_scrape_failures')->default(0)->after('last_scrape_error');
            $table->timestamp('last_scrape_succeeded_at')->nullable()->after('consecutive_scrape_failures');
        });
    }

    public function down(): void
    {
        Schema::table('universities', function (Blueprint $table) {
            $table->dropColumn([
                'last_scrape_status',
                'last_scrape_error',
                'consecutive_scrape_failures',
                'last_scrape_succeeded_at',
            ]);
        });

        Schema::dropIfExists('scrape_batch_items');
        Schema::dropIfExists('scrape_batches');
    }
};
