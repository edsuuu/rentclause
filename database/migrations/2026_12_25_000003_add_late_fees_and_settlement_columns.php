<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Domain\PaymentRequestStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pontos-base: 200 é 2%. A cobrança guarda os do contrato no dia em que nasceu.
        Schema::table('lease_terms', function (Blueprint $table): void {
            $table->unsignedSmallInteger('fine_basis_points')->default(0);
            $table->unsignedSmallInteger('monthly_interest_basis_points')->default(0);
        });

        // settled_cents é o principal já abatido, sem o estornado. Nunca passa de total_cents.
        Schema::table('charges', function (Blueprint $table): void {
            $table->unsignedSmallInteger('fine_basis_points')->default(0);
            $table->unsignedSmallInteger('monthly_interest_basis_points')->default(0);
            $table->unsignedInteger('settled_cents')->default(0);
            $table->timestamp('canceled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('canceled_by_id')->nullable()->constrained('users')->restrictOnDelete();
        });

        Schema::table('payment_requests', function (Blueprint $table): void {
            $table->string('digitable_line', 60)->nullable();
            $table->timestamp('cancel_pending_since')->nullable()->index();
        });

        // O principal abatido é o que sobra de amount_cents sem estas três partes.
        Schema::table('payments', function (Blueprint $table): void {
            $table->unsignedInteger('fine_cents')->default(0);
            $table->unsignedInteger('interest_cents')->default(0);
            $table->unsignedInteger('excess_cents')->default(0);
            $table->unsignedInteger('refunded_cents')->default(0);
            $table->string('reason')->nullable();
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->restrictOnDelete();
        });

        Schema::table('fake_charges', function (Blueprint $table): void {
            $table->string('digitable_line', 60)->nullable();
            $table->unsignedInteger('paid_cents')->default(0);
            $table->unsignedInteger('refunded_cents')->default(0);
        });

        DB::table('charges')->where('status', ChargeStatus::Paid->value)->update(['settled_cents' => DB::raw('total_cents')]);
        DB::table('fake_charges')->where('status', PaymentRequestStatus::Paid->value)->update(['paid_cents' => DB::raw('amount_cents')]);
    }

    public function down(): void
    {
        Schema::table('fake_charges', fn (Blueprint $table) => $table->dropColumn(['digitable_line', 'paid_cents', 'refunded_cents']));
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('recorded_by_id');
            $table->dropColumn(['fine_cents', 'interest_cents', 'excess_cents', 'refunded_cents', 'reason']);
        });
        Schema::table('payment_requests', function (Blueprint $table): void {
            $table->dropIndex(['cancel_pending_since']);
            $table->dropColumn(['digitable_line', 'cancel_pending_since']);
        });
        Schema::table('charges', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('canceled_by_id');
            $table->dropColumn(['fine_basis_points', 'monthly_interest_basis_points', 'settled_cents', 'canceled_at', 'cancel_reason']);
        });
        Schema::table('lease_terms', fn (Blueprint $table) => $table->dropColumn(['fine_basis_points', 'monthly_interest_basis_points']));
    }
};
