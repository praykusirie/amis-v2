import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { ButtonFace } from './button-face';
import { CrestMark } from './crest-mark';
import { Button } from './ui/button';

const html = (node: React.ReactElement) => renderToStaticMarkup(node);

describe('Button without the new props', () => {
    it('renders exactly one plain button, as before (no live region)', () => {
        const out = html(<Button>Save</Button>);
        expect(out.match(/<button/g)).toHaveLength(1);
        expect(out).not.toContain('role="status"');
        expect(out).not.toContain('aria-busy');
        expect(out).not.toContain('disabled=""');
    });

    it('does not add anything when it wraps a link', () => {
        const out = html(
            <Button asChild loading>
                <a href="/x">Open</a>
            </Button>,
        );
        expect(out).not.toContain('role="status"');
        expect(out).toContain('<a');
    });
});

describe('Button with loading', () => {
    it('is disabled and busy at once but keeps its label for the first moment', () => {
        const out = html(<Button loading>Save</Button>);
        expect(out).toContain('disabled=""');
        expect(out).toContain('aria-busy="true"');
        expect(out).toContain('Save');
        expect(out).not.toContain('crest-flame');
    });

    it('is a normal enabled button while nothing runs, with an empty live region', () => {
        const out = html(<Button loading={false}>Save</Button>);
        expect(out).not.toContain('disabled=""');
        expect(out).not.toContain('aria-busy');
        expect(out).toContain('role="status"');
        expect(out).toMatch(/<span role="status"[^>]*><\/span>/);
    });

    it('shows a check and the success words, still clickable', () => {
        const out = html(
            <Button loading={false} succeeded successText="Created">
                Create
            </Button>,
        );
        expect(out).toContain('Created');
        expect(out).not.toContain('disabled=""');
    });

    it('keeps the dark and the red variants distinct', () => {
        expect(html(<Button variant="dark">Send</Button>)).toContain('bg-[#1f1d1b]');
        expect(html(<Button>Save</Button>)).toContain('bg-primary');
    });
});

describe('ButtonFace', () => {
    it('shows the swaying crest and the busy words, and hides the label', () => {
        const out = html(
            <ButtonFace phase="busy" loadingText="Saving…" successText="Saved">
                Save
            </ButtonFace>,
        );
        expect(out).toContain('Saving…');
        expect(out).toContain('crest-flame');
        expect(out).toContain('aria-hidden');
        expect(out).not.toContain('>Save<');
    });

    it('shows the label for idle and pending, the success words for success', () => {
        for (const phase of ['idle', 'pending'] as const) {
            expect(
                html(
                    <ButtonFace phase={phase} loadingText="Saving…" successText="Saved">
                        Save
                    </ButtonFace>,
                ),
            ).toBe('Save');
        }
        expect(
            html(
                <ButtonFace phase="success" loadingText="Saving…" successText="Saved">
                    Save
                </ButtonFace>,
            ),
        ).toContain('Saved');
    });
});

describe('CrestMark', () => {
    it('is decoration only and animates only when asked', () => {
        const still = html(<CrestMark size={32} />);
        expect(still).not.toContain('crest-flame');
        expect(still).toContain('aria-hidden');
        expect(still).toContain('alt=""');
        const animated = html(<CrestMark size={32} animated />);
        expect(animated).toContain('crest-flame');
        expect(animated).toContain('aria-hidden');
        expect(animated).not.toMatch(/alt="[^"]+"/);
    });

    it('marks the flame to stop under reduced motion', () => {
        expect(html(<CrestMark size={32} animated />)).toContain('motion-reduce:animate-none');
    });
});
