<?php

declare(strict_types=1);

namespace App\Domain\Blog\Services;

use InvalidArgumentException;

final class ReadingTimeCalculator
{
    public const int DEFAULT_WORDS_PER_MINUTE = 200;

    public function __construct(
        private readonly int $wordsPerMinute = self::DEFAULT_WORDS_PER_MINUTE,
    ) {
        if ($this->wordsPerMinute <= 0) {
            throw new InvalidArgumentException('Words per minute must be a positive integer.');
        }
    }

    public function estimate(?string $html): int
    {
        if ($html === null || trim($html) === '') {
            return 0;
        }

        // Strip non-content script/style blocks, then replace HTML tags with spaces so adjacent elements do not merge words.
        $withoutNonContent = (string) preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $html);
        $withoutTags = (string) preg_replace('/<[^>]+>/', ' ', $withoutNonContent);
        $plainText = html_entity_decode($withoutTags, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $wordCount = (int) preg_match_all(
            '/[\p{L}\p{N}]+(?:[\'\x{2019}-][\p{L}\p{N}]+)*/u',
            $plainText,
        );

        if ($wordCount === 0) {
            return 0;
        }

        return (int) ceil($wordCount / $this->wordsPerMinute);
    }
}
