<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A tag of a client (TagBrick, lot 3.3.e): grouped by its category, none for a tag without a group. The label
 * FAILING is always refused by the route (ClientController::label()), to show the tag put back, as in the mockup;
 * EXPIRED is answered by a redirect to the home page, as an expired session sent to the login page: not a save.
 */
#[ORM\Entity]
class Label
{
    public const FAILING = 'Asbestos area';
    public const EXPIRED = 'Expired session';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 60)]
        private string $name,
        #[ORM\Column(length: 60, nullable: true)]
        private ?string $category = null,
    ) {
    }

    /**
     * The labels of the seed and of the tests: 2 groups, and 1 label without a group.
     *
     * @return array<string, self> by name
     */
    public static function samples(): array
    {
        $labels = [
            new self('Lift', 'Equipment'),
            new self('Scaffold', 'Equipment'),
            new self(self::FAILING, 'Site'),
            new self('Night work', 'Site'),
            new self(self::EXPIRED, 'Site'),
            new self('Key holder'),
        ];

        return array_combine(array_map(static fn (self $label): string => $label->name, $labels), $labels);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getCategory(): ?string
    {
        return $this->category;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
