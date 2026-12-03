<?php

declare(strict_types=1);

namespace App\Domain\Blog\Actions;

use App\Domain\Blog\Models\Article;
use App\Domain\Blog\Observers\ArticleObserver;
use App\Models\User;
use DOMDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class AttachStagedContentImages
{
    private const string SAFE_UUID_FILENAME_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(?:jpg|jpeg|png|webp|gif)$/i';

    public function __construct(
        private readonly RecordArticleRevision $recordArticleRevision,
    ) {}

    /**
     * Promote temporary editor images uploaded during article creation into the
     * article's `content_images` Media Library collection and rewrite their `src` URLs.
     */
    public function execute(Article $article, User $actor): Article
    {
        $bodyHtml = $article->body_html;

        if ($bodyHtml === null || trim($bodyHtml) === '') {
            return $article;
        }

        $directory = UploadArticleContentImage::stagingDirectoryForUser($actor);
        $prefixes = $this->stagingUrlPrefixes($directory);
        $disk = Storage::disk('public');

        $replacements = [];
        $stagedPathsToDelete = [];

        foreach ($this->extractImageSources($bodyHtml) as $src) {
            $filename = $this->extractStagedFilename($src, $prefixes);

            if ($filename === null || isset($replacements[$src])) {
                continue;
            }

            $relativePath = $directory.'/'.$filename;

            if (! $disk->exists($relativePath)) {
                continue;
            }

            $media = $article
                ->addMediaFromDisk($relativePath, 'public')
                ->usingFileName($filename)
                ->toMediaCollection('content_images', 'public');

            $stagedPathsToDelete[] = $relativePath;

            $replacements[$src] = $media->getUrl();
        }

        if ($replacements === []) {
            return $article;
        }

        $article->body_html = str_replace(
            array_keys($replacements),
            array_values($replacements),
            $bodyHtml,
        );

        DB::transaction(function () use ($article, $disk, $stagedPathsToDelete): void {
            ArticleObserver::withoutRecordingRevisions(static function () use ($article): void {
                $article->save();
            });

            $this->recordArticleRevision->syncLatest($article);

            DB::afterCommit(static function () use ($disk, $stagedPathsToDelete): void {
                foreach ($stagedPathsToDelete as $path) {
                    $disk->delete($path);
                }
            });
        });

        return $article;
    }

    /**
     * @return array<int, string>
     */
    private function stagingUrlPrefixes(string $directory): array
    {
        $fullPrefix = rtrim(Storage::disk('public')->url($directory), '/').'/';
        $prefixes = [$fullPrefix];

        $pathPrefix = parse_url($fullPrefix, PHP_URL_PATH);

        if (is_string($pathPrefix) && $pathPrefix !== '' && $pathPrefix !== $fullPrefix) {
            $prefixes[] = $pathPrefix;
        }

        return $prefixes;
    }

    /**
     * @param  array<int, string>  $prefixes
     */
    private function extractStagedFilename(string $src, array $prefixes): ?string
    {
        foreach ($prefixes as $prefix) {
            if (! str_starts_with($src, $prefix)) {
                continue;
            }

            $candidate = substr($src, strlen($prefix));

            if (preg_match(self::SAFE_UUID_FILENAME_PATTERN, $candidate) === 1) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function extractImageSources(string $html): array
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorState = libxml_use_internal_errors(true);

        try {
            $document->loadHTML(
                '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>',
                LIBXML_NOERROR | LIBXML_NOWARNING,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorState);
        }

        $sources = [];

        foreach ($document->getElementsByTagName('img') as $image) {
            $src = $image->getAttribute('src');

            if ($src !== '') {
                $sources[] = $src;
            }
        }

        return array_values(array_unique($sources));
    }
}
