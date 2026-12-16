import { cn } from '@/lib/utils';
import { LoaderCircle } from 'lucide-react';

export function InlineSpinner({ label, className }: { label?: string; className?: string }) {
    return (
        <span role="status" className="inline-flex items-center gap-2">
            <LoaderCircle className={cn('size-4 animate-spin motion-reduce:animate-none', className)} aria-hidden />
            {label ? <span>{label}</span> : <span className="sr-only">Loading</span>}
        </span>
    );
}
