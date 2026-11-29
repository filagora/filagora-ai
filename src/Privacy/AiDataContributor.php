<?php

declare(strict_types=1);

namespace Filagora\Ai\Privacy;

use Filagora\Ai\Models\AiChatConversation;
use Filagora\Ai\Models\AiChatMessage;
use Filagora\Ai\Models\AiChatUsage;
use Filagora\Core\Contracts\PrivacyContributor;
use Illuminate\Database\Eloquent\Model;

/**
 * A person's AI chat conversations and the record of what they used, for their data export and
 * erasure. Erasure deletes the conversations; the usage rows stay, without the person, so the
 * spending they add up to does not change.
 */
final class AiDataContributor implements PrivacyContributor
{
    public function key(): string
    {
        return 'ai';
    }

    public function export(Model $user): array
    {
        return [
            'conversations' => AiChatConversation::query()
                ->where('user_id', $user->getKey())
                ->with('messages')
                ->orderBy('id')
                ->get()
                ->map(fn (AiChatConversation $conversation): array => [
                    'title' => $conversation->title,
                    'provider' => $conversation->provider,
                    'model' => $conversation->model,
                    'started_at' => $conversation->created_at?->toIso8601String(),
                    'messages' => $conversation->messages->sortBy('id')->map(fn (AiChatMessage $message): array => [
                        'role' => $message->role->value,
                        'content' => $message->content,
                        'sent_at' => $message->created_at?->toIso8601String(),
                    ])->values()->all(),
                ])
                ->all(),
            'usage' => AiChatUsage::query()
                ->where('user_id', $user->getKey())
                ->orderBy('id')
                ->get()
                ->map(fn (AiChatUsage $usage): array => [
                    'provider' => $usage->provider,
                    'model' => $usage->model,
                    'context' => $usage->context,
                    'input_tokens' => $usage->input_tokens,
                    'output_tokens' => $usage->output_tokens,
                    'estimated_cost_usd' => $usage->estimated_cost_usd,
                    'succeeded' => $usage->succeeded,
                    'used_at' => $usage->created_at?->toIso8601String(),
                ])
                ->all(),
        ];
    }

    public function erase(Model $user): void
    {
        $conversations = AiChatConversation::query()->where('user_id', $user->getKey())->pluck('id')->all();

        // A host that adopted existing tables may have none of the foreign keys, so nothing is
        // left to them.
        AiChatUsage::query()->whereIn('conversation_id', $conversations)->update(['conversation_id' => null]);
        AiChatUsage::query()->where('user_id', $user->getKey())->update(['user_id' => null]);
        AiChatMessage::query()->whereIn('conversation_id', $conversations)->delete();
        AiChatConversation::query()->whereKey($conversations)->delete();
    }
}
