import type { LiveConfig } from '@/lib/live';
import { LucideIcon } from 'lucide-react';
import type { Config } from 'ziggy-js';

export interface Auth {
    /** null for visitors, but only the public pages have those */
    user: User;
    authorities: string[];
}

export interface Flash {
    success: string | null;
    warning: string | null;
    error: string | null;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    href: string;
    /** Other addresses that belong to it */
    also?: string[];
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    flash: Flash;
    ziggy: Config & { location: string };
    sidebarOpen: boolean;
    [key: string]: unknown;
}

export interface User {
    user_handle: string;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    role: 'admin' | 'user';
    solved_problems: number;
    last_active_day: string | null;
    streak_days: number;
    maximum_streak_days: number;
    social_score: number;
    technical_score: number;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}

// Every page receives the logged-in user
declare module '@inertiajs/core' {
    interface PageProps {
        auth: Auth;
        flash: Flash;
        unreadNotifications?: number;
        unreadChats?: number;
        live?: LiveConfig | null;
    }
}

export interface Container {
    id: number;
    title: string;
    description: string | null;
    visibility: 'public' | 'private';
    owner_id: string;
    share_token: string | null;
    /** When the staff marked it as a good one */
    recommended_at: string | null;
}

/** A problem in a sheet or topic */
export interface ListedProblem {
    id: number;
    problem_handle: string;
    title: string;
    difficulty?: string | null;
    /** Topics have the link and the level, and sheets have the section and the note */
    pivot: { position: number; external_link?: string | null; level?: Level | null; section_id?: number | null; note?: string | null };
}

export type Level = 'easy' | 'medium' | 'hard';

/** A video or an article of a topic */
export interface Resource {
    type: 'video' | 'article';
    title: string;
    url: string;
}

/** What the user did with a problem */
export type ProblemState = 'solved' | 'attempted';

export interface Sheet extends Container {
    problems: ListedProblem[];
    sections: Array<{ id: number; title: string }>;
}

export interface Topic extends Container {
    problems: ListedProblem[];
    resources: Resource[] | null;
    tag_id: number | null;
    /** The explanation in Markdown, only for its owner */
    lesson?: string | null;
}

/** A topic of a roadmap */
export type Station =
    /** Its owner closed it. Only the owner of the roadmap gets it, to take it out. */
    | { id: number; open: false }
    | {
          id: number;
          open: true;
          title: string;
          description: string | null;
          url: string;
          has_lesson: boolean;
          /** How many videos and articles */
          resources: number;
          problems: number;
          solved: number;
          done: boolean;
          /** The visitor said that it is done */
          marked: boolean;
      };

/** How far the visitor is on a roadmap */
export interface RoadmapPath {
    stations: Station[];
    /** Stations */
    done: number;
    total: number;
    percent: number;
    /** What to do now: the lesson of a station, or a problem of it */
    next: { id: number; number: number; station: string; title: string; url: string } | null;
}

export type Roadmap = Container;
