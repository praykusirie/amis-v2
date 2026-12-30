import { describe, expect, it } from 'vitest';
import { DENSITY_KEY, parseDensity } from './grid-density';

describe('grid density', () => {
    it('keeps comfortable unless compact was chosen', () => {
        expect(parseDensity('compact')).toBe('compact');
        expect(parseDensity('comfortable')).toBe('comfortable');
        expect(parseDensity(null)).toBe('comfortable');
        expect(parseDensity('')).toBe('comfortable');
        expect(parseDensity('tiny')).toBe('comfortable');
    });

    it('uses one storage key', () => {
        expect(DENSITY_KEY).toBe('grid-density');
    });
});
