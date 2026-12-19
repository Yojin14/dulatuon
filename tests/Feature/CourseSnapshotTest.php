<?php

namespace Tests\Feature;

use App\Enums\QuestionType;
use App\Enums\QuizRole;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseContentItem;
use App\Models\CourseGame;
use App\Models\CourseLessonGroup;
use App\Models\CourseMeeting;
use App\Models\CourseModule;
use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\User;
use App\Support\CourseSnapshot;
use App\Support\QuizQuestions;
use Database\Seeders\DulatuonCourseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CourseSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->directory = storage_path('framework/testing/course-snapshot');
        File::deleteDirectory($this->directory);

        $this->course = $this->makeCourse();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    /**
     * A course with one of everything: a lesson group, a PDF and a flipbook with an
     * uploaded image, a quiz, an assignment, a game, a meeting, a Pre-Test, a stray quiz
     * outside any lesson, and an enrolled student.
     */
    private function makeCourse(): Course
    {
        Storage::disk('public')->put('course-thumbnails/cover.png', 'cover');
        Storage::disk('public')->put('course-content/pdf/topic-1.pdf', 'pdf');
        Storage::disk('public')->put('flipbook-images/plates.png', 'image');

        $teacher = User::factory()->create(['role' => 'teacher', 'name' => 'Demo Teacher', 'email' => 'teacher@dulatuon.test']);
        $course = Course::factory()->create([
            'course_code' => 'dula101',
            'title' => 'Dulatuon 1',
            'thumbnail' => '/storage/course-thumbnails/cover.png',
        ]);
        $course->teachers()->attach($teacher);

        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Module 1', 'sort_order' => 0, 'difficulty' => 'easy']);
        $group = CourseLessonGroup::create(['module_id' => $module->id, 'title' => 'Week 1', 'sort_order' => 0]);
        $lesson = CourseSession::create(['module_id' => $module->id, 'lesson_group_id' => $group->id, 'title' => 'Lesson 1', 'sort_order' => 1]);
        CourseSession::create(['module_id' => $module->id, 'title' => 'Lesson 2', 'sort_order' => 2]);

        CourseContentItem::create([
            'session_id' => $lesson->id, 'type' => 'pdf', 'title' => 'Topic 1', 'filename' => 'topic-1.pdf',
            'file_path' => 'course-content/pdf/topic-1.pdf', 'file_size' => 3, 'sort_order' => 0,
        ]);
        CourseContentItem::create([
            'session_id' => $lesson->id, 'type' => 'flipbook', 'title' => 'Plates', 'sort_order' => 1,
            'pages' => [['title' => 'Plates', 'body' => '<img src="/storage/flipbook-images/plates.png">']],
        ]);

        $drill = Quiz::create([
            'title' => 'Drill 1 (20 pts)', 'description' => 'Read carefully.', 'course_id' => $course->id,
            'session_id' => $lesson->id, 'teacher_id' => $teacher->id, 'status' => 'draft', 'sort_order' => 2,
        ]);
        QuizQuestions::replace($drill, [
            ['type' => 'multiple_choice', 'question' => 'Fastest wave?', 'options' => ['S wave', 'P wave'], 'correctIndex' => 1, 'pointsEach' => 4],
            [
                'type' => 'fill_blank', 'question' => 'Fill in the blanks.',
                'passage' => 'The largest is the ___ and the rest are ___.',
                'wordBank' => ['Aftershocks', 'Mainshock'],
                'blankAnswers' => [['Mainshock'], ['Aftershocks']],
                'pointsEach' => 2,
            ],
        ]);

        Assignment::create([
            'title' => 'Mission 1 Reflection Board', 'description' => 'Did you enjoy the game?', 'course_id' => $course->id,
            'session_id' => $lesson->id, 'teacher_id' => $teacher->id, 'assignment_type' => 'submission',
            'points' => 100, 'due_date' => '2026-12-31 00:00:00', 'status' => 'draft', 'sort_order' => 4,
        ]);
        CourseGame::create([
            'session_id' => $lesson->id, 'title' => 'Game 1: Fault Lab', 'game_type' => 'fault_lab', 'points' => 100,
            'lives' => 3, 'difficulty' => 'easy', 'config' => ['items' => [['prompt' => 'Q', 'answer' => 'A', 'distractors' => ['B']]]],
            'sort_order' => 3,
        ]);
        CourseMeeting::create([
            'session_id' => $lesson->id, 'title' => 'Live class', 'meet_link' => 'https://meet.google.com/abc-defg-hij',
            'scheduled_at' => '2026-12-20 01:00:00', 'timezone' => 'Asia/Manila', 'duration_minutes' => 60, 'sort_order' => 5,
        ]);

        $pretest = Quiz::create([
            'title' => 'Pre-Test', 'course_id' => $course->id, 'teacher_id' => $teacher->id,
            'status' => 'published', 'role' => QuizRole::Pretest, 'attempts_allowed' => 1,
        ]);
        QuizQuestions::replace($pretest, [['type' => 'true_false', 'question' => 'Lava is hot.', 'correctIndex' => 0]]);
        Quiz::create(['title' => 'quiz1', 'course_id' => $course->id, 'teacher_id' => $teacher->id, 'status' => 'draft']);

        Enrollment::create(['user_id' => User::factory()->create(['role' => 'student'])->id, 'course_id' => $course->id, 'status' => 'active']);

        return $course;
    }

    public function test_export_saves_the_content_and_its_files(): void
    {
        $summary = CourseSnapshot::export($this->course, $this->directory);

        $this->assertSame(['modules' => 1, 'lessons' => 2, 'files' => 3, 'missing' => []], $summary);
        foreach (['course-thumbnails/cover.png', 'course-content/pdf/topic-1.pdf', 'flipbook-images/plates.png'] as $path) {
            $this->assertFileExists($this->directory.'/files/'.$path);
        }

        $snapshot = CourseSnapshot::load($this->directory);
        $this->assertSame('dula101', $snapshot['course']['course_code']);
        $this->assertArrayNotHasKey('id', $snapshot['course']);
        $this->assertSame(['Demo Teacher', 'teacher@dulatuon.test'], [$snapshot['teachers'][0]['name'], $snapshot['teachers'][0]['email']]);
        $this->assertSame(['Pre-Test'], array_column($snapshot['tests'], 'title'));
        $this->assertSame([['Mainshock'], ['Aftershocks']], $snapshot['modules'][0]['lessons'][0]['quizzes'][0]['questions'][1]['blankAnswers']);
        $this->assertSame('Game 1: Fault Lab', $snapshot['modules'][0]['lessons'][0]['games'][0]['title']);
        $this->assertIsArray($snapshot['modules'][0]['lessons'][0]['games'][0]['config']);
        $this->assertStringNotContainsString('student', json_encode($snapshot));
    }

    public function test_a_missing_file_is_reported_and_left_out(): void
    {
        Storage::disk('public')->delete('course-content/pdf/topic-1.pdf');

        $summary = CourseSnapshot::export($this->course, $this->directory);

        $this->assertSame(['course-content/pdf/topic-1.pdf'], $summary['missing']);
        $this->assertSame(2, $summary['files']);
    }

    public function test_import_rebuilds_the_same_course(): void
    {
        CourseSnapshot::export($this->course, $this->directory);
        $this->course->delete();
        Storage::disk('public')->deleteDirectory('course-content');
        $this->assertSame(0, Quiz::count());

        $course = CourseSnapshot::import(CourseSnapshot::load($this->directory), $this->directory);

        $this->assertNotNull($course);
        $this->assertSame(['Dulatuon 1', 'dula101', '/storage/course-thumbnails/cover.png'], [$course->title, $course->course_code, $course->thumbnail]);
        $this->assertSame(['teacher@dulatuon.test'], $course->teachers->pluck('email')->all());
        Storage::disk('public')->assertExists('course-content/pdf/topic-1.pdf');

        $module = $course->modules()->sole();
        $this->assertSame('easy', $module->difficulty?->value ?? $module->difficulty);
        $lesson = $module->allSessions()->where('title', 'Lesson 1')->sole();
        $this->assertSame('Week 1', $lesson->lessonGroup?->title);
        $this->assertNull($module->allSessions()->where('title', 'Lesson 2')->sole()->lesson_group_id);

        $this->assertSame(['Topic 1', 'Plates'], $lesson->contentItems->pluck('title')->all());
        $this->assertSame([['title' => 'Plates', 'body' => '<img src="/storage/flipbook-images/plates.png">']], $lesson->contentItems[1]->pages);

        $drill = $lesson->quizzes()->sole();
        $this->assertSame([2, 'Read carefully.'], [$drill->sort_order, $drill->description]);
        $questions = $drill->questions()->with('options')->get();
        $this->assertSame(QuestionType::FillBlank, $questions[1]->question_type);
        $this->assertSame(4, QuizQuestions::grade($questions[0], 1)['earned']);
        $this->assertSame(4, QuizQuestions::grade($questions[1], ['MAINSHOCK', 'aftershocks'])['earned']);

        $this->assertSame('2026-12-31', $lesson->assignments()->sole()->due_date->toDateString());
        $game = $lesson->games()->sole();
        $this->assertSame(['fault_lab', 'easy', 3], [$game->game_type, $game->difficulty?->value, $game->sort_order]);
        $this->assertSame('Q', $game->config['items'][0]['prompt']);
        $this->assertSame('https://meet.google.com/abc-defg-hij', $lesson->meetings()->sole()->meet_link);

        $tests = Quiz::query()->where('course_id', $course->id)->whereNull('session_id')->get();
        $this->assertSame([QuizRole::Pretest], $tests->pluck('role')->all());
        $this->assertSame(0, Enrollment::query()->where('course_id', $course->id)->count());
    }

    public function test_import_skips_a_course_that_already_exists(): void
    {
        CourseSnapshot::export($this->course, $this->directory);

        $this->assertNull(CourseSnapshot::import(CourseSnapshot::load($this->directory), $this->directory));
        $this->assertSame(1, Course::query()->where('course_code', 'dula101')->count());
    }

    public function test_import_creates_a_missing_teacher(): void
    {
        CourseSnapshot::export($this->course, $this->directory);
        $this->course->delete();
        User::query()->where('email', 'teacher@dulatuon.test')->delete();

        $course = CourseSnapshot::import(CourseSnapshot::load($this->directory), $this->directory);

        $teacher = $course->teachers()->sole();
        $this->assertSame(['Demo Teacher', 'teacher'], [$teacher->name, $teacher->role]);
        $this->assertSame($teacher->id, Quiz::query()->where('course_id', $course->id)->first()->teacher_id);
    }

    public function test_the_export_command_finds_a_course_by_code_or_id(): void
    {
        $directory = database_path('seeders/courses/testing-snapshot');

        try {
            $this->artisan('course:export', ['course' => 'dula101', '--name' => 'testing-snapshot'])
                ->expectsOutputToContain('1 modules, 2 lessons, 3 files')
                ->assertSuccessful();
            $this->assertFileExists($directory.'/course.json');

            $this->artisan('course:export', ['course' => (string) $this->course->id, '--name' => 'testing-snapshot'])->assertSuccessful();
            $this->artisan('course:export', ['course' => 'nope'])->assertFailed();
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_the_dulatuon_seeder_builds_the_saved_course(): void
    {
        $this->course->delete();

        $this->seed(DulatuonCourseSeeder::class);

        $course = Course::query()->where('course_code', 'dula101')->sole();
        $lessons = $course->modules()->sole()->allSessions()->orderBy('sort_order')->get();
        $this->assertSame(['Lesson 1', 'Lesson 2', 'Lesson 3', 'Lesson 4', 'Lesson 5', 'Lesson 6'], $lessons->pluck('title')->all());

        $drills = Quiz::query()->whereIn('session_id', $lessons->pluck('id'))->with('questions.options')->get();
        $this->assertCount(5, $drills);
        foreach ($drills as $drill) {
            $this->assertSame(20, $drill->questions->sum(fn ($question) => QuizQuestions::possiblePoints($question)), $drill->title);
        }
        $this->assertSame(QuestionType::FillBlank, $drills->firstWhere('title', 'Drill 4 (20 pts)')->questions->sole()->question_type);
        $this->assertSame(6, CourseGame::query()->whereIn('session_id', $lessons->pluck('id'))->count());
        Storage::disk('public')->assertExists(ltrim(str_replace('/storage/', '', $course->thumbnail), '/'));

        $this->seed(DulatuonCourseSeeder::class);
        $this->assertSame(1, Course::query()->where('course_code', 'dula101')->count());
    }
}
