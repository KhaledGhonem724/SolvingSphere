import { t, timeAgo } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import {
    Award,
    CalendarClock,
    Check,
    CircleCheck,
    ClipboardCheck,
    FileText,
    FlaskConical,
    GraduationCap,
    Mail,
    Megaphone,
    MessageSquare,
    MessagesSquare,
    Reply,
    Trophy,
    UserPlus,
    Users,
} from 'lucide-react';

export interface NotificationItem {
    id: string;
    kind: keyof typeof KINDS;
    subject: string;
    actor: string | null;
    read: boolean;
    created_at: string;
}

const KINDS = {
    comment: { icon: MessageSquare, text: '{actor} commented on "{subject}"' },
    reply: { icon: Reply, text: '{actor} replied to you on "{subject}"' },
    answer: { icon: CircleCheck, text: '{actor} chose your answer as the best one on "{subject}"' },
    blog: { icon: FileText, text: '{actor} published "{subject}"' },
    group_invite: { icon: Mail, text: '{actor} invited you to the community "{subject}"' },
    group_request: { icon: UserPlus, text: '{actor} wants to join "{subject}"' },
    group_joined: { icon: Check, text: 'You are now a member of "{subject}"' },
    group_post: { icon: MessagesSquare, text: '{actor} posted in the community "{subject}"' },
    group_event: { icon: CalendarClock, text: '{actor} added "{subject}" to your community' },
    team_invite: { icon: Users, text: '{actor} invited you to the team "{subject}"' },
    team_joined: { icon: Users, text: '{actor} joined your team "{subject}"' },
    contest_answer: { icon: MessageSquare, text: '{actor} answered a question of your side in "{subject}"' },
    contest_entered: { icon: Trophy, text: '{actor} entered you with the team in "{subject}"' },
    contest_joined: { icon: Users, text: '{actor} joined your team in "{subject}"' },
    contest_moved: { icon: CalendarClock, text: 'The contest "{subject}" has a new time' },
    championship_qualified: { icon: Trophy, text: 'Your team is in the final of "{subject}"' },
    championship_out: { icon: Trophy, text: 'Your team is no longer in the final of "{subject}"' },
    contest_void: { icon: Trophy, text: 'A solution of yours in "{subject}" does not count any more' },
    trial_invite: { icon: FlaskConical, text: '{actor} asks you to try "{subject}" in secret before it starts' },
    trial_opened: { icon: FlaskConical, text: '{actor} can try your secret problem in the trial of "{subject}"' },
    review_request: { icon: ClipboardCheck, text: '{actor} invited you to review a secret problem' },
    review: { icon: ClipboardCheck, text: '{actor} reviewed your problem "{subject}"' },
    training: { icon: GraduationCap, text: '{actor} added you to the training "{subject}"' },
    training_done: { icon: GraduationCap, text: 'You finished the training "{subject}"' },
    badge: { icon: Award, text: 'You earned the badge "{subject}"' },
    announcement: { icon: Megaphone, text: 'Announcement: {subject}' },
};

/** The inside of one notification. The link or menu item around it is up to the caller. */
export function NotificationRow({ item }: { item: NotificationItem }) {
    const { icon: Icon, text } = KINDS[item.kind];
    // Badge titles come from the site itself, everything else was written by people
    const subject = item.kind === 'badge' ? t(item.subject) : item.subject;

    return (
        <span className="flex w-full items-start gap-3 text-sm">
            <Icon className="text-muted-foreground mt-0.5 size-4 shrink-0" aria-hidden />
            <span className="min-w-0 flex-1">
                <span className={cn('block break-words', !item.read && 'font-semibold')}>
                    {t(text, { actor: item.actor ?? t('Someone'), subject })}
                </span>
                <span className="text-muted-foreground text-xs">{timeAgo(item.created_at)}</span>
            </span>
            {!item.read && (
                <span className="mt-1.5 size-2 shrink-0 rounded-full bg-blue-600">
                    <span className="sr-only">{t('Unread')}</span>
                </span>
            )}
        </span>
    );
}
