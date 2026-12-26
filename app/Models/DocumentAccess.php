<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\DocumentKind;
use Illuminate\Database\Eloquent\Model;

final class DocumentAccess extends Model
{
    public $timestamps = false;

    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => DocumentKind::class,
            'accessed_at' => 'immutable_datetime',
        ];
    }
}
