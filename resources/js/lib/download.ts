/** Saves text as a UTF-8 file in the browser (no server request, nothing stored). */
export function downloadTextFile(filename: string, text: string): void {
    const url = URL.createObjectURL(
        new Blob([text], { type: 'text/plain;charset=utf-8' }),
    );
    const link = document.createElement('a');

    link.href = url;
    link.download = filename;
    link.click();
    URL.revokeObjectURL(url);
}
