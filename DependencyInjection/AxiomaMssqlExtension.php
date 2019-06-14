<?php

namespace Axioma\MssqlBundle\DependencyInjection;

use Axioma\MssqlBundle\Security\Acl\Dbal\Schema;
use Axioma\MssqlBundle\Security\Acl\EventListener\AclSchemaListener;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader;
use Symfony\Component\DependencyInjection\Extension\Extension;

class AxiomaMssqlExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container)
    {
        $loader = new Loader\YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));

        $loader->load('mssql.yml');

        if ($container->hasDefinition('security.acl.dbal.schema')) {
            $container->setParameter('security.acl.dbal.schema.class', Schema::class);
            $container->setParameter('security.acl.dbal.schema_listener.class', AclSchemaListener::class);
        }

    }
}
