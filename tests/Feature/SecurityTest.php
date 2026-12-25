<?php

use App\Models\User;
use App\Services\Backup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

test('every answer tells browsers what they may do with it', function () {
    foreach (['/', '/login', '/communities', '/no-such-page'] as $address) {
        $this->get($address)->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')->assertHeaderMissing('Strict-Transport-Security');
    }
    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
});

test('behind a server that is trusted, the site knows the visitor and that the link is safe', function () {
    $headers = ['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'];
    $this->get('/login', $headers);
    expect(request()->ip())->toBe('127.0.0.1')->and(request()->isSecure())->toBeFalse();

    config(['trustedproxy.proxies' => '127.0.0.1']);
    $this->get('/login', $headers);
    expect(request()->ip())->toBe('203.0.113.7')->and(request()->isSecure())->toBeTrue();
});

test('a program cannot make accounts or ask for passwords without end, but a class can', function () {
    foreach (range(1, 60) as $n) {
        $this->post('/register', ['name' => 'x'])->assertSessionHasErrors();
    }
    $this->post('/register', ['name' => 'x'])->assertTooManyRequests();
    foreach (range(1, 30) as $n) {
        $this->post('/forgot-password', ['email' => "nobody{$n}@example.test"])->assertRedirect();
    }
    $this->post('/forgot-password', ['email' => 'nobody@example.test'])->assertTooManyRequests();
});

test('what is done often in one place does not block another', function () {
    $this->actingAs(User::factory()->create());
    foreach (range(1, 60) as $n) {
        $this->post('/markdown-preview', ['text' => 'x'])->assertOk();
    }
    $this->post('/markdown-preview', ['text' => 'x'])->assertTooManyRequests();
    $this->post('/submissions/create', [])->assertSessionHasErrors();
});

test('links that people write open web pages only', function (string $link) {
    $this->actingAs(User::factory()->create())->patch('/settings/personal-info', ['name' => 'A', 'github_url' => $link])->assertSessionHasErrors('github_url');
})->with(['data://text/html,<script>alert(1)</script>', 'javascript:alert(1)', 'ftp://example.com/x']);

test('pages for mistakes are in the language of the visitor and tell nothing about the site', function () {
    config(['app.debug' => false]);
    $this->get('/no-such-page')->assertNotFound()->assertSee('This page does not exist');
    $this->withUnencryptedCookie('locale', 'ar')->get('/no-such-page')->assertNotFound()->assertSee('الصفحة دي مش موجودة')->assertSee('dir="rtl"', false);

    Route::get('/broken-for-test', fn () => throw new RuntimeException('SECRET DETAIL'));
    $this->withUnencryptedCookie('locale', 'en')->get('/broken-for-test')->assertStatus(500)->assertSee('Something went wrong')->assertDontSee('SECRET DETAIL');
});

describe('backups', function () {
    beforeEach(function () {
        $this->app->useStoragePath($this->folder = sys_get_temp_dir().'/backup-test-'.uniqid());
        File::ensureDirectoryExists($this->folder.'/app/backups');
    });
    afterEach(fn () => File::deleteDirectory($this->folder));

    test('the newest are kept, and other files stay', function () {
        foreach (range(10, 30) as $day) {
            touch("{$this->folder}/app/backups/2026-01-{$day}_040000.sqlite");
        }
        touch("{$this->folder}/app/backups/notes.txt");
        // VACUUM cannot run inside the transaction of a test
        DB::partialMock()->shouldReceive('getDriverName')->andReturn('sqlite')->shouldReceive('statement')->once()
            ->andReturnUsing(fn ($query, $values) => (bool) file_put_contents($values[0], 'data'));
        $this->artisan('app:backup')->assertSuccessful();

        $names = array_map(basename(...), Backup::files());
        expect($names)->toHaveCount(Backup::KEPT)->and($names[0])->toBe('2026-01-18_040000.sqlite')
            ->and(is_file("{$this->folder}/app/backups/notes.txt"))->toBeTrue();
    });

    test('a backup that fails is not left there and takes no old one away', function () {
        touch("{$this->folder}/app/backups/2026-01-10_040000.sqlite");
        DB::partialMock()->shouldReceive('getDriverName')->andReturn('sqlite')->shouldReceive('statement')->once()
            ->andReturnUsing(fn ($query, $values) => (bool) touch($values[0]));
        expect(fn () => app(Backup::class)->make())->toThrow(RuntimeException::class, 'empty')
            ->and(Backup::files())->toHaveCount(1);
    });
});
