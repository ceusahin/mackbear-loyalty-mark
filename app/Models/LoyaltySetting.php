<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltySetting extends Model
{
    protected $guarded = ['id'];

    public static function current(): self
    {
        return static::findOrFail(1);
    }

    public static function lock(): self
    {
        return static::whereKey(1)->lockForUpdate()->firstOrFail();
    }
}
