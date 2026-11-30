<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Bundle;

use Masilia\Bundle\IbexaMailer\DependencyInjection\MasiliaIbexaMailerExtension;
use Masilia\Bundle\IbexaMailer\Messenger\SiteScopeMiddleware;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;

/** Where the middleware that gives a worker its scope goes: on the default bus, unless the project has its own buses. */
final class ExtensionTest extends TestCase
{
    public function testTheMiddlewareIsAddedToTheDefaultBus(): void
    {
        $container = $this->container();

        (new MasiliaIbexaMailerExtension())->prepend($container);

        self::assertSame([SiteScopeMiddleware::class], $container->getExtensionConfig('framework')[0]['messenger']['buses']['messenger.bus.default']['middleware'] ?? null);
    }

    public function testItIsAddedWhenTheProjectConfiguresTheDefaultBusItself(): void
    {
        $container = $this->container(['messenger' => ['buses' => ['messenger.bus.default' => ['default_middleware' => true]]]]);

        (new MasiliaIbexaMailerExtension())->prepend($container);

        self::assertSame([SiteScopeMiddleware::class], $container->getExtensionConfig('framework')[0]['messenger']['buses']['messenger.bus.default']['middleware'] ?? null);
    }

    public function testItIsLeftAloneWhenTheProjectNamesOtherBusesOnly(): void
    {
        $container = $this->container(['messenger' => ['default_bus' => 'command.bus', 'buses' => ['command.bus' => [], 'event.bus' => []]]]);

        (new MasiliaIbexaMailerExtension())->prepend($container);

        self::assertCount(1, $container->getExtensionConfig('framework'));
        self::assertArrayNotHasKey('messenger.bus.default', $container->getExtensionConfig('framework')[0]['messenger']['buses']);
    }

    public function testNothingIsAddedWithoutTheFrameworkBundle(): void
    {
        $container = new ContainerBuilder();

        (new MasiliaIbexaMailerExtension())->prepend($container);

        self::assertSame([], $container->getExtensionConfig('framework'));
    }

    /** @param array<string, mixed> $project the framework configuration of the project */
    private function container(array $project = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class extends Extension {
            public function getAlias(): string
            {
                return 'framework';
            }

            public function load(array $configs, ContainerBuilder $container): void
            {
            }
        });
        $container->loadFromExtension('framework', $project);

        return $container;
    }
}
