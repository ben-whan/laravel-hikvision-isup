<?php

return [
    'devices' => [
        'front' => [
            'origin' => env('CAMERA_ORIGIN'),
            'username' => env('CAMERA_USERNAME'),
            'password' => env('CAMERA_PASSWORD'),
            'rtsp_port' => (int) env('CAMERA_RTSP_PORT', 554),
            'gateway' => [
                'preview' => env('CAMERA_GATEWAY_PREVIEW'),
                'preview_field' => env('CAMERA_GATEWAY_PREVIEW_FIELD', 'playback_url'),
                'snapshot' => env('CAMERA_GATEWAY_SNAPSHOT'),
                'talk_open' => env('CAMERA_GATEWAY_TALK_OPEN'),
                'talk_close' => env('CAMERA_GATEWAY_TALK_CLOSE'),
                'token' => env('CAMERA_GATEWAY_TOKEN'),
            ],
        ],
    ],
];
