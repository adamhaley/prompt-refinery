<?php

return [
    'max_batch_variants' => (int) env('REFINERY_MAX_BATCH_VARIANTS', 8),

    'renderer' => [
        'node_binary' => env('REFINERY_RENDERER_NODE_BINARY', 'node'),
        'script' => env('REFINERY_RENDERER_SCRIPT', resource_path('js/render/render-html.mjs')),
        'timeout' => (int) env('REFINERY_RENDERER_TIMEOUT', 60),
        'device_scale_factor' => (float) env('REFINERY_RENDERER_DEVICE_SCALE_FACTOR', 1),
    ],
];
