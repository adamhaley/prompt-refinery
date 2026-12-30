<?php

return [
    'max_batch_variants' => (int) env('REFINERY_MAX_BATCH_VARIANTS', 8),

    'renderer' => [
        'node_binary' => env('REFINERY_RENDERER_NODE_BINARY', 'node'),
        'script' => env('REFINERY_RENDERER_SCRIPT', resource_path('js/render/render-html.mjs')),
        'timeout' => (int) env('REFINERY_RENDERER_TIMEOUT', 60),
        'device_scale_factor' => (float) env('REFINERY_RENDERER_DEVICE_SCALE_FACTOR', 1),
    ],

    'anthropic' => [
        'timeout' => (int) env('REFINERY_ANTHROPIC_TIMEOUT', 600),
    ],

    /*
    | USD per million tokens, keyed by model id.
    */
    'pricing' => [
        'claude-opus-4-8' => ['input' => 5.0, 'output' => 25.0],
        'claude-sonnet-4-6' => ['input' => 3.0, 'output' => 15.0],
        'claude-haiku-4-5' => ['input' => 1.0, 'output' => 5.0],
    ],
];
