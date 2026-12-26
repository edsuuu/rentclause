<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\ContentHash;
use App\Domain\LeaseVersionStatus;
use App\Exceptions\LeaseException;
use App\Models\LeaseVersion;
use App\Models\Signature;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use JsonException;
use SensitiveParameter;
use Throwable;

final class SignVersion
{
    private const int MAX_ATTEMPTS_PER_MINUTE = 5;

    public function __construct(private readonly ActivateLease $activateLease) {}

    /**
     * Grava a assinatura e, com a última, ativa o contrato. As duas coisas ficam em transações
     * separadas: se o PDF falhar, a assinatura não se perde e a ativação pode ser repetida.
     *
     * @param  string  $contentSha256  o hash do texto que a pessoa leu: se o locador enviou outro, a assinatura não vale
     *
     * @throws LeaseException
     * @throws JsonException
     */
    public function sign(LeaseVersion $version, string $contentSha256, User $user, #[SensitiveParameter] string $password, string $ip, string $userAgent): Signature
    {
        if ($version->content_sha256 !== $contentSha256) {
            throw new LeaseException('O contrato mudou. Leia de novo antes de assinar.');
        }

        $role = $version->signatories()[$user->id] ?? null;
        if (is_null($role) || $version->status !== LeaseVersionStatus::AwaitingSignature) {
            throw new LeaseException('Este contrato não está esperando a sua assinatura.');
        }

        if (is_null($user->email_verified_at)) {
            throw new LeaseException('Confirme o seu e-mail antes de assinar. A assinatura guarda a data da confirmação.');
        }

        $this->assertPassword($user, $password);

        if (is_null($user->cpf)) {
            throw new LeaseException('Falta o CPF na sua conta.');
        }

        if (ContentHash::ofJson($version->content) !== $version->content_sha256) {
            Log::channel('leases')->error('[ERRO] conteúdo travado não confere com o hash', ['lease_version_id' => $version->id]);

            throw new LeaseException('O conteúdo deste contrato não confere com o hash gravado. A assinatura foi recusada.');
        }

        $signature = $this->store($version, $user, [
            'role' => $role,
            'name' => $user->name,
            'cpf' => $user->cpf,
            'email' => $user->email,
            'email_verified_at' => $user->email_verified_at,
            'ip' => $ip,
            'user_agent' => mb_substr($userAgent, 0, 500),
            'content_sha256' => $version->content_sha256,
            'signed_at' => BusinessClock::now(),
        ]);
        Log::channel('leases')->info('[INFO] contrato assinado', ['lease_version_id' => $version->id, 'user_id' => $user->id]);

        if ($this->activateLease->hasAllSignatures($version)) {
            $this->tryToActivate($version);
        }

        return $signature;
    }

    /**
     * Relê a versão travada: um cancelamento no mesmo instante passa antes ou depois, nunca no meio. Assinar de
     * novo devolve a assinatura que já existe.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws LeaseException
     */
    private function store(LeaseVersion $version, User $user, array $values): Signature
    {
        return DB::transaction(function () use ($version, $user, $values): Signature {
            $current = LeaseVersion::claim($version->id);
            $signature = $current->signatures()->where('user_id', $user->id)->first();
            if (! is_null($signature)) {
                return $signature;
            }

            if ($current->status !== LeaseVersionStatus::AwaitingSignature) {
                throw new LeaseException('Este contrato não está mais esperando assinatura. Abra de novo.');
            }

            return $current->signatures()->create(['user_id' => $user->id, ...$values]);
        }, 3);
    }

    /**
     * @throws LeaseException
     */
    private function assertPassword(User $user, #[SensitiveParameter] string $password): void
    {
        $key = "sign:{$user->id}";
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS_PER_MINUTE)) {
            throw new LeaseException('Muitas tentativas. Espere um minuto e tente de novo.');
        }

        if (! Hash::check($password, $user->password)) {
            RateLimiter::hit($key);

            throw new LeaseException('A senha não confere.');
        }

        RateLimiter::clear($key);
    }

    private function tryToActivate(LeaseVersion $version): void
    {
        try {
            $this->activateLease->activate($version);
        } catch (Throwable $exception) {
            Log::channel('leases')->error('[ERRO] contrato assinado por todos, mas não ativado', [
                'exception' => $exception,
                'lease_version_id' => $version->id,
            ]);
        }
    }
}
