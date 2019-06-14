<?php

namespace Axioma\MssqlBundle\StoredRoutines\EventListener;

use Axioma\MssqlBundle\StoredRoutines\RoutinesGenerator;
use Doctrine\Bundle\DoctrineBundle\Command\Proxy\DropSchemaDoctrineCommand;
use Doctrine\Bundle\DoctrineBundle\Command\Proxy\UpdateSchemaDoctrineCommand;
use Doctrine\ORM\EntityManager;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Class SchemaCommandsListener
 *
 * Listens for schema update/drop events and perform additional routines definition.
 */
class SchemaCommandsListener implements EventSubscriberInterface
{
    /** @var EntityManager */
    protected $em;

    /** @var RoutinesGenerator */
    protected $routinesGenerator;

    /**
     * @param EntityManager $em
     */
    public function __construct(EntityManager $em)
    {
        $this->em = $em;
        $this->routinesGenerator = new RoutinesGenerator();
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
                if ($dumpSql) {
                    $output->writeln($this->routinesGenerator->removeRoutinesStatement());
                } else {
                    $this->routinesGenerator->removeRoutines($this->em->getConnection());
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
                if ($dumpSql) {
                    $output->writeln($this->routinesGenerator->removeRoutinesStatement());
                } else {
                    $this->routinesGenerator->removeRoutines($this->em->getConnection());
                }

                if ($dumpSql) {
                    $output->writeln($this->routinesGenerator->createRoutinesStatement());
                } else {
                    $this->routinesGenerator->createRoutines($this->em->getConnection());
                }

                $this->ensureReadCommittedSnapshotIsOn($dumpSql, $output);
            }
        }
    }

    /**
     * Note: ALTER DATABASE query may fail in case of insufficient permissions. Please issue this query manually in this case.
     *
     * @param $dumpSql
     * @param OutputInterface $output
     * @throws \Doctrine\DBAL\DBALException
     */
    public function ensureReadCommittedSnapshotIsOn($dumpSql, OutputInterface $output)
    {
        $con = $this->em->getConnection();
        $dbName = $con->getDatabase();

        $stmt = $con->prepare('SELECT [is_read_committed_snapshot_on] FROM [sys].[databases] WHERE [name] = ?');
        $stmt->execute([$dbName]);
        $isReadCommittedSnapshot = (bool)$stmt->fetchColumn();

        if (!$isReadCommittedSnapshot) {
            $sql = sprintf('ALTER DATABASE [%s] SET READ_COMMITTED_SNAPSHOT ON WITH ROLLBACK IMMEDIATE;', $dbName);

            if ($dumpSql) {
                $output->writeln($sql);
            } else {
                $con->exec($sql);
            }
        }
    }
}
