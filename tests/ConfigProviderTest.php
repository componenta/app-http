<?php

declare(strict_types=1);

use Componenta\App\Boot\HttpBootTargetAdapter;
use Componenta\App\Boot\HttpBootloader;
use Componenta\App\ConfigKey as AppConfigKey;
use Componenta\App\Scope;
use Componenta\App\Server\App;
use Componenta\App\Server\ConfigProvider;
use Componenta\Config\Config;
use Componenta\Config\ConfigKey as DependencyConfigKey;
use Componenta\Config\ContainerValue;
use Componenta\Config\Environment;
use Componenta\Config\Exception\InvalidContainerValueException;
use Nyholm\Psr7Server\ServerRequestCreatorInterface;
use Psr\Container\ContainerInterface;

describe('http app config provider', function (): void {
    it('registers the HTTP application, boot target adapter and bootloader', function (): void {
        $config = (new ConfigProvider())();

        expect($config[AppConfigKey::APPLICATIONS])->toBe([Scope::HTTP->value => \Componenta\App\Server\HttpApplicationInterface::class])
            ->and($config[DependencyConfigKey::DEPENDENCIES][DependencyConfigKey::FACTORIES])
            ->toHaveKeys([App::class, \Componenta\App\Server\HttpApplicationInterface::class])
            ->and($config[AppConfigKey::BOOT_TARGET_ADAPTERS])->toContain(HttpBootTargetAdapter::class)
            ->and($config[AppConfigKey::BOOTLOADERS])->toContain(HttpBootloader::class)
            ->and($config[DependencyConfigKey::DEPENDENCIES])
            ->not->toHaveKey('autowires');
    });

    it('reports the invalid request creator at the service boundary', function (): void {
        $services = $this->createStub(ContainerInterface::class);
        $services->method('get')->willReturn(new stdClass());
        $container = new ContainerValue($services, new Config([], new Environment([])));
        $config = (new ConfigProvider())();
        $factory = $config[DependencyConfigKey::DEPENDENCIES][DependencyConfigKey::FACTORIES][App::class];

        expect(fn () => $factory($container))
            ->toThrow(InvalidContainerValueException::class, ServerRequestCreatorInterface::class);
    });
});
