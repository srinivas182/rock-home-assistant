<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'licensed' => 'boolean',
            'consent' => 'boolean',
            'consent_at' => 'datetime',
            'forwarded_at' => 'datetime',
        ];
    }
}
