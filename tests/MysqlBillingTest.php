<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Tests;

use HiTechCloud\BillManager\Billing\Mgrctl;
use HiTechCloud\BillManager\Billing\MgrctlBilling;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Runs the production SQL of MgrctlBilling on MySQL/MariaDB (the database BILLmanager uses).
 * Only when HITECHCLOUD_TEST_MYSQL_DSN is set (CI starts a MySQL server for it).
 */
final class MysqlBillingTest extends TestCase
{
    public function testQueriesRunOnMysql(): void
    {
        $dsn = getenv('HITECHCLOUD_TEST_MYSQL_DSN');
        if (!is_string($dsn) || $dsn === '') {
            self::markTestSkipped('HITECHCLOUD_TEST_MYSQL_DSN not set');
        }
        $pdo = new PDO($dsn, (string) getenv('HITECHCLOUD_TEST_MYSQL_USER'), (string) getenv('HITECHCLOUD_TEST_MYSQL_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach (['runningoperation', 'country', 'service_profile2processingmodule', 'service_profile2item', 'service_profileparam', 'service_profile', 'itemparam', 'item', 'pricelistparam', 'pricelist', 'itemtype'] as $t) {
            $pdo->exec('DROP TABLE IF EXISTS ' . $t);
        }
        $schema = str_replace('INTEGER PRIMARY KEY', 'INTEGER PRIMARY KEY AUTO_INCREMENT', (string) file_get_contents(dirname(__DIR__) . '/testing/schema.sql'));
        foreach (array_filter(array_map('trim', explode(';', (string) preg_replace('/^--.*$/m', '', $schema)))) as $sql) {
            $pdo->exec($sql);
        }
        $pdo->exec("INSERT INTO itemtype (id, intname) VALUES (4, 'vds')");
        $pdo->exec("INSERT INTO pricelist (id, name, intname, itemtype) VALUES (11, 'VPS 1', '3028', 4)");
        $pdo->exec("INSERT INTO pricelistparam (pricelist, intname, value) VALUES (11, 'hitechcloud_config', '{}')");
        $pdo->exec("INSERT INTO item (id, pricelist, account, period, processingmodule, status, expiredate) VALUES (5, 11, 1, 12, 3, 2, '2027-01-27')");
        $pdo->exec("INSERT INTO itemparam (item, intname, value) VALUES (5, 'domain', 'vm.example.com')");
        $pdo->exec("INSERT INTO service_profile (id, profiletype, name, account) VALUES (40, 1, 'Owner', 1)");
        $pdo->exec("INSERT INTO service_profileparam (service_profile, intname, value) VALUES (40, 'email', 'o@example.com')");
        $pdo->exec("INSERT INTO service_profile2item (service_profile, item, type) VALUES (40, 5, 'owner')");
        $pdo->exec("INSERT INTO service_profile2processingmodule (service_profile, processingmodule, type, externalid) VALUES (40, 3, 'owner', '77')");
        $pdo->exec("INSERT INTO country (id, name, iso2) VALUES (230, 'Viet Nam', 'vn')");
        $pdo->exec('INSERT INTO runningoperation (id, item, trycount) VALUES (9, 5, 3)');

        $b = new MgrctlBilling(new Mgrctl('/bin/false'), $pdo);
        $item = $b->item(5);
        self::assertSame(['5', '11', null, '12', '2', '2027-01-27', '3', '1', 'vds'], [$item['id'], $item['pricelist'], $item['lastpricelist'], $item['period'], $item['status'], $item['expiredate'], $item['processingmodule'], $item['account'], $item['itemtype']]);
        self::assertSame(['domain' => 'vm.example.com'], $b->itemParams(5));
        self::assertSame('3028', $b->pricelist(11)['intname']);
        self::assertSame(['hitechcloud_config' => '{}'], $b->pricelistParams(11));
        self::assertSame(['owner' => ['service_profile' => '40', 'externalid' => '77', 'externalpassword' => '', 'email' => 'o@example.com']], $b->domainContacts(5, 3));
        self::assertSame('VN', $b->countryIso2(230));
        self::assertSame(3, $b->runningOperationTries(9));
    }
}
