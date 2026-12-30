import { CrestMark } from '@/components/crest-mark';
import { type ButtonPhase } from '@/lib/button-phase';
import { Check } from 'lucide-react';
import type { ReactNode } from 'react';

interface Props {
    phase: ButtonPhase;
    loadingText: string;
    successText: string;
    children: ReactNode;
}

/** What goes inside a button for each phase. Idle and pending keep the normal label so a quick save never flashes. */
export function ButtonFace({ phase, loadingText, successText, children }: Props) {
    if (phase === 'busy') {
        return (
            <>
                <CrestMark size={18} animated />
                <span>{loadingText}</span>
            </>
        );
    }
    if (phase === 'success') {
        return (
            <>
                <Check className="size-4" aria-hidden />
                <span>{successText}</span>
            </>
        );
    }
    return <>{children}</>;
}
