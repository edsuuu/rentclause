<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('landlord_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 80);
            $table->string('street');
            $table->string('street_number', 20);
            $table->string('complement', 80)->nullable();
            $table->string('district', 80);
            $table->string('city', 80);
            $table->char('state', 2);
            $table->char('postal_code', 8);
            $table->timestamps();
        });

        Schema::create('leases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('landlord_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 30)->index();
            $table->string('guarantee_type', 20);
            $table->string('billing_mode', 20);
            $table->unsignedTinyInteger('due_day');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamp('activated_at')->nullable();
            $table->date('keys_returned_on')->nullable();
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lease_id')->constrained()->restrictOnDelete();
            $table->string('kind', 30);
            $table->string('path')->unique();
            $table->char('sha256', 64);
            $table->timestamps();
        });

        Schema::create('lease_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lease_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('status', 30);
            $table->text('content');
            $table->char('content_sha256', 64)->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('document_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['lease_id', 'number']);
        });

        Schema::create('lease_terms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lease_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->unsignedInteger('rent_cents');
            $table->unsignedInteger('condo_fee_cents')->default(0);
            $table->unsignedInteger('property_tax_cents')->default(0);
            $table->unsignedInteger('discount_cents')->default(0);
            $table->timestamps();
            $table->unique(['lease_id', 'starts_on']);
        });

        Schema::create('signatures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lease_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('role', 20);
            $table->string('name');
            $table->char('cpf', 11);
            $table->string('email');
            $table->timestamp('email_verified_at');
            $table->string('ip', 45);
            $table->string('user_agent', 500);
            $table->char('content_sha256', 64);
            $table->timestamp('signed_at');
            $table->unique(['lease_version_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['signatures', 'lease_terms', 'lease_versions', 'documents', 'leases', 'properties'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
