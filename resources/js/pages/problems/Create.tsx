import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Alert, AlertDescription } from '@/components/ui/alert';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm } from '@inertiajs/react';
import { AlertCircle, ExternalLink, Plus } from 'lucide-react';
import { useState } from 'react';
import { t } from '@/lib/i18n';

interface CreateProblemProps {
    errors?: {
        'problem-url'?: string;
        error?: string;
    };
}

export default function CreateProblem({ errors = {} }: CreateProblemProps) {
    const { data, setData, post, processing } = useForm({
        'problem-url': '',
    });

    const [isValidUrl, setIsValidUrl] = useState(false);

    const handleUrlChange = (url: string) => {
        setData('problem-url', url);
        
        // Basic URL validation for HackerEarth
        const isValid = /^https:\/\/(www\.)?hackerearth\.com\/(practice\/.+\/practice-problems|problem)\/(algorithm|approximate)\/[\w-]+/.test(url);
        setIsValidUrl(isValid);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/problems/create');
    };

    const breadcrumbs = [
        {
            title: t('Problems'),
            href: '/problems',
        },
        {
            title: t('Scrape New Problem'),
            href: '/problems/create',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Scrape New Problem')} />
            <div className="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
                <div>
                    <h1 className="text-2xl font-bold">{t('Scrape New Problem')}</h1>
                    <p className="text-muted-foreground mt-2">
                        {t('Adds the title, tags, limits and sample tests. The statement stays on HackerEarth, and the problem page links to it.')}
                    </p>
                </div>

                {/* Error Alert */}
                {(errors['problem-url'] || errors.error) && (
                    <Alert variant="destructive">
                        <AlertCircle className="h-4 w-4" />
                        <AlertDescription>
                            {errors['problem-url'] || errors.error}
                        </AlertDescription>
                    </Alert>
                )}

                {/* Instructions */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <ExternalLink className="h-5 w-5" />
                            {t('Instructions')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div>
                            <h3 className="font-semibold mb-2">{t('How to scrape a problem:')}</h3>
                            <ol className="list-decimal list-inside space-y-2 text-sm text-muted-foreground">
                                <li>{t('Go to HackerEarth and find the problem you want to add')}</li>
                                <li>{t('Copy the problem URL (e.g., https://www.hackerearth.com/practice/.../practice-problems/algorithm/problem-name/)')}</li>
                                <li>{t('Paste the URL in the field below')}</li>
                                <li>{t('Click "Scrape Problem" to add it to our database')}</li>
                            </ol>
                        </div>
                        
                        <div className="bg-blue-50 p-4 rounded-lg">
                            <h4 className="font-semibold text-blue-900 mb-2">{t('Supported Platforms:')}</h4>
                            <ul className="text-sm text-blue-800 space-y-1">
                                <li>{t('• HackerEarth (Primary support)')}</li>
                                <li>{t('• More platforms coming soon...')}</li>
                            </ul>
                        </div>
                    </CardContent>
                </Card>

                {/* Scrape Form */}
                <Card>
                    <CardHeader>
                        <CardTitle>{t('Add New Problem')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={handleSubmit} className="space-y-4">
                            <div>
                                <label htmlFor="problem-url" className="block text-sm font-medium mb-2">
                                    {t('Problem URL')}
                                </label>
                                <Input
                                    id="problem-url"
                                    type="url"
                                    placeholder={t('https://www.hackerearth.com/practice/...')}
                                    value={data['problem-url']}
                                    onChange={(e) => handleUrlChange(e.target.value)}
                                    className={`${
                                        data['problem-url'] && !isValidUrl 
                                            ? 'border-red-300 focus:border-red-500' 
                                            : data['problem-url'] && isValidUrl 
                                                ? 'border-green-300 focus:border-green-500' 
                                                : ''
                                    }`}
                                    required
                                />
                                {data['problem-url'] && !isValidUrl && (
                                    <p className="text-red-600 text-sm mt-1">
                                        {t('Please enter a valid HackerEarth problem URL')}
                                    </p>
                                )}
                                {data['problem-url'] && isValidUrl && (
                                    <p className="text-green-600 text-sm mt-1">
                                        {t('Valid URL format detected')}
                                    </p>
                                )}
                            </div>

                            <div className="flex gap-3">
                                <Button 
                                    type="submit" 
                                    disabled={processing || !isValidUrl || !data['problem-url']}
                                    className="flex-1"
                                >
                                    <Plus className="me-2 h-4 w-4" />
                                    {processing ? t('Scraping Problem...') : t('Scrape Problem')}
                                </Button>
                                <Button 
                                    type="button" 
                                    variant="outline" 
                                    onClick={() => window.history.back()}
                                >
                                    {t('Cancel')}
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                {/* Preview Section */}
                {data['problem-url'] && isValidUrl && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Preview')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="flex items-center gap-3 p-3 bg-gray-50 rounded-lg">
                                <ExternalLink className="h-5 w-5 text-blue-500" />
                                <div>
                                    <p className="font-medium">{t('Ready to scrape:')}</p>
                                    <a 
                                        href={data['problem-url']} 
                                        target="_blank" 
                                        rel="noopener noreferrer"
                                        className="text-blue-600 hover:underline text-sm"
                                    >
                                        {data['problem-url']}
                                    </a>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
} 