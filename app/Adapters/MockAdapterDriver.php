<?php

namespace App\Adapters;

use App\Contracts\AdapterDriverInterface;
use App\Contracts\AdapterExecutionResult;
use App\Contracts\AdapterOutputFile;
use App\Enums\AdapterCategory;
use App\Models\Adapter;
use App\Models\PromptVersion;
use App\Services\StyleSpecInjector;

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

    private const PLACEHOLDER_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    public function __construct(private bool $simulateDelay = true, private ?StyleSpecInjector $styleSpecInjector = null) {}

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
            outputFiles: $this->generateOutputFiles($adapter, $version),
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

        $systemPrompt = ($this->styleSpecInjector ?? new StyleSpecInjector)->systemPromptFor($version);

        if ($systemPrompt && $adapter->supports_system_prompt) {
            $messages[] = ['role' => 'system', 'content' => $systemPrompt];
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
            'style_spec_version_id' => $version->style_spec_version_id,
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

    /**
     * @return array<int, AdapterOutputFile>
     */
    private function generateOutputFiles(Adapter $adapter, PromptVersion $version): array
    {
        $category = $adapter->category instanceof AdapterCategory ? $adapter->category : AdapterCategory::from($adapter->category);
        $title = (string) ($version->title ?? 'Untitled prompt');

        return match ($category) {
            AdapterCategory::Image => [
                new AdapterOutputFile('mock-image.png', 'image/png', $this->placeholderPng()),
                new AdapterOutputFile('mock-image.svg', 'image/svg+xml', $this->titleSvg($title)),
            ],
            AdapterCategory::Coding => [
                new AdapterOutputFile('mock-output.svg', 'image/svg+xml', $this->iconSvg()),
                new AdapterOutputFile('index.html', 'text/html', $this->htmlDocument($title, $this->layoutTokens((string) $version->user_prompt_template))),
            ],
            default => [],
        };
    }

    private function placeholderPng(): string
    {
        if (function_exists('imagecreatetruecolor')) {
            $image = imagecreatetruecolor(64, 64);

            if ($image !== false) {
                imagefill($image, 0, 0, (int) imagecolorallocate($image, 79, 70, 229));
                ob_start();
                imagepng($image);
                $png = (string) ob_get_clean();

                if ($png !== '') {
                    return $png;
                }
            }
        }

        return base64_decode(self::PLACEHOLDER_PNG);
    }

    private function titleSvg(string $title): string
    {
        $escaped = htmlspecialchars($title, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<svg xmlns="http://www.w3.org/2000/svg" width="400" height="200" viewBox="0 0 400 200">'
            .'<rect width="400" height="200" fill="#4f46e5"/>'
            .'<text x="200" y="105" font-family="sans-serif" font-size="20" fill="#ffffff" text-anchor="middle">'.$escaped.'</text>'
            .'</svg>';
    }

    private function iconSvg(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64">'
            .'<rect width="64" height="64" rx="12" fill="#0f766e"/>'
            .'<path d="M24 20 12 32l12 12M40 20l12 12-12 12" fill="none" stroke="#ffffff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>'
            .'</svg>';
    }

    /**
     * The fill tokens a layout for this prompt should contain: every token listed
     * under the "Primitive slots:" paragraph, plus {{headline}} when the prompt has it.
     *
     * @return list<string>
     */
    private function layoutTokens(string $userPrompt): array
    {
        $tokens = [];
        $slotsAt = strpos($userPrompt, 'Primitive slots:');

        if ($slotsAt !== false) {
            preg_match_all('/^- (\{\{[a-z][a-z0-9_]*\}\})/m', substr($userPrompt, $slotsAt), $matches);
            $tokens = $matches[1];
        }

        if (str_contains($userPrompt, '{{headline}}')) {
            $tokens[] = '{{headline}}';
        }

        return array_values(array_unique($tokens));
    }

    /**
     * @param  list<string>  $tokens
     */
    private function htmlDocument(string $title, array $tokens = []): string
    {
        $escaped = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $tokenMarkup = implode('', array_map(fn (string $token): string => "<div>{$token}</div>\n", $tokens));

        return "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n<meta charset=\"utf-8\">\n<title>{$escaped}</title>\n</head>\n<body>\n<h1>{$escaped}</h1>\n<p>Mock generated page for this prompt version.</p>\n{$tokenMarkup}</body>\n</html>\n";
    }
}
