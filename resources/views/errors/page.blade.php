@php
    // An address that does not exist never reaches the code that sets the language, so it is read here too
    $arabic = request()->cookie('locale', app()->getLocale()) === 'ar';
    [$title, $text] = match (true) {
        $code === 403 => $arabic ? ['الصفحة دي مش متاحة ليك', 'لو المفروض تشوفها، اطلب من مسؤول المجتمع أو الموقع يديك الصلاحية.'] : ['You cannot open this page', 'If you should see it, ask the people who run the community or the site.'],
        $code === 404 => $arabic ? ['الصفحة دي مش موجودة', 'ممكن يكون اللينك غلط، أو الصفحة اتشالت، أو محتاج تسجّل دخولك عشان تشوفها.'] : ['This page does not exist', 'The link may be wrong, the page may be gone, or you may need to log in to see it.'],
        $code === 419 => $arabic ? ['الصفحة فضلت مفتوحة وقت طويل', 'ارجع للصفحة وحدّثها، وبعدين جرّب تاني.'] : ['The page was open for too long', 'Go back, reload the page, and try again.'],
        $code === 429 => $arabic ? ['محاولات كتير في وقت قصير', 'استنى دقيقة وجرّب تاني.'] : ['Too many tries in a short time', 'Wait a minute, then try again.'],
        $code === 503 => $arabic ? ['الموقع بيتحدّث', 'هنرجع بعد شوية. جرّب تاني كمان كام دقيقة.'] : ['The site is being updated', 'We will be back soon. Try again in a few minutes.'],
        $code >= 500 => $arabic ? ['حصلت مشكلة عندنا', 'المشكلة مش من عندك. جرّب تاني كمان شوية.'] : ['Something went wrong', 'It is not your fault. Try again in a little while.'],
        default => $arabic ? ['الطلب ده ماينفعش', 'ارجع وجرّب تاني.'] : ['This cannot be done', 'Go back and try again.'],
    };
@endphp
<!DOCTYPE html>
<html lang="{{ $arabic ? 'ar' : 'en' }}" dir="{{ $arabic ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    {{-- Its own style: this page must also work when the rest of the site does not --}}
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: system-ui, 'Segoe UI', Tahoma, sans-serif; line-height: 1.7; background: #fff; color: #171717; }
        main { max-width: 30rem; padding: 1.5rem; text-align: center; }
        h1 { font-size: 1.5rem; margin: 0 0 .5rem; }
        p { margin: 0 0 1.5rem; }
        .code { color: #595959; margin: 0; }
        a { display: inline-block; padding: .5rem 1.25rem; border-radius: .5rem; background: #171717; color: #fff; text-decoration: none; }
        @media (prefers-color-scheme: dark) { body { background: #0a0a0a; color: #fafafa; } .code { color: #a3a3a3; } a { background: #fafafa; color: #171717; } }
    </style>
</head>
<body>
    <main>
        <p class="code">{{ $code }}</p>
        <h1>{{ $title }}</h1>
        <p>{{ $text }}</p>
        @if ($code !== 503)
            <a href="/">{{ $arabic ? 'الصفحة الرئيسية' : 'Home page' }}</a>
        @endif
    </main>
</body>
</html>
