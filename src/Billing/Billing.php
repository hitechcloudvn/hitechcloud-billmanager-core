<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Billing;

use SimpleXMLElement;

/**
 * What a module needs from BILLmanager: read services, tariffs and module settings, and call
 * BILLmanager functions (post* completion functions, service.saveparam, ...).
 */
interface Billing
{
    /**
     * Service row: id, pricelist, lastpricelist, period (months), status, expiredate, processingmodule, account, itemtype (internal name).
     *
     * @return array<string, string|null>
     */
    public function item(int $item): array;

    /** @return array<string, string> service parameters (itemparam) */
    public function itemParams(int $item): array;

    /** @return array<string, string|null> tariff row: id, name, intname, itemtype */
    public function pricelist(int $pricelist): array;

    /** @return array<string, string> additional tariff parameters (pricelistparam) */
    public function pricelistParams(int $pricelist): array;

    /** @return array<string, string> decrypted settings of a processing module (processing.edit) */
    public function moduleParams(int $module): array;

    /**
     * Domain contacts linked to a service, keyed by contact type (owner, admin, tech, bill, customer).
     * Each entry: service_profile, externalid, externalpassword + all service_profileparam values.
     *
     * @return array<string, array<string, string>>
     */
    public function domainContacts(int $item, int $module): array;

    public function countryIso2(int $countryId): ?string;

    /** Number of attempts of a running operation so far (0 when unknown). */
    public function runningOperationTries(int $runningOperation): int;

    /**
     * Calls a BILLmanager function (mgrctl -m billmgr -o xml <func> k=v ...).
     *
     * @param array<string, string|int> $params
     */
    public function call(string $function, array $params = []): SimpleXMLElement;
}
