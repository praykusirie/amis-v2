import { InlineSpinner } from '@/components/inline-spinner';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { type ReactNode, useState } from 'react';

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Name the item: "Deactivate Maths?" */
    title: string;
    /** The consequence, in one plain sentence. */
    description: ReactNode;
    /** Outcome wording: "Deactivate", never "OK" or "Yes". */
    confirmLabel: string;
    /** The safe choice: "Keep active". */
    cancelLabel?: string;
    destructive?: boolean;
    /** Extra content under the description, such as a reason field. */
    children?: ReactNode;
    /** Keeps the confirm button off (say why next to it, in the children). */
    confirmDisabled?: boolean;
    /** May return a promise; the dialog shows a pending state until it settles, then closes. */
    onConfirm: () => void | Promise<void>;
}

/** Replaces window.confirm. The safe (cancel) button gets initial focus from Radix AlertDialog. */
export function ConfirmDialog({
    open,
    onOpenChange,
    title,
    description,
    confirmLabel,
    cancelLabel = 'Cancel',
    destructive,
    children,
    confirmDisabled,
    onConfirm,
}: Props) {
    const [pending, setPending] = useState(false);

    async function handleConfirm() {
        setPending(true);
        try {
            await onConfirm();
        } finally {
            setPending(false);
            onOpenChange(false);
        }
    }

    return (
        <AlertDialog open={open} onOpenChange={(o) => !pending && onOpenChange(o)}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{title}</AlertDialogTitle>
                    <AlertDialogDescription>{description}</AlertDialogDescription>
                </AlertDialogHeader>
                {children}
                <AlertDialogFooter>
                    <AlertDialogCancel disabled={pending}>{cancelLabel}</AlertDialogCancel>
                    <Button variant={destructive ? 'destructive' : 'default'} onClick={handleConfirm} disabled={pending || confirmDisabled}>
                        {pending ? <InlineSpinner label={`${confirmLabel}…`} /> : confirmLabel}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
