<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Intervention;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The history of a record (lot 3.3.d): the tab "History" of a Loggable entity, a Timeline of CruditUiBundle, the most
 * recent entry first and open, each with its changes "Field / Before / After". The value before is the one of the
 * previous log entry; a change of the state of the workflow is a transition, the state shown by its label.
 */
class HistoryTest extends AppTestCase
{
    public function testTheEntriesWithTheValueBeforeAndAfter(): void
    {
        $id = $this->intervention();

        $crawler = $this->client->request('GET', '/intervention/show/' . $id . '?tab=tab.history');
        self::assertResponseIsSuccessful();

        $tab = $crawler->filter('[role="tab"][aria-selected="true"]');
        self::assertSame('History', trim($tab->text()));
        $entries = $crawler->filter('.crudit-history .crudit-ui-timeline__item');
        self::assertCount(2, $entries);
        self::assertSame('History of the changes', $crawler->filter('ol.crudit-ui-timeline__list')->attr('aria-label'));

        // The most recent: a transition, open
        $transition = $entries->eq(0);
        self::assertStringContainsString('crudit-ui-tone--primary', (string) $transition->filter('.crudit-ui-timeline__marker')->attr('class'));
        self::assertSame('true', $transition->filter('button.crudit-ui-timeline__toggle')->attr('aria-expanded'));
        self::assertSame('2 fields', trim($transition->filter('button.crudit-ui-timeline__toggle')->text()));
        self::assertSame([
            ['Technician', 'Léa Martin', 'Camille Martin'],
            ['Status', 'Planned', 'In progress'],
        ], $this->rows($transition));

        // The creation: closed, its values without before
        $creation = $entries->eq(1);
        self::assertStringContainsString('crudit-ui-tone--success', (string) $creation->filter('.crudit-ui-timeline__marker')->attr('class'));
        self::assertStringEndsWith('Creation', trim($creation->filter('.crudit-ui-timeline__meta')->text()));
        self::assertSame('false', $creation->filter('button.crudit-ui-timeline__toggle')->attr('aria-expanded'));
        self::assertContains(['Status', 'Not set', 'Planned'], $this->rows($creation));
        self::assertContains(['Urgent', 'Not set', 'No'], $this->rows($creation));
        self::assertSame('Fields changed by Unknown on', substr((string) $creation->filter('caption')->text(), 0, 28));
        // One author: no filter
        self::assertCount(0, $crawler->filter('.crudit-history select'));
    }

    public function testNoHistory(): void
    {
        $id = $this->intervention();
        static::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('DELETE FROM ext_log_entries');

        $crawler = $this->client->request('GET', '/intervention/show/' . $id . '?tab=tab.history');

        self::assertCount(0, $crawler->filter('.crudit-ui-timeline'));
        self::assertSame('No modification history.', trim($crawler->filter('.crudit-history .crudit-ui-empty-state')->text()));
    }

    /**
     * An intervention created planned by Léa Martin, then started by Camille Martin.
     */
    private function intervention(): int
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($intervention = (new Intervention())->setReference('INT-HISTORY')->setTechnician('Léa Martin')->setStatus('planned'));
        $em->flush();
        $intervention->setTechnician('Camille Martin')->setStatus('in_progress');
        $em->flush();

        return (int) $intervention->getId();
    }

    /**
     * The rows of the changes of an entry: field, before, after (an empty value as read: "Not set", without its dash).
     *
     * @return list<array{string, string, string}>
     */
    private function rows(Crawler $entry): array
    {
        return $entry->filter('table.crudit-ui-diff tbody tr')->each(static fn (Crawler $row): array => [
            trim($row->filter('th')->text()),
            trim(str_replace('—', '', $row->filter('td')->eq(0)->text())),
            trim(str_replace('—', '', $row->filter('td')->eq(1)->text())),
        ]);
    }
}
