<?php

declare(strict_types=1);

namespace App\Domain\Localization\Data;

final readonly class TranslationResult
{
    public function __construct(
        public string $content,
        public string $provider,
        public ?string $model = null,
        public ?TokenUsage $usage = null,
    ) {}
}
