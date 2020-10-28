<?php

namespace Axioma\MssqlBundle\InitConnect\EventListener;

use Doctrine\DBAL\Connections\MasterSlaveConnection;
use Doctrine\DBAL\Event\ConnectionEventArgs;
use Lsw\DoctrinePdoDblib\Doctrine\Platforms\SQLServer2008Platform;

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

        if($con->getDatabasePlatform() instanceof SQLServer2008Platform) {
            if (!($con instanceof MasterSlaveConnection) || $con->isConnectedToMaster()) {
                $sql = <<<init
                SET LOCK_TIMEOUT 10000;
                SET TRANSACTION ISOLATION LEVEL READ COMMITTED;
    init;

                $con->exec($sql);
            }
        }
    }
}
