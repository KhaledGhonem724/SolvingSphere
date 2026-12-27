<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * One line in the user's bell. Only facts are stored; the page writes the sentence in the reader's language.
 */
class SiteNotification extends Notification
{
    public const KINDS = ['comment', 'reply', 'answer', 'blog', 'group_invite', 'group_request', 'group_joined', 'group_post', 'group_event', 'team_invite', 'team_joined', 'contest_answer', 'contest_entered', 'contest_joined', 'contest_moved', 'championship_qualified', 'championship_out', 'contest_void', 'trial_invite', 'trial_opened', 'review_request', 'review', 'training', 'training_done', 'badge', 'announcement'];

    /**
     * @param  string  $subject  The blog, group, badge or announcement it is about
     * @param  string  $url  Path on this site to open
     * @param  ?User  $actor  Who caused it
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        private string $kind,
        private string $subject,
        private string $url,
        private ?User $actor = null,
        private array $extra = [],
    ) {}

    /** @return list<string> */
    public function via(User $user): array
    {
        return in_array($this->kind, $user->muted_notifications ?? [], true) ? [] : ['database'];
    }

    public function databaseType(): string
    {
        return $this->kind;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['subject' => $this->subject, 'url' => $this->url, 'actor' => $this->actor?->name] + $this->extra;
    }
}
