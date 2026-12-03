<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('file');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $canonical = [
            'estandar.jpg' => 'Estándar',
            'presencial.jpg' => 'Presencial',
            'sga_constancia.jpg' => 'SGA Constancia',
            'tutorias.jpg' => 'Tutorías',
        ];

        foreach ($canonical as $file => $name) {
            DB::table('templates')->insert([
                'name' => $name,
                'file' => 'templates/'.$file,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Conserva plantillas personalizadas del sistema viejo referenciadas por eventos.
        $legacyFiles = DB::table('events')->whereNotNull('template')->distinct()->pluck('template');

        foreach ($legacyFiles as $filename) {
            if (array_key_exists($filename, $canonical)) {
                continue;
            }

            DB::table('templates')->insert([
                'name' => Str::of($filename)->beforeLast('.')->replace(['-', '_'], ' ')->title()->toString(),
                'file' => 'templates/'.$filename,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('template_id')->nullable()->after('template')->constrained('templates')->nullOnDelete();
        });

        $templateIds = DB::table('templates')->pluck('id', 'file');

        DB::table('events')->whereNotNull('template')->orderBy('id')->each(function ($event) use ($templateIds) {
            $file = 'templates/'.$event->template;
            $templateId = $templateIds[$file] ?? null;

            if ($templateId) {
                DB::table('events')->where('id', $event->id)->update(['template_id' => $templateId]);
            }
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('template');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('template', 100)->nullable();
        });

        DB::table('events')->orderBy('id')->each(function ($event) {
            if ($event->template_id) {
                $file = DB::table('templates')->where('id', $event->template_id)->value('file');
                if ($file) {
                    DB::table('events')->where('id', $event->id)->update(['template' => basename($file)]);
                }
            }
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('template_id');
        });

        Schema::dropIfExists('templates');
    }
};
