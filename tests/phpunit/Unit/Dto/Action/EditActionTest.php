<?php

namespace phpunit\Unit\Dto\Action;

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
        // [canEdit(), lockedReasonOf(), getTitle(), isDisabled()]
        yield 'true' => [true, null, 'action.edit', false];
        yield 'false' => [false, '', 'action.edit', true];
        yield 'a reason' => ['order.locked_invoiced', 'order.locked_invoiced', 'order.locked_invoiced', true];
        yield 'an empty string' => ['', '', 'action.edit', true];
        yield '1' => [1, '', 'action.edit', true];
        yield 'null' => [null, '', 'action.edit', true];
    }

    #[DataProvider('canEditProvider')]
    public function testCanEdit(mixed $canEdit, ?string $reason, string $title, bool $disabled): void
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
        self::assertSame($title, $action->getTitle());
        self::assertSame($disabled, $action->isDisabled());
    }

    public function testWithoutCanEditTheRecordCanBeEdited(): void
    {
        $resource = new \stdClass();

        self::assertNull(EditAction::lockedReasonOf($resource));
        $action = EditAction::new('action.edit', Path::new('app_crudit_order_edit'))->setResource($resource);
        self::assertSame('action.edit', $action->getTitle());
        self::assertFalse($action->isDisabled());
    }

    public function testWithoutResourceTheButtonIsEnabled(): void
    {
        $action = EditAction::new('action.edit', Path::new('app_crudit_order_edit'));

        self::assertSame('action.edit', $action->getTitle());
        self::assertFalse($action->isDisabled());
    }
}
