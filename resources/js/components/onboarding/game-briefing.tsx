import {
    pose,
    TourGuide,
    type GuideLine,
} from '@/components/onboarding/student-welcome';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import {
    ArrowLeft,
    ArrowRight,
    Heart,
    Play,
    Target,
    Trophy,
    type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';

export type BriefingGameType =
    | 'quiz_quest'
    | 'memory_match'
    | 'word_scramble'
    | 'crossword'
    | 'hangman'
    | 'fault_lab'
    | 'shake_town'
    | 'wave_tank'
    | 'quake_tracker'
    | 'ground_test'
    | 'quake_ready';

interface Briefing {
    /** What the game is about: the story the student steps into. */
    intro: string;
    /** What counts as winning. */
    goal: string;
    /** Three short steps, in play order. */
    steps: [string, string, string];
    /** Professor Sheng's line on the first step. */
    greeting: string;
}

/** Briefings for every game type; the 3D simulations follow their fixed checkpoints in `app/Support`. */
const BRIEFINGS: Record<BriefingGameType, Briefing> = {
    quiz_quest: {
        greeting:
            'Quiz Quest time! Think fast, but read every question carefully.',
        intro: 'A quick-fire round of questions from your lessons. Each one has a ticking clock, so trust what you learned.',
        goal: 'Answer as many questions correctly as you can before the timer runs out on each one.',
        steps: [
            'Read the question at the top of the card.',
            'Tap one of the four answers. You have 20 seconds.',
            'Get answers right in a row to build your streak.',
        ],
    },
    memory_match: {
        greeting: "Let's test that memory of yours! Every card has a partner.",
        intro: 'A board of face-down cards. Half of them hold a term, the other half hold what it means.',
        goal: 'Match every term with its meaning in as few moves as you can.',
        steps: [
            'Flip any card to see what is written on it.',
            'Flip a second card. If they belong together, they stay open.',
            'If they do not match, they flip back. Remember where they were!',
        ],
    },
    word_scramble: {
        greeting:
            'Someone mixed up all the letters! Can you put the words back together?',
        intro: 'Each round shows a clue and a jumble of letters. The letters spell the answer, just in the wrong order.',
        goal: 'Unscramble every word using the clue to guide you.',
        steps: [
            'Read the clue to figure out what the word is about.',
            'Look at the mixed-up letters and find the word.',
            'Type your answer and press Enter or Submit.',
        ],
    },
    crossword: {
        greeting:
            'A crossword built from your lessons. Words share letters, so one answer helps another.',
        intro: 'A grid of empty boxes with clues for words going across and down.',
        goal: 'Fill the whole grid with the right words, then check your answers.',
        steps: [
            'Read the Across and Down clues beside the grid.',
            'Type one letter in each box. The small number shows where a word starts.',
            'Press Check Answers when you are done. That locks in your crossword.',
        ],
    },
    hangman: {
        greeting:
            'A word needs rescuing! Guess its letters before you run out of tries.',
        intro: 'Each round hides a word behind blank spaces. A clue tells you what it is about.',
        goal: 'Rescue every word by guessing its letters before you make 6 wrong guesses.',
        steps: [
            'Read the clue above the blank spaces.',
            'Tap a letter. If it is in the word, it fills in the blanks.',
            'Each wrong letter costs a heart for that word. Lose all 6 and the word is lost.',
        ],
    },
    fault_lab: {
        greeting:
            "Welcome to my Fault Lab! We're going to bend rock until it breaks.",
        intro: 'Two blocks of Earth’s crust sit side by side in a 3D lab. You push, pull and slide them to see how faults form and why earthquakes happen.',
        goal: 'Name each force, predict how the blocks move, find the focus and epicenter, and match each force to its fault.',
        steps: [
            'Apply a force to the blocks and watch the rock bend.',
            'Keep adding force until the fault slips.',
            'Answer the checkpoint about what you just saw.',
        ],
    },
    shake_town: {
        greeting:
            'These little towns are about to get shaken. You control the earthquake!',
        intro: 'A 3D map of towns sits above the ground. You set how deep and how strong the earthquake is, then see how each town feels it.',
        goal: 'Find out how depth and magnitude change the shaking each town feels.',
        steps: [
            'Set the earthquake’s depth and magnitude.',
            'Start the quake and watch the towns shake.',
            'Use what you saw to answer each checkpoint or solve the challenge.',
        ],
    },
    wave_tank: {
        greeting:
            "Earthquakes send waves through rock. Let's race them to the station!",
        intro: 'A 3D slab of rock with a recording station on the other side. You send seismic waves through it and watch how the rock moves.',
        goal: 'Tell P, S, Love and Rayleigh waves apart, and learn what the gap between P and S waves tells scientists.',
        steps: [
            'Send a wave and watch how the dots of rock move.',
            'Compare which wave reaches the station first.',
            'Answer the checkpoint about the wave you saw.',
        ],
    },
    quake_tracker: {
        greeting:
            "Time to be an earthquake detective! I've got some real cases for you.",
        intro: 'A 3D map of the Philippines with its faults and trenches. Each case is a real earthquake that needs a source.',
        goal: 'Study the map, then name the fault or trench that caused each earthquake.',
        steps: [
            'Study the map and learn where each fault and trench is.',
            'Open a case and read the evidence.',
            'Pick the source from memory. Fault names hide during a case!',
        ],
    },
    ground_test: {
        greeting:
            "Shaking doesn't just move buildings. It changes the land itself. Let's test it!",
        intro: 'A 3D piece of land you can reshape. Change the slope, the soil and the water, then shake it.',
        goal: 'Learn what causes landslides, liquefaction and ground rupture, then set up land that stays safe.',
        steps: [
            'Change the slope, soil or water in the land.',
            'Shake it and see what happens to the ground.',
            'Answer the checkpoints and solve the challenges.',
        ],
    },
    quake_ready: {
        greeting:
            'Knowing what to do keeps you safe. Let’s get ready together!',
        intro: 'A 3D room at school. First you prepare it, then the shaking starts, then you handle what comes after.',
        goal: 'Make the room safe, do drop, cover and hold on, and make the right choice in every situation after the quake.',
        steps: [
            'Find and fix the dangers, and find what keeps you safe.',
            'When the room shakes, drop, take cover and hold on.',
            'Choose what to do after the quake, step by step.',
        ],
    },
};

const STEPS = 3;

function storageKey(userId: number | null, gameType: string): string {
    return `dulatuon:game-briefing:${userId ?? 'guest'}:${gameType}`;
}

/** True when this student has not yet read the briefing for this kind of game. */
export function shouldShowBriefing(
    userId: number | null,
    gameType: string,
): boolean {
    if (typeof window === 'undefined') {
        return false;
    }
    try {
        return (
            window.localStorage.getItem(storageKey(userId, gameType)) !== '1'
        );
    } catch {
        // No storage (private mode): don't nag on every visit.
        return false;
    }
}

function markSeen(userId: number | null, gameType: string): void {
    try {
        window.localStorage.setItem(storageKey(userId, gameType), '1');
    } catch {
        /* storage unavailable */
    }
}

/**
 * Professor Sheng's briefing before a game: the story, the goal, how to play and the rules.
 * Opens automatically the first time a student meets each kind of game; replayable from
 * "How to play" on the game's start screen.
 */
export function GameBriefing({
    open,
    onClose,
    onStart,
    inMatch = false,
    userId,
    gameType,
    label,
    title,
    description,
    icon: Icon,
    accent,
    points,
    livesTotal,
    livesRemaining,
    isSimulation,
}: {
    open: boolean;
    onClose: () => void;
    /** Starts the match; omitted while the student is out of hearts. */
    onStart?: () => void;
    /** The match is already loaded behind the briefing: the start button only closes it. */
    inMatch?: boolean;
    userId: number | null;
    gameType: BriefingGameType;
    label: string;
    title: string;
    description: string;
    icon: LucideIcon;
    accent: string;
    points: number;
    livesTotal: number;
    livesRemaining: number | null;
    isSimulation: boolean;
}) {
    const [step, setStep] = useState(0);
    // Start from the first step on every open (adjusted during render, not in an effect).
    const [wasOpen, setWasOpen] = useState(open);
    if (wasOpen !== open) {
        setWasOpen(open);
        if (open) {
            setStep(0);
        }
    }
    const briefing = BRIEFINGS[gameType];

    const guides: GuideLine[] = [
        { pose: pose(3), flip: false, line: briefing.greeting },
        {
            pose: pose(2),
            flip: true,
            line: 'Here is what you need to do. Follow these steps and you will do great.',
        },
        {
            pose: pose(7),
            flip: false,
            line: onStart
                ? 'That is everything! Ready when you are.'
                : 'You are out of hearts for now. Come back when they refill!',
        },
    ];

    const close = () => {
        markSeen(userId, gameType);
        onClose();
    };

    const start = () => {
        close();
        onStart?.();
    };

    const rules: { icon: LucideIcon; title: string; text: string }[] = [
        {
            icon: Trophy,
            title: `Up to ${points} points`,
            text: isSimulation
                ? 'Your first answer at each checkpoint is the one that counts.'
                : 'Questions are shuffled every match, so no two runs are the same.',
        },
        {
            icon: Heart,
            title:
                livesRemaining === null
                    ? 'Unlimited hearts'
                    : `${livesTotal} ${livesTotal === 1 ? 'heart' : 'hearts'}`,
            text:
                livesRemaining === null
                    ? 'Play as many times as you like.'
                    : 'Each finished run uses one heart. Hearts refill over time.',
        },
        {
            icon: Target,
            title: 'Climb the class board',
            text: 'Your best score is ranked. A faster time breaks ties.',
        },
    ];

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                if (!value) {
                    close();
                }
            }}
        >
            <DialogContent className="p-0 sm:max-w-xl">
                <div className="overflow-hidden rounded-3xl">
                    {step === 0 && (
                        <>
                            <div className="grid place-items-center bg-game-night px-6 pt-8 pb-6">
                                <span
                                    className="grid size-20 place-items-center text-white [clip-path:polygon(50%_0,93%_25%,93%_75%,50%_100%,7%_75%,7%_25%)]"
                                    style={{ backgroundColor: accent }}
                                >
                                    <Icon
                                        className="size-9"
                                        strokeWidth={2.25}
                                    />
                                </span>
                                <p className="mt-3 text-sm font-bold text-violet-300">
                                    {label}
                                </p>
                            </div>
                            <div className="px-6 pt-4 pb-1">
                                <TourGuide guide={guides[0]} step={0} />
                                <DialogTitle className="font-display text-2xl font-extrabold tracking-[-0.03em]">
                                    {title}
                                </DialogTitle>
                                <DialogDescription className="mt-1 text-base">
                                    {briefing.intro}
                                </DialogDescription>
                                {description && (
                                    <p className="mt-3 rounded-2xl bg-muted/60 p-3 text-sm text-muted-foreground">
                                        {description}
                                    </p>
                                )}
                            </div>
                        </>
                    )}

                    {step === 1 && (
                        <div className="px-6 pt-7 pb-1">
                            <TourGuide guide={guides[1]} step={1} />
                            <DialogTitle className="font-display text-2xl font-extrabold tracking-[-0.03em]">
                                Your goal
                            </DialogTitle>
                            <DialogDescription className="mt-1 text-base">
                                {briefing.goal}
                            </DialogDescription>
                            <ol className="mt-5 grid gap-2">
                                {briefing.steps.map((text, i) => (
                                    <li
                                        key={text}
                                        className="flex items-start gap-3 rounded-2xl bg-muted/60 p-3"
                                    >
                                        <span className="grid size-7 shrink-0 place-items-center rounded-full bg-primary font-display text-sm font-extrabold text-primary-foreground">
                                            {i + 1}
                                        </span>
                                        <span className="pt-0.5 text-sm">
                                            {text}
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    )}

                    {step === 2 && (
                        <div className="px-6 pt-7 pb-1">
                            <TourGuide guide={guides[2]} step={2} />
                            <DialogTitle className="font-display text-2xl font-extrabold tracking-[-0.03em]">
                                Rules and rewards
                            </DialogTitle>
                            <DialogDescription className="mt-1 text-base">
                                How scoring works in this game.
                            </DialogDescription>
                            <ul className="mt-4 grid gap-2 sm:grid-cols-3">
                                {rules.map((rule) => (
                                    <li
                                        key={rule.title}
                                        className="rounded-2xl bg-muted/60 p-3"
                                    >
                                        <rule.icon
                                            className="size-5 text-primary"
                                            aria-hidden
                                        />
                                        <p className="mt-2 text-sm font-bold">
                                            {rule.title}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {rule.text}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                            {onStart && (
                                <Button
                                    variant="play"
                                    size="lg"
                                    className="mt-5 h-13 w-full text-base"
                                    onClick={start}
                                >
                                    <Play className="fill-current" />{' '}
                                    {inMatch ? "Let's play" : 'Start game'}
                                </Button>
                            )}
                        </div>
                    )}

                    <div className="flex items-center justify-between gap-3 px-6 pt-3 pb-6">
                        <div
                            className="flex items-center gap-1.5"
                            aria-label={`Step ${step + 1} of ${STEPS}`}
                        >
                            {Array.from({ length: STEPS }, (_, i) => (
                                <span
                                    key={i}
                                    className={cn(
                                        'h-2 rounded-full transition-all',
                                        i === step
                                            ? 'w-6 bg-primary'
                                            : 'w-2 bg-foreground/20',
                                    )}
                                />
                            ))}
                        </div>
                        <div className="flex items-center gap-2">
                            {step > 0 ? (
                                <Button
                                    variant="ghost"
                                    onClick={() => setStep((s) => s - 1)}
                                >
                                    <ArrowLeft /> Back
                                </Button>
                            ) : (
                                <Button variant="ghost" onClick={close}>
                                    Skip
                                </Button>
                            )}
                            {step < STEPS - 1 ? (
                                <Button onClick={() => setStep((s) => s + 1)}>
                                    Next <ArrowRight />
                                </Button>
                            ) : (
                                !inMatch && (
                                    <Button variant="outline" onClick={close}>
                                        {onStart ? 'Not yet' : 'Done'}
                                    </Button>
                                )
                            )}
                        </div>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}
