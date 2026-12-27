<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Cli;

/**
 * Command-line arguments that BILLmanager passes to a processing module:
 * processing/pmXXX --command open --item 42 --runningoperation 7 [--module 3] [--param p --value v] ...
 */
final class Arguments
{
    /** Long options documented for processing and registrar modules (all take a value). */
    public const OPTIONS = [
        'command', 'subcommand', 'id', 'item', 'lang', 'module', 'itemtype', 'intname', 'param', 'value',
        'runningoperation', 'level', 'addon', 'userid', 'password', 'panelkey', 'ip', 'interval', 'tld', 'searchstring',
    ];

    /** @param array<string, string> $values */
    public function __construct(private readonly array $values)
    {
    }

    /** @param list<string> $argv full argv including the script name */
    public static function parse(array $argv): self
    {
        $values = [];
        $count = count($argv);
        for ($i = 1; $i < $count; $i++) {
            $arg = $argv[$i];
            if ($arg === '-T' || $arg === '--test') {
                $values['test'] = '1';
                continue;
            }
            if (!str_starts_with($arg, '--')) {
                continue;
            }
            $name = substr($arg, 2);
            $value = null;
            if (str_contains($name, '=')) {
                [$name, $value] = explode('=', $name, 2);
            } elseif ($i + 1 < $count && !str_starts_with($argv[$i + 1], '--')) {
                $value = $argv[++$i];
            }
            if ($name === 'm') {
                $name = 'module';
            }
            if (in_array($name, self::OPTIONS, true)) {
                $values[$name] = (string) $value;
            }
        }

        return new self($values);
    }

    public function command(): string
    {
        return $this->values['command'] ?? '';
    }

    public function isSelfTest(): bool
    {
        return isset($this->values['test']);
    }

    public function int(string $name): int
    {
        return (int) ($this->values[$name] ?? 0);
    }

    public function string(string $name): string
    {
        return $this->values[$name] ?? '';
    }

    public function has(string $name): bool
    {
        return isset($this->values[$name]) && $this->values[$name] !== '';
    }
}
