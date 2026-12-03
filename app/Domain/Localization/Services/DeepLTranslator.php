<?php

declare(strict_types=1);

namespace App\Domain\Localization\Services;

use App\Domain\Localization\Contracts\TranslatorInterface;
use App\Domain\Localization\Data\TranslationResult;
use App\Domain\Localization\Enums\Locale;
use App\Domain\Localization\Exceptions\TranslationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final readonly class DeepLTranslator implements TranslatorInterface
{
    public const string PROVIDER = 'deepl';

    public const int DEFAULT_TIMEOUT = 30;

    public const int DEFAULT_CONNECT_TIMEOUT = 10;

    public function __construct(
        private string $apiKey,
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
        if (trim($content) === '' || $sourceLocale === $targetLocale) {
            return new TranslationResult(
                content: $content,
                provider: self::PROVIDER,
            );
        }

        $apiKey = trim($this->apiKey);
        if ($apiKey === '') {
            throw TranslationException::missingApiKey(self::PROVIDER, 'DEEPL_API_KEY');
        }

        $timeout = $this->timeout > 0 ? $this->timeout : self::DEFAULT_TIMEOUT;
        $connectTimeout = $this->connectTimeout > 0 ? $this->connectTimeout : self::DEFAULT_CONNECT_TIMEOUT;

        $endpoint = str_ends_with($apiKey, ':fx')
            ? 'https://api-free.deepl.com/v2/translate'
            : 'https://api.deepl.com/v2/translate';

        $payload = [
            'text' => [$content],
            'source_lang' => $this->mapSourceLocale($sourceLocale),
            'target_lang' => $this->mapTargetLocale($targetLocale),
        ];

        if ($htmlMode) {
            $payload['tag_handling'] = 'html';
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'DeepL-Auth-Key '.$apiKey,
            ])
                ->acceptJson()
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->post($endpoint, $payload);
        } catch (ConnectionException $exception) {
            throw TranslationException::connectionFailed(self::PROVIDER, $exception);
        }

        if ($response->failed()) {
            $errorMessage = $response->json('message');

            throw TranslationException::apiError(
                self::PROVIDER,
                $response->status(),
                is_string($errorMessage) ? $errorMessage : null,
            );
        }

        $translated = $response->json('translations.0.text');

        if (! is_string($translated) || trim($translated) === '') {
            throw TranslationException::emptyResponse(self::PROVIDER);
        }

        Log::info('Translation completed', [
            'provider' => self::PROVIDER,
            'mode' => $htmlMode ? 'html' : 'text',
            'source_locale' => $sourceLocale->value,
            'target_locale' => $targetLocale->value,
            'character_count' => mb_strlen($content),
        ]);

        return new TranslationResult(
            content: $translated,
            provider: self::PROVIDER,
        );
    }

    private function mapSourceLocale(Locale $locale): string
    {
        return match ($locale) {
            Locale::Id => 'ID',
            Locale::En => 'EN',
        };
    }

    private function mapTargetLocale(Locale $locale): string
    {
        return match ($locale) {
            Locale::Id => 'ID',
            Locale::En => 'EN-US',
        };
    }
}
