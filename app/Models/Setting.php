<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Key/value row. Written only through App\Domain\Settings\SettingService. */
class Setting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];
}
