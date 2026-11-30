<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMailer;

/** Where the transport that carries the mail of a scope comes from. */
enum TransportSource: string
{
    /** The transport saved for the site. */
    case Site = 'site';
    /** The default transport saved in the admin. */
    case Default = 'default';
    /** The DSN of the configuration of the project (`MAILER_DSN`). */
    case Fallback = 'fallback';
}
