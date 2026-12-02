<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('name', 200);
            $table->date('event_date')->index();
            $table->string('contact_email')->nullable();
            $table->longText('body_text');
            $table->string('template', 100)->nullable();
            $table->boolean('footer_dark')->default(true);
            $table->unsignedTinyInteger('kind')->default(1);
            $table->boolean('auto_send')->default(false);
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->timestamps();

            $table->index('name');
        });

        Schema::create('signers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('job_title', 150);
            $table->string('email')->nullable();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('event_signer', function (Blueprint $table) {
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('signer_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->primary(['event_id', 'signer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_signer');
        Schema::dropIfExists('signers');
        Schema::dropIfExists('events');
    }
};
