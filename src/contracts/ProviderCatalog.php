<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMailer;

/** The providers an administrator may choose from: every bridge of Symfony Mailer, with the ones that are installed marked as such. */
interface ProviderCatalog
{
    /** @return list<Provider> */
    public function list(): array;

    public function find(string $key): ?Provider;
}
