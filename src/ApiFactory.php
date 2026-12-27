<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager;

use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use HiTechCloud\BillManager\Exception\ModuleError;
use HiTechCloud\Reseller\Api;
use HiTechCloud\Reseller\ClientFactory;
use Psr\Http\Message\RequestInterface;

/**
 * Builds the reseller engine Api from module settings.
 *
 * HITECHCLOUD_ONLY_HOST (optional) locks every request to one host, e.g. ote.hitechcloud.vn while testing.
 */
class ApiFactory
{
    /** @param (callable)|null $handler Guzzle handler (tests) */
    public function __construct(private readonly mixed $handler = null)
    {
    }

    public function create(Settings $settings): Api
    {
        $config = $settings->config();
        $stack = HandlerStack::create($this->handler === null ? null : $this->handler);
        $only = getenv('HITECHCLOUD_ONLY_HOST');
        if (is_string($only) && $only !== '') {
            $stack->push(Middleware::mapRequest(static function (RequestInterface $r) use ($only): RequestInterface {
                if (strtolower($r->getUri()->getHost()) !== strtolower($only)) {
                    throw new ModuleError('hitechcloud_config', 'Request to ' . $r->getUri()->getHost() . ' blocked: HITECHCLOUD_ONLY_HOST=' . $only, '', false);
                }

                return $r;
            }));
        }
        $options = ['handler' => $stack];
        if ($this->handler !== null) {
            $options['sleep'] = static function (): void {
            };
        }

        return new Api($config, ClientFactory::create($config, $options));
    }
}
