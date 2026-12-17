<?php

return [
    'enabled' => env('ANSWER_AI_ENABLED', false),
    'automatic' => env('ANSWER_AI_AUTOMATIC', false),
    'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
    'token' => env('CLOUDFLARE_WORKERS_AI_TOKEN'),
];
