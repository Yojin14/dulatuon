<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CurriculumModuleOrderTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Course, 1: array<int, CourseModule>}
     */
    private function courseWithModules(): array
    {
        $course = Course::factory()->create();
        $modules = collect(['Fault Lab', 'Shake Town', 'Wave Tank'])
            ->map(fn (string $title, int $order) => CourseModule::create(['course_id' => $course->id, 'title' => $title, 'sort_order' => $order]))
            ->all();

        return [$course, $modules];
    }

    public function test_admin_can_reorder_modules(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$course, [$first, $second, $third]] = $this->courseWithModules();

        $this->actingAs($admin)
            ->putJson(route('curriculum.modules.sort', $course->id), ['modules' => [$third->id, $first->id, $second->id]])
            ->assertOk();

        $this->assertSame(['Wave Tank', 'Fault Lab', 'Shake Town'], $course->modules()->pluck('title')->all());
    }

    public function test_assigned_teacher_can_reorder_modules(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        [$course, [$first, $second, $third]] = $this->courseWithModules();
        $course->teachers()->attach($teacher);
        $teacher->userPermissions()->create(['permission' => 'class_management']);

        $this->actingAs($teacher)
            ->putJson(route('curriculum.modules.sort', $course->id), ['modules' => [$second->id, $third->id, $first->id]])
            ->assertOk();

        $this->assertSame(['Shake Town', 'Wave Tank', 'Fault Lab'], $course->modules()->pluck('title')->all());
    }

    public function test_teacher_of_another_course_cannot_reorder_modules(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $teacher->userPermissions()->create(['permission' => 'class_management']);
        [$course, [$first, $second, $third]] = $this->courseWithModules();

        $this->actingAs($teacher)
            ->putJson(route('curriculum.modules.sort', $course->id), ['modules' => [$third->id, $second->id, $first->id]])
            ->assertNotFound();

        $this->assertSame(['Fault Lab', 'Shake Town', 'Wave Tank'], $course->modules()->pluck('title')->all());
    }

    public function test_student_cannot_reorder_modules(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        [$course, [$first, $second, $third]] = $this->courseWithModules();

        $this->actingAs($student)
            ->putJson(route('curriculum.modules.sort', $course->id), ['modules' => [$third->id, $second->id, $first->id]])
            ->assertForbidden();
    }

    public function test_modules_from_another_course_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$course, [$first, $second]] = $this->courseWithModules();
        [, [$foreign]] = $this->courseWithModules();

        $this->actingAs($admin)
            ->putJson(route('curriculum.modules.sort', $course->id), ['modules' => [$foreign->id, $first->id, $second->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('modules');

        $this->assertSame(0, $foreign->fresh()->sort_order);
        $this->assertSame(['Fault Lab', 'Shake Town', 'Wave Tank'], $course->modules()->pluck('title')->all());
    }

    public function test_order_must_be_a_list_of_distinct_ids(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$course, [$first]] = $this->courseWithModules();

        $this->actingAs($admin)
            ->putJson(route('curriculum.modules.sort', $course->id), ['modules' => [$first->id, $first->id]])
            ->assertUnprocessable();

        $this->actingAs($admin)
            ->putJson(route('curriculum.modules.sort', $course->id), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('modules');
    }
}
