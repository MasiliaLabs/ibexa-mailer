<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMailer\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * The configuration of the bundle (masilia_ibexa_mailer). The transports themselves live in the database and are edited in the admin:
 * only what must exist before the database is read is configured here.
 *
 * @internal
 */
final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('masilia_ibexa_mailer');
        $tree->getRootNode()
            ->children()
                ->scalarNode('fallback_dsn')
                    ->defaultValue('null://null')
                    ->info('The DSN used when no transport is saved for a site, and none for the default, or when the saved ones cannot be used (usually %env(MAILER_DSN)%).')
                ->end()
                ->scalarNode('encryption_key')
                    ->defaultNull()
                    ->info('Base64 of 32 random bytes, which encrypts the passwords and API keys of the transports. When empty, the key is derived from kernel.secret: changing APP_SECRET then makes the saved secrets unreadable.')
                ->end()
            ->end();

        return $tree;
    }
}
