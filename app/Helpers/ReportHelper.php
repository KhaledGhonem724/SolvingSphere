<?php

namespace App\Helpers;

use App\Models\Blog;
use App\Models\ChatMessage;
use App\Models\Comment;
use App\Models\Group;
use App\Models\Problem;
use App\Models\Report;
use App\Models\Roadmap;
use App\Models\Sheet;
use App\Models\Topic;

class ReportHelper
{
    /** What can be reported. Users are not here: their key is text and reports store a number. */
    public const TYPES = [
        'blog' => Blog::class,
        'comment' => Comment::class,
        'problem' => Problem::class,
        'group' => Group::class,
        'sheet' => Sheet::class,
        'topic' => Topic::class,
        'roadmap' => Roadmap::class,
        'message' => ChatMessage::class,
    ];

    /** @return array{label: string, url: string|null, text: string|null, author: string|null}|null the reported item, for staff pages */
    public static function describe(Report $report): ?array
    {
        $type = array_search($report->reportable_type, self::TYPES, true);
        if ($type === false) {
            return null;
        }

        $id = $report->reportable_id;
        $url = match ($type) {
            'blog' => "/blogs/{$id}",
            'comment' => ($blog = Comment::whereKey($id)->value('blog_id')) ? "/blogs/{$blog}" : null,
            'problem' => ($handle = Problem::whereKey($id)->value('problem_handle')) ? "/problems/{$handle}" : null,
            'group' => "/groups/{$id}",
            'sheet' => "/sheet/{$id}",
            'topic' => "/topics/{$id}",
            'roadmap' => "/roadmaps/{$id}",
            'message' => null,
        };
        // The staff cannot open a chat, so they get the reported message only
        $message = $type === 'message' ? ChatMessage::find($id) : null;

        return ['label' => "{$type} #{$id}", 'url' => $url, 'text' => $message?->content, 'author' => $message?->user_id];
    }
}
