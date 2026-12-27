<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Tests\Simulation;

use HiTechCloud\BillManager\Testing\RegistrarModuleTestCase;

final class DomainsTest extends RegistrarModuleTestCase
{
    protected function group(): string
    {
        return 'domains';
    }

    protected function entry(): string
    {
        return hitechcloud_core_entry('domains');
    }
}
