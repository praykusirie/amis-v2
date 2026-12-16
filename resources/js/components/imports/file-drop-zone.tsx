import InputError from '@/components/input-error';
import { cn } from '@/lib/utils';
import { FileSpreadsheet, UploadCloud } from 'lucide-react';
import { useState } from 'react';

interface Props {
    file: File | null;
    onChange: (file: File | null) => void;
    error?: string;
    accept?: string;
    /** Shown to the user: "CSV or XLSX, up to 5 MB". */
    hint: string;
    templateHref?: string;
}

/** The native file input is the primary, keyboard-operable path; drag and drop is an extra. */
export function FileDropZone({ file, onChange, error, accept = '.csv,.xlsx', hint, templateHref }: Props) {
    const [dragging, setDragging] = useState(false);

    return (
        <div className="space-y-2">
            <label
                htmlFor="file"
                onDragOver={(e) => {
                    e.preventDefault();
                    setDragging(true);
                }}
                onDragLeave={() => setDragging(false)}
                onDrop={(e) => {
                    e.preventDefault();
                    setDragging(false);
                    onChange(e.dataTransfer.files?.[0] ?? null);
                }}
                className={cn(
                    'has-[:focus-visible]:ring-ring flex min-h-32 cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed p-6 text-center has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-offset-2',
                    dragging ? 'border-primary bg-muted' : 'border-input',
                    error && 'border-destructive',
                )}
            >
                {file ? <FileSpreadsheet className="size-6" aria-hidden /> : <UploadCloud className="text-muted-foreground size-6" aria-hidden />}
                <span className="text-sm font-medium">{file ? file.name : 'Choose a file or drop it here'}</span>
                <span className="text-muted-foreground text-xs">{hint}</span>
                <input
                    id="file"
                    type="file"
                    accept={accept}
                    required
                    aria-invalid={!!error}
                    aria-describedby={error ? 'file-error' : undefined}
                    className="sr-only"
                    onChange={(e) => onChange(e.target.files?.[0] ?? null)}
                />
            </label>
            {templateHref && (
                <a href={templateHref} className="text-sm underline">
                    Download the template
                </a>
            )}
            <InputError id="file-error" message={error} />
        </div>
    );
}
