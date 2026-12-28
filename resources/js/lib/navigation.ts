import { type NavGroup } from '@/types';
import {
    Blocks,
    BookOpen,
    Code,
    FileText,
    Globe,
    GraduationCap,
    Home,
    ListChecks,
    ListTree,
    MessagesSquare,
    Route,
    Swords,
    Trophy,
    User,
    Users,
} from 'lucide-react';

/** The sidebar, also offered by the search box. */
export const navGroups: NavGroup[] = [
    { title: '', items: [{ title: 'Home', href: '/dashboard', icon: Home }] },
    {
        title: 'Solve',
        items: [
            { title: 'Problems', href: '/problems', icon: Code },
            { title: 'Other sites', href: '/sources', icon: Globe },
            { title: 'Contests', href: '/contests', icon: Trophy },
            { title: 'Prompt Arena', href: '/arena', icon: Swords },
            { title: 'Submissions', href: '/submissions', icon: ListChecks },
        ],
    },
    {
        title: 'Learn',
        items: [
            { title: 'Roadmaps', href: '/roadmaps', icon: ListTree },
            { title: 'Topics', href: '/topics', icon: Route },
            { title: 'Sheets', href: '/sheet', icon: FileText },
            { title: 'My training', href: '/trainings', icon: GraduationCap },
            { title: 'Kids', href: '/children', icon: Blocks },
        ],
    },
    {
        title: 'Community',
        items: [
            { title: 'Chat', href: '/chat', icon: MessagesSquare },
            { title: 'Communities', href: '/communities', also: ['/groups', '/c'], icon: Users },
            { title: 'Blogs', href: '/blogs', icon: BookOpen },
        ],
    },
    { title: 'You', items: [{ title: 'Profile', href: '/profile', icon: User }] },
];
