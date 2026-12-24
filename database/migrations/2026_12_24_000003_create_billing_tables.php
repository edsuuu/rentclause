<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lease_id')->constrained()->restrictOnDelete();
            $table->char('competence', 7);
            $table->date('due_on')->index();
            $table->string('status', 20)->index();
            $table->unsignedInteger('total_cents');
            $table->timestamps();
            $table->unique(['lease_id', 'competence']);
        });

        Schema::create('charge_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('charge_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('description');
            $table->integer('amount_cents');
        });

        // open_charge_id repete o charge_id enquanto a emissão está reservada ou ativa e fica nula
        // depois: é o que impede dois Pix válidos para a mesma cobrança.
        Schema::create('payment_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('charge_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('open_charge_id')->nullable()->unique();
            $table->string('provider', 20);
            $table->string('external_reference', 64)->unique();
            $table->string('provider_payment_id', 100)->nullable();
            $table->string('status', 20);
            $table->unsignedInteger('amount_cents');
            $table->date('expires_on');
            $table->text('pix_code')->nullable();
            $table->unsignedSmallInteger('attempts');
            $table->timestamp('reserved_at');
            $table->timestamps();
            $table->unique(['provider', 'provider_payment_id']);
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('charge_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_request_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('provider', 20);
            $table->string('provider_payment_id', 100)->nullable();
            $table->unsignedInteger('amount_cents');
            $table->timestamp('paid_at');
            $table->timestamps();
            $table->unique(['provider', 'provider_payment_id']);
        });

        Schema::create('payment_events', function (Blueprint $table): void {
            $table->id();
            $table->string('event_key')->unique();
            $table->string('provider', 20);
            $table->string('provider_payment_id', 100);
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('landlord_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->timestamp('issued_at');
            $table->unique(['landlord_id', 'number']);
        });

        Schema::create('fake_charges', function (Blueprint $table): void {
            $table->string('id', 40)->primary();
            $table->string('external_reference', 64)->unique();
            $table->string('status', 20);
            $table->unsignedInteger('amount_cents');
            $table->date('expires_on');
            $table->text('pix_code');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['fake_charges', 'receipts', 'payment_events', 'payments', 'payment_requests', 'charge_items', 'charges'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
