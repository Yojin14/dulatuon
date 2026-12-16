<?php

namespace App\Support;

use App\Enums\QuizRole;
use App\Http\Controllers\CurriculumController;
use App\Models\CourseModule;
use App\Models\Quiz;
use App\Models\StudentContentProgress;
use App\Models\User;

/**
 * A course's pre-test and post-test sit outside its modules, as gates before and
 * after the course. The pre-test is always open. The post-test opens once the
 * student has taken the pre-test, finished every reading, and cleared every game
 * their pre-test level opened.
 */
class CourseGates
{
    /**
     * @return array{pretest: array<string, mixed>|null, posttest: array<string, mixed>|null}
     */
    public static function forCourse(int $courseId): array
    {
        $quizzes = Quiz::where('course_id', $courseId)
            ->whereIn('role', [QuizRole::Pretest, QuizRole::Posttest])
            ->with('questions.options')
            ->get()
            ->keyBy(fn (Quiz $quiz) => $quiz->role->value);

        return [
            'pretest' => $quizzes->has('pretest') ? CurriculumController::formatQuiz($quizzes['pretest']) : null,
            'posttest' => $quizzes->has('posttest') ? CurriculumController::formatQuiz($quizzes['posttest']) : null,
        ];
    }

    /**
     * @return array{open: bool, pretestTaken: bool, readingsLeft: int, gamesLeft: int}
     */
    public static function posttestRequirements(int $courseId, int $userId): array
    {
        $placement = CoursePlacement::forStudent($courseId, $userId);

        $sessions = CourseModule::where('course_id', $courseId)
            ->with(['allSessions.contentItems:id,session_id', 'allSessions.games:id,session_id'])
            ->get()
            ->filter(fn (CourseModule $module) => CoursePlacement::opens($placement, $module))
            ->flatMap->allSessions;

        $contentIds = $sessions->flatMap->contentItems->pluck('id')->all();
        $gameIds = $sessions->flatMap->games->pluck('id')->all();

        $readingsDone = StudentContentProgress::where('user_id', $userId)
            ->whereIn('content_id', $contentIds)
            ->whereNotNull('completed_at')
            ->count();

        $pretestTaken = $placement === null || $placement['taken'];
        $readingsLeft = count($contentIds) - $readingsDone;
        $gamesLeft = count($gameIds) - count(StudentProgress::clearedGames($userId, $gameIds));

        return [
            'open' => $pretestTaken && $readingsLeft === 0 && $gamesLeft === 0,
            'pretestTaken' => $pretestTaken,
            'readingsLeft' => $readingsLeft,
            'gamesLeft' => $gamesLeft,
        ];
    }

    /**
     * Staff can always open a quiz; a student cannot open a post-test before its requirements are met.
     */
    public static function allows(User $user, Quiz $quiz): bool
    {
        if ($user->role !== 'student' || $quiz->role !== QuizRole::Posttest) {
            return true;
        }

        return self::posttestRequirements($quiz->course_id, $user->id)['open'];
    }
}
