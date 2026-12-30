import { FormField } from '@/components/form/form-field';
import { Button } from '@/components/ui/button';
import { FileText, Paperclip, X } from 'lucide-react';
import { useId, useRef } from 'react';

export interface ExistingFile {
    uuid: string;
    name: string;
    size_kb: number;
}

interface Props {
    id: string;
    label: string;
    files: File[];
    onChange: (files: File[]) => void;
    /** Files already saved (edit form). Removing one only marks it, the form sends the list. */
    existing?: ExistingFile[];
    onRemoveExisting?: (uuid: string) => void;
    maxFiles: number;
    /** The limits sentence from the server: it says what THIS server allows. */
    limitsText: string;
    /** "PDF, DOCX, XLSX, PPTX, JPG, PNG" */
    typesText: string;
    accept?: string;
    error?: string;
}

const kb = (bytes: number) => Math.max(1, Math.ceil(bytes / 1024));

/** Multi-file input with a visible limits line, a remove button per file and the error next to the field. The browser file list is never the only record. */
export function FileField({ id, label, files, onChange, existing = [], onRemoveExisting, maxFiles, limitsText, typesText, accept, error }: Props) {
    const input = useRef<HTMLInputElement>(null);
    const listId = useId();
    const room = maxFiles - files.length - existing.length;

    return (
        <FormField id={id} label={label} helper={`${typesText}. Up to ${maxFiles} files. ${limitsText}`} error={error}>
            {(control) => (
                <div className="space-y-3">
                    <input
                        {...control}
                        ref={input}
                        type="file"
                        multiple
                        accept={accept}
                        className="sr-only"
                        aria-describedby={[control['aria-describedby'], listId].filter(Boolean).join(' ')}
                        onChange={(e) => {
                            const picked = Array.from(e.target.files ?? []);
                            onChange([...files, ...picked].slice(0, Math.max(0, maxFiles - existing.length)));
                            e.target.value = '';
                        }}
                    />
                    <Button type="button" variant="outline" className="max-md:h-11" disabled={room <= 0} onClick={() => input.current?.click()}>
                        <Paperclip aria-hidden /> {room <= 0 ? 'File limit reached' : 'Choose files'}
                    </Button>
                    <ul id={listId} className="space-y-2" aria-label={`${label}, chosen`}>
                        {existing.map((f) => (
                            <li key={f.uuid} className="flex items-center gap-2 rounded-md border px-3 py-2 text-sm">
                                <FileText className="text-muted-foreground size-4 shrink-0" aria-hidden />
                                <span className="min-w-0 flex-1 truncate">{f.name}</span>
                                <span className="text-muted-foreground shrink-0">{f.size_kb} KB, saved</span>
                                {onRemoveExisting && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-8 max-md:size-11"
                                        aria-label={`Remove ${f.name}`}
                                        onClick={() => onRemoveExisting(f.uuid)}
                                    >
                                        <X aria-hidden />
                                    </Button>
                                )}
                            </li>
                        ))}
                        {files.map((f, i) => (
                            <li key={`${f.name}-${i}`} className="flex items-center gap-2 rounded-md border px-3 py-2 text-sm">
                                <FileText className="text-muted-foreground size-4 shrink-0" aria-hidden />
                                <span className="min-w-0 flex-1 truncate">{f.name}</span>
                                <span className="text-muted-foreground shrink-0">{kb(f.size)} KB</span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="size-8 max-md:size-11"
                                    aria-label={`Remove ${f.name}`}
                                    onClick={() => onChange(files.filter((_, j) => j !== i))}
                                >
                                    <X aria-hidden />
                                </Button>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </FormField>
    );
}
