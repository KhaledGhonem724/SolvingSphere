/** The id of the video that a YouTube link opens, or null for any other link. */
export function youtubeId(link: string): string | null {
    let url: URL;
    try {
        url = new URL(link);
    } catch {
        return null;
    }
    const host = url.hostname.replace(/^(www|m|music)\./, '');
    const path = url.pathname.split('/').filter(Boolean);
    let id: string | null | undefined = null;
    if (host === 'youtu.be') id = path[0];
    else if (host === 'youtube.com')
        id = path[0] === 'watch' ? url.searchParams.get('v') : ['shorts', 'embed', 'live'].includes(path[0]) ? path[1] : null;

    return id && /^[\w-]{11}$/.test(id) ? id : null;
}

/** Where a link starts the video, in seconds: t=90, t=90s or t=1m30s */
export function youtubeStart(link: string): number {
    const params = new URL(link).searchParams;
    const parts = /^(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s?)?$/.exec(params.get('t') ?? params.get('start') ?? '');

    return parts ? Number(parts[1] ?? 0) * 3600 + Number(parts[2] ?? 0) * 60 + Number(parts[3] ?? 0) : 0;
}
