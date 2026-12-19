<?php

namespace Tests\Feature;

use App\Enums\QuestionType;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\CourseSession;
use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QuizQuestionTypesTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private CourseSession $lesson;

    private User $teacher;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->create();
        $this->teacher = User::factory()->create(['role' => 'teacher']);
        $this->teacher->userPermissions()->create(['permission' => 'class_management']);
        $this->course->teachers()->attach($this->teacher);
        $module = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Module 1', 'sort_order' => 0]);
        $this->lesson = CourseSession::create(['module_id' => $module->id, 'title' => 'Lesson 1', 'sort_order' => 0]);

        $this->student = User::factory()->create(['role' => 'student']);
        Enrollment::create(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'status' => 'active']);
    }

    /**
     * One question of each type. Matching: Column B is [Compression, Epicenter, Focus, Tension];
     * the three items match Focus, Tension and Epicenter, so Compression is the unused extra.
     *
     * @return array<int, array<string, mixed>>
     */
    private function mixedQuestions(): array
    {
        return [
            ['type' => 'multiple_choice', 'question' => 'Fastest wave?', 'options' => ['S wave', 'P wave', 'Surface wave', 'Love wave'], 'correctIndex' => 1],
            ['type' => 'true_false', 'question' => 'Lava is magma that reached the surface.', 'correctIndex' => 0],
            ['type' => 'identification', 'question' => 'The point on the surface directly above the focus.', 'acceptedAnswers' => ['Epicenter', 'Epicentre']],
            [
                'type' => 'matching',
                'question' => 'Match each description with the correct term.',
                'prompts' => ['Where rupture begins', 'Stress that pulls rocks apart', 'Point above the focus'],
                'options' => ['Compression', 'Epicenter', 'Focus', 'Tension'],
                'matchKey' => [2, 3, 1],
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $questions
     */
    private function storeQuiz(array $questions): TestResponse
    {
        return $this->actingAs($this->teacher)->postJson(
            route('curriculum.quizzes.store', [$this->course->id, $this->lesson->id]),
            ['title' => 'Drill 1', 'questions' => $questions],
        );
    }

    private function attempt(Quiz $quiz, array $answers): TestResponse
    {
        return $this->actingAs($this->student)->postJson(
            route('curriculum.quiz-attempts.store', [$this->course->id, $quiz->id]),
            ['answers' => $answers],
        );
    }

    public function test_a_teacher_saves_every_question_type(): void
    {
        $this->storeQuiz($this->mixedQuestions())
            ->assertCreated()
            ->assertJsonPath('questions.0.type', 'multiple_choice')
            ->assertJsonPath('questions.0.correctIndex', 1)
            ->assertJsonPath('questions.1.type', 'true_false')
            ->assertJsonPath('questions.1.options', ['True', 'False'])
            ->assertJsonPath('questions.1.correctIndex', 0)
            ->assertJsonPath('questions.2.type', 'identification')
            ->assertJsonPath('questions.2.options', [])
            ->assertJsonPath('questions.2.acceptedAnswers', ['Epicenter', 'Epicentre'])
            ->assertJsonPath('questions.3.type', 'matching')
            ->assertJsonPath('questions.3.prompts.1', 'Stress that pulls rocks apart')
            ->assertJsonPath('questions.3.options', ['Compression', 'Epicenter', 'Focus', 'Tension'])
            ->assertJsonPath('questions.3.matchKey', [2, 3, 1]);

        $quiz = Quiz::sole();
        $this->assertSame(QuestionType::Matching, $quiz->questions[3]->question_type);
        $this->assertSame(3, $quiz->questions[3]->points);
    }

    public function test_questions_without_a_type_are_multiple_choice(): void
    {
        $this->storeQuiz([['question' => 'Fastest wave?', 'options' => ['S wave', 'P wave'], 'correctIndex' => 1]])
            ->assertCreated()
            ->assertJsonPath('questions.0.type', 'multiple_choice');
    }

    public function test_each_type_needs_its_answer_key(): void
    {
        $this->storeQuiz([['type' => 'true_false', 'question' => 'Is lava hot?']])
            ->assertUnprocessable()->assertJsonValidationErrors('questions.0');
        $this->storeQuiz([['type' => 'identification', 'question' => 'Name the point above the focus.']])
            ->assertUnprocessable()->assertJsonValidationErrors('questions.0');
        $this->storeQuiz([['type' => 'matching', 'question' => 'Match.', 'prompts' => ['A', 'B'], 'options' => ['X', 'Y'], 'matchKey' => [0]]])
            ->assertUnprocessable()->assertJsonValidationErrors('questions.0');
        $this->storeQuiz([['type' => 'matching', 'question' => 'Match.', 'prompts' => ['A', 'B'], 'options' => ['X', 'Y'], 'matchKey' => [0, 0]]])
            ->assertUnprocessable()->assertJsonValidationErrors('questions.0');
        $this->storeQuiz([['type' => 'matching', 'question' => 'Match.', 'prompts' => ['A'], 'options' => ['X'], 'matchKey' => [3]]])
            ->assertUnprocessable()->assertJsonValidationErrors('questions.0');

        $this->assertSame(0, Quiz::count());
    }

    public function test_the_server_grades_every_type(): void
    {
        $this->storeQuiz($this->mixedQuestions())->assertCreated();
        $quiz = Quiz::sole();

        // MC right, T/F wrong, identification right despite case/spaces/punctuation, matching 2 of 3.
        $this->attempt($quiz, [1, 1, '  EPICENTRE. ', [2, 3, 0]])
            ->assertCreated()
            ->assertJsonPath('latest.correct', 4)
            ->assertJsonPath('latest.total', 6)
            ->assertJsonPath('latest.score', 67)
            ->assertJsonPath('latest.answers', [1, 1, 'EPICENTRE.', [2, 3, 0]]);
    }

    public function test_a_perfect_attempt_scores_one_hundred(): void
    {
        $this->storeQuiz($this->mixedQuestions())->assertCreated();

        $this->attempt(Quiz::sole(), [1, 0, 'epicenter', [2, 3, 1]])
            ->assertCreated()
            ->assertJsonPath('latest.correct', 6)
            ->assertJsonPath('latest.score', 100);
    }

    public function test_blank_and_mismatched_answers_score_nothing(): void
    {
        $this->storeQuiz($this->mixedQuestions())->assertCreated();

        $this->attempt(Quiz::sole(), [null, null, '', [null, null, null]])
            ->assertCreated()
            ->assertJsonPath('latest.correct', 0)
            ->assertJsonPath('latest.answers', [null, null, null, null]);
    }

    public function test_answers_of_the_wrong_shape_are_rejected(): void
    {
        $this->storeQuiz($this->mixedQuestions())->assertCreated();

        $this->attempt(Quiz::sole(), [1, 0, 'epicenter', ['key' => 2]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('answers.3');
        $this->attempt(Quiz::sole(), [1, 0, str_repeat('a', 300), [2, 3, 1]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('answers.2');
    }

    public function test_students_never_receive_the_answer_keys(): void
    {
        $this->storeQuiz($this->mixedQuestions())->assertCreated();
        $quiz = Quiz::sole();

        $this->actingAs($this->student)
            ->get(route('my-course.quiz', [$this->course->id, $quiz->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('quiz.questions.3.prompts.0', 'Where rupture begins')
                ->missing('quiz.questions.0.correctIndex')
                ->missing('quiz.questions.2.acceptedAnswers')
                ->missing('quiz.questions.3.matchKey'));

        $modules = json_encode(
            $this->actingAs($this->student)->get(route('my-course.show', $this->course->id))->viewData('page')['props']['modules'],
        );
        $this->assertStringContainsString('Stress that pulls rocks apart', $modules);
        $this->assertStringNotContainsString('acceptedAnswers', $modules);
        $this->assertStringNotContainsString('matchKey', $modules);
        $this->assertStringNotContainsString('Epicentre', $modules);
    }

    public function test_the_teacher_preview_includes_the_answer_keys(): void
    {
        $this->storeQuiz($this->mixedQuestions())->assertCreated();

        $this->actingAs($this->teacher)
            ->get(route('my-course.quiz', [$this->course->id, Quiz::sole()->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('quiz.questions.2.acceptedAnswers', ['Epicenter', 'Epicentre'])
                ->where('quiz.questions.3.matchKey', [2, 3, 1]));
    }

    /**
     * Two statements with two blanks each, worth 2 points a blank.
     *
     * @return array<string, mixed>
     */
    private function fillBlankQuestion(): array
    {
        return [
            'type' => 'fill_blank',
            'question' => 'Complete each statement with terms from the word bank.',
            'passage' => "1. The Philippines is in the Pacific ___ and lies beside the ___ to its east.\n2. The largest earthquake is the ___, and the smaller ones after it are ___.",
            'wordBank' => ['Aftershocks', 'Mainshock', 'Philippine Sea Plate', 'Ring of Fire', 'Sunda Plate'],
            'blankAnswers' => [['Ring of Fire'], ['Philippine Sea Plate'], ['Mainshock', 'Main shock'], ['Aftershocks']],
            'pointsEach' => 2,
        ];
    }

    public function test_a_teacher_saves_a_fill_in_the_blank_question(): void
    {
        $this->storeQuiz([$this->fillBlankQuestion()])
            ->assertCreated()
            ->assertJsonPath('questions.0.type', 'fill_blank')
            ->assertJsonPath('questions.0.options', [])
            ->assertJsonPath('questions.0.pointsEach', 2)
            ->assertJsonPath('questions.0.wordBank.3', 'Ring of Fire')
            ->assertJsonPath('questions.0.blankAnswers.2', ['Mainshock', 'Main shock']);

        $question = Quiz::sole()->questions->sole();
        $this->assertSame(QuestionType::FillBlank, $question->question_type);
        $this->assertSame(8, $question->points);
    }

    public function test_every_blank_needs_an_answer(): void
    {
        $noBlanks = ['passage' => 'There is no blank here.'] + $this->fillBlankQuestion();
        $this->storeQuiz([$noBlanks])->assertUnprocessable()->assertJsonValidationErrors('questions.0');

        $missingAnswer = ['blankAnswers' => [['Ring of Fire'], ['Philippine Sea Plate'], ['Mainshock']]] + $this->fillBlankQuestion();
        $this->storeQuiz([$missingAnswer])->assertUnprocessable()->assertJsonValidationErrors('questions.0');

        $emptyAnswer = ['blankAnswers' => [['Ring of Fire'], [], ['Mainshock'], ['Aftershocks']]] + $this->fillBlankQuestion();
        $this->storeQuiz([$emptyAnswer])->assertUnprocessable()->assertJsonValidationErrors('questions.0.blankAnswers.1');

        $this->assertSame(0, Quiz::count());
    }

    public function test_the_server_grades_each_blank(): void
    {
        $this->storeQuiz([$this->fillBlankQuestion()])->assertCreated();

        // Capitals as the drill asks, an accepted second spelling, one wrong blank and one left empty.
        $this->attempt(Quiz::sole(), [['RING OF FIRE', 'Sunda Plate', 'MAIN SHOCK', '']])
            ->assertCreated()
            ->assertJsonPath('latest.correct', 4)
            ->assertJsonPath('latest.total', 8)
            ->assertJsonPath('latest.score', 50)
            ->assertJsonPath('latest.answers', [['RING OF FIRE', 'Sunda Plate', 'MAIN SHOCK', null]]);

        $this->attempt(Quiz::sole(), [['ring of fire', 'philippine sea plate', 'mainshock', 'aftershocks.']])
            ->assertCreated()
            ->assertJsonPath('latest.correct', 8)
            ->assertJsonPath('latest.score', 100);
    }

    public function test_points_each_weights_every_answer(): void
    {
        $questions = $this->mixedQuestions();
        $questions[0]['pointsEach'] = 4;
        $questions[3]['pointsEach'] = 2;
        $this->storeQuiz($questions)->assertCreated();

        // MC right (4), T/F wrong (1), identification right (1), matching 2 of 3 (4 of 6).
        $this->attempt(Quiz::sole(), [1, 1, 'epicenter', [2, 3, 0]])
            ->assertCreated()
            ->assertJsonPath('latest.correct', 9)
            ->assertJsonPath('latest.total', 12)
            ->assertJsonPath('latest.score', 75);
    }

    public function test_students_never_receive_the_blank_answers(): void
    {
        $this->storeQuiz([$this->fillBlankQuestion()])->assertCreated();
        $quiz = Quiz::sole();

        $this->actingAs($this->student)
            ->get(route('my-course.quiz', [$this->course->id, $quiz->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('quiz.questions.0.wordBank.0', 'Aftershocks')
                ->has('quiz.questions.0.passage')
                ->missing('quiz.questions.0.blankAnswers'));

        $modules = json_encode(
            $this->actingAs($this->student)->get(route('my-course.show', $this->course->id))->viewData('page')['props']['modules'],
        );
        $this->assertStringContainsString('Pacific ___', $modules);
        $this->assertStringNotContainsString('blankAnswers', $modules);
        $this->assertStringNotContainsString('Main shock', $modules);
    }

    public function test_updating_a_quiz_can_change_question_types(): void
    {
        $this->storeQuiz([['question' => 'Fastest wave?', 'options' => ['S wave', 'P wave'], 'correctIndex' => 1]])->assertCreated();
        $quiz = Quiz::sole();

        $this->actingAs($this->teacher)
            ->putJson(route('curriculum.quizzes.update', [$this->course->id, $quiz->id]), [
                'title' => 'Drill 1',
                'questions' => [['type' => 'identification', 'question' => 'Fastest wave?', 'acceptedAnswers' => ['P wave']]],
            ])
            ->assertOk()
            ->assertJsonPath('questions.0.type', 'identification')
            ->assertJsonPath('questions.0.acceptedAnswers', ['P wave']);

        $this->assertSame(1, $quiz->questions()->count());
    }
}
