<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\DTO;

use LibreNMS\Plugins\NetBoxContext\Enums\ComparisonStatus;
use LibreNMS\Plugins\NetBoxContext\Enums\Severity;

/**
 * One line of "does reality match NetBox".
 *
 * The values are the display forms, already formatted; the comparison itself
 * happened on normalised data inside ComparisonService. Views render these and
 * make no judgements of their own.
 */
final readonly class ComparisonResult
{
    public function __construct(
        public string $field,
        public ?string $netboxValue,
        public ?string $libreNmsValue,
        public ComparisonStatus $status,
        public Severity $severity = Severity::Info,
        public ?string $message = null,
    ) {
    }

    public static function match(string $field, ?string $netbox, ?string $librenms): self
    {
        return new self($field, $netbox, $librenms, ComparisonStatus::Match);
    }

    public static function mismatch(
        string $field,
        ?string $netbox,
        ?string $librenms,
        string $message,
        Severity $severity = Severity::Warning,
    ): self {
        return new self($field, $netbox, $librenms, ComparisonStatus::Mismatch, $severity, $message);
    }

    public static function unknown(string $field, ?string $netbox, ?string $librenms, ?string $message = null): self
    {
        return new self($field, $netbox, $librenms, ComparisonStatus::Unknown, Severity::Info, $message);
    }

    public function isMismatch(): bool
    {
        return $this->status === ComparisonStatus::Mismatch;
    }

    public function display(?string $value): string
    {
        return $value === null || $value === '' ? "\u{2014}" : $value;
    }
}
