<?php

declare(strict_types=1);

use App\Domain\Localization\Contracts\TranslatorInterface;
use App\Domain\Localization\Enums\Locale;
use App\Domain\Localization\Exceptions\TranslationException;
use App\Domain\Localization\Services\DeepLTranslator;
use App\Domain\Localization\Services\GeminiTranslator;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('resolves GeminiTranslator by default and forwards configured credentials and model', function (): void {
    Http::preventStrayRequests();
    config()->set('services.gemini.key', 'test-gemini-key');
    config()->set('services.gemini.model', 'gemini-custom-model');
    config()->set('services.gemini.timeout', 0);

    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-custom-model:generateContent' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => 'Hello'],
                        ],
                    ],
                ],
            ],
        ], 200),
    ]);

    $translator = app(TranslatorInterface::class);

    expect($translator)->toBeInstanceOf(GeminiTranslator::class);

    $result = $translator->translateText('Halo', Locale::Id, Locale::En);

    expect($result->content)->toBe('Hello')
        ->and($result->model)->toBe('gemini-custom-model');

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-custom-model:generateContent'
            && $request->hasHeader('x-goog-api-key', 'test-gemini-key');
    });
});

it('falls back to default Gemini driver and model when config values are blank', function (): void {
    Http::preventStrayRequests();
    config()->set('services.translation.driver', '   ');
    config()->set('services.gemini.key', 'test-gemini-key');
    config()->set('services.gemini.model', '');

    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => 'Hello'],
                        ],
                    ],
                ],
            ],
        ], 200),
    ]);

    $translator = app(TranslatorInterface::class);

    expect($translator)->toBeInstanceOf(GeminiTranslator::class)
        ->and($translator->translateText('Halo', Locale::Id, Locale::En)->model)->toBe(GeminiTranslator::DEFAULT_MODEL);
});

it('resolves DeepLTranslator when services.translation.driver is deepl and forwards API key', function (): void {
    Http::preventStrayRequests();
    config()->set('services.translation.driver', 'deepl');
    config()->set('services.deepl.key', 'test-deepl-key:fx');
    config()->set('services.deepl.timeout', -10);

    Http::fake([
        'https://api-free.deepl.com/v2/translate' => Http::response([
            'translations' => [
                ['text' => 'Hello'],
            ],
        ], 200),
    ]);

    $translator = app(TranslatorInterface::class);

    expect($translator)->toBeInstanceOf(DeepLTranslator::class)
        ->and($translator->translateText('Halo', Locale::Id, Locale::En)->content)->toBe('Hello');

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://api-free.deepl.com/v2/translate'
            && $request->hasHeader('Authorization', 'DeepL-Auth-Key test-deepl-key:fx');
    });
});

it('throws TranslationException when an unsupported translation driver is configured', function (): void {
    config()->set('services.translation.driver', 'unknown-provider');

    expect(fn (): TranslatorInterface => app(TranslatorInterface::class))
        ->toThrow(TranslationException::class, 'Unsupported translation provider [unknown-provider].');
});
