import { type FlipbookPage } from '@/components/flipbook/flipbook-types';
import { File } from 'lucide-react';

// ─── Types ────────────────────────────────────────────────────────────────────
export type ContentType = 'pdf' | 'word' | 'video' | 'youtube' | 'flipbook';

export interface ContentItem {
    id: string;
    dbId?: number;
    type: ContentType;
    title: string;
    description?: string;
    url?: string;
    filename?: string;
    file?: File;
    pages?: FlipbookPage[];
}

export type QuestionType =
    | 'multiple_choice'
    | 'true_false'
    | 'identification'
    | 'matching'
    | 'fill_blank';

/**
 * One quiz question. `correctIndex`, `acceptedAnswers`, `matchKey` and
 * `blankAnswers` are the answer key: the server leaves them out for students.
 */
export interface QuizQuestion {
    id: string;
    dbId?: number;
    /** Missing on older questions, which are multiple choice. */
    type?: QuestionType;
    question: string;
    /** Choices (multiple choice, true or false) or Column B terms (matching). */
    options: string[];
    correctIndex: number;
    /** Identification: any of these is right. */
    acceptedAnswers?: string[];
    /** Matching: Column A descriptions. */
    prompts?: string[];
    /** Matching: the option index that answers each prompt. */
    matchKey?: number[];
    /** Fill in the blank: the text, with ___ where each blank goes. */
    passage?: string;
    /** Fill in the blank: terms shown to students to choose from. */
    wordBank?: string[];
    /** Fill in the blank: the accepted answers for each blank. */
    blankAnswers?: string[][];
    /** Points for each right answer (each pair or blank). Defaults to 1. */
    pointsEach?: number;
}

/**
 * A student's answer: a choice index, typed text, one choice index per matching
 * item, or the text typed in each blank.
 */
export type QuizAnswer = number | string | (number | string | null)[] | null;

export interface Quiz {
    id: string;
    dbId?: number;
    kind: 'quiz';
    title: string;
    description: string;
    /** Minutes, when the quiz has a time limit. */
    timeLimit?: number | null;
    questions: QuizQuestion[];
}

export interface AssignmentSubmission {
    id: number;
    submissionType?: 'text' | 'file' | 'video' | 'both';
    textContent?: string | null;
    videoUrl?: string | null;
    fileName: string | null;
    filePath: string | null;
    fileSize: number | null;
    submittedAt: string;
    status: 'submitted' | 'graded' | 'late';
    grade?: {
        points: number;
        possible: number;
        percent: number;
        feedback: string | null;
        gradedAt: string | null;
    } | null;
}

export interface Assignment {
    id: string;
    dbId?: number;
    kind: 'assignment';
    title: string;
    instructions: string;
    dueDate: string;
    maxScore: number;
}

export type Assessment = Quiz | Assignment;

export interface Meeting {
    id: string;
    dbId?: number;
    title: string;
    description: string;
    meetLink: string;
    scheduledAt: string;
    timezone: string;
    durationMinutes: number | null;
}

export type GameType =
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

export interface GameItem {
    prompt: string;
    answer: string;
    distractors: string[];
}

export interface Game {
    id: string;
    dbId?: number;
    title: string;
    description?: string;
    gameType: GameType;
    points: number;
    lives: number;
    difficulty?: GameDifficulty | null;
    items: GameItem[];
}

export type GameDifficulty = 'easy' | 'moderate' | 'hard';

export interface Session {
    id: string;
    dbId?: number;
    itemType: 'session';
    title: string;
    contents: ContentItem[];
    assessments: Assessment[];
    meetings: Meeting[];
    games?: Game[];
    /** Item ids in the order students go through them, across every kind. */
    order?: string[];
}

export interface LessonGroup {
    id: string;
    dbId?: number;
    itemType: 'lesson-group';
    title: string;
    sessions: Session[];
}

export type ModuleItem = Session | LessonGroup;

export interface CourseModule {
    id: string;
    dbId?: number;
    title: string;
    /** The level this module's games are expected to match. */
    difficulty?: GameDifficulty | null;
    items: ModuleItem[];
}

export interface Course {
    id: string;
    slug: string;
    courseTitle: string;
    description: string;
    modules: CourseModule[];
}

/** The course's pre-test and post-test, which sit outside the modules. */
export interface CourseGates {
    pretest: Quiz | null;
    posttest: Quiz | null;
}

export interface Placement {
    taken: boolean;
    /** First pre-test attempt, as a percentage. */
    score: number | null;
    level: GameDifficulty | null;
}

export interface CourseData {
    id: number;
    title: string;
    description: string;
    course_code: string;
    level: 'Beginner' | 'Intermediate' | 'Advanced';
    status: 'draft' | 'published' | 'archived';
    thumbnail: string | null;
    thumbnail_focus: string;
    intro_video: string | null;
    /** The student's pre-test placement; null when the course has no pre-test or for staff. */
    placement?: Placement | null;
    instructor: { id: number; name: string } | null;
}
