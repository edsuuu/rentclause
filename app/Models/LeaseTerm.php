<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LeaseTerm extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * Aluguel e encargos de um mês inteiro.
     */
    public function monthCents(): int
    {
        return $this->rent_cents + $this->condo_fee_cents + $this->property_tax_cents - $this->discount_cents;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date'];
    }
}
