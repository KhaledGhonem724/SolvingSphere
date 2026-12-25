import { api } from '@/lib/api';
import { type Layout } from '@/lib/sheet-layout';
import { type Level, type Resource } from '@/types';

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
export const listUrl = ({ type, id }: { type: ListType | 'roadmap'; id: number }) =>
    `/${{ sheet: 'sheet', topic: 'topics', roadmap: 'roadmaps' }[type]}/${id}`;

export const myLists = (problems: string[], signal?: AbortSignal) =>
    api<MyList[]>(`/my-lists?${new URLSearchParams(problems.map((handle) => ['problems[]', handle]))}`, 'GET', undefined, signal);
export const createList = (list: { type: ListType; title: string; public: boolean; problems: string[] }) => api<MyList>('/my-lists', 'POST', list);
/** In a sheet they go to the last section when none is given */
export const addToList = (list: ListId, problems: string[], section?: number) => api<MyList>(path(list), 'POST', { problems, section });
export const removeFromList = (list: ListId, problems: string[]) => api<MyList>(path(list), 'DELETE', { problems });
type Place = { position: number; external_link?: string | null; section?: number | null; note?: string | null; level?: Level | null };

export const restoreInList = (list: ListId, problem: string, place: Place) =>
    api<MyList>(`${path(list)}/restore`, 'POST', { problems: [problem], ...place });
export const pasteInList = (list: ListId, line: string, section?: number) =>
    api<{ problem_handle: string; title: string; added: boolean }>(`${path(list)}/paste`, 'POST', { line, section });
export const setTopicLink = (topic: number, problem: string, external_link: string) =>
    api<MyList>(`/my-lists/topic/${topic}/link`, 'PUT', { problems: [problem], external_link });

/** Saves the order and the sections of a whole sheet */
export const arrangeSheet = (sheet: number, [loose, ...sections]: Layout) =>
    api(`/sheet/${sheet}/order`, 'PUT', { problems: loose.problems, sections });
export const setSheetNote = (sheet: number, problem: string, note: string) => api(`/sheet/${sheet}/note`, 'PUT', { problem, note });

/** Saves the order and the levels of a whole topic */
export const arrangeTopic = (topic: number, levels: Partial<Record<Level | 'none', string[]>>) => api(`/topics/${topic}/order`, 'PUT', { levels });
/** Saves all the videos and articles of a topic */
export const setTopicResources = (topic: number, resources: Resource[]) => api(`/topics/${topic}/resources`, 'PUT', { resources });

export type TopicCard = Pick<MyList, 'id' | 'title' | 'visibility' | 'problems_count'> & { recommended_at: string | null };

export const findTopics = (q: string, signal: AbortSignal) =>
    api<TopicCard[]>(`/topic-picker?${new URLSearchParams({ q })}`, 'GET', undefined, signal);
/** A topic that is there, or a new one with this name */
export const addStation = (roadmap: number, topic: { id: number } | { title: string }) => api(`/roadmaps/${roadmap}/topics`, 'POST', topic);
export const removeStation = (roadmap: number, topic: number) => api(`/roadmaps/${roadmap}/topics/${topic}`, 'DELETE');
export const arrangeStations = (roadmap: number, topics: number[]) => api(`/roadmaps/${roadmap}/order`, 'PUT', { topics });
/** The token shows that the visitor has the link of a private roadmap */
export const markStation = (roadmap: number, topic: number, done: boolean, token: string | null) =>
    api(`/roadmaps/${roadmap}/topics/${topic}/done`, 'PUT', { done, token });
