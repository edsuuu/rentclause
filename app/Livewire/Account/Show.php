<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Domain\Cpf;
use App\Exceptions\AccountException;
use App\Models\Consent;
use App\Models\User;
use App\Services\Privacy\DeleteAccount;
use App\Services\Privacy\RecordConsent;
use App\Support\BusinessClock;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;
use Throwable;

/**
 * Os dados da pessoa: o que ela aceitou, baixar tudo e apagar a conta.
 */
final class Show extends Component
{
    private const int MAX_PASSWORD_ATTEMPTS = 5;

    public string $password = '';

    public bool $confirmed = false;

    public string $notice = '';

    public function acceptPrivacy(RecordConsent $recordConsent): void
    {
        $recordConsent->accept($this->user());
        $this->notice = 'Aceite guardado.';
    }

    /**
     * @throws Throwable
     */
    public function delete(DeleteAccount $deleteAccount): void
    {
        $user = $this->user();
        $this->validate(['confirmed' => ['accepted'], 'password' => ['required', 'string']]);
        $key = "delete-account:{$user->id}";
        if (RateLimiter::tooManyAttempts($key, self::MAX_PASSWORD_ATTEMPTS)) {
            $this->addError('password', 'Muitas tentativas. Espere alguns minutos.');

            return;
        }
        if (! Hash::check($this->password, $user->password)) {
            RateLimiter::hit($key, 300);
            $this->reset('password');
            $this->addError('password', 'A senha não confere.');

            return;
        }

        try {
            $deleteAccount->delete($user);
        } catch (AccountException $exception) {
            $this->reset('password');
            $this->addError('delete', $exception->getMessage());

            return;
        }

        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();
        session()->flash('status', 'A sua conta foi apagada.');
        $this->redirectRoute('login');
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    public function render(DeleteAccount $deleteAccount): View
    {
        $user = $this->user();
        $currentVersion = RecordConsent::currentVersion();
        $consents = Consent::query()->where('user_id', $user->id)->latest('id')->get();

        return view('livewire.account.show', [
            'name' => $user->name,
            'cpf' => is_null($user->cpf) ? null : Cpf::format($user->cpf),
            'email' => $user->email,
            'currentVersion' => RecordConsent::label($currentVersion),
            'needsConsent' => ! $consents->contains('text_version', $currentVersion),
            'consents' => $consents->map(fn (Consent $consent): array => [
                'version' => RecordConsent::label($consent->text_version),
                'at' => $consent->accepted_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y \à\s H:i'),
            ])->all(),
            'refusal' => $deleteAccount->refusal($user),
            'retentionYears' => (int) config('rentclause.privacy.retention_years'),
        ]);
    }
}
