<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Client;
use App\Security\UserProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The behaviours of the form (lot 3.2.d): the sticky bar of the actions, "Save and create a new item", the summary of
 * the errors (with the focus, a link per error, no toast of error), the attributes of the controllers (unsaved
 * changes, the browser checking the HTML attributes).
 */
class FormBehaviorsTest extends AppTestCase
{
    public function testTheBarOfTheActionsIsUnderTheFormAndLinkedToIt(): void
    {
        $crawler = $this->client->request('GET', '/client/new');
        $form = $crawler->filter('main form.crudit-form__form');
        $id = (string) $form->attr('id');
        $bar = $crawler->filter('main .crudit-ui-form-actions');

        self::assertNotSame('', $id);
        self::assertCount(1, $bar);
        self::assertStringContainsString('crudit-ui-form-actions--sticky', (string) $bar->attr('class'));
        self::assertCount(0, $form->filter('.crudit-ui-form-actions'), 'the bar is outside the form');
        self::assertSame([$id, $id], [
            $bar->filter('button[type="submit"][name="crudit_save_and_new"]')->attr('form'),
            $bar->filter('button[type="submit"]:not([name])')->attr('form'),
        ]);
        self::assertSame('Cancel', trim($bar->filter('a.crudit-ui-form-actions__cancel')->text()));
        self::assertSame('/client/', $bar->filter('a.crudit-ui-form-actions__cancel')->attr('href'));
    }

    public function testTheFormHasTheAttributesOfItsBehaviours(): void
    {
        $form = $this->client->request('GET', '/client/new')->filter('main form.crudit-form__form');

        self::assertSame('novalidate', $form->attr('novalidate'));
        $controllers = explode(' ', (string) $form->attr('data-controller'));
        self::assertContains('2lenet--crudit-ui-bundle--form-guard', $controllers);
        self::assertContains('2lenet--crudit-ui-bundle--form-validate', $controllers);
        self::assertNull($form->attr('data-2lenet--crudit-ui-bundle--form-guard-dirty-value'), 'a new form has nothing to save yet');
        self::assertJson((string) $form->attr('data-2lenet--crudit-ui-bundle--form-validate-messages-value'));
        // The dialog of the guard, opened by the controller, is named after the form
        self::assertCount(1, $this->client->getCrawler()->filter('dialog#' . $form->attr('id') . '-leave'));
    }

    public function testWithoutClientValidationOnlyTheServerChecks(): void
    {
        // setClientValidation(false): `novalidate` stays (the browser must not check either), the guard stays, the
        // controller of the validation and its messages go
        $form = $this->client->request('GET', '/client/show/' . $this->idOf('Alice'))->filter('.crudit-show-tabs [role="tabpanel"][id$="-panel-notes"] form');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $form, 'the form of the tab of the notes');
        self::assertSame('novalidate', $form->attr('novalidate'));
        $controllers = explode(' ', (string) $form->attr('data-controller'));
        self::assertContains('2lenet--crudit-ui-bundle--form-guard', $controllers);
        self::assertNotContains('2lenet--crudit-ui-bundle--form-validate', $controllers);
        self::assertNull($form->attr('data-2lenet--crudit-ui-bundle--form-validate-messages-value'));
    }

    public function testSaveAndNewIsOfferedOnACreationNotOnAModification(): void
    {
        $this->client->request('GET', '/client/new');
        self::assertCount(1, $this->client->getCrawler()->filter('main .crudit-ui-form-actions [name="crudit_save_and_new"]'));

        $this->client->request('GET', '/client/edit/' . $this->idOf('Alice'));
        self::assertResponseIsSuccessful();
        self::assertCount(0, $this->client->getCrawler()->filter('main .crudit-ui-form-actions [name="crudit_save_and_new"]'));
        self::assertCount(1, $this->client->getCrawler()->filter('main .crudit-ui-form-actions button[type="submit"]'));
    }

    public function testSaveAndNewSavesThenOpensTheCreationForm(): void
    {
        $form = $this->client->request('GET', '/client/new')->filter('main form.crudit-form__form')->form();
        $form->setValues(['client[name]' => 'Dora', 'client[email]' => 'dora@example.org', 'client[description][en]' => 'Builds houses.']);
        $this->client->request('POST', $form->getUri(), $form->getPhpValues() + ['crudit_save_and_new' => '1']);

        self::assertResponseRedirects('/client/new');
        self::assertNotNull($this->findByName('Dora'), 'the record is saved');
    }

    public function testSaveAloneGoesBackToTheList(): void
    {
        $form = $this->client->request('GET', '/client/new')->filter('main form.crudit-form__form')->form();
        $form->setValues(['client[name]' => 'Dora', 'client[email]' => 'dora@example.org', 'client[description][en]' => 'Builds houses.']);
        $this->client->submit($form);

        self::assertResponseRedirects();
        self::assertStringNotContainsString('/client/new', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testAnInvalidFormIsSentBackWithItsSummaryAndNoToast(): void
    {
        $form = $this->client->request('GET', '/client/new')->filter('main form.crudit-form__form')->form();
        $form->setValues(['client[name]' => '', 'client[description][en]' => 'Builds houses.']);
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        $summary = $crawler->filter('main .crudit-ui-error-summary');
        self::assertCount(1, $summary);
        self::assertSame('alert', $summary->attr('role'));
        self::assertSame('-1', $summary->attr('tabindex'));
        self::assertSame('One error prevents saving', trim($summary->filter('h2')->text()));
        $link = $summary->filter('a.crudit-ui-error-summary__link');
        self::assertSame('#client_name', $link->attr('href'));
        self::assertSame('Name: Enter the name of the client.', trim($link->text()));
        self::assertCount(1, $crawler->filter('#client_name'), 'the field it links to exists');
        // The summary is read first: it comes before the sections of the form
        self::assertLessThan(
            strpos($crawler->filter('main')->html(), 'crudit-form-section'),
            strpos($crawler->filter('main')->html(), 'crudit-ui-error-summary'),
        );
        // No toast of error on top of it
        self::assertSame([], $crawler->filter('#crudit-ui-toasts > :not(template):not([aria-live])')->each(fn (Crawler $toast) => $toast->outerHtml()));
        // Sent back with its errors: the changes are not saved, and the errors are read again as they are corrected
        $sent = $crawler->filter('main form.crudit-form__form');
        self::assertSame('true', $sent->attr('data-2lenet--crudit-ui-bundle--form-guard-dirty-value'));
        self::assertSame('true', $sent->attr('data-2lenet--crudit-ui-bundle--form-validate-submitted-value'));
        self::assertSame('true', $crawler->filter('main .crudit-ui-form-actions')->attr('data-dirty'));
    }

    public function testTheTitleOfTheSummaryIsTranslatedLikeTheToastWas(): void
    {
        // A key of the project (the form to edit a client sets 'client.form.error'): its domain, not the bundle's
        $crawler = $this->client->request('GET', '/client/edit/' . $this->idOf('Alice'));
        $form = $crawler->filter('main form.crudit-form__form')->form();
        $form->setValues(['client[name]' => '']);
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('The client was not saved', trim($crawler->filter('main .crudit-ui-error-summary h3, main .crudit-ui-error-summary h2')->text()), 'the key of the project is shown as it is');

        // A key of Crudit ('crudit.' prefix, the notes tab sets 'crudit.message.error'): the domain of the bundle
        $crawler = $this->client->request('GET', '/client/show/' . $this->idOf('Alice'));
        $form = $crawler->filter('.crudit-show-tabs [role="tabpanel"] form')->form();
        $form->setValues(['client_notes[notes]' => str_repeat('a', 501)]);
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Error', trim($crawler->filter('.crudit-show-tabs .crudit-ui-error-summary h2, .crudit-show-tabs .crudit-ui-error-summary h3')->text()));
    }

    public function testSeveralErrorsEachHaveTheirLink(): void
    {
        $form = $this->client->request('GET', '/client/new')->filter('main form.crudit-form__form')->form();
        $form->setValues(['client[name]' => '', 'client[phone][number]' => 'abc']);
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        $links = $crawler->filter('main .crudit-ui-error-summary a.crudit-ui-error-summary__link');
        self::assertGreaterThanOrEqual(2, $links->count());
        self::assertStringContainsString('errors prevent saving', $crawler->filter('main .crudit-ui-error-summary h2')->text());
        foreach ($links as $link) {
            $target = ltrim((string) $link->getAttribute('href'), '#');
            self::assertCount(1, $crawler->filter('main [id="' . $target . '"]'), $target);
        }
    }

    public function testSaveAndNewOnAModificationNeedsTheRightToCreate(): void
    {
        // The edit page of /client-record offers it (ClientRecordCrudConfig), to whom may create: not bob (AllowAllVoter)
        $path = '/client-record/edit/' . $this->idOf('Alice');
        $button = 'main .crudit-ui-form-actions [name="crudit_save_and_new"]';

        $this->client->loginUser((new UserProvider())->loadUserByIdentifier('alice'));
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->client->getCrawler()->filter($button));

        $this->client->loginUser((new UserProvider())->loadUserByIdentifier('bob'));
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $this->client->getCrawler()->filter($button), 'bob may not create a client');
    }

    private function idOf(string $name): int
    {
        $client = $this->findByName($name);
        self::assertNotNull($client);

        return (int) $client->getId();
    }

    private function findByName(string $name): ?Client
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);

        return $em->getRepository(Client::class)->findOneBy(['name' => $name]);
    }
}
