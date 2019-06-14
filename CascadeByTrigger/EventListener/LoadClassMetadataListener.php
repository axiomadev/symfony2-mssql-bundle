<?php

namespace Axioma\MssqlBundle\CascadeByTrigger\EventListener;

use Doctrine\Common\Annotations\AnnotationReader;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Axioma\MssqlBundle\CascadeByTrigger\Annotation\CascadeByTrigger as CascadeByTriggerAnnotation;

/**
 *
 */
class LoadClassMetadataListener
{
    /**
     * @var AnnotationReader
     */
    protected $reader;

    /**
     * LoadClassMetadataListener constructor.
     * @param AnnotationReader $reader
     */
    public function __construct(AnnotationReader $reader)
    {
        $this->reader = $reader;
    }

    /**
     * Set onDelete = null in associations annotated with CascadeByTrigger
     *
     * @param LoadClassMetadataEventArgs $eventArgs
     */
    public function loadClassMetadata(LoadClassMetadataEventArgs $eventArgs)
    {
        $this->disableOnDelete($eventArgs->getClassMetadata());
    }

    /**
     * Set onDelete = null in associations annotated with CascadeByTrigger
     *
     * @param ClassMetadata $metadata
     */
    protected function disableOnDelete(ClassMetadata $metadata)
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

            if ($mapping['type'] & ClassMetadata::TO_ONE) {
                $mapping['joinColumns'][0]['originalOnDelete'] = $mapping['joinColumns'][0]['onDelete'];
                $mapping['joinColumns'][0]['onDelete'] = null;
            }

            if ($mapping['type'] & ClassMetadata::MANY_TO_MANY) {
                $mapping['joinTable']['joinColumns'][0]['originalOnDelete']
                    = $mapping['joinTable']['joinColumns'][0]['onDelete'];
                $mapping['joinTable']['joinColumns'][0]['onDelete'] = null;

                $mapping['joinTable']['inverseJoinColumns'][0]['originalOnDelete']
                    = $mapping['joinTable']['inverseJoinColumns'][0]['onDelete'];
                $mapping['joinTable']['inverseJoinColumns'][0]['onDelete'] = null;
            }

            $metadata->setAssociationOverride($fieldName, $mapping);
        }
    }
}
