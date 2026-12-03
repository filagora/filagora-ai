<?php

declare(strict_types=1);

/*
 * Environment variable names are kept from the application this package was extracted from,
 * so an existing `.env` keeps working.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Gate abilities
    |--------------------------------------------------------------------------
    |
    | Maps each ability this package checks to the entitlement that allows it. Point an
    | ability at a different entitlement to use your own keys.
    |
    */
    'gates' => [
        'filagora.ai.chat' => 'ai_chat.access',
        'filagora.ai.view-usage' => 'filagora.ai.view-usage',
    ],

    /*
    |--------------------------------------------------------------------------
    | Embeddings
    |--------------------------------------------------------------------------
    |
    | Off by default: no cost and no behaviour change until turned on. `cost_per_million_tokens`
    | is USD per million input tokens; a model with no rate here has its cost left empty.
    |
    */
    'embeddings' => [
        'enabled' => env('AI_EMBEDDINGS_ENABLED', false),
        'driver' => env('AI_EMBEDDINGS_DRIVER', 'openai'), // openai|voyage, or a driver the host adds
        'max_batch' => (int) env('AI_EMBEDDINGS_MAX_BATCH', 100), // texts per request; a larger call is split
        'timeout_seconds' => (int) env('AI_EMBEDDINGS_TIMEOUT_SECONDS', 10), // per request
        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'embedding_model' => env('OPENAI_EMBEDDING_MODEL', 'text-embedding-3-small'),
            'dimensions' => env('OPENAI_EMBEDDING_DIMENSIONS', 1536),
        ],
        'voyage' => [
            'api_key' => env('VOYAGE_API_KEY'),
            'embedding_model' => env('VOYAGE_EMBEDDING_MODEL', 'voyage-3-lite'),
            'dimensions' => env('VOYAGE_EMBEDDING_DIMENSIONS', 512),
        ],
        'cost_per_million_tokens' => [
            'openai' => [
                'text-embedding-3-small' => env('AI_COST_OPENAI_TEXT_EMBEDDING_3_SMALL', 0.02),
            ],
            'voyage' => [
                'voyage-3-lite' => env('AI_COST_VOYAGE_VOYAGE_3_LITE', 0.02),
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Usage meter
    |--------------------------------------------------------------------------
    |
    | What a person's page counts as an answer (the `context` of the usage log's rows) and what access
    | makes the meter worth showing before the first answer. The percentage needs an allowance
    | (`chat.allowance_usd`); without one only a count is shown.
    |
    */
    'usage' => [
        'features' => ['ai_chat_reply', 'thread_assist'],
        'access_keys' => ['ai_chat.access', 'operator.ai.thread_assist'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Chat
    |--------------------------------------------------------------------------
    |
    | `enabled` is an operational kill-switch, separate from the entitlement that lets a person
    | use the chat: either one alone turns the feature off. Input and output tokens are priced
    | separately, in USD per million. A model with no price below is costed at the fallback, so
    | its calls still count against a limit instead of costing nothing.
    |
    */
    'chat' => [
        'enabled' => env('AI_CHAT_ENABLED', false),
        'driver' => env('AI_CHAT_DRIVER', 'anthropic'), // anthropic|openai, or a driver the host adds
        'retrieval_top_k' => env('AI_CHAT_RETRIEVAL_TOP_K', 8),
        // The opening of the assistant's system prompt: what it is for and how to cite. Unset, a
        // generic one is used. Rules for particular kinds of excerpt are added by the sources' owners.
        'system_prompt' => null,
        // A stand-in monthly allowance in the usage log's cost unit (USD). Unset, the meter shows a count.
        'allowance_usd' => env('AI_USAGE_ALLOWANCE_USD'),
        // What one person may ask, checked before anything is sent to the provider. A limit of 0 is
        // off. `history_characters` is how much of a conversation is sent with each question (the
        // newest part; the latest message is always sent). With an allowance set above, a person who
        // has spent it is refused until the window resets, unless `enforce_allowance` is false.
        'limits' => [
            'per_hour' => env('AI_CHAT_LIMIT_PER_HOUR', 30),
            'per_day' => env('AI_CHAT_LIMIT_PER_DAY', 100),
            'history_characters' => env('AI_CHAT_HISTORY_CHARACTERS', 24000),
            'enforce_allowance' => true,
        ],
        'anthropic' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            'model' => env('ANTHROPIC_CHAT_MODEL', 'claude-sonnet-5'),
            'max_tokens' => env('ANTHROPIC_CHAT_MAX_TOKENS', 1024),
        ],
        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'model' => env('OPENAI_CHAT_MODEL', 'gpt-5'),
        ],
        'cost_per_million_tokens' => [
            'anthropic' => [
                'claude-sonnet-5' => [
                    'input' => env('AI_CHAT_COST_ANTHROPIC_CLAUDE_SONNET_5_INPUT', 3.00),
                    'output' => env('AI_CHAT_COST_ANTHROPIC_CLAUDE_SONNET_5_OUTPUT', 15.00),
                ],
            ],
            'openai' => [
                'gpt-5' => [
                    'input' => env('AI_CHAT_COST_OPENAI_GPT_5_INPUT', 1.25),
                    'output' => env('AI_CHAT_COST_OPENAI_GPT_5_OUTPUT', 10.00),
                ],
            ],
        ],
        'fallback_cost_per_million_tokens' => [
            'input' => env('AI_CHAT_FALLBACK_COST_INPUT', 15.00),
            'output' => env('AI_CHAT_FALLBACK_COST_OUTPUT', 75.00),
        ],
    ],

];
