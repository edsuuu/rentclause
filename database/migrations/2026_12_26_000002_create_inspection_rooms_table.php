<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspection_rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['inspection_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_rooms');
    }
};
