<?php

use App\Models\Blog;
use App\Models\User;

test('a blog shows the whole comment thread with the author of every reply', function () {
    [$owner, $other] = User::factory()->count(2)->create();
    $blog = Blog::create(['title' => 'Blog', 'content' => 'Text', 'blog_type' => 'question', 'owner_id' => $owner->user_handle]);

    $parent = null;
    foreach ([$owner, $other, $owner] as $level => $user) {
        $this->actingAs($user)->post("/blogs/{$blog->id}/comments", ['content' => "Level {$level}", 'parent_id' => $parent])
            ->assertSessionHasNoErrors();
        $parent = $blog->comments()->where('content', "Level {$level}")->sole()->id;
    }

    $this->get("/blogs/{$blog->id}")->assertOk()->assertInertia(fn ($page) => $page
        ->has('blog.comments', 1)
        ->where('blog.comments.0.replies.0.content', 'Level 1')
        ->where('blog.comments.0.replies.0.user.user_handle', $other->user_handle)
        ->missing('blog.comments.0.replies.0.user.email')
        ->where('blog.comments.0.replies.0.replies.0.user.user_handle', $owner->user_handle)
        ->where('blog.comments.0.replies.0.replies.0.replies', []));
});
