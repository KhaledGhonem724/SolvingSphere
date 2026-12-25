import { type BreadcrumbItem } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { Check, Flame, Github, Layers, Linkedin, Lock, Swords, Trophy, User as UserIcon, Users } from 'lucide-react';

import HackerEarthConnection from '@/components/HackerEarthConnection';
import { type Account, LinkedAccounts } from '@/components/linked-accounts';
import { type Skill, SkillMap } from '@/components/skill-map';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import AppLayout from '@/layouts/app-layout';
import { formatDays, t, timeAgo } from '@/lib/i18n';
import { Link } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: t('Profile'),
        href: '/profile',
    },
];

interface ProfileProps {
    statistics: {
        solved_problems: number;
        arena_solved: number;
        technical_score: number;
        social_score: number;
        current_streak: number;
        max_streak: number;
        last_active: string | null;
    };
    badges: Array<{
        id: number;
        title: string;
        goal: string | null;
        threshold: number | null;
        earned: boolean;
        progress: number;
    }>;
    skills: Skill[];
    accounts: Account[];
    socialLinks: {
        linkedin?: string;
        github?: string;
        portfolio?: string;
    };
    hackerEarthData?: {
        username: string;
        points: number;
        contest_rating: number;
        problems_solved: number;
        solutions_submitted: number;
        connected_at: string;
        updated_at: string;
    } | null;
}

export default function Profile({ statistics, badges, skills, accounts, socialLinks, hackerEarthData }: ProfileProps) {
    const user = usePage().props.auth.user;
    const tiles = [
        { label: t('Solved Problems'), value: statistics.solved_problems, note: t('Passed the sample tests'), icon: Check, color: 'text-green-500' },
        { label: t('Prompt Arena'), value: statistics.arena_solved, note: t('Problems passed with all tests'), icon: Swords, color: 'text-blue-500' },
        {
            label: t('Technical Score'),
            value: statistics.technical_score,
            note: t('10 for each solved problem, up to 10 for each Arena problem'),
            icon: Layers,
            color: 'text-purple-500',
        },
        {
            label: t('Social Score'),
            value: statistics.social_score,
            note: t('Likes minus dislikes on your blogs'),
            icon: Users,
            color: 'text-pink-500',
        },
        { label: t('Current Streak'), value: formatDays(statistics.current_streak), icon: Flame, color: 'text-orange-500' },
        { label: t('Max Streak'), value: formatDays(statistics.max_streak), icon: Trophy, color: 'text-yellow-500' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('My Profile')} />
            <h1 className="sr-only">{t('My Profile')}</h1>

            <div className="grid grid-cols-1 gap-6 p-4 md:grid-cols-3">
                {/* Left sidebar - Personal info */}
                <Card className="md:col-span-1">
                    <CardHeader>
                        <CardTitle>{t('Personal Info')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="flex flex-col items-center space-y-3">
                            <div className="relative">
                                <div className="h-24 w-24 overflow-hidden rounded-full bg-slate-100">
                                    {user.avatar ? (
                                        <img src={user.avatar} alt={user.name} className="h-full w-full object-cover" />
                                    ) : (
                                        <div className="flex h-full w-full items-center justify-center">
                                            <UserIcon className="h-12 w-12 text-slate-400" />
                                        </div>
                                    )}
                                </div>
                            </div>
                            <div className="text-center">
                                <h2 className="text-lg font-medium">{user.name}</h2>
                                <p className="text-lg font-medium">{user.user_handle}</p>
                            </div>
                        </div>

                        <Separator />

                        <div className="space-y-3">
                            <h3 className="text-sm font-medium">{t('Social Links')}</h3>

                            {socialLinks.linkedin && (
                                <div className="flex items-center space-x-2">
                                    <Linkedin className="h-5 w-5 text-blue-600" />
                                    <a href={socialLinks.linkedin} target="_blank" rel="noopener noreferrer" className="text-sm hover:underline">
                                        {t('LinkedIn')}
                                    </a>
                                </div>
                            )}

                            {socialLinks.github && (
                                <div className="flex items-center space-x-2">
                                    <Github className="h-5 w-5" />
                                    <a href={socialLinks.github} target="_blank" rel="noopener noreferrer" className="text-sm hover:underline">
                                        {t('GitHub')}
                                    </a>
                                </div>
                            )}

                            {socialLinks.portfolio && (
                                <div className="flex items-center space-x-2">
                                    <UserIcon className="h-5 w-5 text-green-600" />
                                    <a href={socialLinks.portfolio} target="_blank" rel="noopener noreferrer" className="text-sm hover:underline">
                                        {t('Portfolio')}
                                    </a>
                                </div>
                            )}
                        </div>

                        <Separator />

                        <div className="space-y-2">
                            <Link href={route('profile.edit')} className="w-full">
                                <Button variant="outline" size="sm" className="w-full">
                                    {t('Edit Profile')}
                                </Button>
                            </Link>
                            <Link href={route('settings.personal-info')} className="w-full">
                                <Button variant="outline" size="sm" className="w-full">
                                    {t('Edit Personal Info')}
                                </Button>
                            </Link>
                        </div>
                    </CardContent>
                </Card>

                {/* Main content */}
                <div className="space-y-6 md:col-span-2">
                    {/* Statistics section */}
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Statistics')}</CardTitle>
                            <CardDescription>{t('Your coding journey in numbers')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {tiles.map(({ label, value, note, icon: Icon, color }) => (
                                    <div key={label} className="flex flex-col gap-2 rounded-lg border p-4">
                                        <dt className="flex items-center gap-2 text-sm font-medium">
                                            <Icon className={`h-5 w-5 ${color}`} />
                                            {label}
                                        </dt>
                                        <dd className="text-2xl font-bold">{value}</dd>
                                        {note && <dd className="text-muted-foreground text-xs">{note}</dd>}
                                    </div>
                                ))}
                            </dl>
                            <p className="text-muted-foreground mt-4 text-xs">
                                {t('Last active:')} {statistics.last_active ? timeAgo(statistics.last_active) : t('Never')}
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Skill map')}</CardTitle>
                            <CardDescription>{t('Solved problems in each skill, out of the problems on the site')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <SkillMap skills={skills} />
                        </CardContent>
                    </Card>

                    <LinkedAccounts accounts={accounts} wide />

                    {/* Badges section */}
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Badges')}</CardTitle>
                            <CardDescription>{t('Your achievements and recognition')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {badges.length === 0 ? (
                                <p className="text-muted-foreground py-6 text-center">{t('There are no badges yet.')}</p>
                            ) : (
                                <ul className="grid grid-cols-2 gap-4 sm:grid-cols-3">
                                    {badges.map((badge) => (
                                        <li
                                            key={badge.id}
                                            className={`flex flex-col items-center gap-2 rounded-lg border p-4 text-center ${badge.earned ? '' : 'border-dashed'}`}
                                        >
                                            <Badge
                                                variant={badge.earned ? 'default' : 'outline'}
                                                aria-hidden
                                                className="flex h-12 w-12 items-center justify-center rounded-full text-lg"
                                            >
                                                {badge.earned ? t(badge.title).charAt(0) : <Lock className="!size-5" />}
                                            </Badge>
                                            <span className="font-medium">{t(badge.title)}</span>
                                            <p className="text-muted-foreground text-xs">{badge.goal && t(badge.goal)}</p>
                                            <p className="text-xs">
                                                {badge.earned ? t('Earned') : t('{n} of {total}', { n: badge.progress, total: badge.threshold ?? 0 })}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>

                    {/* HackerEarth Integration */}
                    <HackerEarthConnection initialData={hackerEarthData} />
                </div>
            </div>
        </AppLayout>
    );
}
