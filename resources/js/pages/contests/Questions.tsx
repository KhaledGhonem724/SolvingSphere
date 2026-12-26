import { Balloon, letterOf } from '@/components/community';
import { colorOf, type Contest } from '@/components/contest';
import { SelectField, TextareaField } from '@/components/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import ContestLayout, { markRead } from '@/layouts/contest-layout';
import { t, timeAgo } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { Megaphone } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';

interface Question {
    id: number;
    /** Null for an announcement */
    question: string | null;
    answer: string | null;
    answered_at: string | null;
    is_public: boolean;
    created_at: string;
    /** Only coaches and the team of the person see it */
    by: string | null;
    /** Its place in the contest */
    problem: number | null;
}

export default function Questions({ contest, questions }: { contest: Contest; questions: Question[] }) {
    const { isCoach, state } = contest;
    useEffect(() => {
        markRead(contest);
    }, [contest]);
    // Coaches start with those that wait
    const list = isCoach ? [...questions].sort((a, b) => Number(!!a.answered_at) - Number(!!b.answered_at)) : questions;

    return (
        <ContestLayout contest={contest} title={t('Questions')} updates={['questions']} every={10}>
            <div className="grid grid-cols-1 items-start gap-6 p-4 lg:grid-cols-[minmax(0,1fr)_24rem]">
                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">{t('Questions and announcements')}</h2>
                    {list.length === 0 ? (
                        <p className="text-muted-foreground rounded-lg border p-6 text-center text-sm">{t('Nobody has asked yet.')}</p>
                    ) : (
                        <ul className="grid gap-3">
                            {list.map((question) => (
                                <li key={question.id} className="grid gap-3 rounded-lg border p-4 text-sm">
                                    <Head question={question} contest={contest} />
                                    {question.question && (
                                        <p dir="auto" className="font-medium break-words whitespace-pre-wrap">
                                            {question.question}
                                        </p>
                                    )}
                                    {question.answer && (
                                        <p
                                            dir="auto"
                                            className="border-s-2 ps-3 break-words whitespace-pre-wrap"
                                            style={{ borderColor: colorOf(contest) }}
                                        >
                                            {question.answer}
                                        </p>
                                    )}
                                    {isCoach && question.question && <AnswerBox url={contest.url} question={question} />}
                                    {!isCoach && !question.answer && <p className="text-muted-foreground">{t('Waiting for an answer')}</p>}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                {isCoach ? (
                    <SendForm contest={contest} field="answer" title={t('Announce something')} label={t('Text')} button={t('Send to everybody')} />
                ) : (
                    contest.plays &&
                    (state === 'running' ? (
                        <SendForm
                            contest={contest}
                            field="question"
                            title={t('Ask the coaches')}
                            label={t('Your question')}
                            button={t('Send the question')}
                        />
                    ) : (
                        <p className="text-muted-foreground rounded-lg border p-4 text-sm">{t('Questions are open during the contest only.')}</p>
                    ))
                )}
            </div>
        </ContestLayout>
    );
}

function Head({ question, contest }: { question: Question; contest: Contest }) {
    const { problem } = question;

    return (
        <p className="text-muted-foreground flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
            {!question.question && (
                <Badge variant="secondary">
                    <Megaphone aria-hidden /> {t('Announcement')}
                </Badge>
            )}
            {problem !== null && contest.problems[problem] ? (
                <span className="flex items-center gap-2">
                    <Balloon index={problem} className="size-5 text-[0.65rem]" />
                    <span className="sr-only">{letterOf(problem)}</span>
                    <bdi>{contest.problems[problem].title ?? t('A secret problem')}</bdi>
                </span>
            ) : (
                <span>{t('General')}</span>
            )}
            {question.by && <bdi>{question.by}</bdi>}
            <span>{timeAgo(question.created_at)}</span>
            {question.question && question.is_public && <Badge variant="outline">{t('Everybody sees it')}</Badge>}
        </p>
    );
}

function AnswerBox({ url, question }: { url: string; question: Question }) {
    const [open, setOpen] = useState(false);
    const { data, setData, patch, processing, errors } = useForm({ answer: question.answer ?? '', is_public: question.is_public });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        patch(`${url}/questions/${question.id}`, { preserveScroll: true, onSuccess: () => setOpen(false) });
    };
    if (question.answer && !open) {
        return (
            <Button size="sm" variant="ghost" className="justify-self-start" onClick={() => setOpen(true)}>
                {t('Change the answer')}
            </Button>
        );
    }

    return (
        <form onSubmit={submit} className="grid gap-3">
            <TextareaField
                label={t('Answer')}
                rows={2}
                maxLength={1000}
                required
                value={data.answer}
                onChange={(e) => setData('answer', e.target.value)}
                error={errors.answer}
            />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <label className="flex cursor-pointer items-center gap-2">
                    <input
                        type="checkbox"
                        className="accent-primary size-4"
                        checked={data.is_public}
                        onChange={(e) => setData('is_public', e.target.checked)}
                    />
                    {t('Show the question and the answer to everybody')}
                </label>
                <Button type="submit" size="sm" disabled={processing}>
                    {t('Send the answer')}
                </Button>
            </div>
        </form>
    );
}

interface SendFormProps {
    contest: Contest;
    field: 'question' | 'answer';
    title: string;
    label: string;
    button: string;
}

/** A question to the coaches, or an announcement of theirs. */
function SendForm({ contest, field, title, label, button }: SendFormProps) {
    const { data, setData, transform, post, processing, errors, reset } = useForm({ text: '', problem: '' });
    const problems = errors as Record<string, string>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        transform((form) => ({ [field]: form.text, problem: form.problem === '' ? null : Number(form.problem) }) as never);
        post(`${contest.url}/${field === 'question' ? 'questions' : 'announcements'}`, { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <form onSubmit={submit} className="grid gap-4 rounded-lg border p-4">
            <h2 className="font-semibold">{title}</h2>
            {contest.problems.length > 0 && (
                <SelectField
                    label={t('About')}
                    empty={t('General')}
                    value={data.problem}
                    options={contest.problems.map((problem, index) => ({
                        value: index,
                        label: `${letterOf(index)}. ${problem.title ?? t('A secret problem')}`,
                    }))}
                    onChange={(value) => setData('problem', value)}
                    error={problems.problem}
                />
            )}
            <TextareaField
                label={label}
                rows={4}
                maxLength={1000}
                required
                value={data.text}
                onChange={(e) => setData('text', e.target.value)}
                error={problems[field]}
            />
            <Button type="submit" disabled={processing} className="justify-self-start">
                {button}
            </Button>
        </form>
    );
}
