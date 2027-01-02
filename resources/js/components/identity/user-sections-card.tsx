import { ConfirmDialog } from '@/components/confirm-dialog';
import { RefusalNote } from '@/components/identity/lock-note';
import ReasonField from '@/components/identity/reason-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { hasSectionChange, sectionChange, sectionsSentence, toggleSection } from '@/lib/section-preview';
import { type SectionsCardData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useState } from 'react';

interface Props {
    staffId: number;
    staffName: string;
    card: SectionsCardData;
}

/** Which sections a person works in. The server decides what may be ticked and why; this card only shows its words. */
export default function UserSectionsCard({ staffId, staffName, card }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [draft, setDraft] = useState<number[]>(card.held);
    const [reason, setReason] = useState('');
    const [confirming, setConfirming] = useState(false);

    const change = sectionChange(card.sections, card.held, draft);
    const changed = hasSectionChange(change);
    const emptyRefused = draft.length === 0 && !card.canEmpty;

    return (
        <section className="bg-card mt-8 space-y-3 rounded-xl border p-4">
            <h2 className="text-sm font-medium">Sections</h2>
            <p className="text-muted-foreground text-sm">The sections decide which students, classes and marks {staffName} can see.</p>

            <ul className="divide-y rounded-lg border">
                {card.sections.map((section) => {
                    const id = String(section.id);
                    const refusal = card.disabled[id] ?? null;
                    const isHeld = card.held.includes(section.id);
                    const locked = isHeld ? (card.locked[id] ?? null) : null;
                    const warning = isHeld ? (card.warnings[id] ?? null) : null;
                    const disabled = !!refusal || !!locked;

                    return (
                        <li key={section.id}>
                            <Label
                                htmlFor={`section-${section.id}`}
                                className={`flex min-h-11 items-start gap-3 p-3 ${disabled ? 'cursor-not-allowed' : 'cursor-pointer'}`}
                            >
                                <Checkbox
                                    id={`section-${section.id}`}
                                    checked={draft.includes(section.id)}
                                    disabled={disabled}
                                    onCheckedChange={(on) => setDraft(toggleSection(card.sections, draft, section.id, on === true))}
                                    className="mt-0.5"
                                />
                                <span className="min-w-0 flex-1 space-y-1">
                                    <span className="block text-sm font-medium">{section.name}</span>
                                    {(refusal ?? locked) && <RefusalNote inline text={(refusal ?? locked) as string} />}
                                    {warning && !locked && (
                                        <span className="text-warning flex items-start gap-1.5 text-xs font-normal">
                                            <TriangleAlert className="mt-0.5 size-3.5 shrink-0" aria-hidden />
                                            <span>{warning}</span>
                                        </span>
                                    )}
                                </span>
                            </Label>
                        </li>
                    );
                })}
            </ul>

            <ReasonField
                id="sections-reason"
                value={reason}
                onChange={setReason}
                error={errors.reason}
                hint="Required, at least 10 characters. It is kept in the access history."
            />
            <InputError message={errors.sections ?? errors.version ?? errors.section_ids} />
            {emptyRefused && (
                <p className="text-muted-foreground text-xs">A person must keep at least one section. Only an admin can leave someone with none.</p>
            )}

            <Button className="min-h-11" disabled={!changed || emptyRefused} onClick={() => setConfirming(true)}>
                Save sections
            </Button>

            <ConfirmDialog
                open={confirming}
                onOpenChange={setConfirming}
                title={`Change the sections of ${staffName}?`}
                description={sectionsSentence(staffName, change, draft)}
                confirmLabel="Save sections"
                cancelLabel="Keep as it is"
                onConfirm={() =>
                    new Promise<void>((resolve) =>
                        router.put(
                            `/staff/${staffId}/sections`,
                            { section_ids: draft, reason: reason || null, version: card.version },
                            { preserveScroll: true, onSuccess: () => setReason(''), onFinish: () => resolve() },
                        ),
                    )
                }
            />
        </section>
    );
}
