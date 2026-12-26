<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // open_lease_id é a vaga: a chave única deixa um só pedido em aberto por contrato.
        Schema::create('exit_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lease_id')->constrained()->restrictOnDelete();
            $table->foreignId('open_lease_id')->nullable()->unique()->constrained('leases')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('requested_on');
            $table->date('leaves_on');
            $table->boolean('is_job_transfer')->default(false);
            $table->unsignedInteger('fine_cents');
            $table->unsignedInteger('missing_notice_cents');
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
        });

        // Saldo negativo é valor a devolver ao locatário. O conteúdo e o hash mudam só quando o locador reenvia.
        Schema::create('settlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lease_id')->unique()->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->text('content')->nullable();
            $table->char('content_sha256', 64)->nullable();
            $table->integer('balance_cents')->nullable();
            $table->foreignId('document_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->string('answer_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settlements');
        Schema::dropIfExists('exit_requests');
    }
};
