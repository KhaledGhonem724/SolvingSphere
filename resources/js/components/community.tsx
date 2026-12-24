import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Link, router, usePage } from '@inertiajs/react';
import { type ComponentProps } from 'react';

export type CommunityType = 'university' | 'club' | 'study_group';
export type MemberStatus = 'active' | 'requested' | 'invited' | null;
export type Role = 'admin' | 'coach' | 'member';

export interface Community {
    id: number;
    /** Its name in the link /c/... */
    slug: string;
    name: string;
    type: CommunityType;
    city: string | null;
    /** Dark enough for white text */
    color: string;
    logo: string | null;
    membership: 'open' | 'apply' | 'invite';
    status: 'visible' | 'hidden';
}

export interface CommunityEvent {
    id: number;
    type: 'assignment' | 'contest';
    title: string;
    starts_at: string;
    ends_at: string;
    state: 'upcoming' | 'running' | 'ended';
}

export const TYPES: Record<CommunityType, string> = { university: 'University', club: 'Club', study_group: 'Study group' };
export const ROLES: Record<Role | 'owner', string> = { owner: 'Owner', admin: 'Admin', coach: 'Coach', member: 'Member' };

const initials = (name: string) =>
    name
        .split(/\s+/)
        .map((word) => Array.from(word)[0] ?? '')
        .slice(0, 2)
        .join('')
        .toUpperCase();

/** The logo, or the first letters of the name on the color of the community. The name is always written beside it. */
export function CommunityLogo({ community, className }: { community: Pick<Community, 'name' | 'logo' | 'color'>; className?: string }) {
    return community.logo ? (
        <img src={community.logo} alt="" className={cn('size-10 shrink-0 object-contain', className)} />
    ) : (
        <span
            aria-hidden
            style={{ backgroundColor: community.color }}
            className={cn('flex size-10 shrink-0 items-center justify-center rounded-md text-sm font-bold text-white', className)}
        >
            {initials(community.name)}
        </span>
    );
}

interface JoinButtonProps extends Omit<ComponentProps<typeof Button>, 'onClick' | 'asChild' | 'ref'> {
    community: Pick<Community, 'id' | 'slug' | 'name' | 'type' | 'membership'>;
    status: MemberStatus;
}

/** Shows nothing to members, and nothing where only the invited may come in. */
export function JoinButton({ community, status, ...props }: JoinButtonProps) {
    const user = usePage().props.auth.user;
    if (status === 'active' || (community.membership === 'invite' && !status)) return null;
    if (status === 'requested') return <span className="text-muted-foreground text-sm">{t('Request sent')}</span>;

    const label = status === 'invited' ? t('Accept invitation') : community.membership === 'open' ? t('Join') : t('Ask to join');
    const name = `${label}: ${community.name}`;

    // Universities ask for a number on a page of their own, and visitors sign in on the way to it
    return !user || community.type === 'university' ? (
        <Button asChild {...props}>
            <Link href={`/c/${community.slug}/join`} aria-label={name}>
                {label}
            </Link>
        </Button>
    ) : (
        <Button {...props} aria-label={name} onClick={() => router.post(`/groups/${community.id}/join`)}>
            {label}
        </Button>
    );
}

/** The colors that contests give to the balloon of each problem. */
export const BALLOONS = ['#E23D4B', '#2F6BDE', '#F2B21B', '#107C4C', '#7C4DD6', '#EF7A1A', '#17A2B8', '#D9468F'];

/** The yellow, orange and light blue balloons need dark letters. */
export const letterColor = (index: number) => ([2, 5, 6].includes(index % BALLOONS.length) ? '#15181A' : '#FFFFFF');
/** A to Z, then AA, AB... */
export const letterOf = (index: number): string =>
    index < 26 ? String.fromCharCode(65 + index) : letterOf(Math.floor(index / 26) - 1) + letterOf(index % 26);

/** Full when the problem is solved, and only its outline before. Say the state in words beside it. */
export function Balloon({ index, full = true, className }: { index: number; full?: boolean; className?: string }) {
    const color = BALLOONS[index % BALLOONS.length];

    return (
        <span
            aria-hidden
            style={full ? { backgroundColor: color, borderColor: color, color: letterColor(index) } : { borderColor: color }}
            className={cn('inline-flex size-7 shrink-0 items-center justify-center rounded-full border-2 text-xs font-bold', className)}
        >
            {letterOf(index)}
        </span>
    );
}

export function ProblemBalloons({ count }: { count: number }) {
    return (
        <span className="flex flex-wrap gap-2" dir="ltr" aria-hidden>
            {Array.from({ length: count }, (_, index) => (
                <Balloon key={index} index={index} />
            ))}
        </span>
    );
}
