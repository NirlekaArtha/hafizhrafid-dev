<?php

declare(strict_types=1);

use App\Domain\Localization\Data\ProtectedHtml;
use App\Domain\Localization\Exceptions\TranslationException;
use App\Domain\Localization\Services\PlaceholderProtector;

it('returns an empty ProtectedHtml for empty or whitespace-only input', function (string $input): void {
    $protector = new PlaceholderProtector;

    $protected = $protector->protect($input);

    expect($protected)->toBeInstanceOf(ProtectedHtml::class)
        ->and($protected->html)->toBe($input)
        ->and($protected->placeholders)->toBe([])
        ->and($protected->count())->toBe(0)
        ->and($protected->isEmpty())->toBeTrue()
        ->and($protector->restore($input, $protected))->toBe($input);
})->with([
    'empty string' => [''],
    'spaces and newlines' => ["   \n\t  "],
]);

it('protects and restores pre blocks, inline code, and html url attributes verbatim', function (): void {
    $protector = new PlaceholderProtector;

    $html = '<h2>Judul Artikel</h2>'
        .'<p>Gunakan <code>Cache::lock()</code> dan lihat <a href="https://example.com/docs?a=1&amp;b=2#top">dokumentasi</a>.</p>'
        .'<pre><code class="language-php">&lt;?php'."\n"
        .'$path = \'C:\\app\\$1\\$0\';'."\n"
        .'echo $path;</code></pre>'
        .'<figure class="image"><img src="https://example.com/img.png?w=800&amp;fit=crop" alt="Diagram arsitektur"><figcaption>Alur antrean</figcaption></figure>'
        .'<figure class="media"><oembed url="https://www.youtube.com/watch?v=dQw4w9WgXcQ&amp;t=10s"></oembed></figure>';

    $protected = $protector->protect($html);

    expect($protected->count())->toBe(5)
        ->and($protected->isEmpty())->toBeFalse()
        ->and($protected->html)
        ->not->toContain('Cache::lock()')
        ->not->toContain('$path =')
        ->not->toContain('https://example.com/docs')
        ->not->toContain('https://example.com/img.png')
        ->not->toContain('https://www.youtube.com/watch')
        ->toContain('<figure class="image">')
        ->toContain('<figcaption>Alur antrean</figcaption>')
        ->toContain('<oembed url="[[X4]]">');

    $translated = str_replace(
        ['Judul Artikel', 'Gunakan', 'dan lihat', 'dokumentasi', 'Diagram arsitektur', 'Alur antrean'],
        ['Article Title', 'Use', 'and see', 'documentation', 'Architecture diagram', 'Queue flow'],
        $protected->html,
    );

    $restored = $protector->restore($translated, $protected);

    expect($restored)
        ->toContain('<h2>Article Title</h2>')
        ->toContain('<code>Cache::lock()</code>')
        ->toContain('<pre><code class="language-php">&lt;?php'."\n".'$path = \'C:\\app\\$1\\$0\';'."\n".'echo $path;</code></pre>')
        ->toContain('href="https://example.com/docs?a=1&amp;b=2#top"')
        ->toContain('src="https://example.com/img.png?w=800&amp;fit=crop"')
        ->toContain('alt="Architecture diagram"')
        ->toContain('<figcaption>Queue flow</figcaption>')
        ->toContain('<oembed url="https://www.youtube.com/watch?v=dQw4w9WgXcQ&amp;t=10s"></oembed>');
});

it('preserves UTF-8 characters and HTML5 elements without corruption', function (): void {
    $protector = new PlaceholderProtector;

    $html = '<p>Pengujian karakter khusus: — “kutipan”, café, 日本語, dan 🚀 dengan <code>str_contains()</code>.</p>';

    $protected = $protector->protect($html);
    $restored = $protector->restore($protected->html, $protected);

    expect($restored)->toBe($html);
});

it('protects bare URLs in text nodes while preserving trailing punctuation and balanced parentheses', function (): void {
    $protector = new PlaceholderProtector;

    $html = '<p>Kunjungi https://hafizhrafid.dev/en/blog?page=2&amp;tag=php, baca (https://en.wikipedia.org/wiki/PHP_(disambiguation)), atau kirim email ke mailto:hello@hafizhrafid.dev.</p>';

    $protected = $protector->protect($html);

    expect($protected->count())->toBe(3)
        ->and($protected->html)
        ->not->toContain('https://hafizhrafid.dev')
        ->not->toContain('wikipedia.org')
        ->not->toContain('mailto:hello@hafizhrafid.dev')
        ->toContain('[[X0]],')
        ->toContain('([[X1]]),')
        ->toContain('[[X2]].');

    $translated = str_replace(
        ['Kunjungi', 'baca', 'atau kirim email ke'],
        ['Visit', 'read', 'or email'],
        $protected->html,
    );

    $restored = $protector->restore($translated, $protected);

    expect($restored)->toBe(
        '<p>Visit https://hafizhrafid.dev/en/blog?page=2&amp;tag=php, read (https://en.wikipedia.org/wiki/PHP_(disambiguation)), or email mailto:hello@hafizhrafid.dev.</p>',
    );
});

it('ignores bare schemes followed only by trailing punctuation', function (): void {
    $protector = new PlaceholderProtector;

    $html = '<p>Gunakan skema https://. atau mailto:. sesuai kebutuhan.</p>';

    $protected = $protector->protect($html);

    expect($protected->isEmpty())->toBeTrue()
        ->and($protected->html)->toBe($html);
});

it('skips empty url attributes and avoids double-protecting nested code elements', function (): void {
    $protector = new PlaceholderProtector;

    $html = '<p><a href="">Tautan kosong</a> dan <code>outer <code>inner</code></code>.</p>'
        .'<pre><code>$url = "https://ignored-inside-pre.test";</code></pre>';

    $protected = $protector->protect($html);

    expect($protected->count())->toBe(2)
        ->and($protected->html)->toContain('href=""')
        ->and($protected->html)->not->toContain('ignored-inside-pre.test');

    expect($protector->restore($protected->html, $protected))->toBe($html);
});

it('avoids placeholder ID collisions when the original HTML already contains literal placeholder-like tokens', function (): void {
    $protector = new PlaceholderProtector;

    $html = '<p>Format token adalah [[X0]] dan [[x1]], jalankan <code>php artisan test</code>.</p>';

    $protected = $protector->protect($html);

    expect($protected->placeholders)->not->toHaveKey('X0')
        ->and($protected->placeholders)->not->toHaveKey('X1')
        ->and($protected->placeholders)->toHaveKey('X2')
        ->and($protected->html)->toContain('[[X0]]')
        ->and($protected->html)->toContain('[[x1]]')
        ->and($protected->html)->toContain('[[X2]]');

    $translated = str_replace('Format token adalah', 'The token format is', $protected->html);
    $restored = $protector->restore($translated, $protected);

    expect($restored)->toBe('<p>The token format is [[X0]] dan [[x1]], jalankan <code>php artisan test</code>.</p>');
});

it('prevents chain replacement when protected content contains a token matching another placeholder', function (): void {
    $protector = new PlaceholderProtector;

    $protected = new ProtectedHtml(
        html: '<p>[[X0]]</p><p>Run [[X1]].</p>',
        placeholders: [
            'X0' => ['type' => 'html', 'value' => '<pre><code>// Example placeholder: [[X1]]</code></pre>'],
            'X1' => ['type' => 'html', 'value' => '<code>composer test</code>'],
        ],
    );

    $restored = $protector->restore($protected->html, $protected);

    expect($restored)->toBe('<p><pre><code>// Example placeholder: [[X1]]</code></pre></p><p>Run <code>composer test</code>.</p>');
});

it('tolerates whitespace, case changes, and percent-encoded brackets from translation providers', function (): void {
    $protector = new PlaceholderProtector;

    $html = '<p>Gunakan <code>Queue::fake()</code> dan <a href="https://example.com/guide">panduan</a>.</p>';

    $protected = $protector->protect($html);

    $providerOutput = str_replace(
        ['[[X0]]', '[[X1]]'],
        ['[[ x0 ]]', '%5B%5Bx1%5D%5D'],
        $protected->html,
    );

    $restored = $protector->restore($providerOutput, $protected);

    expect($restored)
        ->toContain('<code>Queue::fake()</code>')
        ->toContain('href="https://example.com/guide"');
});

it('throws a structured TranslationException when a provider drops or corrupts placeholders', function (): void {
    $protector = new PlaceholderProtector;

    $protected = $protector->protect('<p>Run <code>composer test</code> and visit <a href="https://example.com">docs</a>.</p>');
    $corruptedTranslation = '<p>Jalankan sekarang dan kunjungi <a href="broken">dokumen</a>.</p>';

    try {
        $protector->restore($corruptedTranslation, $protected);
        $this->fail('Expected TranslationException to be thrown.');
    } catch (TranslationException $exception) {
        expect($exception->getMessage())
            ->toContain('Missing or corrupted translation placeholders')
            ->toContain('[[X0]]')
            ->toContain('[[X1]]')
            ->and($exception->context())->toBe([
                'missing_placeholders' => '[[X0]], [[X1]]',
            ]);
    }
});
