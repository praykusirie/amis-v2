import { type PermissionSource } from '@/types';

/** What the server sends for a person's panel: why a switch is off, in words, for grant and for revoke. */
export interface PermissionRefusals {
    grant: Record<string, string>;
    revoke: Record<string, string>;
}

export type PanelAction = 'grant' | 'revoke';

/** The server's own refusal text for a switch, or null when it would allow the change. The server still decides on every request. */
export function serverRefusal(refusals: PermissionRefusals | undefined, action: PanelAction, key: string): string | null {
    return refusals?.[action]?.[key] ?? null;
}

const list = (labels: string[]) => labels.join(', ');

/** One plain sentence saying what the person can do after a single grant or revoke. */
export function previewChange(name: string, action: PanelAction, label: string): string {
    return action === 'grant'
        ? `After this change ${name} will be able to: ${label}.`
        : `After this change ${name} will no longer be able to: ${label}.`;
}

export interface ResetPreview {
    /** Labels of extra grants that will be taken away. */
    losing: string[];
    /** Labels of revoked permissions that come back from the role defaults. */
    regaining: string[];
}

/** Reset drops every extra grant and gives back every revoke. Labels come from the flat catalog. */
export function previewReset(labels: Record<string, string>, sources: Record<string, PermissionSource>): ResetPreview {
    const byLabel = (source: PermissionSource) =>
        Object.keys(sources)
            .filter((k) => sources[k] === source)
            .map((k) => labels[k] ?? k)
            .sort((a, b) => a.localeCompare(b));

    return { losing: byLabel('extra_grant'), regaining: byLabel('revoked') };
}

/** The reset sentence. Says so plainly when nothing would change. */
export function resetSentence(name: string, preview: ResetPreview): string {
    const parts: string[] = [];

    if (preview.losing.length > 0) parts.push(`will no longer be able to: ${list(preview.losing)}`);
    if (preview.regaining.length > 0) parts.push(`will be able to again: ${list(preview.regaining)}`);

    return parts.length === 0
        ? `No extra grants or revokes to remove, so nothing changes for ${name}.`
        : `After this change ${name} ${parts.join(', and ')}.`;
}
