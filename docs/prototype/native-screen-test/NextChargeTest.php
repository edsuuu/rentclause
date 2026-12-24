<?php

namespace Tests\Feature;

use App\NativeComponents\NextCharge;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class NextChargeTest extends TestCase
{
    public function test_shows_next_charge_from_api_and_copies_pix(): void
    {
        Http::fake(['*/api/v1/tenant/next-charge' => Http::response(['data' => ['total_cents' => 185050, 'due_on' => '10/01/2027', 'pix_code' => '000201...']])]);

        Native::test(NextCharge::class)
            ->assertSee('R$ 1.850,50')
            ->assertSee('Vence em 10/01/2027')
            ->tap('Copiar Pix')
            ->assertSet('copied', true)
            ->assertSee('Código copiado');

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer device-token'));
    }
}
