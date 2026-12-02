<?php

namespace App\Filament\Resources;

use App\Enums\DeliveryStatus;
use App\Filament\Exports\CertificateExporter;
use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\User;
use App\Services\CertificateDispatcher;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CertificateResource extends Resource
{
    protected static ?string $model = Certificate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::DocumentText;

    protected static ?string $navigationLabel = 'Constancias';

    protected static ?string $modelLabel = 'constancia';

    protected static ?string $pluralModelLabel = 'constancias';

    protected static ?int $navigationSort = 4;

    protected static string|\UnitEnum|null $navigationGroup = 'Constancias';

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['event', 'deliveries']);

        $user = auth()->user();

        if (($user instanceof User) && (! $user->isAdmin())) {
            $query->whereHas('event', fn (Builder $q) => $q->where('user_id', $user->id));
        }

        return $query;
    }

    public static function form(Schema $form): Schema
    {
        return $form->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('recipient_name')
                    ->label('Participante')
                    ->searchable(),
                TextColumn::make('recipient_email')
                    ->label('Correo')
                    ->searchable(),
                TextColumn::make('folio')
                    ->label('Folio')
                    ->searchable()
                    ->url(fn (Certificate $record): string => route('certificate.pdf', $record->folio))
                    ->openUrlInNewTab(),
                TextColumn::make('event.name')
                    ->label('Evento'),
                TextColumn::make('event.event_date')
                    ->label('Fecha del evento')
                    ->date('d/m/Y'),
                TextColumn::make('delivery_status')
                    ->label('Estado de envío')
                    ->state(fn (Certificate $record): string => $record->deliveries->sortByDesc('created_at')->first()?->status?->value ?? 'sin envíos')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Pendiente',
                        'sent' => 'Enviada',
                        'failed' => 'Fallida',
                        default => 'Sin envíos',
                    }),
            ])
            ->filters([
                SelectFilter::make('event_id')
                    ->label('Evento')
                    ->options(fn () => (auth()->user()?->isAdmin()
                        ? Event::query()
                        : Event::query()->where('user_id', auth()->id()))
                        ->orderBy('name')
                        ->pluck('name', 'id'))
                    ->searchable()
                    ->query(fn (Builder $query, array $data) => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $q) => $q->where('event_id', $data['value']),
                    )),
                Filter::make('event_date_range')
                    ->label('Rango de fechas del evento')
                    ->form([
                        DatePicker::make('from')->label('Desde'),
                        DatePicker::make('to')->label('Hasta'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query->whereHas('event', function (Builder $q) use ($data) {
                            if (filled($data['from'] ?? null)) {
                                $q->whereDate('event_date', '>=', $data['from']);
                            }
                            if (filled($data['to'] ?? null)) {
                                $q->whereDate('event_date', '<=', $data['to']);
                            }
                        });
                    }),
                SelectFilter::make('type')
                    ->label('Tipo')
                    ->options([
                        1 => 'Constancia',
                        2 => 'Reconocimiento',
                        3 => 'Titulación',
                    ])
                    ->query(fn (Builder $query, array $data) => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $q) => $q->whereHas('event', fn (Builder $e) => $e->where('kind', $data['value'])),
                    )),
                SelectFilter::make('delivery_status')
                    ->label('Estado de envío')
                    ->options([
                        'pending' => 'Pendiente',
                        'sent' => 'Enviada',
                        'failed' => 'Fallida',
                        'none' => 'Sin envíos',
                    ])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'none' => $query->whereDoesntHave('deliveries'),
                        null, '' => $query,
                        default => $query->whereHas('deliveries', fn (Builder $d) => $d->where('status', $data['value'])),
                    }),
            ], layout: FiltersLayout::AboveContent)
            ->defaultSort('created_at', 'desc')
            ->headerActions([
                ExportAction::make()
                    ->exporter(CertificateExporter::class)
                    ->label('Exportar CSV'),
            ])
            ->recordActions([
                Action::make('send')
                    ->label(fn (Certificate $record): string => $record->deliveries()->where('status', DeliveryStatus::Sent)->exists() ? 'Reenviar' : 'Enviar')
                    ->icon('heroicon-o-paper-airplane')
                    ->action(function (Certificate $record): void {
                        app(CertificateDispatcher::class)->queue($record, auth()->user());

                        Notification::make()
                            ->title('Constancia encolada para envío.')
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([
                BulkAction::make('sendSelected')
                    ->label('Enviar seleccionados')
                    ->icon('heroicon-o-paper-airplane')
                    ->action(function (Collection $records): void {
                        foreach ($records as $record) {
                            app(CertificateDispatcher::class)->queue($record, auth()->user());
                        }

                        Notification::make()
                            ->title('Constancias encoladas para envío.')
                            ->success()
                            ->send();
                    }),
                ExportBulkAction::make()
                    ->exporter(CertificateExporter::class),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCertificates::route('/'),
        ];
    }
}
