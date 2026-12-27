<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Testing;

use HiTechCloud\Reseller\Group\Group;

/** Life cycle of a service module: open, prolong, suspend/resume, setparam, sync_item, close and failures. */
abstract class ServiceModuleTestCase extends ModuleTestCase
{
    private const ITEM = 501;

    protected function setUp(): void
    {
        parent::setUp();
        $type = (string) $this->definition()->customItemtype();
        $this->sim->addTariff(11, $type, '', ['hitechcloud_product_id' => '3028', 'hitechcloud_config' => '{"3656":{"21223":1}}']);
        $this->sim->addTariff(12, $type, '3029');
        $this->sim->addTariff(13, $type);
    }

    public function testOpenOrdersPaysAndActivates(): void
    {
        $this->sim->addService(self::ITEM, 11, 1, ['domain' => 'vm1.example.com']);
        [$code, $out] = $this->sim->run('open', self::ITEM);
        self::assertSame(0, $code, $out . $this->sim->log());
        $api = $this->sim->api();
        self::assertSame(['POST /order/3028', 'POST /invoice/102/credit'], $this->sim->apiCalls());
        self::assertSame(['cycle' => 'm', 'domain' => 'vm1.example.com', 'custom' => ['3656' => ['21223' => 1]], 'pay_method' => 161], $api['requests'][0]['body']);
        $params = $this->sim->itemParams(self::ITEM);
        self::assertSame('101', $params['hitechcloud_service_id']);
        self::assertSame('ORD101', $params['hitechcloud_order']);
        self::assertContains($this->definition()->customItemtype() . '.open', $this->sim->completionCalls());
        self::assertSame(2, (int) $this->sim->item(self::ITEM)['status']);

        // BILLmanager retries an operation: the service must never be ordered twice.
        [$code] = $this->sim->run('open', self::ITEM);
        self::assertSame(0, $code);
        self::assertCount(1, array_filter($this->sim->apiCalls(), static fn (string $c): bool => str_starts_with($c, 'POST /order/')));
    }

    public function testTariffInternalNameAndProductMapAreUsed(): void
    {
        $this->sim->addService(self::ITEM, 12, 12, [], '2027-01-27');
        $this->sim->addService(self::ITEM + 1, 13, 3);
        $this->sim->setModule(ProtocolSimulation::MODULE_ID, ['product_map' => "# tariff=product\n13=4682 {\"1\":2}", 'default_domain' => 'reseller.example']);
        self::assertSame(0, $this->sim->run('open', self::ITEM)[0]);
        self::assertSame(0, $this->sim->run('open', self::ITEM + 1)[0]);
        $orders = array_values(array_filter($this->sim->api()['requests'], static fn (array $r): bool => str_starts_with($r['path'], '/order/')));
        self::assertSame('/order/3029', $orders[0]['path']);
        self::assertSame(['cycle' => 'a', 'domain' => 's501.reseller.example', 'pay_method' => 161], $orders[0]['body']);
        self::assertSame('/order/4682', $orders[1]['path']);
        self::assertSame(['cycle' => 'q', 'domain' => 's502.reseller.example', 'custom' => ['1' => 2], 'pay_method' => 161], $orders[1]['body']);
    }

    public function testUnmappedTariffIsAConfigurationErrorWithATask(): void
    {
        $this->sim->addService(self::ITEM, 13);
        [$code, $out] = $this->sim->run('open', self::ITEM);
        self::assertSame(1, $code);
        self::assertStringContainsString('type="hitechcloud_config"', $out);
        self::assertSame([], $this->sim->apiCalls());
        self::assertSame(['runningoperation.edit', 'runningoperation.setmanual', 'task.gettype', 'task.edit'], $this->sim->completionCalls());
    }

    public function testUnpaidInvoiceFailsThenARetryOnlyPaysIt(): void
    {
        $this->sim->addService(self::ITEM, 11);
        $this->sim->patchApi(['credit_fails' => true]);
        [$code, $out] = $this->sim->run('open', self::ITEM);
        self::assertSame(1, $code);
        self::assertStringContainsString('type="hitechcloud_unpaid"', $out);
        self::assertSame('102', $this->sim->itemParams(self::ITEM)['hitechcloud_pending_invoice']);
        self::assertSame(['service.saveparam', 'service.saveparam', 'service.saveparam', 'runningoperation.edit'], $this->sim->completionCalls(), 'retryable: no manual task');
        self::assertSame(5, (int) $this->sim->item(self::ITEM)['status']);

        $this->sim->patchApi(['credit_fails' => false]);
        [$code, $out] = $this->sim->run('open', self::ITEM);
        self::assertSame(0, $code, $out);
        self::assertSame(['POST /order/3028', 'POST /invoice/102/credit', 'GET /invoice/102', 'POST /invoice/102/credit'], $this->sim->apiCalls());
        self::assertSame('', $this->sim->itemParams(self::ITEM)['hitechcloud_pending_invoice']);
        self::assertSame(2, (int) $this->sim->item(self::ITEM)['status']);
    }

    public function testProlongRenewsOncePerPeriod(): void
    {
        $this->openService();
        [$code, $out] = $this->sim->run('prolong', self::ITEM);
        self::assertSame(0, $code, $out);
        self::assertSame(0, $this->sim->run('prolong', self::ITEM)[0]);
        $renewals = array_filter($this->sim->apiCalls(), static fn (string $c): bool => str_ends_with($c, '/renew'));
        self::assertCount(1, $renewals);
        self::assertContains('service.postprolong', $this->sim->completionCalls());

        $this->sim->sql("UPDATE item SET expiredate = '2027-02-27' WHERE id = " . self::ITEM);
        self::assertSame(0, $this->sim->run('prolong', self::ITEM)[0]);
        self::assertCount(2, array_filter($this->sim->apiCalls(), static fn (string $c): bool => str_ends_with($c, '/renew')));
    }

    public function testSuspendAndResume(): void
    {
        $this->openService();
        [$code, $out] = $this->sim->run('suspend', self::ITEM);
        if ($this->isVmOrPower()) {
            self::assertSame(0, $code, $out);
            self::assertSame(3, (int) $this->sim->item(self::ITEM)['status']);
            $expected = $this->definition()->engineGroup()->suspendStrategy === Group::SUSPEND_VM ? 'POST /service/101/vms/vm-101/suspend' : 'POST /service/101/poweroff';
            self::assertContains($expected, $this->sim->apiCalls());
            self::assertSame(0, $this->sim->run('resume', self::ITEM)[0]);
            self::assertSame(2, (int) $this->sim->item(self::ITEM)['status']);

            $this->sim->patchApi(['suspend_fails' => true]);
            [$code, $out] = $this->sim->run('suspend', self::ITEM);
            self::assertSame(1, $code, 'an upstream 501 is an error, never a fake success');
            self::assertStringContainsString('type="hitechcloud_api"', $out);
            self::assertSame(2, (int) $this->sim->item(self::ITEM)['status']);

            return;
        }
        self::assertSame(1, $code);
        self::assertStringContainsString('type="hitechcloud_unsupported"', $out);
        self::assertSame(2, (int) $this->sim->item(self::ITEM)['status']);
        self::assertContains('task.edit', $this->sim->completionCalls());

        $this->sim->setModule(ProtocolSimulation::MODULE_ID, ['suspend_mode' => 'local']);
        self::assertSame(0, $this->sim->run('suspend', self::ITEM)[0]);
        self::assertSame(3, (int) $this->sim->item(self::ITEM)['status']);
        self::assertSame(0, $this->sim->run('resume', self::ITEM)[0]);
        self::assertSame(2, (int) $this->sim->item(self::ITEM)['status']);
        self::assertSame([], array_filter($this->sim->apiCalls(), static fn (string $c): bool => (bool) preg_match('#suspend|power#', $c)));
    }

    public function testTariffChangeUpgradesUpstream(): void
    {
        $this->openService();
        $this->sim->sql('UPDATE item SET pricelist = 12, lastpricelist = 11 WHERE id = ' . self::ITEM);
        [$code, $out] = $this->sim->run('setparam', self::ITEM, ['userid' => 9]);
        self::assertSame(0, $code, $out);
        $upgrade = array_values(array_filter($this->sim->api()['requests'], static fn (array $r): bool => str_ends_with($r['path'], '/upgrade')));
        self::assertSame(['send' => true, 'package' => 3029, 'cycle' => 'm'], $upgrade[0]['body']);
        self::assertContains('service.postsetparam', $this->sim->completionCalls());
        self::assertNull($this->sim->item(self::ITEM)['lastpricelist']);
    }

    public function testTariffChangeRefusedUpstreamIsRolledBack(): void
    {
        $this->openService();
        $this->sim->sql('UPDATE item SET pricelist = 12, lastpricelist = 11 WHERE id = ' . self::ITEM);
        $this->sim->patchApi(['upgrade_fails' => true]);
        [$code, $out] = $this->sim->run('setparam', self::ITEM, ['userid' => 9]);
        self::assertSame(0, $code, $out);
        self::assertContains('POST /service/101/upgrade', $this->sim->apiCalls());
        $calls = $this->sim->mgrctlCalls();
        $last = end($calls);
        self::assertSame(['func' => 'service.changepricelist.rollback', 'params' => ['elid' => '501', 'userid' => '9', 'sok' => 'ok']], $last);
        self::assertSame(11, (int) $this->sim->item(self::ITEM)['pricelist']);
    }

    public function testSyncItemSavesUpstreamStatus(): void
    {
        $this->openService();
        self::assertSame(0, $this->sim->run('sync_item', self::ITEM)[0]);
        $params = $this->sim->itemParams(self::ITEM);
        self::assertSame('Active', $params['hitechcloud_status']);
        self::assertSame('2027-01-27', $params['hitechcloud_next_due']);
    }

    public function testCloseCancelsAtPeriodEndOrImmediately(): void
    {
        $this->openService();
        self::assertSame(0, $this->sim->run('close', self::ITEM)[0]);
        $cancel = array_values(array_filter($this->sim->api()['requests'], static fn (array $r): bool => str_ends_with($r['path'], '/cancel')));
        self::assertSame('false', $cancel[0]['body']['immediate']);
        self::assertSame(4, (int) $this->sim->item(self::ITEM)['status']);

        $this->sim->addService(self::ITEM + 1, 11);
        self::assertSame(0, $this->sim->run('open', self::ITEM + 1)[0]);
        $this->sim->setModule(ProtocolSimulation::MODULE_ID, ['close_mode' => 'immediate']);
        self::assertSame(0, $this->sim->run('close', self::ITEM + 1)[0]);
        self::assertSame(0, $this->sim->run('close', self::ITEM + 1)[0], 'closing twice is idempotent');
        $cancel = array_values(array_filter($this->sim->api()['requests'], static fn (array $r): bool => str_ends_with($r['path'], '/cancel')));
        self::assertCount(2, $cancel);
        self::assertSame('true', $cancel[1]['body']['immediate']);
    }

    private function openService(): void
    {
        $this->sim->addService(self::ITEM, 11);
        [$code, $out] = $this->sim->run('open', self::ITEM);
        self::assertSame(0, $code, $out);
    }
}
