import { type CellStatus } from '@/lib/marks-grid';
import { AlertTriangle, Check, CircleAlert, Loader2, Lock, WifiOff } from 'lucide-react';
import { type ReactNode } from 'react';

/** What each cell state looks like beside the cell: an icon and words for screen readers, never colour alone. */
export const indicators: Partial<Record<CellStatus, { label: string; icon: ReactNode; tone: string }>> = {
    dirty: { label: 'Waiting to save', icon: <Loader2 className="size-4" aria-hidden />, tone: 'text-muted-foreground' },
    saving: { label: 'Saving', icon: <Loader2 className="size-4 animate-spin" aria-hidden />, tone: 'text-muted-foreground' },
    saved: { label: 'Saved', icon: <Check className="size-4" aria-hidden />, tone: 'text-primary' },
    error: { label: 'Not saved, see the note below the grid', icon: <CircleAlert className="size-4" aria-hidden />, tone: 'text-destructive' },
    conflict: { label: 'Changed by someone else', icon: <AlertTriangle className="size-4" aria-hidden />, tone: 'text-destructive' },
    locked: { label: 'Entry closed, not saved', icon: <Lock className="size-4" aria-hidden />, tone: 'text-destructive' },
    offline: { label: 'Offline, not saved', icon: <WifiOff className="size-4" aria-hidden />, tone: 'text-destructive' },
    signin: { label: 'Signed out, not saved', icon: <WifiOff className="size-4" aria-hidden />, tone: 'text-destructive' },
};
