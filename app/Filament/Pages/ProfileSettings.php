<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Portfolio\Actions\SaveProfileSettings;
use App\Domain\Portfolio\Services\ProfileSettingsRepository;
use App\Filament\Pages\Schemas\ProfileSettingsForm;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * @property-read Schema $form
 */
class ProfileSettings extends Page
{
    use HasUnsavedDataChangesAlert;
    use InteractsWithFormActions;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'profile-settings';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.profile_settings.navigation_label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('admin.profile_settings.title');
    }

    public function mount(ProfileSettingsRepository $repository): void
    {
        $this->form->fill($repository->toFormData());
        $this->rememberData();
    }

    public function form(Schema $schema): Schema
    {
        return ProfileSettingsForm::configure($schema)
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make($this->getFormActions())
                            ->alignment($this->getFormActionsAlignment())
                            ->fullWidth($this->hasFullWidthFormActions()),
                    ]),
            ]);
    }

    public function save(SaveProfileSettings $saveProfileSettings): void
    {
        /** @var array<string, mixed> $state */
        $state = $this->form->getState();

        $saveProfileSettings->handle($state);

        $this->rememberData();

        Notification::make()
            ->title(__('admin.profile_settings.notifications.saved'))
            ->success()
            ->send();
    }

    /**
     * @return array<Action>
     */
    public function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label(__('admin.profile_settings.actions.save'))
                ->submit('save')
                ->keyBindings(['mod+s']),
        ];
    }
}
