<?php

namespace App\Filament\Resources\Federations\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/** Esquema FederationForm: reúne campos y validaciones de presentación del formulario. */
class FederationForm
{

    /**
     * Configura los campos o columnas del esquema recibido y conserva sus reglas de presentación. Contexto: FederationForm.
     */
    public static function configure(Schema $schema): Schema
    {
        return $schema
        ->components([
            TextInput::make('name')
                ->label('Nombre')
                ->required(),
            TextInput::make('short_name')
                ->label('Sigla')
                ->default(null),
            TextInput::make('mail_contact')
                ->label('Email')
                ->default(null),
            TextInput::make('website')
                ->label('Sitio Web')
                ->url()
                ->default(null),
            TextInput::make('phone')
                ->label('Telefono')
                ->tel()
                ->default(null),
            FileUpload::make('logo_path')
                ->label('Logo')
                ->disk('public_path')
                ->image() // valida que sea imagen
                ->directory('logos/federations') // carpeta donde se guarda
                ->visibility('public') // permite mostrarlo
                ->imageEditor() // opcional: editor integrado
                ->previewable(true) // muestra la miniatura
                ->downloadable() // permite descargar
                ->openable() // permite abrir en nueva pestaña
                ->required(false),
        ]);
    }
}
