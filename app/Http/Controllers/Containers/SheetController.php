<?php

namespace App\Http\Controllers\Containers;

use App\Http\Controllers\Controller;
use App\Models\Problem;
use App\Models\Sheet;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;


class SheetController extends Controller
{
    use AuthorizesRequests;

    /** The page lists titles only, so statements are not loaded. */
    private const PROBLEM_COLUMNS = 'problems:id,problem_handle,title';

    public function index()
    {
        
        $authHandle = auth()->user()->user_handle;
        $sheets = Sheet::withCount('problems')
            ->where(function ($query) use ($authHandle) {
                $query->where('visibility', 'public')
                    ->orWhere('owner_id', $authHandle);
            })
            ->get();

        return Inertia::render('Containers/sheet', [
            'sheets' => $sheets,
            'authHandle' => $authHandle,
        ]);
    }

    public function create()
    {
        return Inertia::render('Containers/create_sheet');
    }
    public function destroy(Sheet $sheet)
    {
        $this->authorize('delete', $sheet); // ✅ التحقق باستخدام Policy

        $sheet->delete();

        return redirect()->route('sheet.index')->with('success', 'Sheet deleted successfully.');
    }


    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'visibility' => 'required|in:public,private',
        ]);

        Sheet::create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'visibility' => $validated['visibility'],
            'owner_id' => auth()->user()->user_handle,
            'share_token' => $validated['visibility'] === 'private' ? Str::uuid() : null,
        ]);

        return redirect()->route('sheet.index')->with('success', 'Sheet created successfully.');
    }
    // public function add_problem(Request $request, Sheet $sheet)
    // {
    //     $sheet->problems()->sync($request->problems);
    //     return 'sucss';
    // }
    public function add_problem(Request $request)
    {
        $validated = $request->validate([
            'sheet_id' => 'required|exists:sheets,id',
            'problem_handles' => 'required|array',
            'problem_handles.*' => 'required|string|exists:problems,problem_handle',
        ], [
            'problem_handles.*.required' => 'Choose a problem.',
            'problem_handles.*.exists' => 'There is no problem with this handle. Type a part of its title and choose it from the list.',
        ]);

        $sheet = Sheet::findOrFail($validated['sheet_id']);
        abort_unless($sheet->owner_id === auth()->user()->user_handle, 403);

        // جيب المشاكل الموجودة فعليًا
        $existingProblemIds = $sheet->problems()->pluck('problems.id')->toArray();

        // جيب المشاكل من الـ handles
        $problems = Problem::whereIn('problem_handle', $validated['problem_handles'])->get();

        $newProblems = [];
        $alreadyInSheet = [];

        foreach ($problems as $problem) {
            if (in_array($problem->id, $existingProblemIds)) {
                $alreadyInSheet[] = $problem->problem_handle;
            } else {
                $newProblems[] = $problem->id;
            }
        }

        if (!empty($newProblems)) {
            $sheet->problems()->attach($newProblems);
        }

        return redirect()->route('sheet.show', $sheet->id)->with([
            'success' => !empty($newProblems) ? 'Problems added.' : null,
            'warning' => !empty($alreadyInSheet) ? 'Some of these problems were already in the list.' : null,
        ]);
    }


    public function post(Request $request, Sheet $sheet)
    {
        abort_unless($sheet->visibility === 'public' || $sheet->owner_id === auth()->user()->user_handle, 403);

        return $sheet->load('problems');
    }

    public function show($id)
    {
        $sheet = Sheet::with(self::PROBLEM_COLUMNS)->findOrFail($id);

        if ($sheet->visibility === 'public' || $sheet->owner_id === auth()->user()->user_handle) {
            return Inertia::render('Containers/SheetShow', ['sheet' => $sheet]);
        }

        abort(403, 'You do not have permission to view this sheet.');
    }
    
    public function removeProblem($sheetId, $problemId)
    {
        $sheet = Sheet::findOrFail($sheetId);
        $problem = Problem::findOrFail($problemId);

        if ($sheet->owner_id !== auth()->user()->user_handle) {
            abort(403, 'Unauthorized');
        }

        $sheet->problems()->detach($problem->id);

        return back()->with('success', 'Problem removed from sheet.');
    }


    public function shared($token)
    {
        $sheet = Sheet::where('share_token', $token)->with(self::PROBLEM_COLUMNS)->firstOrFail();

        return Inertia::render('Containers/SheetShow', ['sheet' => $sheet]);
    }
}
