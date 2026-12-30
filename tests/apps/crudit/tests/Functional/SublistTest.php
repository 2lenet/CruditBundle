<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Client;
use App\Entity\Intervention;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The sublist of a record (lot 3.3.c): the Table of the list (rows, total, actions), its title, the link to the list
 * filtered on the record, the form to add an element under it (open again after an add, and on its errors), the link
 * to the page that creates an element, the counter of its tab.
 */
class SublistTest extends AppTestCase
{
    public function testTheTableOfTheSublist(): void
    {
        $bob = $this->client('Bob');
        $crawler = $this->client->request('GET', '/client/show/' . $bob->getId() . '?tab=referred');
        self::assertResponseIsSuccessful();

        $sublist = $this->sublist($crawler, 'referred');
        self::assertSame('Referred', $sublist->filter('h3.crudit-sublist__title')->text(), 'its title: the label of its tab');
        $table = $sublist->filter('.crudit-ui-table');
        self::assertCount(1, $table);
        self::assertStringStartsWith('Referred', (string) $table->filter('caption')->text());
        $alice = $this->client('Alice');
        // The ids of 1.x (fieldsToUpdate of a project): sublist-<name>-<id>
        self::assertCount(1, $table->filter('tbody tr#sublist-client-' . $alice->getId()));
        self::assertCount(1, $table->filter('[id="sublist-client-' . $alice->getId() . '-name-name"]'));
        // The action Edit of the row, the total of the amounts (getSublistTotalFields())
        self::assertStringContainsString('/client/edit/' . $alice->getId(), (string) $table->filter('tbody')->html());
        self::assertStringContainsString('1,234.50', (string) $table->filter('tfoot')->text());
        // Without selection: no checkbox
        self::assertCount(0, $table->filter('input[type="checkbox"]'));
        // No Bootstrap of the 1.x
        self::assertCount(0, $sublist->filter('.card, .table-sm, .pagination, .fa-sort'));
        // The counter of the tab: its number of elements
        self::assertSame('Referred 1', trim($crawler->filter('.crudit-show-tabs [role="tab"][aria-selected="true"]')->text()));
    }

    public function testAnEmptySublist(): void
    {
        $crawler = $this->client->request('GET', '/client/show/' . $this->client('Alice')->getId() . '?tab=referred');

        $empty = $this->sublist($crawler, 'referred')->filter('.crudit-ui-empty-state');
        self::assertCount(1, $empty);
        self::assertSame('No items.', trim($empty->filter('h4')->text()), 'a title under the <h3> of the sublist');
    }

    public function testTheLinkToTheListFilteredOnTheRecord(): void
    {
        $bob = $this->client('Bob');
        $crawler = $this->client->request('GET', '/client/show/' . $bob->getId() . '?tab=referred');

        $link = $this->sublist($crawler, 'referred')->filter('a.crudit-sublist__list-link');
        self::assertSame('Open in the list', $link->text());
        $href = (string) $link->attr('href');
        parse_str((string) parse_url($href, \PHP_URL_QUERY), $query);
        self::assertSame('/client/', parse_url($href, \PHP_URL_PATH));
        self::assertSame((string) $bob->getId(), $query['filter_client_referrer_value'] ?? null);
        self::assertSame('in', $query['filter_client_referrer_op'] ?? null);

        // The list it opens shows the clients referred by Bob only
        $crawler = $this->client->request('GET', $href);
        self::assertResponseIsSuccessful();
        $rows = $crawler->filter('main table tbody tr');
        self::assertCount(1, $rows);
        self::assertStringContainsString('Alice', $rows->text());
    }

    public function testTheFormToAddAnElementUnderTheSublist(): void
    {
        $bob = $this->client('Bob');
        $crawler = $this->client->request('GET', '/client/show/' . $bob->getId() . '?tab=referred');

        $sublist = $this->sublist($crawler, 'referred');
        $button = $sublist->filter('.crudit-sublist__toolbar button[aria-controls]');
        self::assertSame('Add', trim($button->text()));
        // rendered open, as in 1.x without JavaScript: the controller closes it (open value false)
        self::assertSame('true', $button->attr('aria-expanded'));
        $section = $sublist->filter('#' . $button->attr('aria-controls'));
        self::assertSame('section', $section->nodeName());
        self::assertNull($section->attr('hidden'), 'reachable without the controller');
        self::assertSame('false', $sublist->attr('data-2lenet--crudit-bundle--sublist-open-value'), 'the controller closes it');
        self::assertSame('Add a referred client', $section->filter('h4')->text(), 'the title of the form names its section');
        self::assertSame($section->filter('h4')->attr('id'), $section->attr('aria-labelledby'));
        // The form is in the sublist, not a brick of its own in the tab
        $panel = $crawler->filter('.crudit-show-tabs [role="tabpanel"]')->reduce(fn (Crawler $panel) => str_ends_with((string) $panel->attr('id'), '-panel-referred'));
        self::assertCount(1, $panel->filter('form'));
        self::assertCount(1, $section->filter('form'));

        // Added: back to the tab, the form open again for the next one
        $form = $section->filter('form')->form();
        $form->setValues([$this->fieldName($section, 'name') => 'Dan', $this->fieldName($section, 'amount') => '10']);
        $this->client->submit($form);
        self::assertResponseRedirects('/client/show/' . $bob->getId() . '?tab=referred&crudit_add=referrer');
        $em = $this->em();
        $dan = $em->getRepository(Client::class)->findOneBy(['name' => 'Dan']);
        self::assertNotNull($dan);
        self::assertSame($bob->getId(), $dan->getReferrer()?->getId());

        $crawler = $this->client->followRedirect();
        $sublist = $this->sublist($crawler, 'referred');
        self::assertSame('true', $sublist->filter('.crudit-sublist__toolbar button[aria-controls]')->attr('aria-expanded'));
        self::assertNull($sublist->filter('section.crudit-sublist__form')->attr('hidden'));
        self::assertSame('true', $sublist->attr('data-2lenet--crudit-bundle--sublist-open-value'));
        self::assertCount(2, $sublist->filter('tbody tr'));
        self::assertSame('Referred 2', trim($crawler->filter('.crudit-show-tabs [role="tab"][aria-selected="true"]')->text()));
        // The links of the sublist do not open the form again, nor the other forms of the record once sent
        foreach ($sublist->filter('thead a')->each(fn (Crawler $a) => (string) $a->attr('href')) as $href) {
            self::assertStringNotContainsString('crudit_add', $href);
        }
        $actions = $crawler->filter('form[action]')->each(fn (Crawler $form) => (string) $form->attr('action'));
        self::assertContains('/client/show/' . $bob->getId() . '?tab=notes', $actions, 'the form of the notes, sent to its tab');
        foreach ($actions as $action) {
            self::assertStringNotContainsString('crudit_add', $action);
        }
        // The form under the sublist of the same property in another tab is not opened
        self::assertSame('false', $this->sublist($crawler, 'planning')->attr('data-2lenet--crudit-bundle--sublist-open-value'));
    }

    public function testTheFormOfAnElementOfAnotherCrud(): void
    {
        $bob = $this->client('Bob');
        $before = $this->em()->getRepository(Intervention::class)->count(['client' => $bob]);
        $crawler = $this->client->request('GET', '/client/show/' . $bob->getId() . '?tab=planning');

        $section = $this->sublist($crawler, 'planning')->filter('section.crudit-sublist__form');
        self::assertSame('Plan an intervention', $section->filter('h4')->text());
        self::assertSame('/client/show/' . $bob->getId() . '?tab=planning', $section->filter('.crudit-ui-form-actions__cancel')->attr('href'), 'Cancel: back to the client, not to the interventions');
        $form = $section->filter('form')->form();
        $form->setValues([$this->fieldName($section, 'reference') => 'INT-PLAN-1', $this->fieldName($section, 'technician') => 'Eve']);
        $this->client->submit($form);

        // back to the record of the client, not to the intervention (whose id would be another one)
        self::assertResponseRedirects('/client/show/' . $bob->getId() . '?tab=planning&crudit_add=client');
        $added = $this->em()->getRepository(Intervention::class)->findOneBy(['reference' => 'INT-PLAN-1']);
        self::assertNotNull($added);
        self::assertSame($bob->getId(), $added->getClient()?->getId(), 'linked to the record');
        $crawler = $this->client->followRedirect();
        $sublist = $this->sublist($crawler, 'planning');
        self::assertSame('true', $sublist->attr('data-2lenet--crudit-bundle--sublist-open-value'));
        self::assertCount($before + 1, $sublist->filter('tbody tr'));
        self::assertStringContainsString('INT-PLAN-1', $sublist->filter('tbody')->text());
    }

    public function testAFormSentBackWithItsErrorsIsOpen(): void
    {
        $bob = $this->client('Bob');
        $crawler = $this->client->request('GET', '/client/show/' . $bob->getId() . '?tab=referred');
        $section = $this->sublist($crawler, 'referred')->filter('section.crudit-sublist__form');
        $form = $section->filter('form')->form();
        $form->setValues([$this->fieldName($section, 'name') => '']);
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        $sublist = $this->sublist($crawler, 'referred');
        self::assertNull($sublist->filter('section.crudit-sublist__form')->attr('hidden'), 'open, with its error');
        self::assertCount(1, $sublist->filter('section.crudit-sublist__form [aria-invalid="true"]'));
        self::assertSame('true', $crawler->filter('.crudit-show-tabs [role="tab"]')->reduce(fn (Crawler $tab) => str_starts_with(trim($tab->text()), 'Referred'))->attr('aria-selected'));
    }

    public function testCancelGoesBackToTheTab(): void
    {
        $crawler = $this->client->request('GET', '/client/show/' . $this->client('Bob')->getId() . '?tab=referred');

        $cancel = $this->sublist($crawler, 'referred')->filter('section.crudit-sublist__form .crudit-ui-form-actions__cancel');
        self::assertSame('/client/show/' . $this->client('Bob')->getId() . '?tab=referred', $cancel->attr('href'), 'without JavaScript; the controller closes the form instead');
    }

    public function testALinkToThePageThatCreatesAnElement(): void
    {
        $crawler = $this->client->request('GET', '/client/show/' . $this->client('Bob')->getId() . '?tab=interventions');

        $sublist = $this->sublist($crawler, 'interventions');
        $link = $sublist->filter('.crudit-sublist__toolbar a.crudit-ui-btn');
        self::assertSame('New intervention', trim($link->text()));
        self::assertSame('/intervention/new', $link->attr('href'));
        self::assertCount(0, $sublist->filter('[aria-expanded], form'), 'no form under it');
    }

    public function testASublistRefusedIsNeitherShownNorCounted(): void
    {
        $bob = $this->client('Bob');
        $crawler = $this->client->request('GET', '/client/show/' . $bob->getId() . '?tab=interventions');

        self::assertResponseIsSuccessful();
        // the panel has only the sublist granted (sublist() asserts one), the referred clients (role NOBODY) are not there
        $this->sublist($crawler, 'interventions');
        $interventions = $this->em()->getRepository(Intervention::class)->count(['client' => $bob]);
        $referred = $this->em()->getRepository(Client::class)->count(['referrer' => $bob]);
        self::assertNotSame($interventions, $referred, 'the two sublists must differ for this test');
        $tab = $crawler->filter('.crudit-show-tabs [role="tab"]')->reduce(fn (Crawler $tab) => str_contains($tab->text(), 'Interventions'));
        self::assertSame((string) $interventions, trim($tab->filter('.crudit-ui-tabs__count')->text()), 'the counter of the sublist granted');
    }

    private function sublist(Crawler $crawler, string $tab): Crawler
    {
        $panel = $crawler->filter('.crudit-show-tabs [role="tabpanel"]')->reduce(fn (Crawler $panel) => str_ends_with((string) $panel->attr('id'), '-panel-' . $tab));
        $sublist = $panel->filter('.crudit-sublist');
        self::assertCount(1, $sublist);

        return $sublist;
    }

    private function fieldName(Crawler $section, string $field): string
    {
        return (string) $section->filter('[name$="[' . $field . ']"]')->attr('name');
    }

    private function client(string $name): Client
    {
        $client = $this->em()->getRepository(Client::class)->findOneBy(['name' => $name]);
        self::assertNotNull($client);

        return $client;
    }

    private function em(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em;
    }
}
