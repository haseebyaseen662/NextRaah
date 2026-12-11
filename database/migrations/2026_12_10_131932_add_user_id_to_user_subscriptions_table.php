<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->foreignId('user_id')
                ->nullable()
                ->after('id')
                ->constrained()
                ->cascadeOnDelete();
            $table->unique('user_id');
        });

        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->dropForeign(['subscriber_id']);
        });

        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE user_subscriptions MODIFY subscriber_id BIGINT UNSIGNED NULL');
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE user_subscriptions ALTER COLUMN subscriber_id DROP NOT NULL');
        } else {
            // SQLite and others: rebuild is handled via schema recreate in tests when needed.
            Schema::table('user_subscriptions', function (Blueprint $table) {
                $table->unsignedBigInteger('subscriber_id')->nullable()->change();
            });
        }

        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->foreign('subscriber_id')
                ->references('id')
                ->on('subscribers')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id']);
            $table->dropColumn('user_id');
            $table->dropForeign(['subscriber_id']);
        });

        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE user_subscriptions MODIFY subscriber_id BIGINT UNSIGNED NOT NULL');
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE user_subscriptions ALTER COLUMN subscriber_id SET NOT NULL');
        } else {
            Schema::table('user_subscriptions', function (Blueprint $table) {
                $table->unsignedBigInteger('subscriber_id')->nullable(false)->change();
            });
        }

        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->foreign('subscriber_id')
                ->references('id')
                ->on('subscribers')
                ->cascadeOnDelete();
        });
    }
};
