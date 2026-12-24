<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\ChargeItemKind;
use Illuminate\Database\Eloquent\Model;

final class ChargeItem extends Model
{
    public $timestamps = false;

    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => ChargeItemKind::class];
    }
}
