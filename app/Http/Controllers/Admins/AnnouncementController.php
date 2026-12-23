<?php

namespace App\Http\Controllers\Admins;

use App\Http\Controllers\Controller;
use App\Jobs\NotifyAboutAnnouncement;
use App\Models\Announcement;
use App\Models\Authority;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AnnouncementController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('staff/Announcements', [
            'announcements' => Announcement::with(['author:user_handle,name', 'authority:id,name'])->latest('id')->paginate(15),
            'authorities' => Authority::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $announcement = Announcement::create($this->validated($request) + ['user_id' => $request->user()->user_handle]);
        NotifyAboutAnnouncement::dispatch($announcement);

        return back()->with('success', 'Announcement published.');
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        $announcement->update($this->validated($request));

        return back()->with('success', 'Announcement updated.');
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        DatabaseNotification::where('type', 'announcement')->where('data->announcement_id', $announcement->id)->delete();
        $announcement->delete();

        return back()->with('success', 'Announcement deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string|max:5000',
            'audience' => ['required', Rule::in(['everyone', 'admins'])],
            'authority_id' => 'nullable|exists:authorities,id',
        ]);
        $data['authority_id'] = $data['audience'] === 'admins' ? ($data['authority_id'] ?? null) : null;

        return $data;
    }
}
