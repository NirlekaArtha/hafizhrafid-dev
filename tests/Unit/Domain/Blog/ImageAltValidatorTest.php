<?php

declare(strict_types=1);

use App\Domain\Blog\Services\ImageAltValidator;

test('returns zero when html is empty or contains no images', function (): void {
    $validator = new ImageAltValidator;

    expect($validator->countMissingAlt(null))->toBe(0)
        ->and($validator->countMissingAlt(''))
        ->toBe(0)
        ->and($validator->countMissingAlt('   '))
        ->toBe(0)
        ->and($validator->countMissingAlt('<h2>Judul</h2><p>Tanpa gambar sama sekali.</p>'))
        ->toBe(0)
        ->and($validator->hasMissingAlt('<p>Hanya teks.</p>'))
        ->toBeFalse();
});

test('passes when every image has a non-empty alt attribute', function (): void {
    $validator = new ImageAltValidator;
    $html = '<p>Pengantar</p><figure class="image"><img src="/storage/1/arch.webp" alt="Diagram arsitektur sistem"><figcaption>Arsitektur</figcaption></figure><img src="/storage/2/chart.png" alt="Grafik performa">';

    expect($validator->countMissingAlt($html))->toBe(0)
        ->and($validator->hasMissingAlt($html))->toBeFalse();
});

test('counts images missing alt, with empty alt, or with whitespace-only alt', function (): void {
    $validator = new ImageAltValidator;
    $html = implode('', [
        '<img src="/storage/1/ok.png" alt="Valid">',
        '<img src="/storage/2/no-attr.png">',
        '<img src="/storage/3/empty.png" alt="">',
        '<img src="/storage/4/spaces.png" alt="   ">',
        "<img src=\"/storage/5/nbsp.png\" alt=\"\u{00A0}\">",
    ]);

    expect($validator->countMissingAlt($html))->toBe(4)
        ->and($validator->hasMissingAlt($html))->toBeTrue();
});

test('ignores escaped img tags inside code blocks', function (): void {
    $validator = new ImageAltValidator;
    $html = '<pre><code class="language-html">&lt;img src="example.png"&gt;</code></pre><p>Contoh <code>&lt;img src="x.jpg" alt=""&gt;</code> di dalam teks.</p>';

    expect($validator->countMissingAlt($html))->toBe(0)
        ->and($validator->hasMissingAlt($html))->toBeFalse();
});
