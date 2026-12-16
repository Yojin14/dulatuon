<?php

namespace Tests\Feature;

use App\Enums\QuizRole;
use App\Http\Controllers\CurriculumController;
use App\Models\Course;
use App\Models\CourseContentItem;
use App\Models\CourseGame;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\Quiz;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_the_dulatuon_science_courses(): void
    {
        $this->seed(DemoDataSeeder::class);

        $this->assertSame(['Earthquakes', 'Volcanoes', 'Weather & Typhoons'], Course::orderBy('course_code')->pluck('title')->all());
        $this->assertSame(6, CourseGame::where('game_type', '!=', 'quiz_quest')->count(), 'Earthquakes gets its six 3D labs.');
        $this->assertSame(0, CourseContentItem::where('type', '!=', 'flipbook')->count(), 'Every lesson is a flipbook.');

        $this->assertSame(['Earthquakes'], Course::where('is_locked', false)->pluck('title')->all(), 'Only Earthquakes is open for now.');

        // Every seeded course renders through the real curriculum formatter.
        foreach (Course::all() as $course) {
            $this->assertNotEmpty(CurriculumController::formatCurriculum($course));
        }

        // Stored progress is in step with the rules, so leaderboards and rank frames are right.
        $this->assertGreaterThan(0, Enrollment::where('completed_lessons', '>', 0)->count());
    }

    public function test_earthquakes_has_a_pre_test_and_a_shuffled_post_test(): void
    {
        $this->seed(DemoDataSeeder::class);

        $course = Course::where('title', 'Earthquakes')->firstOrFail();
        $pre = Quiz::where('title', 'like', 'Pre-Test:%')->with('questions.options')->firstOrFail();
        $post = Quiz::where('title', 'like', 'Post-Test:%')->with('questions.options')->firstOrFail();

        $this->assertSame(QuizRole::Pretest, $pre->role, 'The pre-test places students.');
        $this->assertSame(QuizRole::Posttest, $post->role);
        $this->assertSame($course->id, $pre->course_id);
        $this->assertNull($pre->session_id, 'The tests are course gates, not lessons.');
        $this->assertNull($post->session_id);
        $this->assertSame(1, $pre->attempts_allowed);
        $this->assertSame(1, $post->attempts_allowed);

        $keyed = fn (Quiz $quiz) => $quiz->questions->sortBy('order')->mapWithKeys(fn (Question $question) => [
            $question->question_text => $question->options->firstWhere('is_correct', true)->option_text,
        ]);
        $preKey = $keyed($pre);
        $postKey = $keyed($post);

        // The pre-test follows the instrument's order and answer key exactly.
        $letters = $pre->questions->sortBy('order')->map(
            fn (Question $question) => 'ABCD'[$question->options->sortBy('order')->search(fn ($option) => $option->is_correct)]
        )->implode('');
        $this->assertSame('BCBCCBCABCACBBCBBBCACABCBCBAAC', $letters);
        $this->assertTrue($pre->questions->every(fn (Question $question) => $question->options->where('is_correct', true)->count() === 1));

        // The post-test has the same 30 items and answers, in a different order with shuffled choices.
        $this->assertCount(30, $preKey);
        $this->assertEquals($preKey->sortKeys()->all(), $postKey->sortKeys()->all());
        $this->assertNotSame($preKey->keys()->all(), $postKey->keys()->all());
        $choiceOrder = fn (Quiz $quiz) => $quiz->questions->mapWithKeys(fn (Question $question) => [
            $question->question_text => $question->options->sortBy('order')->pluck('option_text')->all(),
        ]);
        $this->assertNotEquals($choiceOrder($pre)->sortKeys()->all(), $choiceOrder($post)->sortKeys()->all());

        // Items 19-21 carry the earthquake report they depend on.
        $this->assertSame(3, $pre->questions->filter(fn (Question $question) => str_starts_with($question->question_text, 'Earthquake Record'))->count());
    }

    public function test_no_church_content_remains(): void
    {
        $this->seed(DemoDataSeeder::class);

        $text = strtolower(implode(' ', [
            Course::pluck('title')->implode(' '),
            Course::pluck('description')->implode(' '),
            DB::table('course_modules')->pluck('title')->implode(' '),
            DB::table('course_sessions')->pluck('title')->implode(' '),
            DB::table('quizzes')->pluck('title')->implode(' '),
            DB::table('questions')->pluck('question_text')->implode(' '),
            DB::table('assignments')->pluck('title')->implode(' '),
            DB::table('activities')->pluck('title')->implode(' '),
            DB::table('announcements')->pluck('body')->implode(' '),
            DB::table('chat_messages')->pluck('body')->implode(' '),
            CourseContentItem::pluck('pages')->toJson(),
        ]));

        foreach (['church', 'disciple', 'evangel', 'biblical', 'scripture', 'ministry', 'faith', 'christ', 'dqw4w9wgxcq'] as $word) {
            $this->assertStringNotContainsString($word, $text, "Found church content: {$word}");
        }

        $this->assertDoesNotMatchRegularExpression('/verses?/', $text, 'Found church content: verse');
    }

    public function test_earthquakes_course_follows_the_six_mission_sequence(): void
    {
        $this->seed(DemoDataSeeder::class);

        $course = Course::where('title', 'Earthquakes')->firstOrFail();

        $this->assertSame(
            [
                'Mission 1 — Fault Lab', 'Mission 2 — Shake Town', 'Mission 3 — Wave Tank', 'Mission 4 — Quake Tracker', 'Mission 5 — Ground Test', 'Mission 6 — Quake Ready',
                'Easy Games', 'Moderate Games', 'Hard Games',
            ],
            $course->modules()->orderBy('sort_order')->pluck('title')->all(),
        );

        $modules = $course->modules()->orderBy('sort_order')->with('allSessions.games', 'allSessions.quizzes')->get()->keyBy('title');

        foreach ($modules->filter(fn ($module) => str_starts_with($module->title, 'Mission')) as $module) {
            $this->assertNull($module->difficulty, "{$module->title} has no difficulty.");
            $this->assertEmpty($module->allSessions->flatMap->games, "{$module->title} holds no games.");
            $selfCheck = $module->allSessions->flatMap->quizzes->first(fn (Quiz $quiz) => str_contains($quiz->title, 'Self-Check'));
            $this->assertStringStartsWith(str($module->title)->before(' —')->value().' Self-Check', $selfCheck?->title ?? '', "{$module->title} holds its own self-check.");
        }

        foreach ([
            'Easy Games' => ['easy', ['quake_tracker', 'quake_ready']],
            'Moderate Games' => ['moderate', ['fault_lab', 'shake_town']],
            'Hard Games' => ['hard', ['wave_tank', 'ground_test']],
        ] as $title => [$difficulty, $games]) {
            $module = $modules[$title];
            $this->assertSame($difficulty, $module->difficulty?->value);
            $this->assertSame($games, $module->allSessions->flatMap->games->pluck('game_type')->all(), "{$title} holds its two games.");
            $this->assertSame([$difficulty, $difficulty], $module->allSessions->flatMap->games->map(fn ($game) => $game->difficulty?->value)->all());
            $this->assertCount(2, $module->allSessions, "{$title} has a lesson per game.");
        }

        $quizzes = Quiz::where('course_id', $course->id)->withCount('questions')->get();
        $this->assertCount(8, $quizzes, 'Six mission self-checks plus the pre-test and post-test.');
        $this->assertCount(6, $quizzes->filter(fn (Quiz $quiz) => str_contains($quiz->title, 'Self-Check')));
        foreach ($quizzes as $quiz) {
            $this->assertGreaterThanOrEqual(5, $quiz->questions_count, "{$quiz->title} needs at least 5 self-check questions.");
        }

        foreach (Question::whereIn('quiz_id', $quizzes->pluck('id'))->withCount(['options as correct_options_count' => fn ($query) => $query->where('is_correct', true)])->get() as $question) {
            $this->assertSame(1, $question->correct_options_count, "One correct answer for: {$question->question_text}");
        }
    }

    public function test_earthquake_flipbook_images_exist_on_disk(): void
    {
        $this->seed(DemoDataSeeder::class);

        $urls = CourseContentItem::all()->flatMap(fn (CourseContentItem $item) => collect($item->pages)->flatMap(fn (array $page) => collect($page['images'])->pluck('url')));

        $this->assertNotEmpty($urls);
        foreach ($urls as $url) {
            $this->assertFileExists(public_path(ltrim($url, '/')));
        }
    }
}
