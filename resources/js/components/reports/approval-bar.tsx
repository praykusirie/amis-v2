import { ConfirmDialog } from '@/components/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { InlineSpinner } from '@/components/inline-spinner';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Textarea } from '@/components/ui/textarea';
import { approvalMessage, approvalWhy, hasRemaining, REASON_MAX, REASON_MIN, reasonProblem } from '@/lib/report-approval';
import { type SharedData } from '@/types';
import { type ApprovalKind, type ApprovalResult, type ClassRun } from '@/types/report-cards';
import { router, usePage } from '@inertiajs/react';
import { BadgeCheck, EyeOff, Info, Layers, Send, Undo2 } from 'lucide-react';
import { useState } from 'react';

const LABEL: Record<ApprovalKind, string> = { approve: 'Approve', publish: 'Publish', unpublish: 'Unpublish', withdraw: 'Withdraw approval' };
const ICON = { approve: BadgeCheck, publish: Send, unpublish: EyeOff, withdraw: Undo2 } as const;
const ORDER: ApprovalKind[] = ['approve', 'publish', 'unpublish', 'withdraw'];

type Ask = { kind: ApprovalKind; scope: 'class' | 'section' };

interface Props {
    run: ClassRun;
    classId: number;
    termId: number;
}

/** Approve, publish, unpublish and withdraw approval for the class (leaders only), with the whole section in a menu. */
export function ApprovalBar({ run, classId, termId }: Props) {
    const flash = usePage<SharedData>().props.flash;
    const result = (flash?.approval ?? null) as ApprovalResult | null;
    const [busy, setBusy] = useState(false);
    const [ask, setAsk] = useState<Ask | null>(null);
    const [reason, setReason] = useState('');
    const [touched, setTouched] = useState(false);

    if (!run.can_approve) {
        return <p className="text-muted-foreground text-xs">Only heads, deputies and administrators approve and publish cards.</p>;
    }

    const whys = Object.fromEntries(ORDER.map((k) => [k, approvalWhy(k, run)])) as Record<ApprovalKind, string | null>;
    const needsReason = ask?.kind === 'unpublish' || ask?.kind === 'withdraw';
    const problem = needsReason ? reasonProblem(reason) : null;

    function send(kind: ApprovalKind, scope: 'class' | 'section', why?: string): Promise<void> {
        return new Promise((resolve) => {
            router.post(
                `/reports/cards/${kind}`,
                { class_id: classId, term_id: termId, ...(scope === 'section' ? { scope } : {}), ...(why ? { reason: why.trim() } : {}) },
                {
                    preserveScroll: true,
                    onStart: () => setBusy(true),
                    onFinish: () => {
                        setBusy(false);
                        resolve();
                    },
                },
            );
        });
    }

    function press(kind: ApprovalKind, scope: 'class' | 'section') {
        // Approving one class changes nothing the parents see, so it needs no question; everything else asks first.
        if (kind === 'approve' && scope === 'class') {
            void send(kind, scope);
            return;
        }
        setReason('');
        setTouched(false);
        setAsk({ kind, scope });
    }

    const where = ask?.scope === 'section' ? `all of ${run.section.name}` : 'this class';
    const text: Record<ApprovalKind, { title: string; body: string; ok: string }> = {
        approve: {
            title: `Approve the cards of ${where}?`,
            body: 'Every ready card is approved and its comments and ratings are locked. This may take several presses.',
            ok: 'Approve',
        },
        publish: {
            title: `Publish the approved cards of ${where}?`,
            body: 'Parents can then download these cards. Nothing is sent to them yet.',
            ok: 'Publish',
        },
        unpublish: {
            title: `Unpublish the cards of ${where}?`,
            body: 'Parents can no longer download them. The cards stay approved and locked.',
            ok: 'Unpublish',
        },
        withdraw: {
            title: `Withdraw approval for ${where}?`,
            body: 'The cards go back to drafts and their comments and ratings can be changed again.',
            ok: 'Withdraw approval',
        },
    };

    return (
        <div className="space-y-2">
            <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Approval actions">
                {ORDER.map((kind) => {
                    const Icon = ICON[kind];
                    return (
                        <Button
                            key={kind}
                            variant="outline"
                            onClick={() => press(kind, 'class')}
                            disabled={busy || whys[kind] !== null}
                            aria-describedby={whys[kind] ? `approval-why-${kind}` : undefined}
                            className="max-md:h-11"
                        >
                            {busy && ask === null && kind === 'approve' ? (
                                <InlineSpinner label="Working" />
                            ) : (
                                <>
                                    <Icon aria-hidden /> {LABEL[kind]}
                                </>
                            )}
                        </Button>
                    );
                })}
                {run.can_approve_section && (
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                variant="outline"
                                disabled={busy || !run.term_open}
                                aria-describedby="approval-section-why"
                                className="max-md:h-11"
                            >
                                <Layers aria-hidden /> Whole section
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="start">
                            <DropdownMenuLabel>{run.section.name}, every class</DropdownMenuLabel>
                            <DropdownMenuSeparator />
                            {ORDER.map((kind) => {
                                const Icon = ICON[kind];
                                return (
                                    <DropdownMenuItem key={kind} onSelect={() => press(kind, 'section')} className="min-h-11">
                                        <Icon aria-hidden /> {LABEL[kind]}
                                    </DropdownMenuItem>
                                );
                            })}
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>
            <div className="text-muted-foreground space-y-0.5 text-xs">
                {ORDER.filter((k) => whys[k]).map((k) => (
                    <p key={k} id={`approval-why-${k}`}>
                        {LABEL[k]}: {whys[k]}
                    </p>
                ))}
                {run.can_approve_section && (
                    <p id="approval-section-why">
                        {run.term_open ? 'Whole section works on every class of the section.' : 'Whole section: cards are not open for this term.'}
                    </p>
                )}
            </div>
            {approvalMessage(result) && (
                <Alert role="status">
                    <Info aria-hidden />
                    <AlertTitle>{hasRemaining(result) ? 'Not finished yet' : 'Done'}</AlertTitle>
                    <AlertDescription>{approvalMessage(result)}</AlertDescription>
                </Alert>
            )}
            {ask && (
                <ConfirmDialog
                    open
                    onOpenChange={(o) => !o && setAsk(null)}
                    title={text[ask.kind].title}
                    description={text[ask.kind].body}
                    confirmLabel={text[ask.kind].ok}
                    cancelLabel="Not now"
                    destructive={needsReason}
                    confirmDisabled={problem !== null}
                    onConfirm={() => send(ask.kind, ask.scope, needsReason ? reason : undefined)}
                >
                    {needsReason && (
                        <FormField
                            id="approval-reason"
                            label="Reason"
                            required
                            helper={`${reason.trim().length} of ${REASON_MAX} characters, at least ${REASON_MIN}. Do not type a pupil's name.`}
                            error={touched ? (problem ?? undefined) : undefined}
                        >
                            <Textarea
                                value={reason}
                                rows={3}
                                maxLength={REASON_MAX}
                                onChange={(e) => setReason(e.target.value)}
                                onBlur={() => setTouched(true)}
                            />
                        </FormField>
                    )}
                </ConfirmDialog>
            )}
        </div>
    );
}
