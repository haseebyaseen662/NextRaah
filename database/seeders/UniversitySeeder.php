<?php

namespace Database\Seeders;

use App\Enums\UniversitySector;
use App\Enums\UniversityTier;
use App\Models\University;
use Illuminate\Database\Seeder;

class UniversitySeeder extends Seeder
{
    public function run(): void
    {
        // Older seeds used campus-in-the-name slugs. Remap once so the
        // university stays the entity and campuses hang off it.
        University::query()->where('slug', 'uet-lahore')->update([
            'slug' => 'uet',
            'name' => 'UET',
            'city' => 'Lahore',
        ]);
        University::query()->where('slug', 'iba-karachi')->update([
            'slug' => 'iba',
            'name' => 'IBA',
            'city' => 'Karachi',
        ]);

        // V1 scrapes only public, structured date/schedule pages.
        // See docs/scrape-v1.md and docs/coverage-v1.md.
        $activeSlugs = [
            'nust',
            'lums',
            'fast-nuces',
            'pieas',
            'giki',
            'iba',
        ];

        $universities = [
            [
                'name' => 'NUST',
                'slug' => 'nust',
                'tier' => UniversityTier::One,
                'city' => 'Islamabad',
                'sector' => UniversitySector::Public,
                'test_name' => 'NET',
                'official_url' => 'https://nust.edu.pk/admissions/undergraduates/dates-to-remember/',
                'campuses' => [
                    ['name' => 'H-12 Main Campus', 'city' => 'Islamabad'],
                    ['name' => 'College of EME', 'city' => 'Rawalpindi'],
                    ['name' => 'PNEC', 'city' => 'Karachi'],
                    ['name' => 'MCS', 'city' => 'Rawalpindi'],
                ],
            ],
            [
                'name' => 'LUMS',
                'slug' => 'lums',
                'tier' => UniversityTier::One,
                'city' => 'Lahore',
                'sector' => UniversitySector::Private,
                // UG admissions accept LCAT, and also SAT / ACT in place of LCAT.
                'test_name' => 'LCAT · SAT · ACT',
                // Structured UG + graduate critical-dates calendar (not the admissions hub).
                'official_url' => 'https://admission.lums.edu.pk/critical-dates-all-programmes',
                'campuses' => [
                    ['name' => 'DHA Campus', 'city' => 'Lahore'],
                ],
            ],
            [
                'name' => 'FAST-NUCES',
                'slug' => 'fast-nuces',
                'tier' => UniversityTier::One,
                'city' => 'Islamabad',
                'sector' => UniversitySector::Private,
                'test_name' => 'FAST-NUCES Entry Test',
                'official_url' => 'https://www.nu.edu.pk/Admissions/Schedule',
                'campuses' => [
                    ['name' => 'Islamabad Campus', 'city' => 'Islamabad'],
                    ['name' => 'Lahore Campus', 'city' => 'Lahore'],
                    ['name' => 'Karachi Campus', 'city' => 'Karachi'],
                    ['name' => 'Peshawar Campus', 'city' => 'Peshawar'],
                    ['name' => 'Faisalabad Campus', 'city' => 'Faisalabad'],
                    ['name' => 'Multan Campus', 'city' => 'Multan'],
                    ['name' => 'CFD Campus', 'city' => 'Chiniot'],
                ],
            ],
            [
                'name' => 'IBA',
                'slug' => 'iba',
                'tier' => UniversityTier::One,
                'city' => 'Karachi',
                'sector' => UniversitySector::Public,
                'test_name' => 'IBA Aptitude Test',
                // Season schedule page (retarget when Fall 2027+ schedule is published).
                'official_url' => 'https://admissions.iba.edu.pk/admission-schedule-fall2026.php',
                'campuses' => [
                    ['name' => 'Main Campus', 'city' => 'Karachi'],
                    ['name' => 'City Campus', 'city' => 'Karachi'],
                ],
            ],
            [
                'name' => 'GIKI',
                'slug' => 'giki',
                'tier' => UniversityTier::One,
                'city' => 'Topi',
                'sector' => UniversitySector::Private,
                'test_name' => 'GIKI Entry Test',
                // UG important-dates table; MS/PhD live on admissions-graduate/how-to-apply.
                'official_url' => 'https://giki.edu.pk/admissions/admissions-undergraduates/',
                'campuses' => [
                    ['name' => 'Topi Campus', 'city' => 'Topi'],
                ],
            ],
            [
                'name' => 'PIEAS',
                'slug' => 'pieas',
                'tier' => UniversityTier::One,
                'city' => 'Islamabad',
                'sector' => UniversitySector::Public,
                'test_name' => 'PIEAS Admission Test',
                'official_url' => 'https://admissions.pieas.edu.pk/Admissions/schedule.html',
                'campuses' => [
                    ['name' => 'Nilore Campus', 'city' => 'Islamabad'],
                ],
            ],
        ];

        $keepSlugs = array_column($universities, 'slug');

        University::query()->whereNotIn('slug', $keepSlugs)->delete();

        foreach ($universities as $university) {
            $campuses = $university['campuses'];
            unset($university['campuses']);

            $model = University::query()->updateOrCreate(
                ['slug' => $university['slug']],
                [
                    ...$university,
                    'is_active' => in_array($university['slug'], $activeSlugs, true),
                ],
            );

            $model->campuses()->delete();
            $model->campuses()->createMany($campuses);
        }
    }
}
