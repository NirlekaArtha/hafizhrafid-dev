<?php

declare(strict_types=1);

namespace App\Domain\Blog\Observers;

use App\Domain\Blog\Actions\RecordArticleRevision;
use App\Domain\Blog\Models\Article;
use App\Domain\Blog\Services\ArticleHtmlSanitizer;
use App\Domain\Blog\Services\HtmlProcessor;
use App\Domain\Blog\Services\ReadingTimeCalculator;

final class ArticleObserver
{
    private static bool $recordingRevisions = true;

    public function __construct(
        private readonly ArticleHtmlSanitizer $sanitizer,
        private readonly HtmlProcessor $htmlProcessor,
        private readonly ReadingTimeCalculator $readingTimeCalculator,
        private readonly RecordArticleRevision $recordArticleRevision,
    ) {}

    /**
     * Execute a callback without creating new article revision rows on save.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function withoutRecordingRevisions(callable $callback): mixed
    {
        $previous = self::$recordingRevisions;
        self::$recordingRevisions = false;

        try {
            return $callback();
        } finally {
            self::$recordingRevisions = $previous;
        }
    }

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

    public function created(Article $article): void
    {
        if (! self::$recordingRevisions) {
            return;
        }

        $this->recordArticleRevision->execute($article);
    }

    public function updated(Article $article): void
    {
        if (! self::$recordingRevisions) {
            return;
        }

        if (! $article->wasChanged(['title', 'body_html'])) {
            return;
        }

        $this->recordArticleRevision->execute($article);
    }
}
