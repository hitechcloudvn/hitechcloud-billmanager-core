<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager;

use HiTechCloud\BillManager\Billing\Billing;
use HiTechCloud\BillManager\Billing\Mgrctl;
use HiTechCloud\BillManager\Billing\MgrctlBilling;
use HiTechCloud\BillManager\Cli\Arguments;
use HiTechCloud\BillManager\Exception\ModuleError;
use HiTechCloud\BillManager\Module\AbstractModule;
use HiTechCloud\BillManager\Module\RegistrarModule;
use HiTechCloud\BillManager\Module\ServiceModule;
use HiTechCloud\BillManager\Xml\Xml;
use Throwable;

/**
 * Entry point of a processing module executable (processing/pmhitechcloud<group>).
 *
 * Errors: the error XML is written to stdout once; when BILLmanager passed --runningoperation the error is
 * saved on the operation (runningoperation.edit). Configuration errors, and errors after 10 attempts, switch
 * the operation to manual mode and create a task for the department of the module (task.gettype + task.edit),
 * as described in ISPsystem's registrar module guide.
 */
final class Runner
{
    public const MAX_TRIES = 10;

    public function __construct(
        private readonly Definition $definition,
        private readonly Billing $billing,
        private readonly ApiFactory $apis,
        private readonly Log $log,
    ) {
    }

    public static function forGroup(string $group): self
    {
        $definition = Definition::for($group);
        $log = new Log($definition->module());

        return new self($definition, new MgrctlBilling(new Mgrctl(null, $log)), new ApiFactory(), $log);
    }

    public function module(): AbstractModule
    {
        return $this->definition->isRegistrar()
            ? new RegistrarModule($this->definition, $this->billing, $this->apis, $this->log)
            : new ServiceModule($this->definition, $this->billing, $this->apis, $this->log);
    }

    /**
     * @param list<string> $argv
     * @param callable(): string|null $stdin
     * @return array{0: int, 1: string} exit code and stdout
     */
    public function run(array $argv, ?callable $stdin = null): array
    {
        $args = Arguments::parse($argv);
        if ($args->isSelfTest()) {
            return [0, '(c) ISPsystem.com'];
        }
        $stdin ??= static fn (): string => (string) stream_get_contents(STDIN);
        $this->log->debug('command ' . $args->command() . ' item ' . $args->int('item') . ' operation ' . $args->int('runningoperation'));
        try {
            return [0, $this->module()->handle($args, $stdin)];
        } catch (Throwable $e) {
            $error = $e instanceof ModuleError ? $e : new ModuleError('hitechcloud_error', $e->getMessage(), '', true, $e);
            $this->log->error($args->command() . ' item ' . $args->int('item') . ': ' . $error->type . ': ' . $error->getMessage());
            $this->report($args, $error);

            return [1, Xml::error($error)];
        }
    }

    private function report(Arguments $args, ModuleError $error): void
    {
        $operation = $args->int('runningoperation');
        if ($operation <= 0) {
            return;
        }
        try {
            $this->billing->call('runningoperation.edit', ['elid' => $operation, 'sok' => 'ok', 'errorxml' => Xml::error($error)]);
            $item = $args->int('item');
            if ($item > 0 && (!$error->retryable || $this->billing->runningOperationTries($operation) >= self::MAX_TRIES)) {
                $this->billing->call('runningoperation.setmanual', ['elid' => $operation]);
                $type = trim((string) ($this->billing->call('task.gettype', ['operation' => $args->command()])->task_type ?? ''));
                if ($type !== '') {
                    $this->billing->call('task.edit', ['sok' => 'ok', 'item' => $item, 'runningoperation' => $operation, 'type' => $type]);
                }
            }
        } catch (Throwable $e) {
            $this->log->error('could not record the error on running operation ' . $operation . ': ' . $e->getMessage());
        }
    }
}
