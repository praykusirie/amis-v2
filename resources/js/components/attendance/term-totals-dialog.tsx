import { FormField } from '@/components/form/form-field';
import { TextField } from '@/components/form/text-field';
import { InlineSpinner } from '@/components/inline-spinner';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { changedFields } from '@/lib/term-totals';
import { type TotalsRow } from '@/types/attendance';
import { router } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    row: TotalsRow | null;
    classId: number;
    termId: number;
    onClose: () => void;
}

/** One pupil's two numbers and the reason. A blank box means "leave this number alone". Errors stay next to the field. */
export function TermTotalsDialog({ row, classId, termId, onClose }: Props) {
    return (
        <Dialog open={row !== null} onOpenChange={(o) => !o && onClose()}>
            <DialogContent>{row && <Form key={row.student_id} row={row} classId={classId} termId={termId} onClose={onClose} />}</DialogContent>
        </Dialog>
    );
}

function Form({ row, classId, termId, onClose }: Omit<Props, 'row'> & { row: TotalsRow }) {
    const [school, setSchool] = useState(row.days_of_school === null ? '' : String(row.days_of_school));
    const [absent, setAbsent] = useState(row.days_absent === null ? '' : String(row.days_absent));
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    function save() {
        const changed = changedFields(row, { days_of_school: school, days_absent: absent });
        if (Object.keys(changed).length === 0) {
            setErrors({ days_of_school: 'Change at least one number.' });

            return;
        }
        setSaving(true);
        router.put(
            '/attendance/term-totals',
            { class_id: classId, term_id: termId, student_id: row.student_id, reason, ...changed },
            {
                preserveScroll: true,
                onSuccess: () => onClose(),
                onError: (e) => setErrors(e),
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                save();
            }}
        >
            <DialogHeader>
                <DialogTitle>Term totals for {row.name}</DialogTitle>
                <DialogDescription>
                    Numbers you type here are kept. A later sync from the registers will not change them. Leave a box as it is to keep that number.
                </DialogDescription>
            </DialogHeader>
            <div className="my-4 grid gap-4 sm:grid-cols-2">
                <TextField
                    id="days_of_school"
                    label="Days of school"
                    type="number"
                    inputMode="numeric"
                    value={school}
                    error={errors.days_of_school}
                    onChange={setSchool}
                />
                <TextField
                    id="days_absent"
                    label="Days absent"
                    type="number"
                    inputMode="numeric"
                    value={absent}
                    error={errors.days_absent}
                    onChange={setAbsent}
                />
                <div className="sm:col-span-2">
                    <FormField
                        id="reason"
                        label="Reason for the change"
                        required
                        helper="At least 10 characters. It is kept in the audit log."
                        error={errors.reason}
                    >
                        {(control) => <Textarea {...control} value={reason} maxLength={255} rows={2} onChange={(e) => setReason(e.target.value)} />}
                    </FormField>
                </div>
                {(errors.term || errors.student_id) && (
                    <Alert variant="destructive" role="alert" className="sm:col-span-2">
                        <AlertDescription>{errors.term ?? errors.student_id}</AlertDescription>
                    </Alert>
                )}
            </div>
            <DialogFooter className="gap-2 max-sm:flex-col-reverse">
                <Button type="button" variant="outline" className="max-md:h-11" onClick={onClose} disabled={saving}>
                    Cancel
                </Button>
                <Button type="submit" className="max-md:h-11" disabled={saving}>
                    {saving ? <InlineSpinner label="Saving…" /> : 'Save totals'}
                </Button>
            </DialogFooter>
        </form>
    );
}
