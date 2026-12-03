<?php

declare(strict_types=1);

use App\Domain\Blog\Services\ReadingTimeCalculator;

test('returns zero for null, empty, whitespace, or tag-only html', function (?string $html): void {
    $calculator = new ReadingTimeCalculator;

    expect($calculator->estimate($html))->toBe(0);
})->with([
    'null' => [null],
    'empty string' => [''],
    'whitespace only' => ["   \n\t  "],
    'tags without text' => ['<p><br></p><img src="/storage/1/photo.png" alt="Foto">'],
    'script and style blocks only' => ['<style>body { color: red; }</style><script>console.log("hello world");</script>'],
    'punctuation only' => ['<p>— ... () {} []</p>'],
]);

test('estimates reading time at 200 words per minute with ceiling rounding', function (int $wordCount, int $expectedMinutes): void {
    $calculator = new ReadingTimeCalculator;
    $html = '<p>'.implode(' ', array_fill(0, $wordCount, 'laravel')).'</p>';

    expect($calculator->estimate($html))->toBe($expectedMinutes);
})->with([
    '1 word rounds up to 1 minute' => [1, 1],
    '199 words takes 1 minute' => [199, 1],
    '200 words takes 1 minute' => [200, 1],
    '201 words rounds up to 2 minutes' => [201, 2],
    '400 words takes 2 minutes' => [400, 2],
    '401 words rounds up to 3 minutes' => [401, 3],
]);

test('separates adjacent html tags and decodes html entities without inflating word count', function (): void {
    $calculator = new ReadingTimeCalculator(wordsPerMinute: 10);

    // 10 actual words across adjacent tags with HTML entities (&amp;, &nbsp;).
    $html = '<h2>Pengenalan</h2><p>Satu&nbsp;dua</p><p>tiga &amp; empat</p><ul><li>lima</li><li>enam</li><li>tujuh</li><li>delapan</li><li>sembilan</li></ul>';

    expect($calculator->estimate($html))->toBe(1);

    $elevenWords = $html.'<p>sepuluh</p>';
    expect($calculator->estimate($elevenWords))->toBe(2);
});

test('counts unicode words, hyphenated words, contractions, and code block text consistently', function (): void {
    $calculator = new ReadingTimeCalculator(wordsPerMinute: 10);

    // 10 words: "Kata-kata", "don't", "server-side", "café", "Laravel", "13", "return", "true", "echo", "ok"
    $html = "<p>Kata-kata don't server-side café Laravel 13.</p><pre><code class=\"language-php\">return true;\necho 'ok';</code></pre>";

    expect($calculator->estimate($html))->toBe(1);
});

test('rejects non-positive words per minute values', function (int $invalidWpm): void {
    expect(fn (): ReadingTimeCalculator => new ReadingTimeCalculator($invalidWpm))
        ->toThrow(InvalidArgumentException::class);
})->with([0, -1, -200]);
