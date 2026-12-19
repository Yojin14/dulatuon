<?php

namespace Tests\Feature;

use App\Http\Controllers\CurriculumController;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseContentItem;
use App\Models\CourseGame;
use App\Models\CourseMeeting;
use App\Models\CourseModule;
use App\Models\CourseSession;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CurriculumLessonItemOrderTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private CourseSession $lesson;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->course = Course::factory()->create();
        $module = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Module 1', 'sort_order' => 0]);
        $this->lesson = CourseSession::create(['module_id' => $module->id, 'title' => 'Topic 1', 'sort_order' => 0]);
    }

    /**
     * @return array<string, mixed>
     */
    private function lessonPayload(): array
    {
        return CurriculumController::formatCurriculum($this->course->fresh())[0]['items'][0];
    }

    private function reading(string $title, int $order): CourseContentItem
    {
        return CourseContentItem::create(['session_id' => $this->lesson->id, 'type' => 'flipbook', 'title' => $title, 'sort_order' => $order]);
    }

    private function game(string $title, int $order): CourseGame
    {
        return CourseGame::create([
            'session_id' => $this->lesson->id, 'title' => $title, 'game_type' => 'fault_lab',
            'config' => ['items' => []], 'sort_order' => $order,
        ]);
    }

    private function quiz(string $title, int $order): Quiz
    {
        return Quiz::create([
            'title' => $title, 'course_id' => $this->course->id, 'session_id' => $this->lesson->id,
            'teacher_id' => $this->admin->id, 'sort_order' => $order,
        ]);
    }

    private function assignment(string $title, int $order): Assignment
    {
        return Assignment::create([
            'title' => $title, 'course_id' => $this->course->id, 'session_id' => $this->lesson->id,
            'teacher_id' => $this->admin->id, 'sort_order' => $order,
        ]);
    }

    /**
     * @param  array<int, string>  $ids
     */
    private function reorder(array $ids, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->admin)->putJson(
            route('curriculum.sessions.items.sort', [$this->course->id, $this->lesson->id]),
            ['ids' => $ids],
        );
    }

    public function test_a_game_can_come_before_a_reading(): void
    {
        $reading = $this->reading('Reading', 0);
        $game = $this->game('Fault Lab', 1);

        $this->reorder(['game-'.$game->id, 'content-'.$reading->id])->assertOk();

        $this->assertSame(['game-'.$game->id, 'content-'.$reading->id], $this->lessonPayload()['order']);
    }

    public function test_every_kind_of_item_shares_one_order(): void
    {
        $reading = $this->reading('Reading', 0);
        $quiz = $this->quiz('Quiz', 1);
        $board = $this->assignment('Board', 2);
        $game = $this->game('Lab', 3);
        $meeting = CourseMeeting::create([
            'session_id' => $this->lesson->id, 'title' => 'Live class', 'meet_link' => 'https://meet.example.test/abc',
            'scheduled_at' => now()->addDay(), 'timezone' => 'Asia/Manila', 'sort_order' => 4,
        ]);

        $order = ['assignment-'.$board->id, 'game-'.$game->id, 'meeting-'.$meeting->id, 'content-'.$reading->id, 'quiz-'.$quiz->id];
        $this->reorder($order)->assertOk();

        $this->assertSame($order, $this->lessonPayload()['order']);
    }

    public function test_items_without_a_shared_order_keep_the_old_grouping(): void
    {
        $game = $this->game('Lab', 0);
        $quiz = $this->quiz('Quiz', 0);
        $reading = $this->reading('Reading', 0);

        $this->assertSame(['content-'.$reading->id, 'quiz-'.$quiz->id, 'game-'.$game->id], $this->lessonPayload()['order']);
    }

    public function test_new_items_go_to_the_end_of_the_lesson(): void
    {
        $game = $this->game('Lab', 0);
        $reading = $this->reading('Reading', 1);

        $this->actingAs($this->admin)->postJson(
            route('curriculum.quizzes.store', [$this->course->id, $this->lesson->id]),
            ['title' => 'Exit Quiz', 'questions' => []],
        )->assertCreated();

        $order = $this->lessonPayload()['order'];
        $this->assertSame(['game-'.$game->id, 'content-'.$reading->id], array_slice($order, 0, 2));
        $this->assertStringStartsWith('quiz-', $order[2]);
    }

    public function test_an_incomplete_list_is_rejected(): void
    {
        $reading = $this->reading('Reading', 0);
        $game = $this->game('Lab', 1);

        $this->reorder(['game-'.$game->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ids');

        $this->assertSame(0, $reading->fresh()->sort_order);
        $this->assertSame(1, $game->fresh()->sort_order);
    }

    public function test_items_from_another_lesson_are_rejected(): void
    {
        $quiz = $this->quiz('Quiz', 0);
        $otherLesson = CourseSession::create(['module_id' => $this->lesson->module_id, 'title' => 'Topic 2', 'sort_order' => 1]);
        $stranger = Assignment::create([
            'title' => 'Elsewhere', 'course_id' => $this->course->id, 'session_id' => $otherLesson->id, 'teacher_id' => $this->admin->id,
        ]);

        $this->reorder(['assignment-'.$stranger->id, 'quiz-'.$quiz->id])->assertUnprocessable();
    }

    public function test_duplicate_ids_are_rejected(): void
    {
        $quiz = $this->quiz('Quiz', 0);

        $this->reorder(['quiz-'.$quiz->id, 'quiz-'.$quiz->id])->assertUnprocessable();
    }

    public function test_teacher_of_another_course_cannot_reorder(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $teacher->userPermissions()->create(['permission' => 'class_management']);
        $quiz = $this->quiz('Quiz', 0);

        $this->reorder(['quiz-'.$quiz->id], $teacher)->assertNotFound();
    }

    public function test_student_cannot_reorder(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $quiz = $this->quiz('Quiz', 0);

        $this->reorder(['quiz-'.$quiz->id], $student)->assertForbidden();
    }
}
