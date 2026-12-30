<?php

declare(strict_types=1);

namespace App\Crudit\Datasource;

use App\Crudit\Datasource\Filterset\ClientFilterset;
use App\Entity\Client;
use App\Entity\Label;
use Lle\CruditBundle\Datasource\AbstractDoctrineDatasource;
use Symfony\Contracts\Service\Attribute\Required;

class ClientDatasource extends AbstractDoctrineDatasource
{
    // The name is searched too (the initial fields of the datasource): the global search finds a client by its e-mail
    protected array $searchFields = ['email'];

    #[Required]
    public function setFilterset(ClientFilterset $filterset): void
    {
        $this->filterset = $filterset;
    }

    public function getClassName(): string
    {
        return Client::class;
    }

    /**
     * The tags of a client (TagBrick, lot 3.3.e): grouped by category, the tags without a category given alone.
     */
    public function getTags(object $resource): iterable
    {
        \assert($resource instanceof Client);
        $tags = [];
        foreach ($this->entityManager->getRepository(Label::class)->findBy([], ['id' => 'ASC']) as $label) {
            if (null === $label->getCategory()) {
                $tags[] = $label;
            } else {
                $tags[$label->getCategory()][] = $label;
            }
        }

        return ['tags' => $tags, 'currentTags' => $resource->getLabels()];
    }
}
