<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMailer;

use Masilia\Bundle\IbexaMailer\Security\MailerPolicyProvider;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/** The mail transport of the project, set in the admin: the registry of the transports, and what lets Ibexa and Symfony Mailer read it. */
final class MasiliaIbexaMailerBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // The "masilia_mailer" permissions: who may see the transports, who may change them.
        /** @var \Ibexa\Bundle\Core\DependencyInjection\IbexaCoreExtension $core */
        $core = $container->getExtension('ibexa');
        $core->addPolicyProvider(new MailerPolicyProvider());
    }
}
