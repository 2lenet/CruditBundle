<?php

declare(strict_types=1);

namespace phpunit\Unit\Service;

use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Translatable\TranslatableListener;
use Lle\CruditBundle\Service\GedmoTranslatableFieldManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormInterface;

class GedmoTranslatableFieldManagerTest extends TestCase
{
    public function testResetGivesTheListenerLocaleBack(): void
    {
        $listener = new TranslatableListener();
        $listener->setTranslatableLocale('en');

        $manager = new GedmoTranslatableFieldManager($this->createMock(EntityManagerInterface::class), $listener);
        $manager->persistTranslations($this->emptyForm(), [], 'fr');

        self::assertSame('fr', $listener->getListenerLocale());

        $manager->reset();

        self::assertSame('en', $listener->getListenerLocale());
    }

    public function testResetWithoutPersistKeepsTheListenerLocale(): void
    {
        $listener = new TranslatableListener();
        $listener->setTranslatableLocale('en');

        $manager = new GedmoTranslatableFieldManager($this->createMock(EntityManagerInterface::class), $listener);
        $manager->reset();

        self::assertSame('en', $listener->getListenerLocale());
    }

    private function emptyForm(): FormInterface
    {
        $form = $this->createMock(FormInterface::class);
        $form->method('getData')->willReturn([]);
        $form->method('getName')->willReturn('name');

        return $form;
    }
}
