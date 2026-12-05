---
title: Build a chat page
weight: 20
description: Write the routes and controller that start a conversation, check the limits and stream the reply, using the package's chat engine.
doc_type: how-to
---

You end up with a page where a signed-in person asks a question and the answer streams in as it is written.

## Before you start

- [The chat turned on](/docs/packages/ai/turn-on-the-chat/) and the person allowed in.
- Routes, views and throttles are yours: the package ships the engine, not the pages.

## Steps

1. Check the person may chat, and that they have not reached a limit, before you keep their message. `assertWithinLimits()` throws `ChatLimitReached`, whose `limit` is `hour`, `day` or `allowance` and whose message is fit to show them:

   ```php
   use Filagora\Ai\Exceptions\ChatLimitReached;
   use Filagora\Ai\Services\AiChatService;

   $this->authorize('create', AiChatConversation::class);

   try {
       app(AiChatService::class)->assertWithinLimits($request->user());
   } catch (ChatLimitReached $e) {
       return response()->json(['message' => $e->getMessage()], 429);
   }
   ```

2. Start a conversation on the first message, or load the person's own on later ones. A conversation belongs to whoever started it:

   ```php
   $chat = app(AiChatService::class);

   $conversation = $request->filled('conversation')
       ? tap(AiChatConversation::findOrFail($request->input('conversation')), fn ($c) => $this->authorize('update', $c))
       : $chat->startConversation($request->user(), $request->input('message'));

   $chat->recordUserMessage($conversation, $request->input('message'));
   ```

3. Stream the reply. `streamAssistantReply()` finds what grounds the answer, calls the provider and keeps the finished answer, and `ChatReplyStream` sends it as server-sent events:

   ```php
   use Filagora\Ai\Http\ChatReplyStream;

   return app(ChatReplyStream::class)->response(
       $chat->streamAssistantReply($conversation, $request->user(), $request->input('message')),
       ['conversation' => $conversation->id],
   );
   ```

   Each event is `data: {"delta": "text"}`. If the stream fails it sends `{"error": true}`, and it always ends with `{"done": true}` plus whatever you passed in, here the conversation id.

4. Read the stream in the browser:

   ```js
   const response = await fetch('/chat', { method: 'POST', headers, body });
   const reader = response.body.getReader();
   const decoder = new TextDecoder();
   let buffer = '';

   while (true) {
       const { value, done } = await reader.read();
       if (done) break;
       buffer += decoder.decode(value, { stream: true });

       const events = buffer.split('\n\n');
       buffer = events.pop();

       for (const event of events) {
           const data = JSON.parse(event.replace(/^data: /, ''));
           if (data.delta) answer.textContent += data.delta;
           if (data.error) answer.textContent += ' (the reply failed)';
       }
   }
   ```

5. Say what the assistant is for. Set `chat.system_prompt` in the config to the opening of its instructions, for example what your site is and how to cite. Without it a generic prompt is used. Rules for particular kinds of excerpt are added by the owners of each retrieval source.

6. Throttle the route yourself, for example with `throttle:20,1`. The per-hour and per-day limits count questions, and a route throttle stops a flood before it reaches them.

## Check it worked

Post a message while signed in as an allowed person. The reply arrives in pieces, and `ai_chat_messages` has your question and the finished answer, with the excerpts it used saved on the answer. Past the limit, the same request gets the limit's message and nothing is sent to the provider.

## Related

- [Turn on the member chat](/docs/packages/ai/turn-on-the-chat/)
- [Add a retrieval source](/docs/packages/ai/add-a-retrieval-source/)
- [AI package reference](/docs/packages/ai/)
