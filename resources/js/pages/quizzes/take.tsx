import { type Quiz } from '@/components/course-player/types';
import { ProgressRing } from '@/components/game/progress-ring';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { Head, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    ClipboardCheck,
    Clock,
    Eye,
    ListChecks,
    Loader2,
    RotateCcw,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

interface QuizResult {
    attempts: number;
    best: number | null;
    latest: {
        answers: (number | null)[];
        score: number;
        correct: number;
        total: number;
        attempt: number;
    } | null;
}

interface PageProps {
    course: { id: number; title: string };
    quiz: Quiz;
    isPreview: boolean;
    [key: string]: unknown;
}

type Stage = 'loading' | 'intro' | 'question' | 'review' | 'result';

const LETTERS = ['A', 'B', 'C', 'D', 'E', 'F'];

function xsrfToken(): string {
    const token = document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1];

    return token ? decodeURIComponent(token) : '';
}

function formatClock(seconds: number): string {
    const safe = Math.max(0, seconds);
    const m = Math.floor(safe / 60);
    const s = safe % 60;

    return `${m}:${String(s).padStart(2, '0')}`;
}

/** Leaves the quiz: closes the tab when the course opened it, otherwise goes back to the course. */
function leaveQuiz(courseUrl: string) {
    if (window.opener) {
        window.close();
    }
    window.location.href = courseUrl;
}

export default function TakeQuiz() {
    const { course, quiz, isPreview } = usePage<PageProps>().props;
    const total = quiz.questions.length;
    const courseUrl = `/my-course/${course.id}`;
    const attemptsUrl =
        !isPreview && quiz.dbId
            ? `/curriculum/${course.id}/quizzes/${quiz.dbId}/attempts`
            : null;
    const draftKey = `quiz-draft:${quiz.dbId ?? quiz.id}`;

    const [stage, setStage] = useState<Stage>(
        attemptsUrl ? 'loading' : 'intro',
    );
    const [current, setCurrent] = useState(0);
    const [answers, setAnswers] = useState<(number | null)[]>(() =>
        Array(total).fill(null),
    );
    const [result, setResult] = useState<QuizResult | null>(null);
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [secondsLeft, setSecondsLeft] = useState<number | null>(null);
    const startedAt = useRef(0);
    const timeUpHandled = useRef(false);

    const answeredCount = answers.filter((a) => a !== null).length;
    const unanswered = answers
        .map((a, i) => (a === null ? i : -1))
        .filter((i) => i >= 0);

    // A student who already took the quiz lands on their result.
    useEffect(() => {
        if (!attemptsUrl) {
            return;
        }
        fetch(attemptsUrl, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })
            .then((res) => (res.ok ? res.json() : null))
            .then((data: QuizResult | null) => {
                if (data?.latest) {
                    setResult(data);
                    setAnswers(data.latest.answers);
                    setStage('result');
                } else {
                    setStage('intro');
                }
            })
            .catch(() => setStage('intro'));
    }, [attemptsUrl]);

    // Keep answers in progress safe if the tab is reloaded.
    useEffect(() => {
        if (stage === 'question' || stage === 'review') {
            sessionStorage.setItem(draftKey, JSON.stringify(answers));
        }
    }, [answers, stage, draftKey]);

    const start = () => {
        const saved = sessionStorage.getItem(draftKey);
        const draft = saved ? (JSON.parse(saved) as (number | null)[]) : null;
        setAnswers(
            draft && draft.length === total ? draft : Array(total).fill(null),
        );
        setCurrent(0);
        setError(null);
        startedAt.current = Date.now();
        timeUpHandled.current = false;
        setSecondsLeft(quiz.timeLimit ? quiz.timeLimit * 60 : null);
        setStage('question');
    };

    const submit = useCallback(async () => {
        setSubmitting(true);
        setError(null);
        const timeSpent = Math.round((Date.now() - startedAt.current) / 1000);
        try {
            if (attemptsUrl) {
                const res = await fetch(attemptsUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': xsrfToken(),
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ answers, timeSpent }),
                });
                if (!res.ok) {
                    throw new Error();
                }
                setResult((await res.json()) as QuizResult);
            } else {
                // Preview: grade here, nothing is saved.
                const correct = answers.filter(
                    (a, i) => a === quiz.questions[i].correctIndex,
                ).length;
                setResult({
                    attempts: 0,
                    best: null,
                    latest: {
                        answers,
                        correct,
                        total,
                        score: total ? Math.round((correct / total) * 100) : 0,
                        attempt: 0,
                    },
                });
            }
            sessionStorage.removeItem(draftKey);
            setSecondsLeft(null);
            setStage('result');
        } catch {
            setError(
                'Your answers could not be saved. Check your connection and try again.',
            );
        } finally {
            setSubmitting(false);
        }
    }, [answers, attemptsUrl, draftKey, quiz.questions, total]);

    // Countdown; when time runs out the quiz is handed in once, as it stands.
    useEffect(() => {
        if (secondsLeft === null || stage === 'result') {
            return;
        }
        if (secondsLeft <= 0) {
            if (!timeUpHandled.current) {
                timeUpHandled.current = true;
                setStage('review');
                void submit();
            }
            return;
        }
        const timer = window.setTimeout(
            () => setSecondsLeft((s) => (s === null ? s : s - 1)),
            1000,
        );

        return () => window.clearTimeout(timer);
    }, [secondsLeft, stage, submit, submitting]);

    const choose = useCallback(
        (option: number) =>
            setAnswers((prev) => {
                const next = [...prev];
                next[current] = option;

                return next;
            }),
        [current],
    );

    const goNext = useCallback(() => {
        if (current < total - 1) {
            setCurrent((c) => c + 1);
        } else {
            setStage('review');
        }
    }, [current, total]);

    const goPrev = useCallback(() => setCurrent((c) => Math.max(0, c - 1)), []);

    // Keyboard: A-D or 1-4 to answer, arrows to move.
    useEffect(() => {
        if (stage !== 'question') {
            return;
        }
        const onKey = (event: KeyboardEvent) => {
            if (event.metaKey || event.ctrlKey || event.altKey) {
                return;
            }
            const options = quiz.questions[current]?.options.length ?? 0;
            const key = event.key.toUpperCase();
            const byLetter = LETTERS.indexOf(key);
            const byNumber = Number.parseInt(key, 10) - 1;
            const pick = byLetter >= 0 ? byLetter : byNumber;
            if (pick >= 0 && pick < options) {
                choose(pick);
            } else if (event.key === 'ArrowRight') {
                goNext();
            } else if (event.key === 'ArrowLeft') {
                goPrev();
            }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [stage, current, quiz.questions, choose, goNext, goPrev]);

    const lowTime = secondsLeft !== null && secondsLeft <= 60;

    return (
        <div className="flex min-h-svh flex-col bg-muted/40 dark:bg-background">
            <Head title={`${quiz.title} — ${course.title}`} />

            {/* Top bar */}
            <header className="sticky top-0 z-20 border-b bg-card/95 backdrop-blur">
                <div className="mx-auto flex h-16 w-full max-w-5xl items-center gap-3 px-4 sm:px-6">
                    <button
                        type="button"
                        onClick={() => leaveQuiz(courseUrl)}
                        aria-label="Leave quiz and go back to the course"
                        className="grid size-11 shrink-0 cursor-pointer place-items-center rounded-xl text-muted-foreground transition-colors duration-150 hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-violet-500 focus-visible:outline-none"
                    >
                        <X className="size-5" />
                    </button>
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-xs font-semibold text-muted-foreground">
                            {course.title}
                        </p>
                        <h1 className="truncate font-display text-base font-bold text-foreground">
                            {quiz.title}
                        </h1>
                    </div>
                    {secondsLeft !== null && stage !== 'result' && (
                        <span
                            role="timer"
                            aria-label={`Time left ${formatClock(secondsLeft)}`}
                            className={cn(
                                'inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-mono text-sm font-bold tabular-nums',
                                lowTime
                                    ? 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300'
                                    : 'bg-muted text-foreground',
                            )}
                        >
                            <Clock className="size-4" />
                            {formatClock(secondsLeft)}
                        </span>
                    )}
                </div>
                {(stage === 'question' || stage === 'review') && (
                    <div
                        className="h-1 bg-muted"
                        role="progressbar"
                        aria-valuemin={0}
                        aria-valuemax={total}
                        aria-valuenow={answeredCount}
                        aria-label={`${answeredCount} of ${total} answered`}
                    >
                        <div
                            className="h-full bg-violet-600 transition-[width] duration-300 motion-reduce:transition-none"
                            style={{
                                width: `${total ? (answeredCount / total) * 100 : 0}%`,
                            }}
                        />
                    </div>
                )}
            </header>

            {isPreview && (
                <div className="border-b border-amber-200 bg-amber-50 px-4 py-2 text-center text-sm font-semibold text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                    <Eye className="mr-1.5 inline size-4 align-[-3px]" />
                    Preview: you see the quiz as students do. Answers are not
                    saved.
                </div>
            )}

            <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col px-4 py-6 sm:px-6 sm:py-10">
                {stage === 'loading' && (
                    <div className="m-auto flex items-center gap-2 text-muted-foreground">
                        <Loader2 className="size-5 animate-spin" />
                        Loading quiz…
                    </div>
                )}

                {stage === 'intro' && <Intro quiz={quiz} onStart={start} />}

                {stage === 'question' && quiz.questions[current] && (
                    <QuestionStep
                        quiz={quiz}
                        index={current}
                        answers={answers}
                        onChoose={choose}
                        onJump={setCurrent}
                        onPrev={goPrev}
                        onNext={goNext}
                    />
                )}

                {stage === 'review' && (
                    <Review
                        quiz={quiz}
                        answers={answers}
                        unanswered={unanswered}
                        submitting={submitting}
                        error={error}
                        onEdit={(i) => {
                            setCurrent(i);
                            setStage('question');
                        }}
                        onSubmit={submit}
                    />
                )}

                {stage === 'result' && result?.latest && (
                    <Result
                        result={result}
                        isPreview={isPreview}
                        onRetake={() => setStage('intro')}
                        onLeave={() => leaveQuiz(courseUrl)}
                    />
                )}
            </main>
        </div>
    );
}

function Intro({ quiz, onStart }: { quiz: Quiz; onStart: () => void }) {
    const total = quiz.questions.length;
    const [confirming, setConfirming] = useState(false);
    const facts = [
        {
            icon: ListChecks,
            label: `${total} ${total === 1 ? 'question' : 'questions'}, one at a time`,
        },
        {
            icon: Clock,
            label: quiz.timeLimit
                ? `${quiz.timeLimit} minutes. Your answers are handed in when time runs out.`
                : 'No time limit',
        },
        {
            icon: ClipboardCheck,
            label: 'Review every answer before you submit',
        },
    ];

    return (
        <section className="m-auto w-full rounded-3xl border bg-card p-6 shadow-panel sm:p-10">
            <p className="text-eyebrow text-violet-600 dark:text-violet-300">
                Ready when you are
            </p>
            <h2 className="mt-2 font-display text-[clamp(1.6rem,4vw,2.25rem)] leading-tight font-extrabold tracking-[-0.03em] text-balance text-foreground">
                {quiz.title}
            </h2>
            {quiz.description && (
                <p className="mt-3 max-w-[65ch] text-base leading-relaxed text-muted-foreground">
                    {quiz.description}
                </p>
            )}
            <ul className="mt-6 grid gap-3">
                {facts.map(({ icon: Icon, label }) => (
                    <li
                        key={label}
                        className="flex items-start gap-3 text-[15px] text-foreground/85"
                    >
                        <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-violet-100 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300">
                            <Icon className="size-4" />
                        </span>
                        <span className="pt-1">{label}</span>
                    </li>
                ))}
            </ul>
            <Button
                size="lg"
                onClick={() => setConfirming(true)}
                disabled={total === 0}
                className="mt-8 h-13 w-full cursor-pointer text-base sm:w-auto sm:min-w-52"
            >
                {total === 0 ? 'No questions yet' : 'Start quiz'}
                {total > 0 && <ArrowRight />}
            </Button>
            <p className="mt-3 hidden text-xs text-muted-foreground sm:block">
                Tip: press A–D to answer and the arrow keys to move between
                questions.
            </p>

            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="font-display text-xl">
                            Start the quiz now?
                        </DialogTitle>
                        <DialogDescription className="text-[15px] leading-relaxed">
                            {quiz.timeLimit
                                ? `The ${quiz.timeLimit}-minute timer starts as soon as you begin and cannot be paused. `
                                : ''}
                            Make sure you have time to answer all {total}{' '}
                            {total === 1 ? 'question' : 'questions'} in one
                            sitting.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2 sm:gap-2">
                        <Button
                            variant="outline"
                            size="lg"
                            onClick={() => setConfirming(false)}
                            className="h-11 cursor-pointer"
                        >
                            Not yet
                        </Button>
                        <Button
                            size="lg"
                            onClick={() => {
                                setConfirming(false);
                                onStart();
                            }}
                            className="h-11 cursor-pointer"
                            autoFocus
                        >
                            Yes, start
                            <ArrowRight />
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}

function QuestionStep({
    quiz,
    index,
    answers,
    onChoose,
    onJump,
    onPrev,
    onNext,
}: {
    quiz: Quiz;
    index: number;
    answers: (number | null)[];
    onChoose: (option: number) => void;
    onJump: (index: number) => void;
    onPrev: () => void;
    onNext: () => void;
}) {
    const question = quiz.questions[index];
    const total = quiz.questions.length;
    const isLast = index === total - 1;
    const picked = answers[index];
    const headingRef = useRef<HTMLHeadingElement>(null);

    // Move focus to each new question so screen readers announce it.
    useEffect(() => {
        headingRef.current?.focus();
    }, [index]);

    return (
        <div className="flex flex-1 flex-col gap-6">
            {/* Question navigator */}
            <nav aria-label="Questions" className="flex flex-wrap gap-1.5">
                {quiz.questions.map((q, i) => {
                    const answered = answers[i] !== null;
                    const active = i === index;

                    return (
                        <button
                            key={q.id}
                            type="button"
                            onClick={() => onJump(i)}
                            aria-current={active ? 'step' : undefined}
                            aria-label={`Question ${i + 1}${answered ? ', answered' : ''}`}
                            className={cn(
                                'grid size-9 cursor-pointer place-items-center rounded-lg text-xs font-bold tabular-nums transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-violet-500 focus-visible:ring-offset-2 focus-visible:outline-none',
                                active
                                    ? 'bg-violet-600 text-white'
                                    : answered
                                      ? 'bg-violet-100 text-violet-800 hover:bg-violet-200 dark:bg-violet-500/20 dark:text-violet-200'
                                      : 'bg-card text-muted-foreground ring-1 ring-border hover:text-foreground',
                            )}
                        >
                            {i + 1}
                        </button>
                    );
                })}
            </nav>

            <section
                key={question.id}
                className="motion-safe:animate-pop-in rounded-3xl border bg-card p-5 shadow-panel sm:p-8"
            >
                <p className="text-sm font-bold text-violet-700 dark:text-violet-300">
                    Question {index + 1}{' '}
                    <span className="font-semibold text-muted-foreground">
                        of {total}
                    </span>
                </p>
                <h2
                    ref={headingRef}
                    tabIndex={-1}
                    className="mt-2 font-display text-[clamp(1.15rem,2.6vw,1.45rem)] leading-snug font-bold tracking-[-0.01em] whitespace-pre-line text-foreground outline-none"
                >
                    {question.question}
                </h2>

                <div
                    role="radiogroup"
                    aria-label={`Answers for question ${index + 1}`}
                    className="mt-6 grid gap-3"
                >
                    {question.options.map((option, j) => {
                        const selected = picked === j;

                        return (
                            <button
                                key={j}
                                type="button"
                                role="radio"
                                aria-checked={selected}
                                onClick={() => onChoose(j)}
                                className={cn(
                                    'flex min-h-14 w-full cursor-pointer items-center gap-4 rounded-2xl border-2 px-4 py-3 text-left text-base font-semibold transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-violet-500 focus-visible:ring-offset-2 focus-visible:outline-none',
                                    selected
                                        ? 'border-violet-600 bg-violet-50 text-violet-950 dark:border-violet-400 dark:bg-violet-500/15 dark:text-violet-50'
                                        : 'border-border bg-card text-foreground hover:border-violet-400 hover:bg-violet-50/60 dark:hover:bg-violet-500/10',
                                )}
                            >
                                <span
                                    aria-hidden
                                    className={cn(
                                        'grid size-9 shrink-0 place-items-center rounded-xl text-sm font-extrabold transition-colors duration-150',
                                        selected
                                            ? 'bg-violet-600 text-white'
                                            : 'bg-muted text-muted-foreground',
                                    )}
                                >
                                    {LETTERS[j]}
                                </span>
                                <span className="min-w-0 flex-1 leading-snug">
                                    {option}
                                </span>
                                {selected && (
                                    <CheckCircle2
                                        aria-hidden
                                        className="size-5 shrink-0 text-violet-600 dark:text-violet-300"
                                    />
                                )}
                            </button>
                        );
                    })}
                </div>
            </section>

            {/* Step controls */}
            <div className="sticky bottom-0 -mx-4 mt-auto flex items-center gap-3 border-t bg-muted/90 px-4 py-3 backdrop-blur sm:static sm:mx-0 sm:border-0 sm:bg-transparent sm:p-0">
                <Button
                    variant="outline"
                    size="lg"
                    onClick={onPrev}
                    disabled={index === 0}
                    className="h-12 cursor-pointer"
                >
                    <ArrowLeft />
                    <span className="hidden sm:inline">Previous</span>
                </Button>
                <p className="flex-1 text-center text-sm text-muted-foreground">
                    {answers.filter((a) => a !== null).length} of {total}{' '}
                    answered
                </p>
                <Button
                    size="lg"
                    onClick={onNext}
                    className="h-12 cursor-pointer sm:min-w-40"
                >
                    {isLast
                        ? 'Review answers'
                        : picked === null
                          ? 'Skip'
                          : 'Next'}
                    <ArrowRight />
                </Button>
            </div>
        </div>
    );
}

function Review({
    quiz,
    answers,
    unanswered,
    submitting,
    error,
    onEdit,
    onSubmit,
}: {
    quiz: Quiz;
    answers: (number | null)[];
    unanswered: number[];
    submitting: boolean;
    error: string | null;
    onEdit: (index: number) => void;
    onSubmit: () => void;
}) {
    return (
        <section className="flex flex-col gap-6">
            <div>
                <p className="text-eyebrow text-violet-600 dark:text-violet-300">
                    Almost done
                </p>
                <h2 className="mt-1.5 font-display text-2xl font-extrabold tracking-[-0.02em] text-foreground">
                    Review your answers
                </h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    Tap a question to change its answer. You cannot change
                    answers after you submit.
                </p>
            </div>

            {unanswered.length > 0 && (
                <div
                    role="status"
                    className="flex items-start gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-100"
                >
                    <AlertTriangle className="mt-0.5 size-5 shrink-0" />
                    <p>
                        <strong>
                            {unanswered.length}{' '}
                            {unanswered.length === 1
                                ? 'question is'
                                : 'questions are'}{' '}
                            unanswered.
                        </strong>{' '}
                        Unanswered questions count as wrong.
                    </p>
                </div>
            )}

            <ol className="grid gap-2 sm:grid-cols-2">
                {quiz.questions.map((q, i) => {
                    const answer = answers[i];

                    return (
                        <li key={q.id}>
                            <button
                                type="button"
                                onClick={() => onEdit(i)}
                                className={cn(
                                    'flex min-h-14 w-full cursor-pointer items-center gap-3 rounded-xl border bg-card px-3 py-2.5 text-left transition-colors duration-150 hover:border-violet-400 focus-visible:ring-2 focus-visible:ring-violet-500 focus-visible:outline-none',
                                    answer === null &&
                                        'border-amber-300 dark:border-amber-500/40',
                                )}
                            >
                                <span className="w-6 shrink-0 text-right text-sm font-bold text-muted-foreground tabular-nums">
                                    {i + 1}
                                </span>
                                <span className="line-clamp-2 min-w-0 flex-1 text-sm text-foreground">
                                    {q.question.split('\n\n').pop()}
                                </span>
                                <span
                                    className={cn(
                                        'grid size-8 shrink-0 place-items-center rounded-lg text-sm font-extrabold',
                                        answer === null
                                            ? 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200'
                                            : 'bg-violet-600 text-white',
                                    )}
                                    aria-label={
                                        answer === null
                                            ? 'Not answered'
                                            : `Answer ${LETTERS[answer]}`
                                    }
                                >
                                    {answer === null ? '–' : LETTERS[answer]}
                                </span>
                            </button>
                        </li>
                    );
                })}
            </ol>

            {error && (
                <p role="alert" className="text-sm font-semibold text-red-600">
                    {error}
                </p>
            )}

            <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <Button
                    variant="outline"
                    size="lg"
                    onClick={() => onEdit(unanswered[0] ?? 0)}
                    className="h-12 cursor-pointer"
                >
                    <ArrowLeft />
                    {unanswered.length > 0
                        ? 'Answer the skipped ones'
                        : 'Back to questions'}
                </Button>
                <Button
                    size="lg"
                    onClick={onSubmit}
                    disabled={submitting}
                    className="h-12 cursor-pointer sm:min-w-44"
                >
                    {submitting ? (
                        <Loader2 className="animate-spin" />
                    ) : (
                        <ClipboardCheck />
                    )}
                    {submitting ? 'Submitting…' : 'Submit quiz'}
                </Button>
            </div>
        </section>
    );
}

function Result({
    result,
    isPreview,
    onRetake,
    onLeave,
}: {
    result: QuizResult;
    isPreview: boolean;
    onRetake: () => void;
    onLeave: () => void;
}) {
    const latest = result.latest!;
    const score = latest.score;
    const tone = score >= 75 ? 'good' : score >= 50 ? 'close' : 'low';
    const message =
        score >= 90
            ? 'Outstanding. You aced it.'
            : score >= 75
              ? 'Quiz cleared.'
              : score >= 50
                ? 'Close. Keep going.'
                : 'Not yet. Review the lessons and try again.';

    return (
        <section className="m-auto flex w-full flex-col items-center gap-5 rounded-3xl border bg-card p-6 text-center shadow-panel sm:p-10">
            <p className="text-eyebrow text-violet-600 dark:text-violet-300">
                Quiz submitted
            </p>
            <ProgressRing value={score} size={128} stroke={11}>
                <span className="font-display text-3xl font-extrabold">
                    {score}%
                </span>
            </ProgressRing>
            <div>
                <h2
                    className={cn(
                        'font-display text-2xl leading-tight font-extrabold tracking-[-0.02em]',
                        tone === 'good' &&
                            'text-emerald-700 dark:text-emerald-400',
                        tone === 'close' &&
                            'text-amber-700 dark:text-amber-400',
                        tone === 'low' && 'text-red-600 dark:text-red-400',
                    )}
                >
                    {message}
                </h2>
                <p className="mt-1.5 text-lg font-semibold text-foreground">
                    {latest.correct} of {latest.total} correct
                </p>
                {!isPreview && result.attempts > 0 && (
                    <p className="mt-1 text-sm text-muted-foreground">
                        Best {result.best}% · {result.attempts}{' '}
                        {result.attempts === 1 ? 'attempt' : 'attempts'}
                    </p>
                )}
                <p className="mt-3 max-w-[48ch] text-sm text-muted-foreground">
                    {isPreview
                        ? 'Preview only. This result was not saved.'
                        : 'Your result is saved. The course updates when you go back to it.'}
                </p>
            </div>
            <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
                <Button
                    size="lg"
                    onClick={onLeave}
                    className="h-12 cursor-pointer"
                >
                    <ArrowLeft />
                    Back to the course
                </Button>
                <Button
                    variant="outline"
                    size="lg"
                    onClick={onRetake}
                    className="h-12 cursor-pointer"
                >
                    <RotateCcw />
                    Retake quiz
                </Button>
            </div>
        </section>
    );
}
