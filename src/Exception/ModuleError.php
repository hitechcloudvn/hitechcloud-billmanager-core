<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Exception;

use RuntimeException;
use Throwable;

/**
 * An error in the format BILLmanager expects from modules:
 * <doc><error type="..." object="..."><param name="object" .../><param name="value">...</param></error></doc>.
 * The type is looked up as msg_error_<type> in the module XML (lang section "msgerror").
 *
 * $retryable = false marks configuration problems: the running operation is switched to manual mode
 * at once instead of being retried by BILLmanager.
 */
class ModuleError extends RuntimeException
{
    public function __construct(
        public readonly string $type,
        string $message,
        public readonly string $object = '',
        public readonly bool $retryable = true,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function config(string $message): self
    {
        return new self('hitechcloud_config', $message, '', false);
    }

    public static function unsupported(string $message): self
    {
        return new self('hitechcloud_unsupported', $message, '', false);
    }

    public static function api(string $message, ?Throwable $previous = null): self
    {
        return new self('hitechcloud_api', $message, '', true, $previous);
    }

    public static function unpaid(string $message): self
    {
        return new self('hitechcloud_unpaid', $message, '', true);
    }
}
