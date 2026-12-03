<?php

declare(strict_types=1);

return [
    'chat_limits' => [
        'hour' => 'You have asked a lot of questions in the last hour. Please try again a little later.',
        'day' => 'You have reached the number of questions allowed in a day. Please try again tomorrow.',
        'allowance' => 'You have used your AI allowance for this period. It resets with your next billing period.',
    ],

    'navigation_groups' => [
        'ai' => 'AI',
    ],

    'embedding_usages' => [
        'navigation_label' => 'AI usage',
        'model_label' => 'embedding call',
        'plural_model_label' => 'embedding calls',
        'table' => [
            'total_tokens' => 'Total tokens',
            'estimated_cost' => 'Estimated cost',
            'total_estimated_cost' => 'Total estimated cost',
            'succeeded' => 'Succeeded',
            'failed' => 'Failed',
            'result' => 'Result',
        ],
        'infolist' => [
            'call' => 'Call',
            'usage' => 'Usage',
        ],
    ],
];
