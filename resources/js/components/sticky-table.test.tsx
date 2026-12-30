import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { StickyTable } from './sticky-table';
import source from './sticky-table.tsx?raw';

describe('StickyTable', () => {
    const html = renderToStaticMarkup(
        <StickyTable
            caption="Things"
            header={
                <tr>
                    <th>Name</th>
                </tr>
            }
        >
            <tbody>
                <tr>
                    <td>One</td>
                </tr>
            </tbody>
        </StickyTable>,
    );

    it('puts the header row in a sticky header inside a white bordered box', () => {
        expect(html).toMatch(/<thead class="[^"]*sticky[^"]*"/);
        expect(html).toMatch(/<div class="bg-card rounded-xl border/);
    });

    it('lets the page scroll (no scrolling wrapper around the table) so a sticky header works', () => {
        expect(html).toContain('overflow-visible');
    });

    it('keeps the caption for screen readers only', () => {
        expect(html).toContain('<caption class="sr-only">Things</caption>');
    });

    it('takes its sticky and box behaviour from the shared fit rules', () => {
        expect(source).toContain('tableBoxClass(fits)');
        expect(source).toContain('tableHeaderStickyClass(fits)');
    });
});
