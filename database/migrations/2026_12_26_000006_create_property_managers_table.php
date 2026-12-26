<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_managers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('landlord_id')->constrained('users')->restrictOnDelete();
            $table->string('email');
            $table->foreignId('manager_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->boolean('can_view_finances')->default(false);
            $table->boolean('can_handle_maintenance')->default(false);
            $table->boolean('can_manage_leases')->default(false);
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['landlord_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_managers');
    }
};
