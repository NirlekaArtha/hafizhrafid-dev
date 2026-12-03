<?php

declare(strict_types=1);

namespace App\Domain\Blog\Actions;

use App\Domain\Blog\Models\Article;
use App\Domain\Blog\Models\ArticleRevision;

final class RecordArticleRevision
{
    public const int MAX_REVISIONS = 20;

    /**
     * Record a snapshot of the article's title and sanitized body_html,
     * keeping at most the latest MAX_REVISIONS revisions for the article.
     */
    public function execute(Article $article): ArticleRevision
    {
        $revision = $article->revisions()->create([
            'title' => $article->title,
            'body_html' => $article->body_html ?? '',
            'created_at' => now(),
        ]);

        $this->prune($article);

        return $revision;
    }

    /**
     * Update the most recent revision in place (used after promoting staged images
     * on a newly saved article) or record one if none exists yet.
     */
    public function syncLatest(Article $article): ArticleRevision
    {
        /** @var ArticleRevision|null $latest */
        $latest = $article->revisions()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if ($latest === null) {
            return $this->execute($article);
        }

        $latest->update([
            'title' => $article->title,
            'body_html' => $article->body_html ?? '',
        ]);

        return $latest;
    }

    private function prune(Article $article): void
    {
        $recentIds = ArticleRevision::query()
            ->where('article_id', $article->getKey())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::MAX_REVISIONS + 1)
            ->pluck('id');

        if ($recentIds->count() <= self::MAX_REVISIONS) {
            return;
        }

        ArticleRevision::query()
            ->where('article_id', $article->getKey())
            ->whereNotIn('id', $recentIds->take(self::MAX_REVISIONS))
            ->delete();
    }
}
