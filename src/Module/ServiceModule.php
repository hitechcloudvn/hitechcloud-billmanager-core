<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Module;

use HiTechCloud\BillManager\Cli\Arguments;
use HiTechCloud\BillManager\Exception\ModuleError;
use HiTechCloud\BillManager\ProductResolver;
use HiTechCloud\BillManager\Settings;
use HiTechCloud\Reseller\Api;
use HiTechCloud\Reseller\Catalog\Cycle;
use HiTechCloud\Reseller\Exception\ApiException;
use HiTechCloud\Reseller\Exception\ResellerException;
use HiTechCloud\Reseller\Exception\UnsupportedOperationException;
use HiTechCloud\Reseller\Group\Group;
use HiTechCloud\Reseller\Provisioning\OrderResult;
use HiTechCloud\Reseller\Provisioning\Provisioner;

/**
 * Processing module for one service group (cloudserver, gpu, dedicated, storage, hostingemail, ssl, dns, licenses, services).
 *
 * BILLmanager command -> HiTechCloud User API (through hitechcloud/reseller) -> BILLmanager completion function:
 *  open     POST /order/{product} (+ POST /invoice/{id}/credit)         -> <itemtype>.open
 *  suspend  group strategy (VM suspend / power off) or fail / local      -> service.postsuspend
 *  resume   group strategy (VM unsuspend / power on) or fail / local     -> service.postresume
 *  close    POST /service/{id}/cancel (end of period or immediate)       -> service.postclose
 *  prolong  POST /service/{id}/renew (+ credit)                          -> service.postprolong
 *  setparam POST /service/{id}/upgrade when the tariff changed           -> service.postsetparam (or service.changepricelist.rollback)
 *  sync_item GET /service/{id}: saves status and next due date as service parameters
 */
final class ServiceModule extends AbstractModule
{
    public const PARAM_SERVICE = 'hitechcloud_service_id';

    protected function command(Arguments $args, callable $stdin): string
    {
        $item = $args->int('item');

        return match ($args->command()) {
            'open' => $this->open($item),
            'suspend' => $this->suspend($item),
            'resume' => $this->resume($item),
            'close' => $this->close($item),
            'prolong' => $this->prolong($item),
            'setparam' => $this->setParam($item, $args->int('userid')),
            'sync_item' => $this->syncItem($item),
            default => '', // undocumented or unsupported commands: exit 0 without output, as BILLmanager requires
        };
    }

    private function open(int $item): string
    {
        [$row, $params, $settings, $api] = $this->context($item);
        $provisioner = new Provisioner($api, $this->definition->engineGroup());
        $serviceId = (int) ($params[self::PARAM_SERVICE] ?? 0);
        if ($serviceId > 0) {
            // A previous attempt already ordered the service: never order twice, only settle its invoice.
            $this->settlePendingInvoice($api, $item, $params, $settings);
        } else {
            $product = (new ProductResolver($this->billing))->resolve((int) $row['pricelist'], $settings);
            $cycle = Cycle::fromMonths((int) $row['period']);
            if ($cycle === null) {
                throw ModuleError::config('Order period of ' . (int) $row['period'] . ' months has no HiTechCloud billing cycle (use 1, 3, 6, 12, 24, 36, 48 or 60 months).');
            }
            $domain = $this->hostname($item, $params, $settings);
            $order = $this->engine(fn (): OrderResult => $provisioner->create($product['product'], $cycle, $domain, $product['config']));
            $serviceId = (int) $order->firstItemId();
            $this->saveParam($item, self::PARAM_SERVICE, (string) $serviceId);
            if ($order->orderNumber !== null) {
                $this->saveParam($item, 'hitechcloud_order', $order->orderNumber);
            }
            $this->log->info('item ' . $item . ': ordered product ' . $product['product'] . ' cycle ' . $cycle . ' -> service ' . $serviceId);
            $this->requirePaid($item, $order, $settings);
        }
        $this->billing->call(($row['itemtype'] ?: 'service') . '.open', ['elid' => $item, 'sok' => 'ok']);

        return '';
    }

    private function suspend(int $item): string
    {
        [, $params, $settings, $api] = $this->context($item);
        $serviceId = (int) ($params[self::PARAM_SERVICE] ?? 0);
        if ($serviceId > 0) {
            $this->upstreamToggle($api, $settings, $serviceId, true);
        }
        $this->post('service.postsuspend', $item);

        return '';
    }

    private function resume(int $item): string
    {
        [, $params, $settings, $api] = $this->context($item);
        $serviceId = (int) ($params[self::PARAM_SERVICE] ?? 0);
        if ($serviceId > 0) {
            $this->upstreamToggle($api, $settings, $serviceId, false);
        }
        $this->post('service.postresume', $item);

        return '';
    }

    private function close(int $item): string
    {
        [, $params, $settings, $api] = $this->context($item);
        $serviceId = (int) ($params[self::PARAM_SERVICE] ?? 0);
        if ($serviceId > 0) {
            $provisioner = new Provisioner($api, $this->definition->engineGroup());
            $status = strtolower($this->engine(fn (): string => $provisioner->status($serviceId)));
            if (in_array($status, ['cancelled', 'terminated', 'fraud'], true)) {
                $this->log->info('item ' . $item . ': upstream service ' . $serviceId . ' already ' . $status);
            } elseif ($settings->closeMode() === Settings::CLOSE_NOW) {
                $this->engine(fn (): array => $provisioner->terminate($serviceId, 'Closed in BILLmanager (service ' . $item . ')'));
            } else {
                $this->engine(fn (): array => $provisioner->cancelAtPeriodEnd($serviceId, 'Closed in BILLmanager (service ' . $item . ')'));
            }
        }
        $this->post('service.postclose', $item);

        return '';
    }

    private function prolong(int $item): string
    {
        [$row, $params, $settings, $api] = $this->context($item);
        $serviceId = (int) ($params[self::PARAM_SERVICE] ?? 0);
        if ($serviceId <= 0) {
            throw ModuleError::config('Service ' . $item . ' has no HiTechCloud service id (parameter ' . self::PARAM_SERVICE . '); it was never opened by this module.');
        }
        $marker = (string) ($row['expiredate'] ?? '') . '/' . (string) ($row['period'] ?? '');
        if (($params['hitechcloud_pending_invoice'] ?? '') !== '') {
            $this->settlePendingInvoice($api, $item, $params, $settings);
        } elseif (($params['hitechcloud_renewed_for'] ?? '') !== $marker) {
            $provisioner = new Provisioner($api, $this->definition->engineGroup());
            $order = $this->engine(fn (): OrderResult => $provisioner->renew($serviceId));
            $this->saveParam($item, 'hitechcloud_renewed_for', $marker);
            $this->log->info('item ' . $item . ': renewal of service ' . $serviceId . ' invoice ' . ($order->invoiceId ?? 'none'));
            $this->requirePaid($item, $order, $settings);
        } else {
            $this->log->info('item ' . $item . ': renewal for ' . $marker . ' already sent, not renewing twice');
        }
        $this->post('service.postprolong', $item);

        return '';
    }

    private function setParam(int $item, int $userId): string
    {
        [$row, $params, $settings, $api] = $this->context($item);
        $serviceId = (int) ($params[self::PARAM_SERVICE] ?? 0);
        $new = (int) ($row['pricelist'] ?? 0);
        $old = (int) ($row['lastpricelist'] ?? 0);
        if ($serviceId > 0 && $old > 0 && $old !== $new && ($params['hitechcloud_upgraded_to'] ?? '') !== (string) $new) {
            $resolver = new ProductResolver($this->billing);
            $to = $resolver->resolve($new, $settings);
            try {
                $from = $resolver->resolve($old, $settings);
            } catch (ModuleError) {
                $from = ['product' => 0, 'config' => []];
            }
            if ($to['product'] !== $from['product']) {
                $provisioner = new Provisioner($api, $this->definition->engineGroup());
                try {
                    $order = $provisioner->changePackage($serviceId, $to['product'], Cycle::fromMonths((int) $row['period']));
                } catch (ApiException | ResellerException $e) {
                    // Documented way to refuse a tariff change: roll it back, nothing else to do.
                    $this->log->error('item ' . $item . ': tariff change refused upstream, rolling back: ' . $e->getMessage());
                    $this->billing->call('service.changepricelist.rollback', ['elid' => $item, 'userid' => $userId, 'sok' => 'ok']);

                    return '';
                }
                $this->saveParam($item, 'hitechcloud_upgraded_to', (string) $new);
                $this->requirePaid($item, $order, $settings);
            }
        } elseif (($params['hitechcloud_pending_invoice'] ?? '') !== '') {
            $this->settlePendingInvoice($api, $item, $params, $settings);
        } elseif ($old === 0 || $old === $new) {
            $this->log->info('item ' . $item . ': parameter/add-on change is not forwarded to HiTechCloud (only tariff changes are)');
        }
        $this->post('service.postsetparam', $item);

        return '';
    }

    private function syncItem(int $item): string
    {
        [, $params, , $api] = $this->context($item);
        $serviceId = (int) ($params[self::PARAM_SERVICE] ?? 0);
        if ($serviceId <= 0) {
            return '';
        }
        $provisioner = new Provisioner($api, $this->definition->engineGroup());
        $details = $this->engine(fn (): array => $provisioner->details($serviceId));
        $status = (string) ($details['status'] ?? '');
        $due = (string) ($details['next_due'] ?? $details['nextdue'] ?? $details['expires'] ?? '');
        if ($status !== '' && $status !== ($params['hitechcloud_status'] ?? '')) {
            $this->saveParam($item, 'hitechcloud_status', $status);
        }
        if ($due !== '' && $due !== ($params['hitechcloud_next_due'] ?? '')) {
            $this->saveParam($item, 'hitechcloud_next_due', $due);
        }

        return '';
    }

    private function upstreamToggle(Api $api, Settings $settings, int $serviceId, bool $suspend): void
    {
        $group = $this->definition->engineGroup();
        if ($group->suspendStrategy === Group::SUSPEND_UNSUPPORTED && $settings->suspendMode() === Settings::SUSPEND_LOCAL) {
            $this->log->info('service ' . $serviceId . ': ' . ($suspend ? 'suspend' : 'resume') . ' in BILLmanager only (suspend_mode=local); upstream keeps running');

            return;
        }
        $provisioner = new Provisioner($api, $group);
        $done = $this->engine(fn (): string => $suspend ? $provisioner->suspend($serviceId) : $provisioner->unsuspend($serviceId));
        $this->log->info('service ' . $serviceId . ': ' . $done);
    }

    private function requirePaid(int $item, OrderResult $order, Settings $settings): void
    {
        if ($order->invoiceId === null || $order->invoicePaid) {
            return;
        }
        $this->saveParam($item, 'hitechcloud_pending_invoice', (string) $order->invoiceId);
        throw ModuleError::unpaid($settings->payWithCredit()
            ? (string) $order->paymentNote
            : 'HiTechCloud invoice ' . $order->invoiceId . ' is unpaid (paying from account credit is off). Pay it on my.hitechcloud.vn, then restart the operation.');
    }

    /** @param array<string, string> $params */
    private function hostname(int $item, array $params, Settings $settings): ?string
    {
        foreach (['domain', 'hostname', 'fqdn'] as $key) {
            if (($params[$key] ?? '') !== '') {
                return strtolower($params[$key]);
            }
        }

        return $settings->defaultDomain() === '' ? null : 's' . $item . '.' . $settings->defaultDomain();
    }
}
