/** The value a date box needs: local time without a zone. */
export const toLocal = (date: Date) => new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
export const toUtc = (local: string) => (local ? new Date(local).toISOString() : '');

/** A link that gives the phone or computer a file its calendar opens. */
export function calendarLink(event: { title: string; starts_at: string; ends_at: string; place: string | null }): string {
    const time = (date: string) => new Date(date).toISOString().replace(/[-:]|\.\d+/g, '');
    const text = (value: string) => value.replace(/[\\;,]/g, '\\$&').replace(/\s+/g, ' ');
    const lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//SolvingSphere//Training//EN',
        'BEGIN:VEVENT',
        `UID:${time(event.starts_at)}-${encodeURIComponent(event.title)}@solvingsphere`,
        `DTSTAMP:${time(new Date().toISOString())}`,
        `DTSTART:${time(event.starts_at)}`,
        `DTEND:${time(event.ends_at)}`,
        `SUMMARY:${text(event.title)}`,
        ...(event.place ? [`LOCATION:${text(event.place)}`] : []),
        'END:VEVENT',
        'END:VCALENDAR',
    ];

    return `data:text/calendar;charset=utf-8,${encodeURIComponent(lines.join('\r\n'))}`;
}
