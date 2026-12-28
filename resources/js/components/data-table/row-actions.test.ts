import { describe, expect, it } from 'vitest';
import { iconFor } from './row-actions';

describe('iconFor', () => {
    it('gives Change and Default different icons so two buttons in a row can be told apart', () => {
        expect(iconFor({ label: 'Change' }).icon).not.toBe(iconFor({ label: 'Default' }).icon);
    });

    it('keeps Edit and Change on the same pencil', () => {
        expect(iconFor({ label: 'Edit' }).icon).toBe(iconFor({ label: 'Change' }).icon);
    });

    it('puts a destructive action on the trash icon, whatever its wording', () => {
        expect(iconFor({ label: 'Archive', destructive: true }).icon).toBe(iconFor({ label: 'Delete' }).icon);
    });
});
