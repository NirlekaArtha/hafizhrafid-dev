<?php

declare(strict_types=1);

use App\Domain\Blog\Data\ProcessedHtml;
use App\Domain\Blog\Services\HtmlProcessor;
use App\Domain\Blog\Services\LocalImageDimensionResolver;

test('returns empty html and empty toc for null or whitespace input', function (?string $input): void {
    $processor = new HtmlProcessor(internalHost: 'hafizhrafid.dev');

    $result = $processor->process($input);

    expect($result)->toBeInstanceOf(ProcessedHtml::class)
        ->and($result->html)->toBe('')
        ->and($result->toc)->toBe([]);
})->with([
    'null' => [null],
    'empty string' => [''],
    'whitespace only' => ["   \n\t  "],
]);

test('adds deterministic slug anchors to h2-h4 headings and extracts ordered toc', function (): void {
    $processor = new HtmlProcessor(internalHost: 'hafizhrafid.dev');

    $html = implode("\n", [
        '<h1>Ignored Heading</h1>',
        '<h2>Mengapa Modular Monolith</h2>',
        '<p>Paragraf pembuka.</p>',
        '<h3>Struktur <code>app/Domain</code> &amp; Batasnya</h3>',
        '<h4>Catatan <em>Penting</em></h4>',
        '<h5>Level Lima Diabaikan</h5>',
        '<h2>   </h2>',
    ]);

    $result = $processor->process($html);

    expect($result->toc)->toBe([
        ['id' => 'mengapa-modular-monolith', 'text' => 'Mengapa Modular Monolith', 'level' => 2],
        ['id' => 'struktur-appdomain-batasnya', 'text' => 'Struktur app/Domain & Batasnya', 'level' => 3],
        ['id' => 'catatan-penting', 'text' => 'Catatan Penting', 'level' => 4],
    ]);

    expect($result->html)
        ->toContain('<h2 id="mengapa-modular-monolith">Mengapa Modular Monolith</h2>')
        ->toContain('<h3 id="struktur-appdomain-batasnya">Struktur <code>app/Domain</code> &amp; Batasnya</h3>')
        ->toContain('<h4 id="catatan-penting">Catatan <em>Penting</em></h4>')
        ->toContain('<h1>Ignored Heading</h1>')
        ->toContain('<h5>Level Lima Diabaikan</h5>')
        ->not->toContain('<h1 id=')
        ->not->toContain('<h5 id=');
});

test('deduplicates repeated heading slugs and falls back to section for symbol-only headings', function (): void {
    $processor = new HtmlProcessor(internalHost: 'hafizhrafid.dev');

    $html = implode("\n", [
        '<h2>Setup</h2>',
        '<h2>Setup 2</h2>',
        '<h2>Setup</h2>',
        '<h3>Setup</h3>',
        '<h2>🚀 ✨</h2>',
        '<h3>!!!</h3>',
    ]);

    $result = $processor->process($html);

    expect($result->toc)->toBe([
        ['id' => 'setup', 'text' => 'Setup', 'level' => 2],
        ['id' => 'setup-2', 'text' => 'Setup 2', 'level' => 2],
        ['id' => 'setup-3', 'text' => 'Setup', 'level' => 2],
        ['id' => 'setup-4', 'text' => 'Setup', 'level' => 3],
        ['id' => 'section', 'text' => '🚀 ✨', 'level' => 2],
        ['id' => 'section-2', 'text' => '!!!', 'level' => 3],
    ]);
});

test('adds lazy loading, async decoding, alt fallback, and local image dimensions without touching external images', function (): void {
    $storageRoot = sys_get_temp_dir().'/hafizhrafid-processor-img-'.bin2hex(random_bytes(6));
    mkdir($storageRoot.'/1', 0755, true);

    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAIAAAADCAIAAAD2iOjMAAAADklEQVR4nGP4z8DAwMAAAA8BAwX34p5/AAAAAElFTkSuQmCC',
        true,
    );

    if ($png === false) {
        throw new RuntimeException('Failed to decode PNG fixture.');
    }

    file_put_contents($storageRoot.'/1/diagram.png', $png);

    try {
        $resolver = new LocalImageDimensionResolver(
            publicStorageRoot: $storageRoot,
            internalHost: 'hafizhrafid.dev',
        );
        $processor = new HtmlProcessor(
            imageDimensionResolver: $resolver,
            internalHost: 'hafizhrafid.dev',
        );

        $html = implode("\n", [
            '<figure class="image"><img src="/storage/1/diagram.png" alt="Diagram arsitektur"><figcaption>Alur</figcaption></figure>',
            '<img src="/storage/1/diagram.png" alt="Ukuran eksplisit" width="800" height="450">',
            '<img src="/storage/1/diagram.png" alt="Ukuran parsial" width="800">',
            '<img src="/storage/1/diagram.png" alt="Ukuran tidak valid" width="0" height="abc">',
            '<img src="https://cdn.example.com/chart.webp">',
        ]);

        $result = $processor->process($html);

        expect($result->html)
            ->toContain('src="/storage/1/diagram.png" alt="Diagram arsitektur" loading="lazy" decoding="async" width="2" height="3"')
            ->toContain('src="/storage/1/diagram.png" alt="Ukuran eksplisit" width="800" height="450" loading="lazy" decoding="async"')
            ->toContain('src="/storage/1/diagram.png" alt="Ukuran parsial" width="2" loading="lazy" decoding="async" height="3"')
            ->toContain('src="/storage/1/diagram.png" alt="Ukuran tidak valid" width="2" height="3" loading="lazy" decoding="async"')
            ->toContain('src="https://cdn.example.com/chart.webp" alt="" loading="lazy" decoding="async"');
    } finally {
        @unlink($storageRoot.'/1/diagram.png');
        @rmdir($storageRoot.'/1');
        @rmdir($storageRoot);
    }
});

test('adds rel noopener noreferrer to external links while preserving existing rel tokens and internal links', function (): void {
    $processor = new HtmlProcessor(internalHost: 'hafizhrafid.dev');

    $html = implode("\n", [
        '<p><a href="https://laravel.com/docs">Laravel</a></p>',
        '<p><a href="http://example.org/guide" rel="NOFOLLOW noopener NoFollow">Example</a></p>',
        '<p><a href="//external.dev/tool" rel="noopener">Protocol relative</a></p>',
        '<p><a href="https://hafizhrafid.dev/en/blog">Same host</a></p>',
        '<p><a href="https://HAFIZHRAFID.DEV/id/portfolio" target="_blank">Same host new tab</a></p>',
        '<p><a href="/id/blog/arsitektur">Relative path</a></p>',
        '<p><a href="/id/portfolio" target="_blank">Relative new tab</a></p>',
        '<p><a href="#ringkasan">Hash link</a></p>',
        '<p><a href="mailto:hi@hafizhrafid.dev">Email</a></p>',
    ]);

    $result = $processor->process($html);

    expect($result->html)
        ->toContain('<a href="https://laravel.com/docs" rel="noopener noreferrer">Laravel</a>')
        ->toContain('<a href="http://example.org/guide" rel="nofollow noopener noreferrer">Example</a>')
        ->toContain('<a href="//external.dev/tool" rel="noopener noreferrer">Protocol relative</a>')
        ->toContain('<a href="https://hafizhrafid.dev/en/blog">Same host</a>')
        ->toContain('<a href="https://HAFIZHRAFID.DEV/id/portfolio" target="_blank" rel="noopener">Same host new tab</a>')
        ->toContain('<a href="/id/blog/arsitektur">Relative path</a>')
        ->toContain('<a href="/id/portfolio" target="_blank" rel="noopener">Relative new tab</a>')
        ->toContain('<a href="#ringkasan">Hash link</a>')
        ->toContain('<a href="mailto:hi@hafizhrafid.dev">Email</a>');
});

test('processing is idempotent when run repeatedly on already processed html', function (): void {
    $processor = new HtmlProcessor(internalHost: 'hafizhrafid.dev');

    $html = implode("\n", [
        '<h2>Ringkasan</h2>',
        '<p>Baca <a href="https://laravel.com" rel="nofollow">dokumentasi</a>.</p>',
        '<figure class="image"><img src="https://cdn.example.com/a.webp" alt="Contoh"></figure>',
        '<pre><code class="language-php">&lt;?php echo "ok";</code></pre>',
    ]);

    $firstPass = $processor->process($html);
    $secondPass = $processor->process($firstPass->html);

    expect($secondPass->html)->toBe($firstPass->html)
        ->and($secondPass->toc)->toBe($firstPass->toc);
});

test('wraps and highlights code blocks using the language class', function (): void {
    $processor = new HtmlProcessor(internalHost: 'hafizhrafid.dev');

    $html = $processor->process('<h2>Kode</h2><pre><code class="language-php">echo "hi";</code></pre>')->html;

    expect($html)
        ->toContain('<div class="code-block" data-language="php">')
        ->toContain('code-block__language">php</span>')
        ->toContain('class="phiki')
        ->toContain('tabindex="0"')
        ->toContain('--phiki-dark-color')
        ->toContain('id="kode"');
});

test('keeps plaintext header label for plaintext code blocks', function (): void {
    $processor = new HtmlProcessor(internalHost: 'hafizhrafid.dev');

    $html = $processor->process('<pre><code class="language-plaintext">hello world</code></pre>')->html;

    expect($html)
        ->toContain('<div class="code-block" data-language="plaintext">')
        ->toContain('code-block__language">plaintext</span>')
        ->toContain('tabindex="0"')
        ->toContain('hello world');
});

test('escapes html payloads in code blocks for unknown and known languages', function (?string $class): void {
    $processor = new HtmlProcessor(internalHost: 'hafizhrafid.dev');
    $attribute = $class === null ? '' : ' class="'.$class.'"';

    $html = $processor->process('<pre><code'.$attribute.'>&lt;script&gt;alert(1)&lt;/script&gt;</code></pre>')->html;

    expect($html)
        ->toContain('<div class="code-block"')
        ->toContain('tabindex="0"')
        ->not->toContain('<script>');
})->with([
    'no class' => [null],
    'unknown language' => ['language-nope'],
    'known html' => ['language-html'],
    'known php' => ['language-php'],
]);

test('highlights every code block independently', function (): void {
    $processor = new HtmlProcessor(internalHost: 'hafizhrafid.dev');

    $html = $processor->process(
        '<pre><code class="language-js">let a = 1;</code></pre><p>x</p><pre><code class="language-bash">ls -la</code></pre>',
    )->html;

    expect(substr_count($html, 'class="code-block"'))->toBe(2)
        ->and($html)->toContain('data-language="js"')
        ->toContain('data-language="bash"')
        ->toContain('<p>x</p>');
});
