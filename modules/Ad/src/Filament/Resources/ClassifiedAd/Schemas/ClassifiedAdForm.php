<?php

declare(strict_types=1);

namespace AcMarche\Ad\Filament\Resources\ClassifiedAd\Schemas;

use AcMarche\Ad\Models\Charter;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Operation;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\HtmlString;
use TangoDevIt\FilamentEmojiPicker\EmojiPickerAction;

final class ClassifiedAdForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->schema([
                Callout::make('Règles de bonne conduite')
                    ->description('Votre annonce sera lue par l\'ensemble du personnel. Rédigez-la dans le respect de chacun : les insultes, propos discriminants ou injurieux et tout contenu à caractère sexuel sont interdits.')
                    ->icon(Heroicon::ExclamationTriangle)
                    ->warning()
                    ->visibleOn([Operation::Create, Operation::Edit]),
                Flex::make([
                    Section::make([
                        TextInput::make('name')
                            ->label('Titre')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->columnSpanFull()
                            ->suffixAction(EmojiPickerAction::make('emoji-title')),
                        RichEditor::make('content')
                            ->label('Contenu')
                            ->required()
                            ->columnSpanFull(),
                        FileUpload::make('medias')
                            ->label('Pièces jointes')
                            ->maxFiles(5)
                            ->disk('public')
                            ->directory(config('ad.uploads.medias'))
                            // ->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf'])
                            // ->preserveFilenames()
                            ->multiple()
                            ->previewable(false)
                            ->downloadable()
                            ->maxSize(10240),
                    ]),
                    Section::make([
                        Select::make('category_id')
                            ->label('Catégorie')
                            ->relationship('category', 'name')
                            ->required(),
                        DatePicker::make('end_date')
                            ->label('Date de fin de publication')
                            ->default(Date::make('now')->add('2 weeks'))
                            ->required()
                            ->suffixIcon('tabler-calendar-stats'),

                    ])->grow(false),
                ])->from('md'),
                self::charterCheckbox(),
                Callout::make('Vérification de votre annonce en cours…')
                    ->description('Nous vérifions que le texte et les pièces jointes respectent les règles de bonne conduite. Cela peut prendre quelques secondes, merci de patienter.')
                    ->icon(Heroicon::ArrowPath)
                    ->info()
                    ->extraAttributes([
                        'wire:loading.flex' => true,
                        'wire:target' => 'create, save',
                    ])
                    ->visibleOn([Operation::Create, Operation::Edit]),
            ]);
    }

    /**
     * Authors must accept the charter in force before creating an ad.
     * The acceptance is not stored on the ad.
     */
    private static function charterCheckbox(): Checkbox
    {
        return Checkbox::make('charter_accepted')
            ->label("J'ai lu et j'accepte la charte des petites annonces")
            ->accepted()
            ->validationMessages(['accepted' => 'Vous devez accepter la charte pour publier une annonce.'])
            ->dehydrated(false)
            ->visible(fn (string $operation): bool => $operation === Operation::Create->value && Charter::current() instanceof Charter)
            ->hintAction(
                Action::make('readCharter')
                    ->label('Lire la charte')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->modalHeading(fn (): string => Charter::current()?->title ?? 'Charte')
                    ->modalContent(fn (): HtmlString => new HtmlString(
                        '<div class="fi-prose">'.str(Charter::current()?->body ?? '')->sanitizeHtml().'</div>'
                    ))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fermer'),
            );
    }
}
