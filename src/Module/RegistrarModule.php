<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Module;

use HiTechCloud\BillManager\Cli\Arguments;
use HiTechCloud\BillManager\Exception\ModuleError;
use HiTechCloud\BillManager\Settings;
use HiTechCloud\BillManager\Xml\Xml;
use HiTechCloud\Reseller\Api;
use HiTechCloud\Reseller\Domain\Registrar;
use HiTechCloud\Reseller\Exception\ApiException;
use HiTechCloud\Reseller\Exception\ResellerException;
use HiTechCloud\Reseller\Provisioning\OrderResult;

/**
 * Domain registrar module (product type "domain").
 *
 *  open / transfer  POST /contact (owner, once) + POST /domain/order (+ credit)  -> domain.open
 *  prolong          POST /domain/{id}/renew (+ credit)                          -> service.postprolong
 *  update_ns        PUT /domain/{id}/ns
 *  cancel_prolong   PUT /domain/{id}/autorenew false
 *  close            PUT /domain/{id}/autorenew false (the User API cannot delete domains) -> service.postclose
 *  suspend/resume   no User API: BILLmanager only (default) or fail            -> service.postsuspend / postresume
 *  sync_item        GET /domain/{id}: expiry date and domain status            -> service.setexpiredate, service.setstatus
 *  get_contact_type owner, admin, tech, bill; name servers required, EPP code required for transfers
 */
final class RegistrarModule extends AbstractModule
{
    public const PARAM_DOMAIN = 'hitechcloud_domain_id';

    /** BILLmanager additional domain statuses (service_status). */
    private const STATUS = ['active' => '2', 'pending registration' => '5', 'pending' => '5', 'pending transfer' => '5', 'expired' => '8', 'cancelled' => '4', 'terminated' => '4'];

    protected function command(Arguments $args, callable $stdin): string
    {
        $item = $args->int('item');

        return match ($args->command()) {
            'open' => $this->order($item, false),
            'transfer' => $this->order($item, true),
            'prolong' => $this->prolong($item),
            'update_ns' => $this->updateNs($item),
            'cancel_prolong' => $this->autoRenewOff($item),
            'close' => $this->close($item),
            'suspend' => $this->toggle($item, 'service.postsuspend'),
            'resume' => $this->toggle($item, 'service.postresume'),
            'setparam' => $this->setParam($item),
            'sync_item' => $this->syncItem($item),
            'get_contact_type' => $this->contactTypes(),
            default => '',
        };
    }

    private function order(int $item, bool $transfer): string
    {
        [$row, $params, $settings, $api] = $this->context($item);
        $domain = $this->domainName($params);
        $registrar = new Registrar($api);
        if (($params[self::PARAM_DOMAIN] ?? '') !== '') {
            $this->settlePendingInvoice($api, $item, $params, $settings);
        } else {
            $years = max(1, intdiv((int) $row['period'], 12));
            $contacts = $settings->createContacts() ? $this->contacts($api, $item, (int) $row['processingmodule']) : [];
            $ns = $this->nameservers($params);
            $order = $this->engine(fn (): OrderResult => $transfer
                ? $registrar->transfer($domain, $years, (string) ($params['auth_code'] ?? $params['authcode'] ?? ''), $ns, [], $contacts)
                : $registrar->register($domain, $years, $ns, [], $contacts));
            $id = (int) $order->firstItemId();
            $this->saveParam($item, self::PARAM_DOMAIN, (string) ($id > 0 ? $id : 'ordered'));
            $this->log->info('item ' . $item . ': ' . ($transfer ? 'transfer' : 'registration') . ' of ' . $domain . ' ordered, domain id ' . $id);
            if ($order->invoiceId !== null && !$order->invoicePaid) {
                $this->saveParam($item, 'hitechcloud_pending_invoice', (string) $order->invoiceId);
                throw ModuleError::unpaid($settings->payWithCredit() ? (string) $order->paymentNote
                    : 'HiTechCloud invoice ' . $order->invoiceId . ' is unpaid (paying from account credit is off). Pay it on my.hitechcloud.vn, then restart the operation.');
            }
        }
        $this->post('domain.open', $item);

        return '';
    }

    private function prolong(int $item): string
    {
        [$row, $params, $settings, $api] = $this->context($item);
        $marker = (string) ($row['expiredate'] ?? '') . '/' . (string) ($row['period'] ?? '');
        if (($params['hitechcloud_pending_invoice'] ?? '') !== '') {
            $this->settlePendingInvoice($api, $item, $params, $settings);
        } elseif (($params['hitechcloud_renewed_for'] ?? '') !== $marker) {
            $domain = $this->domainName($params);
            $order = $this->engine(fn (): OrderResult => (new Registrar($api))->renew($domain, max(1, intdiv((int) $row['period'], 12))));
            $this->saveParam($item, 'hitechcloud_renewed_for', $marker);
            if ($order->invoiceId !== null && !$order->invoicePaid) {
                $this->saveParam($item, 'hitechcloud_pending_invoice', (string) $order->invoiceId);
                throw ModuleError::unpaid((string) ($order->paymentNote ?? ('HiTechCloud invoice ' . $order->invoiceId . ' is unpaid.')));
            }
        }
        $this->post('service.postprolong', $item);

        return '';
    }

    private function updateNs(int $item): string
    {
        [, $params, , $api] = $this->context($item);
        $domain = $this->domainName($params);
        $ns = $this->nameservers($params);
        $this->engine(function () use ($api, $domain, $ns): void {
            (new Registrar($api))->setNameservers($domain, $ns);
        });

        return '';
    }

    private function autoRenewOff(int $item): string
    {
        [, $params, , $api] = $this->context($item);
        $this->disableAutoRenew($api, $this->domainName($params));

        return '';
    }

    private function close(int $item): string
    {
        [, $params, , $api] = $this->context($item);
        if (($params[self::PARAM_DOMAIN] ?? '') !== '') {
            $this->disableAutoRenew($api, $this->domainName($params));
        }
        $this->post('service.postclose', $item);

        return '';
    }

    private function toggle(int $item, string $post): string
    {
        [, , $settings] = $this->context($item);
        if ($settings->suspendMode() !== Settings::SUSPEND_LOCAL) {
            throw ModuleError::unsupported('The HiTechCloud User API cannot suspend or resume a domain. Set "Suspension" to "BILLmanager only" or handle it manually.');
        }
        $this->post($post, $item);

        return '';
    }

    private function setParam(int $item): string
    {
        $this->context($item);
        $this->post('service.postsetparam', $item);

        return '';
    }

    private function syncItem(int $item): string
    {
        [, $params, , $api] = $this->context($item);
        if (($params[self::PARAM_DOMAIN] ?? '') === '') {
            return '';
        }
        $details = $this->engine(fn (): array => (new Registrar($api))->details($this->domainName($params)));
        $expires = (string) ($details['expires'] ?? $details['expirydate'] ?? $details['expiry_date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $expires)) {
            $this->billing->call('service.setexpiredate', ['elid' => $item, 'expiredate' => substr($expires, 0, 10)]);
        }
        $status = strtolower((string) ($details['status'] ?? ''));
        if (isset(self::STATUS[$status])) {
            $this->billing->call('service.setstatus', ['elid' => $item, 'service_status' => self::STATUS[$status]]);
        }
        if ($status !== '' && $status !== strtolower($params['hitechcloud_status'] ?? '')) {
            $this->saveParam($item, 'hitechcloud_status', (string) $details['status']);
        }

        return '';
    }

    private function contactTypes(): string
    {
        $doc = Xml::doc();
        $doc->addAttribute('ns', 'require');
        $doc->addAttribute('auth_code', 'require');
        foreach (['owner', 'admin', 'tech', 'bill'] as $type) {
            $doc->addChild('contact_type', $type);
        }

        return (string) $doc->asXML();
    }

    private function disableAutoRenew(Api $api, string $domain): void
    {
        $this->engine(function () use ($api, $domain): void {
            (new Registrar($api))->setAutoRenew($domain, false);
        });
        $this->log->info($domain . ': auto-renew turned off upstream (the User API cannot delete domains; the domain expires)');
    }

    /**
     * Creates (once) the owner contact on my.hitechcloud.vn from the BILLmanager domain contact and links
     * the other roles to it when they use the same BILLmanager contact.
     *
     * @return array<string, int>
     */
    private function contacts(Api $api, int $item, int $module): array
    {
        $map = ['owner' => 'registrant', 'admin' => 'admin', 'tech' => 'tech', 'bill' => 'billing'];
        $byProfile = [];
        $out = [];
        $registrar = new Registrar($api);
        foreach ($this->billing->domainContacts($item, $module) as $type => $c) {
            if (!isset($map[$type])) {
                continue;
            }
            $external = (int) ($c['externalid'] ?? 0);
            if ($external <= 0 && isset($byProfile[$c['service_profile']])) {
                $external = $byProfile[$c['service_profile']];
            }
            if ($external <= 0) {
                $external = $this->engine(fn (): int => $registrar->createContact($this->contactPayload($c)));
                $this->billing->call('service_profile2processingmodule.edit', [
                    'sok' => 'ok', 'processingmodule' => $module, 'service_profile' => $c['service_profile'], 'type' => $type, 'externalid' => $external,
                ]);
            }
            $byProfile[$c['service_profile']] = $external;
            $out[$map[$type]] = $external;
        }

        return $out;
    }

    /**
     * @param array<string, string> $c BILLmanager domain contact parameters
     * @return array<string, string|null>
     */
    private function contactPayload(array $c): array
    {
        $company = $c['company'] ?? $c['company_locale'] ?? '';
        $country = ctype_digit((string) ($c['location_country'] ?? '')) ? $this->billing->countryIso2((int) $c['location_country']) : ($c['location_country'] ?? null);

        return [
            'type' => ($c['profiletype'] ?? '1') === '1' ? 'Private' : 'Company',
            'firstname' => $c['firstname'] ?? $c['firstname_locale'] ?? '',
            'lastname' => $c['lastname'] ?? $c['lastname_locale'] ?? '',
            'companyname' => $company,
            'taxid' => $c['inn'] ?? null,
            'nationalid' => $c['passport'] ?? null,
            'email' => $c['email'] ?? '',
            'phonenumber' => $c['phone'] ?? $c['mobile'] ?? '',
            'country' => $country,
            'state' => $c['location_state'] ?? null,
            'city' => $c['location_city'] ?? null,
            'address1' => $c['location_address'] ?? null,
            'postcode' => $c['location_postcode'] ?? null,
        ];
    }

    /** @param array<string, string> $params */
    private function domainName(array $params): string
    {
        $domain = strtolower(trim((string) ($params['domain'] ?? '')));
        if ($domain === '') {
            throw ModuleError::config('The service has no "domain" parameter.');
        }

        return $domain;
    }

    /**
     * @param array<string, string> $params
     * @return list<string>
     */
    private function nameservers(array $params): array
    {
        $ns = [];
        for ($i = 0; $i < 10; $i++) {
            $v = trim((string) ($params['ns' . $i] ?? ''));
            if ($v !== '') {
                $ns[] = strtolower($v);
            }
        }
        if ($ns === [] && ($params['ns'] ?? '') !== '') {
            $ns = array_values(array_filter(preg_split('/[\s,]+/', strtolower($params['ns'])) ?: []));
        }

        return $ns;
    }
}
