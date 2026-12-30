import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { LongJobNotice } from './long-job-notice';

describe('LongJobNotice', () => {
    it('with no figure yet shows an unfilled bar and says it can take a minute', () => {
        const html = renderToStaticMarkup(<LongJobNotice title="Checking your file" progress={null} />);
        expect(html).toContain('Checking your file');
        expect(html).toContain('This can take a minute.');
        expect(html).toContain('role="progressbar"');
    });

    it('with a real figure shows it and no minute sentence or empty bar', () => {
        const html = renderToStaticMarkup(<LongJobNotice title="Importing" progress="120 rows processed so far." />);
        expect(html).toContain('120 rows processed so far.');
        expect(html).not.toContain('This can take a minute.');
        expect(html).not.toContain('role="progressbar"');
    });

    it('announces politely, breathes only when motion is allowed, and hides the crest from screen readers', () => {
        const html = renderToStaticMarkup(<LongJobNotice title="Working" />);
        expect(html).toContain('role="status"');
        expect(html).toContain('aria-live="polite"');
        expect(html).toContain('crest-breathe');
        expect(html).toContain('motion-reduce:animate-none');
        expect(html).toContain('aria-hidden="true"');
    });
});
