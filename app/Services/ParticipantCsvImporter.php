<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Event;
use Illuminate\Support\Str;

class ParticipantCsvImporter
{
    public function parse(string $path): ParsedCsv
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new \RuntimeException("No se puede leer el archivo: {$path}");
        }

        $maxKb = (int) config('constancias.csv_max_kb', 1024);
        if (filesize($path) > $maxKb * 1024) {
            throw new \RuntimeException("El archivo supera el tamaño máximo de {$maxKb} KB.");
        }

        $raw = file_get_contents($path);

        // Normalizar codificación a UTF-8 (BOM y Latin-1/Windows-1252).
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        } elseif (str_starts_with($raw, "\xFF\xFE")) {
            $raw = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        } elseif (str_starts_with($raw, "\xFE\xFF")) {
            $raw = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
        } elseif (! mb_check_encoding($raw, 'UTF-8')) {
            $detected = mb_detect_encoding($raw, ['ISO-8859-1', 'Windows-1252'], true);
            $raw = mb_convert_encoding($raw, 'UTF-8', $detected ?: 'ISO-8859-1');
        }

        $parsed = new ParsedCsv();

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $raw);
        rewind($stream);

        $seen = [];
        $line = 0;

        while (($row = fgetcsv($stream, 0, ',')) !== false) {
            $line++;

            if ($this->isBlankRow($row)) {
                continue;
            }

            $name = trim((string) ($row[0] ?? ''));
            $email = trim((string) ($row[1] ?? ''));
            $customText = isset($row[2]) ? trim((string) $row[2]) : null;
            if ($customText === '') {
                $customText = null;
            }

            $errors = [];
            if ($name === '') {
                $errors[] = 'El nombre está vacío';
            }
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = "Correo electrónico inválido: {$email}";
            }

            if ($errors) {
                $parsed->errors[$line] = implode('; ', $errors);

                continue;
            }

            $key = mb_strtolower($name) . '|' . mb_strtolower($email) . '|' . ($customText ?? '');
            if (isset($seen[$key])) {
                $parsed->errors[$line] = 'Fila duplicada (nombre, correo y texto iguales)';

                continue;
            }

            $seen[$key] = true;

            $parsed->rows[] = [
                'name' => $name,
                'email' => $email,
                'custom_text' => $customText,
            ];
        }

        fclose($stream);

        return $parsed;
    }

    public function import(Event $event, ParsedCsv $csv): int
    {
        $created = 0;

        foreach ($csv->rows as $row) {
            $name = $row['name'];
            $email = $row['email'];
            $customText = $row['custom_text'] ?? null;

            $alreadyExists = $event->certificates()
                ->where('recipient_name', $name)
                ->where('recipient_email', $email)
                ->where('custom_text', $customText)
                ->exists();

            if ($alreadyExists) {
                continue;
            }

            Certificate::create([
                'event_id' => $event->id,
                'recipient_name' => $name,
                'recipient_email' => $email,
                'custom_text' => $customText,
            ]);

            $created++;
        }

        return $created;
    }

    private function isBlankRow(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) ($cell ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }
}
