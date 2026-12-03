<?php

declare(strict_types=1);

namespace Filagora\Ai\Exceptions;

use RuntimeException;

/**
 * A person has used up what the chat lets them ask. `limit` says which: `hour`, `day` or
 * `allowance`. The message is fit to show them.
 */
final class ChatLimitReached extends RuntimeException
{
    public function __construct(public readonly string $limit)
    {
        parent::__construct(__("filagora-ai::messages.chat_limits.{$limit}"));
    }
}
