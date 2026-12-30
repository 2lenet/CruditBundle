<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Client;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The routes of a CRUD that change data (crudit#699): in POST, with the token of the layout; the autocomplete is capped.
 */
class CsrfTest extends AppTestCase
{
    public function testADeletionInGetIsRefused(): void
    {
        $this->client->request('GET', '/client/delete/' . $this->idOf('Chloé'));

        self::assertResponseStatusCodeSame(405);
        self::assertNotNull($this->idOf('Chloé'));
    }

    public function testADeletionWithoutTokenGoesBackWithAMessage(): void
    {
        $id = $this->idOf('Chloé');
        $this->client->request('GET', '/client/');
        foreach ([[], ['_token' => 'wrong']] as $parameters) {
            $this->client->request('POST', '/client/delete/' . $id, $parameters);

            self::assertResponseRedirects();
            self::assertNotNull($this->idOf('Chloé'), 'nothing is deleted');
        }
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('The page has expired', $crawler->text());
    }

    public function testADeletionWithTheTokenOfTheLayout(): void
    {
        $id = $this->idOf('Chloé');
        $crawler = $this->client->request('GET', '/client/');
        $delete = $crawler->filter('main tr#list-client-' . $id . ' [data-confirm-link]');
        self::assertSame('POST', $delete->attr('data-confirm-method'));

        $this->client->request('POST', (string) $delete->attr('data-confirm-link'), ['_token' => $this->token($crawler)]);

        self::assertResponseRedirects('/client/');
        self::assertNull($this->idOf('Chloé'));
    }

    public function testAnElementThatCannotBeDeletedIsKept(): void
    {
        $id = $this->idOf('Alice');
        $token = $this->token($this->client->request('GET', '/client/'));
        $this->client->request('POST', '/client/delete/' . $id, ['_token' => $token]);

        self::assertResponseRedirects('/client/');
        self::assertNotNull($this->idOf('Alice'));
    }

    public function testTheAutocompleteIsCapped(): void
    {
        $this->client->request('GET', '/client/autocomplete', ['q' => '%', 'limit' => 100000]);

        self::assertResponseIsSuccessful();
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(100, $answer['next_offset']);
        self::assertSame([], $answer['items'], '% is searched as such');
    }

    private function token(\Symfony\Component\DomCrawler\Crawler $crawler): string
    {
        return (string) $crawler->filter('meta[name="crudit-csrf-token"]')->attr('content');
    }

    private function idOf(string $name): ?int
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Client::class)->findOneBy(['name' => $name])?->getId();
    }
}
