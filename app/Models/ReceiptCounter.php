<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * O último número de recibo de cada locador.
 */
final class ReceiptCounter extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'landlord_id';

    /** @var array<int, string> */
    protected $guarded = [];
}
