import {
    AssessmentPicker,
    AssignmentBuilder,
    ContentPicker,
    GameBuilder,
    MeetingBuilder,
    QuizBuilder,
    type CourseGateKind,
} from '@/components/course-player/builders';
import {
    CONTENT_META,
    GAME_TYPE_META,
    SIMULATION_GAMES,
    lessonEntries,
    lessonLabel,
    type LessonEntry,
} from '@/components/course-player/helpers';
import {
    type Assessment,
    type ContentItem,
    type CourseModule,
    type Game,
    type Meeting,
    type Quiz,
    type Session,
} from '@/components/course-player/types';
import {
    flipbookDraftKey,
    formatDraftTime,
    readFlipbookDraft,
} from '@/components/flipbook/flipbook-draft';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { type SharedData } from '@/types';
import {
    DndContext,
    KeyboardSensor,
    PointerSensor,
    closestCenter,
    useSensor,
    useSensors,
    type DragEndEvent,
} from '@dnd-kit/core';
import {
    SortableContext,
    arrayMove,
    sortableKeyboardCoordinates,
    useSortable,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    BookOpen,
    ClipboardList,
    ExternalLink,
    Gamepad2,
    GripVertical,
    History,
    PenLine,
    Pencil,
    Trash2,
    Video,
    type LucideIcon,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';

// ─── Content Panel Editor (right panel, edit mode) ────────────────────────────
export interface ContentPanelEditorProps {
    session: Session;
    courseId?: string;
    /** The module the session sits in, so new games can be checked against its difficulty. */
    module?: Pick<CourseModule, 'title' | 'difficulty'> | null;
    onAddContent: (c: ContentItem) => void;
    onUpdateContent: (c: ContentItem) => void;
    onDeleteContent: (id: string) => void;
    onAddAssessment: (a: Assessment) => void;
    onUpdateAssessment: (a: Assessment) => void;
    onDeleteAssessment: (id: string) => void;
    onAddMeeting: (m: Meeting) => void;
    onUpdateMeeting: (m: Meeting) => void;
    onDeleteMeeting: (id: string) => void;
    onAddGame: (g: Game) => void;
    onUpdateGame: (g: Game) => void;
    onDeleteGame: (id: string) => void;
    /** Which course gates exist, so the picker can offer the missing ones. */
    existingGates?: Record<CourseGateKind, boolean>;
    onAddGate?: (kind: CourseGateKind, quiz: Quiz) => Promise<boolean>;
    /** Save a new order for every item in this lesson, as item ids top to bottom. */
    onReorder?: (ids: string[]) => void;
}
export function ContentPanelEditor({
    session,
    courseId,
    module = null,
    onAddContent,
    onUpdateContent,
    onDeleteContent,
    onAddAssessment,
    onUpdateAssessment,
    onDeleteAssessment,
    onAddMeeting,
    onUpdateMeeting,
    onDeleteMeeting,
    onAddGame,
    onUpdateGame,
    onDeleteGame,
    existingGates,
    onAddGate,
    onReorder,
}: ContentPanelEditorProps) {
    type PanelMode =
        | 'list'
        | 'add-content'
        | 'edit-content'
        | 'add-assessment'
        | 'edit-assessment'
        | 'add-meeting'
        | 'edit-meeting'
        | 'add-game'
        | 'edit-game';
    const [mode, setMode] = useState<PanelMode>('list');
    const [resumeDraft, setResumeDraft] = useState(false);
    const { auth } = usePage<SharedData>().props;
    const pendingDraft =
        mode === 'list'
            ? readFlipbookDraft(
                  flipbookDraftKey(auth.user?.id, courseId, session.id),
              )
            : null;
    const [editingContent, setEditingContent] = useState<ContentItem | null>(
        null,
    );
    const [editingAssessment, setEditingAssessment] =
        useState<Assessment | null>(null);
    const [editingMeeting, setEditingMeeting] = useState<Meeting | null>(null);
    const [editingGame, setEditingGame] = useState<Game | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<{
        type: 'content' | 'assessment' | 'meeting' | 'game';
        id: string;
        name: string;
    } | null>(null);

    const games = session.games ?? [];

    const reset = () => {
        setMode('list');
        setResumeDraft(false);
        setEditingContent(null);
        setEditingAssessment(null);
        setEditingMeeting(null);
        setEditingGame(null);
    };

    if (mode === 'add-content' || mode === 'edit-content')
        return (
            <EditorFrame onBack={reset}>
                <ContentPicker
                    initial={editingContent ?? undefined}
                    courseId={courseId}
                    lessonId={session.id}
                    resumeDraft={resumeDraft}
                    onSave={(item) => {
                        if (mode === 'edit-content') {
                            onUpdateContent(item);
                        } else {
                            onAddContent(item);
                        }
                        reset();
                    }}
                    onCancel={reset}
                />
            </EditorFrame>
        );

    if (mode === 'add-assessment' || mode === 'edit-assessment') {
        const isEditAssessment =
            mode === 'edit-assessment' && editingAssessment;
        return (
            <EditorFrame
                onBack={reset}
                title={
                    !isEditAssessment
                        ? 'Add assessment'
                        : editingAssessment.kind === 'quiz'
                          ? 'Edit quiz'
                          : 'Edit assignment'
                }
            >
                {isEditAssessment ? (
                    editingAssessment.kind === 'quiz' ? (
                        <QuizBuilder
                            initial={editingAssessment}
                            onSave={(q) => {
                                onUpdateAssessment(q);
                                reset();
                            }}
                            onCancel={reset}
                        />
                    ) : (
                        <AssignmentBuilder
                            initial={editingAssessment}
                            onSave={(a) => {
                                onUpdateAssessment(a);
                                reset();
                            }}
                            onCancel={reset}
                        />
                    )
                ) : (
                    <AssessmentPicker
                        onAdd={(a) => {
                            onAddAssessment(a);
                            reset();
                        }}
                        onCancel={reset}
                        existingGates={existingGates}
                        onAddGate={
                            onAddGate &&
                            ((kind, quiz) => {
                                void onAddGate(kind, quiz).then(
                                    (saved) => saved && reset(),
                                );
                            })
                        }
                    />
                )}
            </EditorFrame>
        );
    }

    if (mode === 'add-meeting' || mode === 'edit-meeting')
        return (
            <EditorFrame
                onBack={reset}
                title={
                    mode === 'edit-meeting'
                        ? 'Edit meeting'
                        : 'Schedule meeting'
                }
            >
                <MeetingBuilder
                    initial={editingMeeting ?? undefined}
                    onSave={(m) => {
                        if (mode === 'edit-meeting') {
                            onUpdateMeeting(m);
                        } else {
                            onAddMeeting(m);
                        }
                        reset();
                    }}
                    onCancel={reset}
                />
            </EditorFrame>
        );

    if (mode === 'add-game' || mode === 'edit-game')
        return (
            <EditorFrame
                onBack={reset}
                title={mode === 'edit-game' ? 'Edit game' : 'Add game'}
            >
                <GameBuilder
                    initial={editingGame ?? undefined}
                    moduleDifficulty={module?.difficulty ?? null}
                    moduleTitle={module?.title}
                    onSave={(g) => {
                        if (mode === 'edit-game') {
                            onUpdateGame(g);
                        } else {
                            onAddGame(g);
                        }
                        reset();
                    }}
                    onCancel={reset}
                />
            </EditorFrame>
        );

    const entries = lessonEntries(session);
    const canSort = !!onReorder && entries.length > 1;

    const summary = (
        [
            [session.contents.length, 'material'],
            [session.assessments.length, 'assessment'],
            [games.length, 'game'],
            [session.meetings.length, 'meeting'],
        ] as Array<[number, string]>
    )
        .filter(([n]) => n > 0)
        .map(([n, word]) => countOf(n, word))
        .join(' · ');

    const addChoices: AddChoice[] = [
        {
            label: 'Material',
            hint: 'A flipbook, video or file to read or watch',
            icon: BookOpen,
            onClick: () => setMode('add-content'),
        },
        {
            label: 'Assessment',
            hint: 'A quiz or assignment that checks understanding',
            icon: ClipboardList,
            onClick: () => setMode('add-assessment'),
        },
        {
            label: 'Game',
            hint: 'A lab or challenge to practise and earn XP',
            icon: Gamepad2,
            onClick: () => {
                setEditingGame(null);
                setMode('add-game');
            },
        },
        {
            label: 'Meeting',
            hint: 'A live class with a link to join',
            icon: Video,
            onClick: () => setMode('add-meeting'),
        },
    ];

    const renderEntry = (entry: LessonEntry, index: number) => {
        const shared = { id: entry.id, step: index + 1, sortable: canSort };
        if (entry.kind === 'content') {
            const c = entry.item;
            return (
                <EditorRow
                    key={c.id}
                    {...shared}
                    title={c.title}
                    meta={`Material · ${CONTENT_META[c.type].label}`}
                    icon={
                        <ItemIcon className={CONTENT_META[c.type].badge}>
                            {CONTENT_META[c.type].icon}
                        </ItemIcon>
                    }
                    onEdit={() => {
                        setEditingContent(c);
                        setMode('edit-content');
                    }}
                    onDelete={() =>
                        setDeleteTarget({
                            type: 'content',
                            id: c.id,
                            name: c.title,
                        })
                    }
                />
            );
        }
        if (entry.kind === 'assessment') {
            const a = entry.item;
            return (
                <EditorRow
                    key={a.id}
                    {...shared}
                    title={a.title}
                    meta={
                        a.kind === 'quiz'
                            ? `Quiz · ${countOf(a.questions.length, 'question')}`
                            : `Assignment · ${a.maxScore} pts${a.dueDate ? ` · Due ${a.dueDate}` : ''}`
                    }
                    icon={
                        a.kind === 'quiz' ? (
                            <ItemIcon className="bg-primary/10 text-primary">
                                <ClipboardList className="size-4" />
                            </ItemIcon>
                        ) : (
                            <ItemIcon className="bg-amber-100 text-amber-700 dark:bg-amber-400/15 dark:text-amber-300">
                                <PenLine className="size-4" />
                            </ItemIcon>
                        )
                    }
                    onEdit={() => {
                        setEditingAssessment(a);
                        setMode('edit-assessment');
                    }}
                    onDelete={() =>
                        setDeleteTarget({
                            type: 'assessment',
                            id: a.id,
                            name: a.title,
                        })
                    }
                />
            );
        }
        if (entry.kind === 'game') {
            const g = entry.item;
            const meta = GAME_TYPE_META[g.gameType];
            return (
                <EditorRow
                    key={g.id}
                    {...shared}
                    title={g.title}
                    meta={[
                        `Game · ${meta.label}`,
                        countOf(g.items.length, gameUnit(g)),
                        countOf(g.points, 'pt'),
                        g.lives > 0
                            ? `${g.lives} ${g.lives === 1 ? 'life' : 'lives'} a day`
                            : null,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                    icon={
                        <ItemIcon className={meta.chip}>
                            <meta.icon className="size-4" />
                        </ItemIcon>
                    }
                    onEdit={() => {
                        setEditingGame(g);
                        setMode('edit-game');
                    }}
                    onDelete={() =>
                        setDeleteTarget({
                            type: 'game',
                            id: g.id,
                            name: g.title,
                        })
                    }
                />
            );
        }
        const m = entry.item;
        const meetDate = new Date(m.scheduledAt);
        const dateStr = meetDate.toLocaleDateString('en-US', {
            timeZone: m.timezone,
            weekday: 'short',
            month: 'short',
            day: 'numeric',
        });
        const timeOptions = {
            timeZone: m.timezone,
            hour: '2-digit',
            minute: '2-digit',
            hour12: true,
        } as const;
        const timeStr = meetDate.toLocaleTimeString('en-US', timeOptions);
        const endStr = m.durationMinutes
            ? new Date(
                  meetDate.getTime() + m.durationMinutes * 60000,
              ).toLocaleTimeString('en-US', timeOptions)
            : null;
        const tzCity =
            m.timezone.split('/').pop()?.replace(/_/g, ' ') ?? m.timezone;
        return (
            <EditorRow
                key={m.id}
                {...shared}
                title={m.title}
                meta={`Meeting · ${dateStr} · ${timeStr}${endStr ? ` to ${endStr}` : ''} (${tzCity})`}
                icon={
                    <ItemIcon className="bg-emerald-100 text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300">
                        <Video className="size-4" />
                    </ItemIcon>
                }
                trailing={
                    <a
                        href={m.meetLink}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="relative z-10 inline-flex h-8 items-center gap-1 rounded-lg px-2 text-xs font-semibold text-primary transition-colors hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none pointer-coarse:h-11"
                    >
                        Join
                        <ExternalLink className="size-3.5" />
                    </a>
                }
                onEdit={() => {
                    setEditingMeeting(m);
                    setMode('edit-meeting');
                }}
                onDelete={() =>
                    setDeleteTarget({
                        type: 'meeting',
                        id: m.id,
                        name: m.title,
                    })
                }
            />
        );
    };

    return (
        <div className="flex flex-1 flex-col overflow-y-auto">
            <div className="mx-auto w-full max-w-3xl px-4 py-5 sm:px-6 sm:py-7">
                <header className="mb-5">
                    <h2 className="font-display text-2xl leading-tight font-semibold tracking-[-0.02em] text-foreground">
                        {lessonLabel(session.title)}
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {summary || 'Nothing in this lesson yet.'}
                    </p>
                </header>

                <section
                    aria-labelledby="lesson-flow-title"
                    className="overflow-hidden rounded-2xl border bg-card shadow-panel"
                >
                    <div className="flex min-h-12 flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5 sm:px-5">
                        <h3
                            id="lesson-flow-title"
                            className="text-sm font-semibold text-foreground"
                        >
                            In this lesson
                        </h3>
                        <p className="text-xs text-muted-foreground sm:ml-auto">
                            {canSort
                                ? 'Students go top to bottom. Drag to reorder.'
                                : 'Students go through these top to bottom.'}
                        </p>
                    </div>

                    {pendingDraft && (
                        <div className="relative flex items-center gap-3 border-t bg-amber-50 px-4 py-2.5 transition-colors hover:bg-amber-100 sm:px-5 dark:bg-amber-400/10 dark:hover:bg-amber-400/15">
                            <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-amber-200 text-amber-800 dark:bg-amber-400/20 dark:text-amber-200">
                                <History className="size-4" />
                            </span>
                            <div className="min-w-0 flex-1">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setResumeDraft(true);
                                        setMode('add-content');
                                    }}
                                    className="block w-full truncate text-left text-sm font-semibold text-amber-950 after:absolute after:inset-0 focus-visible:outline-none dark:text-amber-100"
                                >
                                    {pendingDraft.title || 'Untitled flipbook'}
                                </button>
                                <p className="truncate text-xs text-amber-900/80 dark:text-amber-200/80">
                                    Unsaved draft ·{' '}
                                    {countOf(pendingDraft.pages.length, 'page')}{' '}
                                    · {formatDraftTime(pendingDraft.savedAt)}
                                </p>
                            </div>
                            <span className="shrink-0 text-xs font-semibold text-amber-900 dark:text-amber-200">
                                Continue
                            </span>
                        </div>
                    )}

                    {entries.length === 0 ? (
                        <div className="border-t px-4 py-4 sm:px-5">
                            <p className="mb-3 text-sm text-muted-foreground">
                                Add the first step. You can mix materials,
                                assessments, games and meetings in any order.
                            </p>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {addChoices.map((choice) => (
                                    <button
                                        key={choice.label}
                                        type="button"
                                        onClick={choice.onClick}
                                        className="flex items-center gap-3 rounded-xl border border-dashed px-3 py-3 text-left transition-colors hover:border-primary/40 hover:bg-primary/5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                            <choice.icon className="size-4" />
                                        </span>
                                        <span className="min-w-0">
                                            <span className="block text-sm font-semibold text-foreground">
                                                Add {choice.label.toLowerCase()}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {choice.hint}
                                            </span>
                                        </span>
                                    </button>
                                ))}
                            </div>
                        </div>
                    ) : (
                        <>
                            <SortableList
                                ids={entries.map((entry) => entry.id)}
                                onReorder={canSort ? onReorder : undefined}
                            >
                                <ol className="divide-y border-t">
                                    {entries.map(renderEntry)}
                                </ol>
                            </SortableList>
                            <div className="flex flex-wrap items-center gap-1 border-t bg-muted/40 px-3 py-2 sm:px-4">
                                <span className="px-1 text-xs font-semibold text-muted-foreground">
                                    Add
                                </span>
                                {addChoices.map((choice) => (
                                    <Button
                                        key={choice.label}
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={choice.onClick}
                                        title={choice.hint}
                                        className="text-foreground hover:bg-primary/10 hover:text-primary pointer-coarse:h-11"
                                    >
                                        <choice.icon className="text-primary" />
                                        {choice.label}
                                    </Button>
                                ))}
                            </div>
                        </>
                    )}
                </section>
            </div>

            {/* Delete confirm dialog */}
            <Dialog
                open={!!deleteTarget}
                onOpenChange={() => setDeleteTarget(null)}
            >
                <DialogContent className="max-w-sm">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <AlertTriangle className="size-5 text-destructive" />
                            Delete this{' '}
                            {deleteTarget?.type === 'content'
                                ? 'material'
                                : deleteTarget?.type}
                            ?
                        </DialogTitle>
                    </DialogHeader>
                    <p className="text-sm text-muted-foreground">
                        <strong className="font-semibold text-foreground">
                            {deleteTarget?.name}
                        </strong>{' '}
                        will be removed from this lesson. This can't be undone.
                    </p>
                    <DialogFooter className="gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setDeleteTarget(null)}
                        >
                            Cancel
                        </Button>
                        <Button
                            variant="destructive"
                            onClick={() => {
                                if (!deleteTarget) return;
                                if (deleteTarget.type === 'content')
                                    onDeleteContent(deleteTarget.id);
                                else if (deleteTarget.type === 'assessment')
                                    onDeleteAssessment(deleteTarget.id);
                                else if (deleteTarget.type === 'game')
                                    onDeleteGame(deleteTarget.id);
                                else onDeleteMeeting(deleteTarget.id);
                                setDeleteTarget(null);
                            }}
                        >
                            Delete
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}

function countOf(n: number, word: string): string {
    return `${n} ${word}${n === 1 ? '' : 's'}`;
}

function gameUnit(game: Game): string {
    if (SIMULATION_GAMES.includes(game.gameType)) return 'checkpoint';
    if (game.gameType === 'memory_match') return 'pair';
    if (game.gameType === 'crossword' || game.gameType === 'hangman')
        return 'word';
    return 'question';
}

/** Full-page frame for adding or editing one lesson item. */
function EditorFrame({
    title,
    onBack,
    children,
}: {
    title?: string;
    onBack: () => void;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-1 flex-col overflow-y-auto">
            <div className="mx-auto w-full max-w-3xl px-4 py-5 sm:px-6 sm:py-7">
                <button
                    type="button"
                    onClick={onBack}
                    className="-ml-2 inline-flex h-9 items-center gap-1.5 rounded-lg px-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none pointer-coarse:h-11"
                >
                    <ArrowLeft className="size-4" />
                    Back to lesson
                </button>
                {title && (
                    <h2 className="mt-2 font-display text-2xl leading-tight font-semibold tracking-[-0.02em] text-foreground">
                        {title}
                    </h2>
                )}
                <div className="mt-4 rounded-3xl border bg-card p-4 shadow-panel sm:p-6">
                    {children}
                </div>
            </div>
        </div>
    );
}

interface AddChoice {
    label: string;
    hint: string;
    icon: LucideIcon;
    onClick: () => void;
}

/** Lets the rows inside be dragged into a new order; renders them as-is when `onReorder` is missing. */
function SortableList({
    ids,
    onReorder,
    children,
}: {
    ids: string[];
    onReorder?: (ids: string[]) => void;
    children: ReactNode;
}) {
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 5 } }),
        useSensor(KeyboardSensor, {
            coordinateGetter: sortableKeyboardCoordinates,
        }),
    );
    if (!onReorder) {
        return <>{children}</>;
    }
    const handleDragEnd = ({ active, over }: DragEndEvent) => {
        if (!over || active.id === over.id) {
            return;
        }
        const fromIndex = ids.indexOf(String(active.id));
        const toIndex = ids.indexOf(String(over.id));
        if (fromIndex !== -1 && toIndex !== -1) {
            onReorder(arrayMove(ids, fromIndex, toIndex));
        }
    };
    return (
        <DndContext
            sensors={sensors}
            collisionDetection={closestCenter}
            onDragEnd={handleDragEnd}
        >
            <SortableContext items={ids} strategy={verticalListSortingStrategy}>
                {children}
            </SortableContext>
        </DndContext>
    );
}

function ItemIcon({
    className,
    children,
}: {
    className: string;
    children: ReactNode;
}) {
    return (
        <span
            aria-hidden
            className={`flex size-8 shrink-0 items-center justify-center rounded-lg ${className}`}
        >
            {children}
        </span>
    );
}

/** A lesson item: the whole row opens the editor; edit and delete show on hover, focus and touch. */
function EditorRow({
    id,
    step,
    sortable = false,
    title,
    meta,
    icon,
    trailing,
    onEdit,
    onDelete,
}: {
    id: string;
    /** Position in the lesson, from 1. */
    step: number;
    /** Show a drag handle; the row must sit inside a SortableList. */
    sortable?: boolean;
    title: string;
    meta: string;
    icon: ReactNode;
    trailing?: ReactNode;
    onEdit: () => void;
    onDelete: () => void;
}) {
    const {
        attributes,
        listeners,
        setNodeRef,
        setActivatorNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({ id, disabled: !sortable });
    const action =
        'relative z-10 flex size-8 items-center justify-center rounded-lg text-muted-foreground transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none pointer-coarse:size-11';
    return (
        <li
            ref={setNodeRef}
            style={{
                transform: CSS.Translate.toString(transform),
                transition,
            }}
            className={`group relative flex items-center gap-3 px-4 py-2.5 transition-colors focus-within:bg-accent/60 hover:bg-accent/60 sm:px-5 ${sortable ? 'pl-1.5 sm:pl-2.5' : ''} ${isDragging ? 'z-20 bg-card shadow-float ring-1 ring-primary/30' : ''}`}
        >
            {sortable && (
                <button
                    type="button"
                    ref={setActivatorNodeRef}
                    {...attributes}
                    {...listeners}
                    aria-label={`Move ${title}`}
                    className="relative z-10 -mr-1.5 flex h-8 w-6 shrink-0 cursor-grab touch-none items-center justify-center rounded-md text-muted-foreground/70 transition-colors hover:bg-background hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none active:cursor-grabbing pointer-coarse:h-11 pointer-coarse:w-8"
                >
                    <GripVertical className="size-4" />
                </button>
            )}
            <span
                aria-label={`Step ${step}`}
                className="w-4 shrink-0 text-right text-xs font-semibold text-muted-foreground tabular-nums"
            >
                {step}
            </span>
            {icon}
            <div className="min-w-0 flex-1">
                <button
                    type="button"
                    onClick={onEdit}
                    className="block w-full truncate text-left text-sm font-medium text-foreground after:absolute after:inset-0 focus-visible:outline-none"
                >
                    {title}
                </button>
                <p className="truncate text-xs text-muted-foreground">{meta}</p>
            </div>
            {trailing}
            <div className="flex shrink-0 items-center gap-0.5 opacity-0 transition-opacity group-focus-within:opacity-100 group-hover:opacity-100 pointer-coarse:opacity-100">
                <button
                    type="button"
                    onClick={onEdit}
                    aria-label={`Edit ${title}`}
                    className={`${action} hover:bg-background hover:text-foreground`}
                >
                    <Pencil className="size-4" />
                </button>
                <button
                    type="button"
                    onClick={onDelete}
                    aria-label={`Delete ${title}`}
                    className={`${action} hover:bg-destructive/10 hover:text-destructive`}
                >
                    <Trash2 className="size-4" />
                </button>
            </div>
        </li>
    );
}
