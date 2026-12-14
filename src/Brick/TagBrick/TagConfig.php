<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\TagBrick;

use Lle\CruditBundle\Brick\AbstractBrickConfig;
use Lle\CruditBundle\Contracts\DatasourceInterface;

/**
 * The tags of a record (TagBrick, lot 3.3.e): toggle buttons saved at once by the route of the project (editRoute, in
 * POST with the token TOKEN_ID in `_token` and the state wanted in `active`), grouped when the datasource gives groups.
 * Without the role editRole, only the tags of the record are shown, not clickable.
 */
class TagConfig extends AbstractBrickConfig
{
    /** The id of the CSRF token sent to the route of the tags (field `_token`), to check there */
    public const string TOKEN_ID = 'crudit_tag';

    public function __construct(
        protected DatasourceInterface $datasource,
        protected string $editRoute,
        protected ?string $editRole = null,
        protected ?string $getTagsMethod = null,
    ) {
    }

    public static function new(
        DatasourceInterface $datasource,
        string $editRoute,
        ?string $editRole = null,
        ?string $getTagsMethod = null
    ): self {
        return new self($datasource, $editRoute, $editRole, $getTagsMethod);
    }

    public function getDatasource(): DatasourceInterface
    {
        return $this->datasource;
    }

    public function setDatasource(DatasourceInterface $datasource): self
    {
        $this->datasource = $datasource;

        return $this;
    }

    public function getEditRoute(): string
    {
        return $this->editRoute;
    }

    public function setEditRoute(string $editRoute): self
    {
        $this->editRoute = $editRoute;

        return $this;
    }

    public function getTagsMethod(): ?string
    {
        return $this->getTagsMethod;
    }

    public function setTagsMethod(?string $method): self
    {
        $this->getTagsMethod = $method;

        return $this;
    }

    public function getEditRole(): ?string
    {
        return $this->editRole;
    }

    public function setEditRole(string $editRole): self
    {
        $this->editRole = $editRole;

        return $this;
    }
}
