import { BarChart3, BookOpen, CalendarCheck, FileText, GraduationCap, type LucideIcon } from 'lucide-react';

const GROUP_ICONS: Record<string, LucideIcon> = {
    results: BarChart3,
    attendance: CalendarCheck,
    students: GraduationCap,
    teaching: BookOpen,
};

/** One icon per report group; an unknown group falls back to a document. */
export function reportGroupIcon(group: string): LucideIcon {
    return GROUP_ICONS[group] ?? FileText;
}
