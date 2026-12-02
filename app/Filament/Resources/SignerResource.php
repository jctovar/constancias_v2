<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SignerResource\Pages\CreateSigner;
use App\Filament\Resources\SignerResource\Pages\EditSigner;
use App\Filament\Resources\SignerResource\Pages\ListSigners;
use App\Models\Signer;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SignerResource extends Resource
{
    protected static ?string $model = Signer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Pencil;

    protected static ?string $navigationLabel = 'Firmas';

    protected static ?string $modelLabel = 'firma';

    protected static ?string $pluralModelLabel = 'firmas';

    protected static ?int $navigationSort = 2;

    protected static string|\UnitEnum|null $navigationGroup = 'Gestión';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $form): Schema
    {
        return $form->components([
            TextInput::make('name')
                ->label('Nombre del usuario')
                ->maxLength(100)
                ->required(),

            TextInput::make('job_title')
                ->label('Cargo')
                ->maxLength(150)
                ->required(),

            TextInput::make('email')
                ->label('Correo electrónico')
                ->email()
                ->maxLength(255)
                ->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre del usuario')
                    ->searchable(),
                TextColumn::make('job_title')
                    ->label('Cargo')
                    ->searchable(),
                TextColumn::make('email')
                    ->label('Correo electrónico')
                    ->searchable(),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSigners::route('/'),
            'create' => CreateSigner::route('/create'),
            'edit' => EditSigner::route('/{record}/edit'),
        ];
    }
}
