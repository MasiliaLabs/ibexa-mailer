<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Persistence\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * The transport of a scope (table masilia_mail_transport): '' is the default one, any other value the identifier of a site. Read and
 * written through TransportRegistry.
 *
 * `options` is the JSON of the fields that are not secret; `secrets` is the JSON of the others, encrypted as a whole ('' when there is none).
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'masilia_mail_transport')]
#[ORM\UniqueConstraint(name: 'uniq_masilia_mail_transport_scope', columns: ['scope'])]
class TransportRecord
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 190)]
        public string $scope,
        #[ORM\Column(length: 40)]
        public string $provider,
        #[ORM\Column(length: 20)]
        public string $variant,
        #[ORM\Column(type: 'text')]
        public string $options,
        #[ORM\Column(type: 'text')]
        public string $secrets,
        #[ORM\Column]
        public bool $enabled,
        #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
        public DateTimeImmutable $updatedAt,
        #[ORM\Column(name: 'updated_by', nullable: true)]
        public ?int $updatedBy = null,
    ) {
    }
}
