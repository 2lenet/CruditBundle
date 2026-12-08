<?php

namespace phpunit\Unit\Twig;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

class MultisearchTemplateTest extends TestCase
{
    private const array URLS = [
        ['entity' => 'client', 'title' => 'Client', 'destUrl' => '/client/show/%20'],
        ['entity' => 'fournisseur', 'title' => 'Fournisseur', 'destUrl' => '/fournisseur/show/%20'],
        ['entity' => 'invoice', 'role' => 'ROLE_FACTURE_SHOW', 'title' => 'Facture', 'destUrl' => '/invoice/show/%20'],
    ];

    public function testOnlyGrantedEntitiesAreKept(): void
    {
        $urls = $this->renderUrls(['ROLE_FOURNISSEUR_SHOW', 'ROLE_FACTURE_SHOW']);

        self::assertSame(['fournisseur', 'invoice'], array_column($urls ?? [], 'entity'));
    }

    public function testIndexRoleIsNotEnough(): void
    {
        $urls = $this->renderUrls(['ROLE_CLIENT_INDEX', 'ROLE_CLIENT_SHOW']);

        self::assertSame(['client'], array_column($urls ?? [], 'entity'));
    }

    public function testRoleOptionReplacesTheDefaultRole(): void
    {
        self::assertNull($this->renderUrls(['ROLE_INVOICE_SHOW']));
    }

    public function testBarIsHiddenWithoutAnyGrantedEntity(): void
    {
        self::assertNull($this->renderUrls(['ROLE_CLIENT_INDEX']));
    }

    /**
     * @param string[] $roles
     *
     * @return list<array<string, string>>|null the urls given to the JS, null when the bar is not rendered
     */
    private function renderUrls(array $roles): ?array
    {
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__ . '/../../../../src/Resources/views', 'LleCrudit');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addFunction(new TwigFunction('is_granted', fn(string $role) => in_array($role, $roles, true)));
        $twig->addFilter(new TwigFilter('trans', fn(string $id, ?string $domain = null) => $id));

        $html = $twig->render('@LleCrudit/layout/sb_admin/elements/_multisearch.html.twig', ['urls' => self::URLS]);

        if (preg_match('/data-url="([^"]*)"/', $html, $matches) !== 1) {
            self::assertSame('', trim($html));

            return null;
        }

        $urls = json_decode(html_entity_decode($matches[1]), true);
        // a list, not an object: the JS maps over it
        self::assertTrue(array_is_list($urls));

        return $urls;
    }
}
