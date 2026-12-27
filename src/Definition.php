<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager;

use HiTechCloud\Reseller\Exception\ResellerException;
use HiTechCloud\Reseller\Group\Group;
use HiTechCloud\Reseller\Group\GroupRegistry;

/** Static description of one HiTechCloud processing module (name, product types, features, settings). */
final class Definition
{
    public const VERSION = '0.1.0';

    /**
     * Product types (itemtype internal names) each module accepts. The first one is the custom type
     * "hitechcloud<group>" the README asks you to create; standard BILLmanager types follow when their
     * life cycle matches (they may ask for type-specific fields at activation, see the README).
     */
    private const ITEMTYPES = [
        'cloudserver' => ['hitechcloudcloudserver', 'vds'],
        'gpu' => ['hitechcloudgpu', 'vds'],
        'dedicated' => ['hitechclouddedicated', 'dedic', 'colocation'],
        'storage' => ['hitechcloudstorage', 'storage', 'backupservice'],
        'hostingemail' => ['hitechcloudhostingemail', 'vhost'],
        'ssl' => ['hitechcloudssl'],
        'dns' => ['hitechclouddns', 'dnshost'],
        'licenses' => ['hitechcloudlicenses'],
        'services' => ['hitechcloudservices'],
        'domains' => ['domain'],
    ];

    public const SERVICE_FEATURES = ['check_connection', 'tune_connection', 'open', 'suspend', 'resume', 'close', 'setparam', 'prolong', 'sync_item', 'datacenter'];
    public const REGISTRAR_FEATURES = [
        'check_connection', 'tune_connection', 'open', 'transfer', 'suspend', 'resume', 'close', 'setparam', 'prolong',
        'sync_item', 'cancel_prolong', 'get_contact_type', 'update_ns',
    ];

    private function __construct(public readonly string $group)
    {
    }

    public static function for(string $group): self
    {
        if (!isset(self::ITEMTYPES[$group])) {
            throw new ResellerException('Unknown HiTechCloud group: ' . $group);
        }

        return new self($group);
    }

    /** @return list<string> */
    public static function groups(): array
    {
        return array_keys(self::ITEMTYPES);
    }

    public function module(): string
    {
        return 'pmhitechcloud' . $this->group;
    }

    public function isRegistrar(): bool
    {
        return $this->group === 'domains';
    }

    public function engineGroup(): Group
    {
        return GroupRegistry::get($this->group);
    }

    /** @return list<string> */
    public function itemtypes(): array
    {
        return self::ITEMTYPES[$this->group];
    }

    public function customItemtype(): ?string
    {
        return $this->isRegistrar() ? null : self::ITEMTYPES[$this->group][0];
    }

    /** @return list<string> */
    public function features(): array
    {
        return $this->isRegistrar() ? self::REGISTRAR_FEATURES : self::SERVICE_FEATURES;
    }

    /** @return array<string, bool> module parameters => stored encrypted */
    public function params(): array
    {
        $common = ['environment' => false, 'token' => true, 'username' => false, 'password' => true, 'pay_with_credit' => false, 'suspend_mode' => false];
        if ($this->isRegistrar()) {
            return $common + ['create_contacts' => false];
        }

        return $common + ['close_mode' => false, 'default_domain' => false, 'product_map' => false];
    }

    public function defaultSuspendMode(): string
    {
        return $this->isRegistrar() ? Settings::SUSPEND_LOCAL : Settings::SUSPEND_FAIL;
    }

    public function titleEn(): string
    {
        return 'HiTechCloud ' . $this->engineGroup()->titleEn;
    }

    public function titleVi(): string
    {
        return 'HiTechCloud ' . $this->engineGroup()->titleVi;
    }
}
