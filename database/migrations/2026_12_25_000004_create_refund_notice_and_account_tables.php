<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->string('reference', 150)->unique();
            $table->string('method', 20);
            $table->string('status', 20)->index();
            $table->unsignedInteger('amount_cents');
            $table->unsignedInteger('fine_cents');
            $table->unsignedInteger('interest_cents');
            $table->unsignedInteger('excess_cents');
            $table->string('reason');
            $table->foreignId('author_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('receipt_counters', function (Blueprint $table): void {
            $table->foreignId('landlord_id')->primary()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('last_number');
        });

        Schema::create('notices', function (Blueprint $table): void {
            $table->id();
            $table->string('dedupe_key', 100)->unique();
            $table->string('kind', 30);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('lease_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('charge_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('reserved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('discarded_at')->nullable();
            $table->timestamps();
            $table->index(['sent_at', 'discarded_at']);
        });

        Schema::create('payment_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('landlord_id')->unique()->constrained('users')->restrictOnDelete();
            $table->text('api_key');
            $table->char('webhook_token_hash', 64)->unique();
            $table->timestamps();
        });

        Schema::create('fake_refunds', function (Blueprint $table): void {
            $table->id();
            $table->string('fake_charge_id', 40)->index();
            $table->string('reference', 150)->unique();
            $table->unsignedInteger('amount_cents');
            $table->timestamp('refunded_at');
        });
    }

    public function down(): void
    {
        foreach (['fake_refunds', 'payment_accounts', 'notices', 'receipt_counters', 'refunds'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
