<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Support\CourseSnapshot;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ExportCourseSnapshot extends Command
{
    /**
     * @var string
     */
    protected $signature = 'course:export
        {course : The course ID or course code}
        {--name= : Folder name under database/seeders/courses (default: the course title, e.g. dulatuon-1)}';

    /**
     * @var string
     */
    protected $description = 'Save a course and its uploaded files to database/seeders/courses, so a seeder can build it on another machine';

    public function handle(): int
    {
        $key = $this->argument('course');
        $course = Course::query()
            ->where('course_code', $key)
            ->when(ctype_digit((string) $key), fn ($query) => $query->orWhere('id', (int) $key))
            ->first();

        if ($course === null) {
            $this->error("No course with ID or code \"{$key}\".");

            return self::FAILURE;
        }

        $name = Str::slug($this->option('name') ?: $course->title);
        $directory = database_path('seeders/courses/'.$name);
        $summary = CourseSnapshot::export($course, $directory);

        $this->info("Saved \"{$course->title}\" to database/seeders/courses/{$name}: {$summary['modules']} modules, {$summary['lessons']} lessons, {$summary['files']} files.");
        foreach ($summary['missing'] as $path) {
            $this->warn("Not found, so not saved: storage/app/public/{$path}");
        }

        return self::SUCCESS;
    }
}
