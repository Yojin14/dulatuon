<?php

namespace App\Support;

use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Quiz;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Saving, showing and grading quiz questions of every type.
 *
 * In the course player a question looks like
 * `{id, dbId, type, question, options, pointsEach, correctIndex?, acceptedAnswers?, prompts?, matchKey?, passage?, wordBank?, blankAnswers?}`:
 * - multiple choice / true or false: `options` with `correctIndex`;
 * - identification: `acceptedAnswers`, any of which is right;
 * - matching: `prompts` (Column A), `options` (Column B terms, extras included) and
 *   `matchKey`, the option index that answers each prompt;
 * - fill in the blank: a `passage` whose blanks are runs of three or more underscores,
 *   an optional `wordBank`, and `blankAnswers`, the accepted answers for each blank.
 *
 * Every answer (each pair, each blank) is worth `pointsEach` points.
 * `correctIndex`, `acceptedAnswers`, `matchKey` and `blankAnswers` are the answer key:
 * students never get them.
 */
class QuizQuestions
{
    /** Keys that reveal answers; stripped from anything sent to students. */
    public const ANSWER_KEYS = ['correctIndex', 'acceptedAnswers', 'matchKey', 'blankAnswers'];

    /** A blank in a fill in the blank passage. */
    public const BLANK_PATTERN = '/_{3,}/';

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'questions' => ['nullable', 'array', 'max:200'],
            'questions.*.type' => ['nullable', Rule::enum(QuestionType::class)],
            'questions.*.question' => ['required', 'string'],
            'questions.*.pointsEach' => ['nullable', 'integer', 'min:1', 'max:100'],
            'questions.*.options' => ['nullable', 'array', 'max:30'],
            'questions.*.options.*' => ['required', 'string', 'max:500'],
            'questions.*.correctIndex' => ['nullable', 'integer', 'min:0'],
            'questions.*.acceptedAnswers' => ['nullable', 'array', 'max:10'],
            'questions.*.acceptedAnswers.*' => ['required', 'string', 'max:255'],
            'questions.*.prompts' => ['nullable', 'array', 'max:30'],
            'questions.*.prompts.*' => ['required', 'string', 'max:500'],
            'questions.*.matchKey' => ['nullable', 'array', 'max:30'],
            'questions.*.matchKey.*' => ['required', 'integer', 'min:0'],
            'questions.*.passage' => ['nullable', 'string', 'max:10000'],
            'questions.*.blankAnswers' => ['nullable', 'array', 'max:30'],
            'questions.*.blankAnswers.*' => ['required', 'array', 'min:1', 'max:10'],
            'questions.*.blankAnswers.*.*' => ['required', 'string', 'max:255'],
            'questions.*.wordBank' => ['nullable', 'array', 'max:40'],
            'questions.*.wordBank.*' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Check what plain rules cannot: each type has the parts it needs.
     *
     * @param  array<int, array<string, mixed>>  $questions
     *
     * @throws ValidationException
     */
    public static function check(array $questions): void
    {
        $errors = [];

        foreach ($questions as $i => $question) {
            $type = QuestionType::tryFrom($question['type'] ?? '') ?? QuestionType::MultipleChoice;
            $options = $question['options'] ?? [];
            $field = "questions.{$i}";

            $error = match ($type) {
                QuestionType::MultipleChoice => count($options) < 2
                    ? 'A multiple choice question needs at least two choices.'
                    : self::checkCorrectIndex($question, count($options)),
                QuestionType::TrueFalse => self::checkCorrectIndex($question, 2),
                QuestionType::Identification => empty($question['acceptedAnswers'])
                    ? 'Add the correct answer.'
                    : null,
                QuestionType::Matching => self::checkMatching($question),
                QuestionType::FillBlank => self::checkFillBlank($question),
            };

            if ($error !== null) {
                $errors[$field] = $error;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $question
     */
    private static function checkCorrectIndex(array $question, int $optionCount): ?string
    {
        $index = $question['correctIndex'] ?? null;

        return $index === null || $index >= $optionCount ? 'Mark the correct answer.' : null;
    }

    /**
     * @param  array<string, mixed>  $question
     */
    private static function checkMatching(array $question): ?string
    {
        $prompts = $question['prompts'] ?? [];
        $key = $question['matchKey'] ?? [];
        $options = $question['options'] ?? [];

        if ($prompts === []) {
            return 'Add at least one item to match.';
        }

        if (count($key) !== count($prompts)) {
            return 'Give every item in Column A its answer.';
        }

        if (collect($key)->contains(fn (int $index) => $index >= count($options))) {
            return 'An answer is not one of the Column B choices.';
        }

        if (count(array_unique($key)) !== count($key)) {
            return 'Each Column B choice can answer only one item.';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $question
     */
    private static function checkFillBlank(array $question): ?string
    {
        $blanks = self::blankCount($question['passage'] ?? '');
        $answers = $question['blankAnswers'] ?? [];

        if ($blanks === 0) {
            return 'Type ___ (three underscores) where each blank goes.';
        }

        if ($blanks > 30) {
            return 'A passage can have at most 30 blanks.';
        }

        if (count($answers) !== $blanks) {
            return 'Give every blank its answer.';
        }

        return null;
    }

    /** How many blanks a fill in the blank passage has. */
    public static function blankCount(string $passage): int
    {
        return preg_match_all(self::BLANK_PATTERN, $passage);
    }

    /**
     * Replace a quiz's questions with these.
     *
     * @param  array<int, array<string, mixed>>  $questions
     */
    public static function replace(Quiz $quiz, array $questions): void
    {
        $quiz->questions()->each(fn (Question $question) => $question->options()->delete());
        $quiz->questions()->delete();

        foreach ($questions as $order => $data) {
            $type = QuestionType::tryFrom($data['type'] ?? '') ?? QuestionType::MultipleChoice;
            $prompts = array_values($data['prompts'] ?? []);
            $blankAnswers = array_map(
                fn (array $accepted) => array_values($accepted),
                array_values($data['blankAnswers'] ?? []),
            );
            $answerCount = match ($type) {
                QuestionType::Matching => count($prompts),
                QuestionType::FillBlank => count($blankAnswers),
                default => 1,
            };

            $question = Question::create([
                'quiz_id' => $quiz->id,
                'question_text' => $data['question'],
                'question_type' => $type,
                'points' => $answerCount * (int) ($data['pointsEach'] ?? 1),
                'order' => $order,
                'data' => match ($type) {
                    QuestionType::Matching => ['prompts' => $prompts, 'matchKey' => array_values($data['matchKey'])],
                    QuestionType::FillBlank => [
                        'passage' => $data['passage'],
                        'wordBank' => array_values($data['wordBank'] ?? []),
                        'blankAnswers' => $blankAnswers,
                    ],
                    default => null,
                },
            ]);

            $options = match ($type) {
                QuestionType::TrueFalse => ['True', 'False'],
                QuestionType::Identification => array_values($data['acceptedAnswers']),
                QuestionType::FillBlank => [],
                default => array_values($data['options']),
            };

            foreach ($options as $optionOrder => $text) {
                QuestionOption::create([
                    'question_id' => $question->id,
                    'option_text' => $text,
                    'is_correct' => match ($type) {
                        QuestionType::Identification => true,
                        QuestionType::Matching => false,
                        default => $optionOrder === (int) $data['correctIndex'],
                    },
                    'order' => $optionOrder,
                ]);
            }
        }

        $quiz->update(['number_of_questions' => count($questions)]);
    }

    /**
     * A question as the course player reads it.
     *
     * @return array<string, mixed>
     */
    public static function format(Question $question, bool $withAnswerKey = true): array
    {
        $type = $question->question_type;
        $options = $question->options->values();

        $formatted = [
            'id' => 'question-'.$question->id,
            'dbId' => $question->id,
            'type' => $type->value,
            'question' => $question->question_text,
            'options' => in_array($type, [QuestionType::Identification, QuestionType::FillBlank], true)
                ? []
                : $options->pluck('option_text')->all(),
            'pointsEach' => self::pointsEach($question),
        ];

        if ($type === QuestionType::Matching) {
            $formatted['prompts'] = $question->data['prompts'] ?? [];
        }

        if ($type === QuestionType::FillBlank) {
            $formatted['passage'] = $question->data['passage'] ?? '';
            $formatted['wordBank'] = $question->data['wordBank'] ?? [];
        }

        if (! $withAnswerKey) {
            return $formatted;
        }

        return $formatted + match ($type) {
            QuestionType::Identification => ['acceptedAnswers' => $options->pluck('option_text')->all(), 'correctIndex' => 0],
            QuestionType::Matching => ['matchKey' => $question->data['matchKey'] ?? [], 'correctIndex' => 0],
            QuestionType::FillBlank => ['blankAnswers' => $question->data['blankAnswers'] ?? [], 'correctIndex' => 0],
            default => ['correctIndex' => $options->search(fn (QuestionOption $option) => $option->is_correct) ?: 0],
        };
    }

    /** How many answers a question has: one per pair or blank, one otherwise. */
    public static function itemCount(Question $question): int
    {
        return match ($question->question_type) {
            QuestionType::Matching => count($question->data['prompts'] ?? []),
            QuestionType::FillBlank => count($question->data['blankAnswers'] ?? []),
            default => 1,
        };
    }

    /** Points for each right answer in a question. */
    public static function pointsEach(Question $question): int
    {
        return max(1, intdiv((int) $question->points, max(1, self::itemCount($question))));
    }

    /** The most points a question can earn. */
    public static function possiblePoints(Question $question): int
    {
        return self::itemCount($question) * self::pointsEach($question);
    }

    /**
     * Grade one answer against the stored key.
     *
     * @return array{earned: int, total: int, optionId: int|null, userAnswer: string|null}
     */
    public static function grade(Question $question, mixed $answer): array
    {
        $each = self::pointsEach($question);
        $total = self::possiblePoints($question);
        $options = $question->options->values();

        return match ($question->question_type) {
            QuestionType::MultipleChoice, QuestionType::TrueFalse => (function () use ($answer, $options, $total) {
                $option = is_int($answer) ? $options->get($answer) : null;

                return ['earned' => $option?->is_correct ? $total : 0, 'total' => $total, 'optionId' => $option?->id, 'userAnswer' => null];
            })(),
            QuestionType::Identification => (function () use ($answer, $options, $total) {
                $typed = is_string($answer) ? mb_substr(trim($answer), 0, 255) : '';
                $right = $typed !== '' && $options->contains(fn (QuestionOption $option) => self::normalise($option->option_text) === self::normalise($typed));

                return ['earned' => $right ? $total : 0, 'total' => $total, 'optionId' => null, 'userAnswer' => $typed === '' ? null : $typed];
            })(),
            QuestionType::Matching => (function () use ($answer, $question, $total, $each) {
                $key = $question->data['matchKey'] ?? [];
                $picks = collect(is_array($answer) ? array_values($answer) : [])
                    ->take(count($key))
                    ->map(fn ($pick) => is_int($pick) ? $pick : null);
                $right = $picks->filter(fn (?int $pick, int $i) => $pick !== null && $pick === ($key[$i] ?? null))->count();

                return ['earned' => $right * $each, 'total' => $total, 'optionId' => null, 'userAnswer' => $picks->filter(fn ($pick) => $pick !== null)->isEmpty() ? null : json_encode($picks->all())];
            })(),
            QuestionType::FillBlank => (function () use ($answer, $question, $total, $each) {
                $key = $question->data['blankAnswers'] ?? [];
                $typed = collect(is_array($answer) ? array_values($answer) : [])
                    ->take(count($key))
                    ->map(fn ($text) => is_string($text) && trim($text) !== '' ? mb_substr(trim($text), 0, 255) : null);
                $right = $typed->filter(fn (?string $text, int $i) => $text !== null && collect($key[$i] ?? [])
                    ->contains(fn (string $accepted) => self::normalise($accepted) === self::normalise($text)))->count();

                return ['earned' => $right * $each, 'total' => $total, 'optionId' => null, 'userAnswer' => $typed->filter()->isEmpty() ? null : json_encode($typed->all())];
            })(),
        };
    }

    /**
     * Turn a saved answer back into what the quiz page sends: an option index, the typed
     * text, one option index (or null) per matching item, or the text typed in each blank.
     *
     * @return int|string|array<int, int|string|null>|null
     */
    public static function restore(Question $question, ?int $optionId, ?string $userAnswer): int|string|array|null
    {
        return match ($question->question_type) {
            QuestionType::Identification => $userAnswer,
            QuestionType::Matching, QuestionType::FillBlank => $userAnswer === null ? null : json_decode($userAnswer, true),
            default => (function () use ($question, $optionId) {
                $index = $optionId === null ? false : $question->options->values()->search(fn (QuestionOption $option) => $option->id === $optionId);

                return $index === false ? null : $index;
            })(),
        };
    }

    /** Capitals, extra spaces and end punctuation do not make a typed answer wrong. */
    public static function normalise(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text, " \t\n\r\0\x0B.,;:!?\"'");
    }
}
