<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class XBilledResource extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'wallet_id',
        'resource_type',
        'resource_id',
        'billed_on',
    ];

    protected function casts(): array
    {
        return [
            'billed_on' => 'immutable_date',
        ];
    }
}
