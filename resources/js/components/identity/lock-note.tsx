import { LOCK_TEXT, SENSITIVE_TEXT, type LockKind } from '@/lib/permissions';
import { Lock, ShieldAlert } from 'lucide-react';

/** Why a row cannot be changed, as icon plus text (never only a tooltip or a greyed switch). */
export function LockNote({ kind, id }: { kind: LockKind; id?: string }) {
    return (
        <p id={id} className="text-muted-foreground flex items-start gap-1.5 text-xs">
            <Lock className="mt-0.5 size-3.5 shrink-0" aria-hidden />
            <span>{LOCK_TEXT[kind]}</span>
        </p>
    );
}

export function SensitiveNote({ id }: { id?: string }) {
    return (
        <p id={id} className="text-warning flex items-start gap-1.5 text-xs">
            <ShieldAlert className="mt-0.5 size-3.5 shrink-0" aria-hidden />
            <span>{SENSITIVE_TEXT}</span>
        </p>
    );
}

/** The server's own words for why a switch is off (same look as LockNote). `inline` renders spans, for use inside a label. */
export function RefusalNote({ text, id, inline }: { text: string; id?: string; inline?: boolean }) {
    const Tag = inline ? 'span' : 'p';

    return (
        <Tag id={id} className={`text-muted-foreground flex items-start gap-1.5 text-xs ${inline ? 'font-normal' : ''}`}>
            <Lock className="mt-0.5 size-3.5 shrink-0" aria-hidden />
            <span>{text}</span>
        </Tag>
    );
}
