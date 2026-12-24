<?php

return [
    'url' => env('CLASSROOM_SOCKET_URL'),
    'secret' => env('CLASSROOM_SOCKET_SECRET'),
    'first_group_only' => env('CLASSROOM_SOCKET_FIRST_GROUP_ONLY', false),
];
