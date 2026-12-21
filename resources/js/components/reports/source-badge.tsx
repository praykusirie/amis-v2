import { StatusPill } from '@/components/status-pill';
import { badgeFor, type ReportSource } from '@/lib/source-badge';

/** Frozen or live results, once the source is known. Icon plus text, never colour alone. No badge before a class is chosen. */
export function SourceBadge({ source }: { source: ReportSource }) {
    const badge = badgeFor(source);
    if (badge === 'frozen') return <StatusPill variant="success">Frozen: released results</StatusPill>;
    if (badge === 'live') return <StatusPill variant="pending">Live: not released yet</StatusPill>;
    return null;
}
