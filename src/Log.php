<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager;

/**
 * Module log in /usr/local/mgr5/var/<module>.log (HITECHCLOUD_BILLMGR_LOG overrides the path).
 * Tokens, passwords and bearer headers are masked before anything is written.
 */
final class Log
{
    private string $path;

    public function __construct(private readonly string $module, ?string $path = null)
    {
        $env = getenv('HITECHCLOUD_BILLMGR_LOG');
        $this->path = $path ?? (is_string($env) && $env !== '' ? $env : '/usr/local/mgr5/var/' . $module . '.log');
    }

    public function debug(string $message): void
    {
        $this->write('DEBUG', $message);
    }

    public function info(string $message): void
    {
        $this->write('INFO', $message);
    }

    public function error(string $message): void
    {
        $this->write('ERROR', $message);
    }

    public static function redact(string $s): string
    {
        $s = (string) preg_replace('/hb(uat|ote)_[A-Za-z0-9_\-]+/', 'hb$1_***', $s);
        $s = (string) preg_replace('/(Bearer\s+)[A-Za-z0-9._\-]+/i', '$1***', $s);
        $s = (string) preg_replace('/("?(?:password|token|refresh_token|access_token|epp|auth_code)"?\s*[:=]\s*"?)[^"&\s,}]+/i', '$1***', $s);

        return $s;
    }

    private function write(string $level, string $message): void
    {
        $line = date('M j H:i:s') . ' [' . getmypid() . '] ' . $this->module . ' ' . $level . ' ' . self::redact($message) . "\n";
        @file_put_contents($this->path, $line, FILE_APPEND | LOCK_EX);
    }
}
