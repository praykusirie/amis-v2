import flame192 from '@/../images/myamis-flame-192.webp';
import flame96 from '@/../images/myamis-flame-96.webp';
import shield192 from '@/../images/myamis-shield-192.webp';
import shield96 from '@/../images/myamis-shield-96.webp';
import staticShield96 from '@/../images/myamis-shield-static-96.webp';
import { cn } from '@/lib/utils';

/** The school crest cropped to the shield (the owner's own artwork, never redrawn). Width : height of the crop. */
const RATIO = 1145 / 952;

interface Props {
    /** Width in px. */
    size?: number;
    /** Let the torch flame sway. Stops by itself when the person asks for reduced motion. */
    animated?: boolean;
    className?: string;
}

/** Decorative: always hidden from screen readers, the words next to it say what is happening. */
export function CrestMark({ size = 20, animated = false, className }: Props) {
    const big = size > 48;
    const height = Math.round(size * RATIO);

    if (!animated) {
        return (
            <img
                src={big ? shield192 : staticShield96}
                width={size}
                height={height}
                alt=""
                aria-hidden
                className={cn('inline-block shrink-0 select-none', className)}
                draggable={false}
            />
        );
    }

    return (
        <span className={cn('relative inline-block shrink-0', className)} style={{ width: size, height }} aria-hidden>
            <img src={big ? shield192 : shield96} width={size} height={height} alt="" className="block select-none" draggable={false} />
            <img
                src={big ? flame192 : flame96}
                alt=""
                draggable={false}
                className="crest-flame pointer-events-none absolute select-none motion-reduce:animate-none"
                style={{ left: '61.97%', top: '22.88%', width: '16.28%', height: '11.53%', transformOrigin: '50% 98%' }}
            />
        </span>
    );
}
