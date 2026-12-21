import { StatusPill } from '@/components/status-pill';

/** Says whether results are the frozen released snapshot, live calculation, or not frozen yet. Icon plus text, never colour alone. */
export function SourceBadge({ source, problem }: { source: 'frozen' | 'live' | null; problem?: string | null }) {
    if (source === 'frozen') return <StatusPill variant="success">Frozen: released results</StatusPill>;
    if (source === 'live') return <StatusPill variant="pending">Live: not released yet</StatusPill>;
    if (problem) return <StatusPill variant="warning">Not frozen</StatusPill>;
    return null;
}
