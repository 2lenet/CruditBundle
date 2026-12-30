<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Dto\Action;

class EditAction extends ItemAction
{
    public const CALLBACK = "canEdit";

    /**
     * The one rule of canEdit(): the button "Edit", /edit/{id}, the edit in place and the forms of the record read it.
     * Only `true` opens the edition.
     *
     * @return string|null null: it can be edited (or no canEdit()); else its reason, '' without one
     */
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

    /**
     * The reason of setDisabledReason(), else the one of canEdit() of the resource.
     */
    public function getDisabledReason(): ?string
    {
        return parent::getDisabledReason() ?? $this->getCallbackReason(static::CALLBACK);
    }
}
