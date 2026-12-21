<?php

namespace App\Http\Controllers;

use App\Enums\GameDifficulty;
use App\Enums\QuizRole;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseContentItem;
use App\Models\CourseGame;
use App\Models\CourseLessonGroup;
use App\Models\CourseMeeting;
use App\Models\CourseModule;
use App\Models\CourseSession;
use App\Models\Question;
use App\Models\Quiz;
use App\Support\CourseNews;
use App\Support\QuizQuestions;
use App\Support\SimulationGames;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CurriculumController extends Controller
{
    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Ensure the authenticated user owns (or is admin of) the course.
     */
    private function authoriseCourse(int $courseId): Course
    {
        $user = auth()->user();
        $query = Course::query();

        if ($user->role !== 'admin') {
            if ($user->role === 'teacher' && ! $user->hasPermission('class_management')) {
                abort(403, 'You do not have permission to manage classes.');
            }
            $query->whereHas('teachers', fn ($q) => $q->where('users.id', $user->id));
        }

        return $query->findOrFail($courseId);
    }

    /**
     * Load and format the full curriculum for a course into the frontend shape.
     */
    public static function formatCurriculum(Course $course): array
    {
        $modules = CourseModule::with([
            'lessonGroups.sessions.contentItems',
            'lessonGroups.sessions.quizzes.questions.options',
            'lessonGroups.sessions.assignments',
            'lessonGroups.sessions.meetings',
            'lessonGroups.sessions.games',
            'sessions.contentItems',
            'sessions.quizzes.questions.options',
            'sessions.assignments',
            'sessions.meetings',
            'sessions.games',
        ])->where('course_id', $course->id)->orderBy('sort_order')->get();

        return $modules->map(function ($mod) {
            $items = [];

            // Merge direct sessions and lesson groups, then sort by sort_order
            $directSessions = $mod->sessions->map(fn ($s) => ['_sort' => $s->sort_order, '_type' => 'session', '_data' => $s]);
            $groups = $mod->lessonGroups->map(fn ($lg) => ['_sort' => $lg->sort_order, '_type' => 'lesson-group', '_data' => $lg]);
            $merged = $directSessions->merge($groups)->sortBy('_sort')->values();

            foreach ($merged as $entry) {
                if ($entry['_type'] === 'session') {
                    $items[] = self::formatSession($entry['_data']);
                } else {
                    $lg = $entry['_data'];
                    $items[] = [
                        'id' => 'lg-'.$lg->id,
                        'itemType' => 'lesson-group',
                        'title' => $lg->title,
                        'sessions' => $lg->sessions->sortBy('sort_order')->values()->map(fn ($s) => self::formatSession($s))->values()->toArray(),
                    ];
                }
            }

            return [
                'id' => 'module-'.$mod->id,
                'dbId' => $mod->id,
                'title' => $mod->title,
                'difficulty' => $mod->difficulty?->value,
                'items' => $items,
            ];
        })->values()->toArray();
    }

    /**
     * A quiz as the course player reads it, answer key included; strip it for students.
     *
     * @return array<string, mixed>
     */
    public static function formatQuiz(Quiz $q): array
    {
        return [
            'id' => 'quiz-'.$q->id,
            'dbId' => $q->id,
            'kind' => 'quiz',
            'title' => $q->title,
            'description' => $q->description ?? '',
            'timeLimit' => $q->time_limit,
            'questions' => $q->questions->map(fn (Question $question) => QuizQuestions::format($question))->values()->toArray(),
        ];
    }

    private static function formatSession(CourseSession $s): array
    {
        return [
            'id' => 'session-'.$s->id,
            'dbId' => $s->id,
            'itemType' => 'session',
            'title' => $s->title,
            'contents' => $s->contentItems->map(fn ($c) => [
                'id' => 'content-'.$c->id,
                'dbId' => $c->id,
                'type' => $c->type,
                'title' => $c->title,
                'description' => $c->description ?? '',
                'url' => self::contentDisplayUrl($c),
                'filename' => $c->filename ?? '',
                'pages' => $c->pages ?? [],
            ])->values()->toArray(),
            'assessments' => $s->quizzes
                ->map(fn ($q) => ['order' => $q->sort_order, 'item' => self::formatQuiz($q)])
                ->concat($s->assignments->map(fn ($a) => ['order' => $a->sort_order, 'item' => [
                    'id' => 'assignment-'.$a->id,
                    'dbId' => $a->id,
                    'kind' => 'assignment',
                    'title' => $a->title,
                    'instructions' => $a->description ?? '',
                    'dueDate' => $a->due_date?->format('Y-m-d') ?? '',
                    'maxScore' => $a->points ?? 100,
                ]]))
                ->sortBy('order')
                ->pluck('item')
                ->values()
                ->toArray(),
            'meetings' => $s->meetings->map(fn ($m) => [
                'id' => 'meeting-'.$m->id,
                'dbId' => $m->id,
                'title' => $m->title,
                'description' => $m->description ?? '',
                'meetLink' => $m->meet_link,
                'scheduledAt' => $m->scheduled_at->toIso8601String(),
                'timezone' => $m->timezone,
                'durationMinutes' => $m->duration_minutes,
            ])->values()->toArray(),
            'games' => $s->games->map(fn ($g) => self::formatGame($g))->values()->toArray(),
            'order' => self::lessonOrder($s),
        ];
    }

    /**
     * The ids of a lesson's items in the order students go through them. Ties (items
     * from before the shared order existed) fall back to materials, assessments,
     * meetings, then games.
     *
     * @return array<int, string>
     */
    private static function lessonOrder(CourseSession $s): array
    {
        $entry = fn (string $prefix, int $kind) => fn (Model $m) => ['id' => $prefix.$m->id, 'order' => $m->sort_order, 'kind' => $kind];

        return $s->contentItems->map($entry('content-', 0))
            ->concat($s->quizzes->map($entry('quiz-', 1)))
            ->concat($s->assignments->map($entry('assignment-', 2)))
            ->concat($s->meetings->map($entry('meeting-', 3)))
            ->concat($s->games->map($entry('game-', 4)))
            ->sortBy([['order', 'asc'], ['kind', 'asc']])
            ->pluck('id')
            ->values()
            ->all();
    }

    /**
     * @return array{id: string, dbId: int, title: string, description: string, gameType: string, points: int, lives: int, items: array<int, mixed>}
     */
    public static function formatGame(CourseGame $g): array
    {
        return [
            'id' => 'game-'.$g->id,
            'dbId' => $g->id,
            'title' => $g->title,
            'description' => $g->description ?? '',
            'gameType' => $g->game_type,
            'points' => $g->points,
            'lives' => $g->lives,
            'difficulty' => $g->difficulty?->value,
            'items' => $g->config['items'] ?? [],
        ];
    }

    // ─── Meetings ─────────────────────────────────────────────────────────────

    public function storeMeeting(Request $request, int $courseId, int $sessionId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $session = CourseSession::whereHas('module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($sessionId);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'meetLink' => 'required|string|max:2048',
            'scheduledAt' => 'required|date',
            'timezone' => 'required|string|max:64',
            'durationMinutes' => 'nullable|integer|min:1|max:1440',
        ]);

        $meeting = CourseMeeting::create([
            'session_id' => $session->id,
            'sort_order' => self::nextItemOrder($session),
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'meet_link' => $data['meetLink'],
            'scheduled_at' => $data['scheduledAt'],
            'timezone' => $data['timezone'],
            'duration_minutes' => $data['durationMinutes'] ?? null,
        ]);

        return response()->json([
            'id' => 'meeting-'.$meeting->id,
            'dbId' => $meeting->id,
            'title' => $meeting->title,
            'description' => $meeting->description ?? '',
            'meetLink' => $meeting->meet_link,
            'scheduledAt' => $meeting->scheduled_at->toIso8601String(),
            'timezone' => $meeting->timezone,
            'durationMinutes' => $meeting->duration_minutes,
        ], 201);
    }

    public function updateMeeting(Request $request, int $courseId, int $meetingId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $meeting = CourseMeeting::whereHas('session.module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($meetingId);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'meetLink' => 'required|string|max:2048',
            'scheduledAt' => 'required|date',
            'timezone' => 'required|string|max:64',
            'durationMinutes' => 'nullable|integer|min:1|max:1440',
        ]);

        $meeting->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'meet_link' => $data['meetLink'],
            'scheduled_at' => $data['scheduledAt'],
            'timezone' => $data['timezone'],
            'duration_minutes' => $data['durationMinutes'] ?? null,
        ]);

        return response()->json([
            'id' => 'meeting-'.$meeting->id,
            'dbId' => $meeting->id,
            'title' => $meeting->title,
            'description' => $meeting->description ?? '',
            'meetLink' => $meeting->meet_link,
            'scheduledAt' => $meeting->scheduled_at->toIso8601String(),
            'timezone' => $meeting->timezone,
            'durationMinutes' => $meeting->duration_minutes,
        ]);
    }

    public function destroyMeeting(int $courseId, int $meetingId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $meeting = CourseMeeting::whereHas('session.module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($meetingId);
        $meeting->delete();

        return response()->json(null, 204);
    }

    // ─── Games ────────────────────────────────────────────────────────────────

    /**
     * Simulation games carry their own fixed checkpoints, so they take no items.
     *
     * @return array<string, string>
     */
    private function gameValidationRules(Request $request): array
    {
        $rules = [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'gameType' => 'required|string|in:quiz_quest,memory_match,word_scramble,crossword,hangman,'.implode(',', SimulationGames::types()),
            'points' => 'required|integer|min:1|max:1000',
            'lives' => 'required|integer|min:0|max:50',
            'difficulty' => ['nullable', Rule::enum(GameDifficulty::class)],
        ];

        if (SimulationGames::isSimulation($request->input('gameType'))) {
            return $rules;
        }

        return $rules + [
            'items' => 'required|array|min:1|max:50',
            'items.*.prompt' => 'required|string|max:500',
            'items.*.answer' => 'required|string|max:255',
            'items.*.distractors' => 'nullable|array|max:5',
            'items.*.distractors.*' => 'nullable|string|max:255',
        ];
    }

    public function storeGame(Request $request, int $courseId, int $sessionId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $session = CourseSession::whereHas('module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($sessionId);

        $data = $request->validate($this->gameValidationRules($request));

        $game = CourseGame::create([
            'session_id' => $session->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'game_type' => $data['gameType'],
            'points' => $data['points'],
            'lives' => $data['lives'],
            'difficulty' => $data['difficulty'] ?? null,
            'config' => ['items' => $this->gameItems($data)],
            'sort_order' => self::nextItemOrder($session),
        ]);

        CourseNews::itemAdded($courseId, $game->title);

        return response()->json(self::formatGame($game), 201);
    }

    public function updateGame(Request $request, int $courseId, int $gameId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $game = CourseGame::whereHas('session.module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($gameId);

        $data = $request->validate($this->gameValidationRules($request));

        $game->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'game_type' => $data['gameType'],
            'points' => $data['points'],
            'lives' => $data['lives'],
            'difficulty' => $data['difficulty'] ?? null,
            'config' => ['items' => $this->gameItems($data)],
        ]);

        return response()->json(self::formatGame($game));
    }

    public function destroyGame(int $courseId, int $gameId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $game = CourseGame::whereHas('session.module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($gameId);
        $game->delete();

        return response()->json(null, 204);
    }

    /**
     * Simulation games score against fixed checkpoints; the rest use the teacher's items.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, array{prompt: string, answer: string, distractors: array<int, string>}>
     */
    private function gameItems(array $data): array
    {
        if (SimulationGames::isSimulation($data['gameType'])) {
            return SimulationGames::items($data['gameType']);
        }

        return $this->normaliseGameItems($data['items']);
    }

    /**
     * Strip empty distractors and re-key the validated item payload.
     *
     * @param  array<int, array{prompt: string, answer: string, distractors?: array<int, string|null>|null}>  $items
     * @return array<int, array{prompt: string, answer: string, distractors: array<int, string>}>
     */
    private function normaliseGameItems(array $items): array
    {
        return array_values(array_map(fn ($item) => [
            'prompt' => $item['prompt'],
            'answer' => $item['answer'],
            'distractors' => array_values(array_filter(
                $item['distractors'] ?? [],
                fn ($d) => is_string($d) && trim($d) !== '',
            )),
        ], $items));
    }

    // ─── Modules ──────────────────────────────────────────────────────────────

    public function storeModule(Request $request, int $courseId): JsonResponse
    {
        $course = $this->authoriseCourse($courseId);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'difficulty' => ['nullable', Rule::enum(GameDifficulty::class)],
        ]);

        $maxOrder = CourseModule::where('course_id', $course->id)->max('sort_order') ?? -1;

        $mod = CourseModule::create([
            'course_id' => $course->id,
            'title' => $data['title'],
            'difficulty' => $data['difficulty'] ?? null,
            'sort_order' => $maxOrder + 1,
        ]);

        return response()->json([
            'id' => 'module-'.$mod->id,
            'dbId' => $mod->id,
            'title' => $mod->title,
            'difficulty' => $mod->difficulty?->value,
            'items' => [],
        ], 201);
    }

    public function updateModule(Request $request, int $courseId, int $moduleId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $data = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'difficulty' => ['sometimes', 'nullable', Rule::enum(GameDifficulty::class)],
        ]);

        $mod = CourseModule::where('course_id', $courseId)->findOrFail($moduleId);
        $mod->update($data);

        return response()->json(['id' => 'module-'.$mod->id, 'title' => $mod->title, 'difficulty' => $mod->difficulty?->value]);
    }

    public function destroyModule(int $courseId, int $moduleId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $mod = CourseModule::where('course_id', $courseId)->findOrFail($moduleId);
        $mod->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Save a new order for the course's modules, given as module ids from first to last.
     */
    public function reorderModules(Request $request, int $courseId): JsonResponse
    {
        $course = $this->authoriseCourse($courseId);
        $data = $request->validate([
            'modules' => 'required|array',
            'modules.*' => 'required|integer|distinct',
        ]);

        $owned = CourseModule::where('course_id', $course->id)->whereIn('id', $data['modules'])->pluck('id')->all();
        if (count($owned) !== count($data['modules'])) {
            throw ValidationException::withMessages(['modules' => 'Every module must belong to this course.']);
        }

        foreach ($data['modules'] as $order => $moduleId) {
            CourseModule::where('id', $moduleId)->update(['sort_order' => $order]);
        }

        return response()->json(['ok' => true]);
    }

    public function reorderModuleItems(Request $request, int $courseId, int $moduleId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $data = $request->validate([
            'items' => 'required|array',
            'items.*.id' => 'required|integer',
            'items.*.type' => 'required|string|in:session,lesson-group',
            'items.*.order' => 'required|integer',
        ]);

        foreach ($data['items'] as $entry) {
            if ($entry['type'] === 'session') {
                CourseSession::where('module_id', $moduleId)->where('id', $entry['id'])->update(['sort_order' => $entry['order']]);
            } else {
                CourseLessonGroup::where('module_id', $moduleId)->where('id', $entry['id'])->update(['sort_order' => $entry['order']]);
            }
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Put a lesson's items in a new order. Materials, quizzes, assignments, meetings
     * and games share one order, so a game can come before a reading. Every item in
     * the lesson must be listed exactly once, by its course-player id ('game-3').
     */
    public function reorderSessionItems(Request $request, int $courseId, int $sessionId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $session = CourseSession::whereHas('module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($sessionId);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'string', 'distinct'],
        ]);

        $items = self::lessonItems($session);
        $ids = collect($data['ids']);

        if ($ids->count() !== $items->count() || $ids->diff($items->keys())->isNotEmpty()) {
            throw ValidationException::withMessages([
                'ids' => 'This lesson changed since you opened it. Reload the page and try again.',
            ]);
        }

        $ids->values()->each(fn (string $id, int $position) => $items[$id]->update(['sort_order' => $position]));

        return response()->json(['ok' => true]);
    }

    /**
     * Every item in a lesson, keyed by its course-player id.
     *
     * @return Collection<string, Model>
     */
    private static function lessonItems(CourseSession $session): Collection
    {
        return collect()
            ->union($session->contentItems()->get()->keyBy(fn ($c) => 'content-'.$c->id))
            ->union($session->quizzes()->get()->keyBy(fn ($q) => 'quiz-'.$q->id))
            ->union($session->assignments()->get()->keyBy(fn ($a) => 'assignment-'.$a->id))
            ->union($session->meetings()->get()->keyBy(fn ($m) => 'meeting-'.$m->id))
            ->union($session->games()->get()->keyBy(fn ($g) => 'game-'.$g->id));
    }

    /** New items go to the end of the lesson. */
    private static function nextItemOrder(CourseSession $session): int
    {
        $items = self::lessonItems($session);

        return $items->isEmpty() ? 0 : (int) $items->max('sort_order') + 1;
    }

    // ─── Sessions (direct on module) ──────────────────────────────────────────

    public function storeSession(Request $request, int $courseId, int $moduleId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        CourseModule::where('course_id', $courseId)->findOrFail($moduleId);

        $data = $request->validate(['title' => 'required|string|max:255']);
        $maxOrder = CourseSession::where('module_id', $moduleId)->whereNull('lesson_group_id')->max('sort_order') ?? -1;

        $session = CourseSession::create([
            'module_id' => $moduleId,
            'lesson_group_id' => null,
            'title' => $data['title'],
            'sort_order' => $maxOrder + 1,
        ]);

        return response()->json([
            'id' => 'session-'.$session->id,
            'dbId' => $session->id,
            'itemType' => 'session',
            'title' => $session->title,
            'contents' => [],
            'assessments' => [],
            'meetings' => [],
        ], 201);
    }

    public function updateSession(Request $request, int $courseId, int $sessionId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $data = $request->validate(['title' => 'required|string|max:255']);

        $session = CourseSession::whereHas('module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($sessionId);
        $session->update(['title' => $data['title']]);

        return response()->json(['id' => 'session-'.$session->id, 'title' => $session->title]);
    }

    public function destroySession(int $courseId, int $sessionId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $session = CourseSession::whereHas('module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($sessionId);
        $session->delete();

        return response()->json(['ok' => true]);
    }

    // ─── Lesson Groups ────────────────────────────────────────────────────────

    public function storeLessonGroup(Request $request, int $courseId, int $moduleId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        CourseModule::where('course_id', $courseId)->findOrFail($moduleId);

        $data = $request->validate(['title' => 'required|string|max:255']);
        $maxOrder = CourseLessonGroup::where('module_id', $moduleId)->max('sort_order') ?? -1;

        $group = CourseLessonGroup::create([
            'module_id' => $moduleId,
            'title' => $data['title'],
            'sort_order' => $maxOrder + 1,
        ]);

        return response()->json([
            'id' => 'lg-'.$group->id,
            'dbId' => $group->id,
            'itemType' => 'lesson-group',
            'title' => $group->title,
            'sessions' => [],
        ], 201);
    }

    public function updateLessonGroup(Request $request, int $courseId, int $groupId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $data = $request->validate(['title' => 'required|string|max:255']);

        $group = CourseLessonGroup::whereHas('module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($groupId);
        $group->update(['title' => $data['title']]);

        return response()->json(['id' => 'lg-'.$group->id, 'title' => $group->title]);
    }

    public function destroyLessonGroup(int $courseId, int $groupId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $group = CourseLessonGroup::whereHas('module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($groupId);
        $group->delete();

        return response()->json(['ok' => true]);
    }

    // ─── Sessions inside a Lesson Group ───────────────────────────────────────

    public function storeGroupSession(Request $request, int $courseId, int $groupId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $group = CourseLessonGroup::whereHas('module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($groupId);

        $data = $request->validate(['title' => 'required|string|max:255']);
        $maxOrder = CourseSession::where('lesson_group_id', $group->id)->max('sort_order') ?? -1;

        $session = CourseSession::create([
            'module_id' => $group->module_id,
            'lesson_group_id' => $group->id,
            'title' => $data['title'],
            'sort_order' => $maxOrder + 1,
        ]);

        return response()->json([
            'id' => 'session-'.$session->id,
            'dbId' => $session->id,
            'itemType' => 'session',
            'title' => $session->title,
            'contents' => [],
            'assessments' => [],
            'meetings' => [],
        ], 201);
    }

    public function reorderGroupSessions(Request $request, int $courseId, int $groupId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        CourseLessonGroup::whereHas('module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($groupId);

        $data = $request->validate([
            'sessions' => 'required|array',
            'sessions.*.id' => 'required|integer',
            'sessions.*.order' => 'required|integer',
        ]);

        foreach ($data['sessions'] as $entry) {
            CourseSession::where('lesson_group_id', $groupId)->where('id', $entry['id'])->update(['sort_order' => $entry['order']]);
        }

        return response()->json(['ok' => true]);
    }

    // ─── Content Items ────────────────────────────────────────────────────────

    /**
     * Store an uploaded file on the public disk and return the relative path (without "/storage/" prefix).
     *
     * Works around a Windows/Symfony quirk where `$file->store()` can fail with "Path must not be empty"
     * because `UploadedFile::getRealPath()` returns false on the SAPI-provided temp file.
     */
    private static function storeUploadedFile(\Illuminate\Http\UploadedFile $file, string $folder): string
    {
        $extension = $file->getClientOriginalExtension();
        $name = \Illuminate\Support\Str::random(40).($extension !== '' ? '.'.$extension : '');

        $destinationDir = storage_path('app/public/'.$folder);
        if (! is_dir($destinationDir)) {
            mkdir($destinationDir, 0755, true);
        }

        $file->move($destinationDir, $name);

        return $folder.'/'.$name;
    }

    /**
     * Resolve the URL the frontend should use to display a content item.
     * External links live in `url`; uploaded files live in `file_path`.
     */
    private static function contentDisplayUrl(CourseContentItem $item): string
    {
        if ($item->url) {
            return $item->url;
        }

        if ($item->file_path) {
            return '/storage/'.ltrim($item->file_path, '/');
        }

        return '';
    }

    /**
     * Delete the uploaded file backing a content item, if any. Handles both the
     * current `file_path` convention and legacy rows that stored the path in `url`.
     */
    private static function deleteContentFile(CourseContentItem $item): void
    {
        if ($item->file_path) {
            \Storage::disk('public')->delete($item->file_path);
        } elseif ($item->url && str_starts_with($item->url, '/storage/course-content/')) {
            \Storage::disk('public')->delete(str_replace('/storage/', '', $item->url));
        }
    }

    private static function contentFolder(string $type): string
    {
        return match ($type) {
            'pdf' => 'course-content/pdf',
            'word' => 'course-content/word',
            'video' => 'course-content/video',
            'flipbook' => 'course-content/flipbook',
            default => 'course-content/misc',
        };
    }

    private static function allowedMimes(string $type): array
    {
        return match ($type) {
            'pdf' => ['application/pdf'],
            'word' => [
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/msword',
            ],
            'video' => ['video/mp4', 'video/webm', 'video/ogg', 'video/quicktime'],
            default => [],
        };
    }

    private static function allowedExtensions(string $type): array
    {
        return match ($type) {
            'pdf' => ['pdf'],
            'word' => ['doc', 'docx'],
            'video' => ['mp4', 'webm', 'ogg', 'mov'],
            default => [],
        };
    }

    /**
     * Returns true if the uploaded file is acceptable for the given content type.
     * Uses extension primarily, with MIME (server-detected, then client-reported) as a hint.
     * Resilient to Windows quirks where `getMimeType()` can throw because `getRealPath()` is empty.
     */
    private static function uploadMatchesType(\Illuminate\Http\UploadedFile $file, string $type): bool
    {
        $allowedExt = self::allowedExtensions($type);
        $allowedMime = self::allowedMimes($type);

        $ext = strtolower($file->getClientOriginalExtension());
        if (! empty($allowedExt) && in_array($ext, $allowedExt, true)) {
            return true;
        }

        try {
            $mime = $file->getMimeType();
        } catch (\Throwable $e) {
            $mime = null;
        }
        if ($mime !== null && in_array($mime, $allowedMime, true)) {
            return true;
        }

        $clientMime = $file->getClientMimeType();
        if ($clientMime && in_array($clientMime, $allowedMime, true)) {
            return true;
        }

        return false;
    }

    /** Page backgrounds the flipbook editor offers (mirrors FLIPBOOK_BACKGROUNDS in flipbook-types.ts). */
    private const FLIPBOOK_BACKGROUNDS = ['paper', 'white', 'sky', 'mint', 'lemon', 'blush', 'lavender', 'lined', 'grid', 'dots', 'sky-fade', 'sunrise'];

    /**
     * Validation rules for the pages of a flipbook content item.
     *
     * @return array<string, string>
     */
    private static function flipbookPageRules(string $pagesRule): array
    {
        return [
            'pages' => $pagesRule,
            'pages.*.id' => 'nullable|string|max:64',
            'pages.*.layout' => 'required|string|in:text,image-right,image-top,two-images,image-full',
            'pages.*.heading' => 'nullable|string|max:255',
            'pages.*.body' => 'nullable|string|max:20000',
            'pages.*.highlight' => 'nullable|string|max:500',
            'pages.*.images' => 'nullable|array|max:2',
            'pages.*.images.*.url' => 'required|string|max:2048|starts_with:/storage/course-content/flipbook/',
            'pages.*.images.*.caption' => 'nullable|string|max:255',
            'pages.*.background' => 'nullable|string|in:'.implode(',', self::FLIPBOOK_BACKGROUNDS),
            'pages.*.spacing' => 'nullable|string|in:single,normal,relaxed,double',
        ];
    }

    /**
     * Normalise validated flipbook pages into the stored shape, keeping only safe rich-text markup.
     *
     * @param  array<int, array<string, mixed>>  $pages
     * @return array<int, array{id: string, layout: string, heading: string, body: string, highlight: string, background: string, images: array<int, array{url: string, caption: string}>}>
     */
    private static function normaliseFlipbookPages(array $pages): array
    {
        return array_values(array_map(fn (array $page) => [
            'id' => (string) ($page['id'] ?? \Illuminate\Support\Str::random(10)),
            'layout' => $page['layout'],
            'heading' => trim((string) ($page['heading'] ?? '')),
            'body' => self::sanitiseRichText((string) ($page['body'] ?? '')),
            'highlight' => trim((string) ($page['highlight'] ?? '')),
            'background' => (string) ($page['background'] ?? 'paper'),
            'spacing' => (string) ($page['spacing'] ?? 'normal'),
            'images' => array_values(array_map(fn (array $image) => [
                'url' => $image['url'],
                'caption' => trim((string) ($image['caption'] ?? '')),
            ], $page['images'] ?? [])),
        ], $pages));
    }

    /**
     * Clean editor HTML to the allow-list the flipbook editor produces (formatting, pictures, text styles).
     */
    private static function sanitiseRichText(string $html): string
    {
        return \App\Support\RichTextSanitizer::flipbook($html);
    }

    /**
     * Delete the uploaded images used by a flipbook's pages.
     */
    private static function deleteFlipbookImages(CourseContentItem $item): void
    {
        foreach ($item->pages ?? [] as $page) {
            $urls = [
                ...array_map(fn ($image) => (string) ($image['url'] ?? ''), $page['images'] ?? []),
                ...\App\Support\RichTextSanitizer::imageUrls((string) ($page['body'] ?? '')),
            ];
            foreach ($urls as $url) {
                $path = str_replace('/storage/', '', $url);
                if (str_starts_with($path, 'course-content/flipbook/')) {
                    \Storage::disk('public')->delete($path);
                }
            }
        }
    }

    public function uploadFlipbookImage(Request $request, int $courseId): JsonResponse
    {
        $this->authoriseCourse($courseId);

        $request->validate([
            'image' => 'required|file|mimes:jpg,jpeg,png,webp,gif|max:8192',
        ]);

        $path = self::storeUploadedFile($request->file('image'), self::contentFolder('flipbook'));

        return response()->json(['url' => '/storage/'.$path], 201);
    }

    public function storeContent(Request $request, int $courseId, int $sessionId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $session = CourseSession::whereHas('module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($sessionId);

        $data = $request->validate([
            'type' => 'required|string|in:pdf,word,video,youtube,flipbook',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'url' => 'nullable|string|max:2048',
            'file' => 'nullable|file|max:524288',
            ...self::flipbookPageRules('required_if:type,flipbook|array|min:1|max:200'),
        ]);

        $pages = $data['type'] === 'flipbook' ? self::normaliseFlipbookPages($data['pages']) : null;

        $url = $pages === null ? ($data['url'] ?? null) : null;
        $filename = null;
        $filePath = null;
        $fileSize = null;

        if ($pages === null && $request->hasFile('file')) {
            $file = $request->file('file');
            if (! self::uploadMatchesType($file, $data['type'])) {
                return response()->json(['message' => 'Invalid file type for content type "'.$data['type'].'".'], 422);
            }
            $fileSize = $file->getSize();
            $filename = $file->getClientOriginalName();
            $filePath = self::storeUploadedFile($file, self::contentFolder($data['type']));
            $url = null;
        }

        $item = CourseContentItem::create([
            'session_id' => $session->id,
            'type' => $data['type'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'url' => $url,
            'filename' => $filename,
            'file_path' => $filePath,
            'file_size' => $fileSize,
            'sort_order' => self::nextItemOrder($session),
            'pages' => $pages,
        ]);

        CourseNews::itemAdded($courseId, $item->title);

        return response()->json([
            'id' => 'content-'.$item->id,
            'dbId' => $item->id,
            'type' => $item->type,
            'title' => $item->title,
            'description' => $item->description ?? '',
            'url' => self::contentDisplayUrl($item),
            'filename' => $item->filename ?? '',
            'pages' => $item->pages ?? [],
        ], 201);
    }

    public function updateContent(Request $request, int $courseId, int $contentId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $item = CourseContentItem::whereHas('session.module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($contentId);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'url' => 'nullable|string|max:2048',
            'file' => 'nullable|file|max:524288',
            ...self::flipbookPageRules($item->type === 'flipbook' ? 'required|array|min:1|max:200' : 'prohibited'),
        ]);

        if ($item->type === 'flipbook') {
            $pages = self::normaliseFlipbookPages($data['pages']);
            $keptUrls = collect($pages)->pluck('images')->flatten(1)->pluck('url')->all();
            foreach ($item->pages ?? [] as $oldPage) {
                foreach ($oldPage['images'] ?? [] as $oldImage) {
                    $oldUrl = (string) ($oldImage['url'] ?? '');
                    if (! in_array($oldUrl, $keptUrls, true) && str_starts_with($oldUrl, '/storage/course-content/flipbook/')) {
                        \Storage::disk('public')->delete(str_replace('/storage/', '', $oldUrl));
                    }
                }
            }

            $item->update([
                'title' => $data['title'],
                'description' => $data['description'] ?? $item->description,
                'pages' => $pages,
            ]);

            return response()->json([
                'id' => 'content-'.$item->id,
                'dbId' => $item->id,
                'type' => $item->type,
                'title' => $item->title,
                'description' => $item->description ?? '',
                'url' => '',
                'filename' => '',
                'pages' => $item->pages,
            ]);
        }

        $url = $data['url'] ?? $item->url;
        $filename = $item->filename;
        $filePath = $item->file_path;
        $fileSize = $item->file_size;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            if (! self::uploadMatchesType($file, $item->type)) {
                return response()->json(['message' => 'Invalid file type for content type "'.$item->type.'".'], 422);
            }
            self::deleteContentFile($item);
            $fileSize = $file->getSize();
            $filename = $file->getClientOriginalName();
            $filePath = self::storeUploadedFile($file, self::contentFolder($item->type));
            $url = null;
        }

        $item->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? $item->description,
            'url' => $url,
            'filename' => $filename,
            'file_path' => $filePath,
            'file_size' => $fileSize,
        ]);

        return response()->json([
            'id' => 'content-'.$item->id,
            'dbId' => $item->id,
            'type' => $item->type,
            'title' => $item->title,
            'description' => $item->description ?? '',
            'url' => self::contentDisplayUrl($item),
            'filename' => $item->filename ?? '',
            'pages' => $item->pages ?? [],
        ]);
    }

    public function destroyContent(int $courseId, int $contentId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $item = CourseContentItem::whereHas('session.module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($contentId);

        self::deleteContentFile($item);
        self::deleteFlipbookImages($item);

        $item->delete();

        return response()->json(['ok' => true]);
    }

    // ─── Quizzes ──────────────────────────────────────────────────────────────

    public function storeQuiz(Request $request, int $courseId, int $sessionId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $session = CourseSession::whereHas('module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($sessionId);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            ...QuizQuestions::rules(),
        ]);
        QuizQuestions::check($data['questions'] ?? []);

        $quiz = Quiz::create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'course_id' => $courseId,
            'session_id' => $session->id,
            'teacher_id' => auth()->id(),
            'status' => 'draft',
            'sort_order' => self::nextItemOrder($session),
        ]);
        QuizQuestions::replace($quiz, $data['questions'] ?? []);

        CourseNews::itemAdded($courseId, $quiz->title);

        return response()->json(self::formatQuiz($quiz->load('questions.options')), 201);
    }

    /**
     * Create the course's pre-test or post-test. They belong to the course, not a
     * lesson, and a course has at most one of each. Only the first pre-test attempt
     * places the student, so each test allows one attempt.
     */
    public function storeTest(Request $request, int $courseId): JsonResponse
    {
        $this->authoriseCourse($courseId);

        $data = $request->validate([
            'role' => ['required', Rule::in([QuizRole::Pretest->value, QuizRole::Posttest->value])],
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            ...QuizQuestions::rules(),
        ], [
            'role.in' => 'Choose a pre-test or a post-test.',
        ]);

        QuizQuestions::check($data['questions'] ?? []);
        $role = QuizRole::from($data['role']);

        if (Quiz::where('course_id', $courseId)->where('role', $role)->exists()) {
            throw ValidationException::withMessages([
                'role' => $role === QuizRole::Pretest
                    ? 'This course already has a Pre-Test. Edit it from the course path instead.'
                    : 'This course already has a Post-Test. Edit it from the course path instead.',
            ]);
        }

        $quiz = Quiz::create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'course_id' => $courseId,
            'session_id' => null,
            'teacher_id' => auth()->id(),
            'attempts_allowed' => 1,
            'status' => 'published',
            'role' => $role,
        ]);

        QuizQuestions::replace($quiz, $data['questions'] ?? []);

        CourseNews::itemAdded($courseId, $quiz->title);

        return response()->json(self::formatQuiz($quiz->load('questions.options')), 201);
    }

    public function updateQuiz(Request $request, int $courseId, int $quizId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $quiz = Quiz::where('course_id', $courseId)->findOrFail($quizId);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            ...QuizQuestions::rules(),
        ]);
        QuizQuestions::check($data['questions'] ?? []);

        $quiz->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
        ]);
        QuizQuestions::replace($quiz, $data['questions'] ?? []);

        return response()->json(self::formatQuiz($quiz->load('questions.options')));
    }

    public function destroyQuiz(int $courseId, int $quizId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $quiz = Quiz::where('course_id', $courseId)->findOrFail($quizId);
        $quiz->questions()->each(fn ($q) => $q->options()->delete());
        $quiz->questions()->delete();
        $quiz->delete();

        return response()->json(['ok' => true]);
    }

    // ─── Assignments ──────────────────────────────────────────────────────────

    public function storeAssignment(Request $request, int $courseId, int $sessionId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $session = CourseSession::whereHas('module', fn ($q) => $q->where('course_id', $courseId))->findOrFail($sessionId);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'instructions' => 'nullable|string',
            'dueDate' => 'nullable|date',
            'maxScore' => 'nullable|integer|min:1',
        ]);

        $assignment = Assignment::create([
            'title' => $data['title'],
            'description' => $data['instructions'] ?? null,
            'course_id' => $courseId,
            'session_id' => $session->id,
            'teacher_id' => auth()->id(),
            'assignment_type' => 'submission',
            'points' => $data['maxScore'] ?? 100,
            'due_date' => $data['dueDate'] ?? null,
            'status' => 'draft',
            'sort_order' => self::nextItemOrder($session),
        ]);

        CourseNews::itemAdded($courseId, $assignment->title);

        return response()->json([
            'id' => 'assignment-'.$assignment->id,
            'dbId' => $assignment->id,
            'kind' => 'assignment',
            'title' => $assignment->title,
            'instructions' => $assignment->description ?? '',
            'dueDate' => $assignment->due_date?->format('Y-m-d') ?? '',
            'maxScore' => $assignment->points ?? 100,
        ], 201);
    }

    public function updateAssignment(Request $request, int $courseId, int $assignmentId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $assignment = Assignment::where('course_id', $courseId)->findOrFail($assignmentId);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'instructions' => 'nullable|string',
            'dueDate' => 'nullable|date',
            'maxScore' => 'nullable|integer|min:1',
        ]);

        $assignment->update([
            'title' => $data['title'],
            'description' => $data['instructions'] ?? null,
            'points' => $data['maxScore'] ?? 100,
            'due_date' => $data['dueDate'] ?? null,
        ]);

        return response()->json([
            'id' => 'assignment-'.$assignment->id,
            'dbId' => $assignment->id,
            'kind' => 'assignment',
            'title' => $assignment->title,
            'instructions' => $assignment->description ?? '',
            'dueDate' => $assignment->due_date?->format('Y-m-d') ?? '',
            'maxScore' => $assignment->points ?? 100,
        ]);
    }

    public function destroyAssignment(int $courseId, int $assignmentId): JsonResponse
    {
        $this->authoriseCourse($courseId);
        $assignment = Assignment::where('course_id', $courseId)->findOrFail($assignmentId);
        $assignment->delete();

        return response()->json(['ok' => true]);
    }
}
