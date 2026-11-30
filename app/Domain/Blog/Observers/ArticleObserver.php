<?php

declare(strict_types=1);

namespace App\Domain\Blog\Observers;

use App\Domain\Blog\Models\Article;
use App\Domain\Blog\Services\ArticleHtmlSanitizer;

final class ArticleObserver
{
    public function __construct(
        private readonly ArticleHtmlSanitizer $sanitizer,
    ) {}

    public function saving(Article $article): void
    {
        if (! $article->isDirty('body_html') || $article->body_html === null) {
            return;
        }

        $article->body_html = $this->sanitizer->sanitize($article->body_html);
    }
}
