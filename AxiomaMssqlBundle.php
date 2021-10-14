<?php

namespace Axioma\MssqlBundle;

use Axioma\MssqlBundle\DependencyInjection\Compiler\MSSQLCompilerPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class AxiomaMssqlBundle extends Bundle
{
    public function build(ContainerBuilder $container)
    {
        $container->addCompilerPass(new MSSQLCompilerPass());
    }
}
