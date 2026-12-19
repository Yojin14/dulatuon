<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\Quiz;
use App\Support\CourseGates;
use App\Support\QuizQuestions;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class QuizTakeController extends Controller
{
    /**
     * The full-page quiz, opened in its own tab from the course player.
     * Students take it; the course's teachers and admins can look through it without saving.
     */
    public function __invoke(Request $request, int $courseId, int $quizId): Response
    {
        $user = $request->user();
        $course = Course::findOrFail($courseId);

        if ($user->role === 'teacher') {
            abort_unless($course->teachers()->where('users.id', $user->id)->exists(), 403);
        } elseif ($user->role !== 'admin') {
            Enrollment::where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->where('status', 'active')
                ->firstOrFail();
        }

        $quiz = Quiz::where('course_id', $course->id)->with('questions.options')->findOrFail($quizId);
        abort_unless(CourseGates::allows($user, $quiz), 403, 'The Post-Test opens once you finish the course.');
        $isPreview = $user->role !== 'student';

        return Inertia::render('quizzes/take', [
            'course' => ['id' => $course->id, 'title' => $course->title],
            'quiz' => [
                'id' => 'quiz-'.$quiz->id,
                'dbId' => $quiz->id,
                'kind' => 'quiz',
                'title' => $quiz->title,
                'description' => $quiz->description ?? '',
                'timeLimit' => $quiz->time_limit,
                // Students are graded on the server; only a preview grades in the browser.
                'questions' => $quiz->questions
                    ->map(fn (Question $question) => QuizQuestions::format($question, withAnswerKey: $isPreview))
                    ->values()->all(),
            ],
            'isPreview' => $isPreview,
        ]);
    }
}
