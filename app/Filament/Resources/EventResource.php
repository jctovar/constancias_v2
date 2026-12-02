<?php

namespace App\Filament\Resources;

use App\Enums\DeliveryStatus;
use App\Enums\EventKind;
use App\Filament\Resources\EventResource\Pages\CreateEvent;
use App\Filament\Resources\EventResource\Pages\EditEvent;
use App\Filament\Resources\EventResource\Pages\ListEvents;
use App\Models\Event;
use App\Models\User;
use App\Services\CertificateDispatcher;
use App\Services\ParticipantCsvImporter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use SplFileInfo;

class EventResource extends Resource
{
    protected static ?string $model = Event::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::CalendarDays;

    protected static ?string $navigationLabel = 'Eventos';

    protected static ?string $modelLabel = 'evento';

    protected static ?string $pluralModelLabel = 'eventos';

    protected static ?int $navigationSort = 1;

    protected static string|\UnitEnum|null $navigationGroup = 'Gestión';

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Fija el dueño del evento cuando quien lo crea o edita no es administrador,
     * para que nadie pueda asignarle eventos a otra persona.
     */
    public static function forceEventOwner(array $data): array
    {
        $user = auth()->user();

        if (($user instanceof User) && (! $user->isAdmin())) {
            $data['user_id'] = $user->id;
        }

        return $data;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        $user = auth()->user();

        if (($user instanceof User) && (! $user->isAdmin())) {
            $query->where($query->getModel()->qualifyColumn('user_id'), $user->id);
        }

        return $query;
    }

    public static function form(Schema $form): Schema
    {
        $isAdmin = auth()->user()?->isAdmin() ?? false;

        return $form->components([
            Section::make('Datos del evento')
                ->schema([
                    TextInput::make('name')
                        ->label('Nombre del evento')
                        ->maxLength(200)
                        ->required(),
                    DatePicker::make('event_date')
                        ->label('Fecha del evento')
                        ->rule('date')
                        ->required(),
                    TextInput::make('contact_email')
                        ->label('Correo electrónico')
                        ->email()
                        ->required(),
                ])
                ->columns(2),

            Section::make('Contenido de la constancia')
                ->schema([
                    RichEditor::make('body_text')
                        ->label('Texto de la constancia')
                        ->columnSpanFull()
                        ->dehydrateStateUsing(fn ($state): string => $state ?? ''),
                    Select::make('template')
                        ->label('Plantilla')
                        ->options(static::templateOptions())
                        ->searchable()
                        ->nullable(),
                ]),

            Section::make('Configuración')
                ->schema([
                    Select::make('kind')
                        ->label('Constancia/Reconocimiento')
                        ->options([
                            EventKind::Certificate->value => EventKind::Certificate->label(),
                            EventKind::Recognition->value => EventKind::Recognition->label(),
                            EventKind::Degree->value => EventKind::Degree->label(),
                        ])
                        ->default(EventKind::Certificate)
                        ->required(),
                    Select::make('footer_dark')
                        ->label('Pie de pagina inverso')
                        ->boolean('Negro', 'Blanco')
                        ->default(true),
                    Select::make('auto_send')
                        ->label('Programar envio')
                        ->boolean('Envio programado', 'No enviar')
                        ->default(false),
                    ...($isAdmin
                        ? [
                            Select::make('user_id')
                                ->label('Usuario')
                                ->relationship('user', 'name')
                                ->searchable()
                                ->preload()
                                ->required(),
                        ]
                        : [
                            Hidden::make('user_id')
                                ->default(fn (): ?int => auth()->id()),
                        ]),
                ])
                ->columns(2),

            Section::make('Firmas')
                ->schema([
                    Select::make('signers')
                        ->label('Firmas')
                        ->relationship('signers', 'name')
                        ->multiple()
                        ->preload()
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $columns = [
            TextColumn::make('name')
                ->label('Nombre del evento')
                ->searchable(),
            TextColumn::make('event_date')
                ->label('Fecha del evento')
                ->date('d/m/Y'),
        ];

        if (auth()->user()?->isAdmin()) {
            $columns[] = TextColumn::make('user.name')
                ->label('Usuario');
        }

        return $table
            ->columns($columns)
            ->defaultSort('event_date', 'desc')
            ->recordActions([
                Action::make('sendPending')
                    ->label('Enviar pendientes')
                    ->icon('heroicon-o-paper-airplane')
                    ->action(function (Event $record): void {
                        $dispatcher = app(CertificateDispatcher::class);

                        foreach ($record->certificates()->whereDoesntHave('deliveries', fn ($q) => $q->where('status', DeliveryStatus::Sent))->get() as $certificate) {
                            $dispatcher->queue($certificate, auth()->user());
                        }

                        Notification::make()
                            ->title('Constancias pendientes encoladas.')
                            ->success()
                            ->send();
                    }),
                Action::make('uploadCsv')
                    ->label('Subir CSV')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->form([
                        FileUpload::make('file')
                            ->label('Archivo CSV')
                            ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv'])
                            ->maxSize((int) config('constancias.csv_max_kb', 1024))
                            ->required(),
                    ])
                    ->action(function (array $data, Event $record): void {
                        $path = Storage::disk('local')->path($data['file']);

                        $importer = new ParticipantCsvImporter;
                        $parsed = $importer->parse($path);
                        $created = $importer->import($record, $parsed);

                        Notification::make()
                            ->title("Se importaron {$created} constancias.")
                            ->success()
                            ->send();

                        if ($parsed->errors !== []) {
                            Notification::make()
                                ->title('Errores en el archivo')
                                ->body(implode("\n", $parsed->errors))
                                ->warning()
                                ->send();
                        }
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEvents::route('/'),
            'create' => CreateEvent::route('/create'),
            'edit' => EditEvent::route('/{record}/edit'),
        ];
    }

    /** @return array<string, string> */
    private static function templateOptions(): array
    {
        $directory = storage_path('app/templates');

        if (! is_dir($directory)) {
            return [];
        }

        return collect(File::files($directory))
            ->filter(fn (SplFileInfo $file): bool => in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp'], true))
            ->mapWithKeys(fn (SplFileInfo $file): array => [$file->getFilename() => $file->getFilename()])
            ->all();
    }
}
