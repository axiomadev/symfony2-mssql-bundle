<?php

namespace Axioma\MssqlBundle\StoredRoutines;

use Doctrine\DBAL\Connection;

/**
 * Class RoutinesGenerator
 *
 * Contains stored routines for the project.
 */
class RoutinesGenerator
{
    /** @var array every automatically defined function should be placed here */
    private $functions = [
        [
            'name' => 'LPAD',
            'full' => 'dbo.LPAD',
        ],
        [
            'name' => 'RPAD',
            'full' => 'dbo.RPAD',
        ],
        [
            'name' => 'ROUNDINT',
            'full' => 'dbo.ROUNDINT',
        ],
    ];

    /**
     * MySQL LPAD analogue
     *
     * @return string
     */
    public function getLPADDefinition()
    {
        return <<<LPAD
            CREATE FUNCTION dbo.LPAD
            (
                @string VARCHAR(255), -- Initial string
                @length INT,          -- Size of final string
                @pad CHAR             -- Pad character
            )
            RETURNS VARCHAR(255)
            AS
            BEGIN
                RETURN REPLICATE(@pad, @length - LEN(@string)) + @string;
            END

LPAD;
    }

    /**
     * MySQL RPAD analogue
     *
     * @return string
     */
    public function getRPADDefinition()
    {
        return <<<RPAD
            CREATE FUNCTION dbo.RPAD
            (
                @string VARCHAR(255), -- Initial string
                @length INT,          -- Size of final string
                @pad CHAR             -- Pad character
            )
            RETURNS VARCHAR(255)
            AS
            BEGIN
                RETURN @string + REPLICATE(@pad, @length - LEN(@string));
            END

RPAD;
    }

    /**
     * MySQL ROUND(x) analogue
     *
     * @return string
     */
    public function getROUNDINTDefinition()
    {
        return <<<ROUNDINT
            CREATE FUNCTION dbo.ROUNDINT
            (
                @arg FLOAT
            )
            RETURNS INT
            AS
            BEGIN
                RETURN CAST(ROUND(@arg, 0) AS INT);
            END

ROUNDINT;
    }

    /**
     * Get SQL for all declared routines
     *
     * @return string
     */
    public function createRoutinesStatement()
    {
        $sql = '';

        foreach ($this->functions as $definition) {
            $definitionName = 'get' . $definition['name'] . 'Definition';

            $sql .= $this->$definitionName($definition) . PHP_EOL;
        }

        return $sql;
    }

    /**
     * Get SQL to remove all declared routines
     *
     * @return string
     */
    public function removeRoutinesStatement()
    {
        $sql = '';

        foreach ($this->functions as $definition) {
            $sql .= $this->_removeRoutineStatement($definition) . PHP_EOL;
        }

        return $sql;
    }

    /**
     * Create all declared routines
     *
     * @param Connection $connection
     */
    public function createRoutines(Connection $connection)
    {
        foreach ($this->functions as $definition) {
            $definitionName = 'get' . $definition['name'] . 'Definition';

            $sql = $this->$definitionName($definition);

            if ($sql) {
                $connection->exec($sql);
            }
        }
    }

    /**
     * Remove all declared routines
     *
     * @param Connection $connection
     */
    public function removeRoutines(Connection $connection)
    {
        foreach ($this->functions as $definition) {
            $sql = $this->_removeRoutineStatement($definition);

            if ($sql) {
                $connection->exec($sql);
            }
        }
    }

    /**
     * @param $definition
     *
     * @return string
     */
    private function _removeRoutineStatement($definition)
    {
        return <<<DEF
            IF EXISTS (SELECT * FROM sys.objects WHERE type = 'FN' AND name = '$definition[name]') DROP FUNCTION $definition[full];

DEF;
    }
}
