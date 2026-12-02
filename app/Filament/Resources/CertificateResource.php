<?php

namespace App\Filament\Resources;

use App\Filament\Exports\CertificateExporter;
use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CertificateResource extends Resource
{
    protected static ?string $model = Certificate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::DocumentText;

    protected static ?string $navigationLabel = 'Constancias';

    protected static ?string $modelLabel = 'constancia';

    protected static ?string $pluralModelLabel = 'constancias';

    protected static ?int $navigationSort = 4;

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
            ->headerActions([
                ExportAction::make()
                    ->exporter(CertificateExporter::class)
                    ->label('Exportar CSV'),
            ])
            ->bulkActions([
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
