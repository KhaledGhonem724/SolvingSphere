import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';

export interface Skill {
    name: string;
    solved: number;
    total: number;
    /** A problem of this skill the user has not solved */
    next: string | null;
}

export function SkillMap({ skills }: { skills: Skill[] }) {
    if (skills.length === 0) {
        return <p className="text-muted-foreground py-6 text-center">{t('No problems with known skills yet.')}</p>;
    }

    return (
        <ul className="grid gap-x-8 gap-y-3 lg:grid-cols-2">
            {skills.map((skill) => (
                <li key={skill.name} className="flex min-h-8 items-center gap-3">
                    <div className="min-w-0 flex-1">
                        <p className="flex justify-between gap-2 text-sm">
                            <span className="font-medium">{t(skill.name)}</span>
                            <span className="text-muted-foreground">{t('{n} of {total}', { n: skill.solved, total: skill.total })}</span>
                        </p>
                        <div className="bg-muted mt-1 h-2 overflow-hidden rounded-full" aria-hidden>
                            <div
                                className="h-full rounded-full bg-[#257de0] dark:bg-[#338ced]"
                                style={{ width: `${(skill.solved / skill.total) * 100}%` }}
                            />
                        </div>
                    </div>
                    {skill.next && (
                        <Button asChild variant="outline" size="sm">
                            <Link href={`/problems/${skill.next}`} aria-label={t('Practise: {name}', { name: t(skill.name) })}>
                                {t('Practise')}
                            </Link>
                        </Button>
                    )}
                </li>
            ))}
        </ul>
    );
}
