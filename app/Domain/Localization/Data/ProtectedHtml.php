<?php

declare(strict_types=1);

namespace App\Domain\Localization\Data;

final readonly class ProtectedHtml
{
    /**
     * @param  array<string, array{type: 'html'|'url', value: string}>  $placeholders
     */
    public function __construct(
        public string $html,
        public array $placeholders = [],
    ) {}

    public function count(): int
    {
        return count($this->placeholders);
    }

    public function isEmpty(): bool
    {
        return $this->placeholders === [];
    }
}
