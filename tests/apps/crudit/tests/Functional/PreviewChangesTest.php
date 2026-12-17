<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Client;
use App\Entity\Intervention;
use App\Entity\Label;
use Doctrine\ORM\EntityManagerInterface;
use Lle\CruditBundle\Workflow\PreviewChanges;

/**
 * The preview of the status (lot 3.3.g PR 2) undoes what the form put in the element and in the elements it changed: a
 * flush later in the request saves nothing typed.
 */
class PreviewChangesTest extends AppTestCase
{
    public function testTheElementAndTheElementsTheFormChangedAreLoadedAgain(): void
    {
        $em = $this->em();
        $alice = $em->getRepository(Client::class)->findOneBy(['name' => 'Alice']);
        self::assertNotNull($alice);
        $intervention = (new Intervention())->setReference('INT-P')->setClient($alice);
        $em->persist($intervention);
        $em->flush();
        $id = $intervention->getId();
        $em->clear();

        // As a form would fill them: the element, the element of a subform, the lines of a collection (one removed, one new)
        $intervention = $em->find(Intervention::class, $id);
        self::assertNotNull($intervention);
        $result = $this->previewChanges()->run($intervention, static function () use ($intervention): string {
            $client = $intervention->getClient();
            self::assertNotNull($client);
            $intervention->setReference('INT-TYPED');
            $client->setName('Typed');
            $removed = $client->getLabels()->first();
            self::assertInstanceOf(Label::class, $removed);
            $client->removeLabel($removed);
            $client->addLabel(new Label('Typed label'));

            return 'previewed';
        });
        self::assertSame('previewed', $result, 'the result of the preview');
        // A listener of the project flushes later in the request
        $em->flush();
        $em->clear();

        $intervention = $em->find(Intervention::class, $id);
        self::assertNotNull($intervention);
        self::assertSame('INT-P', $intervention->getReference());
        $client = $intervention->getClient();
        self::assertNotNull($client);
        self::assertSame('Alice', $client->getName());
        self::assertCount(2, $client->getLabels(), 'the label removed is still there');
        self::assertNull($em->getRepository(Label::class)->findOneBy(['name' => 'Typed label']), 'the new label is not saved');
    }

    public function testAnElementChangedBeforeThePreviewKeepsItsChange(): void
    {
        $em = $this->em();
        $bob = $em->getRepository(Client::class)->findOneBy(['name' => 'Bob']);
        self::assertNotNull($bob);
        $intervention = (new Intervention())->setReference('INT-P');
        $em->persist($intervention);
        $em->flush();

        // The last activity of the user, changed earlier in the request, saved by the flush at its end
        $bob->setName('Bob, active');
        $this->previewChanges()->run($intervention, static fn () => $intervention->setReference('INT-TYPED'));
        $em->flush();
        $em->clear();

        self::assertNotNull($em->getRepository(Client::class)->findOneBy(['name' => 'Bob, active']));
        self::assertSame('INT-P', $em->find(Intervention::class, $intervention->getId())?->getReference());
    }

    public function testARecordDeletedMeanwhileIsNoError(): void
    {
        $em = $this->em();
        $intervention = (new Intervention())->setReference('INT-P');
        $em->persist($intervention);
        $em->flush();
        $id = $intervention->getId();

        $this->previewChanges()->run($intervention, static function () use ($em, $intervention, $id): void {
            $intervention->setReference('INT-TYPED');
            // A colleague deletes it
            $em->getConnection()->executeStatement('DELETE FROM intervention WHERE id = ?', [$id]);
        });

        // No error (no answer 500), and the flush saves nothing of it
        $em->flush();
        self::assertSame(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM intervention WHERE id = ?', [$id]));
    }

    private function previewChanges(): PreviewChanges
    {
        /** @var PreviewChanges $previewChanges */
        $previewChanges = static::getContainer()->get(PreviewChanges::class);

        return $previewChanges;
    }

    private function em(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);

        return $em;
    }
}
