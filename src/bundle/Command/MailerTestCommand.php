<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMailer\Command;

use Masilia\Contracts\IbexaMailer\TestMailer;
use Masilia\Contracts\IbexaMailer\TransportConfig;
use Masilia\Contracts\IbexaSites\SiteRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Sends a test mail through the transport of the default scope or of a site, and tells what the provider answered.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:mailer:test', description: 'Sends a test mail through the transport of a site')]
final class MailerTestCommand extends Command
{
    public function __construct(private readonly TestMailer $tester, private readonly SiteRegistry $sites)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('to', InputArgument::REQUIRED, 'Who receives the test mail')
            ->addOption('site', 's', InputOption::VALUE_REQUIRED, 'The identifier of the site (the default scope when not given)')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'The sender (the email of the site when not given)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $to = (string) $input->getArgument('to');
        $scope = $input->getOption('site');
        $scope = is_string($scope) ? $scope : TransportConfig::DEFAULT_SCOPE;
        $from = $input->getOption('from');

        $site = $scope === TransportConfig::DEFAULT_SCOPE ? null : $this->sites->find($scope);
        if ($scope !== TransportConfig::DEFAULT_SCOPE && $site === null) {
            $io->error(sprintf('No site "%s" in the registry.', $scope));

            return Command::FAILURE;
        }
        $from = is_string($from) && $from !== '' ? $from : $site?->email;
        if ($from === null || $from === '') {
            $io->error('No sender: give --from, or set the email of the site.');

            return Command::FAILURE;
        }

        try {
            $this->tester->send($scope, $to, $from);
        } catch (Throwable $e) {
            $io->error(sprintf('The mail was not sent: %s', $e->getMessage()));

            return Command::FAILURE;
        }
        $io->success(sprintf('A test mail was sent from %s to %s.', $from, $to));

        return Command::SUCCESS;
    }
}
