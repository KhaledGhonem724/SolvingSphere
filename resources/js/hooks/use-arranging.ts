import { reasonOf } from '@/lib/api';
import { type Layout, place } from '@/lib/sheet-layout';
import { useEffect, useRef, useState } from 'react';

/** The order on the page: what is being changed, or else what is saved. */
export function useLayout(saved: Layout, send: (layout: Layout) => Promise<unknown>, refresh: () => Promise<void>) {
    const [draft, setDraft] = useState<Layout | null>(null);
    const [error, setError] = useState('');
    const waiting = useRef<Layout | null>(null);
    const saving = useRef(false);

    /** One at a time, so that quick moves cannot reach the server in the wrong order. Only the last one waits. */
    const save = async (next: Layout) => {
        setDraft(next);
        setError('');
        waiting.current = next;
        if (saving.current) return;
        saving.current = true;
        while (waiting.current) {
            const layout: Layout = waiting.current;
            waiting.current = null;
            try {
                await send(layout);
            } catch (reason) {
                waiting.current = null;
                setError(reasonOf(reason));
            }
            if (!waiting.current) await refresh();
        }
        saving.current = false;
        setDraft(null);
    };

    return { layout: draft ?? saved, setDraft, save, error };
}

/** Moves a row under the pointer, with a mouse or a finger. */
export function useDragging(
    list: React.RefObject<HTMLElement | null>,
    layout: Layout,
    setDraft: (layout: Layout | null) => void,
    save: (layout: Layout) => void,
) {
    const [dragging, start] = useState<string | null>(null);
    // The listeners stay the same during one drag
    const now = useRef({ layout, save });
    now.current = { layout, save };

    useEffect(() => {
        if (!dragging) return;
        const before = now.current.layout;
        let pointer: { x: number; y: number } | null = null;

        const follow = () => {
            if (!pointer) return;
            const row = document.elementFromPoint(pointer.x, pointer.y)?.closest<HTMLElement>('[data-place]');
            if (!row || !list.current?.contains(row)) return;
            const [group, index] = row.dataset.place!.split(':').map(Number);
            const layout = now.current.layout;
            if (layout[group].problems[index] === dragging) return;

            const box = row.getBoundingClientRect();
            const after = pointer.y > box.top + box.height / 2;
            const others = (g: number) => layout[g].problems.filter((handle) => handle !== dragging);
            let next: Layout;
            if (index === -1) {
                // The name of a group: above it is the end of the group before
                next = after || group === 0 ? place(layout, dragging, group, 0) : place(layout, dragging, group - 1, others(group - 1).length);
            } else {
                const target = layout[group].problems[index];
                next = place(layout, dragging, group, target ? others(group).indexOf(target) + (after ? 1 : 0) : 0);
            }
            if (JSON.stringify(next) !== JSON.stringify(layout)) setDraft(next);
        };
        const move = (e: PointerEvent) => {
            pointer = { x: e.clientX, y: e.clientY };
            follow();
        };
        const drop = () => {
            if (JSON.stringify(now.current.layout) === JSON.stringify(before)) setDraft(null);
            else now.current.save(now.current.layout);
            start(null);
        };
        const cancel = () => {
            setDraft(null);
            start(null);
        };
        const key = (e: globalThis.KeyboardEvent) => e.key === 'Escape' && cancel();
        // A long sheet scrolls while the pointer is held near an edge
        const scroll = setInterval(() => {
            if (!pointer) return;
            const by = pointer.y < 70 ? -12 : pointer.y > window.innerHeight - 70 ? 12 : 0;
            if (by) {
                window.scrollBy(0, by);
                follow();
            }
        }, 20);

        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', drop);
        window.addEventListener('pointercancel', cancel);
        window.addEventListener('keydown', key);
        return () => {
            clearInterval(scroll);
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', drop);
            window.removeEventListener('pointercancel', cancel);
            window.removeEventListener('keydown', key);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [dragging]);

    return { dragging, start };
}
