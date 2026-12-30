import { CrestMark } from '@/components/crest-mark';
import { START_FADE_MS, readStart, rememberStart, shouldShowStart, startDuration } from '@/lib/start-screen';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

function tabStorage(): Storage | null {
    try {
        return typeof window === 'undefined' ? null : window.sessionStorage;
    } catch {
        return null;
    }
}

/**
 * The start screen, once after signing in: the crest with its torch, the name and a short welcome, then it fades.
 * A click or any key skips it. Reduced motion: still crest, shorter. Decorative; the sentence is the announcement.
 */
export function StartScreen() {
    const { auth } = usePage<SharedData>().props;
    const userId = auth?.user?.id ?? null;
    const [phase, setPhase] = useState<'off' | 'on' | 'fading'>(() =>
        shouldShowStart({ userId, stored: readStart(tabStorage()), pathname: window.location.pathname }) ? 'on' : 'off',
    );

    useEffect(() => {
        if (phase !== 'on' || userId === null) {
            return;
        }
        rememberStart(tabStorage(), userId);
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const timer = window.setTimeout(() => setPhase('fading'), startDuration(reduced));
        const skip = () => setPhase('fading');
        window.addEventListener('keydown', skip);
        window.addEventListener('pointerdown', skip);

        return () => {
            window.clearTimeout(timer);
            window.removeEventListener('keydown', skip);
            window.removeEventListener('pointerdown', skip);
        };
    }, [phase, userId]);

    useEffect(() => {
        if (phase !== 'fading') {
            return;
        }
        const timer = window.setTimeout(() => setPhase('off'), START_FADE_MS);

        return () => window.clearTimeout(timer);
    }, [phase]);

    if (phase === 'off') {
        return null;
    }

    return (
        <div
            role="status"
            aria-live="polite"
            className={`bg-background fixed inset-0 z-[100] flex flex-col items-center justify-center gap-4 transition-opacity duration-300 ${
                phase === 'fading' ? 'opacity-0' : 'opacity-100'
            }`}
        >
            <span className="start-ignite">
                <CrestMark size={120} animated />
            </span>
            <p className="text-3xl tracking-tight">
                <span className="font-medium">my</span>
                <span className="text-primary font-bold">AMIS</span>
            </p>
            <p className="text-muted-foreground text-sm">Welcome. Opening your school…</p>
        </div>
    );
}
