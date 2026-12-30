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
 * the page again. Their status is the first field of the form (lot 3.3.g PR 2, RecordStatus), applied with the save:
 * its guards evaluated on the values typed.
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
        self::assertArrayNotHasKey('locked', $data, 'the page loaded again says it');
        self::assertStringContainsString('Cancelled', $data['html'], 'the status, if the visit is cancelled');

        // The message is a flash of the page loaded again, the record read with the reason
        $crawler = $this->client->request('GET', '/intervention-record/show/' . $id);
        self::assertStringContainsString($data['message'], (string) $this->client->getResponse()->getContent());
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
        // Opened again: the message is the flash of the page loaded again
        $this->client->request('GET', '/intervention-record/show/' . $id);
        self::assertStringContainsString($data['message'], (string) $this->client->getResponse()->getContent());
    }

    public function testTheStatusIsTheFirstFieldOfTheFormNotInTheHeader(): void
    {
        $id = $this->planned();
        $crawler = $this->client->request('GET', '/intervention-record/show/' . $id);

        self::assertCount(0, $crawler->filter('.crudit-value--workflow'), 'no status in the header: it is changed in the form');
        $form = $crawler->filter('form[name="intervention_record"]');
        $status = $form->filter('select')->first();
        self::assertSame('intervention_record[_crudit_status]', $status->attr('name'), 'the first field of the form');
        self::assertSame('Status', trim($form->filter('label[for="' . $status->attr('id') . '"]')->text()));
        self::assertSame('2lenet--crudit-bundle--record-status', $status->attr('data-controller'));
        self::assertSame('/intervention-record/status-preview/' . $id, $status->attr('data-2lenet--crudit-bundle--record-status-url-value'));
        self::assertSame(
            ['' => 'Planned', 'start' => 'In progress', 'cancel' => 'Cancelled'],
            $this->options($status),
            'the current state (kept), then the states of the transitions allowed',
        );
        self::assertSame('selected', $status->filter('option[value=""]')->attr('selected'));
        // A destructive transition is confirmed before the save, with the question of the menu of the status
        $cancel = $status->filter('option[value="cancel"]');
        self::assertNotNull($cancel->attr('data-danger'));
        self::assertSame('INT-R: move to “Cancelled”?', $cancel->attr('data-confirm-text'));
        self::assertNull($status->filter('option[value="start"]')->attr('data-danger'));
    }

    public function testTheGuardsAreEvaluatedOnTheValuesTypedInOneSave(): void
    {
        $id = $this->toPlan();
        $crawler = $this->client->request('GET', '/intervention-record/show/' . $id);
        $status = $crawler->filter('select[name="intervention_record[_crudit_status]"]');
        self::assertSame(['' => 'To plan', 'cancel' => 'Cancelled'], $this->options($status), '"Planned" needs a technician');

        // A technician typed and "Planned" chosen: saved together
        $form = $crawler->filter('form[name="intervention_record"]')->form();
        $form->disableValidation();
        $form->setValues(['intervention_record[technician]' => 'Camille', 'intervention_record[_crudit_status]' => 'plan']);
        $this->client->submit($form);

        self::assertResponseRedirects('/intervention-record/show/' . $id);
        $intervention = $this->intervention($id);
        self::assertSame('planned', $intervention->getStatus());
        self::assertSame('Camille', $intervention->getTechnician());
    }

    public function testAStatusTheValuesDoNotAllowIsAnErrorAndNothingIsSaved(): void
    {
        $id = $this->toPlan();
        $crawler = $this->client->request('GET', '/intervention-record/show/' . $id);
        $form = $crawler->filter('form[name="intervention_record"]')->form();
        $form->disableValidation();
        $form->setValues(['intervention_record[reference]' => 'INT-CHANGED', 'intervention_record[_crudit_status]' => 'plan']);
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            '"Planned" is not possible with these values. Assign a technician first.',
            trim($crawler->filter('#intervention_record__crudit_status_error')->text()),
            'the error of the status, with the reason of the guard',
        );
        $intervention = $this->intervention($id);
        self::assertSame('to_plan', $intervention->getStatus());
        self::assertSame('INT-TP', $intervention->getReference(), 'nothing is saved');
    }

    public function testTheExpressionOfAGuardRefusesWithoutReason(): void
    {
        $id = $this->planned();
        $crawler = $this->client->request('GET', '/intervention-record/show/' . $id);
        $form = $crawler->filter('form[name="intervention_record"]')->form();
        $values = $form->getPhpValues();

        // "start": `guard:` needs a technician, an expression gives no words for the user
        $values['intervention_record']['technician'] = '';
        $data = $this->preview($id, $values);
        self::assertSame(['cancel'], array_column($data['transitions'], 'value'));
        self::assertSame(['start' => ''], $data['blocked']);

        $form->disableValidation();
        $form->setValues(['intervention_record[technician]' => '', 'intervention_record[_crudit_status]' => 'start']);
        $crawler = $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            '"In progress" is not possible with these values.',
            trim($crawler->filter('#intervention_record__crudit_status_error')->text()),
        );
        $intervention = $this->intervention($id);
        self::assertSame('planned', $intervention->getStatus());
        self::assertSame('Camille', $intervention->getTechnician());
    }

    public function testCancelledTheRecordIsReadAfterTheSave(): void
    {
        $id = $this->planned();
        $crawler = $this->client->request('GET', '/intervention-record/show/' . $id);
        $form = $crawler->filter('form[name="intervention_record"]')->form();
        $form->setValues(['intervention_record[_crudit_status]' => 'cancel']);
        $this->client->submit($form);

        self::assertResponseRedirects('/intervention-record/show/' . $id);
        $crawler = $this->client->followRedirect();
        self::assertSame('read', $crawler->filter('.crudit-show')->attr('data-crudit-record-mode'), 'locked: read, its status in the header');
        self::assertCount(0, $crawler->filter('form[name="intervention_record"]'));
        self::assertStringContainsString('Cancelled', $crawler->filter('.crudit-value--workflow')->text());
        self::assertSame('cancelled', $this->intervention($id)->getStatus());
    }

    public function testThePreviewGivesTheStatusesOfTheValuesTyped(): void
    {
        $id = $this->toPlan();
        $crawler = $this->client->request('GET', '/intervention-record/show/' . $id);
        $form = $crawler->filter('form[name="intervention_record"]')->form();
        $values = $form->getPhpValues();

        // A technician typed: "Planned" allowed; nothing is saved
        $values['intervention_record']['technician'] = 'Camille';
        $data = $this->preview($id, $values);
        self::assertSame('To plan', $data['current']);
        self::assertSame(['plan', 'cancel'], array_column($data['transitions'], 'value'));
        self::assertSame('Planned', $data['transitions'][0]['label']);
        self::assertArrayHasKey('data-danger', $data['transitions'][1]['attr']);
        // FlushAfterPreviewListener flushes at the end of the request: the element was loaded again before
        self::assertNull($this->intervention($id)->getTechnician(), 'the preview saves nothing, even with a flush after it');

        // Without technician: refused, with the reason of the guard
        $values['intervention_record']['technician'] = '';
        $data = $this->preview($id, $values);
        self::assertSame(['cancel'], array_column($data['transitions'], 'value'));
        self::assertSame(['plan' => 'Assign a technician first.'], $data['blocked']);

        // The token of the form is checked (a page expired)
        $values['intervention_record']['_token'] = 'expired';
        $this->client->request('POST', '/intervention-record/status-preview/' . $id, $values, [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseStatusCodeSame(400);
    }

    public function testThePreviewOfARecordLockedMeanwhileSaysIt(): void
    {
        $id = $this->planned();
        $crawler = $this->client->request('GET', '/intervention-record/show/' . $id);
        $values = $crawler->filter('form[name="intervention_record"]')->form()->getPhpValues();
        // A colleague cancels it
        $em = $this->em();
        $intervention = $em->find(Intervention::class, $id);
        self::assertNotNull($intervention);
        $intervention->setStatus('cancelled');
        $em->flush();

        $data = $this->preview($id, $values);
        self::assertTrue($data['locked']);
        self::assertSame('Done or cancelled intervention: it can no longer be edited.', $data['message'], 'why, as the record read says it');
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function preview(int $id, array $values): array
    {
        $this->client->request('POST', '/intervention-record/status-preview/' . $id, $values, [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
        /** @var array<string, mixed> $data */
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('ok', $data['status']);

        return $data;
    }

    public function testThePreviewOfARecordWithoutStatusIsNotFoundNotExpired(): void
    {
        $id = $this->idOf('Bob');
        $crawler = $this->client->request('GET', '/client-record/show/' . $id);
        $values = $crawler->filter('form[name="client"]')->form()->getPhpValues();

        $this->client->request('POST', '/client-record/status-preview/' . $id, $values, [], ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(404);
        /** @var array{status: string, message: string} $data */
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('This record has no status to preview.', $data['message'], 'not "the page has expired"');
    }

    /**
     * @return array<string, string> the value of each option, its text
     */
    private function options(Crawler $select): array
    {
        $options = [];
        $select->filter('option')->each(static function (Crawler $option) use (&$options): void {
            $options[(string) $option->attr('value')] = trim($option->text());
        });

        return $options;
    }

    /**
     * The token of a transition, read on the record read of the intervention (/intervention: the record that is a form
     * has its status in the form, without the menu): the same token, the workflow and the id.
     *
     * @return array{status: string, reload: bool, locked: bool, message: string, html: string}
     */
    private function transition(Crawler $crawler, int $id, string $transition, ?string $mode): array
    {
        $crawler = $this->client->request('GET', '/intervention/show/' . $id);
        $field = $crawler->filter('.crudit-value--workflow[data-2lenet--crudit-bundle--workflow-record-value="INTERVENTION-' . $id . '"]')->first();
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
        /** @var array{status: string, reload: bool, message: string, html: string} $data */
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

    // An intervention to plan, without technician: "plan" refused by its guard
    private function toPlan(): int
    {
        $intervention = (new Intervention())->setReference('INT-TP')->setStatus('to_plan');
        $em = $this->em();
        $em->persist($intervention);
        $em->flush();

        return (int) $intervention->getId();
    }

    private function intervention(int $id): Intervention
    {
        $em = $this->em();
        $em->clear();
        $intervention = $em->find(Intervention::class, $id);
        self::assertNotNull($intervention);

        return $intervention;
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
