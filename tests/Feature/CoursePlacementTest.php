<?php

namespace Tests\Feature;

use App\Enums\GameDifficulty;
use App\Models\Course;
use App\Models\CourseGame;
use App\Models\CourseModule;
use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Support\CoursePlacement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CoursePlacementTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $student;

    private Quiz $pretest;

    /** @var array<string, CourseGame> */
    private array $games = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->create();
        $this->student = User::factory()->create(['role' => 'student']);
        Enrollment::create(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'status' => 'active']);
        $teacher = User::factory()->create(['role' => 'teacher']);

        $pretestModule = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Pre-Test', 'sort_order' => 0]);
        $pretestLesson = CourseSession::create(['module_id' => $pretestModule->id, 'title' => 'Pre-Test', 'sort_order' => 0]);
        $this->pretest = Quiz::create([
            'title' => 'Pre-Test', 'course_id' => $this->course->id, 'session_id' => $pretestLesson->id,
            'teacher_id' => $teacher->id, 'role' => 'pretest',
        ]);

        foreach (['easy', 'moderate', 'hard', null] as $order => $difficulty) {
            $module = CourseModule::create([
                'course_id' => $this->course->id, 'title' => ($difficulty ?? 'Open').' Games',
                'difficulty' => $difficulty, 'sort_order' => $order + 1,
            ]);
            $lesson = CourseSession::create(['module_id' => $module->id, 'title' => 'Play', 'sort_order' => 0]);
            $this->games[$difficulty ?? 'open'] = CourseGame::create([
                'session_id' => $lesson->id, 'title' => 'Lab', 'game_type' => 'fault_lab',
                'points' => 100, 'lives' => 3, 'config' => ['items' => []], 'sort_order' => 0,
            ]);
        }
    }

    private function takePretest(float $score, int $attempt = 1): void
    {
        QuizAttempt::create([
            'quiz_id' => $this->pretest->id, 'user_id' => $this->student->id, 'attempt_number' => $attempt,
            'score' => $score, 'status' => 'submitted', 'completed_at' => now(),
        ]);
    }

    /**
     * @return array<string, array{0: float, 1: GameDifficulty}>
     */
    public static function bands(): array
    {
        return [
            '0 of 30' => [0, GameDifficulty::Easy],
            '10 of 30' => [33.33, GameDifficulty::Easy],
            '11 of 30' => [36.67, GameDifficulty::Moderate],
            '20 of 30' => [66.67, GameDifficulty::Moderate],
            '21 of 30' => [70, GameDifficulty::Hard],
            '30 of 30' => [100, GameDifficulty::Hard],
        ];
    }

    #[DataProvider('bands')]
    public function test_score_bands_follow_the_conceptual_understanding_levels(float $score, GameDifficulty $level): void
    {
        $this->assertSame($level, CoursePlacement::levelFor($score));
    }

    public function test_games_stay_locked_until_the_pretest_is_taken(): void
    {
        foreach (['easy', 'moderate', 'hard'] as $difficulty) {
            $this->actingAs($this->student)->get(route('games.play', $this->games[$difficulty]))->assertForbidden();
        }

        $this->actingAs($this->student)->get(route('games.play', $this->games['open']))->assertOk();
    }

    public function test_a_beginning_score_opens_only_the_easy_games(): void
    {
        $this->takePretest(30);

        $this->actingAs($this->student)->get(route('games.play', $this->games['easy']))->assertOk();
        $this->actingAs($this->student)->get(route('games.play', $this->games['moderate']))->assertForbidden();
        $this->actingAs($this->student)->get(route('games.play', $this->games['hard']))->assertForbidden();
    }

    public function test_a_developing_score_opens_the_easy_and_moderate_games(): void
    {
        $this->takePretest(50);

        $this->actingAs($this->student)->get(route('games.play', $this->games['easy']))->assertOk();
        $this->actingAs($this->student)->get(route('games.play', $this->games['moderate']))->assertOk();
        $this->actingAs($this->student)->get(route('games.play', $this->games['hard']))->assertForbidden();
        $this->actingAs($this->student)
            ->postJson(route('games.attempts.store', $this->games['hard']), ['answers' => []])
            ->assertForbidden();
    }

    public function test_a_proficient_score_opens_every_game(): void
    {
        $this->takePretest(85);

        foreach (['easy', 'moderate', 'hard'] as $difficulty) {
            $this->actingAs($this->student)->get(route('games.play', $this->games[$difficulty]))->assertOk();
        }
    }

    public function test_only_the_first_pretest_attempt_counts(): void
    {
        $this->takePretest(20);
        $this->takePretest(95, attempt: 2);

        $this->assertSame('easy', CoursePlacement::forStudent($this->course->id, $this->student->id)['level']);
        $this->actingAs($this->student)->get(route('games.play', $this->games['hard']))->assertForbidden();
    }

    public function test_staff_can_open_every_game(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (['easy', 'moderate', 'hard'] as $difficulty) {
            $this->actingAs($admin)->get(route('games.play', $this->games[$difficulty]))->assertOk();
        }
    }

    public function test_courses_without_a_pretest_are_not_placed(): void
    {
        $this->pretest->update(['role' => 'quiz']);

        $this->assertNull(CoursePlacement::forStudent($this->course->id, $this->student->id));
        $this->actingAs($this->student)->get(route('games.play', $this->games['hard']))->assertOk();
    }

    public function test_course_player_receives_the_students_placement(): void
    {
        $this->takePretest(80);

        $this->actingAs($this->student)
            ->get(route('my-course.show', $this->course->id))
            ->assertInertia(fn (Assert $page) => $page
                ->component('my-class/show')
                ->where('courseData.placement.taken', true)
                ->where('courseData.placement.level', 'hard'));
    }

    public function test_course_player_shows_an_untaken_pretest(): void
    {
        $this->actingAs($this->student)
            ->get(route('my-course.show', $this->course->id))
            ->assertInertia(fn (Assert $page) => $page
                ->where('courseData.placement.taken', false)
                ->where('courseData.placement.level', null));
    }
}
