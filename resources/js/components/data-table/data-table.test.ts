import { describe, expect, it } from 'vitest';
import source from './data-table.tsx?raw';

/**
 * Cells must be called straight from the page's column list. When they went through the table library's
 * FlexRender, every page update looked like a new component to React, so each cell remounted: avatar photos
 * reloaded and the one-time validation errors of a form on the same page were used up by those requests.
 */
describe('DataTable body cells', () => {
    it('does not render body cells through FlexRender', () => {
        expect(source).not.toMatch(/FlexRender\s+cell=/);
    });

    it('calls the page column cell function for every body cell', () => {
        expect(source).toContain('columns[i].cell(row.original)');
    });
});
