<?php

declare(strict_types=1);

namespace App\Domain\Blog\Data;

final readonly class ProcessedHtml
{
    /**
     * @param  list<array{id: string, text: string, level: int}>  $toc
     */
    public function __construct(
        public string $html,
        public array $toc,
    ) {}
}
