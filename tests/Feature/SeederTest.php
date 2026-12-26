<?php

declare(strict_types=1);

use App\Models\Charge;
use App\Models\Lease;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

test('os dados de demonstração entram uma vez só, com contratos em cada momento da vida', function (): void {
    Storage::fake('local');
    $this->seed();
    $counts = fn (): array => [User::query()->count(), Lease::query()->count(), Charge::query()->count()];
    $before = $counts();
    $this->seed();

    expect($counts())->toBe($before)
        ->and(Lease::query()->orderBy('id')->get()->map(fn (Lease $lease): string => $lease->status->value)->all())->toBe(['active', 'active', 'ended', 'draft', 'awaiting_signature'])
        ->and(Lease::query()->orderBy('id')->firstOrFail()->charges()->count())->toBe(2)
        ->and(Lease::query()->where('status', 'ended')->sole()->settlement()->firstOrFail()->status->value)->toBe('unanswered')
        ->and(User::query()->where('email', 'not like', '%@example.com')->count())->toBe(0);
});
