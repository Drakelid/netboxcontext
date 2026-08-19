<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\DTO;

use Illuminate\Support\Carbon;

/**
 * How old the displayed context is, and whether that is worth warning about.
 *
 * Every panel carries one of these. When NetBox is unreachable the cached data
 * keeps being shown — with its age stated plainly — rather than the page
 * losing the context altogether.
 */
final readonly class CacheFreshness
{
    public function __construct(
        public ?Carbon $lastSyncAt,
        public ?int $ageMinutes,
        public bool $isStale,
        public int $staleAfterMinutes,
        public ?string $lastSyncStatus = null,
    ) {
    }

    public static function unknown(int $staleAfterMinutes): self
    {
        return new self(null, null, true, $staleAfterMinutes);
    }

    public static function from(?Carbon $lastSyncAt, int $staleAfterMinutes, ?string $status = null): self
    {
        if ($lastSyncAt === null) {
            return new self(null, null, true, $staleAfterMinutes, $status);
        }

        $age = (int) floor($lastSyncAt->diffInMinutes(Carbon::now(), absolute: true));

        return new self($lastSyncAt, $age, $age > $staleAfterMinutes, $staleAfterMinutes, $status);
    }

    /** "2 minutes ago", "47 minutes ago", "never". */
    public function humanAge(): string
    {
        if ($this->lastSyncAt === null) {
            return 'never';
        }

        return $this->lastSyncAt->diffForHumans();
    }
}
