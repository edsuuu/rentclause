<?php

namespace Tests\Feature;

use App\NativeComponents\Unlock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Native\Mobile\Events\Biometric\Completed;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class UnlockTest extends TestCase
{
    public function test_biometrics_opens_only_with_success_and_a_token_the_device_key_decrypts(): void
    {
        Cache::put('device_token', Crypt::encryptString('1|device-token'));
        $stored = Cache::get('device_token');
        $this->assertStringNotContainsString('device-token', $stored);

        Native::test(Unlock::class)
            ->assertSee('Bloqueado')
            ->tap('Desbloquear')
            ->assertNativeCalled('Biometric.Prompt')
            ->emitNative(Completed::class, ['success' => false])
            ->assertSee('Biometria negada')
            ->emitNative(Completed::class, ['success' => true])
            ->assertSee('Aberto');

        Cache::put('device_token', 'ciphertext-from-another-device-key');

        Native::test(Unlock::class)
            ->emitNative(Completed::class, ['success' => true])
            ->assertSee('Entre de novo');
    }
}
