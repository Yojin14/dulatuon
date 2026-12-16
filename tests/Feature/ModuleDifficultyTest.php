<?php

namespace Tests\Feature;

use App\Enums\GameDifficulty;
use App\Http\Controllers\CurriculumController;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleDifficultyTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->create();
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    public function test_a_module_can_be_created_with_a_difficulty(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('curriculum.modules.store', $this->course->id), ['title' => 'Faults', 'difficulty' => 'easy'])
            ->assertSuccessful()
            ->assertJson(['difficulty' => 'easy']);

        $this->assertSame(GameDifficulty::Easy, CourseModule::firstOrFail()->difficulty);
    }

    public function test_a_module_difficulty_is_optional(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('curriculum.modules.store', $this->course->id), ['title' => 'Faults'])
            ->assertSuccessful()
            ->assertJson(['difficulty' => null]);
    }

    public function test_an_unknown_module_difficulty_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('curriculum.modules.store', $this->course->id), ['title' => 'Faults', 'difficulty' => 'extreme'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('difficulty');
    }

    public function test_difficulty_can_be_changed_without_touching_the_title(): void
    {
        $module = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Faults', 'difficulty' => 'easy', 'sort_order' => 0]);

        $this->actingAs($this->admin)
            ->putJson(route('curriculum.modules.update', [$this->course->id, $module->id]), ['difficulty' => 'hard'])
            ->assertOk();

        $module->refresh();
        $this->assertSame(GameDifficulty::Hard, $module->difficulty);
        $this->assertSame('Faults', $module->title);

        $this->actingAs($this->admin)
            ->putJson(route('curriculum.modules.update', [$this->course->id, $module->id]), ['difficulty' => null])
            ->assertOk();
        $this->assertNull($module->fresh()->difficulty);
    }

    public function test_renaming_keeps_the_difficulty(): void
    {
        $module = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Faults', 'difficulty' => 'moderate', 'sort_order' => 0]);

        $this->actingAs($this->admin)
            ->putJson(route('curriculum.modules.update', [$this->course->id, $module->id]), ['title' => 'Fault Lines'])
            ->assertOk();

        $module->refresh();
        $this->assertSame('Fault Lines', $module->title);
        $this->assertSame(GameDifficulty::Moderate, $module->difficulty);
    }

    public function test_a_blank_title_is_rejected_on_update(): void
    {
        $module = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Faults', 'sort_order' => 0]);

        $this->actingAs($this->admin)
            ->putJson(route('curriculum.modules.update', [$this->course->id, $module->id]), ['title' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');
    }

    public function test_curriculum_carries_the_module_difficulty(): void
    {
        CourseModule::create(['course_id' => $this->course->id, 'title' => 'Faults', 'difficulty' => 'hard', 'sort_order' => 0]);

        $this->assertSame('hard', CurriculumController::formatCurriculum($this->course)[0]['difficulty']);
    }

    public function test_only_the_earthquake_game_modules_have_a_difficulty(): void
    {
        $this->seed(DemoDataSeeder::class);

        $course = Course::where('title', 'like', '%Earthquake%')->firstOrFail();
        $tiers = CourseModule::where('course_id', $course->id)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (CourseModule $module) => $module->difficulty?->value)
            ->all();

        $this->assertSame([null, null, null, null, null, null, 'easy', 'moderate', 'hard'], $tiers);
    }
}
