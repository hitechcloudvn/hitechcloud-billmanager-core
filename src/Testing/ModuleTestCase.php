<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Testing;

use HiTechCloud\BillManager\Definition;
use HiTechCloud\Reseller\Group\Group;
use PHPUnit\Framework\TestCase;

/**
 * Shared protocol test-suite run by every module repository (and by the core for several groups):
 * the real executable is started like BILLmanager starts it, against a simulated BILLmanager and a mock
 * HiTechCloud User API (see ProtocolSimulation).
 */
abstract class ModuleTestCase extends TestCase
{
    protected ProtocolSimulation $sim;

    abstract protected function group(): string;

    /** Absolute path of processing/pmhitechcloud<group>. */
    abstract protected function entry(): string;

    protected function definition(): Definition
    {
        return Definition::for($this->group());
    }

    protected function setUp(): void
    {
        $this->sim = new ProtocolSimulation($this->entry());
    }

    protected function tearDown(): void
    {
        $this->sim->stop();
    }

    public function testFeaturesDescribeTheModule(): void
    {
        [$code, $out] = $this->sim->run('features');
        self::assertSame(0, $code, $out);
        $xml = simplexml_load_string($out);
        self::assertNotFalse($xml, $out);
        $types = array_map('strval', $xml->xpath('/doc/itemtypes/itemtype/@name') ?: []);
        self::assertSame($this->definition()->itemtypes(), $types);
        $features = array_map('strval', $xml->xpath('/doc/features/feature/@name') ?: []);
        self::assertSame($this->definition()->features(), $features);
        self::assertSame(['token', 'password'], array_map('strval', $xml->xpath('/doc/params/param[@crypted="yes"]/@name') ?: []));
    }

    public function testSelfTestAndUnknownCommand(): void
    {
        self::assertSame([0, '(c) ISPsystem.com'], $this->sim->run('features', null, ['test' => '1']));
        self::assertSame([0, ''], $this->sim->run('stat', null, ['module' => ProtocolSimulation::MODULE_ID]));
    }

    public function testCheckConnectionUsesTheFormValues(): void
    {
        $stdin = '<?xml version="1.0" encoding="UTF-8"?><doc><processingmodule><environment>ote</environment><token>hbuat_test</token>'
            . '<base_url>' . $this->sim->baseUrl() . '</base_url></processingmodule></doc>';
        [$code, $out] = $this->sim->run('check_connection', null, [], $stdin);
        self::assertSame(0, $code, $out);
        self::assertStringContainsString('<ok/>', $out);
        self::assertContains('GET /details', $this->sim->apiCalls());

        [$code, $out] = $this->sim->run('check_connection', null, [], '<doc><processingmodule><environment>ote</environment></processingmodule></doc>');
        self::assertSame(1, $code);
        self::assertStringContainsString('type="hitechcloud_config"', $out);
    }

    public function testTuneConnectionAddsSelectLists(): void
    {
        [$code, $out] = $this->sim->run('tune_connection', null, [], '<doc><form><field name="environment"><select name="environment"/></field></form></doc>');
        self::assertSame(0, $code, $out);
        self::assertStringContainsString('<slist name="environment"><msg key="production">', $out);
        self::assertStringContainsString('<slist name="suspend_mode">', $out);
    }

    protected function isVmOrPower(): bool
    {
        return in_array($this->definition()->engineGroup()->suspendStrategy, [Group::SUSPEND_VM, Group::SUSPEND_POWER], true);
    }
}
