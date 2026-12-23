import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDate } from '@/lib/i18n';

export interface Announcement {
    id: number;
    title: string;
    content: string;
    created_at: string;
}

export function AnnouncementList({ announcements }: { announcements: Announcement[] }) {
    return (
        <ul className="grid gap-3">
            {announcements.map((announcement) => (
                <li key={announcement.id}>
                    <Card className="gap-2">
                        <CardHeader>
                            <CardTitle dir="auto">{announcement.title}</CardTitle>
                            <time dateTime={announcement.created_at} className="text-muted-foreground text-xs">
                                {formatDate(announcement.created_at)}
                            </time>
                        </CardHeader>
                        <CardContent>
                            <p dir="auto" className="text-sm break-words whitespace-pre-wrap">
                                {announcement.content}
                            </p>
                        </CardContent>
                    </Card>
                </li>
            ))}
        </ul>
    );
}
