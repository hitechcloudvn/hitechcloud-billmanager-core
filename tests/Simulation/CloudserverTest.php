<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Tests\Simulation;

use HiTechCloud\BillManager\Testing\ServiceModuleTestCase;

final class CloudserverTest extends ServiceModuleTestCase
{
    protected function group(): string
    {
        return 'cloudserver';
    }

    protected function entry(): string
    {
        return hitechcloud_core_entry('cloudserver');
    }
}
