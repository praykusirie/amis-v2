import { FileText } from 'lucide-react';
import { describe, expect, it } from 'vitest';
import { reportGroupIcon } from './report-icons';

describe('reportGroupIcon', () => {
    it('gives each known group its own icon', () => {
        const icons = ['results', 'attendance', 'students', 'teaching'].map(reportGroupIcon);
        expect(new Set(icons).size).toBe(4);
    });

    it('falls back to a document for an unknown group', () => {
        expect(reportGroupIcon('something-new')).toBe(FileText);
    });
});
