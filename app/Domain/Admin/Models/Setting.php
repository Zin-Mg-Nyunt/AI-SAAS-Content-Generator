<?php

namespace App\Domain\Admin\Models;

use Illuminate\Database\Eloquent\Model;

/** One settings group. Read and write through SettingsRepository only. */
class Setting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['value' => 'array', 'is_encrypted' => 'boolean'];
    }
}
