<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * LibreNMS's discovered neighbour table, read-only.
 *
 * This is the one table the plugin reads that it does not own. LibreNMS's
 * discovery writes it from LLDP, CDP and friends; nothing here ever writes
 * back, which is why there is no fillable list and no save path — v1 does not
 * modify LibreNMS, and a topology comparison is no reason to start.
 *
 * Modelled here rather than through App\Models\Link so the columns the plugin
 * depends on are written down in the plugin, and so the standalone test suite
 * can create the same slice without LibreNMS present. `links` carries no
 * timestamps in LibreNMS's schema.
 *
 * @property int $id
 * @property bool $active
 * @property int|null $local_port_id
 * @property int $local_device_id
 * @property string|null $protocol
 * @property string|null $remote_hostname
 * @property int|null $remote_device_id
 * @property string|null $remote_port
 * @property int|null $remote_port_id
 * @property string|null $remote_platform
 * @property string|null $remote_version
 */
class DiscoveredLink extends Model
{
    protected $table = 'links';

    public $timestamps = false;

    protected $casts = [
        'active' => 'boolean',
        'local_port_id' => 'integer',
        'local_device_id' => 'integer',
        'remote_device_id' => 'integer',
        'remote_port_id' => 'integer',
    ];

    /**
     * LibreNMS stores an unmonitored neighbour as remote_device_id 0 rather
     * than null, so "is the far end a device we know?" is not a null check.
     */
    public function remoteDeviceId(): ?int
    {
        $id = $this->remote_device_id;

        return $id === null || $id === 0 ? null : $id;
    }
}
