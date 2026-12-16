import { cn } from '@/lib/utils';
import { CircleAlert } from 'lucide-react';
import { HTMLAttributes } from 'react';

/** Field error: icon plus plain text under the field, never colour alone. */
export default function InputError({ message, className = '', ...props }: HTMLAttributes<HTMLParagraphElement> & { message?: string }) {
    return message ? (
        <p {...props} className={cn('text-destructive flex items-start gap-1.5 text-sm', className)}>
            <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden />
            <span>{message}</span>
        </p>
    ) : null;
}
