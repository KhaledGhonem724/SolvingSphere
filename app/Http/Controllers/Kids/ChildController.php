<?php

namespace App\Http\Controllers\Kids;

use App\Http\Controllers\Controller;
use App\Models\Child;
use App\Services\KidsLevels;
use App\Services\KidsRewards;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Where parents make and follow the accounts of their children. */
class ChildController extends Controller
{
    public function index(Request $request, KidsLevels $levels, KidsRewards $rewards)
    {
        return Inertia::render('kids/Parents', [
            'children' => Child::where('parent_id', $request->user()->user_handle)->orderBy('id')->get()->map(function (Child $child) use ($levels, $rewards) {
                $map = collect($levels->map($child));

                return $child->only(['id', 'nickname', 'avatar', 'player_number', 'last_played_at']) + [
                    'stars' => $map->sum('stars'),
                    'streak' => $rewards->streak($child)['current'],
                    'badges' => count($rewards->earned($child)),
                    'worlds' => array_map(fn ($world) => [
                        'world' => $world,
                        'solved' => $map->where('world', $world)->where('stars', '>', 0)->count(),
                        'total' => $map->where('world', $world)->count(),
                    ], KidsLevels::WORLDS),
                ];
            }),
            'avatars' => Child::AVATARS,
            'limit' => Child::PER_PARENT,
        ]);
    }

    public function store(Request $request)
    {
        $parent = $request->user()->user_handle;
        $data = $this->check($request, ['consent' => 'accepted', 'pin' => 'required']);
        if (Child::where('parent_id', $parent)->count() >= Child::PER_PARENT) {
            return back()->withErrors(['nickname' => 'You have reached the number of children for one account.']);
        }

        Child::create(['parent_id' => $parent, 'player_number' => Child::newNumber()] + $data);

        return back()->with('success', 'The account is ready. Write down the player number and the secret number.');
    }

    public function update(Request $request, Child $child)
    {
        $this->own($request, $child);
        $child->update(array_filter($this->check($request, ['pin' => 'nullable']), fn ($value) => $value !== null));

        return back()->with('success', 'Saved.');
    }

    public function destroy(Request $request, Child $child)
    {
        $this->own($request, $child);
        $child->delete();

        return back()->with('success', 'The account and its stars were deleted.');
    }

    /** Hands this device to the child. The parent is signed out of it. */
    public function play(Request $request, Child $child)
    {
        $this->own($request, $child);
        KidsController::start($request, $child);

        return to_route('kids.home');
    }

    private function own(Request $request, Child $child): void
    {
        abort_unless($child->parent_id === $request->user()->user_handle, 404);
    }

    private function check(Request $request, array $rules): array
    {
        $request->merge(['pin' => KidsController::latinDigits($request->input('pin'))]);
        $data = $request->validate([
            'nickname' => 'required|string|max:20',
            'avatar' => ['required', Rule::in(Child::AVATARS)],
            'pin' => [$rules['pin'], 'string', function (string $name, mixed $pin, Closure $fail) {
                if (! is_string($pin) || ! preg_match('/^\d{6}$/D', $pin)) {
                    $fail('The secret number has 6 digits.');
                } elseif (count(array_unique(str_split($pin))) < 3 || str_contains('0123456789012345', $pin) || str_contains('9876543210987654', $pin)) {
                    $fail('This secret number is too easy to guess.');
                }
            }],
        ] + array_diff_key($rules, ['pin' => 1]));
        unset($data['consent']);

        return $data;
    }
}
