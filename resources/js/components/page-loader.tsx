import { CrestMark } from '@/components/crest-mark';
import { usePageLoader } from '@/hooks/use-page-loader';

/**
 * Sits over the page content (not the menu or the top bar, which stay clickable) when a page change is slow.
 * The sentence stays visible text and is announced politely; the crest is decoration. Reduced motion: the flame stands still.
 */
export function PageLoader() {
    const { visible, sentence } = usePageLoader();

    return (
        <div role="status" aria-live="polite">
            {visible && (
                <div className="bg-background/80 motion-safe:animate-in motion-safe:fade-in absolute inset-x-0 top-16 bottom-0 z-20 duration-200">
                    <div className="sticky top-[38vh] flex flex-col items-center gap-3 pt-16">
                        <CrestMark size={64} animated />
                        <p className="text-muted-foreground text-sm">{sentence}</p>
                    </div>
                </div>
            )}
        </div>
    );
}
