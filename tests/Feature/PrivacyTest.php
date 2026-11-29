<?php

declare(strict_types=1);

use Filagora\Ai\Models\AiChatConversation;
use Filagora\Ai\Models\AiChatMessage;
use Filagora\Ai\Models\AiChatUsage;
use Filagora\Ai\Tests\Support\TestUser;
use Filagora\Core\Privacy\PrivacyContributorRegistry;

function aiPrivacy(): object
{
    $contributors = app(PrivacyContributorRegistry::class)->all();

    expect($contributors)->toHaveKey('ai');

    return $contributors['ai'];
}

function chatOf(TestUser $user, string $question): AiChatConversation
{
    $conversation = AiChatConversation::create(['user_id' => $user->id, 'title' => "About {$question}"]);
    AiChatMessage::create(['conversation_id' => $conversation->id, 'role' => 'user', 'content' => $question]);
    AiChatMessage::create(['conversation_id' => $conversation->id, 'role' => 'assistant', 'content' => "An answer on {$question}"]);
    AiChatUsage::create(['conversation_id' => $conversation->id, 'user_id' => $user->id, 'provider' => 'fake', 'model' => 'm', 'context' => 'ai_chat_reply', 'input_tokens' => 10, 'output_tokens' => 20, 'estimated_cost_usd' => 0.5, 'cost_basis' => 'estimated', 'succeeded' => true]);

    return $conversation;
}

it('exports a person\'s conversations and usage, and nobody else\'s', function () {
    $user = TestUser::make('Member');
    chatOf($user, 'shipping');
    chatOf(TestUser::make('Other'), 'taxes');

    $export = aiPrivacy()->export($user);

    expect($export['conversations'])->toHaveCount(1)
        ->and($export['conversations'][0]['title'])->toBe('About shipping')
        ->and(array_column($export['conversations'][0]['messages'], 'content'))->toBe(['shipping', 'An answer on shipping'])
        ->and(array_column($export['conversations'][0]['messages'], 'role'))->toBe(['user', 'assistant'])
        ->and($export['usage'])->toHaveCount(1)
        ->and($export['usage'][0])->toMatchArray(['model' => 'm', 'input_tokens' => 10, 'output_tokens' => 20])
        ->and(json_encode($export))->not->toContain('taxes');
});

it('erases conversations and unlinks the usage record from the person', function () {
    $user = TestUser::make('Member');
    chatOf($user, 'shipping');
    $other = TestUser::make('Other');
    $kept = chatOf($other, 'taxes');

    aiPrivacy()->erase($user);

    expect(AiChatConversation::query()->pluck('id')->all())->toBe([$kept->id])
        ->and(AiChatMessage::query()->pluck('conversation_id')->unique()->values()->all())->toBe([$kept->id])
        // What was spent stays in the accounts, without the person or the conversation.
        ->and(AiChatUsage::query()->count())->toBe(2)
        ->and(AiChatUsage::query()->whereNull('user_id')->whereNull('conversation_id')->count())->toBe(1)
        ->and(AiChatUsage::query()->where('user_id', $other->id)->count())->toBe(1)
        ->and((float) AiChatUsage::query()->sum('estimated_cost_usd'))->toBe(1.0);
});

it('has nothing to say about a person who never chatted', function () {
    $user = TestUser::make('Quiet');

    aiPrivacy()->erase($user);

    expect(aiPrivacy()->export($user))->toBe(['conversations' => [], 'usage' => []]);
});
