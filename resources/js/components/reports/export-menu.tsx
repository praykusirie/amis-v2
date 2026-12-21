import { Button } from '@/components/ui/button';
import { Download } from 'lucide-react';

const LABELS: Record<string, string> = { csv: 'CSV', xlsx: 'Excel', pdf: 'PDF' };

/**
 * One plain form per format. A normal POST (not Inertia) so the browser can save a streamed file; larger exports redirect to "My exports".
 * The visible filters and columns travel as hidden fields, so the file matches the screen.
 */
export function ExportMenu({ action, csrf, query, formats }: { action: string; csrf: string; query: Record<string, string>; formats: string[] }) {
    const fields = Object.entries(query).filter(([k, v]) => v !== '' && k !== 'page');

    return (
        <div role="group" aria-label="Export this report" className="flex items-center gap-2">
            {formats.map((format) => (
                <form key={format} method="post" action={action}>
                    <input type="hidden" name="_token" value={csrf} />
                    <input type="hidden" name="format" value={format} />
                    {fields.map(([k, v]) => (
                        <input key={k} type="hidden" name={k} value={v} />
                    ))}
                    <Button type="submit" variant="outline" className="max-md:h-11">
                        <Download className="size-4" aria-hidden />
                        {LABELS[format] ?? format.toUpperCase()}
                    </Button>
                </form>
            ))}
        </div>
    );
}
