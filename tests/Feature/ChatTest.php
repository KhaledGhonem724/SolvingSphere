<?php

use App\Events\ChatChanged;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\Group;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    [$this->ali, $this->mona, $this->sara] = User::factory()->count(3)->create();
    $this->start = function (User $from, User $to) {
        $this->actingAs($from)->post('/chat', ['user_handle' => $to->user_handle])->assertSessionHasNoErrors();

        return Conversation::between($from, $to);
    };
    $this->send = fn (User $from, Conversation $chat, string $text = 'Hi') => $this->actingAs($from)->postJson("/chat/{$chat->id}/messages", ['content' => $text]);
    $this->group = function () {
        $group = Group::create(['name' => 'Team', 'membership' => 'open', 'owner_id' => $this->ali->user_handle]);
        foreach ([[$this->ali, 'admin'], [$this->mona, 'member']] as [$user, $role]) {
            $group->people()->attach($user->user_handle, ['role' => $role, 'status' => 'active']);
        }
        $this->actingAs($this->ali)->post("/groups/{$group->id}/chat")->assertRedirect();

        return [$group, Conversation::firstWhere('group_id', $group->id)];
    };
});

test('two people have one private chat that nobody else can open', function () {
    $chat = ($this->start)($this->ali, $this->mona);
    expect(($this->start)($this->mona, $this->ali)->id)->toBe($chat->id)->and(Conversation::count())->toBe(1);

    // Nothing was written yet, so the other person is not bothered
    $this->get('/chat')->assertInertia(fn ($page) => $page->has('conversations', 0));
    ($this->send)($this->ali, $chat, '**Hi** <script>x</script>')->assertCreated()->assertJsonPath('html', "<p><strong>Hi</strong> &lt;script&gt;x&lt;/script&gt;</p>\n");

    $this->actingAs($this->mona)->get('/chat')->assertInertia(fn ($page) => $page
        ->where('conversations.0.unread', 1)->where('conversations.0.title', $this->ali->name)->where('unreadChats', 1)->where('live', null));
    $this->get("/chat/{$chat->id}")->assertInertia(fn ($page) => $page->has('batch.messages', 1)->where('open.handle', $this->ali->user_handle));
    $this->postJson("/chat/{$chat->id}/read", ['last' => 999999])->assertJson(['unread' => 0]);
    ($this->send)($this->ali, $chat)->assertCreated();
    $this->actingAs($this->mona)->getJson('/chat/unread')->assertJson(['unread' => 1]);
    $this->actingAs($this->ali)->getJson('/chat/unread')->assertJson(['unread' => 0]);

    $this->actingAs($this->sara)->get("/chat/{$chat->id}")->assertNotFound();
    $this->getJson("/chat/{$chat->id}/messages")->assertNotFound();
    $this->postJson("/chat/{$chat->id}/read", ['last' => 1])->assertNotFound();
    ($this->send)($this->sara, $chat)->assertNotFound();
    $this->deleteJson('/chat-messages/'.ChatMessage::first()->id)->assertNotFound();
    $this->post('/chat', ['user_handle' => $this->sara->user_handle])->assertSessionHasErrors('user_handle');
    $this->post('/chat', ['user_handle' => 'nobody-here'])->assertSessionHasErrors('user_handle');
});

test('visitors have no chat', function () {
    $this->get('/chat')->assertRedirect('/login');
    $this->getJson('/chat/unread')->assertUnauthorized();
});

test('older messages come in batches', function () {
    $chat = ($this->start)($this->ali, $this->mona);
    foreach (range(1, 60) as $n) {
        $chat->messages()->create(['user_id' => $this->ali->user_handle, 'content' => "m{$n}"]);
    }
    $batch = $this->getJson("/chat/{$chat->id}/messages")->assertJsonCount(50, 'messages')->assertJson(['more' => true])->json();
    expect($batch['messages'][49]['html'])->toContain('m60');
    $this->getJson("/chat/{$chat->id}/messages?before={$batch['messages'][0]['id']}")->assertJsonCount(10, 'messages')->assertJson(['more' => false]);
});

test('a block stops messages both ways', function () {
    $chat = ($this->start)($this->ali, $this->mona);
    ($this->send)($this->ali, $chat)->assertCreated();
    $this->actingAs($this->mona)->post("/block/{$this->ali->user_handle}")->assertRedirect();
    $this->post("/block/{$this->mona->user_handle}")->assertStatus(422);

    ($this->send)($this->ali, $chat)->assertForbidden();
    ($this->send)($this->mona, $chat)->assertForbidden();
    $this->get("/chat/{$chat->id}")->assertInertia(fn ($page) => $page->where('open.blockedByMe', true)->where('open.canSend', false)->has('blocked', 1)->has('batch.messages', 1));
    // The blocked person is not told who did it
    $this->actingAs($this->ali)->get("/chat/{$chat->id}")->assertInertia(fn ($page) => $page->where('open.blockedByMe', false)->where('open.canSend', false));

    $this->actingAs($this->sara)->post("/block/{$this->ali->user_handle}");
    $this->actingAs($this->ali)->post('/chat', ['user_handle' => $this->sara->user_handle])->assertSessionHasErrors('user_handle');

    $this->actingAs($this->mona)->delete("/block/{$this->ali->user_handle}");
    ($this->send)($this->ali, $chat)->assertCreated();
});

test('the chat of a group is for its members, without the people one blocked', function () {
    [$group, $chat] = ($this->group)();
    $this->actingAs($this->sara)->post("/groups/{$group->id}/chat")->assertForbidden();
    $this->get("/chat/{$chat->id}")->assertNotFound();

    $message = ($this->send)($this->mona, $chat)->assertCreated()->json('id');
    $this->actingAs($this->ali)->getJson('/chat/unread')->assertJson(['unread' => 1]);
    $this->post("/block/{$this->mona->user_handle}");
    $this->getJson('/chat/unread')->assertJson(['unread' => 0]);
    $this->getJson("/chat/{$chat->id}/messages")->assertJsonCount(0, 'messages');

    // An admin removes any message, a member only their own
    $own = ($this->send)($this->ali, $chat)->json('id');
    $this->actingAs($this->mona)->deleteJson("/chat-messages/{$own}")->assertForbidden();
    $this->actingAs($this->ali)->deleteJson("/chat-messages/{$message}")->assertOk()->assertJson(['html' => null]);
    expect(ChatMessage::find($message)->content)->toBe('');

    $group->people()->detach($this->mona->user_handle);
    $this->actingAs($this->mona)->getJson("/chat/{$chat->id}/messages")->assertNotFound();
});

test('a reported message is kept for the staff, and only its readers can report it', function () {
    $chat = ($this->start)($this->ali, $this->mona);
    $id = ($this->send)($this->ali, $chat, 'Bad words')->json('id');
    $report = ['type' => 'ethical', 'reportable_type' => 'message', 'reportable_id' => $id];

    $this->actingAs($this->sara)->post('/reports/create', $report)->assertNotFound();
    $this->actingAs($this->mona)->post('/reports/create', $report)->assertSessionHasNoErrors();
    $this->actingAs($this->ali)->deleteJson("/chat-messages/{$id}")->assertOk();
    $this->getJson("/chat/{$chat->id}/messages")->assertJsonPath('messages.0.html', null);

    expect(App\Helpers\ReportHelper::describe(Report::sole()))
        ->toMatchArray(['url' => null, 'text' => 'Bad words', 'author' => $this->ali->user_handle]);
});

test('sending tells the members on their own channels, without the text', function () {
    config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1']);
    Event::fake([ChatChanged::class]);
    $this->withoutDefer();
    $chat = ($this->start)($this->ali, $this->mona);
    ($this->send)($this->ali, $chat, 'Secret')->assertCreated();

    Event::assertDispatched(ChatChanged::class, fn ($event) => array_map('strval', $event->broadcastOn()) === ["private-user.{$this->ali->user_handle}", "private-user.{$this->mona->user_handle}"]
        && $event->broadcastWith() === ['conversation' => $chat->id]);
    $this->get('/chat')->assertInertia(fn ($page) => $page->where('live.key', 'k')->missing('live.secret'));
});

test('a live server that is off does not stop a message', function () {
    config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1', 'broadcasting.connections.reverb.options.port' => 1]);
    $this->withoutDefer();
    $chat = ($this->start)($this->ali, $this->mona);
    ($this->send)($this->ali, $chat)->assertCreated();
});
