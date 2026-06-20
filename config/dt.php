<?php

return [
    'local_socket' => [
        'address' => env('DT_LOCAL_SOCKET_ADDRESS', env('DT_SOCKET_ADDRESS', '')),
        'connect_timeout' => (float) env('DT_LOCAL_SOCKET_CONNECT_TIMEOUT', env('DT_SOCKET_CONNECT_TIMEOUT', 5)),
        'read_timeout' => (int) env('DT_LOCAL_SOCKET_READ_TIMEOUT', env('DT_SOCKET_READ_TIMEOUT', 60)),
        'reconnect_delay_ms' => (int) env('DT_LOCAL_SOCKET_RECONNECT_DELAY_MS', env('DT_SOCKET_RECONNECT_DELAY_MS', 1000)),
    ],

    'remote_socket' => [
        'address' => env('DT_REMOTE_SOCKET_ADDRESS', ''),
        'connect_timeout' => (float) env('DT_REMOTE_SOCKET_CONNECT_TIMEOUT', 5),
        'read_timeout' => (int) env('DT_REMOTE_SOCKET_READ_TIMEOUT', 60),
        'reconnect_delay_ms' => (int) env('DT_REMOTE_SOCKET_RECONNECT_DELAY_MS', 1000),
        'idle_poll_delay_ms' => (int) env('DT_REMOTE_SOCKET_IDLE_POLL_DELAY_MS', 300),
    ],

    // Backward-compatible key for legacy usages.
    'socket' => [
        'address' => env('DT_LOCAL_SOCKET_ADDRESS', env('DT_SOCKET_ADDRESS', '')),
        'connect_timeout' => (float) env('DT_SOCKET_CONNECT_TIMEOUT', 5),
        'read_timeout' => (int) env('DT_SOCKET_READ_TIMEOUT', 60),
        'reconnect_delay_ms' => (int) env('DT_SOCKET_RECONNECT_DELAY_MS', 1000),
    ],
];
