<?php

namespace App\Jobs;

use App\Models\Announcement;
use App\Models\User;
use App\Notifications\SiteNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/** Puts a new announcement in the bell of everyone it is for. */
class NotifyAboutAnnouncement implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    // The announcement may be deleted before the queue gets to it
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Announcement $announcement) {}

    public function handle(): void
    {
        $announcement = $this->announcement;
        $toAdmins = $announcement->audience === 'admins';

        User::where('user_handle', '!=', $announcement->user_id)
            ->when($toAdmins, fn ($query) => $query->whereHas('role.authorities', fn ($authorities) => $announcement->authority_id
                ? $authorities->where('authorities.id', $announcement->authority_id)
                : $authorities->where('name', 'basic_admin')))
            ->chunkById(200, fn ($users) => Notification::send($users, new SiteNotification(
                'announcement', $announcement->title, $toAdmins ? '/staff' : '/dashboard', extra: ['announcement_id' => $announcement->id],
            )), 'user_handle');
    }
}
