<?php

declare(strict_types=1);

namespace Filagora\Ai\Services;

use Filagora\Ai\Enums\AiChatMessageRole;
use Filagora\Ai\Exceptions\ChatLimitReached;
use Filagora\Ai\Models\AiChatMessage;
use Filagora\Ai\Usage\UsageMeterService;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * What one person may ask the chat, checked before anything is sent to a provider: questions in the
 * last hour and the last day (`filagora-ai.chat.limits.per_hour`, `per_day`), and, once an allowance
 * is set (`chat.allowance_usd`), the money spent this window. A limit of 0 is off. Questions are
 * counted where they are kept, not where the cost is logged, so a reply still being generated, or one
 * whose cost could not be logged, counts too.
 */
class ChatLimits
{
    public function __construct(private readonly UsageMeterService $meter) {}

    /**
     * @throws ChatLimitReached
     */
    public function assertWithin(Authenticatable $user): void
    {
        $perHour = (int) config('filagora-ai.chat.limits.per_hour', 0);
        $perDay = (int) config('filagora-ai.chat.limits.per_day', 0);

        if ($perHour > 0 && $this->questionsSince($user, now()->subHour()) >= $perHour) {
            throw new ChatLimitReached('hour');
        }

        if ($perDay > 0 && $this->questionsSince($user, now()->subDay()) >= $perDay) {
            throw new ChatLimitReached('day');
        }

        if ((bool) config('filagora-ai.chat.limits.enforce_allowance', true)) {
            $percent = $this->meter->forUser($user)?->percent;

            if ($percent !== null && $percent >= 100) {
                throw new ChatLimitReached('allowance');
            }
        }
    }

    private function questionsSince(Authenticatable $user, \DateTimeInterface $since): int
    {
        return AiChatMessage::query()
            ->where('role', AiChatMessageRole::USER->value)
            ->where('created_at', '>=', $since)
            ->whereHas('conversation', fn ($query) => $query->where('user_id', $user->getAuthIdentifier()))
            ->count();
    }
}
