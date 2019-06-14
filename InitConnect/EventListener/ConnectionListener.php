<?php

namespace Axioma\MssqlBundle\InitConnect\EventListener;

use Doctrine\DBAL\Event\ConnectionEventArgs;

/**
 * Class ConnectionListener
 */
class ConnectionListener
{
    /**
     * Issue initialization queries for each established database connection (MSSQL).
     *
     * @param ConnectionEventArgs $args
     * @throws \Doctrine\DBAL\DBALException
     */
    public function postConnect(ConnectionEventArgs $args)
    {
        $con = $args->getConnection();

        $sql = <<<init
            SET LOCK_TIMEOUT 10000;
            SET TRANSACTION ISOLATION LEVEL READ COMMITTED;
init;

        $con->exec($sql);
    }
}
