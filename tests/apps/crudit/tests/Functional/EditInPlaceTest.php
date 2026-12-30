<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Client;
use App\Entity\Intervention;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Lot 3.4.b: the edition in place of a value (Field::setEditable(), controller inline-edit): the cell holds the value and
 * a button, the data of the editor are attributes (raw value, bounds), choice and entity bring their list with search in
 * a template, a boolean is a switch; `setEditableIf()` and `editRole` take the button away; the address editdata answers
 * the field rendered again (the format of the page), the message and the other cells to update, and refuses what the
 * validator or the role refuses.
 */
class EditInPlaceTest extends AppTestCase
{
    private const CONTROLLER = '2lenet--crudit-bundle--inline-edit';

    public function testTheTemplateOfTheEditorIsInTheLayout(): void
    {
        $crawler = $this->client->request('GET', '/client/');
        self::assertResponseIsSuccessful();

        $template = $crawler->filter('template#crudit-eip-template');
        self::assertCount(1, $template);
        $html = $template->html();
        self::assertStringContainsString('data-required="This value is required."', $html);
        self::assertStringContainsString('Save', $html);
        self::assertStringContainsString('Saving', $html);
        self::assertStringContainsString('Cancel', $html);
    }

    public function testATextHasItsButtonAndItsData(): void
    {
        $this->interventions();
        $crawler = $this->client->request('GET', '/intervention/');

        $cell = $this->cell($crawler, 'technician', 'INT-1');
        self::assertSame(self::CONTROLLER, $cell->attr('data-controller'));
        self::assertSame('/intervention/editdata/' . $this->idOf('INT-1'), $cell->attr($this->value('url')));
        self::assertSame(['technician', 'text', '"Camille"', 'INT-1'], [
            $cell->attr($this->value('field')),
            $cell->attr($this->value('type')),
            $cell->attr($this->value('raw')),
            $cell->attr($this->value('entity')),
        ]);
        // The name of the button: what it edits and for which element
        $trigger = $cell->filter('button.crudit-eip__trigger');
        self::assertCount(1, $trigger);
        self::assertStringContainsString('Edit Technician (INT-1)', $trigger->text());
        self::assertSame('false', $trigger->attr('aria-expanded'));
        self::assertSame('button', $trigger->attr('type'));
        self::assertSame(self::CONTROLLER . '#toggle', $trigger->attr('data-action'));
        // No form, no id in the cell: the editor is built when it is opened
        self::assertCount(0, $cell->filter('form, input, select, textarea, template, [id]'));
    }

    public function testASwitchSavesOnAChange(): void
    {
        $this->interventions();
        $crawler = $this->client->request('GET', '/intervention/show/' . $this->idOf('INT-1'));

        $cell = $this->cell($crawler, 'urgent', 'INT-1');
        self::assertSame(['switch', 'true'], [$cell->attr($this->value('type')), $cell->attr($this->value('raw'))]);
        $input = $cell->filter('input[role="switch"]');
        self::assertCount(1, $input);
        self::assertNotNull($input->attr('checked'));
        self::assertStringContainsString('Urgent (INT-1)', $input->attr('aria-label'));
        self::assertSame('change->' . self::CONTROLLER . '#toggleSwitch', $input->attr('data-action'));
        self::assertNotEmpty($cell->attr('data-failed'));
        // A switch is the control itself: no pencil
        self::assertCount(0, $cell->filter('button'));
    }

    public function testAChoiceAsksItsListWithSearchToTheServer(): void
    {
        $this->interventions();
        $id = $this->idOf('INT-1');
        $crawler = $this->client->request('GET', '/intervention/show/' . $id);

        $cell = $this->cell($crawler, 'category', 'INT-1');
        self::assertSame(['choice', '"repair"'], [$cell->attr($this->value('type')), $cell->attr($this->value('raw'))]);
        // Nothing of the list in the cell
        self::assertCount(0, $cell->filter('select, input, template'));

        $this->client->request('GET', '/intervention/editdata/' . $id . '?control=choice&field=category', [], [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
        $json = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame('ok', $json['status']);
        $control = new Crawler('<div>' . $json['html'] . '</div>');
        self::assertCount(1, $control->filter('input[role="combobox"]'));
        // The choices of the field, in the language, the current one selected
        self::assertSame(['', 'Repair', 'Maintenance', 'Audit'], $control->filter('select option')->each(static fn (Crawler $o): string => $o->text()));
        self::assertSame('repair', $control->filter('select option[selected]')->attr('value'));
        self::assertSame('crudit-eip-control', $control->filter('input[role="combobox"]')->attr('id'));
        self::assertSame('category', $control->filter('select')->attr('name'));
    }

    public function testAnEntityAsksItsListToTheAutocompleteOfItsCrud(): void
    {
        $this->interventions();
        $id = $this->idOf('INT-1');
        $this->client->request('GET', '/intervention/editdata/' . $id . '?control=entity&field=client', [], [], ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        $json = json_decode($this->client->getResponse()->getContent(), true);
        $control = new Crawler('<div>' . $json['html'] . '</div>');
        $combobox = $control->filter('[data-controller="2lenet--crudit-ui-bundle--combobox"]');
        self::assertSame('/client/autocomplete', $combobox->attr('data-2lenet--crudit-ui-bundle--combobox-url-value'));
        // The current one, its text and its id
        self::assertSame('Alice', $control->filter('.crudit-ui-combobox__token-label')->text());
        self::assertSame((string) $this->clientId('Alice'), $control->filter('input[type="hidden"]')->attr('value'));
    }

    public function testTheControlIsRefusedWhenTheElementIsNotEditable(): void
    {
        $this->interventions();
        $this->client->request('GET', '/intervention/editdata/' . $this->idOf('INT-2') . '?control=choice&field=category', [], [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseStatusCodeSame(403);

        // A control that does not exist
        $this->client->request('GET', '/intervention/editdata/' . $this->idOf('INT-1') . '?control=password&field=category', [], [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseStatusCodeSame(400);
    }

    public function testAnAmountAndADateHaveTheirRawValueAndBounds(): void
    {
        $this->interventions();
        $crawler = $this->client->request('GET', '/intervention/show/' . $this->idOf('INT-1'));
        self::assertResponseIsSuccessful();

        $amount = $this->cell($crawler, 'amount', 'INT-1');
        self::assertSame(['number', '"120.00"', '0.01'], [$amount->attr($this->value('type')), $amount->attr($this->value('raw')), $amount->attr($this->value('step'))]);

        $date = $this->cell($crawler, 'plannedOn', 'INT-1');
        self::assertSame(['date', '"2026-12-24"'], [$date->attr($this->value('type')), $date->attr($this->value('raw'))]);
        // The value shown is the formatted one, the editor holds the raw one
        self::assertStringContainsString('12/24/2026', $date->text());

        self::assertSame('textarea', $this->cell($crawler, 'description', 'INT-1')->attr($this->value('type')));
    }

    public function testEditableIfTakesTheButtonAway(): void
    {
        $this->interventions();
        $crawler = $this->client->request('GET', '/intervention/');

        // (a table renders a value twice: its line and its card)
        self::assertGreaterThan(0, $this->rowCells($crawler, 'INT-1', 'technician')->count());
        // INT-2 is done
        self::assertCount(0, $this->rowCells($crawler, 'INT-2', 'technician'));
        $done = $this->client->request('GET', '/intervention/show/' . $this->idOf('INT-2'));
        self::assertCount(0, $done->filter('[data-controller="' . self::CONTROLLER . '"]'));
        self::assertStringContainsString('80', $done->text());
    }

    public function testTheAnswerHoldsTheFieldRenderedAgain(): void
    {
        $this->interventions();
        $id = $this->idOf('INT-1');
        $this->post($id, json_encode(['technician' => 'Dominique']));

        self::assertResponseIsSuccessful();
        $json = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame('ok', $json['status']);
        self::assertSame('INT-1: Technician saved.', $json['message']);
        // The same cell as the page shows: the root, the value, the button
        $field = new Crawler('<div>' . $json['html'] . '</div>');
        self::assertSame(self::CONTROLLER, $field->filter('.crudit-value')->attr('data-controller'));
        self::assertStringContainsString('Dominique', $field->filter('.crudit-value')->text());
        self::assertSame('"Dominique"', $field->filter('.crudit-value')->attr($this->value('raw')));
        $this->em()->clear();
        self::assertSame('Dominique', $this->em()->find(Intervention::class, $id)->getTechnician());
    }

    public function testTheSwitchAndTheChoiceAreSavedAndFormatted(): void
    {
        $this->interventions();
        $id = $this->idOf('INT-1');
        $this->post($id, json_encode(['urgent' => false]));
        self::assertResponseIsSuccessful();
        $json = json_decode($this->client->getResponse()->getContent(), true);
        self::assertNull((new Crawler('<div>' . $json['html'] . '</div>'))->filter('input[role="switch"]')->attr('checked'));
        $this->em()->clear();
        self::assertFalse($this->em()->find(Intervention::class, $id)->isUrgent());

        $this->post($id, json_encode(['category' => 'audit']));
        $json = json_decode($this->client->getResponse()->getContent(), true);
        // The label of the choice, not its raw value
        self::assertStringContainsString('Audit', (new Crawler('<div>' . $json['html'] . '</div>'))->filter('.crudit-value')->text());
        self::assertStringNotContainsString('>audit<', $json['html']);
    }

    public function testAnEntityIsSavedByItsId(): void
    {
        $this->interventions();
        $id = $this->idOf('INT-1');
        $this->post($id, json_encode(['client' => (string) $this->clientId('Bob')]));

        self::assertResponseIsSuccessful();
        $json = json_decode($this->client->getResponse()->getContent(), true);
        self::assertStringContainsString('Bob', (new Crawler('<div>' . $json['html'] . '</div>'))->filter('.crudit-value')->text());
        $this->em()->clear();
        self::assertSame('Bob', $this->em()->find(Intervention::class, $id)->getClient()->getName());

        // Empty: no element
        $this->post($id, json_encode(['client' => '']));
        self::assertResponseIsSuccessful();
        $this->em()->clear();
        self::assertNull($this->em()->find(Intervention::class, $id)->getClient());
    }

    public function testAnErrorKeepsTheValue(): void
    {
        $this->interventions();
        $id = $this->idOf('INT-1');
        // The validator of the entity (Intervention::$technician: 30 characters at most)
        $this->post($id, json_encode(['technician' => str_repeat('x', 31)]));

        self::assertResponseStatusCodeSame(400);
        $json = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame('ko', $json['status']);
        self::assertStringContainsString('30', $json['message']);
        self::assertArrayNotHasKey('html', $json);
        $this->em()->clear();
        self::assertSame('Camille', $this->em()->find(Intervention::class, $id)->getTechnician());
    }

    public function testAnUnknownElementIsRefused(): void
    {
        $this->interventions();
        $this->post(999999, json_encode(['technician' => 'X']), 'INT-1');

        self::assertResponseStatusCodeSame(400);
        self::assertSame('ko', json_decode($this->client->getResponse()->getContent(), true)['status']);
    }

    public function testAFieldThatIsLockedOrNotDeclaredIsRefused(): void
    {
        $this->interventions();
        $done = $this->idOf('INT-2');
        $open = $this->idOf('INT-1');

        // setEditableIf(): INT-2 is done, its category is locked
        $this->post($done, json_encode(['category' => 'audit']), 'INT-1');
        self::assertResponseStatusCodeSame(403);
        // a property that no field declares editable, and one that does not exist
        $this->post($open, json_encode(['status' => 'done']), 'INT-1');
        self::assertResponseStatusCodeSame(403);
        $this->post($open, json_encode(['nothing' => 'x']), 'INT-1');
        self::assertResponseStatusCodeSame(403);
        // the choices of an editor are not given for them either
        $this->client->request('GET', '/intervention/editdata/' . $open . '?control=entity&field=status', [], [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseStatusCodeSame(403);
        $this->em()->clear();
        self::assertSame('repair', $this->em()->find(Intervention::class, $open)->getCategory());
        self::assertSame('to_plan', $this->em()->find(Intervention::class, $open)->getStatus());
    }

    public function testOneFieldAtATimeAndAnObject(): void
    {
        $this->interventions();
        $id = $this->idOf('INT-1');

        foreach (['5', 'null', '{bad', '[]', json_encode(['technician' => 'A', 'category' => 'audit'])] as $data) {
            $this->post($id, $data, 'INT-1');
            self::assertResponseStatusCodeSame(400, 'data: ' . $data);
        }
        $this->em()->clear();
        self::assertSame('Camille', $this->em()->find(Intervention::class, $id)->getTechnician());
        self::assertSame('repair', $this->em()->find(Intervention::class, $id)->getCategory());
    }

    public function testAFieldOfASublistIsSavedWithItsSignedScope(): void
    {
        $this->interventions();
        $em = $this->em();
        $bob = $em->getRepository(Client::class)->findOneBy(['name' => 'Bob']);
        $alice = $em->getRepository(Client::class)->findOneBy(['name' => 'Alice']);
        $em->persist($alice->setReferrer($bob));
        $em->flush();

        // The email is editable in the sublist "referred" of the Client CRUD, not in its list or its record: the
        // cell signs it
        $crawler = $this->client->request('GET', '/client/show/' . $bob->getId() . '?tab=referred');
        $cell = $crawler->filter('[data-controller="' . self::CONTROLLER . '"][' . $this->value('field') . '="email"]')->first();
        self::assertCount(1, $cell);
        $url = $cell->attr($this->value('url'));
        self::assertSame('/client/editdata/' . $alice->getId(), $url);
        $token = $cell->attr($this->value('token'));
        $scope = $cell->attr($this->value('scope'));
        $post = fn (array $data, string $scope) => $this->client->request('POST', $url, ['data' => json_encode($data), '_token' => $token, '_scope' => $scope], [], ['HTTP_ACCEPT' => 'application/json']);

        // a scope of another field, a forged one, none: nothing is saved
        $post(['name' => 'Intruder'], $scope);
        self::assertResponseStatusCodeSame(403);
        $post(['email' => 'forged@example.org'], $scope . 'x');
        self::assertResponseStatusCodeSame(403);
        $post(['email' => 'forged@example.org'], '');
        self::assertResponseStatusCodeSame(403);

        // the same scope, sent for another element of the sublist or to another CRUD: refused
        $em = $this->em();
        $em->persist((new Client())->setName('Dan')->setEmail('dan@example.org')->setActive(false)->setReferrer($em->find(Client::class, $bob->getId())));
        $em->flush();
        $dan = $em->getRepository(Client::class)->findOneBy(['name' => 'Dan']);
        foreach (['/client/editdata/' . $dan->getId(), '/intervention/editdata/' . $this->idOf('INT-1')] as $other) {
            $this->client->request('POST', $other, ['data' => json_encode(['email' => 'moved@example.org']), '_token' => $token, '_scope' => $scope], [], ['HTTP_ACCEPT' => 'application/json']);
            self::assertResponseStatusCodeSame(403, $other);
        }
        $em->clear();
        self::assertSame('dan@example.org', $em->find(Client::class, $dan->getId())->getEmail());

        $post(['email' => 'new@example.org'], $scope);
        self::assertResponseIsSuccessful();
        self::assertSame('ok', json_decode($this->client->getResponse()->getContent(), true)['status']);
        $em->clear();
        self::assertSame('new@example.org', $em->find(Client::class, $alice->getId())->getEmail());
        self::assertSame('Alice', $em->find(Client::class, $alice->getId())->getName());
    }

    public function testAFieldOfASublistLockedSinceThePageWasShownIsRefused(): void
    {
        $this->interventions();
        $id = $this->idOf('INT-1');
        $alice = $this->clientId('Alice');

        // The reference is editable in the sublist of the client only, not in the CRUD of the interventions
        $crawler = $this->client->request('GET', '/client/show/' . $alice . '?tab=planning');
        $cell = $this->cell($crawler, 'reference', 'INT-1');
        $token = $cell->attr($this->value('token'));
        $post = fn (string $value, string $scope) => $this->client->request('POST', '/intervention/editdata/' . $id, ['data' => json_encode(['reference' => $value]), '_token' => $token, '_scope' => $scope], [], ['HTTP_ACCEPT' => 'application/json']);

        $post('INT-1b', $cell->attr($this->value('scope')));
        self::assertResponseIsSuccessful();
        // the cell rendered again can be edited again
        $html = json_decode($this->client->getResponse()->getContent(), true)['html'];
        $scope = (new Crawler('<div>' . $html . '</div>'))->filter('.crudit-value')->attr($this->value('scope'));
        $post('INT-1c', $scope);
        self::assertResponseIsSuccessful();

        // finished meanwhile (setEditableIf()): the page still open does not write it
        $em = $this->em();
        $em->clear();
        $em->find(Intervention::class, $id)->setStatus('done');
        $em->flush();
        $post('INT-1d', $scope);
        self::assertResponseStatusCodeSame(403);
        $em = $this->em();
        $em->clear();
        self::assertSame('INT-1c', $em->find(Intervention::class, $id)->getReference());
    }

    public function testTheTokenIsInTheDataOfTheCell(): void
    {
        $this->interventions();
        $crawler = $this->client->request('GET', '/intervention/');

        self::assertNotSame('', $this->cell($crawler, 'technician', 'INT-1')->attr($this->value('token')));
    }

    public function testWithoutAValidTokenNothingIsSaved(): void
    {
        $this->interventions();
        $id = $this->idOf('INT-1');
        $data = json_encode(['technician' => 'Intrus']);

        foreach ([null, 'forged'] as $token) {
            $this->client->request('POST', '/intervention/editdata/' . $id, ['data' => $data] + ($token === null ? [] : ['_token' => $token]), [], ['HTTP_ACCEPT' => 'application/json']);
            self::assertResponseStatusCodeSame(403);
            $json = json_decode($this->client->getResponse()->getContent(), true);
            self::assertSame('ko', $json['status']);
            self::assertNotSame('', $json['message']);
        }
        $this->em()->clear();
        self::assertNotSame('Intrus', $this->em()->find(Intervention::class, $id)->getTechnician());
    }

    /** Posts a change with the token that the cell of the list gives for this element. */
    private function post(int $id, string $data, ?string $tokenOf = null): void
    {
        $crawler = $this->client->request('GET', '/intervention/');
        $reference = $tokenOf ?? $this->em()->find(Intervention::class, $id)->getReference();
        $token = $this->cell($crawler, 'technician', $reference)->attr($this->value('token'));
        $this->client->request('POST', '/intervention/editdata/' . $id, ['data' => $data, '_token' => $token], [], ['HTTP_ACCEPT' => 'application/json']);
    }

    private function interventions(): void
    {
        $em = $this->em();
        $alice = $em->getRepository(Client::class)->findOneBy(['name' => 'Alice']);
        $em->persist((new Intervention())->setReference('INT-1')->setTechnician('Camille')->setStatus('to_plan')->setAmount('120.00')->setDescription('Replace the filter')->setPlannedOn(new \DateTime('2026-12-24'))->setUrgent(true)->setCategory('repair')->setClient($alice));
        $em->persist((new Intervention())->setReference('INT-2')->setTechnician('Camille')->setStatus('done')->setAmount('80.00')->setPlannedOn(new \DateTime('2026-12-01')));
        $em->flush();
    }

    private function em(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);

        return $em;
    }

    private function value(string $name): string
    {
        return 'data-' . self::CONTROLLER . '-' . $name . '-value';
    }

    private function idOf(string $reference): int
    {
        return (int) $this->em()->getRepository(Intervention::class)->findOneBy(['reference' => $reference])->getId();
    }

    private function clientId(string $name): int
    {
        return (int) $this->em()->getRepository(Client::class)->findOneBy(['name' => $name])->getId();
    }

    /** The editable value of a field of an intervention (the first one: a table renders it twice, its line and its card) */
    private function cell(Crawler $crawler, string $field, string $reference): Crawler
    {
        return $this->rowCells($crawler, $reference, $field)->first();
    }

    private function rowCells(Crawler $crawler, string $reference, string $field): Crawler
    {
        $url = '/intervention/editdata/' . $this->idOf($reference);

        return $crawler->filter('[data-controller="' . self::CONTROLLER . '"][' . $this->value('url') . '^="' . $url . '"][' . $this->value('field') . '="' . $field . '"]');
    }
}
