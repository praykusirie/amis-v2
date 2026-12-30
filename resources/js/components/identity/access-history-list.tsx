import { type AccessHistoryEntry } from '@/types';

const ACTIONS: Record<string, string> = {
    'role.assigned': 'Role assigned',
    'role.removed': 'Role removed',
    'permission.granted': 'Permission granted',
    'permission.revoked': 'Permission revoked',
    'permission.reset_to_defaults': 'Reset to role defaults',
};

const when = new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Africa/Dar_es_Salaam' });

export default function AccessHistoryList({ entries }: { entries: AccessHistoryEntry[] }) {
    return (
        <section className="mt-8">
            <h2 className="mb-2 text-sm font-medium">Access history</h2>
            {entries.length === 0 ? (
                <p className="text-muted-foreground text-sm">No role or permission changes recorded.</p>
            ) : (
                <ul className="bg-card divide-y rounded-xl border">
                    {entries.map((entry) => (
                        <li key={entry.id} className="p-3 text-sm">
                            <p className="font-medium">
                                {ACTIONS[entry.action] ?? entry.action}
                                {entry.detail && `: ${entry.detail.replace(/_/g, ' ')}`}
                            </p>
                            <p className="text-muted-foreground">
                                {entry.actor}
                                {entry.at && ` · ${when.format(new Date(entry.at))}`}
                            </p>
                            {entry.reason && <p className="mt-1">{entry.reason}</p>}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
