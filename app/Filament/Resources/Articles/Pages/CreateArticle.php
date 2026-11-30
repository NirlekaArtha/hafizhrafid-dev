<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles\Pages;

use App\Domain\Blog\Actions\AttachStagedContentImages;
use App\Domain\Blog\Actions\PublishArticle;
use App\Domain\Blog\Enums\ArticleStatus;
use App\Domain\Blog\Models\Article;
use App\Filament\Resources\Articles\ArticleResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateArticle extends CreateRecord
{
    protected static string $resource = ArticleResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['translation_group_id'] ??= (string) Str::uuid();
        $data['author_id'] = Auth::id();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $rawStatus = $data['status'] ?? ArticleStatus::Draft->value;
        $targetStatus = $rawStatus instanceof ArticleStatus
            ? $rawStatus
            : ArticleStatus::from((string) $rawStatus);

        if ($targetStatus !== ArticleStatus::Published && $targetStatus !== ArticleStatus::Scheduled) {
            return parent::handleRecordCreation($data);
        }

        $rawPublishedAt = $data['published_at'] ?? null;
        $publishedAt = $rawPublishedAt instanceof Carbon
            ? $rawPublishedAt
            : (is_string($rawPublishedAt) && $rawPublishedAt !== '' ? Carbon::parse($rawPublishedAt) : null);

        $draftData = $data;
        $draftData['status'] = ArticleStatus::Draft->value;
        $draftData['published_at'] = null;

        return DB::transaction(function () use ($draftData, $targetStatus, $publishedAt): Article {
            /** @var Article $article */
            $article = parent::handleRecordCreation($draftData);

            return app(PublishArticle::class)->execute($article, $targetStatus, $publishedAt);
        });
    }

    protected function afterCreate(): void
    {
        $record = $this->getRecord();
        $actor = Auth::user();

        if ($record instanceof Article && $actor instanceof User) {
            app(AttachStagedContentImages::class)->execute($record, $actor);
        }
    }
}
