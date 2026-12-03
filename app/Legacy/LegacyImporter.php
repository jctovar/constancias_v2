<?php

namespace App\Legacy;

use App\Enums\EventKind;
use App\Enums\Role;
use App\Models\Template;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Copia el histórico del sistema viejo (conexión `legacy`) al esquema nuevo.
 * Idempotente: las filas se identifican por `legacy_id`. Pensado para ensayos
 * y para la importación final del corte.
 */
class LegacyImporter
{
    public const PLACEHOLDER_EVENT_NAME = 'Constancias históricas sin evento';

    private const CHUNK = 1000;

    private ConnectionInterface $legacy;

    /** @var array<int, string> */
    private array $warnings = [];

    /** @var array<int, int> legacy_id => id */
    private array $userIds = [];

    /** @var array<int, int> */
    private array $eventIds = [];

    /** @var array<int, int> */
    private array $signerIds = [];

    /** @var array<string, int> filename => template id */
    private array $templateIds = [];

    private int $adminId;

    /** @return array{counts: array<string,int>, source: array<string,int>, mismatches: array<int,string>, warnings: array<int,string>} */
    public function run(bool $dryRun = false): array
    {
        $this->legacy = DB::connection('legacy');
        $this->warnings = [];

        DB::beginTransaction();

        try {
            $this->importUsers();
            $this->importEvents();
            $this->importSigners();
            $pivots = $this->importEventSigner();
            $this->importCertificates();

            $result = $this->verify($pivots);
            $result['warnings'] = $this->warnings;

            $dryRun ? DB::rollBack() : DB::commit();

            return $result;
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }
    }

    private function importUsers(): void
    {
        $unusable = 0;

        foreach ($this->legacy->table('accounts')->orderBy('account_id')->get() as $row) {
            $isMd5 = (bool) preg_match('/\A[a-f0-9]{32}\z/i', (string) $row->account_password);
            if (! $isMd5) {
                $unusable++;
            }

            // El MD5 crudo nunca se guarda: se envuelve en bcrypt y se marca `legacy_md5`.
            // Si no es MD5, queda un hash aleatorio inutilizable (requiere restablecer).
            $legacyPassword = $isMd5
                ? Hash::make(strtolower($row->account_password))
                : Hash::make(Str::random(40));

            $fields = [
                'name' => trim($row->account_name),
                'email' => Str::lower(trim($row->account_email)),
                'is_active' => $row->account_status === 'Habilitado',
                'role' => (int) $row->role_id === 1 ? Role::Admin->value : Role::User->value,
                'updated_at' => $this->date($row->account_timestamp),
            ];

            $existing = DB::table('users')->where('legacy_id', $row->account_id)->first();

            if ($existing === null) {
                DB::table('users')->insert($fields + [
                    'legacy_id' => $row->account_id,
                    'password' => $legacyPassword,
                    'legacy_md5' => $isMd5,
                    'created_at' => $this->date($row->account_timestamp),
                ]);
            } else {
                // La contraseña solo se vuelve a copiar mientras la cuenta siga sin estrenar la v2.
                $storedRawMd5 = (bool) preg_match('/\A[a-f0-9]{32}\z/i', (string) $existing->password);
                if ($existing->legacy_md5 || $storedRawMd5) {
                    $fields['password'] = $legacyPassword;
                    $fields['legacy_md5'] = $isMd5;
                }
                DB::table('users')->where('id', $existing->id)->update($fields);
            }
        }

        $this->userIds = DB::table('users')->whereNotNull('legacy_id')->pluck('id', 'legacy_id')->all();

        $this->adminId = (int) (DB::table('users')->where('role', Role::Admin->value)->where('is_active', true)->orderBy('legacy_id')->value('id')
            ?? DB::table('users')->where('role', Role::Admin->value)->orderBy('legacy_id')->value('id')
            ?? throw new RuntimeException('El sistema viejo no tiene ningún administrador; no hay a quién asignar los eventos huérfanos.'));

        if ($unusable > 0) {
            $this->warnings[] = "{$unusable} cuenta(s) con contraseña que no es MD5: requieren restablecer contraseña.";
        }
    }

    private function importEvents(): void
    {
        $unknownOwner = 0;

        foreach ($this->legacy->table('events')->whereNotNull('event_template')->where('event_template', '!=', '')->distinct()->pluck('event_template') as $filename) {
            $this->templateId($filename);
        }

        foreach ($this->legacy->table('events')->orderBy('event_id')->get()->chunk(self::CHUNK) as $chunk) {
            $rows = [];
            foreach ($chunk as $e) {
                $owner = $this->userIds[$e->account_id] ?? null;
                if ($owner === null) {
                    $unknownOwner++;
                    $owner = $this->adminId;
                }

                $kind = EventKind::tryFrom((int) $e->event_options) ?? EventKind::Certificate;

                $rows[] = [
                    'legacy_id' => $e->event_id,
                    'user_id' => $owner,
                    'name' => trim($e->event_name),
                    'event_date' => $e->event_date,
                    'contact_email' => $this->nullIfEmpty($e->event_email),
                    'body_text' => $e->event_text,
                    'template_id' => $this->templateId($e->event_template),
                    'footer_dark' => (int) $e->event_footer === 1,
                    'kind' => $kind->value,
                    'auto_send' => $e->event_send === 'Envio programado',
                    'created_at' => $this->date($e->event_timestamp),
                    'updated_at' => $this->date($e->event_timestamp),
                ];
            }

            DB::table('events')->upsert($rows, ['legacy_id'], ['user_id', 'name', 'event_date', 'contact_email', 'body_text', 'template_id', 'footer_dark', 'kind', 'auto_send', 'updated_at']);
        }

        $this->eventIds = DB::table('events')->where('legacy_id', '>', 0)->pluck('id', 'legacy_id')->all();

        if ($unknownOwner > 0) {
            $this->warnings[] = "{$unknownOwner} evento(s) con dueño inexistente asignados al administrador.";
        }
    }

    private function importSigners(): void
    {
        $rows = [];
        foreach ($this->legacy->table('signatures')->orderBy('sign_id')->get() as $s) {
            $rows[] = [
                'legacy_id' => $s->sign_id,
                'name' => trim($s->sign_name),
                'job_title' => trim($s->sign_job),
                'email' => $this->nullIfEmpty($s->sign_email),
                'created_at' => $this->date($s->sign_timestamp),
                'updated_at' => $this->date($s->sign_timestamp),
            ];
        }

        if ($rows) {
            DB::table('signers')->upsert($rows, ['legacy_id'], ['name', 'job_title', 'email', 'updated_at']);
        }

        $this->signerIds = DB::table('signers')->whereNotNull('legacy_id')->pluck('id', 'legacy_id')->all();
    }

    /** @return int filas válidas del pivote */
    private function importEventSigner(): int
    {
        $rows = [];
        $skipped = 0;

        foreach ($this->legacy->table('events_signatures')->get() as $p) {
            $event = $this->eventIds[$p->event_id] ?? null;
            $signer = $this->signerIds[$p->sign_id] ?? null;

            if ($event === null || $signer === null) {
                $skipped++;

                continue;
            }

            $rows[$event.'-'.$signer] = ['event_id' => $event, 'signer_id' => $signer, 'sort_order' => max(0, (int) $p->priority)];
        }

        foreach (array_chunk(array_values($rows), self::CHUNK) as $chunk) {
            DB::table('event_signer')->upsert($chunk, ['event_id', 'signer_id'], ['sort_order']);
        }

        if ($skipped > 0) {
            $this->warnings[] = "{$skipped} fila(s) de events_signatures omitidas (firmante o evento inexistente).";
        }

        return count($rows);
    }

    private function importCertificates(): void
    {
        $orphans = 0;
        $placeholderId = null;

        $this->legacy->table('certificates')->orderBy('certificate_id')->chunk(self::CHUNK, function ($chunk) use (&$orphans, &$placeholderId) {
            $rows = [];
            foreach ($chunk as $c) {
                $eventId = $this->eventIds[$c->event_id] ?? null;

                if ($eventId === null) {
                    $orphans++;
                    $placeholderId ??= $this->placeholderEvent();
                    $eventId = $placeholderId;
                }

                $rows[] = [
                    'legacy_id' => $c->certificate_id,
                    'event_id' => $eventId,
                    'folio' => $c->certificate_uuid,
                    'recipient_name' => trim($c->certificate_username),
                    'recipient_email' => $this->nullIfEmpty($c->certificate_email),
                    'custom_text' => $this->nullIfEmpty($c->certificate_text),
                    'created_at' => $this->date($c->certificate_timestamp),
                    'updated_at' => $this->date($c->certificate_timestamp),
                ];
            }

            DB::table('certificates')->upsert($rows, ['legacy_id'], ['event_id', 'folio', 'recipient_name', 'recipient_email', 'custom_text', 'updated_at']);

            $this->importDeliveries($chunk);
        });

        if ($orphans > 0) {
            $this->warnings[] = "{$orphans} constancia(s) huérfana(s) asignadas al evento \"".self::PLACEHOLDER_EVENT_NAME.'".';
        }
    }

    /** Una entrega `sent` por constancia ya notificada; attempts = contador viejo. */
    private function importDeliveries($legacyChunk): void
    {
        $notified = $legacyChunk->filter(fn ($c) => (int) $c->certificate_notification > 0)->keyBy('certificate_id');

        if ($notified->isEmpty()) {
            return;
        }

        $ids = DB::table('certificates')->whereIn('legacy_id', $notified->keys())->pluck('id', 'legacy_id');
        $existing = DB::table('certificate_deliveries')->whereIn('certificate_id', $ids->values())
            ->whereNull('sent_at')->whereNull('triggered_by')->where('status', 'sent')
            ->pluck('id', 'certificate_id');
        $withAnyDelivery = DB::table('certificate_deliveries')->whereIn('certificate_id', $ids->values())
            ->distinct()->pluck('certificate_id')->flip();

        $new = [];
        foreach ($notified as $legacyId => $c) {
            $certificateId = $ids[$legacyId];
            $attempts = (int) $c->certificate_notification;

            if (isset($existing[$certificateId])) {
                DB::table('certificate_deliveries')->where('id', $existing[$certificateId])->update(['attempts' => $attempts]);

                continue;
            }

            if ($withAnyDelivery->has($certificateId)) {
                continue; // ya tiene entregas reales de la v2
            }

            $new[] = [
                'certificate_id' => $certificateId,
                'status' => 'sent',
                'attempts' => $attempts,
                'created_at' => $this->date($c->certificate_timestamp),
                'updated_at' => $this->date($c->certificate_timestamp),
            ];
        }

        if ($new) {
            DB::table('certificate_deliveries')->insert($new);
        }
    }

    private function placeholderEvent(): int
    {
        $date = $this->legacy->table('certificates')
            ->whereNotIn('event_id', array_keys($this->eventIds) ?: [-1])
            ->min('certificate_timestamp');

        $fields = [
            'user_id' => $this->adminId,
            'name' => self::PLACEHOLDER_EVENT_NAME,
            'event_date' => substr((string) ($date ?: now()->toDateString()), 0, 10),
            'body_text' => '<p>Constancias importadas cuyo evento ya no existe en el sistema anterior.</p>',
            'kind' => EventKind::Certificate->value,
            'footer_dark' => true,
            'auto_send' => false,
            'updated_at' => now(),
        ];

        $existing = DB::table('events')->where('legacy_id', 0)->value('id');

        if ($existing) {
            DB::table('events')->where('id', $existing)->update($fields);

            return (int) $existing;
        }

        return (int) DB::table('events')->insertGetId($fields + ['legacy_id' => 0, 'created_at' => now()]);
    }

    /** Compara conteos origen vs destino. */
    private function verify(int $validPivots): array
    {
        $source = [
            'users' => $this->legacy->table('accounts')->count(),
            'events' => $this->legacy->table('events')->count(),
            'signers' => $this->legacy->table('signatures')->count(),
            'certificates' => $this->legacy->table('certificates')->count(),
            'event_signer' => $validPivots,
            'deliveries' => $this->legacy->table('certificates')->where('certificate_notification', '>', 0)->count(),
        ];

        $counts = [
            'users' => DB::table('users')->whereNotNull('legacy_id')->count(),
            'events' => DB::table('events')->where('legacy_id', '>', 0)->count(),
            'signers' => DB::table('signers')->whereNotNull('legacy_id')->count(),
            'certificates' => DB::table('certificates')->whereNotNull('legacy_id')->count(),
            'event_signer' => DB::table('event_signer')->count(),
            'deliveries' => DB::table('certificate_deliveries')->whereNull('sent_at')->whereNull('triggered_by')->where('status', 'sent')->count(),
        ];

        $mismatches = [];
        foreach ($source as $key => $expected) {
            if ($counts[$key] !== $expected) {
                $mismatches[] = "{$key}: origen {$expected}, destino {$counts[$key]}";
            }
        }

        return compact('counts', 'source', 'mismatches');
    }

    private function nullIfEmpty(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function templateId(?string $filename): ?int
    {
        $filename = trim((string) $filename);

        if ($filename === '') {
            return null;
        }

        if (array_key_exists($filename, $this->templateIds)) {
            return $this->templateIds[$filename];
        }

        $template = Template::firstOrCreate(
            ['file' => 'templates/'.$filename],
            [
                'name' => Str::of($filename)->beforeLast('.')->replace(['-', '_'], ' ')->title()->toString(),
                'is_active' => true,
            ],
        );

        return $this->templateIds[$filename] = $template->id;
    }

    private function date(?string $value): string
    {
        if ($value === null || $value === '' || str_starts_with($value, '0000')) {
            return now()->toDateTimeString();
        }

        return $value;
    }
}
