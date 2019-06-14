<?php

namespace Axioma\MssqlBundle\CascadeByTrigger\EventListener;

use Axioma\MssqlBundle\CascadeByTrigger\CascadeByTriggerService;
use Doctrine\Bundle\DoctrineBundle\Command\Proxy\DropSchemaDoctrineCommand;
use Doctrine\Bundle\DoctrineBundle\Command\Proxy\UpdateSchemaDoctrineCommand;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 *
 */
class SchemaCommandsListener implements EventSubscriberInterface
{
    /** @var CascadeByTriggerService */
    protected $cascadeByTriggerService;

    /**
     * SchemaUpdateCommandListener constructor.
     * @param CascadeByTriggerService $cascadeByTriggerService
     */
    public function __construct(CascadeByTriggerService $cascadeByTriggerService)
    {
        $this->cascadeByTriggerService = $cascadeByTriggerService;
    }

    public static function getSubscribedEvents()
    {
        return [
            ConsoleEvents::COMMAND   => 'onCommand',
            ConsoleEvents::TERMINATE => 'onTerminate',
        ];
    }

    /**
     * @param ConsoleCommandEvent $event
     */
    public function onCommand(ConsoleCommandEvent $event)
    {
        $command = $event->getCommand();

        if ($command instanceof DropSchemaDoctrineCommand) {
            $command->mergeApplicationDefinition();
            $input = new ArgvInput(null, $command->getDefinition());
            $output = new ConsoleOutput();

            $dumpSql = true === $input->getOption('dump-sql');
            $force   = true === $input->getOption('force');

            if ($dumpSql || $force) {
                $sql = $this->cascadeByTriggerService->removeTriggers(!$dumpSql);

                if ($dumpSql) {
                    $output->writeln($sql);
                }
            }
        }
    }

    /**
     * @param ConsoleTerminateEvent $event
     */
    public function onTerminate(ConsoleTerminateEvent $event)
    {
        $command = $event->getCommand();

        if ($command instanceof UpdateSchemaDoctrineCommand) {
            $input = new ArgvInput(null, $command->getDefinition());
            $output = new ConsoleOutput();

            $dumpSql = true === $input->getOption('dump-sql');
            $force   = true === $input->getOption('force');

            if ($dumpSql || $force) {
                $sql = $this->cascadeByTriggerService->updateTriggers(!$dumpSql);

                if ($dumpSql) {
                    $output->writeln($sql);
                }
            }
        }
    }
}
