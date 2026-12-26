<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * O aviso de saída do locatário, com a conta que ele viu antes de confirmar.
 */
final class ExitRequest extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requested_on' => 'immutable_date',
            'leaves_on' => 'immutable_date',
            'is_job_transfer' => 'boolean',
            'withdrawn_at' => 'immutable_datetime',
        ];
    }
}
