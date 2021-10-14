<?php

namespace Axioma\MssqlBundle\DependencyInjection\Compiler;

use Axioma\MssqlBundle\Security\Acl\Dbal\Schema;
use Axioma\MssqlBundle\Security\Acl\EventListener\AclSchemaListener;
use Symfony\Bundle\AclBundle\Command\InitAclCommand;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class MSSQLCompilerPass implements CompilerPassInterface
{
    /**
     * @inheritdoc
     */
    public function process(ContainerBuilder $container)
    {
        $mssql = true; // TODO add parameter
        if ($mssql) {
            $container->setParameter('security.acl.dbal.schema.class', Schema::class);
            $container->setParameter('security.acl.dbal.schema_listener.class', AclSchemaListener::class);

            if ($container->hasDefinition('security.acl.dbal.schema')) {
                $container->getDefinition('security.acl.dbal.schema')->setClass(
                    $container->getParameter('security.acl.dbal.schema.class')
                )->setLazy(true);
            }

            if ($container->hasDefinition('security.acl.dbal.schema_listener')) {
                $container->getDefinition('security.acl.dbal.schema_listener')->setClass(
                    $container->getParameter('security.acl.dbal.schema_listener.class')
                );
            }

            if (class_exists('Symfony\Bundle\AclBundle\Command\InitAclCommand') && $container->hasDefinition(InitAclCommand::class)) {
                $container->getDefinition(InitAclCommand::class)->setClass(\Axioma\MssqlBundle\Security\Acl\Command\InitAclCommand::class);
            }
        }
    }
}
