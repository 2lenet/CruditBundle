<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Client;
use App\Entity\Label;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The tags of a record (TagBrick, lot 3.3.e): toggle buttons (Tag of CruditUiBundle, aria-pressed) grouped by the
 * datasource, the controller `tags` with the token TagConfig::TOKEN_ID; without the role, the tags of the record only,
 * as badges. The route of the test application (ClientController::label()) is the one of doc/brick/tags.md.
 */
class TagsTest extends AppTestCase
{
    private const CONTROLLER = '2lenet--crudit-bundle--tags';

    public function testTheTagsAreToggleButtonsGroupedByTheDatasource(): void
    {
        $id = $this->idOf('Alice');
        $tags = $this->bricks($id)->first();

        self::assertSame(self::CONTROLLER, $tags->attr('data-controller'));
        self::assertNotSame('', (string) $tags->attr('data-' . self::CONTROLLER . '-token-value'));
        self::assertSame('Tag "%label%" added.', $tags->attr('data-' . self::CONTROLLER . '-added-value'));

        // The tags without a group come where the first of them is: after the 2 groups of the datasource
        $groups = $tags->filter('.crudit-tags__group');
        self::assertCount(3, $groups);
        self::assertSame(['Equipment', 'Site'], $groups->filter('.crudit-tags__label')->each(static fn (Crawler $label): string => $label->text()));
        // A group with a label is named by it; the group without a label is not a group
        $first = $groups->eq(0);
        self::assertSame('group', $first->attr('role'));
        self::assertSame($first->filter('.crudit-tags__label')->attr('id'), $first->attr('aria-labelledby'));
        self::assertNull($groups->eq(2)->attr('role'));

        $buttons = $tags->filter('button.crudit-ui-tag');
        self::assertSame(['Lift', 'Scaffold', 'Asbestos area', 'Night work', 'Expired session', 'Key holder'], $buttons->each(static fn (Crawler $button): string => trim($button->text())));
        self::assertSame(['true', 'false', 'false', 'false', 'false', 'true'], $buttons->each(static fn (Crawler $button): string => (string) $button->attr('aria-pressed')));
        self::assertSame('button', $buttons->first()->attr('type'));
        self::assertSame(self::CONTROLLER . '#toggle', $buttons->first()->attr('data-action'));
        self::assertSame(
            '/client/' . $id . '/label/' . $this->labels['Lift']->getId(),
            $buttons->first()->attr('data-' . self::CONTROLLER . '-url-param'),
        );
        self::assertSame('Lift', $buttons->first()->attr('data-' . self::CONTROLLER . '-label-param'));
        // The live region of the announcements, and the icons the controller puts in a tag
        self::assertCount(1, $tags->filter('[aria-live="polite"][data-' . self::CONTROLLER . '-target="status"]'));
        self::assertCount(3, $tags->filter('template[data-' . self::CONTROLLER . '-target$="Icon"]'));
        // No Bootstrap, no checkbox of 1.x
        self::assertCount(0, $tags->filter('input[type="checkbox"], .badge, .crudit-tag-input'));
    }

    public function testWithoutTheRoleOnlyTheTagsOfTheRecordAreShown(): void
    {
        $readOnly = $this->bricks($this->idOf('Alice'))->eq(1);

        self::assertSame('Read only', $readOnly->filter('h3.crudit-tags__title')->text());
        self::assertNull($readOnly->attr('data-controller'));
        self::assertCount(0, $readOnly->filter('button, [aria-live]'));
        // Lift (Equipment) and Key holder (no group): the group Site, without a tag of the client, is not shown
        self::assertSame(['Equipment'], $readOnly->filter('.crudit-tags__label')->each(static fn (Crawler $label): string => $label->text()));
        self::assertSame(['Lift', 'Key holder'], $readOnly->filter('.crudit-ui-badge')->each(static fn (Crawler $badge): string => trim($badge->text())));

        // A client without a tag: "No tag."
        $none = $this->bricks($this->idOf('Bob'))->eq(1);
        self::assertSame('No tag.', $none->filter('.crudit-tags__none')->text());
        self::assertCount(0, $none->filter('.crudit-tags__group'));
    }

    public function testTheRouteSavesTheStateWanted(): void
    {
        $id = $this->idOf('Bob');
        $token = (string) $this->bricks($id)->first()->attr('data-' . self::CONTROLLER . '-token-value');
        $url = '/client/' . $id . '/label/' . $this->labels['Scaffold']->getId();

        // active=1 twice: still linked (the route does not switch it)
        foreach ([1, 1] as $active) {
            $this->client->request('POST', $url, ['_token' => $token, 'active' => $active]);
            self::assertResponseIsSuccessful();
        }
        self::assertSame(['Scaffold'], $this->labelsOf('Bob'));
        self::assertSame('Labels 1', $this->labelsTab($id));
        self::assertSame(['Scaffold'], $this->bricks($id)->eq(1)->filter('.crudit-ui-badge')->each(static fn (Crawler $badge): string => trim($badge->text())));

        $this->client->request('POST', $url, ['_token' => $token, 'active' => 0]);
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->labelsOf('Bob'));

        // The label "Expired session": a redirect (the JavaScript takes it as a failure), nothing saved
        $this->client->request('POST', '/client/' . $id . '/label/' . $this->labels[Label::EXPIRED]->getId(), ['_token' => $token, 'active' => 1]);
        self::assertResponseRedirects('/');
        self::assertSame([], $this->labelsOf('Bob'));
    }

    public function testTheRouteRefusesWithoutTheTokenInGetOrForTheFailingTag(): void
    {
        $id = $this->idOf('Bob');
        $url = '/client/' . $id . '/label/' . $this->labels['Lift']->getId();

        foreach ([[], ['_token' => 'forged']] as $data) {
            $this->client->request('POST', $url, $data + ['active' => 1]);
            self::assertResponseStatusCodeSame(403);
        }
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(405);

        $token = (string) $this->bricks($id)->first()->attr('data-' . self::CONTROLLER . '-token-value');
        $this->client->request('POST', '/client/' . $id . '/label/' . $this->labels[Label::FAILING]->getId(), ['_token' => $token, 'active' => 1]);
        self::assertResponseStatusCodeSame(500);
        self::assertSame(['message' => 'The server refused it.'], json_decode((string) $this->client->getResponse()->getContent(), true));
        self::assertSame([], $this->labelsOf('Bob'));
    }

    /** The 2 bricks of tags of the tab "Labels": the one that changes them, then the one without the role. */
    private function bricks(int $id): Crawler
    {
        $crawler = $this->client->request('GET', '/client/show/' . $id . '?tab=labels');
        self::assertResponseIsSuccessful();
        $bricks = $crawler->filter('.crudit-show-tabs [role="tabpanel"][id$="-panel-labels"] .crudit-tags');
        self::assertCount(2, $bricks);

        return $bricks;
    }

    private function labelsTab(int $id): string
    {
        $crawler = $this->client->request('GET', '/client/show/' . $id);

        return trim($crawler->filter('.crudit-show-tabs [role="tab"][id$="-tab-labels"]')->text());
    }

    /** @return list<string> */
    private function labelsOf(string $name): array
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $client = $em->getRepository(Client::class)->findOneBy(['name' => $name]);
        self::assertNotNull($client);

        return array_values(array_map(static fn (Label $label): string => $label->getName(), $client->getLabels()->toArray()));
    }

    private function idOf(string $name): int
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client = $em->getRepository(Client::class)->findOneBy(['name' => $name]);
        self::assertNotNull($client);

        return (int) $client->getId();
    }
}
