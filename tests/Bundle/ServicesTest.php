<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Bundle;

use Masilia\IbexaMailer\Transport\MasiliaTransportFactory;
use Masilia\IbexaMailer\Transport\TransportBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** What the wiring of the services must say for Symfony Mailer to find the transport of this package. */
final class ServicesTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function services(): array
    {
        $config = Yaml::parseFile(__DIR__.'/../../src/bundle/Resources/config/services.yaml', Yaml::PARSE_CUSTOM_TAGS);
        self::assertIsArray($config);
        self::assertIsArray($config['services']);

        return $config['services'];
    }

    public function testTheFactoryIsTaggedForSymfonyMailer(): void
    {
        // Nothing tags a transport factory by itself (autoconfiguration does not): without the tag the scheme is "not supported".
        $factory = self::services()[MasiliaTransportFactory::class] ?? null;

        self::assertIsArray($factory);
        self::assertContains('mailer.transport_factory', $factory['tags'] ?? []);
    }

    public function testTheTransportsOfTheSitesAreMadeByEveryFactoryButThisOne(): void
    {
        // Or a DSN of the project naming `masilia://` would send mail to itself.
        $builder = self::services()[TransportBuilder::class] ?? null;

        self::assertIsArray($builder);
        $iterator = $builder['arguments']['$factories'];
        self::assertSame('mailer.transport_factory', $iterator->getValue()['tag']);
        self::assertSame([MasiliaTransportFactory::class], $iterator->getValue()['exclude']);
    }
}
