import { Markdown } from '@/components/markdown';
import { cn } from '@/lib/utils';
import { useEffect, useRef } from 'react';

const FORMULA = /\\[([]/;
const BLOCKS = /<(p|br|div|li|pre|h\d)\b/;

/** A problem from another site: HTML that the server has made safe, with formulas in TeX. */
export function Statement({ html }: { html: string }) {
    const box = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!FORMULA.test(html)) return;
        let left = false;
        // Most pages have no formulas, so what draws them is loaded only here. Without it the TeX can still be read.
        import('@/lib/formulas').then(({ drawFormulas }) => !left && box.current && drawFormulas(box.current)).catch(() => {});

        return () => {
            left = true;
        };
    }, [html]);

    return (
        <div ref={box}>
            <Markdown html={html} className={cn('statement', !BLOCKS.test(html) && 'whitespace-pre-wrap')} />
        </div>
    );
}
