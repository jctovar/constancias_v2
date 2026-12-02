<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Users;

    protected static ?string $navigationLabel = 'Usuarios';

    protected static ?string $modelLabel = 'usuario';

    protected static ?string $pluralModelLabel = 'usuarios';

    protected static ?int $navigationSort = 3;

    protected static string|\UnitEnum|null $navigationGroup = 'Administración';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $form): Schema
    {
        return $form->components([
            TextInput::make('name')
                ->label('Nombre del usuario')
                ->required(),

            TextInput::make('email')
                ->label('Correo electrónico')
                ->email()
                ->required()
                ->unique(),

            TextInput::make('password')
                ->label('Contraseña')
                ->password()
                ->revealable()
                ->required(fn (?string $operation): bool => $operation === 'create')
                ->dehydrated(fn ($state): bool => filled($state))
                ->helperText(fn (?string $operation): ?string => $operation === 'create'
                    ? null
                    : 'Déjalo en blanco para mantener la contraseña actual.'),

            Select::make('is_active')
                ->label('Estado')
                ->boolean('Habilitado', 'Deshabilitado')
                ->default(true),

            Select::make('role')
                ->label('Perfil')
                ->options([
                    Role::Admin->value => 'Administrador',
                    Role::User->value => 'Usuario',
                ])
                ->default(Role::User->value)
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
                TextColumn::make('email')
                    ->label('Correo electrónico')
                    ->searchable(),
                TextColumn::make('is_active')
                    ->label('Estado')
                    ->formatStateUsing(fn ($state): string => $state ? 'Habilitado' : 'Deshabilitado'),
                TextColumn::make('role')
                    ->label('Perfil')
                    ->formatStateUsing(fn ($state): string => match ($state) {
                        Role::Admin => 'Administrador',
                        Role::User => 'Usuario',
                        default => (string) $state,
                    }),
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
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
