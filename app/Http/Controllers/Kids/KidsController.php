<?php

namespace App\Http\Controllers\Kids;

use App\Http\Controllers\Controller;
use App\Models\Child;
use App\Services\KidsLevels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The pages a child sees. */
class KidsController extends Controller
{
    public function login()
    {
        return Auth::guard('child')->check() ? to_route('kids.home') : Inertia::render('kids/Login');
    }

    public function enter(Request $request)
    {
        $request->merge(array_map(self::latinDigits(...), $request->only(['player_number', 'pin'])));
        $data = $request->validate(['player_number' => 'required|string|max:10', 'pin' => 'required|string|max:10']);

        // Few digits are easy to guess, so guessing must be slow: from one place, and for one child
        $limits = ['kids-ip:'.$request->ip() => [10, 60], 'kids-number:'.$data['player_number'] => [20, 3600]];
        foreach ($limits as $key => [$tries]) {
            if (RateLimiter::tooManyAttempts($key, $tries)) {
                throw ValidationException::withMessages(['pin' => 'Too many tries. Wait a little and ask your parent for help.']);
            }
        }

        $child = Child::firstWhere('player_number', $data['player_number']);
        // Checked also when there is no such number, so the time it takes says nothing
        if (! Hash::check($data['pin'], $child->pin ?? '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG') || ! $child) {
            foreach ($limits as $key => [, $seconds]) {
                RateLimiter::hit($key, $seconds);
            }
            throw ValidationException::withMessages(['pin' => 'The player number or the secret number is not right.']);
        }
        RateLimiter::clear('kids-number:'.$data['player_number']);
        self::start($request, $child);

        return to_route('kids.home');
    }

    /** Signs out whoever used this browser, so a child never plays on top of a parent's account. */
    public static function start(Request $request, Child $child): void
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Auth::guard('child')->login($child);
        $request->session()->put('child_key', $child->sessionKey());
    }

    public function leave(Request $request)
    {
        Auth::guard('child')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('kids.login');
    }

    public function home(KidsLevels $levels)
    {
        $child = $this->child();

        return Inertia::render('kids/Home', ['child' => $this->shown($child), 'levels' => $levels->map($child)]);
    }

    public function play(string $level, KidsLevels $levels)
    {
        $child = $this->child();
        $map = collect($levels->map($child));
        $place = $map->firstWhere('id', $level) ?? abort(404);
        if (! $place['open']) {
            return to_route('kids.home');
        }
        $child->update(['last_played_at' => now()]);
        $world = $map->where('world', $place['world'])->values();
        $number = $world->search(fn ($other) => $other['id'] === $level);

        return Inertia::render('kids/Play', [
            'child' => $this->shown($child),
            'level' => $levels->find($level),
            'number' => $number + 1,
            'next' => $world[$number + 1]['id'] ?? null,
            'stars' => $place['stars'],
            'blocks' => $child->progress()->firstWhere('level', $level)?->blocks,
        ]);
    }

    /** The game runs in the browser and tells its result. Nothing depends on it except the child's own stars. */
    public function solve(Request $request, string $level, KidsLevels $levels)
    {
        $child = $this->child();
        $place = collect($levels->map($child))->firstWhere('id', $level) ?? abort(404);
        abort_unless($place['open'], 403);
        $data = $request->validate(['stars' => 'required|integer|between:1,3', 'blocks' => ['nullable', 'json', 'max:20000']]);

        $child->progress()->updateOrCreate(['level' => $level], [
            'stars' => max($data['stars'], $place['stars']),
            'blocks' => isset($data['blocks']) ? json_decode($data['blocks'], true) : null,
        ]);

        return back();
    }

    private function child(): Child
    {
        return Auth::guard('child')->user();
    }

    private function shown(Child $child): array
    {
        return $child->only(['nickname', 'avatar']) + ['stars' => (int) $child->progress()->sum('stars')];
    }

    /** Arabic keyboards write ٠١٢٣ */
    public static function latinDigits(mixed $text): mixed
    {
        return is_string($text) ? strtr($text, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹'), str_split('01234567890123456789'))) : $text;
    }
}
