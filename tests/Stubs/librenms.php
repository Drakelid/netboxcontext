<?php

declare(strict_types=1);

/**
 * Minimal stand-ins for the LibreNMS classes this package integrates with.
 *
 * Loaded by tests/bootstrap.php only when the real LibreNMS application is not
 * on the autoloader. They carry exactly the columns and methods the plugin
 * reads, which keeps the integration surface visible and small: if the plugin
 * starts depending on something more, the stub has to grow to say so.
 */

namespace App\Models {
    use Illuminate\Database\Eloquent\Model;
    use Illuminate\Database\Eloquent\Relations\BelongsTo;

    class Device extends Model
    {
        protected $table = 'devices';

        protected $primaryKey = 'device_id';

        public $timestamps = false;

        protected $guarded = [];

        protected $casts = ['status' => 'boolean', 'disabled' => 'boolean', 'ignore' => 'boolean'];

        public function displayName(): string
        {
            return (string) ($this->sysName ?: $this->hostname);
        }
    }

    class Port extends Model
    {
        protected $table = 'ports';

        protected $primaryKey = 'port_id';

        public $timestamps = false;

        protected $guarded = [];

        protected $casts = ['deleted' => 'boolean', 'ignore' => 'boolean', 'disabled' => 'boolean'];

        /** @return BelongsTo<Device, $this> */
        public function device(): BelongsTo
        {
            return $this->belongsTo(Device::class, 'device_id', 'device_id');
        }
    }

    /**
     * Authenticatable user with the two role/permission methods the plugin's
     * gate definitions probe for. The real LibreNMS User gets these from
     * Spatie's HasRoles trait.
     */
    class User extends \Illuminate\Foundation\Auth\User
    {
        protected $table = 'users';

        protected $primaryKey = 'user_id';

        public $timestamps = false;

        protected $guarded = [];

        /** @var array<int, string> */
        private array $grantedRoles = [];

        /** @var array<int, string> */
        private array $grantedPermissions = [];

        public function hasRole(string $role): bool
        {
            return in_array($role, $this->grantedRoles, true);
        }

        public function hasPermissionTo(string $permission): bool
        {
            return in_array($permission, $this->grantedPermissions, true);
        }

        /** @param  array<int, string>  $roles */
        public function grantRoles(array $roles): static
        {
            $this->grantedRoles = $roles;

            return $this;
        }

        /** @param  array<int, string>  $permissions */
        public function grantPermissions(array $permissions): static
        {
            $this->grantedPermissions = $permissions;

            return $this;
        }
    }
}
