import { InputField, SelectField } from '@/components/field';
import MarkdownEditor from '@/components/markdown-editor';
import TagInput from '@/components/tag-input';
import { t } from '@/lib/i18n';
import { type TabProps } from './types';

export function ProblemTab({ data, setData, errors, allTags }: TabProps & { allTags: string[] }) {
    return (
        <div className="grid grid-cols-1 gap-5">
            <InputField
                label={t('Title')}
                dir="auto"
                value={data.title}
                onChange={(e) => setData('title', e.target.value)}
                error={errors.title}
                maxLength={150}
                required
            />
            <MarkdownEditor
                label={t('Statement')}
                value={data.statement}
                onChange={(value) => setData('statement', value)}
                error={errors.statement}
                rows={14}
            />
            <p className="text-muted-foreground -mt-3 text-sm">
                {t('Say what the input is line by line, with the smallest and the biggest value of everything. The validator checks exactly this.')}
            </p>
            <div className="grid gap-5 sm:grid-cols-3">
                <SelectField
                    label={t('Difficulty')}
                    empty={t('Unknown')}
                    options={[
                        { value: 'easy', label: t('Easy') },
                        { value: 'medium', label: t('Medium') },
                        { value: 'hard', label: t('Hard') },
                    ]}
                    value={data.difficulty}
                    onChange={(value) => setData('difficulty', value)}
                    error={errors.difficulty}
                />
                <InputField
                    label={t('Time (seconds)')}
                    type="number"
                    min={0.5}
                    max={10}
                    step={0.5}
                    value={data.time_limit}
                    onChange={(e) => setData('time_limit', e.target.value)}
                    error={errors.time_limit}
                    required
                />
                <InputField
                    label={t('Memory (MB)')}
                    type="number"
                    min={64}
                    max={512}
                    step={1}
                    value={data.memory_limit}
                    onChange={(e) => setData('memory_limit', e.target.value)}
                    error={errors.memory_limit}
                    required
                />
            </div>
            <p className="text-muted-foreground -mt-3 text-sm">
                {t(
                    'For each test. The code runs inside a sandbox, so C and C++ get twice this time, Java and Go 3 times, and the other languages 5 times.',
                )}
            </p>
            <TagInput value={data.tags} onChange={(tags) => setData('tags', tags)} suggestions={allTags} error={errors.tags} />
            <MarkdownEditor
                label={t('Explanation')}
                value={data.explanation}
                onChange={(value) => setData('explanation', value)}
                error={errors.explanation}
                rows={5}
            />
            <p className="text-muted-foreground -mt-3 text-sm">
                {t('People see it after they solve the problem. When a contest with it ends, everybody sees it there, with the main solution.')}
            </p>
        </div>
    );
}
