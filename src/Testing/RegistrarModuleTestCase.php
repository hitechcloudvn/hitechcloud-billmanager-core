<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Testing;

/** Life cycle of the registrar module: register/transfer, renew, name servers, sync, close, suspension. */
abstract class RegistrarModuleTestCase extends ModuleTestCase
{
    private const ITEM = 701;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sim->addTariff(21, 'domain', '5');
    }

    public function testRegisterCreatesOwnerContactOnceAndOpensTheDomain(): void
    {
        $this->addDomain(self::ITEM, 'example-reseller.vn');
        [$code, $out] = $this->sim->run('open', self::ITEM);
        self::assertSame(0, $code, $out . $this->sim->log());
        self::assertSame(['POST /contact', 'POST /domain/lookup', 'POST /domain/order', 'POST /invoice/103/credit'], $this->sim->apiCalls());
        $req = $this->sim->api()['requests'];
        self::assertSame(['type' => 'Private', 'firstname' => 'Van A', 'lastname' => 'Nguyen', 'email' => 'owner@example.com', 'phonenumber' => '+84.901234567',
            'country' => 'VN', 'city' => 'Ha Noi', 'address1' => '1 Trang Tien'], $req[0]['body']);
        self::assertSame(['name' => 'example-reseller.vn', 'years' => '2', 'action' => 'register', 'tld_id' => '7', 'pay_method' => 161,
            'nameservers' => ['ns5.hitechcloud.vn', 'ns6.hitechcloud.vn'], 'registrant' => 101, 'admin' => 101, 'tech' => 101, 'billing' => 101], $req[2]['body']);
        self::assertContains('service_profile2processingmodule.edit', $this->sim->completionCalls());
        self::assertContains('domain.open', $this->sim->completionCalls());
        self::assertSame(2, (int) $this->sim->item(self::ITEM)['status']);
        self::assertSame('102', $this->sim->itemParams(self::ITEM)['hitechcloud_domain_id']);

        self::assertSame(0, $this->sim->run('open', self::ITEM)[0], 'retry');
        self::assertCount(1, array_filter($this->sim->apiCalls(), static fn (string $c): bool => $c === 'POST /domain/order'));
    }

    public function testTransferSendsTheAuthCode(): void
    {
        $this->addDomain(self::ITEM, 'moved.com', ['auth_code' => 'EPP-123']);
        $this->sim->setModule(ProtocolSimulation::MODULE_ID, ['create_contacts' => 'off']);
        [$code, $out] = $this->sim->run('transfer', self::ITEM);
        self::assertSame(0, $code, $out);
        $order = array_values(array_filter($this->sim->api()['requests'], static fn (array $r): bool => $r['path'] === '/domain/order'))[0]['body'];
        self::assertSame('transfer', $order['action']);
        self::assertSame('EPP-123', $order['epp']);
        self::assertArrayNotHasKey('registrant', $order);
    }

    public function testRenewNameServersSyncAndClose(): void
    {
        $this->addDomain(self::ITEM, 'example-reseller.vn');
        self::assertSame(0, $this->sim->run('open', self::ITEM)[0]);

        self::assertSame(0, $this->sim->run('prolong', self::ITEM)[0]);
        self::assertSame(0, $this->sim->run('prolong', self::ITEM)[0]);
        self::assertCount(1, array_filter($this->sim->apiCalls(), static fn (string $c): bool => $c === 'POST /domain/102/renew'));
        self::assertContains('service.postprolong', $this->sim->completionCalls());

        $this->sim->sql("UPDATE itemparam SET value = 'ns1.reseller.example' WHERE item = " . self::ITEM . " AND intname = 'ns0'");
        self::assertSame(0, $this->sim->run('update_ns', self::ITEM)[0]);
        self::assertSame(['ns1.reseller.example', 'ns6.hitechcloud.vn'], $this->sim->api()['domains']['102']['ns']);

        self::assertSame(0, $this->sim->run('sync_item', self::ITEM)[0]);
        self::assertSame('2028-12-27', $this->sim->item(self::ITEM)['expiredate']);
        self::assertSame('5', $this->sim->itemParams(self::ITEM)['service_status']);

        self::assertSame(0, $this->sim->run('close', self::ITEM)[0]);
        self::assertFalse($this->sim->api()['domains']['102']['autorenew']);
        self::assertSame(4, (int) $this->sim->item(self::ITEM)['status']);
    }

    public function testSuspensionIsLocalByDefaultOrFails(): void
    {
        $this->addDomain(self::ITEM, 'example-reseller.vn');
        self::assertSame(0, $this->sim->run('open', self::ITEM)[0]);
        self::assertSame(0, $this->sim->run('suspend', self::ITEM)[0]);
        self::assertSame(3, (int) $this->sim->item(self::ITEM)['status']);
        self::assertSame(0, $this->sim->run('resume', self::ITEM)[0]);
        $this->sim->setModule(ProtocolSimulation::MODULE_ID, ['suspend_mode' => 'fail']);
        [$code, $out] = $this->sim->run('suspend', self::ITEM);
        self::assertSame(1, $code);
        self::assertStringContainsString('type="hitechcloud_unsupported"', $out);
    }

    public function testContactTypes(): void
    {
        [$code, $out] = $this->sim->run('get_contact_type', null, ['tld' => 'vn']);
        self::assertSame(0, $code);
        self::assertStringContainsString('<doc ns="require" auth_code="require"><contact_type>owner</contact_type><contact_type>admin</contact_type>', $out);
    }

    public function testUnavailableDomainIsAnError(): void
    {
        $this->addDomain(self::ITEM, 'taken.vn');
        $this->sim->patchApi(['taken' => ['taken.vn' => true]]);
        [$code, $out] = $this->sim->run('open', self::ITEM);
        self::assertSame(1, $code);
        self::assertStringContainsString('not available for registration', $out);
        self::assertNotContains('POST /domain/order', $this->sim->apiCalls());
    }

    /** @param array<string, string> $extra */
    private function addDomain(int $item, string $name, array $extra = []): void
    {
        $this->sim->addService($item, 21, 24, ['domain' => $name, 'ns0' => 'ns5.hitechcloud.vn', 'ns1' => 'ns6.hitechcloud.vn'] + $extra);
        $this->sim->addDomainContact($item, 40, ['owner', 'admin', 'tech', 'bill'], [
            'firstname' => 'Van A', 'lastname' => 'Nguyen', 'email' => 'owner@example.com', 'phone' => '+84.901234567',
            'location_country' => '230', 'location_city' => 'Ha Noi', 'location_address' => '1 Trang Tien', 'profiletype' => '1',
        ]);
    }
}
