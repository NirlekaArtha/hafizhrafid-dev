<?php

declare(strict_types=1);

namespace App\Domain\Localization\Data;

final readonly class TokenUsage
{
    public function __construct(
        public int $promptTokens,
        public int $candidateTokens,
        public int $totalTokens,
    ) {}
}
