<?php

declare(strict_types=1);

namespace AcMarche\Hrm\Filament\Pages\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * The message HR sends to the agents listed on the page, from the connected user's address.
 */
final class EmployeeMessageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->schema([
                Section::make([
                    TextInput::make('from')
                        ->label('Expéditeur')
                        ->default(fn (): ?string => auth()->user()?->email)
                        ->disabled()
                        ->dehydrated(false),
                    TextInput::make('subject')
                        ->label('Sujet')
                        ->required()
                        ->maxLength(255),
                    RichEditor::make('content')
                        ->label('Message')
                        ->required(),
                    FileUpload::make('attachments')
                        ->label('Pièces jointes')
                        ->maxFiles(5)
                        ->disk('local')
                        ->directory(config('hrm.uploads.messages'))
                        ->multiple()
                        ->previewable(false)
                        ->maxSize(10240),
                ]),
            ]);
    }
}
