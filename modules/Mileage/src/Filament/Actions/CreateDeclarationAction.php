<?php

declare(strict_types=1);

namespace AcMarche\Mileage\Filament\Actions;

use AcMarche\Mileage\Factory\DeclarationFactory;
use AcMarche\Mileage\Filament\Resources\Declarations\DeclarationResource;
use AcMarche\Mileage\Filament\Resources\PersonalInformation\PersonalInformationResource;
use AcMarche\Mileage\Models\BudgetArticle;
use AcMarche\Mileage\Repository\PersonalInformationRepository;
use Exception;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;

final class CreateDeclarationAction
{
    public static function make(): BulkAction
    {
        return
            BulkAction::make('create-declaration')
                ->label('Déclarer mes déplacements')
                ->icon('tabler-confetti')
                ->schema([
                    Select::make('budget_article_id')
                        ->label('Article budgétaire')
                        ->options(BudgetArticle::displayNameOptions('id'))
                        ->required()
                        ->searchable(),
                ])
                ->action(function (Collection $records, array $data): void {
                    $budgetArticle = BudgetArticle::find($data['budget_article_id']);

                    $personalInformation = PersonalInformationRepository::getByCurrentUser()->first();
                    if (! $personalInformation?->isComplete()) {
                        Notification::make()
                            ->title('Données personnelles incomplètes')
                            ->body('Complétez votre adresse, votre compte IBAN et votre plaque d\'immatriculation avant de déclarer vos déplacements.')
                            ->danger()
                            ->actions([
                                Action::make('complete-personal-information')
                                    ->label('Compléter mes données')
                                    ->url(PersonalInformationResource::getUrl('index')),
                            ])
                            ->persistent()
                            ->send();

                        return;
                    }
                    try {
                        $declarations = DeclarationFactory::handleTrips(
                            $records,
                            auth()->user(),
                            $personalInformation,
                            $budgetArticle
                        );
                        Notification::make()
                            ->title('Déclaration(s) crée(s)')
                            ->body(
                                $declarations->count().' déclaration(s) créée(s) avec '.$records->count(
                                ).' déplacement(s)'
                            )
                            ->success()
                            ->send();

                        redirect(DeclarationResource::getUrl('index'));
                    } catch (Exception $e) {
                        Notification::make()
                            ->title('Erreur')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                })
                ->deselectRecordsAfterCompletion();
    }
}
