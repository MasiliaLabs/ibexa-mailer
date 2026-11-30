<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMailer;

/** Which transport carries the mail of a scope: the one of the site, the default one, or the DSN of the project. */
interface MailerStatus
{
    /** @param string $scope '' for the default scope, else the identifier of a site */
    public function resolve(string $scope): ResolvedTransport;
}
