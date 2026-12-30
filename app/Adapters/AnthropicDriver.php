<?php

namespace App\Adapters;

use App\Contracts\AdapterDriverInterface;
use App\Contracts\AdapterExecutionResult;
use App\Contracts\AdapterOutputFile;
use App\Models\Adapter;
use App\Models\PromptVersion;
use App\Services\StyleSpecInjector;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class AnthropicDriver implements AdapterDriverInterface
{
    private const ENDPOINT = 'https://api.anthropic.com/v1/messages';

    private const API_VERSION = '2023-06-01';

    private const IMAGE_MIME_TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    public function execute(Adapter $adapter, PromptVersion $version): AdapterExecutionResult
    {
        $model = $adapter->config['model'] ?? null;
        $apiKey = config('services.anthropic.key');

        if (! is_string($apiKey) || $apiKey === '') {
            return AdapterExecutionResult::failure('ANTHROPIC_API_KEY is not configured.', model: $model);
        }

        $request = $this->buildRequest($adapter, $version);
        $start = microtime(true);

        try {
            $response = Http::withHeaders([
                'x-api-key' => $apiKey,
                'anthropic-version' => self::API_VERSION,
            ])->timeout((int) config('refinery.anthropic.timeout', 600))->acceptJson()->asJson()->post(self::ENDPOINT, $request);
        } catch (ConnectionException $e) {
            return AdapterExecutionResult::failure($e->getMessage(), $request, $this->elapsedMs($start), $model);
        }

        $latencyMs = $this->elapsedMs($start);

        if ($response->failed()) {
            $message = $response->json('error.message') ?? 'Anthropic API request failed with status '.$response->status().'.';

            return AdapterExecutionResult::failure($message, $request, $latencyMs, $model);
        }

        $raw = $response->json() ?? [];
        $output = collect($raw['content'] ?? [])
            ->where('type', 'text')
            ->pluck('text')
            ->implode('');

        $inputTokens = $raw['usage']['input_tokens'] ?? null;
        $outputTokens = $raw['usage']['output_tokens'] ?? null;
        $resolvedModel = $raw['model'] ?? $model;

        return AdapterExecutionResult::success(
            normalizedOutput: $output,
            renderedRequest: $request,
            rawResponse: $raw,
            latencyMs: $latencyMs,
            tokenUsageInput: $inputTokens,
            tokenUsageOutput: $outputTokens,
            estimatedCost: $this->estimateCost($model, $inputTokens ?? 0, $outputTokens ?? 0),
            model: $resolvedModel,
            outputFiles: $this->extractFiles($output),
        );
    }

    public function validateConfig(Adapter $adapter): bool
    {
        return filled($adapter->config['model'] ?? null);
    }

    /** @return array<string> */
    public function supportedCapabilities(): array
    {
        return ['system_prompt', 'user_prompt', 'images'];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRequest(Adapter $adapter, PromptVersion $version): array
    {
        $injector = app(StyleSpecInjector::class);

        $system = collect([$injector->systemPromptFor($version), $version->developer_prompt])
            ->filter(fn ($text) => is_string($text) && $text !== '')
            ->implode("\n\n");

        $content = [];

        if ($adapter->supports_images) {
            foreach ($injector->referenceImagesFor($version) as $image) {
                if (! in_array($image->mime_type, self::IMAGE_MIME_TYPES, true)) {
                    continue;
                }

                $content[] = [
                    'type' => 'image',
                    'source' => [
                        'type' => 'base64',
                        'media_type' => $image->mime_type,
                        'data' => base64_encode($image->contents()),
                    ],
                ];
            }
        }

        $content[] = ['type' => 'text', 'text' => (string) $version->user_prompt_template];

        $request = [
            'model' => $adapter->config['model'] ?? null,
            'max_tokens' => (int) ($adapter->config['max_tokens'] ?? 4096),
        ];

        if ($system !== '') {
            $request['system'] = $system;
        }

        $request['messages'] = [['role' => 'user', 'content' => $content]];

        return $request;
    }

    private function estimateCost(?string $model, int $inputTokens, int $outputTokens): float
    {
        $pricing = $this->pricingFor($model);

        if ($pricing === null) {
            return 0.0;
        }

        return round(
            ($inputTokens * ($pricing['input'] ?? 0) / 1_000_000)
            + ($outputTokens * ($pricing['output'] ?? 0) / 1_000_000),
            6,
        );
    }

    /**
     * @return array{input?: float, output?: float}|null
     */
    private function pricingFor(?string $model): ?array
    {
        if (! is_string($model) || $model === '') {
            return null;
        }

        $table = config('refinery.pricing', []);

        if (isset($table[$model])) {
            return $table[$model];
        }

        $match = collect(array_keys($table))
            ->filter(fn (string $key) => str_starts_with($model, $key.'-'))
            ->sortByDesc(fn (string $key) => strlen($key))
            ->first();

        return $match === null ? null : $table[$match];
    }

    /**
     * @return list<AdapterOutputFile>
     */
    private function extractFiles(string $output): array
    {
        $files = [];
        $trimmed = trim($output);

        if (preg_match('/```html[^\n]*\n(.*?)```/is', $output, $match)) {
            $files[] = new AdapterOutputFile('index.html', 'text/html', trim($match[1]));
        } elseif (preg_match('/^<(!DOCTYPE|html)/i', $trimmed)) {
            $files[] = new AdapterOutputFile('index.html', 'text/html', $trimmed);
        }

        if (preg_match('/```svg[^\n]*\n(.*?)```/is', $output, $match)) {
            $files[] = new AdapterOutputFile('output.svg', 'image/svg+xml', trim($match[1]));
        } elseif (preg_match('/<svg\b.*?<\/svg>/is', $output, $match)) {
            $files[] = new AdapterOutputFile('output.svg', 'image/svg+xml', $match[0]);
        }

        return $files;
    }

    private function elapsedMs(float $start): int
    {
        return max(1, (int) ((microtime(true) - $start) * 1000));
    }
}
