<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\Schemas;

use App\Domain\Blog\Models\Article;
use App\Domain\Blog\Models\Category;
use App\Domain\Localization\Enums\Locale;
use App\Domain\Portfolio\Models\Project;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ProjectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Group::make()
                    ->columnSpan(['lg' => 2])
                    ->schema([
                        Tabs::make(__('admin.projects.tabs.case_study'))
                            ->tabs([
                                self::localeTab(Locale::Id, __('admin.locales.id')),
                                self::localeTab(Locale::En, __('admin.locales.en')),
                            ])
                            ->columnSpanFull(),
                        Section::make(__('admin.projects.sections.media'))
                            ->schema([
                                SpatieMediaLibraryFileUpload::make('thumbnail')
                                    ->label(__('admin.projects.fields.thumbnail'))
                                    ->helperText(__('admin.projects.fields.thumbnail_helper'))
                                    ->collection('thumbnail')
                                    ->disk('public')
                                    ->image()
                                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                    ->maxSize(5120)
                                    ->nullable(),
                                SpatieMediaLibraryFileUpload::make('gallery')
                                    ->label(__('admin.projects.fields.gallery'))
                                    ->helperText(__('admin.projects.fields.gallery_helper'))
                                    ->collection('gallery')
                                    ->disk('public')
                                    ->image()
                                    ->multiple()
                                    ->reorderable()
                                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                    ->maxSize(5120)
                                    ->maxFiles(10)
                                    ->nullable(),
                            ]),
                    ]),
                Group::make()
                    ->columnSpan(['lg' => 1])
                    ->schema([
                        Section::make(__('admin.projects.sections.publishing'))
                            ->schema([
                                DateTimePicker::make('published_at')
                                    ->label(__('admin.projects.fields.published_at'))
                                    ->helperText(__('admin.projects.fields.published_at_helper'))
                                    ->seconds(false)
                                    ->nullable(),
                                Toggle::make('is_featured')
                                    ->label(__('admin.projects.fields.is_featured'))
                                    ->helperText(__('admin.projects.fields.is_featured_helper'))
                                    ->default(false),
                                TextInput::make('sort_order')
                                    ->label(__('admin.projects.fields.sort_order'))
                                    ->helperText(__('admin.projects.fields.sort_order_helper'))
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(2147483647)
                                    ->default(0)
                                    ->required(),
                            ]),
                        Section::make(__('admin.projects.sections.technology_and_links'))
                            ->schema([
                                TagsInput::make('tech_stack')
                                    ->label(__('admin.projects.fields.tech_stack'))
                                    ->placeholder(__('admin.projects.fields.tech_stack_placeholder'))
                                    ->nullable(),
                                TextInput::make('demo_url')
                                    ->label(__('admin.projects.fields.demo_url'))
                                    ->url()
                                    ->regex('/^https?:\/\//i')
                                    ->maxLength(255)
                                    ->nullable(),
                                TextInput::make('repo_url')
                                    ->label(__('admin.projects.fields.repo_url'))
                                    ->url()
                                    ->regex('/^https?:\/\//i')
                                    ->maxLength(255)
                                    ->nullable(),
                            ]),
                        Section::make(__('admin.projects.sections.relations'))
                            ->schema([
                                Select::make('categories')
                                    ->label(__('admin.projects.fields.categories'))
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
                                    ->preload()
                                    ->searchable(),
                                Select::make('articles')
                                    ->label(__('admin.projects.fields.articles'))
                                    ->helperText(__('admin.projects.fields.articles_helper'))
                                    ->relationship(
                                        name: 'articles',
                                        titleAttribute: 'title',
                                        modifyQueryUsing: static function (Builder $query): Builder {
                                            if ($query->getQuery()->distinct) {
                                                // PostgreSQL cannot SELECT DISTINCT on json columns (articles.toc); deduplicate by primary key instead.
                                                $query->distinct(false)->groupBy('articles.id');
                                            }

                                            return $query->orderByDesc('articles.updated_at');
                                        },
                                    )
                                    ->getOptionLabelFromRecordUsing(static function (Article $record): string {
                                        $locale = strtoupper($record->locale->value);

                                        return "[{$locale}] {$record->title}";
                                    })
                                    ->multiple()
                                    ->preload()
                                    ->searchable(),
                            ]),
                    ]),
            ]);
    }

    private static function localeTab(Locale $locale, string $label): Tab
    {
        $code = $locale->value;
        $upperCode = strtoupper($code);

        return Tab::make($label)
            ->schema([
                TextInput::make("title.{$code}")
                    ->label(__('admin.projects.fields.title', ['locale' => $upperCode]))
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(static function (?string $state, Get $get, Set $set) use ($code): void {
                        if (filled($get("slug.{$code}")) || blank($state)) {
                            return;
                        }

                        $set("slug.{$code}", Str::slug($state));
                    }),
                TextInput::make("slug.{$code}")
                    ->label(__('admin.projects.fields.slug', ['locale' => $upperCode]))
                    ->helperText(__('admin.projects.fields.slug_helper'))
                    ->required()
                    ->maxLength(255)
                    ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                    ->rule(static function (?Project $record) use ($code, $upperCode): Closure {
                        return static function (string $attribute, mixed $value, Closure $fail) use ($record, $code, $upperCode): void {
                            if (! is_string($value) || $value === '') {
                                return;
                            }

                            $exists = Project::query()
                                ->where("slug->{$code}", $value)
                                ->when(
                                    $record !== null,
                                    static fn (Builder $query): Builder => $query->whereKeyNot($record->getKey()),
                                )
                                ->exists();

                            if ($exists) {
                                $fail(__('admin.projects.validation.slug_unique', ['locale' => $upperCode]));
                            }
                        };
                    }),
                Textarea::make("summary.{$code}")
                    ->label(__('admin.projects.fields.summary', ['locale' => $upperCode]))
                    ->required()
                    ->rows(3)
                    ->maxLength(500),
                TextInput::make("role.{$code}")
                    ->label(__('admin.projects.fields.role', ['locale' => $upperCode]))
                    ->maxLength(255)
                    ->nullable(),
                Textarea::make("problem.{$code}")
                    ->label(__('admin.projects.fields.problem', ['locale' => $upperCode]))
                    ->rows(4)
                    ->nullable(),
                Textarea::make("solution.{$code}")
                    ->label(__('admin.projects.fields.solution', ['locale' => $upperCode]))
                    ->rows(4)
                    ->nullable(),
                Textarea::make("technical_decisions.{$code}")
                    ->label(__('admin.projects.fields.technical_decisions', ['locale' => $upperCode]))
                    ->rows(4)
                    ->nullable(),
                Textarea::make("result.{$code}")
                    ->label(__('admin.projects.fields.result', ['locale' => $upperCode]))
                    ->rows(3)
                    ->nullable(),
            ]);
    }
}
