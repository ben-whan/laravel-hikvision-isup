<?php

$gatewayUrl = rtrim((string) env('CAMERA_GATEWAY_URL', ''), '/');
$base = $gatewayUrl === '' ? null : $gatewayUrl.'/cameras/'.rawurlencode((string) env('CAMERA_GATEWAY_DEVICE', 'front'));

return [
    'devices' => [
        'front' => [
            'origin' => env('CAMERA_ORIGIN'),
            'username' => env('CAMERA_USERNAME'),
            'password' => env('CAMERA_PASSWORD'),
            'rtsp_port' => (int) env('CAMERA_RTSP_PORT', 554),
            'gateway' => [
                'preview' => env('CAMERA_GATEWAY_PREVIEW', $base ? $base.'/{stream}/playback' : null),
                'preview_field' => env('CAMERA_GATEWAY_PREVIEW_FIELD', 'playback_url'),
                'snapshot' => env('CAMERA_GATEWAY_SNAPSHOT', $base ? $base.'/{stream}/frame' : null),
                'talk_open' => env('CAMERA_GATEWAY_TALK_OPEN', $base ? $base.'/{channel}/talk' : null),
                'talk_close' => env('CAMERA_GATEWAY_TALK_CLOSE', $base ? $base.'/{channel}/talk/close' : null),
                'token' => env('CAMERA_GATEWAY_TOKEN'),
            ],
        ],
    ],
];
