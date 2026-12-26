<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * A conta do locador no provedor real. A chave fica cifrada com a APP_KEY; do token do aviso, só o hash.
 */
#[Hidden(['api_key', 'webhook_token_hash'])]
final class PaymentAccount extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['api_key' => 'encrypted'];
    }
}
