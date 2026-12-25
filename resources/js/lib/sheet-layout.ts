import { type Sheet } from '@/types';

export interface Group {
    /** Null for a section that is not saved yet, and for the problems before the first section */
    id: number | null;
    /** Null only for the problems before the first section, which are always the first group */
    title: string | null;
    /** Handles */
    problems: string[];
}

/** A sheet as groups of handles. The first group has the problems without a section, and can be empty. */
export type Layout = Group[];

export function layoutOf({ sections, problems }: Pick<Sheet, 'sections' | 'problems'>): Layout {
    const inSection = (id: number | null) =>
        problems.filter(({ pivot }) => (pivot.section_id ?? null) === id).map(({ problem_handle }) => problem_handle);

    return [{ id: null, title: null, problems: inSection(null) }, ...sections.map(({ id, title }) => ({ id, title, problems: inSection(id) }))];
}

/** Takes a problem from where it is and puts it at this place of a group. */
export function place(layout: Layout, handle: string, group: number, index: number): Layout {
    return layout.map((other, i) => {
        const problems = other.problems.filter((problem) => problem !== handle);
        return { ...other, problems: i === group ? [...problems.slice(0, index), handle, ...problems.slice(index)] : problems };
    });
}

/** One place up or down, also into the section above or below. */
export function step(layout: Layout, handle: string, by: 1 | -1): Layout {
    const group = layout.findIndex(({ problems }) => problems.includes(handle));
    const index = layout[group].problems.indexOf(handle) + by;
    if (index >= 0 && index < layout[group].problems.length) return place(layout, handle, group, index);

    const next = layout[group + by];
    return next ? place(layout, handle, group + by, by > 0 ? 0 : next.problems.length) : layout;
}

export function moveSection(layout: Layout, group: number, by: 1 | -1): Layout {
    const next = [...layout];
    [next[group], next[group + by]] = [next[group + by], next[group]];
    return next;
}

/** Its problems go to the end of the section above. */
export function removeSection(layout: Layout, group: number): Layout {
    return layout
        .map((other, i) => (i === group - 1 ? { ...other, problems: [...other.problems, ...layout[group].problems] } : other))
        .filter((_, i) => i !== group);
}

/** The number of a problem in the whole sheet, counted from 1 */
export const numberOf = (layout: Layout, handle: string) => layout.flatMap(({ problems }) => problems).indexOf(handle) + 1;
