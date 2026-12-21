<?php

namespace App\Support;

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
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A course's content saved to a folder (course.json plus the uploaded files it uses),
 * so a seeder can build the same course on another machine.
 *
 * Only content travels: modules, lesson groups, lessons, materials, quizzes with their
 * answer keys, assignments, games, meetings and the Pre-Test and Post-Test. Students,
 * enrollments, attempts and grades stay behind. Teachers are matched by email.
 */
class CourseSnapshot
{
    public const VERSION = 1;

    /** Columns that belong to this database only. Every `*_id` column is dropped too. */
    private const LOCAL_COLUMNS = ['id', 'created_at', 'updated_at', 'rating', 'number_of_questions'];

    /** An uploaded file, as the app links to it. */
    private const STORAGE_URL_PATTERN = '#/storage/([A-Za-z0-9_\-./]+\.[A-Za-z0-9]+)#';

    /**
     * Save a course to a folder, replacing what was there.
     *
     * @return array{modules: int, lessons: int, files: int, missing: array<int, string>}
     */
    public static function export(Course $course, string $directory): array
    {
        $course->load([
            'teachers',
            'modules.lessonGroups',
            'modules.allSessions.contentItems',
            'modules.allSessions.quizzes.questions.options',
            'modules.allSessions.assignments',
            'modules.allSessions.games',
            'modules.allSessions.meetings',
        ]);

        $snapshot = [
            'version' => self::VERSION,
            'exported_at' => now()->toIso8601String(),
            'course' => self::attributes($course),
            'instructor' => $course->instructor_id ? User::find($course->instructor_id)?->email : null,
            'teachers' => $course->teachers->map(fn (User $teacher) => [
                'name' => $teacher->name,
                'firstname' => $teacher->firstname,
                'lastname' => $teacher->lastname,
                'email' => $teacher->email,
            ])->values()->all(),
            'tests' => Quiz::query()
                ->where('course_id', $course->id)
                ->whereNull('session_id')
                ->whereIn('role', ['pretest', 'posttest'])
                ->with('questions.options')
                ->get()
                ->map(fn (Quiz $quiz) => self::quiz($quiz))
                ->all(),
            'modules' => $course->modules->map(function (CourseModule $module) {
                $groupIds = $module->lessonGroups->pluck('id')->values();

                return self::attributes($module) + [
                    'groups' => $module->lessonGroups->map(fn (CourseLessonGroup $group) => self::attributes($group))->all(),
                    'lessons' => $module->allSessions->map(fn (CourseSession $session) => self::attributes($session) + [
                        'group' => $session->lesson_group_id === null ? null : $groupIds->search($session->lesson_group_id),
                        'materials' => $session->contentItems->map(fn (CourseContentItem $item) => self::attributes($item))->all(),
                        'quizzes' => $session->quizzes->map(fn (Quiz $quiz) => self::quiz($quiz))->all(),
                        'assignments' => $session->assignments->map(fn (Assignment $assignment) => self::attributes($assignment))->all(),
                        'games' => $session->games->map(fn (CourseGame $game) => self::attributes($game))->all(),
                        'meetings' => $session->meetings->map(fn (CourseMeeting $meeting) => self::attributes($meeting))->all(),
                    ])->all(),
                ];
            })->all(),
        ];

        File::deleteDirectory($directory.'/files');
        File::ensureDirectoryExists($directory);

        $copied = [];
        $missing = [];
        foreach (self::filesUsedBy($snapshot) as $path) {
            if (! Storage::disk('public')->exists($path)) {
                $missing[] = $path;

                continue;
            }
            File::ensureDirectoryExists(dirname($directory.'/files/'.$path));
            File::put($directory.'/files/'.$path, Storage::disk('public')->get($path));
            $copied[] = $path;
        }
        $snapshot['files'] = $copied;

        File::put(
            $directory.'/course.json',
            json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n",
        );

        return [
            'modules' => count($snapshot['modules']),
            'lessons' => collect($snapshot['modules'])->sum(fn (array $module) => count($module['lessons'])),
            'files' => count($copied),
            'missing' => $missing,
        ];
    }

    /**
     * Read a saved course.
     *
     * @return array<string, mixed>
     */
    public static function load(string $directory): array
    {
        return json_decode(File::get($directory.'/course.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Build a saved course. Returns null, changing nothing, when a course with its code
     * already exists.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public static function import(array $snapshot, string $directory): ?Course
    {
        if (Course::query()->where('course_code', $snapshot['course']['course_code'])->exists()) {
            return null;
        }

        return DB::transaction(function () use ($snapshot, $directory): Course {
            foreach ($snapshot['files'] ?? [] as $path) {
                if (File::exists($directory.'/files/'.$path)) {
                    Storage::disk('public')->put($path, File::get($directory.'/files/'.$path));
                }
            }

            $teachers = collect($snapshot['teachers'] ?? [])->map(fn (array $teacher) => User::query()->firstOrCreate(
                ['email' => $teacher['email']],
                [
                    'name' => $teacher['name'],
                    'firstname' => $teacher['firstname'],
                    'lastname' => $teacher['lastname'],
                    'password' => 'password',
                    'role' => 'teacher',
                    'status' => 'approved',
                    'is_active' => true,
                    'approved_at' => now(),
                    'email_verified_at' => now(),
                ],
            ));
            $owner = $teachers->first();
            $instructor = $snapshot['instructor'] ? User::query()->where('email', $snapshot['instructor'])->first() : null;

            $course = self::create(new Course, $snapshot['course'], ['instructor_id' => $instructor?->id]);
            $course->teachers()->syncWithoutDetaching($teachers->pluck('id'));

            foreach ($snapshot['tests'] ?? [] as $test) {
                self::createQuiz($test, $course, null, $owner);
            }

            foreach ($snapshot['modules'] as $moduleData) {
                $module = self::create(new CourseModule, $moduleData, ['course_id' => $course->id]);
                $groups = collect($moduleData['groups'])->map(
                    fn (array $group) => self::create(new CourseLessonGroup, $group, ['module_id' => $module->id]),
                );

                foreach ($moduleData['lessons'] as $lessonData) {
                    $session = self::create(new CourseSession, $lessonData, [
                        'module_id' => $module->id,
                        'lesson_group_id' => $lessonData['group'] === null ? null : $groups->get($lessonData['group'])?->id,
                    ]);
                    $inLesson = ['session_id' => $session->id];
                    $byTeacher = $inLesson + ['course_id' => $course->id, 'teacher_id' => $owner?->id];

                    foreach ($lessonData['materials'] as $item) {
                        self::create(new CourseContentItem, $item, $inLesson);
                    }
                    foreach ($lessonData['quizzes'] as $quiz) {
                        self::createQuiz($quiz, $course, $session, $owner);
                    }
                    foreach ($lessonData['assignments'] as $assignment) {
                        self::create(new Assignment, $assignment, $byTeacher);
                    }
                    foreach ($lessonData['games'] as $game) {
                        self::create(new CourseGame, $game, $inLesson);
                    }
                    foreach ($lessonData['meetings'] as $meeting) {
                        self::create(new CourseMeeting, $meeting, $inLesson);
                    }
                }
            }

            return $course;
        });
    }

    /**
     * A record's own columns: no ids, no timestamps, JSON columns as plain data.
     *
     * @return array<string, mixed>
     */
    private static function attributes(Model $model): array
    {
        $attributes = [];
        foreach ($model->getAttributes() as $key => $value) {
            if (in_array($key, self::LOCAL_COLUMNS, true) || Str::endsWith($key, '_id')) {
                continue;
            }
            $attributes[$key] = is_string($value) && $model->hasCast($key, ['array', 'json', 'object', 'collection'])
                ? json_decode($value, true)
                : $value;
        }

        return $attributes;
    }

    /**
     * @return array<string, mixed>
     */
    private static function quiz(Quiz $quiz): array
    {
        return self::attributes($quiz) + [
            'questions' => $quiz->questions->map(
                fn (Question $question) => collect(QuizQuestions::format($question))->except(['id', 'dbId'])->all(),
            )->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function createQuiz(array $data, Course $course, ?CourseSession $session, ?User $owner): Quiz
    {
        $quiz = self::create(new Quiz, collect($data)->except('questions')->all(), [
            'course_id' => $course->id,
            'session_id' => $session?->id,
            'teacher_id' => $owner?->id,
        ]);
        QuizQuestions::replace($quiz, $data['questions']);

        return $quiz;
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $links
     * @return TModel
     */
    private static function create(Model $model, array $attributes, array $links): Model
    {
        $columns = collect($attributes)->except(['groups', 'lessons', 'group', 'materials', 'quizzes', 'assignments', 'games', 'meetings']);
        $model->forceFill($columns->all() + $links)->save();

        return $model;
    }

    /**
     * Every uploaded file a snapshot links to, as a path on the public disk.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<int, string>
     */
    private static function filesUsedBy(array $snapshot): array
    {
        $paths = [];
        array_walk_recursive($snapshot, function (mixed $value, string|int $key) use (&$paths): void {
            if (! is_string($value)) {
                return;
            }
            if ($key === 'file_path') {
                $paths[] = ltrim($value, '/');
            }
            preg_match_all(self::STORAGE_URL_PATTERN, $value, $matches);
            array_push($paths, ...$matches[1]);
        });

        return array_values(array_unique($paths));
    }
}
