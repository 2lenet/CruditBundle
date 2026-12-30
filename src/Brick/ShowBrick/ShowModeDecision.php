<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\ShowBrick;

use Lle\CruditBundle\Action\ActionState;

/**
 * What ShowMode decided for a record (lot 3.3.g): the form to edit it, or read; read instead of the form, with the
 * reason, said at the top of the record.
 */
final class ShowModeDecision
{
    private function __construct(
        public readonly bool $editable,
        /** Why the record is read instead of being the form: a key in reasonDomain, else in the domain of the CRUD */
        public readonly ?string $reason = null,
        public readonly ?string $reasonDomain = null,
    ) {
    }

    public static function form(): self
    {
        return new self(true);
    }

    public static function read(): self
    {
        return new self(false);
    }

    public static function readOnly(string $reason, ?string $reasonDomain): self
    {
        // The reasons of the bundle about an action are said about the record
        return match ($reason) {
            ActionState::REASON_FORBIDDEN => new self(false, 'crudit.show.read_only.forbidden', 'LleCruditBundle'),
            ActionState::REASON_UNAVAILABLE => new self(false, 'crudit.show.read_only.unavailable', 'LleCruditBundle'),
            default => new self(false, $reason, $reasonDomain),
        };
    }
}
