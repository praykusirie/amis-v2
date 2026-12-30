import { LockedChip } from '@/components/assessment/locked-chip';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { SelectField } from '@/components/form/select-field';
import { useUnsavedChanges } from '@/components/form/use-unsaved-changes';
import { InlineSpinner } from '@/components/inline-spinner';
import { PageHeader } from '@/components/page-header';
import { TableSkeleton } from '@/components/skeletons';
import { StatusPill } from '@/components/status-pill';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useOwnVisit } from '@/hooks/use-own-visit';
import AppLayout from '@/layouts/app-layout';
import {
    applyResults,
    applySuggestion,
    cellToSend,
    initRows,
    isDirty,
    keepMine,
    problem,
    readyToSend,
    suggestionField,
    type CommentKind,
    type CommentRow,
    type ServerCommentCell,
    type Suggestion,
} from '@/lib/comment-grid';
import { postComments } from '@/lib/marks-api';
import { type BreadcrumbItem } from '@/types';
import { type CommentPageProps } from '@/types/assessment';
import { Head } from '@inertiajs/react';
import { CircleAlert, Lock, Sparkles } from 'lucide-react';
import { useState } from 'react';

const COPY: Record<CommentKind, { title: string; description: string; path: string }> = {
    class: {
        title: 'Class comments',
        description: 'The comment for each student on their report card, for the current term. Press Save when you have finished.',
        path: '/assessment/comments/class',
    },
    subject: {
        title: 'Subject comments',
        description: 'One subject at a time, for the current term. Secondary classes only. Press Save when you have finished.',
        path: '/assessment/comments/subject',
    },
};

/** Both comment pages: pick a class (and a subject), write, ask for suggestions, save all changes at once. */
export function CommentsPage({ kind, props }: { kind: CommentKind; props: CommentPageProps }) {
    const { classes, note, term, grid, selection } = props;
    const copy = COPY[kind];
    const breadcrumbs: BreadcrumbItem[] = [{ title: copy.title, href: copy.path }];
    const { loading, get } = useOwnVisit();
    const go = (query: Record<string, string | number | null | undefined>) =>
        get(copy.path, Object.fromEntries(Object.entries(query).filter(([, v]) => v !== null && v !== undefined && v !== '')), {
            preserveScroll: true,
        });
    const subjects = classes.find((c) => c.id === selection.class_id)?.subjects ?? [];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={copy.title} />
            <div className="p-4 md:p-6">
                <PageHeader title={copy.title} description={copy.description} />

                {note && <EmptyState title="No classes to choose from" description={note} />}

                <div className={`mb-4 grid gap-3 sm:grid-cols-2 ${note ? 'hidden' : ''}`}>
                    <SelectField
                        id="class_id"
                        label="Class"
                        value={String(selection.class_id ?? '')}
                        placeholder="Choose a class"
                        options={classes.map((c) => ({ value: String(c.id), label: c.name }))}
                        onChange={(v) => go({ class_id: v })}
                    />
                    {kind === 'subject' && (
                        <SelectField
                            id="subject_id"
                            label="Subject"
                            value={String(selection.subject_id ?? '')}
                            placeholder="Choose a subject"
                            options={subjects.map((s) => ({ value: String(s.id), label: s.name }))}
                            onChange={(v) => go({ class_id: selection.class_id, subject_id: v })}
                        />
                    )}
                </div>

                {note ? null : loading ? (
                    <TableSkeleton columns={['Student', 'Comment']} label="Loading comments" />
                ) : grid.state === 'ready' && term && grid.limits && grid.level ? (
                    <Sheet key={`${term.id}-${selection.class_id}-${selection.subject_id ?? ''}`} kind={kind} props={props} />
                ) : (
                    <EmptyState
                        title={grid.state === 'no_students' ? 'No students to comment on' : 'Nothing to show yet'}
                        description={grid.message ?? undefined}
                    />
                )}
            </div>
        </AppLayout>
    );
}

function Sheet({ kind, props }: { kind: CommentKind; props: CommentPageProps }) {
    const { grid, term, selection } = props;
    const level = grid.level!;
    const limits = grid.limits!;
    const [rows, setRows] = useState<Record<number, CommentRow>>(() => initRows(grid.students));
    const [suggestions, setSuggestions] = useState<Record<number, Suggestion>>({});
    const [touched, setTouched] = useState<Record<number, boolean>>({});
    const [saving, setSaving] = useState(false);
    const [asking, setAsking] = useState(false);
    const [locked, setLocked] = useState<string | null>(null);
    const [note, setNote] = useState<{ tone: 'error' | 'info'; title: string; message: string } | null>(null);

    const readOnly = !grid.editable || locked !== null;
    const target = { level_term_id: term?.id, class_id: selection.class_id, ...(kind === 'subject' ? { subject_id: selection.subject_id } : {}) };
    const field = suggestionField(kind, level);
    const dirtyCount = Object.values(rows).filter(isDirty).length;
    const { dialog } = useUnsavedChanges(dirtyCount > 0, saving);

    function edit(id: number, name: keyof CommentRow['fields'], value: string) {
        setRows((r) => ({
            ...r,
            [id]: { ...r[id], fields: { ...r[id].fields, [name]: value }, status: r[id].status === 'saved' ? 'idle' : r[id].status },
        }));
    }

    async function save() {
        const { cells, blocked } = readyToSend(rows, kind, limits);
        if (blocked.length > 0) {
            setTouched(Object.fromEntries(blocked.map((r) => [r.studentId, true])));
            setNote({ tone: 'error', title: 'Nothing was saved', message: 'Fix the comments marked below, then press Save again.' });

            return;
        }
        if (cells.length === 0) {
            return;
        }
        setSaving(true);
        const out = await postComments<{ cells: ServerCommentCell[] }>(`comments/${kind}`, {
            ...target,
            cells: cells.map((r) => cellToSend(r, kind, level)),
        });
        setSaving(false);
        if (out.ok) {
            const bad = out.data.cells.filter((c) => c.status !== 'saved').length;
            setRows((r) => applyResults(r, out.data.cells));
            setNote(
                bad === 0
                    ? {
                          tone: 'info',
                          title: 'Saved',
                          message: `${out.data.cells.length} ${out.data.cells.length === 1 ? 'comment' : 'comments'} saved.`,
                      }
                    : {
                          tone: 'error',
                          title: 'Some comments were not saved',
                          message: `${bad} of ${out.data.cells.length} need your attention below. The others were saved.`,
                      },
            );
        } else if (out.kind === 'locked') {
            setLocked(out.message);
            setNote({
                tone: 'error',
                title: 'Comments are closed',
                message: `${out.message} What you typed is still shown below but was not saved.`,
            });
        } else {
            setNote({ tone: 'error', title: 'Nothing was saved', message: out.message });
        }
    }

    async function suggest() {
        setAsking(true);
        const out = await postComments<{ suggestions: Record<string, Suggestion> }>(`comments/${kind}/suggest`, {
            ...target,
            student_ids: grid.students.filter((s) => !s.locked).map((s) => s.id),
        });
        setAsking(false);
        if (!out.ok) {
            setNote({ tone: 'error', title: 'No suggestions', message: out.message });

            return;
        }
        const byId = Object.fromEntries(Object.entries(out.data.suggestions).map(([id, s]) => [Number(id), s]));
        setSuggestions(byId);
        const filled = Object.keys(byId).filter((id) => byId[Number(id)].text && rows[Number(id)].fields[field].trim() === '').length;
        setRows((r) =>
            Object.fromEntries(
                Object.entries(r).map(([id, row]) => [id, byId[Number(id)] ? applySuggestion(row, byId[Number(id)], field, true) : row]),
            ),
        );
        const none = Object.values(byId).filter((s) => !s.text).length;
        setNote({
            tone: 'info',
            title: 'Suggestions added',
            message: `${filled} empty ${filled === 1 ? 'box' : 'boxes'} filled. ${none > 0 ? `${none} students have no grade or no rule yet. ` : ''}Edit the text, then press Save. Nothing is saved until you do.`,
        });
    }

    const label = kind === 'subject' ? 'Generated comment' : level === 'primary' ? 'Class comment' : 'Generated comment';

    return (
        <div className="space-y-4">
            {(grid.message || locked) && (
                <Alert>
                    <Lock className="size-4" aria-hidden />
                    <AlertTitle>Comments are read only</AlertTitle>
                    <AlertDescription>{locked ?? grid.message}</AlertDescription>
                </Alert>
            )}
            {note && (
                <Alert variant={note.tone === 'error' ? 'destructive' : 'default'} role={note.tone === 'error' ? 'alert' : 'status'}>
                    <CircleAlert className="size-4" aria-hidden />
                    <AlertTitle>{note.title}</AlertTitle>
                    <AlertDescription>{note.message}</AlertDescription>
                </Alert>
            )}

            <ul className="space-y-3" aria-label="Students">
                {grid.students.map((s) => {
                    const row = rows[s.id];
                    const issue = touched[s.id] && isDirty(row) ? problem(row, kind, limits) : null;
                    const suggestion = suggestions[s.id];
                    const showClass = kind === 'class';
                    const notesLength = row.fields.class_teacher_notes.length;
                    const ro = readOnly || s.locked === true;

                    return (
                        <li
                            key={s.id}
                            className="bg-card space-y-3 rounded-xl border p-3 md:p-4"
                            onBlur={() => setTouched((t) => ({ ...t, [s.id]: true }))}
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p className="font-medium">{s.name}</p>
                                    <p className="text-muted-foreground text-xs">{s.admission_number}</p>
                                </div>
                                {s.locked && <LockedChip />}
                                {row.status === 'saved' && <StatusPill variant="success">Saved</StatusPill>}
                                {row.status === 'idle' && isDirty(row) && <StatusPill variant="pending">Not saved yet</StatusPill>}
                                {row.status === 'conflict' && <StatusPill variant="warning">Changed by someone else</StatusPill>}
                                {row.status === 'error' && <StatusPill variant="error">Not saved</StatusPill>}
                            </div>

                            {showClass && (
                                <FormField
                                    id={`notes-${s.id}`}
                                    label={level === 'primary' ? 'Class comment' : 'Class teacher comment'}
                                    required
                                    error={issue ?? undefined}
                                    helper={`${notesLength} of ${limits.notes_max} characters${limits.notes_min > 1 ? `, at least ${limits.notes_min}` : ''}`}
                                >
                                    <Textarea
                                        rows={3}
                                        value={row.fields.class_teacher_notes}
                                        readOnly={ro || saving}
                                        onChange={(e) => edit(s.id, 'class_teacher_notes', e.target.value)}
                                    />
                                </FormField>
                            )}

                            {(kind === 'subject' || level === 'secondary') && (
                                <div className="grid gap-3 md:grid-cols-2">
                                    <FormField id={`strengths-${s.id}`} label="Strengths">
                                        <Textarea
                                            rows={2}
                                            value={row.fields.strengths}
                                            readOnly={ro || saving}
                                            onChange={(e) => edit(s.id, 'strengths', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id={`areas-${s.id}`} label="Areas for improvement">
                                        <Textarea
                                            rows={2}
                                            value={row.fields.areas_for_improvement}
                                            readOnly={ro || saving}
                                            onChange={(e) => edit(s.id, 'areas_for_improvement', e.target.value)}
                                        />
                                    </FormField>
                                </div>
                            )}

                            {field === 'auto_comment' && (
                                <FormField
                                    id={`auto-${s.id}`}
                                    label={label}
                                    helper="Filled from the school's comment rules when you press Suggest. You can change it."
                                >
                                    <Textarea
                                        rows={2}
                                        value={row.fields.auto_comment}
                                        readOnly={ro || saving}
                                        onChange={(e) => edit(s.id, 'auto_comment', e.target.value)}
                                    />
                                </FormField>
                            )}

                            {kind === 'subject' && issue && <p className="text-destructive text-sm">{issue}</p>}

                            {row.message && (
                                <p className="text-destructive text-sm" role="alert">
                                    {row.message}
                                </p>
                            )}
                            <div className="flex flex-wrap gap-2">
                                {row.status === 'conflict' && (
                                    <>
                                        <Button
                                            size="sm"
                                            className="max-md:h-11"
                                            onClick={() => setRows((r) => ({ ...r, [s.id]: keepMine(r[s.id]) }))}
                                        >
                                            Keep mine
                                        </Button>
                                        <Button size="sm" variant="outline" className="max-md:h-11" onClick={() => window.location.reload()}>
                                            Reload to see theirs
                                        </Button>
                                    </>
                                )}
                                {!ro && suggestion?.text && row.fields[field] !== suggestion.text && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="max-md:h-11"
                                        onClick={() => setRows((r) => ({ ...r, [s.id]: applySuggestion(r[s.id], suggestion, field, false) }))}
                                    >
                                        <Sparkles className="size-4" aria-hidden />
                                        Use suggestion
                                    </Button>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ul>

            {!readOnly && (
                <div className="bg-background sticky bottom-0 -mx-4 flex flex-wrap items-center gap-3 border-t px-4 py-3 md:-mx-6 md:px-6">
                    <Button variant="outline" className="max-md:h-11" onClick={suggest} disabled={asking || saving}>
                        {asking ? (
                            <InlineSpinner label="Asking…" />
                        ) : (
                            <>
                                <Sparkles className="size-4" aria-hidden />
                                Suggest comments
                            </>
                        )}
                    </Button>
                    <Button className="max-md:h-11" onClick={save} disabled={saving || dirtyCount === 0}>
                        {saving ? <InlineSpinner label="Saving…" /> : 'Save comments'}
                    </Button>
                    <p className="text-muted-foreground text-sm" role="status" aria-live="polite">
                        {saving
                            ? 'Saving…'
                            : dirtyCount === 0
                              ? 'No changes'
                              : `${dirtyCount} ${dirtyCount === 1 ? 'change' : 'changes'} not saved yet`}
                    </p>
                </div>
            )}
            {dialog}
        </div>
    );
}
