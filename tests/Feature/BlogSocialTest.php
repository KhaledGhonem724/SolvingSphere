<?php

use App\Enums\VisibilityStatus;
use App\Models\Blog;
use App\Models\User;
use App\Support\Markdown;

beforeEach(function () {
    [$this->author, $this->reader, $this->third] = User::factory()->count(3)->create();
    $this->fields = ['title' => 'Graphs', 'content' => '**Hello**', 'blog_type' => 'question', 'tags' => ['Graph', 'graph']];
    $this->kinds = fn (User $user) => $user->notifications()->pluck('type')->all();
});

test('markdown keeps the formatting and drops everything unsafe', function () {
    $html = Markdown::html("**bold** <script>alert(1)</script>\n[x](javascript:alert(1))\n<img src=x onerror=alert(1)>");
    expect($html)->toContain('<strong>bold</strong>')->not->toContain('<script')->not->toContain('<img')->not->toContain('javascript:');
    expect(Markdown::excerpt("# Title\n\n`a < b` & more"))->toBe('Title a < b & more');

    $this->post('/markdown-preview', ['content' => 'x'])->assertRedirect('/login');
    $this->actingAs($this->reader)->postJson('/markdown-preview', ['content' => '*x*'])->assertJson(['html' => "<p><em>x</em></p>\n"]);
});

test('a draft is seen by its author only, and followers hear about it once it is published', function () {
    $this->actingAs($this->reader)->post("/follow/{$this->author->user_handle}")->assertRedirect();
    $this->actingAs($this->author)->post('/blogs', $this->fields + ['is_draft' => true])->assertSessionHasNoErrors();
    $blog = Blog::sole();
    expect($blog->is_draft)->toBeTrue()->and($blog->tags)->toHaveCount(1)->and(($this->kinds)($this->reader))->toBe([]);
    $this->get("/blogs/{$blog->id}")->assertOk();
    $this->get('/blogs')->assertInertia(fn ($page) => $page->has('blogs.data', 1)->where('blogs.data.0.is_draft', true));

    $this->actingAs($this->reader)->get("/blogs/{$blog->id}")->assertNotFound();
    $this->get('/blogs')->assertInertia(fn ($page) => $page->has('blogs.data', 0));
    $this->get('/search?q=Graphs')->assertDontSee("/blogs/{$blog->id}");
    $this->post("/blogs/{$blog->id}/comments", ['content' => 'x'])->assertNotFound();
    $this->post("/blogs/{$blog->id}/react", ['value' => 1])->assertNotFound();
    $this->post("/blogs/{$blog->id}/bookmark")->assertNotFound();

    $this->actingAs($this->author)->put("/blogs/{$blog->id}", $this->fields)->assertSessionHasNoErrors();
    $this->put("/blogs/{$blog->id}", $this->fields + ['is_draft' => true])->assertSessionHasNoErrors();
    expect($blog->refresh()->is_draft)->toBeFalse()->and(($this->kinds)($this->reader))->toHaveCount(1);
    $this->actingAs($this->reader)->get("/blogs/{$blog->id}")
        ->assertInertia(fn ($page) => $page->where('blog.html', "<p><strong>Hello</strong></p>\n")->where('isFollowing', true)->missing('blog.content'));
});

test('people save blogs and list what they saved or follow', function () {
    $mine = Blog::factory()->create(['owner_id' => $this->author->user_handle, 'status' => VisibilityStatus::Visible]);
    Blog::factory()->create(['owner_id' => $this->third->user_handle, 'status' => VisibilityStatus::Visible]);
    $this->actingAs($this->reader)->post("/blogs/{$mine->id}/bookmark");
    $this->post("/blogs/{$mine->id}/bookmark")->assertRedirect();
    $this->post("/follow/{$this->author->user_handle}");
    $this->post("/follow/{$this->reader->user_handle}")->assertStatus(422);

    foreach (['saved', 'following'] as $list) {
        $this->get("/blogs?{$list}=1")->assertInertia(fn ($page) => $page->has('blogs.data', 1)->where('blogs.data.0.id', $mine->id));
    }

    $this->delete("/blogs/{$mine->id}/bookmark");
    $this->delete("/follow/{$this->author->user_handle}");
    foreach (['saved', 'following'] as $list) {
        $this->get("/blogs?{$list}=1")->assertInertia(fn ($page) => $page->has('blogs.data', 0));
    }
});

test('only the author of a question picks its best answer, one at a time', function () {
    $blog = Blog::factory()->create(['owner_id' => $this->author->user_handle, 'blog_type' => 'question', 'status' => VisibilityStatus::Visible]);
    [$first, $second] = collect([$this->reader, $this->third])->map(fn ($user) => $blog->comments()->create(['content' => 'A', 'commenter_id' => $user->user_handle]))->all();
    $reply = $blog->comments()->create(['content' => 'R', 'commenter_id' => $this->third->user_handle, 'parent_id' => $first->id]);

    $this->actingAs($this->reader)->post("/comments/{$first->id}/accept")->assertForbidden();
    $this->actingAs($this->author)->post("/comments/{$reply->id}/accept")->assertStatus(422);
    $this->post("/comments/{$first->id}/accept")->assertRedirect();
    $this->post("/comments/{$second->id}/accept")->assertRedirect();
    expect($blog->comments()->where('is_accepted', true)->pluck('id')->all())->toBe([$second->id])
        ->and($this->third->notifications()->count())->toBe(1);
    $this->get("/blogs/{$blog->id}")->assertInertia(fn ($page) => $page->where('blog.comments.0.id', $second->id)->has('blog.comments.1.replies', 1));

    $this->post("/comments/{$second->id}/accept");
    expect($blog->comments()->where('is_accepted', true)->count())->toBe(0);

    $blog->update(['blog_type' => 'discussion']);
    $this->post("/comments/{$first->id}/accept")->assertStatus(422);
});
