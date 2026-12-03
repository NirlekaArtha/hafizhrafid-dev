<?php

declare(strict_types=1);

use App\Domain\Localization\Data\TranslationResult;
use App\Domain\Localization\Enums\Locale;
use App\Domain\Localization\Exceptions\TranslationException;
use App\Domain\Localization\Services\DeepLTranslator;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

uses(TestCase::class);

it('sends html tag_handling payload to DeepL free endpoint when key ends with :fx', function (): void {
    Http::preventStrayRequests();
    Log::spy();

    Http::fake([
        'https://api-free.deepl.com/v2/translate' => Http::response([
            'translations' => [
                ['text' => '<p>Hello [[X0]]</p>'],
            ],
        ], 200),
    ]);

    $translator = new DeepLTranslator('fake-key:fx');
    $result = $translator->translateHtml('<p>Halo [[X0]]</p>', Locale::Id, Locale::En);

    expect($result)->toBeInstanceOf(TranslationResult::class)
        ->and($result->content)->toBe('<p>Hello [[X0]]</p>')
        ->and($result->provider)->toBe('deepl')
        ->and($result->model)->toBeNull()
        ->and($result->usage)->toBeNull();

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://api-free.deepl.com/v2/translate'
            && $request->hasHeader('Authorization', 'DeepL-Auth-Key fake-key:fx')
            && $request['source_lang'] === 'ID'
            && $request['target_lang'] === 'EN-US'
            && $request['tag_handling'] === 'html';
    });

    Log::shouldHaveReceived('info')->once()->withArgs(function (string $message, array $context): bool {
        $serialized = json_encode($context) ?: '';

        return $message === 'Translation completed'
            && $context['provider'] === 'deepl'
            && $context['mode'] === 'html'
            && $context['source_locale'] === 'id'
            && $context['target_locale'] === 'en'
            && ! str_contains($serialized, 'Halo')
            && ! str_contains($serialized, 'fake-key:fx');
    });
});

it('uses DeepL pro endpoint and omits tag_handling for plain text translation', function (): void {
    Http::preventStrayRequests();

    Http::fake([
        'https://api.deepl.com/v2/translate' => Http::response([
            'translations' => [
                ['text' => 'Membangun Queue Tangguh di Laravel'],
            ],
        ], 200),
    ]);

    $translator = new DeepLTranslator('pro-api-key');
    $result = $translator->translateText('Building Resilient Queues in Laravel', Locale::En, Locale::Id);

    expect($result->content)->toBe('Membangun Queue Tangguh di Laravel');

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://api.deepl.com/v2/translate'
            && $request['source_lang'] === 'EN'
            && $request['target_lang'] === 'ID'
            && ! array_key_exists('tag_handling', $request->data());
    });
});

it('returns input unchanged without calling DeepL when content is blank or locales match', function (): void {
    Http::preventStrayRequests();
    Http::fake();

    $translator = new DeepLTranslator('fake-key:fx');

    $blankResult = $translator->translateHtml('', Locale::Id, Locale::En);
    $sameLocaleResult = $translator->translateText('Article Title', Locale::En, Locale::En);

    expect($blankResult->content)->toBe('')
        ->and($sameLocaleResult->content)->toBe('Article Title');

    Http::assertNothingSent();
});

it('throws TranslationException when DeepL API key is missing', function (): void {
    Http::preventStrayRequests();

    $translator = new DeepLTranslator('');

    expect(fn (): TranslationResult => $translator->translateHtml('<p>Halo</p>', Locale::Id, Locale::En))
        ->toThrow(TranslationException::class, 'DEEPL_API_KEY is not configured.');
});

it('throws TranslationException with structured context on DeepL API error', function (): void {
    Http::preventStrayRequests();

    Http::fake([
        'https://api-free.deepl.com/v2/translate' => Http::response([
            'message' => 'Quota exceeded',
        ], 456),
    ]);

    $translator = new DeepLTranslator('fake-key:fx');

    try {
        $translator->translateHtml('<p>Halo</p>', Locale::Id, Locale::En);
        $this->fail('Expected TranslationException to be thrown.');
    } catch (TranslationException $exception) {
        expect($exception->getMessage())->toContain('deepl API error (456)')
            ->and($exception->getMessage())->toContain('Quota exceeded')
            ->and($exception->getMessage())->not->toContain('fake-key:fx')
            ->and($exception->context())->toBe([
                'provider' => 'deepl',
                'status_code' => 456,
            ]);
    }
});

it('throws TranslationException when DeepL connection fails', function (): void {
    Http::preventStrayRequests();

    Http::fake([
        'https://api-free.deepl.com/v2/translate' => Http::failedConnection(),
    ]);

    $translator = new DeepLTranslator('fake-key:fx');

    expect(fn (): TranslationResult => $translator->translateHtml('<p>Halo</p>', Locale::Id, Locale::En))
        ->toThrow(TranslationException::class, 'deepl API connection failed.');
});

it('throws TranslationException when DeepL returns an empty translation', function (): void {
    Http::preventStrayRequests();

    Http::fake([
        'https://api-free.deepl.com/v2/translate' => Http::response([
            'translations' => [
                ['text' => ''],
            ],
        ], 200),
    ]);

    $translator = new DeepLTranslator('fake-key:fx');

    expect(fn (): TranslationResult => $translator->translateHtml('<p>Halo</p>', Locale::Id, Locale::En))
        ->toThrow(TranslationException::class, 'deepl API returned an empty translation.');
});

it('trims API key whitespace so free keys with trailing spaces still hit the free endpoint', function (): void {
    Http::preventStrayRequests();

    Http::fake([
        'https://api-free.deepl.com/v2/translate' => Http::response([
            'translations' => [
                ['text' => 'Hello'],
            ],
        ], 200),
    ]);

    $translator = new DeepLTranslator(" fake-key:fx \n", 0, -1);
    $result = $translator->translateText('Halo', Locale::Id, Locale::En);

    expect($result->content)->toBe('Hello');

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://api-free.deepl.com/v2/translate'
            && $request->hasHeader('Authorization', 'DeepL-Auth-Key fake-key:fx');
    });
});
