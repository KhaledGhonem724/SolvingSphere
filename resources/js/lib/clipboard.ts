/** Returns false when the browser did not allow it. */
export async function copyText(text: string) {
    try {
        await navigator.clipboard.writeText(text);
        return true;
    } catch {
        // Phones on the local network have no clipboard for pages without https
        const box = Object.assign(document.createElement('textarea'), { value: text });
        document.body.append(box);
        box.select();
        const done = document.execCommand('copy');
        box.remove();
        return done;
    }
}
