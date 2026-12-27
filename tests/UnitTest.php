<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Tests;

use HiTechCloud\BillManager\Cli\Arguments;
use HiTechCloud\BillManager\Definition;
use HiTechCloud\BillManager\Exception\ModuleError;
use HiTechCloud\BillManager\Generator;
use HiTechCloud\BillManager\Log;
use HiTechCloud\BillManager\Settings;
use HiTechCloud\BillManager\Xml\Xml;
use PHPUnit\Framework\TestCase;

final class UnitTest extends TestCase
{
    public function testArguments(): void
    {
        $a = Arguments::parse(['pm', '--command', 'open', '--item', '42', '--runningoperation=7', '-m', '3', '--unknown', 'x', '--param', 'ns0']);
        self::assertSame('open', $a->command());
        self::assertSame(42, $a->int('item'));
        self::assertSame(7, $a->int('runningoperation'));
        self::assertSame('ns0', $a->string('param'));
        self::assertFalse($a->has('unknown'));
        self::assertTrue(Arguments::parse(['pm', '-T'])->isSelfTest());
    }

    public function testSettingsDefaultsAndProductMap(): void
    {
        $s = new Settings(['token' => 'hbuat_x', 'product_map' => "# comment\n12 = 3028\n13=4682 {\"3656\":{\"21223\":1}}\n"]);
        self::assertTrue($s->payWithCredit());
        self::assertSame('fail', $s->suspendMode());
        self::assertSame('end_of_period', $s->closeMode());
        self::assertSame([12 => ['product' => 3028, 'config' => []], 13 => ['product' => 4682, 'config' => ['3656' => ['21223' => 1]]]], $s->productMap());
        self::assertSame('https://api.hitechcloud.vn/api', $s->config()->resolvedBaseUrl());
        self::assertSame('https://ote.hitechcloud.vn/api', (new Settings(['token' => 'x', 'environment' => 'ote']))->config()->resolvedBaseUrl());
        self::assertSame('local', (new Settings([], 'local'))->suspendMode());

        $this->expectException(ModuleError::class);
        (new Settings(['product_map' => 'abc']))->productMap();
    }

    public function testSettingsWithoutCredentials(): void
    {
        $this->expectException(ModuleError::class);
        (new Settings(['environment' => 'ote']))->config();
    }

    public function testErrorXml(): void
    {
        $xml = Xml::error(new ModuleError('hitechcloud_api', 'Bad <thing> & co', 'service'));
        $doc = simplexml_load_string($xml);
        self::assertNotFalse($doc);
        self::assertSame('hitechcloud_api', (string) $doc->error['type']);
        self::assertSame('Bad <thing> & co', (string) $doc->error->msg);
        self::assertSame('service', (string) $doc->error['object']);
    }

    public function testConnectionParams(): void
    {
        self::assertSame(['token' => 'a', 'environment' => 'ote'], Xml::connectionParams(Xml::parse('<doc><processingmodule><token>a</token><environment>ote</environment></processingmodule></doc>')));
        self::assertSame(['token' => 'b'], Xml::connectionParams(Xml::parse('<doc><token>b</token></doc>')));
    }

    public function testLogRedactsSecrets(): void
    {
        $fakeToken = 'hbuat' . '_' . str_repeat('abcd', 6);
        $s = Log::redact('token ' . $fakeToken . ' Authorization: Bearer eyJabc.def "password":"s3cret" epp=XYZ');
        self::assertStringNotContainsString('abcdabcd', $s);
        self::assertStringNotContainsString('eyJabc', $s);
        self::assertStringNotContainsString('s3cret', $s);
        self::assertStringNotContainsString('XYZ', $s);
    }

    public function testGeneratedFilesForEveryGroup(): void
    {
        foreach (Definition::groups() as $group) {
            $d = Definition::for($group);
            $files = Generator::files($d);
            $xml = simplexml_load_string($files['etc/xml/billmgr_mod_' . $d->module() . '.xml'][0]);
            self::assertNotFalse($xml, $group);
            self::assertSame($d->module(), (string) $xml->plugin['name']);
            self::assertSame('processing_module', (string) $xml->plugin->group);
            self::assertSame($d->itemtypes(), array_map('strval', $xml->xpath('/mgrdata/plugin/params/type/@name') ?: []));
            $fields = array_map('strval', $xml->xpath('/mgrdata/metadata[@name="processing.edit.' . $d->module() . '"]//field/@name') ?: []);
            self::assertSame(array_keys($d->params()), $fields, $group);
            foreach (['en', 'ru'] as $lang) {
                foreach (array_keys($d->params()) as $p) {
                    self::assertCount(1, $xml->xpath('/mgrdata/lang[@name="' . $lang . '"]/messages[@name="processing.edit.' . $d->module() . '"]/msg[@name="hint_' . $p . '"]') ?: [], $p);
                }
                self::assertCount(9, $xml->xpath('/mgrdata/lang[@name="' . $lang . '"]/messages[@name="msgerror"]/msg') ?: []);
            }
            self::assertStringStartsWith("#!/usr/bin/env php\n", $files['processing/' . $d->module()][0]);
            self::assertSame(0755, $files['install.sh'][1]);
        }
    }

    public function testDefinitions(): void
    {
        self::assertSame('pmhitechclouddomains', Definition::for('domains')->module());
        self::assertTrue(Definition::for('domains')->isRegistrar());
        self::assertContains('datacenter', Definition::for('gpu')->features());
        self::assertSame(['hitechcloudssl'], Definition::for('ssl')->itemtypes());
        self::assertCount(10, Definition::groups());
    }
}
