import { Slot } from '@radix-ui/react-slot';
import { cva, type VariantProps } from 'class-variance-authority';
import * as React from 'react';

import { ButtonFace } from '@/components/button-face';
import { useButtonPhase } from '@/hooks/use-button-phase';
import { isClickable, liveMessage } from '@/lib/button-phase';

import { cn } from '@/lib/utils';

const buttonVariants = cva(
    'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-[10px] text-sm font-medium ring-offset-background transition-colors focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0',
    {
        variants: {
            variant: {
                default: 'bg-primary text-primary-foreground hover:bg-primary/90',
                destructive: 'bg-destructive text-destructive-foreground hover:bg-destructive/90',
                outline: 'border border-input bg-background hover:bg-accent hover:text-accent-foreground',
                secondary: 'bg-secondary text-secondary-foreground hover:bg-secondary/80',
                ghost: 'hover:bg-accent hover:text-accent-foreground',
                link: 'text-primary underline-offset-4 hover:underline',
                dark: 'bg-[#1f1d1b] text-white hover:bg-[#1f1d1b]/90',
            },
            size: {
                default: 'h-10 px-4 py-2',
                sm: 'h-9 rounded-[10px] px-3',
                lg: 'h-11 rounded-[10px] px-8',
                icon: 'h-10 w-10 [@media(pointer:coarse)]:size-11',
            },
        },
        defaultVariants: {
            variant: 'default',
            size: 'default',
        },
    },
);

export interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement>, VariantProps<typeof buttonVariants> {
    asChild?: boolean;
    /** The work this button started is running. Passing it (even as false) turns on the busy look: disabled at once, white with the crest after 300 ms. */
    loading?: boolean;
    /** Words shown while busy. Default "Saving…". */
    loadingText?: string;
    /** Show a check and `successText` (for example Inertia's `recentlySuccessful`). */
    succeeded?: boolean;
    successText?: string;
}

/** Main (red) buttons turn white while busy so the crest shows; dark and destructive buttons keep their colour. */
const BUSY_LOOK = 'border border-[#d9d5d0] bg-white text-foreground hover:bg-white hover:text-foreground disabled:opacity-100';

const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(
    (
        { className, variant, size, asChild = false, loading, loadingText = 'Saving…', succeeded, successText = 'Saved', children, disabled, style, ...props },
        forwardedRef,
    ) => {
        const optedIn = !asChild && (loading !== undefined || succeeded !== undefined);
        const phase = useButtonPhase(!!loading, !!succeeded);
        const ownRef = React.useRef<HTMLButtonElement | null>(null);
        const idleWidth = React.useRef<number | undefined>(undefined);

        const setRef = React.useCallback(
            (node: HTMLButtonElement | null) => {
                ownRef.current = node;
                if (typeof forwardedRef === 'function') forwardedRef(node);
                else if (forwardedRef) forwardedRef.current = node;
            },
            [forwardedRef],
        );

        // Remember the width of the normal label so the button never changes size while it works.
        React.useEffect(() => {
            if (phase === 'idle' && ownRef.current) idleWidth.current = ownRef.current.offsetWidth;
        });

        if (!optedIn) {
            const Comp = asChild ? Slot : 'button';
            return (
                <Comp className={cn(buttonVariants({ variant, size, className }))} ref={forwardedRef} disabled={disabled} style={style} {...props}>
                    {children}
                </Comp>
            );
        }

        const busyLook = phase === 'busy' && variant !== 'dark' && variant !== 'destructive' && variant !== 'link';
        const message = liveMessage(phase, loadingText, successText);

        return (
            <>
                <button
                    ref={setRef}
                    className={cn(buttonVariants({ variant, size }), busyLook && BUSY_LOOK, className)}
                    disabled={disabled || !isClickable(phase)}
                    aria-busy={phase === 'pending' || phase === 'busy' ? true : undefined}
                    style={phase !== 'idle' && idleWidth.current ? { minWidth: idleWidth.current, ...style } : style}
                    {...props}
                >
                    <ButtonFace phase={phase} loadingText={loadingText} successText={successText}>
                        {children}
                    </ButtonFace>
                </button>
                <span role="status" aria-live="polite" className="sr-only">
                    {message}
                </span>
            </>
        );
    },
);
Button.displayName = 'Button';

export { Button, buttonVariants };
