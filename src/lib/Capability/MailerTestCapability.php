<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Preview;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaMailer\TestMailer;
use Masilia\Contracts\IbexaSites\SiteRegistry;
use Throwable;

/**
 * Sends one test mail through the transport a scope really uses.
 *
 * @internal
 */
final class MailerTestCapability extends AbstractCapability
{
    public function __construct(
        private readonly TestMailer $tester,
        private readonly SiteRegistry $sites,
        private readonly ScopeNames $names,
    ) {
    }

    public function name(): string
    {
        return 'mailer.test';
    }

    public function summary(): string
    {
        return 'Send a test mail through the transport of the default scope or of a site, and tell what the provider answered.';
    }

    public function description(): string
    {
        return 'Sends one plain mail to the address in to, through the transport that the scope uses now (its own, the default one, or the DSN '
            .'of the project: mailer.list says which). scope is "default" or the identifier of a site; from is the sender, the email of the '
            .'site when not given (the default scope has none: from is then required). If the provider refuses, its answer is returned as it '
            .'came: that is what tells what to fix.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['scope', 'to'],
            'properties' => [
                'scope' => ['type' => 'string', 'description' => '"default" or the identifier of a site'],
                'to' => ['type' => 'string', 'description' => 'Who receives the test mail'],
                'from' => ['type' => 'string', 'description' => 'The sender; the email of the site when not given'],
            ],
        ];
    }

    public function risk(): Risk
    {
        return Risk::WRITE;
    }

    public function requires(): array
    {
        return [['masilia_mailer', 'manage']];
    }

    public function examples(): array
    {
        return [['description' => 'Check the mail of the site acme', 'arguments' => ['scope' => 'acme', 'to' => 'me@example.com']]];
    }

    public function validate(array $arguments): ?string
    {
        $scope = $this->names->scopeOf((string) ($arguments['scope'] ?? ''));
        if ($scope === null) {
            return sprintf('There is no site "%s": use "default" or one of %s.', (string) ($arguments['scope'] ?? ''), implode(', ', $this->names->all()));
        }
        if (filter_var(trim((string) ($arguments['to'] ?? '')), \FILTER_VALIDATE_EMAIL) === false) {
            return 'to must be an email address.';
        }
        $from = $this->senderOf($scope, $arguments);
        if ($from === '') {
            return 'There is no sender: give from, or set the email of the site.';
        }

        return filter_var($from, \FILTER_VALIDATE_EMAIL) === false ? 'from must be an email address.' : null;
    }

    public function preview(array $arguments): Preview
    {
        $scope = $this->names->scopeOf((string) ($arguments['scope'] ?? '')) ?? '';

        return new Preview('Send a test mail', [['Scope', ScopeNames::nameOf($scope)], ['To', trim((string) ($arguments['to'] ?? ''))], ['From', $this->senderOf($scope, $arguments)]]);
    }

    public function execute(array $arguments): CapabilityResult
    {
        $scope = $this->names->scopeOf((string) $arguments['scope']) ?? '';
        $to = trim((string) $arguments['to']);
        $from = $this->senderOf($scope, $arguments);
        try {
            $this->tester->send($scope, $to, $from);
        } catch (Throwable $e) {
            return CapabilityResult::error(sprintf('The mail was not sent: %s', $e->getMessage()), ['scope' => ScopeNames::nameOf($scope)]);
        }

        return CapabilityResult::ok(sprintf('A test mail was sent from %s to %s.', $from, $to), ['scope' => ScopeNames::nameOf($scope), 'from' => $from, 'to' => $to]);
    }

    /** @param array<string, mixed> $arguments */
    private function senderOf(string $scope, array $arguments): string
    {
        $from = trim((string) ($arguments['from'] ?? ''));

        return $from !== '' ? $from : ($this->sites->find($scope)->email ?? '');
    }
}
