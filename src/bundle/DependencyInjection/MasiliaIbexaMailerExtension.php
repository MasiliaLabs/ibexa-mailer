<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMailer\DependencyInjection;

use Masilia\Bundle\IbexaMailer\Messenger\SiteScopeMiddleware;
use Masilia\Contracts\IbexaAi\Os\Capability;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/** @internal */
final class MasiliaIbexaMailerExtension extends Extension implements PrependExtensionInterface
{
    private const string DEFAULT_BUS = 'messenger.bus.default';

    public function getAlias(): string
    {
        return 'masilia_ibexa_mailer';
    }

    public function prepend(ContainerBuilder $container): void
    {
        $container->prependExtensionConfig('doctrine', [
            'orm' => [
                'mappings' => [
                    'MasiliaIbexaMailer' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__.'/../../lib/Persistence/Entity',
                        'prefix' => 'Masilia\IbexaMailer\Persistence\Entity',
                        'alias' => 'MasiliaIbexaMailer',
                    ],
                ],
            ],
        ]);
        // The texts of the mailer page (React) come from the translation domain of this bundle, published to the scripts of the admin.
        $container->prependExtensionConfig('bazinga_js_translation', ['active_domains' => ['masilia_ibexa_mailer']]);
        $container->prependExtensionConfig('doctrine_migrations', [
            'migrations_paths' => [
                'Masilia\\Bundle\\IbexaMailer\\Migrations' => __DIR__.'/../Migrations',
            ],
        ]);
        $this->prependMessengerMiddleware($container);
    }

    /**
     * The middleware that gives a worker the scope a mail was queued for goes on the default bus, unless the project named its own buses
     * and left that one out: it is then for the project to put the middleware (`Masilia\Bundle\IbexaMailer\Messenger\SiteScopeMiddleware`)
     * on the bus the mailer uses, and without it a worker sends with the default transport.
     */
    private function prependMessengerMiddleware(ContainerBuilder $container): void
    {
        if (!$container->hasExtension('framework')) {
            return;
        }
        foreach ($container->getExtensionConfig('framework') as $config) {
            $buses = $config['messenger']['buses'] ?? [];
            if (is_array($buses) && $buses !== [] && !isset($buses[self::DEFAULT_BUS])) {
                return;
            }
        }
        $container->prependExtensionConfig('framework', ['messenger' => ['buses' => [self::DEFAULT_BUS => ['middleware' => [SiteScopeMiddleware::class]]]]]);
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);
        $container->setParameter('masilia_ibexa_mailer.fallback_dsn', $config['fallback_dsn']);
        $container->setParameter('masilia_ibexa_mailer.encryption_key', $config['encryption_key']);

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__.'/../Resources/config'));
        $loader->load('services.yaml');
        // The capabilities of the assistant only when masilia/ibexa-ai is there to run them.
        if (interface_exists(Capability::class) && is_file(__DIR__.'/../Resources/config/capabilities.yaml')) {
            $loader->load('capabilities.yaml');
        }
    }
}
