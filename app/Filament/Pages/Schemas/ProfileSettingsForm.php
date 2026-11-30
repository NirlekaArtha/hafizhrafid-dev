<?php

declare(strict_types=1);

namespace App\Filament\Pages\Schemas;

use App\Domain\Localization\Enums\Locale;
use App\Domain\Portfolio\Enums\TimelineItemType;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class ProfileSettingsForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('admin.profile_settings.sections.profile'))
                    ->schema([
                        Toggle::make('open_to_work')
                            ->label(__('admin.profile_settings.fields.open_to_work'))
                            ->helperText(__('admin.profile_settings.fields.open_to_work_helper'))
                            ->default(false),
                        Tabs::make(__('admin.profile_settings.tabs.bilingual'))
                            ->tabs([
                                self::bilingualProfileTab(Locale::Id, __('admin.locales.id')),
                                self::bilingualProfileTab(Locale::En, __('admin.locales.en')),
                            ])
                            ->columnSpanFull(),
                    ]),
                Section::make(__('admin.profile_settings.sections.skills'))
                    ->description(__('admin.profile_settings.sections.skills_description'))
                    ->schema([
                        Repeater::make('skills')
                            ->hiddenLabel()
                            ->reorderable()
                            ->collapsible()
                            ->defaultItems(0)
                            ->addActionLabel(__('admin.profile_settings.actions.add_skill_group'))
                            ->itemLabel(static function (array $state): ?string {
                                $group = is_array($state['group'] ?? null) ? $state['group'] : [];
                                $label = is_string($group['id'] ?? null) && trim($group['id']) !== ''
                                    ? trim($group['id'])
                                    : (is_string($group['en'] ?? null) ? trim($group['en']) : '');

                                return $label !== '' ? $label : null;
                            })
                            ->columns(2)
                            ->schema([
                                TextInput::make('group.id')
                                    ->label(__('admin.profile_settings.fields.skill_group', ['locale' => 'ID']))
                                    ->required()
                                    ->maxLength(100),
                                TextInput::make('group.en')
                                    ->label(__('admin.profile_settings.fields.skill_group', ['locale' => 'EN']))
                                    ->required()
                                    ->maxLength(100),
                                TagsInput::make('items')
                                    ->label(__('admin.profile_settings.fields.skill_items'))
                                    ->placeholder(__('admin.profile_settings.fields.skill_items_placeholder'))
                                    ->required()
                                    ->columnSpanFull(),
                            ]),
                    ]),
                Section::make(__('admin.profile_settings.sections.timeline'))
                    ->description(__('admin.profile_settings.sections.timeline_description'))
                    ->schema([
                        Repeater::make('timeline')
                            ->hiddenLabel()
                            ->reorderable()
                            ->collapsible()
                            ->defaultItems(0)
                            ->addActionLabel(__('admin.profile_settings.actions.add_timeline_item'))
                            ->itemLabel(static function (array $state): ?string {
                                $period = is_string($state['period'] ?? null) ? trim($state['period']) : '';
                                $title = is_array($state['title'] ?? null) ? $state['title'] : [];
                                $titleText = is_string($title['id'] ?? null) && trim($title['id']) !== ''
                                    ? trim($title['id'])
                                    : (is_string($title['en'] ?? null) ? trim($title['en']) : '');

                                if ($period !== '' && $titleText !== '') {
                                    return "{$period} — {$titleText}";
                                }

                                return $titleText !== '' ? $titleText : ($period !== '' ? $period : null);
                            })
                            ->columns(2)
                            ->schema([
                                TextInput::make('period')
                                    ->label(__('admin.profile_settings.fields.timeline_period'))
                                    ->placeholder(__('admin.profile_settings.fields.timeline_period_placeholder'))
                                    ->required()
                                    ->maxLength(100),
                                Select::make('type')
                                    ->label(__('admin.profile_settings.fields.timeline_type'))
                                    ->options(TimelineItemType::options())
                                    ->enum(TimelineItemType::class)
                                    ->default(TimelineItemType::Experience->value)
                                    ->required(),
                                TextInput::make('organization')
                                    ->label(__('admin.profile_settings.fields.timeline_organization'))
                                    ->required()
                                    ->maxLength(150)
                                    ->columnSpanFull(),
                                TextInput::make('title.id')
                                    ->label(__('admin.profile_settings.fields.timeline_title', ['locale' => 'ID']))
                                    ->required()
                                    ->maxLength(150),
                                TextInput::make('title.en')
                                    ->label(__('admin.profile_settings.fields.timeline_title', ['locale' => 'EN']))
                                    ->required()
                                    ->maxLength(150),
                                Textarea::make('description.id')
                                    ->label(__('admin.profile_settings.fields.timeline_description', ['locale' => 'ID']))
                                    ->rows(3)
                                    ->required()
                                    ->maxLength(2000),
                                Textarea::make('description.en')
                                    ->label(__('admin.profile_settings.fields.timeline_description', ['locale' => 'EN']))
                                    ->rows(3)
                                    ->required()
                                    ->maxLength(2000),
                            ]),
                    ]),
                Section::make(__('admin.profile_settings.sections.social'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('social.github')
                            ->label(__('admin.profile_settings.fields.social_github'))
                            ->url()
                            ->regex('/^https?:\/\//i')
                            ->maxLength(255)
                            ->nullable(),
                        TextInput::make('social.linkedin')
                            ->label(__('admin.profile_settings.fields.social_linkedin'))
                            ->url()
                            ->regex('/^https?:\/\//i')
                            ->maxLength(255)
                            ->nullable(),
                        TextInput::make('social.email')
                            ->label(__('admin.profile_settings.fields.social_email'))
                            ->helperText(__('admin.profile_settings.fields.social_email_helper'))
                            ->email()
                            ->maxLength(255)
                            ->nullable()
                            ->columnSpanFull(),
                    ]),
                Section::make(__('admin.profile_settings.sections.cv'))
                    ->columns(2)
                    ->schema([
                        FileUpload::make('cv.id')
                            ->label(__('admin.profile_settings.fields.cv', ['locale' => 'ID']))
                            ->helperText(__('admin.profile_settings.fields.cv_helper'))
                            ->disk('local')
                            ->directory('cv')
                            ->acceptedFileTypes(['application/pdf'])
                            ->maxSize(5120)
                            ->downloadable()
                            ->nullable(),
                        FileUpload::make('cv.en')
                            ->label(__('admin.profile_settings.fields.cv', ['locale' => 'EN']))
                            ->helperText(__('admin.profile_settings.fields.cv_helper'))
                            ->disk('local')
                            ->directory('cv')
                            ->acceptedFileTypes(['application/pdf'])
                            ->maxSize(5120)
                            ->downloadable()
                            ->nullable(),
                    ]),
            ]);
    }

    private static function bilingualProfileTab(Locale $locale, string $label): Tab
    {
        $code = $locale->value;
        $upper = strtoupper($code);

        return Tab::make($label)
            ->schema([
                Textarea::make("hero_subtitle.{$code}")
                    ->label(__('admin.profile_settings.fields.hero_subtitle', ['locale' => $upper]))
                    ->helperText(__('admin.profile_settings.fields.hero_subtitle_helper'))
                    ->rows(3)
                    ->required()
                    ->maxLength(500),
                Textarea::make("about.{$code}")
                    ->label(__('admin.profile_settings.fields.about', ['locale' => $upper]))
                    ->helperText(__('admin.profile_settings.fields.about_helper'))
                    ->rows(6)
                    ->required()
                    ->maxLength(5000),
            ]);
    }
}
