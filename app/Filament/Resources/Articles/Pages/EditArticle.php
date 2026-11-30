<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles\Pages;

use App\Domain\Blog\Actions\PublishArticle;
use App\Domain\Blog\Enums\ArticleStatus;
use App\Domain\Blog\Models\Article;
use App\Filament\Resources\Articles\ArticleResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class EditArticle extends EditRecord
{
    protected static string $resource = ArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof Article) {
            return parent::handleRecordUpdate($record, $data);
        }

        $rawStatus = $data['status'] ?? $record->status;
        $targetStatus = $rawStatus instanceof ArticleStatus
            ? $rawStatus
            : ArticleStatus::from((string) $rawStatus);

        if ($targetStatus !== ArticleStatus::Published && $targetStatus !== ArticleStatus::Scheduled) {
            return parent::handleRecordUpdate($record, $data);
        }

        $rawPublishedAt = $data['published_at'] ?? null;
        $publishedAt = $rawPublishedAt instanceof Carbon
            ? $rawPublishedAt
            : (is_string($rawPublishedAt) && $rawPublishedAt !== '' ? Carbon::parse($rawPublishedAt) : null);

        $attributes = $data;
        unset($attributes['status'], $attributes['published_at']);

        return DB::transaction(function () use ($record, $attributes, $targetStatus, $publishedAt): Article {
            $record->update($attributes);

            return app(PublishArticle::class)->execute($record, $targetStatus, $publishedAt);
        });
    }
}
