<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Enums;

enum SyncStatus: string
{
    case Running = 'running';
    case Success = 'success';
    case Partial = 'partial';
    case Failed = 'failed';

    /**
     * Only a run that finished every page of its dataset may be used to decide
     * that objects NetBox did not return are gone. Partial and failed runs say
     * nothing about the objects they never reached.
     */
    public function permitsReconciliation(): bool
    {
        return $this === self::Success;
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function cssClass(): string
    {
        return match ($this) {
            self::Success => 'text-success',
            self::Partial => 'text-warning',
            self::Failed => 'text-danger',
            self::Running => 'text-info',
        };
    }
}
