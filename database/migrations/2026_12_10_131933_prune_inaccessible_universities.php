<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $slugs = [
        'uet',
        'punjab-university',
        'comsats',
        'air-university',
        'bahria-university',
        'ucp',
    ];

    public function up(): void
    {
        DB::table('universities')->whereIn('slug', $this->slugs)->delete();
    }

    public function down(): void
    {
        // Intentionally empty — pruned universities are re-seeded only via UniversitySeeder if restored.
    }
};
