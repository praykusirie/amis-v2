import { ConfirmDialog } from '@/components/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { Textarea } from '@/components/ui/textarea';
import { router } from '@inertiajs/react';
import { useState } from 'react';

export interface Decision {
    url: string;
    decision: 'approved' | 'rejected';
    /** What is being decided, for the title: "Approve Paper one?" */
    name: string;
}

interface Props {
    decision: Decision | null;
    onClose: () => void;
    /** The request field the text goes in. */
    field: 'comment' | 'note';
    label: string;
}

/** Approve or reject with a few words. A rejection cannot be confirmed without them. */
export function DecisionDialog({ decision, onClose, field, label }: Props) {
    const [text, setText] = useState('');
    const rejecting = decision?.decision === 'rejected';
    const close = () => {
        setText('');
        onClose();
    };

    return (
        <ConfirmDialog
            open={decision !== null}
            onOpenChange={(open) => !open && close()}
            title={`${rejecting ? 'Reject' : 'Approve'} ${decision?.name ?? ''}?`}
            description={rejecting ? 'The teacher reads your reason. This cannot be undone.' : 'This cannot be undone.'}
            confirmLabel={rejecting ? 'Reject' : 'Approve'}
            destructive={rejecting}
            confirmDisabled={rejecting && text.trim() === ''}
            onConfirm={() =>
                new Promise<void>((resolve) => {
                    router.post(decision!.url, { decision: decision!.decision, [field]: text }, { preserveScroll: true, onFinish: () => resolve() });
                })
            }
        >
            <FormField id="decision_text" label={rejecting ? `${label} (required)` : `${label} (optional)`}>
                {(c) => <Textarea {...c} rows={3} maxLength={2000} value={text} onChange={(e) => setText(e.target.value)} />}
            </FormField>
        </ConfirmDialog>
    );
}
