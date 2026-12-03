<?php

declare(strict_types=1);

namespace App\Domain\Localization\Services;

use App\Domain\Localization\Contracts\TranslatorInterface;
use App\Domain\Localization\Data\TokenUsage;
use App\Domain\Localization\Data\TranslationResult;
use App\Domain\Localization\Enums\Locale;
use App\Domain\Localization\Exceptions\TranslationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final readonly class GeminiTranslator implements TranslatorInterface
{
    public const string PROVIDER = 'gemini';

    public const string DEFAULT_MODEL = 'gemini-3.5-flash-lite';

    public const int DEFAULT_TIMEOUT = 45;

    public const int DEFAULT_CONNECT_TIMEOUT = 10;

    public function __construct(
        private string $apiKey,
        private string $model = self::DEFAULT_MODEL,
        private int $timeout = self::DEFAULT_TIMEOUT,
        private int $connectTimeout = self::DEFAULT_CONNECT_TIMEOUT,
    ) {}

    public function translateHtml(string $html, Locale $sourceLocale, Locale $targetLocale): TranslationResult
    {
        return $this->translate($html, $sourceLocale, $targetLocale, htmlMode: true);
    }

    public function translateText(string $text, Locale $sourceLocale, Locale $targetLocale): TranslationResult
    {
        return $this->translate($text, $sourceLocale, $targetLocale, htmlMode: false);
    }

    private function translate(string $content, Locale $sourceLocale, Locale $targetLocale, bool $htmlMode): TranslationResult
    {
        $model = trim($this->model);
        if ($model === '') {
            $model = self::DEFAULT_MODEL;
        }

        if (trim($content) === '' || $sourceLocale === $targetLocale) {
            return new TranslationResult(
                content: $content,
                provider: self::PROVIDER,
                model: $model,
            );
        }

        $apiKey = trim($this->apiKey);
        if ($apiKey === '') {
            throw TranslationException::missingApiKey(self::PROVIDER, 'GEMINI_API_KEY');
        }

        $timeout = $this->timeout > 0 ? $this->timeout : self::DEFAULT_TIMEOUT;
        $connectTimeout = $this->connectTimeout > 0 ? $this->connectTimeout : self::DEFAULT_CONNECT_TIMEOUT;

        $endpoint = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
            rawurlencode($model),
        );

        $systemInstruction = $htmlMode
            ? $this->htmlSystemInstruction($sourceLocale, $targetLocale)
            : $this->textSystemInstruction($sourceLocale, $targetLocale);

        try {
            $response = Http::withHeaders([
                'x-goog-api-key' => $apiKey,
            ])
                ->acceptJson()
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->post($endpoint, [
                    'system_instruction' => [
                        'parts' => [['text' => $systemInstruction]],
                    ],
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [['text' => $content]],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.2,
                    ],
                ]);
        } catch (ConnectionException $exception) {
            throw TranslationException::connectionFailed(self::PROVIDER, $exception);
        }

        if ($response->failed()) {
            $errorMessage = $response->json('error.message');

            throw TranslationException::apiError(
                self::PROVIDER,
                $response->status(),
                is_string($errorMessage) ? $errorMessage : null,
            );
        }

        $usage = $this->extractTokenUsage($response->json('usageMetadata'));
        $rawText = $this->extractResponseText($response->json('candidates.0.content.parts'));

        if ($rawText === null) {
            throw TranslationException::emptyResponse(self::PROVIDER);
        }

        $translated = $this->stripMarkdownCodeFence(trim($rawText));
        if ($translated === '') {
            throw TranslationException::emptyResponse(self::PROVIDER);
        }

        Log::info('Translation completed', [
            'provider' => self::PROVIDER,
            'model' => $model,
            'mode' => $htmlMode ? 'html' : 'text',
            'source_locale' => $sourceLocale->value,
            'target_locale' => $targetLocale->value,
            'prompt_tokens' => $usage?->promptTokens,
            'candidate_tokens' => $usage?->candidateTokens,
            'total_tokens' => $usage?->totalTokens,
        ]);

        return new TranslationResult(
            content: $translated,
            provider: self::PROVIDER,
            model: $model,
            usage: $usage,
        );
    }

    private function htmlSystemInstruction(Locale $sourceLocale, Locale $targetLocale): string
    {
        $sourceName = $this->localeDisplayName($sourceLocale);
        $targetName = $this->localeDisplayName($targetLocale);

        return <<<PROMPT
You are a senior software engineer translating a technical engineering blog article from {$sourceName} to {$targetName}.
Rules:
1. Preserve the exact HTML structure and all HTML tags.
2. NEVER translate, modify, split, or remove any placeholder token matching `[[X0]]`, `[[X1]]`, `[[X2]]`, etc. Keep them verbatim in their exact position (including inside `href` or `src` attributes).
3. Keep standard software engineering terms natural for {$targetName} readers (e.g., keep identifiers/API names intact).
4. Output ONLY the translated HTML fragment. Do not wrap in markdown code fences.
PROMPT;
    }

    private function textSystemInstruction(Locale $sourceLocale, Locale $targetLocale): string
    {
        $sourceName = $this->localeDisplayName($sourceLocale);
        $targetName = $this->localeDisplayName($targetLocale);

        return <<<PROMPT
You are a senior software engineer translating plain text from a technical engineering blog from {$sourceName} to {$targetName}.
Rules:
1. Keep standard software engineering terms natural for {$targetName} readers (e.g., keep identifiers/API names intact).
2. Output ONLY the translated plain text without adding HTML tags, quotes, or markdown formatting.
PROMPT;
    }

    private function extractResponseText(mixed $parts): ?string
    {
        if (! is_array($parts)) {
            return null;
        }

        $segments = [];

        foreach ($parts as $part) {
            if (! is_array($part) || ($part['thought'] ?? false) === true) {
                continue;
            }

            if (is_string($part['text'] ?? null)) {
                $segments[] = $part['text'];
            }
        }

        return $segments === [] ? null : implode('', $segments);
    }

    private function extractTokenUsage(mixed $usage): ?TokenUsage
    {
        if (! is_array($usage)) {
            return null;
        }

        return new TokenUsage(
            promptTokens: is_numeric($usage['promptTokenCount'] ?? null) ? (int) $usage['promptTokenCount'] : 0,
            candidateTokens: is_numeric($usage['candidatesTokenCount'] ?? null) ? (int) $usage['candidatesTokenCount'] : 0,
            totalTokens: is_numeric($usage['totalTokenCount'] ?? null) ? (int) $usage['totalTokenCount'] : 0,
        );
    }

    private function stripMarkdownCodeFence(string $text): string
    {
        if (preg_match('/^```(?:[a-zA-Z0-9_-]+)?\R(.*?)\R```$/s', $text, $matches) === 1) {
            return trim($matches[1]);
        }

        return $text;
    }

    private function localeDisplayName(Locale $locale): string
    {
        return match ($locale) {
            Locale::Id => 'Indonesian',
            Locale::En => 'English',
        };
    }
}
