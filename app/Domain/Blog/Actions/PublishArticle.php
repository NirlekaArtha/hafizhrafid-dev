<?php

declare(strict_types=1);

namespace App\Domain\Blog\Actions;

use App\Domain\Blog\Enums\ArticleStatus;
use App\Domain\Blog\Models\Article;
use App\Domain\Blog\Services\ImageAltValidator;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class PublishArticle
{
    public function __construct(
        private readonly ImageAltValidator $imageAltValidator,
    ) {}

    /**
     * Publish or schedule an article after enforcing server-side publishing rules.
     *
     * @throws ValidationException
     */
    public function execute(
        Article $article,
        ArticleStatus $status = ArticleStatus::Published,
        ?CarbonInterface $publishedAt = null,
    ): Article {
        if ($status !== ArticleStatus::Published && $status !== ArticleStatus::Scheduled) {
            throw new InvalidArgumentException('PublishArticle only supports published or scheduled status.');
        }

        $this->assertPublishable($article->body_html, $status, $publishedAt);

        $resolvedPublishedAt = $status === ArticleStatus::Published
            ? ($publishedAt ?? $article->published_at ?? now())
            : $publishedAt;

        $article->status = $status;
        $article->published_at = $resolvedPublishedAt !== null
            ? Carbon::instance($resolvedPublishedAt)
            : null;
        $article->save();

        return $article;
    }

    /**
     * Validate server-side requirements before publishing or scheduling an article.
     *
     * @throws ValidationException
     */
    public function assertPublishable(
        ?string $bodyHtml,
        ArticleStatus $status,
        ?CarbonInterface $publishedAt = null,
    ): void {
        if ($status !== ArticleStatus::Published && $status !== ArticleStatus::Scheduled) {
            return;
        }

        $missingAltCount = $this->imageAltValidator->countMissingAlt($bodyHtml);

        if ($missingAltCount > 0) {
            throw ValidationException::withMessages([
                'body_html' => trans_choice(
                    'admin.articles.validation.image_alt_required',
                    $missingAltCount,
                    ['count' => $missingAltCount],
                ),
            ]);
        }

        if ($status === ArticleStatus::Scheduled && ($publishedAt === null || ! $publishedAt->isFuture())) {
            throw ValidationException::withMessages([
                'published_at' => __('admin.articles.validation.published_at_future'),
            ]);
        }
    }
}
