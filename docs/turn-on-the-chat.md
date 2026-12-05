---
title: Turn on the member chat
weight: 10
description: Choose a chat and embedding provider, switch the chat on, set what each person may ask, and read what it costs.
doc_type: how-to
---

You end up with a chat that is on for the people you allow, limited in what each can ask, and a report of what it spends.

## Before you start

- `filagora/filagora-ai` installed, with its migrations run or `php artisan filagora:adopt` run.
- An API key for Anthropic or OpenAI. Retrieval also needs an embedding key (OpenAI or Voyage).

## Steps

1. Publish the config and set the keys. The file is merged with your copy, so keep only what differs:

   ```bash
   php artisan vendor:publish --tag=filagora-ai-config
   ```

   ```dotenv
   AI_CHAT_ENABLED=true
   AI_CHAT_DRIVER=anthropic
   ANTHROPIC_API_KEY=your-key
   AI_EMBEDDINGS_ENABLED=true
   AI_EMBEDDINGS_DRIVER=openai
   OPENAI_API_KEY=your-key
   ```

   `AI_CHAT_ENABLED` is a kill switch, separate from the entitlement that lets a person use the chat: either one off turns the feature off. Embeddings are off by default, so there is no cost until you turn them on.

2. Let people in. The chat is allowed by the `filagora.ai.chat` ability, which core maps to the entitlement `ai_chat.access`. Give the entitlement to the people or plans you choose. To use your own key, change the mapping under `gates` in the config.

3. Set what one person may ask. These are checked before anything goes to the provider, and a limit of `0` is off:

   ```dotenv
   AI_CHAT_LIMIT_PER_HOUR=30
   AI_CHAT_LIMIT_PER_DAY=100
   AI_CHAT_HISTORY_CHARACTERS=24000
   AI_USAGE_ALLOWANCE_USD=5
   ```

   `AI_CHAT_HISTORY_CHARACTERS` caps how much of a conversation is sent with each question, newest part first, so a long conversation does not cost more with every message. With an allowance set, a person who has spent it is refused until their window resets, unless `chat.limits.enforce_allowance` is `false`.

4. Check the prices. Costs come from `cost_per_million_tokens` in the config. A model with no price there is costed at `fallback_cost_per_million_tokens`, so its calls still count against a limit and are never free. Add a row for the model you use.

5. Add a provider of your own if you need one. Register it in a service provider's `boot` method, under the name you set in `AI_CHAT_DRIVER`:

   ```php
   use Filagora\Ai\Services\ChatProviderManager;

   $this->app->make(ChatProviderManager::class)
       ->extend('my-provider', fn () => new MyChatProvider);
   ```

   `MyChatProvider` implements `ChatProvider`: `providerName()`, `model()` and `streamReply()`, which yields text deltas and returns the token counts for the cost record.

6. Read what it spends:

   ```bash
   php artisan ai:usage-report --days=30 --top=15
   ```

   It is read-only and totals spend by feature and by person. A Filament screen of embedding calls, with their cost, is available with `FilagoraAiPlugin::make()` on your panel, for people who hold `filagora.ai.view-usage`.

## Check it worked

With the entitlement given, `Gate::allows('filagora.ai.chat')` is `true` for that person. After a question, `ai:usage-report` shows a row for `ai_chat_reply`.

## Related

- [Build a chat page](/docs/packages/ai/build-a-chat-page/)
- [Add a retrieval source](/docs/packages/ai/add-a-retrieval-source/)
- [AI package reference](/docs/packages/ai/)
