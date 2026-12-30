<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Client;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;

/**
 * canEdit() of an element (crudit#699): one rule for the button "Edit", the page /edit/{id}, the edition in place, the form
 * of a tab and the record that is its own form. Nothing is saved, the reason is said.
 */
class LockedRecordTest extends AppTestCase
{
    private const REASON = 'Blocked client: it can no longer be edited.';

    public function testTheButtonIsDisabledWithTheReason(): void
    {
        $id = $this->locked();
        $crawler = $this->client->request('GET', '/client/show/' . $id);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString(self::REASON, $crawler->filter('.crudit-page-actions')->text());
        self::assertCount(0, $crawler->filter('.crudit-page-actions a[href*="/client/edit/' . $id . '"]'));
    }

    public function testThePageOfTheEditionGoesBackToTheRecord(): void
    {
        $id = $this->locked();
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, '/client/edit/' . $id);

            self::assertResponseRedirects('/client/show/' . $id);
            self::assertStringContainsString(self::REASON, $this->client->followRedirect()->text());
        }
    }

    public function testTheEditionInPlaceIsNeitherShownNorSaved(): void
    {
        $id = $this->locked();
        // The sublist of the clients referred by Bob: Alice, and the locked one
        $bob = $this->em()->getRepository(Client::class)->findOneBy(['name' => 'Bob'])?->getId();
        $crawler = $this->client->request('GET', '/client/show/' . $bob . '?tab=referred');
        $cells = $crawler->filter('tr[id^="sublist-client-"] .crudit-eip');
        self::assertGreaterThan(0, $cells->count(), 'the other clients are edited in place');
        self::assertCount(1, $crawler->filter('#sublist-client-' . $id));
        self::assertCount(0, $crawler->filter('#sublist-client-' . $id . ' .crudit-eip'));

        $cell = $cells->first();
        $token = $cell->attr('data-2lenet--crudit-bundle--inline-edit-token-value');
        self::assertNotNull($token);
        $this->client->request('POST', '/client/editdata/' . $id, ['data' => '{"email":"moved@example.org"}', '_token' => $token], [], ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['status' => 'ko', 'message' => self::REASON], json_decode((string) $this->client->getResponse()->getContent(), true));
        self::assertSame('locked@example.org', $this->em()->find(Client::class, $id)?->getEmail());
    }

    public function testTheListOfAnEditorIsRefused(): void
    {
        $id = $this->locked();
        $this->client->request('GET', '/client/editdata/' . $id . '?control=choice&field=email');

        self::assertResponseStatusCodeSame(403);
        self::assertSame(self::REASON, json_decode((string) $this->client->getResponse()->getContent(), true)['message']);
    }

    public function testTheFormOfATabIsDisabledAndNotSaved(): void
    {
        $id = $this->locked();
        $crawler = $this->client->request('GET', '/client/show/' . $id . '?tab=notes');
        $form = $this->notes($crawler);

        self::assertStringContainsString(self::REASON, trim($form->filter('.crudit-form__locked')->text()));
        self::assertNotNull($form->filter('textarea')->attr('disabled'));
        self::assertCount(0, $form->filter('button[type=submit]'));

        // Sent all the same (a page opened before the lock)
        $name = (string) $form->filter('textarea')->attr('name');
        $prefix = strstr($name, '[', true);
        $this->client->request('POST', '/client/show/' . $id . '?tab=notes', [$prefix => ['notes' => 'by hand']]);
        self::assertResponseStatusCodeSame(409);
        self::assertNull($this->em()->find(Client::class, $id)?->getNotes());
    }

    public function testTheRecordThatIsItsOwnFormIsRead(): void
    {
        $crawler = $this->client->request('GET', '/client-record/show/' . $this->locked());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString(self::REASON, trim($crawler->filter('.crudit-show__read-only')->text()));
    }

    private function notes(Crawler $crawler): Crawler
    {
        return $crawler->filter('.crudit-form')->reduce(static fn (Crawler $form): bool => $form->filter('textarea[name$="[notes]"]')->count() > 0)->first();
    }

    private function locked(): int
    {
        $client = (new Client())->setName(Client::LOCKED)->setEmail('locked@example.org')->setActive(true);
        $em = $this->em();
        $client->setReferrer($em->getRepository(Client::class)->findOneBy(['name' => 'Bob']));
        $em->persist($client);
        $em->flush();

        return (int) $client->getId();
    }

    private function em(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em;
    }
}
