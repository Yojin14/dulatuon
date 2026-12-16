<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QuizTakePageTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private Quiz $quiz;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->create(['title' => 'Earthquakes']);
        $this->teacher = User::factory()->create(['role' => 'teacher']);
        $this->course->teachers()->attach($this->teacher);
        $module = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Module 1', 'sort_order' => 0]);
        $session = CourseSession::create(['module_id' => $module->id, 'title' => 'Lesson 1', 'sort_order' => 0]);
        $this->quiz = Quiz::create([
            'title' => 'Pre-Test',
            'description' => 'Before Mission 1.',
            'course_id' => $this->course->id,
            'session_id' => $session->id,
            'teacher_id' => $this->teacher->id,
            'time_limit' => 60,
        ]);

        // Stored out of order, to check the page follows the question order.
        foreach ([[1, 'Fastest wave?', ['S wave', 'P wave'], 1], [0, 'Molten rock underground?', ['Magma', 'Lava'], 0]] as [$order, $text, $options, $correct]) {
            $question = Question::create(['quiz_id' => $this->quiz->id, 'question_text' => $text, 'order' => $order]);
            foreach ($options as $o => $option) {
                QuestionOption::create(['question_id' => $question->id, 'option_text' => $option, 'is_correct' => $o === $correct, 'order' => $o]);
            }
        }
    }

    private function url(?int $courseId = null, ?int $quizId = null): string
    {
        return route('my-course.quiz', [$courseId ?? $this->course->id, $quizId ?? $this->quiz->id]);
    }

    public function test_enrolled_student_gets_the_quiz_page(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        Enrollment::create(['user_id' => $student->id, 'course_id' => $this->course->id, 'status' => 'active']);

        $this->actingAs($student)
            ->get($this->url())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('quizzes/take')
                ->where('course.title', 'Earthquakes')
                ->where('quiz.dbId', $this->quiz->id)
                ->where('quiz.timeLimit', 60)
                ->where('isPreview', false)
                ->has('quiz.questions', 2)
                ->where('quiz.questions.0.question', 'Molten rock underground?')
                ->where('quiz.questions.1.options', ['S wave', 'P wave'])
                ->missing('quiz.questions.0.correctIndex')
                ->missing('quiz.questions.1.correctIndex'));
    }

    public function test_course_page_does_not_send_answer_keys_to_students(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        Enrollment::create(['user_id' => $student->id, 'course_id' => $this->course->id, 'status' => 'active']);

        $response = $this->actingAs($student)->get(route('my-course.show', $this->course->id))->assertOk();

        $modules = json_encode($response->viewData('page')['props']['modules']);
        $this->assertStringContainsString('Molten rock underground?', $modules);
        $this->assertStringNotContainsString('correctIndex', $modules);
    }

    public function test_course_teacher_and_admin_get_a_preview_with_the_answer_key(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach ([$this->teacher, $admin] as $user) {
            $this->actingAs($user)
                ->get($this->url())
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('quizzes/take')
                    ->where('isPreview', true)
                    ->where('quiz.questions.0.correctIndex', 0)
                    ->where('quiz.questions.1.correctIndex', 1));
        }

        $modules = json_encode($this->actingAs($this->teacher)->get(route('my-course.show', $this->course->id))->viewData('page')['props']['modules']);
        $this->assertStringContainsString('correctIndex', $modules, 'Teachers still need the key to edit quizzes.');
    }

    public function test_student_not_enrolled_cannot_open_the_quiz(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $this->actingAs($student)->get($this->url())->assertNotFound();
    }

    public function test_teacher_of_another_course_cannot_open_the_quiz(): void
    {
        $otherTeacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($otherTeacher)->get($this->url())->assertForbidden();
    }

    public function test_quiz_must_belong_to_the_course(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $otherCourse = Course::factory()->create();

        $this->actingAs($admin)->get($this->url($otherCourse->id))->assertNotFound();
    }

    public function test_guests_are_sent_to_log_in(): void
    {
        $this->get($this->url())->assertRedirect(route('login'));
    }
}
