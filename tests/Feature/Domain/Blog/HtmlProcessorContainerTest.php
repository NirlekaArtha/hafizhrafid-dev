<?php

declare(strict_types=1);

use App\Domain\Blog\Contracts\CodeHighlighterInterface;
use App\Domain\Blog\Services\HtmlProcessor;
use App\Domain\Blog\Services\PhikiCodeHighlighter;
use Illuminate\Support\Facades\Storage;

test('resolves HtmlProcessor from the Laravel container using app.url and public storage disk', function (): void {
    Storage::fake('public');
    config(['app.url' => 'https://hafizhrafid.dev']);

    // Minimal valid 2x3 PNG (base64-encoded).
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAIAAAADCAIAAAD2iOjMAAAADklEQVR4nGP4z8DAwMAAAA8BAwX34p5/AAAAAElFTkSuQmCC',
        true,
    );

    if ($png === false) {
        throw new RuntimeException('Failed to decode PNG fixture.');
    }

    Storage::disk('public')->put('1/diagram.png', $png);

    $processor = app(HtmlProcessor::class);

    $html = implode("\n", [
        '<img src="/storage/1/diagram.png" alt="Diagram lokal">',
        '<img src="https://hafizhrafid.dev/storage/1/diagram.png" alt="Diagram host internal">',
        '<p><a href="https://hafizhrafid.dev/id/blog">Internal</a></p>',
        '<p><a href="https://laravel.com/docs">Eksternal</a></p>',
        '<pre><code class="language-python">print("hello")</code></pre>',
    ]);

    $result = $processor->process($html);

    expect(app(CodeHighlighterInterface::class))
        ->toBeInstanceOf(PhikiCodeHighlighter::class)
        ->toBe(app(CodeHighlighterInterface::class));

    expect($result->html)
        ->toContain('src="/storage/1/diagram.png" alt="Diagram lokal" loading="lazy" decoding="async" width="2" height="3"')
        ->toContain('src="https://hafizhrafid.dev/storage/1/diagram.png" alt="Diagram host internal" loading="lazy" decoding="async" width="2" height="3"')
        ->toContain('<a href="https://hafizhrafid.dev/id/blog">Internal</a>')
        ->toContain('<a href="https://laravel.com/docs" rel="noopener noreferrer">Eksternal</a>')
        ->toContain('<div class="code-block" data-language="python">')
        ->toContain('code-block__language">python</span>')
        ->toContain('tabindex="0"');
});
