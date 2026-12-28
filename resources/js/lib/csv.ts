/** Escape one CSV cell, and neutralise spreadsheet formulas (=, +, -, @) so an export cannot run code when opened. */
function cell(value: string | number | null | undefined): string {
    let text = String(value ?? '');
    if (/^[=+\-@\t\r]/.test(text)) text = `'${text}`;
    return `"${text.replace(/"/g, '""')}"`;
}

/** Download the rows the user is looking at as a CSV file. Client side, so no extra route or data leaves the page. */
export function downloadCsv(filename: string, header: string[], rows: (string | number | null | undefined)[][]): void {
    const body = [header, ...rows].map((r) => r.map(cell).join(',')).join('\r\n');
    const url = URL.createObjectURL(new Blob(['\ufeff', body], { type: 'text/csv;charset=utf-8' }));
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    a.click();
    URL.revokeObjectURL(url);
}
