<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Lib\Provider;

use Masilia\Contracts\IbexaMailer\InvalidTransportConfig;
use Masilia\Contracts\IbexaMailer\Provider;
use Masilia\Contracts\IbexaMailer\ProviderField;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\IbexaMailer\Provider\DsnBuilder;
use Masilia\IbexaMailer\Provider\StaticProviderCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\Dsn;

final class DsnBuilderTest extends TestCase
{
    private StaticProviderCatalog $catalog;
    private DsnBuilder $builder;

    protected function setUp(): void
    {
        $this->catalog = new StaticProviderCatalog();
        $this->builder = new DsnBuilder($this->catalog);
    }

    /** @return iterable<string, array{string, string}> every variant of every provider that is installed here */
    public static function installedVariants(): iterable
    {
        foreach ((new StaticProviderCatalog())->list() as $provider) {
            if (!$provider->installed) {
                continue;
            }
            foreach (array_keys($provider->variants) as $variant) {
                yield $provider->key.' '.$variant => [$provider->key, $variant];
            }
        }
    }

    #[DataProvider('installedVariants')]
    public function testEveryVariantOfAnInstalledProviderGivesADsnThatItsFactoryCreates(string $key, string $variant): void
    {
        $provider = $this->provider($key);
        [$config, $secrets] = $this->filled($provider, $variant);

        $dsn = $this->builder->build($config, $secrets);

        self::assertSame($provider->variants[$variant], $dsn->getScheme());
        // The factories of Symfony Mailer, as the framework would give them: one of them must take the DSN and make a transport of it.
        $factories = iterator_to_array(Transport::getDefaultFactories(), false);
        $taken = array_values(array_filter($factories, static fn ($factory): bool => $factory->supports($dsn)));
        self::assertNotSame([], $taken, sprintf('No factory supports the scheme "%s".', $dsn->getScheme()));
        self::assertNotNull($taken[0]->create($dsn));
    }

    public function testAProviderThatIsNotInstalledIsMarkedAndRefused(): void
    {
        $mailgun = $this->provider('mailgun');

        self::assertFalse($mailgun->installed);
        self::assertSame('symfony/mailgun-mailer', $mailgun->package);
        $problems = $this->builder->problems(new TransportConfig('', 'mailgun', 'smtp', ['smtp_username' => 'u'], [], true), ['smtp_password' => 'p']);
        self::assertSame('provider', $problems[0]['path']);
        self::assertStringContainsString('composer require symfony/mailgun-mailer', $problems[0]['message']);
    }

    public function testThePasswordIsKeptAsItIsWhateverItHolds(): void
    {
        $password = 'p@ss:w/ord%40 #?&=';
        $config = new TransportConfig('', 'smtp', 'smtp', ['host' => 'mail.example.com', 'port' => '587', 'username' => 'me@example.com'], [], true);

        $dsn = $this->builder->build($config, ['password' => $password]);

        self::assertSame($password, $dsn->getPassword());
        self::assertSame('me@example.com', $dsn->getUser());
        self::assertSame(587, $dsn->getPort());
        // And it survives the string form of the DSN, which is how the framework would have had it.
        self::assertSame($password, Dsn::fromString(sprintf('smtp://%s:%s@mail.example.com:587', rawurlencode('me@example.com'), rawurlencode($password)))->getPassword());
    }

    public function testASwitchIsWrittenAsOneOrZeroAndAnEmptyOptionIsLeftOut(): void
    {
        $config = new TransportConfig('', 'smtp', 'smtps', ['host' => 'h', 'verify_peer' => 'false', 'local_domain' => ''], [], true);

        $dsn = $this->builder->build($config, []);

        self::assertSame('0', $dsn->getOption('verify_peer'));
        self::assertNull($dsn->getOption('local_domain'));
        self::assertSame('smtps', $dsn->getScheme());
    }

    public function testTheHostIsTheDefaultOneWhenTheProviderNeedsNone(): void
    {
        $config = new TransportConfig('', 'gmail', 'smtp', ['username' => 'me@gmail.com'], [], true);

        self::assertSame('default', $this->builder->build($config, ['password' => 'x'])->getHost());
    }

    public function testWhatIsWrongIsSaidByFieldAndNothingIsBuilt(): void
    {
        $config = new TransportConfig('', 'smtp', 'smtp', ['port' => '25a', 'verify_peer' => 'maybe'], [], true);

        $problems = $this->builder->problems($config, []);

        self::assertSame(['host', 'port', 'verify_peer'], array_column($problems, 'path'));
        $this->expectException(InvalidTransportConfig::class);
        $this->builder->build($config, []);
    }

    public function testAnUnknownProviderOrVariantIsSaid(): void
    {
        self::assertSame('provider', $this->builder->problems(new TransportConfig('', 'nope', 'x', [], [], true), [])[0]['path']);
        self::assertSame('variant', $this->builder->problems(new TransportConfig('', 'smtp', 'api', [], [], true), [])[0]['path']);
    }

    public function testASecretFieldCannotBeFilledFromTheOptions(): void
    {
        // A secret travels with the secrets only: an option named like it is ignored, so that none is ever read from what is displayed.
        $config = new TransportConfig('', 'gmail', 'smtp', ['username' => 'me', 'password' => 'in-the-options'], [], true);

        self::assertSame('This field is required.', $this->builder->problems($config, [])[0]['message']);
    }

    private function provider(string $key): Provider
    {
        return $this->catalog->find($key) ?? self::fail('Unknown provider '.$key);
    }

    /** @return array{TransportConfig, array<string, string>} a transport with every field of the variant filled */
    private function filled(Provider $provider, string $variant): array
    {
        $options = [];
        $secrets = [];
        foreach ($provider->fieldsOf($variant) as $field) {
            $value = $field->default ?? match (true) {
                $field->type === ProviderField::TYPE_NUMBER => '2525',
                $field->type === ProviderField::TYPE_BOOL => '1',
                $field->role === ProviderField::ROLE_HOST => 'mail.example.com',
                default => 'value-of-'.$field->key,
            };
            if ($field->secret) {
                $secrets[$field->key] = $value;
            } else {
                $options[$field->key] = $value;
            }
        }

        return [new TransportConfig('', $provider->key, $variant, $options, array_keys($secrets), true), $secrets];
    }
}
