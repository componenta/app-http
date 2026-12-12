<?php

declare(strict_types=1);

use Componenta\App\Server\App;
use Componenta\App\Server\MiddlewareOrder;
use Componenta\Http\EmitterInterface;
use Componenta\Http\Middleware\MiddlewareFactory;
use Componenta\Http\Middleware\PipelineFactoryInterface;
use Componenta\Http\Middleware\PipelineInterface;
use Componenta\Http\Middleware\Resolver\MiddlewareResolverInterface;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7Server\ServerRequestCreatorInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class AppHttpPriorityMiddleware implements MiddlewareInterface
{
    public function __construct(
        public string $name,
    ) {}

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        return $handler->handle($request);
    }
}

final class AppHttpPriorityPipelineFactory implements PipelineFactoryInterface
{
    /** @var list<string> */
    public array $received = [];

    public function createMiddlewarePipeline(
        iterable $middlewares = [],
        ?RequestHandlerInterface $fallbackHandler = null,
    ): PipelineInterface {
        foreach ($middlewares as $middleware) {
            if ($middleware instanceof AppHttpPriorityMiddleware) {
                $this->received[] = $middleware->name;
            }
        }

        return new AppHttpPriorityPipeline();
    }
}

final readonly class AppHttpPriorityPipeline implements PipelineInterface
{
    public function pipe(iterable|MiddlewareInterface $middlewares): PipelineInterface
    {
        return $this;
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        return $handler->handle($request);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response();
    }
}

final readonly class AppHttpPriorityMiddlewareResolver implements MiddlewareResolverInterface
{
    public function resolve(mixed $middleware): ?MiddlewareInterface
    {
        return null;
    }
}

final readonly class AppHttpPriorityRequestCreator implements ServerRequestCreatorInterface
{
    public function fromGlobals(): ServerRequestInterface
    {
        return new ServerRequest('GET', '/');
    }

    public function fromArrays(
        array $server,
        array $headers = [],
        array $cookie = [],
        array $get = [],
        ?array $post = null,
        array $files = [],
        $body = null,
    ): ServerRequestInterface {
        return new ServerRequest('GET', '/');
    }

    public static function getHeadersFromServer(array $server): array
    {
        return [];
    }
}

final class AppHttpPriorityEmitter implements EmitterInterface
{
    public ?ResponseInterface $response = null;

    public function emit(ResponseInterface $response): void
    {
        $this->response = $response;
    }
}

it('uses the recorded registration order when priorities tie', function (): void {
    $lower = new AppHttpPriorityMiddleware('lower');
    $first = new AppHttpPriorityMiddleware('first');
    $second = new AppHttpPriorityMiddleware('second');
    $registrations = [
        ['middleware' => $second, 'priority' => PHP_INT_MAX, 'order' => 2],
        ['middleware' => $lower, 'priority' => PHP_INT_MAX - 1, 'order' => 0],
        ['middleware' => $first, 'priority' => PHP_INT_MAX, 'order' => 1],
    ];
    $original = $registrations;

    expect(MiddlewareOrder::sort($registrations))->toBe([$first, $second, $lower])
        ->and($registrations)->toBe($original);
});

it('orders HTTP middleware by priority and preserves registration order for equal priority', function (): void {
    $pipelineFactory = new AppHttpPriorityPipelineFactory();
    $app = new App(
        new AppHttpPriorityRequestCreator(),
        new AppHttpPriorityEmitter(),
        $pipelineFactory,
        new MiddlewareFactory(new AppHttpPriorityMiddlewareResolver()),
    );

    $app->pipe(new AppHttpPriorityMiddleware('default-a'));
    $app->pipe(new AppHttpPriorityMiddleware('low'), priority: -100);
    $app->pipe(new AppHttpPriorityMiddleware('high'), priority: 100);
    $app->pipe(new AppHttpPriorityMiddleware('default-b'));

    $app->run();

    expect($pipelineFactory->received)->toBe([
        'high',
        'default-a',
        'default-b',
        'low',
    ]);
});

it('keeps a later registration behind earlier middleware at the same priority on the next run', function (): void {
    $pipelineFactory = new AppHttpPriorityPipelineFactory();
    $app = new App(
        new AppHttpPriorityRequestCreator(),
        new AppHttpPriorityEmitter(),
        $pipelineFactory,
        new MiddlewareFactory(new AppHttpPriorityMiddlewareResolver()),
    );

    $app->pipe(new AppHttpPriorityMiddleware('lower'), priority: PHP_INT_MAX - 1);
    $app->pipe(new AppHttpPriorityMiddleware('first'), priority: PHP_INT_MAX);
    $app->run();
    expect($pipelineFactory->received)->toBe(['first', 'lower']);

    $app->pipe(new AppHttpPriorityMiddleware('second'), priority: PHP_INT_MAX);
    $pipelineFactory->received = [];
    $app->run();

    expect($pipelineFactory->received)->toBe(['first', 'second', 'lower']);
});

it('creates and runs the HTTP app through the shared app factory and real providers', function (): void {
    $emitter = new AppHttpPriorityEmitter();
    $composition = (new \Componenta\Config\ConfigFactory())->create(
        new \Componenta\Config\Environment([]),
        new \Componenta\App\ConfigProvider(),
        new \Componenta\App\Server\ConfigProvider(),
        static fn (): array => ['dependencies' => ['services' => [
            ServerRequestCreatorInterface::class => new AppHttpPriorityRequestCreator(),
            EmitterInterface::class => $emitter,
            PipelineFactoryInterface::class => new AppHttpPriorityPipelineFactory(),
            MiddlewareFactory::class => new MiddlewareFactory(new AppHttpPriorityMiddlewareResolver()),
        ]]],
    );
    $container = (new \Componenta\DI\ContainerFactory())->create($composition->config, $composition->dependencies);
    $app = $container->get(\Componenta\App\AppFactoryInterface::class)->createApp(\Componenta\App\Scope::HTTP, $container);
    expect($app->run())->toBeNull()->and($emitter->response->getStatusCode())->toBe(200);
});

it('preserves middleware resolution diagnostics through the version three exception contract', function (): void {
    $app = new App(
        new AppHttpPriorityRequestCreator(),
        new AppHttpPriorityEmitter(),
        new AppHttpPriorityPipelineFactory(),
        new MiddlewareFactory(new AppHttpPriorityMiddlewareResolver()),
    );

    try {
        $line = __LINE__ + 1;
        $app->pipe(middleware: ['unresolvable' => 'definition']);
        $this->fail('The invalid middleware definition should fail.');
    } catch (\Componenta\App\Exception\MiddlewarePipeException $error) {
        expect($error->definitionType)->toBe('array')
            ->and($error->getPrevious())->toBeInstanceOf(\Componenta\Http\Middleware\Exception\MiddlewareResolutionExceptionInterface::class)
            ->and($error->getFile())->toBe(__FILE__)
            ->and($error->getLine())->toBe($line)
            ->and($error->getMessage())->toContain('array', __FILE__, "line $line");
    }
});
