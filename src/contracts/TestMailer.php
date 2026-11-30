<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMailer;

use Throwable;

/** Sends a test mail through the transport of a scope, or through a transport that is not saved yet. */
interface TestMailer
{
    /**
     * @param string                $scope        the scope whose transport is used (and whose saved secrets complete a draft)
     * @param TransportConfig|null  $draft        a transport to try instead of the saved one
     * @param array<string, string> $draftSecrets the secrets of the draft; a missing one is taken from the saved transport of the scope
     *
     * @throws Throwable the error of the provider, as it came
     */
    public function send(string $scope, string $to, string $from, ?TransportConfig $draft = null, array $draftSecrets = []): void;
}
