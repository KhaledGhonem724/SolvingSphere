<?php

namespace App\Http\Controllers\Containers;

use App\Http\Controllers\Controller;
use App\Models\Roadmap;
use App\Models\Sheet;
use App\Models\Topic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The staff mark the good lists, so that they come first for everybody. */
class RecommendationController extends Controller
{
    private const TYPES = ['sheet' => Sheet::class, 'topic' => Topic::class, 'roadmap' => Roadmap::class];

    public function __invoke(Request $request, string $type, int $id): RedirectResponse
    {
        $list = self::TYPES[$type]::findOrFail($id);
        $request->validate(['recommended' => 'required|boolean']);

        $recommended = $request->boolean('recommended');
        abort_if($recommended && $list->visibility !== 'public', 422, 'Only what everybody can see can be recommended.');
        $list->recommend($recommended);

        return back()->with('success', $recommended ? 'It is recommended now, and comes first in the lists.' : 'It is not recommended any more.');
    }
}
