<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Notifications\SiteNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Notifications', [
            'items' => $request->user()->notifications()->paginate(20)->through($this->row(...)),
        ]);
    }

    /** What the bell shows. */
    public function recent(Request $request): JsonResponse
    {
        return response()->json([
            'unread' => $request->user()->unreadNotifications()->count(),
            'items' => $request->user()->notifications()->limit(8)->get()->map($this->row(...)),
        ]);
    }

    /** Marks one notification as read and goes to what it is about. */
    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        return redirect($notification->data['url']);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }

    public function settings(Request $request): Response
    {
        return Inertia::render('settings/notifications', [
            'kinds' => SiteNotification::KINDS,
            'muted' => $request->user()->muted_notifications ?? [],
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $muted = $request->validate([
            'muted' => 'present|array',
            'muted.*' => ['distinct', Rule::in(SiteNotification::KINDS)],
        ])['muted'];
        $request->user()->update(['muted_notifications' => $muted]);

        return back()->with('success', 'Settings saved.');
    }

    private function row(DatabaseNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'kind' => $notification->type,
            'subject' => $notification->data['subject'],
            'actor' => $notification->data['actor'],
            'read' => $notification->read_at !== null,
            'created_at' => $notification->created_at,
        ];
    }
}
