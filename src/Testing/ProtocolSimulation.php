<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Testing;

use PDO;
use RuntimeException;

/**
 * Runs a module executable the way BILLmanager does (processing/pmXXX --command ... --item ...), against
 * a simulated BILLmanager (SQLite database with the BILLmanager columns + testing/fake-mgrctl) and a stateful
 * mock of the HiTechCloud User API (testing/mock-api.php served by php -S). No network, no BILLmanager.
 *
 * HITECHCLOUD_TEST_PHP selects the PHP binary (default: the one running the tests).
 */
final class ProtocolSimulation
{
    public const MODULE_ID = 3;

    private string $dir;
    private string $php;
    private int $port;
    /** @var resource|null */
    private $server = null;
    private PDO $db;
    /** @var array<int|string, array<string, string>> */
    private array $modules = [];

    /** @param array<string, string> $moduleParams */
    public function __construct(private readonly string $entry, array $moduleParams = [])
    {
        $this->php = (string) (getenv('HITECHCLOUD_TEST_PHP') ?: PHP_BINARY);
        $this->dir = sys_get_temp_dir() . '/hitechcloud-billmgr-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0700, true);
        $this->port = self::freePort();
        $testing = dirname(__DIR__, 2) . '/testing';
        $this->db = new PDO('sqlite:' . $this->dir . '/billmgr.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->db->exec((string) file_get_contents($testing . '/schema.sql'));
        file_put_contents($this->dir . '/api.json', '{}');
        file_put_contents($this->dir . '/calls.jsonl', '');
        file_put_contents($this->dir . '/mgrctl', "#!/bin/sh\nexec " . escapeshellarg($this->php) . ' ' . escapeshellarg($testing . '/fake-mgrctl') . " \"\$@\"\n");
        chmod($this->dir . '/mgrctl', 0700);
        $this->setModule(self::MODULE_ID, $moduleParams + [
            'environment' => 'ote', 'token' => 'hbuat_test', 'pay_with_credit' => 'on', 'base_url' => 'http://127.0.0.1:' . $this->port . '/api',
        ]);
        $this->server = proc_open(
            [$this->php, '-S', '127.0.0.1:' . $this->port, $testing . '/mock-api.php'],
            [0 => ['pipe', 'r'], 1 => ['file', $this->dir . '/server.log', 'a'], 2 => ['file', $this->dir . '/server.log', 'a']],
            $pipes,
            null,
            $this->env()
        ) ?: null;
        $this->waitForServer();
        $this->db->exec("INSERT INTO country (id, name, iso2) VALUES (230, 'Viet Nam', 'VN')");
    }

    public function __destruct()
    {
        $this->stop();
    }

    public function stop(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
            $this->server = null;
        }
        if (is_dir($this->dir) && getenv('HITECHCLOUD_TEST_KEEP') === false) {
            foreach ((array) glob($this->dir . '/*') as $f) {
                @unlink((string) $f);
            }
            @rmdir($this->dir);
        }
    }

    public function baseUrl(): string
    {
        return 'http://127.0.0.1:' . $this->port . '/api';
    }

    /** @param array<string, string> $params */
    public function setModule(int $id, array $params): void
    {
        $this->modules[$id] = $params + ($this->modules[$id] ?? []);
        file_put_contents($this->dir . '/modules.json', (string) json_encode($this->modules));
    }

    /** @param array<string, string> $params pricelistparam values */
    public function addTariff(int $id, string $itemtype, string $intname = '', array $params = []): void
    {
        $type = $this->db->query('SELECT id FROM itemtype WHERE intname = ' . $this->db->quote($itemtype))->fetchColumn();
        if ($type === false) {
            $this->db->prepare('INSERT INTO itemtype (intname) VALUES (?)')->execute([$itemtype]);
            $type = $this->db->lastInsertId();
        }
        $this->db->prepare('INSERT INTO pricelist (id, name, intname, itemtype) VALUES (?, ?, ?, ?)')->execute([$id, 'Tariff ' . $id, $intname, $type]);
        foreach ($params as $k => $v) {
            $this->db->prepare('INSERT INTO pricelistparam (pricelist, intname, value) VALUES (?, ?, ?)')->execute([$id, $k, $v]);
        }
    }

    /** @param array<string, string> $params itemparam values */
    public function addService(int $item, int $tariff, int $period = 1, array $params = [], string $expire = '2027-01-27'): void
    {
        $this->db->prepare('INSERT INTO item (id, pricelist, account, period, processingmodule, status, expiredate) VALUES (?, ?, 1, ?, ?, 5, ?)')
            ->execute([$item, $tariff, $period, self::MODULE_ID, $expire]);
        foreach ($params as $k => $v) {
            $this->db->prepare('INSERT INTO itemparam (item, intname, value) VALUES (?, ?, ?)')->execute([$item, $k, $v]);
        }
        $this->db->prepare('INSERT INTO runningoperation (id, item, trycount) VALUES (?, ?, 0)')->execute([$item + 1000, $item]);
    }

    /**
     * @param list<string> $types contact types (owner, admin, tech, bill)
     * @param array<string, string> $params service_profileparam values
     */
    public function addDomainContact(int $item, int $profile, array $types, array $params): void
    {
        $this->db->prepare('INSERT INTO service_profile (id, profiletype, name, account) VALUES (?, 1, ?, 1)')->execute([$profile, 'Contact ' . $profile]);
        foreach ($params as $k => $v) {
            $this->db->prepare('INSERT INTO service_profileparam (service_profile, intname, value) VALUES (?, ?, ?)')->execute([$profile, $k, $v]);
        }
        foreach ($types as $t) {
            $this->db->prepare('INSERT INTO service_profile2item (service_profile, item, type) VALUES (?, ?, ?)')->execute([$profile, $item, $t]);
        }
    }

    public function sql(string $sql): void
    {
        $this->db->exec($sql);
    }

    /**
     * Runs the module like BILLmanager: --command <command> [--item N --runningoperation N+1000] plus extra arguments.
     *
     * @param array<string, string|int> $extra
     * @return array{0: int, 1: string}
     * @phpstan-impure
     */
    public function run(string $command, ?int $item = null, array $extra = [], string $stdin = ''): array
    {
        $cmd = [$this->php, $this->entry, '--command', $command];
        if ($item !== null) {
            array_push($cmd, '--item', (string) $item, '--runningoperation', (string) ($item + 1000));
        }
        foreach ($extra as $k => $v) {
            array_push($cmd, '--' . $k, (string) $v);
        }
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $this->env());
        if (!is_resource($proc)) {
            throw new RuntimeException('cannot run ' . $this->entry);
        }
        fwrite($pipes[0], $stdin);
        fclose($pipes[0]);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($err !== '') {
            $out .= "\n[stderr] " . $err;
        }

        return [$code, $out];
    }

    /** @return list<array{func: string, params: array<string, string>}> */
    public function mgrctlCalls(): array
    {
        $out = [];
        foreach (file($this->dir . '/calls.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $out[] = json_decode($line, true);
        }

        return $out;
    }

    /** @return list<string> function names called through mgrctl, without the read-only ones */
    public function completionCalls(): array
    {
        return array_values(array_filter(
            array_map(static fn (array $c): string => $c['func'], $this->mgrctlCalls()),
            static fn (string $f): bool => !in_array($f, ['processing.edit', 'paramlist'], true)
        ));
    }

    /** @return array<string, mixed> mock API state (services, domains, invoices, requests) */
    public function api(): array
    {
        return json_decode((string) file_get_contents($this->dir . '/api.json'), true) ?: [];
    }

    /** @param array<string, mixed> $patch */
    public function patchApi(array $patch): void
    {
        file_put_contents($this->dir . '/api.json', (string) json_encode($patch + $this->api()));
    }

    /** @return list<string> "METHOD /path" of the User API requests */
    public function apiCalls(): array
    {
        return array_map(static fn (array $r): string => $r['method'] . ' ' . $r['path'], $this->api()['requests'] ?? []);
    }

    /** @return array<string, mixed> */
    public function item(int $id): array
    {
        $st = $this->db->prepare('SELECT * FROM item WHERE id = ?');
        $st->execute([$id]);

        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, string> */
    public function itemParams(int $id): array
    {
        $st = $this->db->prepare('SELECT intname, value FROM itemparam WHERE item = ?');
        $st->execute([$id]);

        return $st->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    }

    public function log(): string
    {
        return (string) @file_get_contents($this->dir . '/module.log');
    }

    /** @return array<string, string> */
    private function env(): array
    {
        $only = getenv('HITECHCLOUD_ONLY_HOST');

        return (is_string($only) && $only !== '' ? ['HITECHCLOUD_ONLY_HOST' => $only] : []) + [
            'PATH' => (string) getenv('PATH'),
            'HOME' => sys_get_temp_dir(),
            'HITECHCLOUD_MGRCTL' => $this->dir . '/mgrctl',
            'HITECHCLOUD_BILLMGR_DSN' => 'sqlite:' . $this->dir . '/billmgr.sqlite',
            'HITECHCLOUD_BILLMGR_LOG' => $this->dir . '/module.log',
            'FAKE_BILLMGR_DSN' => 'sqlite:' . $this->dir . '/billmgr.sqlite',
            'FAKE_BILLMGR_MODULES' => $this->dir . '/modules.json',
            'FAKE_BILLMGR_CALLS' => $this->dir . '/calls.jsonl',
            'MOCK_API_STATE' => $this->dir . '/api.json',
        ];
    }

    private function waitForServer(): void
    {
        for ($i = 0; $i < 100; $i++) {
            $s = @fsockopen('127.0.0.1', $this->port, $errno, $errstr, 0.1);
            if ($s !== false) {
                fclose($s);

                return;
            }
            usleep(50000);
        }
        throw new RuntimeException('mock API did not start: ' . @file_get_contents($this->dir . '/server.log'));
    }

    private static function freePort(): int
    {
        $sock = stream_socket_server('tcp://127.0.0.1:0');
        if ($sock === false) {
            throw new RuntimeException('no free port');
        }
        $name = (string) stream_socket_get_name($sock, false);
        fclose($sock);

        return (int) substr($name, strrpos($name, ':') + 1);
    }
}
