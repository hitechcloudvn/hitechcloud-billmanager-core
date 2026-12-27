<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Billing;

use HiTechCloud\BillManager\Exception\ModuleError;
use HiTechCloud\BillManager\Log;
use HiTechCloud\BillManager\Xml\Xml;
use SimpleXMLElement;

/** Runs /usr/local/mgr5/sbin/mgrctl without a shell (arguments are passed as an array). */
final class Mgrctl
{
    public const DEFAULT_PATH = '/usr/local/mgr5/sbin/mgrctl';

    private string $path;

    public function __construct(?string $path = null, private readonly ?Log $log = null)
    {
        $env = getenv('HITECHCLOUD_MGRCTL');
        $this->path = $path ?? (is_string($env) && $env !== '' ? $env : self::DEFAULT_PATH);
    }

    /** @param array<string, string|int> $params */
    public function call(string $function, array $params = []): SimpleXMLElement
    {
        $cmd = [$this->path, '-m', 'billmgr', '-o', 'xml', $function];
        foreach ($params as $k => $v) {
            $cmd[] = $k . '=' . $v;
        }
        $this->log?->debug('mgrctl ' . $function . ' ' . implode(' ', array_keys($params)));
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            throw new ModuleError('hitechcloud_mgrctl', 'Cannot run ' . $this->path . '.');
        }
        fclose($pipes[0]);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        $doc = Xml::parse($out === '' ? Xml::EMPTY_DOC : $out);
        if (isset($doc->error)) {
            $type = (string) ($doc->error['type'] ?? 'error');
            $msg = trim((string) ($doc->error->msg ?? '')) ?: trim(strip_tags((string) $doc->error->asXML()));
            throw new ModuleError('hitechcloud_mgrctl', 'BILLmanager function ' . $function . ' failed: ' . $type . ($msg !== '' ? ' (' . $msg . ')' : ''));
        }
        if ($code !== 0 && trim($out) === '') {
            throw new ModuleError('hitechcloud_mgrctl', 'BILLmanager function ' . $function . ' failed with exit code ' . $code . ': ' . trim($err));
        }

        return $doc;
    }
}
