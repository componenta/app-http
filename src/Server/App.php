<?php

declare(strict_types=1);

namespace Componenta\App\Server;

use Componenta\Config\ContainerValue;
use Componenta\Http\EmitterInterface;
use Componenta\Http\Middleware\MiddlewareFactory;
use Componenta\Http\Middleware\PipelineFactoryInterface;
use Nyholm\Psr7Server\ServerRequestCreatorInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;

final class App implements HttpApplicationInterface
{
    use RegistersMiddleware;

    public function __construct(
        private readonly ServerRequestCreatorInterface $requestCreator,
        private readonly EmitterInterface              $emitter,
        private readonly PipelineFactoryInterface      $pipelineFactory,
        private readonly MiddlewareFactory             $middlewareFactory,
    ) {}

    public function run(): ?int
    {
        $request = $this->requestCreator->fromGlobals();
        $pipeline = $this->pipelineFactory->createMiddlewarePipeline($this->orderedMiddleware());

        $response = $pipeline->handle($request);

        $this->emitter->emit($response);

        return null;
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public static function createFromContainer(ContainerValue $container): App
    {
        return new self(
            $container->service(ServerRequestCreatorInterface::class),
            $container->service(EmitterInterface::class),
            $container->service(PipelineFactoryInterface::class),
            $container->service(MiddlewareFactory::class),
        );
    }
}
