<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\Tables;

use App\Domain\Blog\Models\Category;
use App\Domain\Localization\Enums\Locale;
use App\Domain\Portfolio\Models\Project;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProjectsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                SpatieMediaLibraryImageColumn::make('thumbnail')
                    ->label(__('admin.projects.columns.thumbnail'))
                    ->collection('thumbnail')
                    ->conversion('thumb')
                    ->disk('public')
                    ->imageWidth(64)
                    ->imageHeight(36),
                TextColumn::make('title')
                    ->label(__('admin.projects.columns.title'))
                    ->state(static function (Project $record): string {
                        $locale = (Locale::tryFrom(app()->getLocale()) ?? Locale::Id)->value;

                        return (string) $record->getTranslation('title', $locale);
                    })
                    ->description(static function (Project $record): string {
                        $locale = (Locale::tryFrom(app()->getLocale()) ?? Locale::Id)->value;

                        return (string) $record->getTranslation('slug', $locale);
                    })
                    ->limit(60)
                    ->searchable(query: static function (Builder $query, string $search): Builder {
                        return $query->where(static function (Builder $nested) use ($search): void {
                            $nested
                                ->whereLike('title->id', "%{$search}%")
                                ->orWhereLike('slug->id', "%{$search}%")
                                ->orWhereLike('title->en', "%{$search}%")
                                ->orWhereLike('slug->en', "%{$search}%");
                        });
                    }),
                TextColumn::make('categories_list')
                    ->label(__('admin.projects.columns.categories'))
                    ->state(static function (Project $record): array {
                        $locale = (Locale::tryFrom(app()->getLocale()) ?? Locale::Id)->value;

                        return $record->categories
                            ->map(static fn (Category $category): string => (string) $category->getTranslation('name', $locale))
                            ->all();
                    })
                    ->badge(),
                IconColumn::make('is_featured')
                    ->label(__('admin.projects.columns.is_featured'))
                    ->boolean()
                    ->sortable()
                    ->alignCenter(),
                TextColumn::make('published_at')
                    ->label(__('admin.projects.columns.published_at'))
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->placeholder(__('admin.projects.statuses.draft')),
                TextColumn::make('articles_count')
                    ->label(__('admin.projects.columns.articles_count'))
                    ->counts('articles')
                    ->sortable()
                    ->badge()
                    ->alignCenter(),
                TextColumn::make('sort_order')
                    ->label(__('admin.projects.columns.sort_order'))
                    ->numeric()
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('updated_at')
                    ->label(__('admin.projects.columns.updated_at'))
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_featured')
                    ->label(__('admin.projects.filters.is_featured')),
                TernaryFilter::make('published')
                    ->label(__('admin.projects.filters.published'))
                    ->queries(
                        true: static function (Builder $query): Builder {
                            /** @var Builder<Project> $query */
                            return $query->published();
                        },
                        false: static fn (Builder $query): Builder => $query->where(static function (Builder $nested): void {
                            $nested->whereNull('published_at')->orWhere('published_at', '>', now());
                        }),
                    ),
                SelectFilter::make('categories')
                    ->label(__('admin.projects.filters.categories'))
                    ->relationship(
                        name: 'categories',
                        titleAttribute: 'name',
                        modifyQueryUsing: static function (Builder $query): Builder {
                            if ($query->getQuery()->distinct) {
                                // PostgreSQL cannot SELECT DISTINCT on json columns; deduplicate by primary key instead.
                                $query->distinct(false)->groupBy('categories.id');
                            }

                            return $query->orderBy('categories.sort_order');
                        },
                    )
                    ->getOptionLabelFromRecordUsing(static function (Category $record): string {
                        $locale = (Locale::tryFrom(app()->getLocale()) ?? Locale::Id)->value;

                        return (string) $record->getTranslation('name', $locale);
                    })
                    ->multiple()
                    ->preload(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
