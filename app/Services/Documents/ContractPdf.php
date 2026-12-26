<?php

declare(strict_types=1);

namespace App\Services\Documents;

use App\Domain\Cpf;
use App\Domain\LeaseVersionKind;
use App\Models\LeaseVersion;
use App\Models\Signature;
use App\Support\BusinessClock;
use JsonException;

final class ContractPdf
{
    public function __construct(private readonly PdfRenderer $renderer) {}

    /**
     * @throws JsonException
     */
    public function render(LeaseVersion $version): string
    {
        return $this->renderer->render(view('pdf.contract', [
            'view' => self::view($version),
            'version' => $version,
            'contract' => $version->contract(),
            'signatures' => $this->trail($version),
        ]));
    }

    /**
     * O mesmo modelo na tela e no PDF.
     */
    public static function view(LeaseVersion $version): string
    {
        return $version->kind === LeaseVersionKind::Addendum ? 'contracts.addendum' : 'contracts.template';
    }

    /**
     * A trilha de quem assinou, a mesma na tela e no PDF.
     *
     * @return array<int, array<string, string>>
     */
    public function trail(LeaseVersion $version): array
    {
        return $version->signatures()->get()->map(fn (Signature $signature): array => [
            'role' => $signature->role->label(),
            'name' => $signature->name,
            'cpf' => Cpf::format($signature->cpf),
            'email' => $signature->email,
            'email_verified_at' => $signature->email_verified_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y H:i:s'),
            'signed_at' => $signature->signed_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y H:i:s'),
            'signed_at_utc' => $signature->signed_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'ip' => $signature->ip,
            'user_agent' => $signature->user_agent,
            'content_sha256' => $signature->content_sha256,
        ])->all();
    }
}
