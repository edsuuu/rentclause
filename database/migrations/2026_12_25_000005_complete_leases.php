<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // O fiador e o que ele declara. A garantia continua numa coluna só, guarantee_type.
        Schema::table('leases', function (Blueprint $table): void {
            $table->foreignId('guarantor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('guarantor_marital_status', 20)->nullable();
            $table->string('guarantor_property_regime', 30)->nullable();
            $table->foreignId('guarantor_spouse_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('is_spouse_waived')->default(false);

            $table->string('end_reason', 20)->nullable();
            $table->string('end_basis', 10)->nullable();
            $table->date('exit_noticed_on')->nullable();
            $table->boolean('is_job_transfer')->default(false);
            $table->foreignId('ended_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('ended_at')->nullable();
        });

        Schema::table('lease_versions', function (Blueprint $table): void {
            $table->string('kind', 20)->default('contract');
            $table->string('closed_reason')->nullable();
            $table->foreignId('closed_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at')->nullable();
        });

        // Só o reajuste preenche: percentual em pontos-base (pode ser negativo), autor e termo em PDF.
        Schema::table('lease_terms', function (Blueprint $table): void {
            $table->integer('adjustment_basis_points')->nullable();
            $table->foreignId('adjusted_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('document_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::table('invitations', function (Blueprint $table): void {
            $table->string('role', 20)->default('tenant');
        });
    }

    public function down(): void
    {
        Schema::table('invitations', fn (Blueprint $table) => $table->dropColumn('role'));
        Schema::table('lease_terms', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('document_id');
            $table->dropConstrainedForeignId('adjusted_by_id');
            $table->dropColumn('adjustment_basis_points');
        });
        Schema::table('lease_versions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('closed_by_id');
            $table->dropColumn(['kind', 'closed_reason', 'closed_at']);
        });
        Schema::table('leases', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('ended_by_id');
            $table->dropConstrainedForeignId('guarantor_spouse_id');
            $table->dropConstrainedForeignId('guarantor_id');
            $table->dropColumn([
                'guarantor_marital_status', 'guarantor_property_regime', 'is_spouse_waived',
                'end_reason', 'end_basis', 'exit_noticed_on', 'is_job_transfer', 'ended_at',
            ]);
        });
    }
};
