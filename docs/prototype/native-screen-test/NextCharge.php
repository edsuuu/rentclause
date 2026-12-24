<?php

declare(strict_types=1);

namespace App\NativeComponents;

use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Native\Mobile\Edge\NativeComponent;

final class NextCharge extends NativeComponent
{
    public int $totalCents = 0;

    public string $dueOn = '';

    public string $pixCode = '';

    public bool $copied = false;

    public function mount(): void
    {
        $charge = Http::withToken('device-token')->get('http://127.0.0.1:4760/api/v1/tenant/next-charge')->json('data');

        $this->totalCents = $charge['total_cents'];
        $this->dueOn = $charge['due_on'];
        $this->pixCode = $charge['pix_code'];
    }

    public function copyPix(): void
    {
        $this->copied = true;
    }

    public function render(): View
    {
        return view('native.next-charge', ['total' => 'R$ '.number_format($this->totalCents / 100, 2, ',', '.')]);
    }
}
