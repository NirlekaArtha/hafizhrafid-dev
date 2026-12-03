<?php

declare(strict_types=1);

use App\Domain\Localization\Data\TokenUsage;
use App\Domain\Localization\Data\TranslationResult;
use App\Domain\Localization\Enums\Locale;
use App\Domain\Localization\Exceptions\TranslationException;
use App\Domain\Localization\Services\GeminiTranslator;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

uses(TestCase::class);

it('translates HTML with Gemini, returns token usage DTO, and logs only non-sensitive metadata', function (): void {
    Http::preventStrayRequests();
    Log::spy();

    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => '<p>Hello [[X0]]</p>'],
                        ],
                    ],
                ],
            ],
            'usageMetadata' => [
                'promptTokenCount' => 120,
                'candidatesTokenCount' => 30,
                'totalTokenCount' => 150,
            ],
        ], 200),
    ]);

    $translator = new GeminiTranslator('secret-gemini-key', 'gemini-3.5-flash-lite');
    $result = $translator->translateHtml('<p>Halo [[X0]]</p>', Locale::Id, Locale::En);

    expect($result)->toBeInstanceOf(TranslationResult::class)
        ->and($result->content)->toBe('<p>Hello [[X0]]</p>')
        ->and($result->provider)->toBe('gemini')
        ->and($result->model)->toBe('gemini-3.5-flash-lite')
        ->and($result->usage)->toEqual(new TokenUsage(120, 30, 150));

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent'
            && $request->hasHeader('x-goog-api-key', 'secret-gemini-key')
            && $request['contents'][0]['parts'][0]['text'] === '<p>Halo [[X0]]</p>'
            && str_contains((string) $request['system_instruction']['parts'][0]['text'], 'HTML')
            && $request['generationConfig']['temperature'] === 0.2;
    });

    Log::shouldHaveReceived('info')->once()->withArgs(function (string $message, array $context): bool {
        $serialized = json_encode($context) ?: '';

        return $message === 'Translation completed'
            && $context['provider'] === 'gemini'
            && $context['model'] === 'gemini-3.5-flash-lite'
            && $context['mode'] === 'html'
            && $context['source_locale'] === 'id'
            && $context['target_locale'] === 'en'
            && $context['total_tokens'] === 150
            && ! str_contains($serialized, 'Halo')
            && ! str_contains($serialized, 'secret-gemini-key');
    });
});

it('translates plain text with Gemini without HTML rules', function (): void {
    Http::preventStrayRequests();

    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => 'Building Resilient Queues in Laravel'],
                        ],
                    ],
                ],
            ],
        ], 200),
    ]);

    $translator = new GeminiTranslator('secret-gemini-key');
    $result = $translator->translateText('Membangun Queue Tangguh di Laravel', Locale::Id, Locale::En);

    expect($result->content)->toBe('Building Resilient Queues in Laravel')
        ->and($result->usage)->toBeNull();

    Http::assertSent(function (Request $request): bool {
        return str_contains((string) $request['system_instruction']['parts'][0]['text'], 'plain text')
            && $request['contents'][0]['parts'][0]['text'] === 'Membangun Queue Tangguh di Laravel';
    });
});

it('strips accidental markdown code fences returned by Gemini', function (): void {
    Http::preventStrayRequests();

    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => "```html\n<p>Translated content</p>\n```"],
                        ],
                    ],
                ],
            ],
        ], 200),
    ]);

    $translator = new GeminiTranslator('secret-gemini-key');
    $result = $translator->translateHtml('<p>Konten diterjemahkan</p>', Locale::Id, Locale::En);

    expect($result->content)->toBe('<p>Translated content</p>');
});

it('returns input unchanged without calling Gemini when content is blank or locales match', function (): void {
    Http::preventStrayRequests();
    Http::fake();

    $translator = new GeminiTranslator('secret-gemini-key');

    $blankResult = $translator->translateHtml('   ', Locale::Id, Locale::En);
    $sameLocaleResult = $translator->translateText('Judul Artikel', Locale::Id, Locale::Id);

    expect($blankResult->content)->toBe('   ')
        ->and($sameLocaleResult->content)->toBe('Judul Artikel');

    Http::assertNothingSent();
});

it('throws TranslationException when Gemini API key is missing', function (): void {
    Http::preventStrayRequests();

    $translator = new GeminiTranslator('');

    expect(fn (): TranslationResult => $translator->translateHtml('<p>Halo</p>', Locale::Id, Locale::En))
        ->toThrow(TranslationException::class, 'GEMINI_API_KEY is not configured.');
});

it('throws TranslationException with structured context on Gemini API error', function (): void {
    Http::preventStrayRequests();

    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response([
            'error' => [
                'code' => 429,
                'message' => 'Resource has been exhausted.',
            ],
        ], 429),
    ]);

    $translator = new GeminiTranslator('secret-gemini-key');

    try {
        $translator->translateHtml('<p>Halo</p>', Locale::Id, Locale::En);
        $this->fail('Expected TranslationException to be thrown.');
    } catch (TranslationException $exception) {
        expect($exception->getMessage())->toContain('gemini API error (429)')
            ->and($exception->getMessage())->toContain('Resource has been exhausted.')
            ->and($exception->getMessage())->not->toContain('secret-gemini-key')
            ->and($exception->context())->toBe([
                'provider' => 'gemini',
                'status_code' => 429,
            ]);
    }
});

it('throws TranslationException when Gemini connection fails', function (): void {
    Http::preventStrayRequests();

    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::failedConnection(),
    ]);

    $translator = new GeminiTranslator('secret-gemini-key');

    expect(fn (): TranslationResult => $translator->translateHtml('<p>Halo</p>', Locale::Id, Locale::En))
        ->toThrow(TranslationException::class, 'gemini API connection failed.');
});

it('throws TranslationException when Gemini returns an empty response', function (): void {
    Http::preventStrayRequests();

    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => '   '],
                        ],
                    ],
                ],
            ],
        ], 200),
    ]);

    $translator = new GeminiTranslator('secret-gemini-key');

    expect(fn (): TranslationResult => $translator->translateHtml('<p>Halo</p>', Locale::Id, Locale::En))
        ->toThrow(TranslationException::class, 'gemini API returned an empty translation.');
});

it('concatenates non-thought response parts and ignores thought parts from Gemini', function (): void {
    Http::preventStrayRequests();

    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => 'Internal reasoning that should be skipped.', 'thought' => true],
                            ['text' => '<p>First paragraph.</p>'],
                            ['text' => '<p>Second paragraph.</p>'],
                        ],
                    ],
                ],
            ],
        ], 200),
    ]);

    $translator = new GeminiTranslator('secret-gemini-key');
    $result = $translator->translateHtml('<p>Paragraf pertama.</p><p>Paragraf kedua.</p>', Locale::Id, Locale::En);

    expect($result->content)->toBe('<p>First paragraph.</p><p>Second paragraph.</p>');
});

it('trims API key whitespace and falls back to default model when blank', function (): void {
    Http::preventStrayRequests();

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

    $translator = new GeminiTranslator("  secret-gemini-key \n", '   ', 0, -5);
    $result = $translator->translateText('Halo', Locale::Id, Locale::En);

    expect($result->content)->toBe('Hello')
        ->and($result->model)->toBe(GeminiTranslator::DEFAULT_MODEL);

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent'
            && $request->hasHeader('x-goog-api-key', 'secret-gemini-key');
    });
});
