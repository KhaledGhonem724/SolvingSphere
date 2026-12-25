/** What the button found on the page of another site. Anybody can make such an address, so nothing in it is trusted. */
export interface SentPage {
    url: string;
    title: string;
    html: string;
}

export const RECEIVE_PATH = '/sources/browser';

/** The parts of a page that belong to its problem: the text, its level and its topics. Nothing else leaves the page. */
const PARTS = '.problem-statement,[data-track-load="description_content"],[class*="text-difficulty-"],a[href^="/tag/"]';

/** Drawn formulas are many times larger than the TeX that the page keeps next to them. */
const NOISE = '.MathJax,.MathJax_Preview,.MathJax_Display,.MathJax_SVG,.MathJax_SVG_Display,style,script:not([type^="math/tex"])';

/**
 * A bookmark that sends the problem on the screen to this site. The problem travels after the # of the address,
 * which works whatever the other site allows, and which browsers never send to a server.
 */
export function browserButton(origin: string) {
    const code = `(()=>{const d=document,h=[...d.querySelectorAll('${PARTS}')].map(n=>{n=n.cloneNode(true);n.querySelectorAll('${NOISE}').forEach(x=>x.remove());return n.outerHTML}).join(''),u='${origin}${RECEIVE_PATH}#'+encodeURIComponent(JSON.stringify({url:location.href,title:d.title,html:h}));open(u,'_blank')||(location.href=u)})()`;

    return `javascript:${encodeURIComponent(code)}`;
}

export function readSentPage(hash: string): SentPage | null {
    try {
        const { url, title, html } = JSON.parse(decodeURIComponent(hash.replace(/^#/, '')));
        return [url, title, html].every((value) => typeof value === 'string') ? { url, title, html } : null;
    } catch {
        return null;
    }
}
