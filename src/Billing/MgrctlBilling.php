<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Billing;

use HiTechCloud\BillManager\Exception\ModuleError;
use PDO;
use SimpleXMLElement;

/**
 * Production bridge: reads the BILLmanager database (tables item, itemparam, pricelist, pricelistparam,
 * itemtype, service_profile*, country, runningoperation) like ISPsystem's own PHP example, and calls
 * BILLmanager functions through mgrctl. Module settings come from processing.edit, which returns
 * encrypted parameters decrypted.
 *
 * The database connection is taken from "mgrctl paramlist" (DBHost, DBUser, DBPassword, DBName, DBSocket).
 * HITECHCLOUD_BILLMGR_DSN overrides it (used by the protocol simulation tests with SQLite).
 */
final class MgrctlBilling implements Billing
{
    private ?PDO $pdo = null;

    public function __construct(private readonly Mgrctl $mgrctl, ?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    public function item(int $item): array
    {
        $row = $this->one(
            'SELECT i.id, i.pricelist, i.lastpricelist, i.period, i.status, i.expiredate, i.processingmodule, i.account, t.intname AS itemtype '
            . 'FROM item i LEFT JOIN pricelist p ON p.id = i.pricelist LEFT JOIN itemtype t ON t.id = p.itemtype WHERE i.id = ?',
            [$item]
        );
        if ($row === null) {
            throw new ModuleError('hitechcloud_billing', 'Service ' . $item . ' does not exist in BILLmanager.', '', false);
        }

        return $row;
    }

    public function itemParams(int $item): array
    {
        return $this->pairs('SELECT intname, value FROM itemparam WHERE item = ?', [$item]);
    }

    public function pricelist(int $pricelist): array
    {
        return $this->one('SELECT id, name, intname, itemtype FROM pricelist WHERE id = ?', [$pricelist]) ?? [];
    }

    public function pricelistParams(int $pricelist): array
    {
        return $this->pairs('SELECT intname, value FROM pricelistparam WHERE pricelist = ?', [$pricelist]);
    }

    public function moduleParams(int $module): array
    {
        $doc = $this->mgrctl->call('processing.edit', ['elid' => $module]);
        $out = [];
        foreach ($doc->children() as $child) {
            if ($child->count() === 0) {
                $out[$child->getName()] = trim((string) $child);
            }
        }

        return $out;
    }

    public function domainContacts(int $item, int $module): array
    {
        $rows = $this->all(
            'SELECT sp2i.service_profile, sp2i.type, sp2p.externalid, sp2p.externalpassword FROM service_profile2item sp2i '
            . 'LEFT JOIN service_profile2processingmodule sp2p ON sp2p.service_profile = sp2i.service_profile AND sp2p.type = sp2i.type AND sp2p.processingmodule = ? '
            . 'WHERE sp2i.item = ?',
            [$module, $item]
        );
        $out = [];
        foreach ($rows as $row) {
            $contact = [
                'service_profile' => (string) $row['service_profile'],
                'externalid' => (string) ($row['externalid'] ?? ''),
                'externalpassword' => (string) ($row['externalpassword'] ?? ''),
            ];
            $contact += $this->pairs('SELECT intname, value FROM service_profileparam WHERE service_profile = ?', [(int) $row['service_profile']]);
            $out[(string) $row['type']] = $contact;
        }

        return $out;
    }

    public function countryIso2(int $countryId): ?string
    {
        $row = $this->one('SELECT iso2 FROM country WHERE id = ?', [$countryId]);

        return $row === null || ($row['iso2'] ?? '') === '' ? null : strtoupper((string) $row['iso2']);
    }

    public function runningOperationTries(int $runningOperation): int
    {
        try {
            $row = $this->one('SELECT trycount FROM runningoperation WHERE id = ?', [$runningOperation]);
        } catch (\PDOException) {
            return 0;
        }

        return (int) ($row['trycount'] ?? 0);
    }

    public function call(string $function, array $params = []): SimpleXMLElement
    {
        return $this->mgrctl->call($function, $params);
    }

    private function pdo(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }
        $dsn = getenv('HITECHCLOUD_BILLMGR_DSN');
        if (is_string($dsn) && $dsn !== '') {
            return $this->pdo = new PDO($dsn, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        }
        $p = ['DBHost' => 'localhost', 'DBUser' => 'root', 'DBPassword' => '', 'DBName' => 'billmgr', 'DBSocket' => ''];
        foreach ($this->mgrctl->call('paramlist')->xpath('//elem/*') ?: [] as $node) {
            $p[$node->getName()] = trim((string) $node);
        }
        $dsn = 'mysql:dbname=' . $p['DBName'] . ';charset=utf8mb4;' . ($p['DBSocket'] !== '' ? 'unix_socket=' . $p['DBSocket'] : 'host=' . $p['DBHost']);

        return $this->pdo = new PDO($dsn, $p['DBUser'], $p['DBPassword'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
    }

    /**
     * @param list<int|string> $args
     * @return array<string, string|null>|null
     */
    private function one(string $sql, array $args): ?array
    {
        return $this->all($sql, $args)[0] ?? null;
    }

    /**
     * @param list<int|string> $args
     * @return list<array<string, string|null>>
     */
    private function all(string $sql, array $args): array
    {
        $st = $this->pdo()->prepare($sql);
        $st->execute($args);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[] = array_map(static fn ($v): ?string => $v === null ? null : (string) $v, $row);
        }

        return $out;
    }

    /**
     * @param list<int|string> $args
     * @return array<string, string>
     */
    private function pairs(string $sql, array $args): array
    {
        $out = [];
        foreach ($this->all($sql, $args) as $row) {
            $out[(string) $row['intname']] = (string) ($row['value'] ?? '');
        }

        return $out;
    }
}
