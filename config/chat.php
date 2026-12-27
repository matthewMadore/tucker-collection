<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | The chat's AI step
    |--------------------------------------------------------------------------
    |
    | Questions the FAQ answers never reach the AI. The rest go to this
    | model, with only the store's public information, until this month's
    | spending reaches the budget; after that (or with no ANTHROPIC_API_KEY)
    | the chat offers to send the question to the store instead.
    |
    */

    'model' => env('CHAT_MODEL', 'claude-haiku-5-5'),

    'monthly_budget_dollars' => (float) env('CHAT_MONTHLY_BUDGET', 5),

    /*
    | Dollars per million tokens, for the budget (Claude Haiku 5.5, prompts
    | under 100K tokens). Cache writes and reads are estimated high (1.25x
    | and 0.1x the input price), so the budget errs on the safe side.
    */
    'prices' => [
        'input' => 0.10,
        'output' => 0.50,
        'cache_write' => 0.125,
        'cache_read' => 0.01,
    ],

];
