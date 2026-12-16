<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseContentItem;
use App\Models\CourseGame;
use App\Models\CourseModule;
use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Models\GameAttempt;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\StudentContentProgress;
use App\Models\User;
use App\Support\CourseGates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CourseGatesTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $student;

    private Quiz $pretest;

    private Quiz $posttest;

    private CourseContentItem $reading;

    /** @var array<string, CourseGame> */
    private array $games = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->create();
        $this->student = User::factory()->create(['role' => 'student']);
        Enrollment::create(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'status' => 'active']);
        $teacher = User::factory()->create(['role' => 'teacher']);

        $mission = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Mission 1', 'sort_order' => 0]);
        $lesson = CourseSession::create(['module_id' => $mission->id, 'title' => 'What Is an Earthquake?', 'sort_order' => 0]);
        $this->reading = CourseContentItem::create(['session_id' => $lesson->id, 'type' => 'flipbook', 'title' => 'Reading', 'sort_order' => 0]);

        foreach (['easy', 'moderate', 'hard'] as $order => $difficulty) {
            $module = CourseModule::create([
                'course_id' => $this->course->id, 'title' => ucfirst($difficulty).' Games',
                'difficulty' => $difficulty, 'sort_order' => $order + 1,
            ]);
            $gameLesson = CourseSession::create(['module_id' => $module->id, 'title' => 'Play', 'sort_order' => 0]);
            $this->games[$difficulty] = CourseGame::create([
                'session_id' => $gameLesson->id, 'title' => 'Lab', 'game_type' => 'fault_lab',
                'points' => 100, 'lives' => 3, 'config' => ['items' => []], 'sort_order' => 0,
            ]);
        }

        foreach (['pretest' => 'Pre-Test', 'posttest' => 'Post-Test'] as $role => $title) {
            $quiz = Quiz::create([
                'title' => $title, 'course_id' => $this->course->id, 'session_id' => null,
                'teacher_id' => $teacher->id, 'role' => $role,
            ]);
            $question = Question::create(['quiz_id' => $quiz->id, 'question_text' => 'Fastest wave?', 'order' => 0]);
            QuestionOption::create(['question_id' => $question->id, 'option_text' => 'S wave', 'is_correct' => false, 'order' => 0]);
            QuestionOption::create(['question_id' => $question->id, 'option_text' => 'P wave', 'is_correct' => true, 'order' => 1]);
            $this->{$role} = $quiz;
        }
    }

    private function takePretest(float $score): void
    {
        QuizAttempt::create([
            'quiz_id' => $this->pretest->id, 'user_id' => $this->student->id, 'attempt_number' => 1,
            'score' => $score, 'status' => 'submitted', 'completed_at' => now(),
        ]);
    }

    private function finishReading(): void
    {
        StudentContentProgress::create([
            'user_id' => $this->student->id, 'content_id' => $this->reading->id,
            'course_id' => $this->course->id, 'completed_at' => now(),
        ]);
    }

    private function clearGame(string $difficulty): void
    {
        GameAttempt::create([
            'game_id' => $this->games[$difficulty]->id, 'user_id' => $this->student->id,
            'score' => 100, 'max_score' => 100, 'correct_count' => 10, 'total_count' => 10, 'completed_at' => now(),
        ]);
    }

    private function postTestPage(?User $user = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user ?? $this->student)->get(route('my-course.quiz', [$this->course->id, $this->posttest->id]));
    }

    public function test_the_post_test_is_locked_before_the_pre_test(): void
    {
        $this->assertSame(
            ['open' => false, 'pretestTaken' => false, 'readingsLeft' => 1, 'gamesLeft' => 0],
            CourseGates::posttestRequirements($this->course->id, $this->student->id),
        );

        $this->postTestPage()->assertForbidden();
        $this->actingAs($this->student)
            ->postJson(route('curriculum.quiz-attempts.store', [$this->course->id, $this->posttest->id]), ['answers' => [1]])
            ->assertForbidden();
    }

    public function test_the_pre_test_is_always_open(): void
    {
        $this->actingAs($this->student)
            ->get(route('my-course.quiz', [$this->course->id, $this->pretest->id]))
            ->assertOk();
    }

    public function test_the_post_test_waits_for_every_reading_and_open_game(): void
    {
        $this->takePretest(50);

        $this->assertSame(
            ['open' => false, 'pretestTaken' => true, 'readingsLeft' => 1, 'gamesLeft' => 2],
            CourseGates::posttestRequirements($this->course->id, $this->student->id),
        );

        $this->finishReading();
        $this->clearGame('easy');
        $this->postTestPage()->assertForbidden();

        $this->clearGame('moderate');
        $this->postTestPage()->assertOk();
        $this->actingAs($this->student)
            ->postJson(route('curriculum.quiz-attempts.store', [$this->course->id, $this->posttest->id]), ['answers' => [1]])
            ->assertCreated();
    }

    public function test_locked_game_tiers_do_not_hold_back_the_post_test(): void
    {
        $this->takePretest(20);
        $this->finishReading();
        $this->clearGame('easy');

        $this->assertTrue(CourseGates::posttestRequirements($this->course->id, $this->student->id)['open']);
    }

    public function test_staff_can_always_open_the_post_test(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->postTestPage($admin)->assertOk();
    }

    public function test_the_gates_sit_outside_the_curriculum(): void
    {
        $this->actingAs($this->student)
            ->get(route('my-course.show', $this->course->id))
            ->assertInertia(fn (Assert $page) => $page
                ->component('my-class/show')
                ->has('modules', 4)
                ->where('gates.pretest.title', 'Pre-Test')
                ->where('gates.posttest.title', 'Post-Test')
                ->missing('gates.pretest.questions.0.correctIndex'));
    }

    public function test_staff_get_the_gate_answer_keys(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('my-course.show', $this->course->id))
            ->assertInertia(fn (Assert $page) => $page
                ->where('gates.posttest.questions.0.correctIndex', 1));
    }
}
