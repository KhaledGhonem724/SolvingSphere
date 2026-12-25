<?php

namespace App\Http\Controllers\Containers;

use App\Http\Controllers\Controller;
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

        $sheet = Sheet::create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'visibility' => $validated['visibility'],
            'owner_id' => auth()->user()->user_handle,
            'share_token' => $validated['visibility'] === 'private' ? Str::uuid() : null,
        ]);

        // Its owner goes on by adding problems there
        return redirect()->route('sheet.show', $sheet->id)->with('success', 'Sheet created successfully.');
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
    
    public function shared($token)
    {
        $sheet = Sheet::where('share_token', $token)->with(self::PROBLEM_COLUMNS)->firstOrFail();

        return Inertia::render('Containers/SheetShow', ['sheet' => $sheet]);
    }
}
