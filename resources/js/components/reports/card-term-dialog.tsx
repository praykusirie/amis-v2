import { FormField } from '@/components/form/form-field';
import { InlineSpinner } from '@/components/inline-spinner';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { useForm } from '@inertiajs/react';
import { Lock, LockOpen, X } from 'lucide-react';

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    termId: number;
    sectionId: number;
    sectionName: string;
    /** What the button will do: open a closed term, or close an open one. */
    mode: 'open' | 'closed';
}

/** Admin only. A reason of 10 or more characters is kept with the term (and shown to admins); the audit row keeps only its length. */
export function CardTermDialog({ open, onOpenChange, termId, sectionId, sectionName, mode }: Props) {
    const form = useForm({ term_id: termId, section_id: sectionId, mode, reason: '' });
    const opening = mode === 'open';

    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.transform((d) => ({ ...d, term_id: termId, section_id: sectionId, mode }));
        form.put('/reports/cards/terms', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('reason');
                onOpenChange(false);
            },
        });
    }

    return (
        <Dialog open={open} onOpenChange={(o) => !form.processing && onOpenChange(o)}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>{opening ? `Open cards for ${sectionName}?` : `Close cards for ${sectionName}?`}</DialogTitle>
                        <DialogDescription>
                            {opening
                                ? 'Staff can then make report cards for this section and term. Cards made before the results are released carry a DRAFT mark.'
                                : 'No new cards can be made for this section and term. A run that is going stops at its next step. Cards already made stay.'}
                        </DialogDescription>
                    </DialogHeader>
                    <FormField
                        id="card-term-reason"
                        label="Reason"
                        required
                        helper="At least 10 characters. Do not type a pupil's name."
                        error={form.errors.reason}
                    >
                        <Textarea value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} rows={3} maxLength={500} />
                    </FormField>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                            disabled={form.processing}
                            className="max-md:h-11"
                        >
                            <X aria-hidden /> Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing} className="max-md:h-11">
                            {form.processing ? (
                                <InlineSpinner label="Saving" />
                            ) : opening ? (
                                <>
                                    <LockOpen aria-hidden /> Open cards
                                </>
                            ) : (
                                <>
                                    <Lock aria-hidden /> Close cards
                                </>
                            )}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
