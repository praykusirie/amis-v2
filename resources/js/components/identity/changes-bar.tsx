import ReasonField from '@/components/identity/reason-field';
import { InlineSpinner } from '@/components/inline-spinner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { type ModuleDiff, type ModuleSummary } from '@/lib/permissions';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';

interface Props {
    roleName: string;
    count: number;
    diff: ModuleDiff[];
    summary: ModuleSummary[];
    reason: string;
    onReason: (v: string) => void;
    reasonError?: string;
    /** Save-level errors (version conflict, rule refused) in plain language. */
    error?: string;
    saving: boolean;
    onSave: () => void;
    onDiscard: () => void;
}

/** Sticky bar shown once there is a change. The reason field lives here so it appears only when needed. */
export function ChangesBar({ roleName, count, diff, summary, reason, onReason, reasonError, error, saving, onSave, onDiscard }: Props) {
    const [open, setOpen] = useState(false);

    return (
        <section
            aria-label="Unsaved changes"
            className="bg-background max-h-[75vh] space-y-3 overflow-y-auto rounded-t-lg border-t p-3 shadow-md sm:p-4"
        >
            <Collapsible open={open} onOpenChange={setOpen}>
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm font-medium">
                        {count} {count === 1 ? 'change' : 'changes'} to {roleName}
                    </p>
                    <CollapsibleTrigger
                        aria-controls="changes-details"
                        aria-expanded={open}
                        className="focus-visible:ring-ring flex min-h-11 items-center gap-1 rounded-md px-2 text-sm underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:outline-none"
                    >
                        {open ? 'Hide details' : 'Show details'}
                        <ChevronDown className={`size-4 ${open ? 'rotate-180' : ''}`} aria-hidden />
                    </CollapsibleTrigger>
                </div>

                <CollapsibleContent id="changes-details" className="space-y-4 pt-2 text-sm">
                    <div>
                        <h3 className="font-medium">What changes</h3>
                        <ul className="mt-1 space-y-1">
                            {diff.map((m) => (
                                <li key={m.module}>
                                    <span className="text-muted-foreground">{m.module}: </span>
                                    {m.added.length > 0 && <span>Adding: {m.added.join(', ')}. </span>}
                                    {m.removed.length > 0 && <span>Removing: {m.removed.join(', ')}.</span>}
                                </li>
                            ))}
                        </ul>
                    </div>
                    <div>
                        <h3 className="font-medium">After saving, {roleName} will be able to:</h3>
                        {summary.length === 0 ? (
                            <p className="text-muted-foreground mt-1">Do nothing in the system: no permissions are held.</p>
                        ) : (
                            <ul className="mt-1 space-y-1">
                                {summary.map((m) => (
                                    <li key={m.module}>
                                        <span className="font-medium">{m.module}</span> ({m.held} of {m.total})
                                        {m.added.length > 0 && <span>. New: {m.added.join(', ')}</span>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </CollapsibleContent>
            </Collapsible>

            <ReasonField id="toggle-reason" value={reason} onChange={onReason} error={reasonError} hint="Required, at least 10 characters." />
            <InputError message={error} role="alert" />

            <div className="flex flex-wrap gap-2">
                <Button className="min-h-11" onClick={onSave} disabled={saving}>
                    {saving ? <InlineSpinner label="Saving…" /> : 'Save changes'}
                </Button>
                <Button variant="outline" className="min-h-11" onClick={onDiscard} disabled={saving}>
                    Discard
                </Button>
            </div>
        </section>
    );
}
