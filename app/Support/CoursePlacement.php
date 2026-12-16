<?php

namespace App\Support;

use App\Enums\GameDifficulty;
use App\Enums\QuizRole;
use App\Models\CourseModule;
use App\Models\Quiz;
use App\Models\QuizAttempt;

/**
 * A course with a pre-test places each student at a level from their first
 * pre-test score, and opens the game modules at that difficulty and below:
 * 0–33.33% (0–10 of 30) is Beginning → Easy, 36.67–66.67% (11–20) is
 * Developing → Easy and Moderate, and 70–100% (21–30) is Proficient → all three.
 */
class CoursePlacement
{
    /**
     * @return array{taken: bool, score: float|null, level: string|null}|null Null when the course has no pre-test.
     */
    public static function forStudent(int $courseId, int $userId): ?array
    {
        $pretestId = Quiz::where('course_id', $courseId)->where('role', QuizRole::Pretest)->value('id');

        if ($pretestId === null) {
            return null;
        }

        $score = QuizAttempt::where('quiz_id', $pretestId)
            ->where('user_id', $userId)
            ->whereNotNull('score')
            ->orderBy('attempt_number')
            ->value('score');

        return [
            'taken' => $score !== null,
            'score' => $score === null ? null : (float) $score,
            'level' => $score === null ? null : self::levelFor((float) $score)->value,
        ];
    }

    /**
     * Scores are stored rounded to two decimals, so the small margin keeps 10/30
     * (33.33%) and 20/30 (66.67%) in the lower band.
     */
    public static function levelFor(float $percent): GameDifficulty
    {
        return match (true) {
            $percent <= 100 / 3 + 0.01 => GameDifficulty::Easy,
            $percent <= 200 / 3 + 0.01 => GameDifficulty::Moderate,
            default => GameDifficulty::Hard,
        };
    }

    private static function rank(GameDifficulty $difficulty): int
    {
        return array_search($difficulty, GameDifficulty::cases(), true);
    }

    /**
     * Whether the student may open this module. Modules without a difficulty, and
     * every module in a course without a pre-test, are always open.
     *
     * @param  array{taken: bool, score: float|null, level: string|null}|null  $placement
     */
    public static function opens(?array $placement, CourseModule $module): bool
    {
        if ($placement === null || $module->difficulty === null) {
            return true;
        }

        if ($placement['level'] === null) {
            return false;
        }

        return self::rank($module->difficulty) <= self::rank(GameDifficulty::from($placement['level']));
    }
}
