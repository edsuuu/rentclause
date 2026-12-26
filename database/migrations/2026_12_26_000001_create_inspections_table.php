<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lease_id')->constrained()->restrictOnDelete();
            $table->string('kind', 10);
            $table->unsignedInteger('revision')->default(0);
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('landlord_accepted_at')->nullable();
            $table->timestamp('tenant_accepted_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();
            $table->unique(['lease_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspections');
    }
};
