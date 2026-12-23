<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsageDaily extends Model
{
    protected $table = 'usage_daily';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['day' => 'date', 'cost_usd' => 'decimal:5'];
    }
}
