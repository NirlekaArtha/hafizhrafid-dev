<?php

declare(strict_types=1);

namespace App\Domain\Blog\Observers;

use App\Domain\Blog\Models\Article;
use App\Domain\Blog\Services\ArticleHtmlSanitizer;
use App\Domain\Blog\Services\HtmlProcessor;
use App\Domain\Blog\Services\ReadingTimeCalculator;

final class ArticleObserver
{
    public function __construct(
        private readonly ArticleHtmlSanitizer $sanitizer,
        private readonly HtmlProcessor $htmlProcessor,
        private readonly ReadingTimeCalculator $readingTimeCalculator,
    ) {}

    public function saving(Article $article): void
    {
        if (! $article->isDirty('body_html')) {
            return;
        }

        if ($article->body_html === null) {
            $article->body_rendered = null;
            $article->toc = [];
            $article->reading_time_min = 0;

            return;
        }

        $sanitizedHtml = $this->sanitizer->sanitize($article->body_html);
        $processed = $this->htmlProcessor->process($sanitizedHtml);

        $article->body_html = $sanitizedHtml;
        $article->body_rendered = $processed->html;
        $article->toc = $processed->toc;
        $article->reading_time_min = $this->readingTimeCalculator->estimate($sanitizedHtml);
    }
}
