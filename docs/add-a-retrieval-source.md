---
title: Add a retrieval source
weight: 30
description: Tell the chat where to look for what grounds an answer, such as your own articles or documentation, and leave out what the person may not see.
doc_type: how-to
---

You end up with a source the chat searches on every question, whose excerpts are cited in the answer.

## Before you start

- [The chat turned on](/docs/packages/ai/turn-on-the-chat/), with embeddings enabled. A message is embedded once and the vector is shared by every source.
- Something to search that stores vectors, such as a search index with a vector field.

## Steps

1. Implement `RetrievalSource`. It returns only what the person asking may see:

   ```php
   use Filagora\Ai\Contracts\RetrievalSource;
   use Filagora\Ai\Retrieval\RetrievalQuery;

   final class ArticleSource implements RetrievalSource
   {
       public function key(): string
       {
           return 'articles';
       }

       public function retrieve(RetrievalQuery $query): array
       {
           $limit = $query->limitFor($this->key(), 5);

           return Article::query()
               ->visibleTo($query->user)
               ->nearest($query->vector, $limit)
               ->get()
               ->map(fn (Article $article) => [
                   'type' => 'article',
                   'id' => $article->id,
                   'title' => $article->title,
                   'url' => route('articles.show', $article),
                   'excerpt' => str($article->body)->limit(800)->toString(),
               ])
               ->all();
       }
   }
   ```

   `visibleTo()` and `nearest()` stand for your own query scopes: the package supplies neither. Each item needs `type`, `id`, `title`, `url` and `excerpt`. Two optional keys help: `label` prefixes the excerpt in the prompt, such as `CODE`, and `note` is a sentence added once to the prompt when any item carries it.

2. Return an empty list when the source cannot answer, for example when it is switched off or its index is not built yet. A source that throws is skipped and logged, so it never takes the others down.

3. Register it in a service provider's `boot` method. A lower priority number puts its results to the model earlier, and a source registered under an existing key replaces it:

   ```php
   use Filagora\Ai\Retrieval\RetrievalSources;

   $this->app->make(RetrievalSources::class)->register(new ArticleSource, priority: 50);
   ```

4. Fill the index with vectors. If your index is a search index of the search package, `VectorBackfill` fills it with care, because each batch costs an embedding call. Its `problemWith()` says why a run could not start, such as a missing index or vectors of the wrong length, before anything is spent:

   ```php
   use Filagora\Ai\Indexing\VectorBackfill;

   $backfill = app(VectorBackfill::class);

   if ($problem = $backfill->problemWith($index, 'article_index')) {
       $this->error($problem);
       return;
   }

   $result = $backfill->run($index, 'article_index');
   ```

   The result says how it stopped and what it cost in tokens, as recorded under the usage context you named.

5. Choose how many items each source returns. `chat.retrieval_top_k` is the default (8). A caller can pass its own through the `limits` option, keyed by source key, and your source reads it with `limitFor()`.

## Check it worked

Ask a question your articles answer. The reply links to one of them, and the answer's saved `retrieved_context` lists the excerpt. Sign in as someone who may not see that article and ask again: it is not offered.

## Related

- [Turn on the member chat](/docs/packages/ai/turn-on-the-chat/)
- [Build a chat page](/docs/packages/ai/build-a-chat-page/)
- [AI package reference](/docs/packages/ai/)
