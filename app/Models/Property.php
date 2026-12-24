<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Property extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    public function address(): string
    {
        $complement = is_null($this->complement) ? '' : ", {$this->complement}";
        $postalCode = preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', $this->postal_code);

        return "{$this->street}, {$this->street_number}{$complement}, {$this->district}, {$this->city}/{$this->state}, CEP {$postalCode}";
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function landlord(): BelongsTo
    {
        return $this->belongsTo(User::class, 'landlord_id');
    }
}
