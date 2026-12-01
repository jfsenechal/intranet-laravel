<?php

declare(strict_types=1);

namespace AcMarche\Ad\Filament\Pages;

use AcMarche\Ad\Enums\RolesEnum;
use AcMarche\Ad\Models\Charter;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Override;

/**
 * Shows the ad charter to everyone; ad administrators can edit it in place.
 */
final class CharterPage extends Page
{
    #[Override]
    protected static string|null|BackedEnum $navigationIcon = Heroicon::OutlinedDocumentCheck;

    #[Override]
    protected static ?string $navigationLabel = 'Charte';

    #[Override]
    protected static ?int $navigationSort = 3;

    #[Override]
    protected static ?string $slug = 'charte';

    #[Override]
    protected string $view = 'ad::filament.pages.charter';

    public static function canEditCharter(): bool
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return false;
        }

        return $user->isAdministrator() || $user->hasOneOfThisRoles([RolesEnum::ROLE_AD_ADMIN->value]);
    }

    public function getTitle(): string
    {
        return Charter::current()?->title ?? 'Charte des petites annonces';
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('editCharter')
                ->label('Modifier la charte')
                ->icon('tabler-edit')
                ->visible(fn (): bool => self::canEditCharter())
                ->modalWidth('5xl')
                ->fillForm(fn (): array => [
                    'title' => Charter::current()?->title ?? 'Charte des petites annonces',
                    'body' => Charter::current()?->body,
                ])
                ->schema([
                    TextInput::make('title')
                        ->label('Titre')
                        ->required()
                        ->maxLength(255),
                    RichEditor::make('body')
                        ->label('Contenu')
                        ->required(),
                ])
                ->action(function (array $data): void {
                    abort_unless(self::canEditCharter(), 403);

                    $charter = Charter::current() ?? new Charter();
                    $charter->fill($data)->save();

                    Notification::make()
                        ->title('Charte enregistrée')
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    protected function getViewData(): array
    {
        return [
            'charter' => Charter::current(),
        ];
    }
}
