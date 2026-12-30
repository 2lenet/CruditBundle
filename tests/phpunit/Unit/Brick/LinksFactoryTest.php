<?php

declare(strict_types=1);

namespace phpunit\Unit\Brick;

use Lle\CruditBundle\Action\PageActionsBuilder;
use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\LinksBrick\LinksConfig;
use Lle\CruditBundle\Brick\LinksBrick\LinksFactory;
use Lle\CruditBundle\Brick\ShowBrick\ShowStatus;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Dto\Action\ItemAction;
use Lle\CruditBundle\Dto\Path;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Lle\CruditBundle\Service\NavigationStack;
use Lle\CruditBundle\Workflow\RecordStatus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The way back to the list (setBack()) goes back by the history of the navigation. The status of the record that is its
 * own form leaves the header only for its form.
 */
class LinksFactoryTest extends TestCase
{
    public function testTheWayBackGoesBackByTheHistory(): void
    {
        $back = ItemAction::new('action.back_to_clients', Path::new('app_client_index'))->setBack();
        $other = ItemAction::new('action.other', Path::new('app_client_other'));

        $this->factory()->getActions((new LinksConfig())->addAction($back)->addAction($other));

        self::assertSame('/client/?page=2', $back->getUrl());
        self::assertNull($other->getUrl());
    }

    public function testTheStatusLeavesTheHeaderOnlyWhenTheFormHasIt(): void
    {
        $inForm = fn (LinksFactory $factory, LinksConfig $config): bool => (fn (): bool => $this->isStatusInForm($config, new \stdClass()))
            ->call($factory);
        $record = FormConfig::new()->setRecord(true);

        self::assertTrue($inForm($this->factory($this->recordStatus(true)), $this->links(CrudConfigInterface::SHOW_FORM, $record)));
        // The form would not have it (no workflow, no field, its role refused): in the header
        self::assertFalse($inForm($this->factory($this->recordStatus(false)), $this->links(CrudConfigInterface::SHOW_FORM, $record)));
        // No form of the record, a FormFactory without RecordStatus, the record read
        self::assertFalse($inForm($this->factory($this->recordStatus(true)), $this->links(CrudConfigInterface::SHOW_FORM, FormConfig::new())));
        self::assertFalse($inForm($this->factory(), $this->links(CrudConfigInterface::SHOW_FORM, $record)));
        self::assertFalse($inForm($this->factory($this->recordStatus(true)), $this->links(CrudConfigInterface::SHOW, $record)));
    }

    private function recordStatus(bool $shows): RecordStatus
    {
        $recordStatus = $this->createStub(RecordStatus::class);
        $recordStatus->method('shows')->willReturn($shows);

        return $recordStatus;
    }

    private function links(string $pageKey, FormConfig $form): LinksConfig
    {
        $crudConfig = $this->createStub(CrudConfigInterface::class);
        $crudConfig->method('getBrickConfigs')->willReturn([CrudConfigInterface::SHOW_FORM => [LinksConfig::new(), $form]]);
        $links = LinksConfig::new();
        $links->setPageKey($pageKey);
        $links->setCrudConfig($crudConfig);

        return $links;
    }

    private function factory(?RecordStatus $recordStatus = null): LinksFactory
    {
        $navigation = $this->createStub(NavigationStack::class);
        $navigation->method('peek')->willReturn('/client/?page=2');

        return new LinksFactory(
            $this->createStub(ResourceResolver::class),
            new RequestStack(),
            $navigation,
            $this->createStub(PageActionsBuilder::class),
            $this->createStub(ShowStatus::class),
            $recordStatus,
        );
    }
}
