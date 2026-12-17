import { SelectField } from '@/components/form/select-field';
import { TextField } from '@/components/form/text-field';
import { InlineSpinner } from '@/components/inline-spinner';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

export const PERIODS = [
    { value: 'monthly', label: 'Monthly' },
    { value: 'midterm', label: 'Mid-term' },
    { value: 'endterm', label: 'End-term' },
];

interface Props {
    kind: 'window' | 'period';
    levelTermId: number;
    /** "Primary, Term 1" */
    name: string;
    period: string;
    onClose: () => void;
}

/** The two level-term actions that need a value: how long a window stays open, and the primary period. */
export function LevelTermDialog({ kind, levelTermId, name, period, onClose }: Props) {
    const form = useForm({ minutes: '60', period });
    const isWindow = kind === 'window';
    const submitLabel = isWindow ? 'Open window' : 'Save period';

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(`/level-terms/${levelTermId}/${isWindow ? 'open-edit-window' : 'assessment-period'}`, { preserveScroll: true, onSuccess: onClose });
    }

    return (
        <Dialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{isWindow ? `Open an edit window for ${name}?` : `Assessment period for ${name}`}</DialogTitle>
                    <DialogDescription>
                        {isWindow
                            ? 'Staff who may enter these marks can change them until the window ends.'
                            : 'Teachers can enter this period and the earlier ones. Admins and the Head of Primary are not limited.'}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    {isWindow ? (
                        <TextField
                            id="minutes"
                            label="Minutes"
                            required
                            inputMode="numeric"
                            helper="1 to 4320 (three days)"
                            value={form.data.minutes}
                            onChange={(v) => form.setData('minutes', v)}
                            error={form.errors.minutes}
                        />
                    ) : (
                        <SelectField
                            id="period"
                            label="Current period"
                            required
                            placeholder="Select period"
                            value={form.data.period}
                            onChange={(v) => form.setData('period', v)}
                            options={PERIODS}
                            error={form.errors.period}
                        />
                    )}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose} disabled={form.processing} className="max-md:h-11">
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing} className="max-md:h-11">
                            {form.processing ? <InlineSpinner label={`${submitLabel}…`} /> : submitLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
