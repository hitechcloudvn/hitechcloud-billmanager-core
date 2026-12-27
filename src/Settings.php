<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager;

use HiTechCloud\BillManager\Exception\ModuleError;
use HiTechCloud\Reseller\Config;
use HiTechCloud\Reseller\Exception\ResellerException;

/**
 * Settings of one processing module (the form processing.edit.pmhitechcloud<group>).
 *
 * environment      production | ote
 * token            personal access token hbuat_... (stored encrypted by BILLmanager)
 * username/password  alternative to the token (password stored encrypted)
 * pay_with_credit  on | off: pay upstream invoices from the reseller's account credit
 * suspend_mode     fail | local: what to do when the User API cannot suspend the group
 * close_mode       end_of_period | immediate
 * default_domain   used to build a hostname s<item>.<default_domain> when the service has no domain parameter
 * product_map      lines "<tariff id>=<HiTechCloud product id> [config options JSON]"
 */
final class Settings
{
    public const SUSPEND_FAIL = 'fail';
    public const SUSPEND_LOCAL = 'local';
    public const CLOSE_END = 'end_of_period';
    public const CLOSE_NOW = 'immediate';

    /** @param array<string, string> $values */
    public function __construct(private readonly array $values, private readonly string $defaultSuspendMode = self::SUSPEND_FAIL)
    {
    }

    public function config(): Config
    {
        $env = strtolower($this->get('environment'));
        try {
            return Config::fromArray([
                'environment' => $env === 'ote' ? 'ote' : 'production',
                'token' => $this->get('token'),
                'username' => $this->get('username'),
                'password' => $this->get('password'),
                'refresh_token' => $this->get('refresh_token'),
                'pay_with_credit' => $this->payWithCredit(),
                'base_url' => $this->get('base_url'),
                'user_agent' => 'hitechcloud-billmanager',
            ]);
        } catch (ResellerException $e) {
            throw ModuleError::config($e->getMessage());
        }
    }

    public function payWithCredit(): bool
    {
        $v = strtolower($this->get('pay_with_credit'));

        return $v === '' || in_array($v, ['on', '1', 'yes', 'true'], true);
    }

    public function suspendMode(): string
    {
        $v = $this->get('suspend_mode');

        return in_array($v, [self::SUSPEND_FAIL, self::SUSPEND_LOCAL], true) ? $v : $this->defaultSuspendMode;
    }

    public function closeMode(): string
    {
        return $this->get('close_mode') === self::CLOSE_NOW ? self::CLOSE_NOW : self::CLOSE_END;
    }

    public function createContacts(): bool
    {
        $v = strtolower($this->get('create_contacts'));

        return $v === '' || in_array($v, ['on', '1', 'yes', 'true'], true);
    }

    public function defaultDomain(): string
    {
        return strtolower(trim($this->get('default_domain'), " .\t\n\r"));
    }

    /**
     * @return array<int, array{product: int, config: array<int|string, mixed>}>
     */
    public function productMap(): array
    {
        $out = [];
        foreach (preg_split('/\R/', $this->get('product_map')) ?: [] as $n => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (!preg_match('/^(\d+)\s*=\s*(\d+)\s*(\{.*\})?\s*$/', $line, $m)) {
                throw ModuleError::config('Product map line ' . ($n + 1) . ' must look like "12=3028" or "12=3028 {"3656":{"21223":1}}".');
            }
            $out[(int) $m[1]] = ['product' => (int) $m[2], 'config' => self::json($m[3] ?? '', 'product map line ' . ($n + 1))];
        }

        return $out;
    }

    public function get(string $key): string
    {
        return trim((string) ($this->values[$key] ?? ''));
    }

    /** @return array<int|string, mixed> */
    public static function json(string $raw, string $where): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw ModuleError::config('Config options in ' . $where . ' are not a JSON object.');
        }

        return $data;
    }
}
