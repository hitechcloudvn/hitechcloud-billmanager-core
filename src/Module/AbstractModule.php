<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Module;

use HiTechCloud\BillManager\ApiFactory;
use HiTechCloud\BillManager\Billing\Billing;
use HiTechCloud\BillManager\Cli\Arguments;
use HiTechCloud\BillManager\Definition;
use HiTechCloud\BillManager\Exception\ModuleError;
use HiTechCloud\BillManager\Log;
use HiTechCloud\BillManager\Settings;
use HiTechCloud\BillManager\Xml\Xml;
use HiTechCloud\Reseller\Api;
use HiTechCloud\Reseller\Exception\ApiException;
use HiTechCloud\Reseller\Exception\ResellerException;
use HiTechCloud\Reseller\Exception\UnsupportedOperationException;

/** Commands shared by service and registrar modules. */
abstract class AbstractModule
{
    /** @var array<int, Settings> */
    private array $settings = [];

    public function __construct(
        protected readonly Definition $definition,
        protected readonly Billing $billing,
        protected readonly ApiFactory $apis,
        protected readonly Log $log,
    ) {
    }

    /**
     * Runs one command and returns what must be written to stdout ('' = nothing).
     *
     * @param callable(): string $stdin lazily reads standard input
     */
    public function handle(Arguments $args, callable $stdin): string
    {
        return match ($args->command()) {
            'features' => Xml::features($this->definition->itemtypes(), $this->definition->params(), $this->definition->features()),
            'check_connection' => $this->checkConnection($stdin()),
            'tune_connection' => $this->tuneConnection($stdin()),
            default => $this->command($args, $stdin),
        };
    }

    /** @param callable(): string $stdin */
    abstract protected function command(Arguments $args, callable $stdin): string;

    protected function checkConnection(string $input): string
    {
        $settings = new Settings(Xml::connectionParams(Xml::parse($input)), $this->definition->defaultSuspendMode());
        try {
            $this->apis->create($settings)->testConnection();
        } catch (ApiException $e) {
            throw new ModuleError('hitechcloud_auth', 'Cannot sign in to the HiTechCloud User API (' . $settings->config()->resolvedBaseUrl() . '): ' . $e->getMessage(), '', false, $e);
        }

        return Xml::ok();
    }

    protected function tuneConnection(string $input): string
    {
        $doc = Xml::parse($input);
        Xml::addSlist($doc, 'environment', ['production' => 'Production (api.hitechcloud.vn)', 'ote' => 'OTE sandbox (ote.hitechcloud.vn)']);
        Xml::addSlist($doc, 'suspend_mode', $this->definition->isRegistrar()
            ? ['local' => 'Suspend in BILLmanager only', 'fail' => 'Fail (create a task)']
            : ['fail' => 'Fail when the User API cannot suspend (create a task)', 'local' => 'Suspend in BILLmanager only (upstream keeps running and stays billed)']);
        if (!$this->definition->isRegistrar()) {
            Xml::addSlist($doc, 'close_mode', ['end_of_period' => 'Cancel at the end of the paid period', 'immediate' => 'Terminate immediately']);
        }

        return (string) $doc->asXML();
    }

    protected function settingsFor(int $module): Settings
    {
        if ($module <= 0) {
            throw ModuleError::config('The service has no processing module.');
        }

        return $this->settings[$module] ??= new Settings($this->billing->moduleParams($module), $this->definition->defaultSuspendMode());
    }

    protected function api(Settings $settings): Api
    {
        return $this->apis->create($settings);
    }

    /** @param array<string, string|int> $extra */
    protected function post(string $function, int $item, array $extra = []): void
    {
        $this->billing->call($function, ['elid' => $item, 'sok' => 'ok'] + $extra);
    }

    protected function saveParam(int $item, string $name, string $value): void
    {
        $this->billing->call('service.saveparam', ['elid' => $item, 'name' => $name, 'value' => $value]);
    }

    /**
     * Pays (or checks) an upstream invoice that an earlier attempt left unpaid. Returns silently when paid.
     */
    /** @param array<string, string> $params */
    protected function settlePendingInvoice(Api $api, int $item, array $params, Settings $settings): void
    {
        $invoice = (int) ($params['hitechcloud_pending_invoice'] ?? 0);
        if ($invoice <= 0) {
            return;
        }
        $status = '';
        try {
            $data = $api->get('invoice/' . $invoice);
            $status = strtolower((string) ($data['invoice']['status'] ?? $data['status'] ?? ''));
        } catch (ApiException $e) {
            $this->log->info('invoice ' . $invoice . ' status unknown: ' . $e->getMessage());
        }
        if ($status !== 'paid') {
            if (!$settings->payWithCredit()) {
                throw ModuleError::unpaid('HiTechCloud invoice ' . $invoice . ' is unpaid. Pay it on my.hitechcloud.vn, then restart the operation.');
            }
            try {
                $api->post('invoice/' . $invoice . '/credit');
            } catch (ApiException $e) {
                throw ModuleError::unpaid('HiTechCloud invoice ' . $invoice . ' could not be paid from account credit: ' . $e->getMessage()
                    . '. Top up the balance on my.hitechcloud.vn; BILLmanager retries the operation.');
            }
        }
        $this->saveParam($item, 'hitechcloud_pending_invoice', '');
        $this->log->info('item ' . $item . ': invoice ' . $invoice . ' settled');
    }

    /** @return array{0: array<string, string|null>, 1: array<string, string>, 2: Settings, 3: Api} */
    protected function context(int $item): array
    {
        if ($item <= 0) {
            throw ModuleError::config('Missing --item.');
        }
        $row = $this->billing->item($item);
        $settings = $this->settingsFor((int) $row['processingmodule']);

        return [$row, $this->billing->itemParams($item), $settings, $this->api($settings)];
    }

    /**
     * Runs an engine call and converts its exceptions to module errors.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    protected function engine(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (UnsupportedOperationException $e) {
            throw ModuleError::unsupported($e->getMessage());
        } catch (ApiException $e) {
            throw ModuleError::api('HiTechCloud User API: ' . $e->getMessage() . ($e->getCode() ? ' (HTTP ' . $e->getCode() . ')' : ''), $e);
        } catch (ResellerException $e) {
            throw new ModuleError('hitechcloud_error', $e->getMessage());
        }
    }
}
