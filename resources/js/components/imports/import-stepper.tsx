import { cn } from '@/lib/utils';
import { Check } from 'lucide-react';

const STEPS = ['Upload', 'Check', 'Review', 'Import', 'Result'] as const;
export type ImportStep = (typeof STEPS)[number];

/** Where the user is in the import. Icon plus text, never colour alone. */
export function ImportStepper({ current }: { current: ImportStep }) {
    const at = STEPS.indexOf(current);
    return (
        <nav aria-label="Import progress" className="mb-6">
            <ol className="flex flex-wrap items-center gap-x-2 gap-y-2 text-sm">
                {STEPS.map((step, i) => (
                    <li key={step} aria-current={i === at ? 'step' : undefined} className="flex items-center gap-2">
                        <span
                            className={cn(
                                'flex size-6 items-center justify-center rounded-full border text-xs font-medium',
                                i < at && 'bg-success-bg text-success border-success/30',
                                i === at && 'bg-primary text-primary-foreground border-primary',
                                i > at && 'text-muted-foreground',
                            )}
                        >
                            {i < at ? <Check className="size-3.5" aria-hidden /> : i + 1}
                        </span>
                        <span className={cn(i === at ? 'font-medium' : 'text-muted-foreground')}>
                            {step}
                            {i < at && <span className="sr-only"> (done)</span>}
                            {i === at && <span className="sr-only"> (current step)</span>}
                        </span>
                        {i < STEPS.length - 1 && (
                            <span aria-hidden className="text-muted-foreground">
                                ›
                            </span>
                        )}
                    </li>
                ))}
            </ol>
        </nav>
    );
}
