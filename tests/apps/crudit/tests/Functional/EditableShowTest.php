<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Client;
use App\Entity\Intervention;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The record that is its own form (lot 3.3.g, ClientRecordCrudConfig on /client-record): Bob can be edited on his
 * record, Alice is blocked (the reason of "Edit"), Chloé is inactive (the right refused, AllowAllVoter): both are read,
 * with the reason. The form keeps the sections Identity and Contact of the edit form. The interventions
 * (InterventionRecordCrudConfig on /intervention-record): a transition that locks the record, or opens it again, loads
 * the page again.
 */
class EditableShowTest extends AppTestCase
{
    public function testTheRecordIsTheFormWithItsTabsBelow(): void
    {
        $id = $this->idOf('Bob');
        $crawler = $this->client->request('GET', '/client-record/show/' . $id);

        self::assertResponseIsSuccessful();
        self::assertSame('Bob', trim($crawler->filter('h1')->text()));
        $form = $crawler->filter('form[name="client"]');
        self::assertCount(1, $form, 'the form to edit the client');
        self::assertSame('Bob', $form->filter('#client_name')->attr('value'));
        $sections = $form->filter('fieldset.crudit-form-section h2')->each(static fn (Crawler $title): string => trim($title->text()));
        self::assertSame(['Identity', 'Contact'], $sections, 'the sections of getShowFormSections(), titles of level 2');
        self::assertCount(0, $form->filter('#client_phone_number, #client_presentation'), 'the fields of the sections left out are not there');
        self::assertCount(0, $crawler->filter('.crudit-show-section'), 'no section of the record read');
        self::assertGreaterThan(0, $crawler->filter('[role="tablist"]')->count(), 'the tabs below the form');

        // The header: no "Edit", Save is the primary action, in the bar of the form
        self::assertCount(0, $crawler->filter('a[href="/client-record/edit/' . $id . '"]'));
        $bar = $crawler->filter('.crudit-ui-form-actions--reset');
        self::assertCount(1, $bar);
        $discard = $bar->filter('a.crudit-form__cancel, a.crudit-ui-form-actions__cancel');
        self::assertSame('/client-record/show/' . $id, $discard->attr('href'), 'Discard changes loads the record again');
        self::assertSame('Discard changes', $discard->attr('aria-label'));
        $save = $bar->filter('button[type="submit"]');
        self::assertCount(1, $save, 'no "Save and create another"');
        // Without changes, Discard and Save are disabled by the controller of the bar (with the guard of the form): the
        // server renders them usable, so that they work without the script
        self::assertSame('true', $bar->attr('data-2lenet--crudit-ui-bundle--form-actions-disable-when-clean-value'));
        self::assertNull($save->attr('aria-disabled'));
        self::assertSame('Control+S Meta+S', $save->attr('aria-keyshortcuts'));
        self::assertSame($form->attr('id'), $save->attr('form'));
    }

    public function testSavedTheRecordIsShownAgainAndTheSectionsLeftOutAreKept(): void
    {
        $id = $this->idOf('Bob');
        $crawler = $this->client->request('GET', '/client-record/show/' . $id);
        $form = $crawler->filter('form[name="client"]')->form();
        $form->setValues(['client[name]' => 'Bobby']);
        $this->client->submit($form);

        self::assertResponseRedirects('/client-record/show/' . $id);
        $crawler = $this->client->followRedirect();
        self::assertSame('Bobby', trim($crawler->filter('h1')->text()));
        self::assertCount(1, $crawler->filter('form[name="client"]'), 'still the form');

        $bob = $this->find($id);
        self::assertSame('Bobby', $bob->getName());
        // The section Details was not in the form: its values are not set to null
        self::assertSame('20', $bob->getAmount());
        self::assertSame('javascript:alert(1)', $bob->getWebsite());
    }

    public function testAnInvalidRecordIsSentBackWithItsErrors(): void
    {
        $id = $this->idOf('Bob');
        $crawler = $this->client->request('GET', '/client-record/show/' . $id);
        $form = $crawler->filter('form[name="client"]')->form();
        $form->setValues(['client[name]' => '']);
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('form[name="client"] .crudit-ui-error-summary'));
        self::assertSame('Enter the name of the client.', trim($crawler->filter('#client_name_error')->text()));
        // Sent back with its errors: there are changes to save
        self::assertNull($crawler->filter('.crudit-ui-form-actions--reset button[type="submit"]')->attr('aria-disabled'));
        self::assertSame('Bob', $this->find($id)->getName());
    }

    public function testALockedRecordIsReadWithTheReason(): void
    {
        $id = $this->idOf('Alice');
        $crawler = $this->client->request('GET', '/client-record/show/' . $id);

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('form[name="client"]'));
        self::assertGreaterThan(0, $crawler->filter('.crudit-show-section')->count(), 'the record read');
        $reason = $crawler->filter('.crudit-show__read-only');
        // after the tone, said to the screen readers ("Information:")
        self::assertStringEndsWith(': Blocked client: it can no longer be edited.', trim($reason->text()));
        self::assertSame(0, $reason->closest('.crudit-show')?->filter('.crudit-ui-alert')->eq(0)->previousAll()->count(), 'the reason first');

        // The form of the record sent anyway (locked meanwhile): nothing is saved, and it is said (409, a toast)
        $crawler = $this->client->request('POST', '/client-record/show/' . $id, ['_crudit_record' => '1', 'client' => ['name' => 'Eve']]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('Alice', $this->find($id)->getName());
        self::assertStringContainsString('Your changes have not been saved: this record can no longer be edited.', $crawler->filter('#crudit-ui-toasts')->text());
        self::assertCount(0, $crawler->filter('form[name="client"]'), 'the record read, with its reason');
        self::assertCount(1, $crawler->filter('.crudit-show__read-only'));
    }

    public function testWithoutTheRightToEditTheRecordIsReadWithTheReason(): void
    {
        $crawler = $this->client->request('GET', '/client-record/show/' . $this->idOf('Chloé'));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('form[name="client"]'));
        self::assertStringEndsWith(': You cannot edit this record: you do not have the rights.', trim($crawler->filter('.crudit-show__read-only')->text()));
    }

    public function testEditInTheListLeadsToTheRecordAndTheEditPageStaysValid(): void
    {
        $id = $this->idOf('Bob');
        $crawler = $this->client->request('GET', '/client-record/');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('a[href="/client-record/edit/' . $id . '"]'));
        self::assertGreaterThan(0, $crawler->filter('a[href="/client-record/show/' . $id . '"]')->count());

        $this->client->request('GET', '/client-record/edit/' . $id);
        self::assertResponseIsSuccessful();
    }

    public function testARecordReadByItsConfigurationIsUnchanged(): void
    {
        $crawler = $this->client->request('GET', '/client/show/' . $this->idOf('Bob'));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('form[name="client"], .crudit-show__read-only'));
        self::assertGreaterThan(0, $crawler->filter('a[href="/client/edit/' . $this->idOf('Bob') . '"]')->count());
    }

    public function testATransitionThatLocksTheRecordLoadsItAgain(): void
    {
        $id = $this->planned();
        $crawler = $this->client->request('GET', '/intervention-record/show/' . $id);
        $record = $crawler->filter('.crudit-show[data-crudit-record="INTERVENTIONRECORD-' . $id . '"]');
        self::assertSame('form', $record->attr('data-crudit-record-mode'), 'the record shows its mode');
        self::assertCount(1, $crawler->filter('form[name="intervention_record"] > input[name="_crudit_record"]'), 'the form of the record is marked');

        $data = $this->transition($crawler, $id, 'cancel', 'form');
        self::assertTrue($data['reload'], 'cancelled, the record is locked: loaded again');
        self::assertTrue($data['locked'], 'the page says the message and locks the form at once');
        self::assertStringContainsString('Cancelled', $data['html'], 'the status, if the visit is cancelled');

        // No flash (said by the page already, who stays on it would see it on another page), the record read with the reason
        $crawler = $this->client->request('GET', '/intervention-record/show/' . $id);
        self::assertStringNotContainsString($data['message'], (string) $this->client->getResponse()->getContent());
        self::assertSame('read', $crawler->filter('.crudit-show')->attr('data-crudit-record-mode'));
        self::assertCount(0, $crawler->filter('form[name="intervention_record"]'));
        self::assertStringEndsWith(': Done or cancelled intervention: it can no longer be edited.', trim($crawler->filter('.crudit-show__read-only')->text()));
    }

    public function testATransitionThatKeepsTheModeReplacesTheStatusOnly(): void
    {
        $id = $this->planned();
        $crawler = $this->client->request('GET', '/intervention-record/show/' . $id);

        // planned → in progress: still the form, no flash
        $data = $this->transition($crawler, $id, 'start', 'form');
        self::assertFalse($data['reload']);
        $this->client->request('GET', '/intervention-record/show/' . $id);
        self::assertStringNotContainsString($data['message'], (string) $this->client->getResponse()->getContent());

        // Without the mode of a record (a list, another record): never loaded again, even if it locks the record
        $crawler = $this->client->request('GET', '/intervention-record/show/' . $id);
        self::assertFalse($this->transition($crawler, $id, 'finish', null)['reload']);
    }

    public function testATransitionThatOpensTheRecordAgainLoadsItAgain(): void
    {
        // The mode shown is read (another tab, a record shown before a change), the record may be edited now: the form
        $id = $this->planned();
        $crawler = $this->client->request('GET', '/intervention-record/show/' . $id);

        $data = $this->transition($crawler, $id, 'start', 'read');
        self::assertTrue($data['reload']);
        self::assertFalse($data['locked']);
        // Opened again: the message is the flash of the page loaded again
        $this->client->request('GET', '/intervention-record/show/' . $id);
        self::assertStringContainsString($data['message'], (string) $this->client->getResponse()->getContent());
    }

    /**
     * @return array{status: string, reload: bool, locked: bool, message: string, html: string}
     */
    private function transition(Crawler $crawler, int $id, string $transition, ?string $mode): array
    {
        $field = $crawler->filter('.crudit-value--workflow[data-2lenet--crudit-bundle--workflow-record-value="INTERVENTIONRECORD-' . $id . '"]')->first();
        $parameters = [
            '_token' => (string) $field->attr('data-2lenet--crudit-bundle--workflow-token-value'),
            'transition' => $transition,
            'name' => 'intervention',
            'field' => 'status',
        ];
        if ($mode !== null) {
            $parameters['record_mode'] = $mode;
        }
        $this->client->request('POST', '/intervention-record/workflow/' . $id, $parameters, [], ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        /** @var array{status: string, reload: bool, locked: bool, message: string, html: string} $data */
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('ok', $data['status']);

        return $data;
    }

    // A planned intervention: it may be started (still open) or cancelled (locked)
    private function planned(): int
    {
        $intervention = (new Intervention())->setReference('INT-R')->setTechnician('Camille')->setStatus('planned');
        $em = $this->em();
        $em->persist($intervention);
        $em->flush();

        return (int) $intervention->getId();
    }

    private function idOf(string $name): int
    {
        $client = $this->em()->getRepository(Client::class)->findOneBy(['name' => $name]);
        self::assertNotNull($client);

        return (int) $client->getId();
    }

    private function find(int $id): Client
    {
        $em = $this->em();
        $em->clear();
        $client = $em->find(Client::class, $id);
        self::assertNotNull($client);

        return $client;
    }

    private function em(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);

        return $em;
    }
}
