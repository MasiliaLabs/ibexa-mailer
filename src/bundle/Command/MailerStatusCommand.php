<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMailer\Command;

use Masilia\Contracts\IbexaMailer\MailerStatus;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\Contracts\IbexaSites\SiteRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Which transport carries the mail of each scope (the default one, and each site) and why. It shows no secret.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:mailer:status', description: 'Shows which mail transport each site uses, and why')]
final class MailerStatusCommand extends Command
{
    public function __construct(private readonly MailerStatus $status, private readonly SiteRegistry $sites)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $scopes = [TransportConfig::DEFAULT_SCOPE, ...array_map(static fn ($site): string => $site->identifier, $this->sites->list())];

        $rows = [];
        foreach ($scopes as $scope) {
            $resolved = $this->status->resolve($scope);
            $rows[] = [$scope === TransportConfig::DEFAULT_SCOPE ? '(default)' : $scope, $resolved->source->value, $resolved->provider ?? '-', $resolved->reason ?? ''];
        }
        $io->table(['Scope', 'Source', 'Provider', 'Why not the one above'], $rows);

        return Command::SUCCESS;
    }
}
