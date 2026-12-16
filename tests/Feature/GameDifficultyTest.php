<?php

namespace Tests\Feature;

use App\Enums\GameDifficulty;
use App\Http\Controllers\CurriculumController;
use App\Models\Course;
use App\Models\CourseGame;
use App\Models\CourseModule;
use App\Models\CourseSession;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameDifficultyTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private CourseSession $session;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->create();
        $module = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Module 1', 'sort_order' => 0]);
        $this->session = CourseSession::create(['module_id' => $module->id, 'title' => 'Lesson 1', 'sort_order' => 0]);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Build an Earthquake',
            'gameType' => 'fault_lab',
            'points' => 100,
            'lives' => 3,
        ], $overrides);
    }

    public function test_a_game_can_be_created_with_a_difficulty(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('curriculum.games.store', [$this->course->id, $this->session->id]), $this->payload(['difficulty' => 'moderate']))
            ->assertCreated()
            ->assertJson(['difficulty' => 'moderate']);

        $this->assertSame(GameDifficulty::Moderate, CourseGame::firstOrFail()->difficulty);
    }

    public function test_difficulty_is_optional(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('curriculum.games.store', [$this->course->id, $this->session->id]), $this->payload())
            ->assertCreated()
            ->assertJson(['difficulty' => null]);
    }

    public function test_difficulty_can_be_changed_and_cleared(): void
    {
        $game = CourseGame::create([
            'session_id' => $this->session->id, 'title' => 'Lab', 'game_type' => 'fault_lab',
            'points' => 100, 'lives' => 3, 'difficulty' => 'easy', 'config' => ['items' => []], 'sort_order' => 0,
        ]);

        $this->actingAs($this->admin)
            ->putJson(route('curriculum.games.update', [$this->course->id, $game->id]), $this->payload(['difficulty' => 'hard']))
            ->assertOk();
        $this->assertSame(GameDifficulty::Hard, $game->fresh()->difficulty);

        $this->actingAs($this->admin)
            ->putJson(route('curriculum.games.update', [$this->course->id, $game->id]), $this->payload(['difficulty' => null]))
            ->assertOk();
        $this->assertNull($game->fresh()->difficulty);
    }

    public function test_unknown_difficulty_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('curriculum.games.store', [$this->course->id, $this->session->id]), $this->payload(['difficulty' => 'extreme']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('difficulty');
    }

    public function test_curriculum_carries_the_difficulty(): void
    {
        CourseGame::create([
            'session_id' => $this->session->id, 'title' => 'Lab', 'game_type' => 'fault_lab',
            'points' => 100, 'lives' => 3, 'difficulty' => 'hard', 'config' => ['items' => []], 'sort_order' => 0,
        ]);

        $game = CurriculumController::formatCurriculum($this->course)[0]['items'][0]['games'][0];

        $this->assertSame('hard', $game['difficulty']);
    }

    public function test_earthquake_games_carry_their_tiers_in_course_order(): void
    {
        $this->seed(DemoDataSeeder::class);

        $tiers = CourseGame::where('game_type', '!=', 'quiz_quest')
            ->orderBy('sort_order')
            ->get()
            ->mapWithKeys(fn (CourseGame $game) => [$game->game_type => $game->difficulty?->value])
            ->all();

        $this->assertSame([
            'quake_tracker' => 'easy',
            'quake_ready' => 'easy',
            'fault_lab' => 'moderate',
            'shake_town' => 'moderate',
            'wave_tank' => 'hard',
            'ground_test' => 'hard',
        ], $tiers);
    }
}
