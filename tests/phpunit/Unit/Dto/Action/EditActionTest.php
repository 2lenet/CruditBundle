<?php

namespace phpunit\Unit\Dto\Action;

use Lle\CruditBundle\Action\ActionState;
use Lle\CruditBundle\Dto\Action\EditAction;
use Lle\CruditBundle\Dto\Path;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The one rule of canEdit(), read by the button "Edit" and by the controller (/edit/{id}, the edit in place).
 */
class EditActionTest extends TestCase
{
    public static function canEditProvider(): iterable
    {
        // [canEdit(), lockedReasonOf(), getDisabledReason() (the tooltip of the button)]
        yield 'true' => [true, null, null];
        yield 'false' => [false, '', ActionState::REASON_UNAVAILABLE];
        yield 'a reason' => ['order.locked_invoiced', 'order.locked_invoiced', 'order.locked_invoiced'];
        yield 'an empty string' => ['', '', ActionState::REASON_UNAVAILABLE];
        yield '1' => [1, '', ActionState::REASON_UNAVAILABLE];
        yield 'null' => [null, '', ActionState::REASON_UNAVAILABLE];
    }

    #[DataProvider('canEditProvider')]
    public function testCanEdit(mixed $canEdit, ?string $reason, ?string $disabledReason): void
    {
        $resource = new class ($canEdit) {
            public function __construct(private mixed $canEdit)
            {
            }

            public function canEdit(): mixed
            {
                return $this->canEdit;
            }
        };

        self::assertSame($reason, EditAction::lockedReasonOf($resource));
        $action = EditAction::new('action.edit', Path::new('app_crudit_order_edit'))->setResource($resource);
        self::assertSame($disabledReason, $action->getDisabledReason());
    }

    public function testWithoutCanEditTheRecordCanBeEdited(): void
    {
        $resource = new \stdClass();

        self::assertNull(EditAction::lockedReasonOf($resource));
        $action = EditAction::new('action.edit', Path::new('app_crudit_order_edit'))->setResource($resource);
        self::assertFalse($action->isDisabled());
    }

    public function testWithoutResourceTheButtonIsEnabled(): void
    {
        $action = EditAction::new('action.edit', Path::new('app_crudit_order_edit'));

        self::assertFalse($action->isDisabled());
    }
}
