<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager;

use HiTechCloud\BillManager\Billing\Billing;
use HiTechCloud\BillManager\Exception\ModuleError;

/**
 * Finds the HiTechCloud product (and config options) of a BILLmanager tariff, in this order:
 * 1. tariff parameter hitechcloud_product_id (+ hitechcloud_config JSON) from pricelistparam;
 * 2. line "<tariff id>=<product id> [JSON]" in the module setting product_map;
 * 3. the tariff "internal name" (pricelist.intname) when it is a number.
 */
final class ProductResolver
{
    public function __construct(private readonly Billing $billing)
    {
    }

    /** @return array{product: int, config: array<int|string, mixed>} */
    public function resolve(int $pricelist, Settings $settings): array
    {
        $params = $this->billing->pricelistParams($pricelist);
        $config = Settings::json($params['hitechcloud_config'] ?? '', 'tariff ' . $pricelist);
        $product = (int) ($params['hitechcloud_product_id'] ?? 0);
        if ($product > 0) {
            return ['product' => $product, 'config' => $config];
        }
        $map = $settings->productMap();
        if (isset($map[$pricelist])) {
            return ['product' => $map[$pricelist]['product'], 'config' => $map[$pricelist]['config'] ?: $config];
        }
        $intname = trim((string) ($this->billing->pricelist($pricelist)['intname'] ?? ''));
        if ($intname !== '' && ctype_digit($intname)) {
            return ['product' => (int) $intname, 'config' => $config];
        }

        throw ModuleError::config('Tariff ' . $pricelist . ' is not linked to a HiTechCloud product: add "' . $pricelist
            . '=<product id>" to the module setting "Product map" (or set the tariff parameter hitechcloud_product_id).');
    }
}
