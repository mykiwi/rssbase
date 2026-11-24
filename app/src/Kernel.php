<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    /**
     * Outside of a request, such as in a console command or a worker, the routes (config/routes.yaml) are on
     * the site of DEFAULT_URI, which must be the English one. In a request, LocaleDomainListener sets the
     * domain of the request. A method call of the definition, unlike a decorator, is part of the state that
     * the context gets back when the services are reset, after each request of a worker or each message.
     */
    public function process(ContainerBuilder $container): void
    {
        $container->getDefinition('router.request_context')->addMethodCall('setParameter', [
            'domain',
            '%env(key:host:url:DEFAULT_URI)%',
        ]);
    }

    /**
     * @return list<string> An array of allowed values for APP_ENV
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}
