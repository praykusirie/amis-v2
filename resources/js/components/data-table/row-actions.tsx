import { IconRowActions, type IconRowAction } from '@/components/data-table/icon-row-actions';
import { ArrowRight, CircleCheck, ClipboardCheck, CopyPlus, Eye, Pencil, Settings2, Star, Trash2 } from 'lucide-react';

export interface RowAction {
    label: string;
    href?: string;
    onSelect?: () => void;
    /** Destructive actions go last, in destructive colour, and should open a ConfirmDialog. */
    destructive?: boolean;
}

/** Picks the icon from the action's wording, so existing screens keep their labels. */
export function iconFor(action: RowAction): Pick<IconRowAction, 'icon' | 'primary'> {
    if (action.destructive || /^(remove|delete|deactivate)\b/i.test(action.label)) return { icon: Trash2 };
    if (/^(view|open|details?)\b/i.test(action.label)) return { icon: Eye, primary: true };
    if (/^default\b/i.test(action.label)) return { icon: Star, primary: true };
    if (/^(edit|rename|change)\b/i.test(action.label)) return { icon: Pencil, primary: true };
    if (/^review\b/i.test(action.label)) return { icon: ClipboardCheck, primary: true };
    if (/^manage\b/i.test(action.label)) return { icon: Settings2, primary: true };
    if (/^new version\b/i.test(action.label)) return { icon: CopyPlus, primary: true };
    if (/^(set|reopen|close)\b/i.test(action.label)) return { icon: CircleCheck };
    return { icon: ArrowRight };
}

/**
 * Row actions as icon buttons (View, Edit) with tooltips, and everything else in a "More" menu with Delete last.
 * A lone action always shows as its own icon button, so nothing hides behind a menu. Kept under this name so
 * every table gets the same look from one place.
 */
export function RowActions({ actions, label }: { actions: RowAction[]; label: string }) {
    const mapped = actions.map((a) => ({ ...a, ...iconFor(a) }));
    return <IconRowActions label={label} actions={mapped.length === 1 ? mapped.map((a) => ({ ...a, primary: true })) : mapped} />;
}
