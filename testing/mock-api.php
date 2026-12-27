<?php

/*
 * Stateful stand-in for the HiTechCloud User API, served by "php -S 127.0.0.1:<port> mock-api.php".
 * State and request log: JSON file MOCK_API_STATE. Shapes follow the public spec (api.hitechcloud.vn/openapi.json).
 * Knobs in the state file: "credit_fails" (bool) makes POST /invoice/{id}/credit fail like an empty balance,
 * "suspend_fails" (bool) answers 501 ote_not_simulated to VM / power actions, "upgrade_fails" (bool) refuses upgrades.
 */

declare(strict_types=1);

$file = (string) getenv('MOCK_API_STATE');
$fh = fopen($file, 'c+');
flock($fh, LOCK_EX);
$state = json_decode((string) stream_get_contents($fh), true) ?: [];
$state += ['seq' => 100, 'services' => [], 'domains' => [], 'invoices' => [], 'requests' => [], 'credit_fails' => false, 'suspend_fails' => false];

$method = $_SERVER['REQUEST_METHOD'];
$path = preg_replace('#^/api#', '', (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$body = json_decode((string) file_get_contents('php://input'), true) ?: [];
$state['requests'][] = ['method' => $method, 'path' => $path, 'body' => $body, 'auth' => isset($_SERVER['HTTP_AUTHORIZATION'])];

$id = static function () use (&$state): int {
    return ++$state['seq'];
};
$invoice = static function (string $status = 'Unpaid') use (&$state, $id): int {
    $n = $id();
    $state['invoices'][$n] = ['id' => $n, 'status' => $status];

    return $n;
};
$code = 200;
$m = [];
$out = match (true) {
    $method === 'GET' && $path === '/details' => ['client' => ['id' => 1, 'email' => 'reseller@example.com']],
    $method === 'POST' && (bool) preg_match('#^/order/(\d+)$#', $path, $m) => (function () use (&$state, $id, $invoice, $m, $body) {
        $sid = $id();
        $state['services'][$sid] = ['id' => $sid, 'product_id' => (int) $m[1], 'status' => 'Pending', 'next_due' => '2027-01-27', 'cycle' => $body['cycle'] ?? '', 'domain' => $body['domain'] ?? ''];
        $inv = $invoice();
        $state['invoices'][$inv]['service'] = $sid;

        return ['order_num' => 'ORD' . $sid, 'invoice_id' => $inv, 'items' => [['id' => $sid, 'type' => 'Hosting']]];
    })(),
    $method === 'POST' && (bool) preg_match('#^/invoice/(\d+)/credit$#', $path, $m) => (function () use (&$state, &$code, $m) {
        if ($state['credit_fails']) {
            $code = 400;

            return ['error' => ['Insufficient account credit']];
        }
        $state['invoices'][$m[1]]['status'] = 'Paid';
        $sid = $state['invoices'][$m[1]]['service'] ?? null;
        if ($sid !== null && ($state['services'][$sid]['status'] ?? '') === 'Pending') {
            $state['services'][$sid]['status'] = 'Active';
        }

        return ['success' => true];
    })(),
    $method === 'GET' && (bool) preg_match('#^/invoice/(\d+)$#', $path, $m) => ['invoice' => $state['invoices'][$m[1]] ?? ['id' => (int) $m[1], 'status' => 'Unpaid']],
    $method === 'GET' && (bool) preg_match('#^/service/(\d+)$#', $path, $m) => ['service' => $state['services'][$m[1]] ?? []],
    $method === 'POST' && (bool) preg_match('#^/service/(\d+)/renew$#', $path, $m) => ['invoice_id' => $invoice()],
    $method === 'POST' && (bool) preg_match('#^/service/(\d+)/upgrade$#', $path, $m) => (function () use (&$state, &$code, $invoice, $m, $body) {
        if (!empty($state['upgrade_fails'])) {
            $code = 400;

            return ['error' => ['Upgrade to this package is not possible']];
        }
        $state['services'][$m[1]]['product_id'] = (int) ($body['package'] ?? 0);

        return ['invoice_id' => $invoice()];
    })(),
    $method === 'POST' && (bool) preg_match('#^/service/(\d+)/cancel$#', $path, $m) => (function () use (&$state, $m, $body) {
        $state['services'][$m[1]]['status'] = ($body['immediate'] ?? '') === 'true' ? 'Terminated' : 'Active';
        $state['services'][$m[1]]['cancel_requested'] = true;

        return ['success' => true];
    })(),
    $method === 'GET' && (bool) preg_match('#^/service/(\d+)/vms$#', $path, $m) => ['vms' => [['id' => 'vm-' . $m[1], 'status' => $state['services'][$m[1]]['vm'] ?? 'running']]],
    $method === 'POST' && (bool) preg_match('#^/service/(\d+)/(?:vms/[^/]+/)?(suspend|unsuspend|poweroff|poweron)$#', $path, $m) => (function () use (&$state, &$code, $m) {
        if ($state['suspend_fails']) {
            $code = 501;

            return ['error' => ['ote_not_simulated']];
        }
        $state['services'][$m[1]]['vm'] = in_array($m[2], ['suspend', 'poweroff'], true) ? 'suspended' : 'running';

        return ['success' => true];
    })(),
    $method === 'POST' && $path === '/domain/lookup' => ['success' => true, 'name' => $body['name'] ?? '', 'premium' => false,
        'available' => !isset($state['taken'][$body['name'] ?? '']), 'periods' => [['id' => 7, 'period' => 1, 'register' => '450000']]],
    $method === 'POST' && $path === '/domain/order' => (function () use (&$state, $id, $invoice, $body) {
        $did = $id();
        $state['domains'][$did] = ['id' => $did, 'name' => $body['name'], 'status' => 'Pending Registration', 'expires' => '2027-12-27',
            'ns' => $body['nameservers'] ?? [], 'autorenew' => true, 'registrant' => $body['registrant'] ?? null, 'action' => $body['action'] ?? ''];
        $inv = $invoice();

        return ['order_num' => 'DOM' . $did, 'invoice_id' => $inv, 'items' => [['id' => $did, 'type' => 'Domain']]];
    })(),
    $method === 'GET' && (bool) preg_match('#^/domain/name/(.+)$#', $path, $m) => (function () use (&$state, $m) {
        foreach ($state['domains'] as $d) {
            if ($d['name'] === urldecode($m[1])) {
                return ['details' => $d];
            }
        }
        return [];
    })(),
    $method === 'GET' && $path === '/domain' => ['domains' => array_values($state['domains']), 'page' => ['total' => 1]],
    $method === 'GET' && (bool) preg_match('#^/domain/(\d+)$#', $path, $m) => ['details' => $state['domains'][$m[1]] ?? []],
    $method === 'POST' && (bool) preg_match('#^/domain/(\d+)/renew$#', $path, $m) => (function () use (&$state, $invoice, $m) {
        $state['domains'][$m[1]]['expires'] = '2028-12-27';

        return ['invoice_id' => $invoice()];
    })(),
    $method === 'PUT' && (bool) preg_match('#^/domain/(\d+)/ns$#', $path, $m) => (function () use (&$state, $m, $body) {
        $state['domains'][$m[1]]['ns'] = $body['nameservers'] ?? [];

        return ['success' => true];
    })(),
    $method === 'PUT' && (bool) preg_match('#^/domain/(\d+)/autorenew$#', $path, $m) => (function () use (&$state, $m, $body) {
        $state['domains'][$m[1]]['autorenew'] = (bool) ($body['autorenew'] ?? false);

        return ['success' => true];
    })(),
    $method === 'POST' && $path === '/contact' => ['contact_id' => $id()],
    default => (function () use (&$code) {
        $code = 404;

        return ['error' => ['not_found']];
    })(),
};
ftruncate($fh, 0);
rewind($fh);
fwrite($fh, (string) json_encode($state));
flock($fh, LOCK_UN);
fclose($fh);
http_response_code($code);
header('Content-Type: application/json');
echo json_encode($out);
