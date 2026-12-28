import { describe, expect, it } from 'vitest';
import { termChipText } from './current-terms';

describe('top bar term text', () => {
    it('shows nothing when no term is set', () => {
        expect(termChipText([])).toBeNull();
    });

    it('shows one label when every level is in the same term', () => {
        expect(
            termChipText([
                { level: 'primary', label: 'Term 1, 2026-2027' },
                { level: 'secondary', label: 'Term 1, 2026-2027' },
            ]),
        ).toBe('Term 1, 2026-2027');
    });

    it('names the level when the terms differ', () => {
        expect(
            termChipText([
                { level: 'primary', label: 'Term 2, 2026-2027' },
                { level: 'secondary', label: 'Term 1, 2026-2027' },
            ]),
        ).toBe('Primary: Term 2, 2026-2027 · Secondary: Term 1, 2026-2027');
    });
});
