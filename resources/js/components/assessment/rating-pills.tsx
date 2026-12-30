import { arrowTarget, pillsFor, type PillOption, type PillTone } from '@/lib/rating-pills';
import { cn } from '@/lib/utils';
import { ArrowDown, Check } from 'lucide-react';
import { useMemo, useRef, type KeyboardEvent } from 'react';

/** Pale tints only: the lowest level is a pale red tint plus a mark, never solid red and never colour alone. */
const SELECTED: Record<PillTone, string> = {
    low: 'bg-destructive/10 text-destructive border-destructive/40',
    mid: 'bg-warning-bg text-warning border-warning/40',
    meet: 'bg-info-bg text-info border-info/40',
    high: 'bg-success-bg text-success border-success/40',
    plain: 'bg-muted text-foreground border-foreground/30',
};

type Props = {
    options: (PillOption & { description?: string | null })[];
    /** The id of the chosen level, or null when nothing is rated. */
    value: number | null;
    disabled?: boolean;
    invalid?: boolean;
    /** Names the group for screen readers, for example "Pupil name, Criterion". */
    label: string;
    onChoose: (optionId: number) => void;
    /** Called when the group takes focus, so the grid knows which cell is selected (for Clear). */
    onFocus?: () => void;
};

/**
 * One tap picks a level, as in the Apps Script. Tab enters the group at the chosen pill (or the first), the arrow
 * keys only MOVE focus, and Space or Enter picks the focused pill. Moving never saves, so arrowing across the pills
 * cannot write a value. Tapping the chosen pill again changes nothing (Clear stays a separate button).
 */
export function RatingPills({ options, value, disabled = false, invalid = false, label, onChoose, onFocus }: Props) {
    const pills = useMemo(() => pillsFor(options), [options]);
    const refs = useRef<(HTMLButtonElement | null)[]>([]);
    const chosen = pills.findIndex((p) => p.option.id === value);
    // The one pill that takes Tab: the chosen one, or the first while nothing is rated.
    const tabbable = chosen >= 0 ? chosen : 0;

    function onKeyDown(event: KeyboardEvent<HTMLButtonElement>, index: number) {
        const next = arrowTarget(event.key, index, pills.length);
        if (next === null) {
            return;
        }
        event.preventDefault();
        refs.current[next]?.focus();
    }

    return (
        <div role="radiogroup" aria-label={label} aria-invalid={invalid || undefined} className="flex flex-nowrap gap-1.5" onFocus={onFocus}>
            {pills.map((pill, index) => {
                const on = pill.option.id === value;

                return (
                    <button
                        key={pill.option.id}
                        ref={(el) => {
                            refs.current[index] = el;
                        }}
                        type="button"
                        role="radio"
                        aria-checked={on}
                        aria-label={pill.option.label}
                        title={pill.option.label}
                        disabled={disabled}
                        tabIndex={index === tabbable ? 0 : -1}
                        onClick={() => {
                            if (!on) {
                                onChoose(pill.option.id);
                            }
                        }}
                        onKeyDown={(e) => onKeyDown(e, index)}
                        className={cn(
                            'focus-visible:ring-ring/50 inline-flex min-h-11 min-w-14 flex-1 items-center justify-center gap-1 rounded-full border px-3.5 text-sm font-semibold transition-colors outline-none focus-visible:ring-[3px] sm:flex-none',
                            on ? SELECTED[pill.tone] : 'bg-background text-muted-foreground border-input hover:bg-muted',
                            invalid && 'border-destructive',
                            disabled && 'cursor-not-allowed opacity-60',
                        )}
                    >
                        {on && <Check className="size-3.5" aria-hidden />}
                        {pill.lowest && !on && <ArrowDown className="size-3.5 opacity-70" aria-hidden />}
                        {pill.short}
                    </button>
                );
            })}
        </div>
    );
}

/** The key above a grid: each short label next to its full name. Every pill is also named for screen readers. */
export function RatingPillsLegend({ options }: { options: PillOption[] }) {
    const pills = useMemo(() => pillsFor(options), [options]);

    return (
        <ul className="text-muted-foreground flex flex-wrap gap-x-4 gap-y-1 text-sm" aria-label="Rating levels">
            {pills.map((p) => (
                <li key={p.option.id}>
                    <span className={cn('me-1.5 inline-flex rounded-full border px-2 text-xs font-semibold', SELECTED[p.tone])}>{p.short}</span>
                    {p.option.label}
                </li>
            ))}
        </ul>
    );
}
