<?php

declare(strict_types=1);

namespace App\NativeComponents;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;
use Native\Mobile\Attributes\On;
use Native\Mobile\Edge\NativeComponent;
use Native\Mobile\Events\Biometric\Completed;
use Native\Mobile\Facades\Biometrics;

final class Unlock extends NativeComponent
{
    public string $state = 'locked';

    public function unlock(): void
    {
        Biometrics::prompt()->prompt();
    }

    #[On(Completed::class)]
    public function completed(bool $success): void
    {
        if (! $success) {
            $this->state = 'denied';

            return;
        }

        try {
            Crypt::decryptString((string) Cache::get('device_token'));
            $this->state = 'open';
        } catch (DecryptException) {
            $this->state = 'signed-out';
        }
    }

    public function render(): View
    {
        return view('native.unlock');
    }
}
