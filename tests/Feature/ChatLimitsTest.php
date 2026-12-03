<?php

declare(strict_types=1);

use Filagora\Ai\Contracts\ChatProvider;
use Filagora\Ai\Contracts\EmbeddingProvider;
use Filagora\Ai\Enums\AiChatMessageRole;
use Filagora\Ai\Exceptions\ChatLimitReached;
use Filagora\Ai\Models\AiChatConversation;
use Filagora\Ai\Models\AiChatMessage;
use Filagora\Ai\Models\AiChatUsage;
use Filagora\Ai\Retrieval\RetrievalSources;
use Filagora\Ai\Services\AiChatService;
use Filagora\Ai\Tests\Support\FakeChatProvider;
use Filagora\Ai\Tests\Support\FakeEmbeddingProvider;
use Filagora\Ai\Tests\Support\TestUser;

beforeEach(function () {
    config(['filagora-ai.chat.enabled' => true]);
    $this->provider = new FakeChatProvider;
    app()->instance(ChatProvider::class, $this->provider);
    app()->instance(EmbeddingProvider::class, new FakeEmbeddingProvider);
    app()->instance(RetrievalSources::class, new RetrievalSources);
    $this->service = app(AiChatService::class);
    $this->user = TestUser::make('Asker');
});

function limitStream(Generator $replies): void
{
    foreach ($replies as $unused) {
    }
}

/** Ask $count questions in one conversation, each made $minutesAgo minutes ago. */
function asked(TestUser $user, int $count, int $minutesAgo = 1, ?int $conversationId = null): int
{
    $conversation = $conversationId !== null
        ? AiChatConversation::query()->findOrFail($conversationId)
        : app(AiChatService::class)->startConversation($user, 'Hello');

    for ($i = 0; $i < $count; $i++) {
        $message = app(AiChatService::class)->recordUserMessage($conversation, "Question {$i}");
        AiChatMessage::query()->whereKey($message->id)->update(['created_at' => now()->subMinutes($minutesAgo)]);
    }

    return $conversation->id;
}

it('sends only as much of a long conversation as the history budget allows, newest last', function () {
    config(['filagora-ai.chat.limits.history_characters' => 12000]);
    $conversation = $this->service->startConversation($this->user, 'Start');

    for ($i = 1; $i <= 10; $i++) {
        $this->service->recordUserMessage($conversation, "Q{$i} ".str_repeat('x', 4996));
        $conversation->messages()->create(['role' => AiChatMessageRole::ASSISTANT, 'content' => "A{$i} ".str_repeat('y', 4996)]);
    }

    $this->service->recordUserMessage($conversation, 'Latest question');
    limitStream($this->service->streamAssistantReply($conversation, $this->user, 'Latest question'));

    $sent = array_slice($this->provider->calls[0]['messages'], 1);
    $characters = array_sum(array_map(fn (array $m): int => mb_strlen($m['content']), $sent));

    expect($sent)->not->toBeEmpty()
        ->and(count($sent))->toBeLessThan(21)
        ->and($characters)->toBeLessThanOrEqual(12000 + 15)
        ->and(end($sent)['content'])->toBe('Latest question')
        ->and($sent[0]['role'])->toBe('user');
});

it('always sends the latest message, even when it alone is over the budget', function () {
    config(['filagora-ai.chat.limits.history_characters' => 100]);
    $conversation = $this->service->startConversation($this->user, 'Start');
    $this->service->recordUserMessage($conversation, str_repeat('long ', 100));

    limitStream($this->service->streamAssistantReply($conversation, $this->user, 'long'));

    expect(array_slice($this->provider->calls[0]['messages'], 1))->toHaveCount(1);
});

it('sends the whole conversation when it fits the budget, and when the budget is switched off', function () {
    $conversation = $this->service->startConversation($this->user, 'Start');
    $this->service->recordUserMessage($conversation, 'One');
    $conversation->messages()->create(['role' => AiChatMessageRole::ASSISTANT, 'content' => 'Two']);
    $this->service->recordUserMessage($conversation, 'Three');

    limitStream($this->service->streamAssistantReply($conversation, $this->user, 'Three'));

    expect(array_column(array_slice($this->provider->calls[0]['messages'], 1), 'content'))->toBe(['One', 'Two', 'Three']);

    config(['filagora-ai.chat.limits.history_characters' => 0]);
    $this->service->recordUserMessage($conversation, 'Four');
    limitStream($this->service->streamAssistantReply($conversation, $this->user, 'Four'));

    expect(array_column(array_slice($this->provider->calls[1]['messages'], 1), 'content'))->toBe(['One', 'Two', 'Three', 'Hello there.', 'Four']);
});

it('refuses a question over the hourly limit, and says which limit', function () {
    config(['filagora-ai.chat.limits.per_hour' => 3, 'filagora-ai.chat.limits.per_day' => 0]);
    asked($this->user, 3, minutesAgo: 10);

    $refusal = null;

    try {
        $this->service->assertWithinLimits($this->user);
    } catch (ChatLimitReached $limit) {
        $refusal = $limit;
    }

    expect($refusal)->not->toBeNull()
        ->and($refusal->limit)->toBe('hour')
        ->and($refusal->getMessage())->not->toBeEmpty()
        ->and($this->provider->calls)->toBe([]);
});

it('counts only the last hour, only this person, and lets a person under the limit through', function () {
    config(['filagora-ai.chat.limits.per_hour' => 3, 'filagora-ai.chat.limits.per_day' => 0]);
    asked($this->user, 2, minutesAgo: 10);
    asked($this->user, 5, minutesAgo: 90);
    asked(TestUser::make('Someone else'), 9, minutesAgo: 5);

    $this->service->assertWithinLimits($this->user);

    expect(true)->toBeTrue();
});

it('refuses a question over the daily limit', function () {
    config(['filagora-ai.chat.limits.per_hour' => 0, 'filagora-ai.chat.limits.per_day' => 5]);
    $id = asked($this->user, 3, minutesAgo: 600);
    asked($this->user, 2, minutesAgo: 300, conversationId: $id);

    expect(fn () => $this->service->assertWithinLimits($this->user))->toThrow(ChatLimitReached::class)
        ->and(rescue(fn () => $this->service->assertWithinLimits($this->user), fn (ChatLimitReached $e) => $e->limit))->toBe('day');
});

it('does not limit questions when the limits are 0', function () {
    config(['filagora-ai.chat.limits.per_hour' => 0, 'filagora-ai.chat.limits.per_day' => 0]);
    asked($this->user, 60, minutesAgo: 1);

    $this->service->assertWithinLimits($this->user);

    expect(true)->toBeTrue();
});

it('refuses once the monthly allowance is spent, and not before', function () {
    config(['filagora-ai.chat.allowance_usd' => 1.00, 'filagora-ai.chat.limits.per_hour' => 0, 'filagora-ai.chat.limits.per_day' => 0]);
    AiChatUsage::query()->create(['user_id' => $this->user->id, 'provider' => 'fake', 'model' => 'm', 'context' => 'ai_chat_reply', 'estimated_cost_usd' => 0.60, 'cost_basis' => 'tokens', 'succeeded' => true]);

    $this->service->assertWithinLimits($this->user);

    AiChatUsage::query()->create(['user_id' => $this->user->id, 'provider' => 'fake', 'model' => 'm', 'context' => 'ai_chat_reply', 'estimated_cost_usd' => 0.45, 'cost_basis' => 'tokens', 'succeeded' => true]);

    expect(rescue(fn () => $this->service->assertWithinLimits($this->user), fn (ChatLimitReached $e) => $e->limit))->toBe('allowance');
});

it('does not hold a person to an allowance when none is set, or when enforcement is off', function () {
    config(['filagora-ai.chat.limits.per_hour' => 0, 'filagora-ai.chat.limits.per_day' => 0]);
    AiChatUsage::query()->create(['user_id' => $this->user->id, 'provider' => 'fake', 'model' => 'm', 'context' => 'ai_chat_reply', 'estimated_cost_usd' => 50, 'cost_basis' => 'tokens', 'succeeded' => true]);

    $this->service->assertWithinLimits($this->user);

    config(['filagora-ai.chat.allowance_usd' => 1.00, 'filagora-ai.chat.limits.enforce_allowance' => false]);
    $this->service->assertWithinLimits($this->user);

    expect(true)->toBeTrue();
});
