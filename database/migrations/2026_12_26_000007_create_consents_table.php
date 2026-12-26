<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('text_version', 20);
            $table->timestamp('accepted_at');
            $table->unique(['user_id', 'text_version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consents');
    }
};
