<?php

namespace Axioma\MssqlBundle\CascadeByTrigger;

use Axioma\MssqlBundle\CascadeByTrigger\EventListener\LoadClassMetadataListener;
use Axioma\MssqlBundle\Security\Acl\Dbal\Schema;
use Doctrine\Common\Annotations\AnnotationReader;
use Doctrine\DBAL\DBALException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\ClassMetadata;
use Axioma\MssqlBundle\CascadeByTrigger\Annotation\CascadeByTrigger as CascadeByTriggerAnnotation;

/**
 *
 */
class CascadeByTriggerService
{
    const TRIGGER_PREFIX = 'cascade_trigger_';

    /**
     * @var AnnotationReader
     */
    protected $reader;

    /** @var EntityManager */
    protected $em;

    /** @var LoadClassMetadataListener */
    protected $eventListener;

    /** @var Schema|null */
    protected $aclSchema;

    protected $triggerMapping = [];

    /**
     * CascadeByTriggerService constructor.
     * @param AnnotationReader $reader
     * @param EntityManager $em
     * @param LoadClassMetadataListener $eventListener
     * @param Schema $aclSchema
     */
    public function __construct(
        AnnotationReader $reader,
        EntityManager $em,
        LoadClassMetadataListener $eventListener,
        Schema $aclSchema = null
    ) {
        $this->reader = $reader;
        $this->em = $em;
        $this->eventListener = $eventListener;
        $this->aclSchema = $aclSchema;
    }

    /**
     * @param bool $execute
     * @return string
     */
    public function updateTriggers($execute = true)
    {
        $this->triggerMapping = [];

        $sqlQueries = [];

        $allMetadata = $this->em->getMetadataFactory()->getAllMetadata();

        /** @var ClassMetadata $metadata */
        foreach ($allMetadata as $metadata) {
            if (count($metadata->getIdentifier()) == 0) {
                continue;
            }

            $this->extractTriggerMappingsFromMetadata($metadata);

            $tableName = $metadata->getTableName();
            $sqlQueries[] = $this->getDropTriggerSql($tableName);
        }

        if (null !== $this->aclSchema) {
            foreach (array_keys($this->aclSchema->getTriggerMappings()) as $tableName) {
                $sqlQueries[] = $this->getDropTriggerSql($tableName);
            }

            $this->triggerMapping = array_merge($this->triggerMapping, $this->aclSchema->getTriggerMappings());
        }

        foreach ($this->triggerMapping as $tableName => $tableTriggerMappings) {
            $sqlQueries[] = $this->getCreateTriggerSql(
                $tableName,
                $tableTriggerMappings['delete'],
                $tableTriggerMappings['set null']
            );
        }

        if ($execute) {
            $this->em->getConnection()->beginTransaction();

            foreach ($sqlQueries as $sql) {
                $query = $this->em->getConnection()->prepare($sql);
                try {
                $query->execute();
                } catch (DBALException $e) {
                    echo 'Exception! when trying to run SQL ' . $sql . ' exception '.$e->getMessage(). ' was met';
                }
            }

            $this->em->getConnection()->commit();
        }

        return implode(PHP_EOL, $sqlQueries);
    }

    /**
     * @param bool $execute
     * @return string
     */
    public function removeTriggers($execute = true)
    {
        $sqlQueries = [];
        $allMetadata = $this->em->getMetadataFactory()->getAllMetadata();

        /** @var ClassMetadata $metadata */
        foreach ($allMetadata as $metadata) {
            $sqlQueries[] = $this->getDropTriggerSql($metadata->getTableName());
        }

        if (null !== $this->aclSchema) {
            foreach (array_keys($this->aclSchema->getTriggerMappings()) as $tableName) {
                $sqlQueries[] = $this->getDropTriggerSql($tableName);
            }
        }

        if ($execute) {
            foreach ($sqlQueries as $sql) {
                $this->em->getConnection()->beginTransaction();

                $query = $this->em->getConnection()->prepare($sql);
                $query->execute();

                $this->em->getConnection()->commit();
            }
        }

        return implode(PHP_EOL, $sqlQueries);
    }

    /**
     * @param string $tableName
     * @param string $selfColumn
     * @param string $assocTableName
     * @param string $foreignKey
     */
    protected function addDeleteTriggerMapping($tableName, $selfColumn, $assocTableName, $foreignKey) {
        if (!array_key_exists($tableName, $this->triggerMapping)) {
            $this->triggerMapping[$tableName] = ['delete' => [], 'set null' => []];
        }

        $this->triggerMapping[$tableName]['delete'][] = [$selfColumn, $assocTableName, $foreignKey];
    }

    /**
     * @param string $tableName
     * @param string $selfColumn
     * @param string $assocTableName
     * @param string $foreignKey
     */
    protected function addSetNullTriggerMapping($tableName, $selfColumn, $assocTableName, $foreignKey) {
        if (!array_key_exists($tableName, $this->triggerMapping)) {
            $this->triggerMapping[$tableName] = ['delete' => [], 'set null' => []];
        }

        $this->triggerMapping[$tableName]['set null'][] = [$selfColumn, $assocTableName, $foreignKey];
    }

    /**
     * @param ClassMetadata $metadata
     */
    protected function extractTriggerMappingsFromMetadata(ClassMetadata $metadata)
    {
        foreach ($metadata->getAssociationNames() as $fieldName) {
            $mapping = $metadata->getAssociationMapping($fieldName);

            if (!$mapping['isOwningSide']) {
                continue;
            }

            $fieldName = $mapping['fieldName'];
            $annotation = $this->reader->getPropertyAnnotation(
                new \ReflectionProperty($metadata->getName(), $fieldName),
                CascadeByTriggerAnnotation::class
            );

            if ($annotation == null) {
                continue;
            }

            $targetMetadata = $this->em->getClassMetadata($mapping['targetEntity']);

            if ($mapping['type'] & ClassMetadata::TO_ONE) {
                $joinColumn = $mapping['joinColumns'][0];

                if (
                    !array_key_exists('originalOnDelete', $joinColumn)
                    || !in_array($joinColumn['originalOnDelete'], ['CASCADE', 'SET NULL'])
                ) {
                    continue;
                }

                $tableName = $targetMetadata->getTableName(); // Table on which the trigger will created
                $selfColumn = $joinColumn['referencedColumnName'];
                $assocTableName = $metadata->getTableName();
                $foreignKey = $joinColumn['name'];

                if ($joinColumn['originalOnDelete'] == 'CASCADE') {
                    $this->addDeleteTriggerMapping($tableName, $selfColumn, $assocTableName, $foreignKey);
                } else {
                    $this->addSetNullTriggerMapping($tableName, $selfColumn, $assocTableName, $foreignKey);
                }
            }

            if ($mapping['type'] & ClassMetadata::MANY_TO_MANY) {
                $joinTable = $mapping['joinTable'];
                $joinColumn = $joinTable['joinColumns'][0];
                $inverseJoinColumn = $joinTable['inverseJoinColumns'][0];
                $assocTableName = $joinTable['name'];

                if (
                    array_key_exists('originalOnDelete', $joinColumn)
                    && in_array($joinColumn['originalOnDelete'], ['CASCADE', 'SET NULL'])
                ) {
                    $tableName = $metadata->getTableName();// Table on which the trigger will created
                    $selfColumn = $joinColumn['referencedColumnName'];
                    $foreignKey = $joinColumn['name'];

                    if ($joinColumn['originalOnDelete'] == 'CASCADE') {
                        $this->addDeleteTriggerMapping($tableName, $selfColumn, $assocTableName, $foreignKey);
                    } else {
                        $this->addSetNullTriggerMapping($tableName, $selfColumn, $assocTableName, $foreignKey);
                    }
                }

                if (
                    array_key_exists('originalOnDelete', $inverseJoinColumn)
                    && in_array($inverseJoinColumn['originalOnDelete'], ['CASCADE', 'SET NULL'])
                ) {
                    $tableName = $targetMetadata->getTableName();// Table on which the trigger will created
                    $selfColumn = $joinColumn['referencedColumnName'];
                    $foreignKey = $joinColumn['name'];

                    if ($inverseJoinColumn['originalOnDelete'] == 'CASCADE') {
                        $this->addDeleteTriggerMapping($tableName, $selfColumn, $assocTableName, $foreignKey);
                    } else {
                        $this->addSetNullTriggerMapping($tableName, $selfColumn, $assocTableName, $foreignKey);
                    }
                }
            }
        }
    }

    /**
     * @param string $tableName
     * @param array $deleteMappings [[$selfColumn, $assocTableName, $foreignKey], ...]
     * @param array $setNullMappings [[$selfColumn, $assocTableName, $foreignKey], ...]
     * @return string
     */
    protected function getCreateTriggerSql($tableName, $deleteMappings, $setNullMappings)
    {
        $triggerName = self::TRIGGER_PREFIX.$tableName;
        $assocDeletions = [];
        $assocSetNulls = [];

        foreach ($deleteMappings as $deleteMapping) {
            list($selfColumn, $assocTableName, $foreignKey) = $deleteMapping;
            $assocDeletions[] = sprintf(
                'DELETE FROM %s WHERE %s IN (SELECT %s FROM DELETED);',
                $assocTableName,
                $foreignKey,
                $selfColumn
            );
        }

        foreach ($setNullMappings as $setNullMapping) {
            list($selfColumn, $assocTableName, $foreignKey) = $setNullMapping;
            $assocDeletions[] = sprintf(
                'UPDATE %s SET %s = NULL WHERE %s IN (SELECT %s FROM DELETED);',
                $assocTableName,
                $foreignKey,
                $foreignKey,
                $selfColumn
            );
        }

        $idColumn = 'id';
        $selfDeletion = sprintf(
            'DELETE FROM %s WHERE %s IN (SELECT %s FROM DELETED);',
            $tableName,
            $idColumn,
            $idColumn
        );

        return sprintf(
            implode(PHP_EOL, [
                "IF (OBJECT_ID('%s', 'U') IS NOT NULL) EXEC (",
                "'CREATE TRIGGER %s",
                '    ON %s',
                '    INSTEAD OF DELETE',
                'AS',
                'BEGIN',
                '    SET NOCOUNT ON;',
                '    %s',
                '    %s',
                '    %s',
                "END')",
            ]),
            $triggerName,
            $triggerName,
            $tableName,
            implode(PHP_EOL, $assocDeletions),
            implode(PHP_EOL, $assocSetNulls),
            $selfDeletion
        );
    }

    /**
     * @param string $tableName
     * @return string
     */
    protected function getDropTriggerSql($tableName)
    {
        $triggerName = self::TRIGGER_PREFIX.$tableName;

        return sprintf(
            'IF EXISTS (SELECT * FROM sys.objects WHERE type = \'TR\' AND name = \'%s\') DROP TRIGGER %s;',
            $triggerName,
            $triggerName
        );
    }
}
