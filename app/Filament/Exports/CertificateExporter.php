<?php

namespace App\Filament\Exports;

use App\Models\Certificate;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

/**
 * Columnas exportadas a CSV/XLSX de lo que se ve en la tabla de Constancias.
 * Se usa desde `ExportAction`/`ExportBulkAction` del `CertificateResource`.
 */
class CertificateExporter extends Exporter
{
    protected static ?string $model = Certificate::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('recipient_name')
                ->label('Participante'),
            ExportColumn::make('recipient_email')
                ->label('Correo'),
            ExportColumn::make('folio')
                ->label('Folio'),
            ExportColumn::make('event_name')
                ->label('Evento')
                ->state(fn (Certificate $record): ?string => $record->event?->name),
            ExportColumn::make('event_date')
                ->label('Fecha del evento')
                ->state(fn (Certificate $record): ?string => $record->event?->event_date?->format('Y-m-d')),
            ExportColumn::make('delivery_status')
                ->label('Estado de envío')
                ->state(fn (Certificate $record): string => $record->deliveries()->latest()->first()?->status ?? 'sin envíos'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return 'La exportación de constancias se completó y '.$export->successful_rows.' filas se exportaron.';
    }
}
