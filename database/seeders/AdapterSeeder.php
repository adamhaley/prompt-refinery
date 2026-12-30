<?php

namespace Database\Seeders;

use App\Models\Adapter;
use Illuminate\Database\Seeder;

class AdapterSeeder extends Seeder
{
    /**
     * The token limit is generous because these models think before answering, and thinking counts
     * towards it.
     *
     * @return list<array<string, mixed>>
     */
    public static function currentClaudeAdapters(): array
    {
        return array_map(fn (array $model): array => [
            'name' => $model[0],
            'slug' => 'anthropic-'.$model[1],
            'driver_class' => \App\Adapters\AnthropicDriver::class,
            'category' => 'chat',
            'provider' => 'Anthropic',
            'config' => ['model' => $model[1], 'max_tokens' => 32000],
            'is_active' => true,
            'supports_streaming' => true,
            'supports_system_prompt' => true,
            'supports_images' => true,
            'supports_code' => true,
        ], [
            ['Claude Fable 5.2', 'claude-fable-5-2'],
            ['Claude Opus 5.6', 'claude-opus-5-6'],
            ['Claude Sonnet 5.6', 'claude-sonnet-5-6'],
            ['Claude Haiku 5.5', 'claude-haiku-5-5'],
        ]);
    }

    public function run(): void
    {
        $adapters = [

            // ─── Anthropic ────────────────────────────────────────────────
            ...self::currentClaudeAdapters(),
            [
                'name' => 'Claude Opus 4.8',
                'slug' => 'anthropic-claude-opus-4-8',
                'driver_class' => \App\Adapters\AnthropicDriver::class,
                'category' => 'chat',
                'provider' => 'Anthropic',
                'config' => ['model' => 'claude-opus-4-8', 'max_tokens' => 32000],
                'supports_streaming' => true,
                'supports_system_prompt' => true,
                'supports_images' => true,
                'supports_code' => true,
            ],
            [
                'name' => 'Claude Sonnet 4.6',
                'slug' => 'anthropic-claude-sonnet-4-6',
                'driver_class' => \App\Adapters\AnthropicDriver::class,
                'category' => 'chat',
                'provider' => 'Anthropic',
                'config' => ['model' => 'claude-sonnet-4-6', 'max_tokens' => 16000],
                'supports_streaming' => true,
                'supports_system_prompt' => true,
                'supports_images' => true,
                'supports_code' => true,
            ],
            [
                'name' => 'Claude Haiku 4.5',
                'slug' => 'anthropic-claude-haiku-4-5',
                'driver_class' => \App\Adapters\AnthropicDriver::class,
                'category' => 'chat',
                'provider' => 'Anthropic',
                'config' => ['model' => 'claude-haiku-4-5-20251001', 'max_tokens' => 8096],
                'supports_streaming' => true,
                'supports_system_prompt' => true,
                'supports_images' => true,
                'supports_code' => true,
            ],

            // ─── OpenAI ───────────────────────────────────────────────────
            [
                'name' => 'GPT-4o',
                'slug' => 'openai-gpt-4o',
                'category' => 'chat',
                'provider' => 'OpenAI',
                'config' => ['model' => 'gpt-4o', 'max_tokens' => 16384],
                'supports_streaming' => true,
                'supports_system_prompt' => true,
                'supports_images' => true,
                'supports_code' => true,
            ],
            [
                'name' => 'GPT-4o Mini',
                'slug' => 'openai-gpt-4o-mini',
                'category' => 'chat',
                'provider' => 'OpenAI',
                'config' => ['model' => 'gpt-4o-mini', 'max_tokens' => 16384],
                'supports_streaming' => true,
                'supports_system_prompt' => true,
                'supports_images' => true,
                'supports_code' => true,
            ],
            [
                'name' => 'o3',
                'slug' => 'openai-o3',
                'category' => 'coding',
                'provider' => 'OpenAI',
                'config' => ['model' => 'o3', 'max_tokens' => 100000],
                'supports_streaming' => true,
                'supports_system_prompt' => true,
                'supports_images' => true,
                'supports_code' => true,
            ],
            [
                'name' => 'o4-mini',
                'slug' => 'openai-o4-mini',
                'category' => 'coding',
                'provider' => 'OpenAI',
                'config' => ['model' => 'o4-mini', 'max_tokens' => 100000],
                'supports_streaming' => true,
                'supports_system_prompt' => true,
                'supports_images' => true,
                'supports_code' => true,
            ],

            // ─── Google ───────────────────────────────────────────────────
            [
                'name' => 'Gemini 2.5 Pro',
                'slug' => 'google-gemini-2-5-pro',
                'category' => 'chat',
                'provider' => 'Google',
                'config' => ['model' => 'gemini-2.5-pro', 'max_tokens' => 65536],
                'supports_streaming' => true,
                'supports_system_prompt' => true,
                'supports_images' => true,
                'supports_video' => true,
                'supports_code' => true,
            ],
            [
                'name' => 'Gemini 2.5 Flash',
                'slug' => 'google-gemini-2-5-flash',
                'category' => 'chat',
                'provider' => 'Google',
                'config' => ['model' => 'gemini-2.5-flash', 'max_tokens' => 65536],
                'supports_streaming' => true,
                'supports_system_prompt' => true,
                'supports_images' => true,
                'supports_video' => true,
                'supports_code' => true,
            ],

            // ─── Kimi (Moonshot AI) ───────────────────────────────────────
            [
                'name' => 'Kimi K2',
                'slug' => 'moonshot-kimi-k2',
                'category' => 'coding',
                'provider' => 'Moonshot AI',
                'config' => ['model' => 'kimi-k2-0711-preview', 'max_tokens' => 131072],
                'supports_streaming' => true,
                'supports_system_prompt' => true,
                'supports_code' => true,
            ],

            // ─── DeepSeek ─────────────────────────────────────────────────
            [
                'name' => 'DeepSeek R1',
                'slug' => 'deepseek-r1',
                'category' => 'coding',
                'provider' => 'DeepSeek',
                'config' => ['model' => 'deepseek-reasoner', 'max_tokens' => 32768],
                'supports_streaming' => true,
                'supports_system_prompt' => true,
                'supports_code' => true,
            ],
            [
                'name' => 'DeepSeek V3',
                'slug' => 'deepseek-v3',
                'category' => 'chat',
                'provider' => 'DeepSeek',
                'config' => ['model' => 'deepseek-chat', 'max_tokens' => 8192],
                'supports_streaming' => true,
                'supports_system_prompt' => true,
                'supports_code' => true,
            ],

            // ─── Mock ─────────────────────────────────────────────────────
            [
                'name' => 'Mock Image Generator',
                'slug' => 'mock-image-generator',
                'category' => 'image',
                'provider' => 'Mock',
                'config' => ['model' => 'mock-image-1'],
                'supports_images' => true,
            ],

        ];

        foreach ($adapters as $adapter) {
            Adapter::updateOrCreate(
                ['slug' => $adapter['slug']],
                array_merge([
                    'is_active' => true,
                    'supports_streaming' => false,
                    'supports_system_prompt' => false,
                    'supports_images' => false,
                    'supports_video' => false,
                    'supports_code' => false,
                ], $adapter)
            );
        }
    }
}
