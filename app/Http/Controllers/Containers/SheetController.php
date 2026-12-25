<?php

namespace App\Http\Controllers\Containers;

use App\Http\Controllers\Controller;
use App\Models\Problem;
use App\Models\Sheet;
use App\Models\SheetSection;
use App\Support\Like;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SheetController extends Controller
{
    use AuthorizesRequests;

    /** The page lists titles only, so statements are not loaded. */
    private const PROBLEM_COLUMNS = 'problems:id,problem_handle,title,difficulty';

    public function index(Request $request)
    {
        return Inertia::render('Containers/sheet', [
            'sheets' => Sheet::visibleTo($request->user())->withCount('problems')->recommendedFirst()->orderBy('id')->get(),
            'authHandle' => $request->user()->user_handle,
        ]);
    }

    /** Sheets to take problems from, the user's own first. */
    public function pick(Request $request): JsonResponse
    {
        $term = trim($request->validate(['q' => 'nullable|string|max:200'])['q'] ?? '');

        return response()->json(Sheet::visibleTo($request->user())->has('problems')->withCount('problems')
            ->when($term !== '', fn ($query) => Like::any($query, ['title'], $term))
            ->orderByRaw('owner_id = ? desc', [$request->user()->user_handle])->recommendedFirst()->latest('updated_at')->latest('id')
            ->limit(20)->get(['id', 'title', 'visibility', 'owner_id', 'recommended_at']));
    }

    /** The problems of a sheet in order, for a week or a contest. Those whose result we cannot know are only counted. */
    public function problems(Request $request, Sheet $sheet): JsonResponse
    {
        abort_unless($sheet->isVisibleTo($request->user()), 403);
        $problems = $sheet->problems()->withResult()->get(['problems.id', 'problem_handle', 'title']);

        return response()->json([
            'problems' => $problems->map->only(['problem_handle', 'title']),
            'left_out' => $sheet->problems()->count() - $problems->count(),
        ]);
    }

    public function create()
    {
        return Inertia::render('Containers/create_sheet');
    }

    public function store(Request $request)
    {
        $data = $this->details($request);

        $sheet = new Sheet(['title' => $data['title'], 'description' => $data['description'] ?? null, 'owner_id' => $request->user()->user_handle]);
        $sheet->setVisibility($data['visibility']);
        $sheet->save();

        // Its owner goes on by adding problems there
        return redirect()->route('sheet.show', $sheet->id)->with('success', 'Sheet created successfully.');
    }

    public function update(Request $request, Sheet $sheet)
    {
        $this->authorize('update', $sheet);
        $data = $this->details($request);
        $sheet->fill(['title' => $data['title'], 'description' => $data['description'] ?? null]);
        $sheet->setVisibility($data['visibility']);
        $sheet->save();

        return to_route('sheet.show', $sheet->id)->with('success', 'Changes saved.');
    }

    public function destroy(Sheet $sheet)
    {
        $this->authorize('delete', $sheet);
        $sheet->delete();

        return redirect()->route('sheet.index')->with('success', 'Sheet deleted successfully.');
    }

    /** The whole order after a move, with the sections. */
    public function arrange(Request $request, Sheet $sheet): JsonResponse
    {
        $this->authorize('update', $sheet);
        $data = $request->validate([
            'problems' => 'present|array|max:'.Sheet::MAX_PROBLEMS,
            'problems.*' => 'required|string|max:255',
            'sections' => 'present|array|max:'.SheetSection::MAX,
            'sections.*.id' => 'nullable|integer',
            'sections.*.title' => 'required|string|max:150',
            'sections.*.problems' => 'present|array|max:'.Sheet::MAX_PROBLEMS,
            'sections.*.problems.*' => 'required|string|max:255',
        ]);

        return $sheet->arrange(array_values($data['problems']), array_values($data['sections']))
            ? response()->json(['saved' => true])
            : response()->json(['message' => 'The sheet was changed somewhere else, so this is how it is now. Try again.'], 422);
    }

    /** What the owner says about a problem of the sheet. Everybody who sees the sheet can read it. */
    public function note(Request $request, Sheet $sheet): JsonResponse
    {
        $this->authorize('update', $sheet);
        $data = $request->validate(['problem' => 'required|string|max:255', 'note' => 'nullable|string|max:1000']);
        $problem = $sheet->problems()->where('problem_handle', $data['problem'])->firstOrFail(['problems.id']);
        $sheet->problems()->updateExistingPivot($problem->id, ['note' => $data['note'] ?? null]);

        return response()->json(['saved' => true]);
    }

    public function copy(Request $request, Sheet $sheet)
    {
        $data = $request->validate(['title' => 'required|string|max:255', 'token' => 'nullable|string']);
        // Someone who has the link of a private sheet can read it, so they can copy it too
        abort_unless($sheet->isVisibleTo($request->user()) || $sheet->opensWith($data['token'] ?? null), 403);

        return to_route('sheet.show', $sheet->copyFor($request->user(), $data['title'])->id)
            ->with('success', 'This copy is yours. Only you can see it until you make it public.');
    }

    public function post(Request $request, Sheet $sheet)
    {
        abort_unless($sheet->isVisibleTo($request->user()), 403);

        return $sheet->load('problems');
    }

    public function show(Request $request, $id)
    {
        $sheet = Sheet::findOrFail($id);
        abort_unless($sheet->isVisibleTo($request->user()), 403, 'You do not have permission to view this sheet.');

        return $this->page($request, $sheet);
    }

    public function shared(Request $request, $token)
    {
        return $this->page($request, Sheet::where('share_token', $token)->firstOrFail());
    }

    private function page(Request $request, Sheet $sheet)
    {
        $sheet->load([self::PROBLEM_COLUMNS, 'sections:id,sheet_id,title']);

        return Inertia::render('Containers/SheetShow', [
            'sheet' => $sheet,
            // By handle: what the visitor solved or tried
            'states' => (object) ($request->user() ? Problem::statesFor($request->user(), $sheet->problems) : []),
        ]);
    }

    private function details(Request $request): array
    {
        return $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'visibility' => 'required|in:public,private',
        ]);
    }
}
