<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Dto\Action;

class EditAction extends ItemAction
{
    public const CALLBACK = "canEdit";

    public static function lockedReasonOf(object $resource): ?string
    {
        if (!method_exists($resource, static::CALLBACK)) {
            return null;
        }
        $canEdit = $resource->{static::CALLBACK}();
        if ($canEdit === true) {
            return null;
        }

        return is_string($canEdit) ? $canEdit : '';
    }

    public function getTitle(): string
    {
        $resource = $this->getResource();
        $reason = $resource !== null ? static::lockedReasonOf($resource) : null;

        return $reason !== null && $reason !== '' ? $reason : parent::getLabel();
    }

    public function isDisabled(): bool
    {
        $resource = $this->getResource();

        return $resource !== null && static::lockedReasonOf($resource) !== null;
    }
}
