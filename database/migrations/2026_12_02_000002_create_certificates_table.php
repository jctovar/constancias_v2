<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            // Folios heredados: números de 17-18 dígitos (string). Los nuevos: UUID v4.
            $table->string('folio', 50)->unique();
            $table->string('recipient_name', 150);
            $table->string('recipient_email')->nullable();
            $table->text('custom_text')->nullable();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->timestamps();

            $table->index('recipient_name');
            $table->index('recipient_email');
            $table->index(['event_id', 'recipient_name']);
        });

        Schema::create('certificate_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('certificate_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['certificate_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_deliveries');
        Schema::dropIfExists('certificates');
    }
};
