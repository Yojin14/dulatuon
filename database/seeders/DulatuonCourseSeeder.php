<?php

namespace Database\Seeders;

use App\Support\CourseSnapshot;
use Illuminate\Database\Seeder;

/**
 * Builds the "Dulatuon 1" course from database/seeders/courses/dulatuon-1, saved there
 * with `php artisan course:export dula101`. Skips the course if its code already exists.
 */
class DulatuonCourseSeeder extends Seeder
{
    public function run(): void
    {
        $directory = database_path('seeders/courses/dulatuon-1');
        $snapshot = CourseSnapshot::load($directory);
        $course = CourseSnapshot::import($snapshot, $directory);

        $title = $snapshot['course']['title'];
        $this->command?->info($course === null
            ? "\"{$title}\" already exists (code {$snapshot['course']['course_code']}), so it was skipped."
            : "Seeded \"{$title}\": ".$course->modules()->count().' modules, '.count($snapshot['files']).' files.');
    }
}
