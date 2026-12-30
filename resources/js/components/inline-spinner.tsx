import { CrestMark } from '@/components/crest-mark';

/** Small "working" mark with words: the crest with the swaying torch. Words stay visible; the crest is decoration. */
export function InlineSpinner({ label, className }: { label?: string; className?: string }) {
    return (
        <span role="status" className="inline-flex items-center gap-2">
            <CrestMark size={16} animated className={className} />
            {label ? <span>{label}</span> : <span className="sr-only">Loading</span>}
        </span>
    );
}
