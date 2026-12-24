<?php

declare(strict_types=1);

use App\Models\Charge;
use App\Models\Lease;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

test('os dados de demonstração entram uma vez só, com um contrato ativo e cobrado', function (): void {
    Storage::fake('local');
    $this->seed();
    $counts = fn (): array => [User::query()->count(), Lease::query()->count(), Charge::query()->count()];
    $before = $counts();
    $this->seed();

    expect($counts())->toBe($before)
        ->and(Lease::query()->sole()->status->value)->toBe('active')
        ->and(Charge::query()->count())->toBe(2)
        ->and(User::query()->where('email', 'not like', '%@example.com')->count())->toBe(0);
});
