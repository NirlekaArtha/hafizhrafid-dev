<?php

declare(strict_types=1);

namespace App\Domain\Blog\Actions;

use App\Domain\Blog\Models\Article;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class UploadArticleContentImage
{
    public const string STAGING_DIRECTORY = 'content-images/tmp';

    /**
     * Store a validated editor image in Media Library (`content_images`) when editing
     * an existing article, or stage it on the public disk until a new article is created.
     */
    public function execute(UploadedFile $file, User $actor, ?Article $article = null): string
    {
        $filename = $this->generateFilename($file);

        if ($article !== null) {
            $media = $article
                ->addMedia($file)
                ->usingFileName($filename)
                ->toMediaCollection('content_images', 'public');

            return $media->getUrl();
        }

        $directory = self::stagingDirectoryForUser($actor);
        $storedPath = $file->storeAs($directory, $filename, 'public');

        if ($storedPath === false) {
            throw new RuntimeException('Failed to store temporary article content image.');
        }

        return Storage::disk('public')->url($storedPath);
    }

    public static function stagingDirectoryForUser(User $actor): string
    {
        return self::STAGING_DIRECTORY.'/'.$actor->getKey();
    }

    private function generateFilename(UploadedFile $file): string
    {
        $extension = match ($file->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => strtolower($file->guessExtension() ?: 'bin'),
        };

        return Str::uuid()->toString().'.'.$extension;
    }
}
