<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $key
 * @property string|null $value
 * @property bool $is_encrypted
 */
class Setting extends Model
{
    protected $table = 'netbox_context_settings';

    protected $guarded = [];

    protected $casts = [
        'is_encrypted' => 'boolean',
    ];
}
