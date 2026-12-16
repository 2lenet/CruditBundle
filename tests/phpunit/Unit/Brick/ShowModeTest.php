<?php

declare(strict_types=1);

namespace phpunit\Unit\Brick;

use Lle\CruditBundle\Action\ActionResolver;
use Lle\CruditBundle\Brick\LinksBrick\LinksConfig;
use Lle\CruditBundle\Brick\ShowBrick\ShowMode;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\FilterSetInterface;
use Lle\CruditBundle\Crud\AbstractCrudConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The record that is its own form (lot 3.3.g): the form when the user may edit the element, else read, with the reason
 * of "Edit" (the role, canEdit(), setDisabledReason()).
 */
class ShowModeTest extends TestCase
{
    public function testARecordIsReadByDefault(): void
    {
        $decision = $this->mode()->resolve($this->crud(CrudConfigInterface::SHOW_MODE_READ), $this->visit(true));

        self::assertFalse($decision->editable);
        self::assertNull($decision->reason);
    }

    public function testARecordInModeFormIsTheFormWhenItCanBeEdited(): void
    {
        $crud = $this->crud(CrudConfigInterface::SHOW_MODE_FORM);

        self::assertTrue($this->mode()->resolve($crud, $this->visit(true))->editable);
        self::assertArrayHasKey(CrudConfigInterface::SHOW_FORM, $crud->getBrickConfigs());
        self::assertArrayNotHasKey(CrudConfigInterface::SHOW_FORM, $this->crud(CrudConfigInterface::SHOW_MODE_READ)->getBrickConfigs());
    }

    public function testWithoutTheRightToEditTheRecordIsReadWithTheReason(): void
    {
        $decision = $this->mode(granted: false)->resolve($this->crud(CrudConfigInterface::SHOW_MODE_FORM), $this->visit(true));

        self::assertFalse($decision->editable);
        self::assertSame('crudit.show.read_only.forbidden', $decision->reason);
        self::assertSame('LleCruditBundle', $decision->reasonDomain);
    }

    public function testALockedElementIsReadWithTheReasonOfTheProject(): void
    {
        $decision = $this->mode()->resolve($this->crud(CrudConfigInterface::SHOW_MODE_FORM), $this->visit('visit.closed'));

        self::assertFalse($decision->editable);
        self::assertSame('visit.closed', $decision->reason);
        self::assertNull($decision->reasonDomain, 'the reason of the project is in the domain of the CRUD');
    }

    public function testALockedElementWithoutReasonIsReadWithAGenericOne(): void
    {
        $decision = $this->mode()->resolve($this->crud(CrudConfigInterface::SHOW_MODE_FORM), $this->visit(false));

        self::assertSame('crudit.show.read_only.unavailable', $decision->reason);
    }

    public function testAProjectThatLeftOutThePageOfTheFormKeepsTheRecordRead(): void
    {
        $crud = $this->crud(CrudConfigInterface::SHOW_MODE_FORM, withPage: false);

        self::assertFalse($this->mode()->resolve($crud, $this->visit(true))->editable);
    }

    public function testTheDecisionIsKeptInTheRequestUntilItIsAskedFresh(): void
    {
        $stack = new RequestStack();
        $stack->push(new Request());
        $mode = $this->mode(stack: $stack);
        $crud = $this->crud(CrudConfigInterface::SHOW_MODE_FORM);
        $visit = new class {
            public int $asked = 0;

            public function canEdit(): bool
            {
                $this->asked++;

                return true;
            }
        };

        $mode->resolve($crud, $visit);
        $mode->resolve($crud, $visit);
        self::assertSame(1, $visit->asked, 'the page and the reason of the record ask once');
        $mode->resolve($crud, $visit, true);
        self::assertSame(2, $visit->asked, 'after a transition, decided again');
    }

    public function testEditLeadsToTheRecordInModeForm(): void
    {
        $form = $this->crud(CrudConfigInterface::SHOW_MODE_FORM);
        $read = $this->crud(CrudConfigInterface::SHOW_MODE_READ);

        self::assertSame('app_visit_show', $form->getItemActions()[CrudConfigInterface::ACTION_EDIT]->getPath()->getRoute());
        self::assertSame('app_visit_edit', $read->getItemActions()[CrudConfigInterface::ACTION_EDIT]->getPath()->getRoute());
        self::assertArrayNotHasKey(CrudConfigInterface::ACTION_EDIT, $this->actionsOfThePageOfTheForm($form), 'Save is the primary action');
    }

    private function mode(bool $granted = true, ?RequestStack $stack = null): ShowMode
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($granted);

        return new ShowMode($checker, new ActionResolver($checker), $stack ?? new RequestStack());
    }

    private function crud(string $mode, bool $withPage = true): AbstractCrudConfig
    {
        return new class ($mode, $withPage) extends AbstractCrudConfig {
            public function __construct(private string $mode, private bool $withPage)
            {
            }

            public function getName(): string
            {
                return 'VISIT';
            }

            public function getFields(string $key): array
            {
                return [];
            }

            public function getFilterset(): ?FilterSetInterface
            {
                return null;
            }

            public function getTabs(): array
            {
                return [];
            }

            public function getRootRoute(): string
            {
                return 'app_visit';
            }

            public function getShowMode(): string
            {
                return $this->mode;
            }

            public function getBrickConfigs(): array
            {
                $bricks = parent::getBrickConfigs();
                if (!$this->withPage) {
                    unset($bricks[CrudConfigInterface::SHOW_FORM]);
                }

                return $bricks;
            }
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function actionsOfThePageOfTheForm(AbstractCrudConfig $crud): array
    {
        $links = $crud->getBrickConfigs()[CrudConfigInterface::SHOW_FORM][0];
        self::assertInstanceOf(LinksConfig::class, $links);

        return $links->getActions();
    }

    /**
     * An element with canEdit() (an anonymous class: the tests have no autoload).
     */
    private function visit(bool|string $canEdit): object
    {
        return new class ($canEdit) {
            public function __construct(private bool|string $canEdit)
            {
            }

            public function canEdit(): bool|string
            {
                return $this->canEdit;
            }
        };
    }
}
