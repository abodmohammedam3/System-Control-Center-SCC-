<?php

namespace App\Modules\Settings\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value', 'scope', 'updated_by'];

    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
