<?php

namespace Tests\Feature;

use App\Enums\QuizRole;
use App\Models\Course;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CurriculumCourseTestsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function payload(string $role): array
    {
        return [
            'role' => $role,
            'title' => 'Earthquake Check',
            'description' => 'Answer what you can.',
            'questions' => [
                ['question' => 'Fastest wave?', 'options' => ['S wave', 'P wave'], 'correctIndex' => 1],
                ['question' => 'Where does a quake start?', 'options' => ['Focus', 'Epicenter', 'Fault'], 'correctIndex' => 0],
            ],
        ];
    }

    public function test_admin_can_add_a_pretest_to_a_course(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $course = Course::factory()->create();

        $this->actingAs($admin)
            ->postJson(route('curriculum.tests.store', $course->id), $this->payload('pretest'))
            ->assertCreated()
            ->assertJsonPath('title', 'Earthquake Check')
            ->assertJsonPath('questions.0.correctIndex', 1)
            ->assertJsonPath('questions.1.options', ['Focus', 'Epicenter', 'Fault']);

        $quiz = Quiz::where('course_id', $course->id)->sole();
        $this->assertSame(QuizRole::Pretest, $quiz->role);
        $this->assertNull($quiz->session_id);
        $this->assertSame(1, $quiz->attempts_allowed);
        $this->assertSame(2, $quiz->questions()->count());
    }

    public function test_assigned_teacher_can_add_a_posttest(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $teacher->userPermissions()->create(['permission' => 'class_management']);
        $course = Course::factory()->create();
        $course->teachers()->attach($teacher);

        $this->actingAs($teacher)
            ->postJson(route('curriculum.tests.store', $course->id), $this->payload('posttest'))
            ->assertCreated();

        $this->assertSame(QuizRole::Posttest, Quiz::where('course_id', $course->id)->sole()->role);
    }

    public function test_a_course_cannot_have_two_pretests(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $course = Course::factory()->create();

        $this->actingAs($admin)->postJson(route('curriculum.tests.store', $course->id), $this->payload('pretest'))->assertCreated();
        $this->actingAs($admin)
            ->postJson(route('curriculum.tests.store', $course->id), $this->payload('pretest'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->assertSame(1, Quiz::where('course_id', $course->id)->count());
    }

    public function test_a_course_can_have_one_pretest_and_one_posttest(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $course = Course::factory()->create();

        $this->actingAs($admin)->postJson(route('curriculum.tests.store', $course->id), $this->payload('pretest'))->assertCreated();
        $this->actingAs($admin)->postJson(route('curriculum.tests.store', $course->id), $this->payload('posttest'))->assertCreated();

        $this->assertSame(2, Quiz::where('course_id', $course->id)->count());
    }

    public function test_role_must_be_pretest_or_posttest(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $course = Course::factory()->create();

        $this->actingAs($admin)
            ->postJson(route('curriculum.tests.store', $course->id), $this->payload('quiz'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->assertSame(0, Quiz::count());
    }

    public function test_teacher_of_another_course_cannot_add_a_test(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $teacher->userPermissions()->create(['permission' => 'class_management']);
        $course = Course::factory()->create();

        $this->actingAs($teacher)
            ->postJson(route('curriculum.tests.store', $course->id), $this->payload('pretest'))
            ->assertNotFound();

        $this->assertSame(0, Quiz::count());
    }

    public function test_student_cannot_add_a_test(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $course = Course::factory()->create();

        $this->actingAs($student)
            ->postJson(route('curriculum.tests.store', $course->id), $this->payload('pretest'))
            ->assertForbidden();

        $this->assertSame(0, Quiz::count());
    }
}
