<?php

namespace App\Adapters;

use App\Contracts\AdapterDriverInterface;
use App\Contracts\AdapterExecutionResult;
use App\Enums\AdapterCategory;
use App\Models\Adapter;
use App\Models\PromptVersion;

class MockAdapterDriver implements AdapterDriverInterface
{
    /**
     * Per-million-token prices in USD, plus a flat per-run fee.
     *
     * @var array<string, array{input: float, output: float, flat: float}>
     */
    private const PRICING = [
        'chat' => ['input' => 3.0, 'output' => 15.0, 'flat' => 0.0],
        'coding' => ['input' => 3.0, 'output' => 15.0, 'flat' => 0.0],
        'image' => ['input' => 3.0, 'output' => 15.0, 'flat' => 0.04],
        'video' => ['input' => 0.0, 'output' => 0.0, 'flat' => 0.50],
    ];

    public function __construct(private bool $simulateDelay = true) {}

    public function execute(Adapter $adapter, PromptVersion $version): AdapterExecutionResult
    {
        $start = microtime(true);
        $model = $this->modelName($adapter);

        $renderedRequest = $this->buildRequest($adapter, $version);

        $delayMs = random_int(200, 800);

        if ($this->simulateDelay) {
            usleep($delayMs * 1000);
        }

        $latencyMs = max($delayMs, (int) ((microtime(true) - $start) * 1000));

        $output = $this->generateMockOutput($adapter, $version);
        $inputTokens = str_word_count(implode(' ', array_filter([
            $version->system_prompt,
            $version->user_prompt_template,
            $version->developer_prompt,
        ])));
        $inputTokens = max(1, $inputTokens);
        $outputTokens = max(1, str_word_count($output));

        return AdapterExecutionResult::success(
            normalizedOutput: $output,
            renderedRequest: $renderedRequest,
            rawResponse: [
                'id' => 'mock-'.uniqid(),
                'model' => $model,
                'object' => 'chat.completion',
                'choices' => [
                    [
                        'index' => 0,
                        'message' => ['role' => 'assistant', 'content' => $output],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => [
                    'prompt_tokens' => $inputTokens,
                    'completion_tokens' => $outputTokens,
                    'total_tokens' => $inputTokens + $outputTokens,
                ],
            ],
            latencyMs: $latencyMs,
            tokenUsageInput: $inputTokens,
            tokenUsageOutput: $outputTokens,
            estimatedCost: $this->calculateCost($adapter, $inputTokens, $outputTokens),
            model: $model,
        );
    }

    private function modelName(Adapter $adapter): string
    {
        return $adapter->config['model'] ?? strtolower($adapter->provider).'/mock-model';
    }

    private function calculateCost(Adapter $adapter, int $inputTokens, int $outputTokens): float
    {
        $category = $adapter->category instanceof AdapterCategory ? $adapter->category : AdapterCategory::from($adapter->category);
        $pricing = self::PRICING[$category->value];

        return round(
            $pricing['flat']
            + ($inputTokens * $pricing['input'] / 1_000_000)
            + ($outputTokens * $pricing['output'] / 1_000_000),
            6,
        );
    }

    public function validateConfig(Adapter $adapter): bool
    {
        return true;
    }

    /** @return array<string> */
    public function supportedCapabilities(): array
    {
        return ['system_prompt', 'user_prompt', 'streaming'];
    }

    private function buildRequest(Adapter $adapter, PromptVersion $version): array
    {
        $messages = [];

        if ($version->system_prompt && $adapter->supports_system_prompt) {
            $messages[] = ['role' => 'system', 'content' => $version->system_prompt];
        }

        if ($version->developer_prompt) {
            $messages[] = ['role' => 'system', 'content' => $version->developer_prompt];
        }

        if ($version->user_prompt_template) {
            $messages[] = ['role' => 'user', 'content' => $version->user_prompt_template];
        }

        return [
            'model' => $this->modelName($adapter),
            'messages' => $messages,
            'max_tokens' => 1024,
            'temperature' => 0.7,
        ];
    }

    private function generateMockOutput(Adapter $adapter, PromptVersion $version): string
    {
        $category = $adapter->category instanceof AdapterCategory ? $adapter->category : AdapterCategory::from($adapter->category);

        return match ($category) {
            AdapterCategory::Chat => $this->mockChatResponse($version),
            AdapterCategory::Coding => $this->mockCodingResponse($version),
            AdapterCategory::Image => '[Mock image generated: prompt submitted to '.$adapter->provider.']',
            AdapterCategory::Video => '[Mock video generated: prompt submitted to '.$adapter->provider.']',
        };
    }

    private function mockChatResponse(PromptVersion $version): string
    {
        $title = $version->title ?? 'this prompt';

        return "This is a mock chat response for \"{$title}\". In a real execution, this would be the AI model's reply to your prompt. The system prompt, user prompt template, and developer instructions would all be processed by the provider's API and a real response returned here.";
    }

    private function mockCodingResponse(PromptVersion $version): string
    {
        return "```php\n// Mock coding response for: ".($version->title ?? 'prompt')."\n// In production, the AI model would generate real code here.\nfunction mockGeneratedFunction(): string\n{\n    return 'Hello from mock!';\n}\n```";
    }
}
