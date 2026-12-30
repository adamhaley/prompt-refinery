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
    | USD per million tokens, keyed by model id. Haiku 5.5 costs more for prompts over
    | 100,000 tokens, which this ignores.
    */
    'pricing' => [
        'claude-fable-5-2' => ['input' => 8.0, 'output' => 40.0],
        'claude-opus-5-6' => ['input' => 4.0, 'output' => 20.0],
        'claude-sonnet-5-6' => ['input' => 2.0, 'output' => 10.0],
        'claude-haiku-5-5' => ['input' => 0.1, 'output' => 0.5],
        'claude-opus-4-8' => ['input' => 5.0, 'output' => 25.0],
        'claude-sonnet-4-6' => ['input' => 3.0, 'output' => 15.0],
        'claude-haiku-4-5' => ['input' => 1.0, 'output' => 5.0],
    ],
];
