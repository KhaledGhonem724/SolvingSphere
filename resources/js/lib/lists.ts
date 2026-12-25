import { api } from '@/lib/api';

export type ListType = 'sheet' | 'topic';

export interface MyList {
    type: ListType;
    id: number;
    title: string;
    visibility: 'public' | 'private';
    problems_count: number;
    /** How many of the problems that were asked about are in it */
    has: number;
}

type ListId = { type: ListType; id: number };

const path = ({ type, id }: ListId) => `/my-lists/${type}/${id}`;

/** The page of a list */
export const listUrl = ({ type, id }: ListId) => (type === 'sheet' ? `/sheet/${id}` : `/topics/${id}`);

export const myLists = (problems: string[], signal?: AbortSignal) =>
    api<MyList[]>(`/my-lists?${new URLSearchParams(problems.map((handle) => ['problems[]', handle]))}`, 'GET', undefined, signal);
export const createList = (list: { type: ListType; title: string; public: boolean; problems: string[] }) => api<MyList>('/my-lists', 'POST', list);
export const addToList = (list: ListId, problems: string[]) => api<MyList>(path(list), 'POST', { problems });
export const removeFromList = (list: ListId, problems: string[]) => api<MyList>(path(list), 'DELETE', { problems });
export const restoreInList = (list: ListId, problem: string, place: { position: number; external_link?: string | null }) =>
    api<MyList>(`${path(list)}/restore`, 'POST', { problems: [problem], ...place });
export const pasteInList = (list: ListId, line: string) =>
    api<{ problem_handle: string; title: string; added: boolean }>(`${path(list)}/paste`, 'POST', { line });
export const setTopicLink = (topic: number, problem: string, external_link: string) =>
    api<MyList>(`/my-lists/topic/${topic}/link`, 'PUT', { problems: [problem], external_link });
