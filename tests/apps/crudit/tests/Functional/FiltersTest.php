<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Client;
use Lle\CruditBundle\Filter\FilterType\EntityFilterType;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

/**
 * The filters of a list (lot 3.1.e): the Filter:Bar of CruditUiBundle fed by the FilterBrick, a GET form whose state is
 * kept in the session (the clients: ClientFilterset, one filter of each type).
 */
class FiltersTest extends AppTestCase
{
    /** The names of the rows of the list, in the page. */
    private function names(Crawler $crawler): array
    {
        return $crawler->filter('main tbody tr.crudit-ui-table__row')->each(static function (Crawler $row): string {
            foreach (['Alice', 'Bob', 'Chloé'] as $name) {
                if (str_contains($row->text(), $name)) {
                    return $name;
                }
            }

            return $row->text();
        });
    }

    private function rows(string $query = ''): Crawler
    {
        return $this->client->request('GET', '/client/' . $query);
    }

    public function testTheBarIsThePanelAndTheMainFilters(): void
    {
        $crawler = $this->rows();

        self::assertResponseIsSuccessful();
        $form = $crawler->filter('main form.crudit-ui-filter-bar');
        self::assertCount(1, $form);
        self::assertSame('search', $form->attr('role'));
        self::assertSame('get', $form->attr('method'));
        self::assertCount(2, $form->filter('.crudit-ui-filter-bar__quick'), 'the name and the status are the main filters');
        self::assertCount(1, $form->filter('.crudit-ui-filter-bar__quick [name="filter_client_name_value"]'));
        self::assertCount(3, $form->filter('.crudit-ui-filter-bar__quick select[name="filter_client_status_value[]"][multiple] option'), 'a list with search');
        $panel = $form->filter('dialog.crudit-ui-filter-panel');
        foreach (['active_value', 'amount_value', 'progress_value', 'progress_to', 'createdAt_value', 'createdAt_to', 'referrer_value[]', 'email_value'] as $field) {
            self::assertGreaterThan(0, count($panel->filter(sprintf('[name="filter_client_%s"]', $field))), $field);
        }
        self::assertCount(0, $form->filter('[name^="filter_client_name"]')->reduce(static fn (Crawler $node): bool => $node->closest('dialog') !== null), 'a main filter is not twice');
        self::assertCount(0, $form->filter('[name^="filter_client_notes"]'), 'a hidden filter shows nowhere');
        self::assertSame('filter', $form->filter('input[type=hidden][name=client_filter]')->attr('value'));
    }

    public function testTheEntityFilterListsTheEntities(): void
    {
        $crawler = $this->rows();

        $labels = $crawler->filter('select[name="filter_client_referrer_value[]"] option')->each(static fn (Crawler $option): string => trim($option->text()));
        self::assertSame(['Alice', 'Bob', 'Chloé'], $labels);
    }

    public function testTheTemplateOfAChoiceFilterIsAListWithSearch(): void
    {
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');
        $operators = [
            ['value' => 'in', 'label' => 'Is one of', 'icon' => 'operator-equals', 'noValue' => false],
            ['value' => 'isnull', 'label' => 'Is empty', 'icon' => 'operator-empty', 'noValue' => true],
        ];
        $context = [
            'id' => 'filter_client_referrer',
            'filter' => EntityFilterType::new('referrer', Client::class),
            'view' => ['config' => ['translation_domain' => null]],
            'operators' => $operators,
            'operator' => 'in',
            'value' => '2,3',
            'choices' => [['value' => '1', 'label' => 'Alice'], ['value' => '2', 'label' => 'Bob'], ['value' => '3', 'label' => 'Chloé']],
        ];
        $field = new Crawler($twig->render('@LleCrudit/filter/type/entity_filter.html.twig', $context));

        self::assertCount(0, $field->filter('input[type=checkbox]'));
        self::assertSame(['2', '3'], $field->filter('select[name="filter_client_referrer_value[]"][multiple] option[selected]')->each(static fn (Crawler $option): string => (string) $option->attr('value')));
        self::assertSame(['Bob', 'Chloé'], $field->filter('.crudit-ui-combobox__token-label')->each(static fn (Crawler $token): string => trim($token->text())));
        self::assertTrue(array_is_list((array) json_decode((string) $field->filter('.crudit-ui-combobox')->attr('data-2lenet--crudit-ui-bundle--combobox-initial-value'), true)), 'the choices made are a list');
        self::assertNotNull($field->filter('input[role=combobox]')->attr('aria-label'), 'the input is named');

        $empty = new Crawler($twig->render('@LleCrudit/filter/type/entity_filter.html.twig', ['operator' => 'isnull'] + $context));
        self::assertNotNull($empty->filter('select[name="filter_client_referrer_value[]"]')->attr('disabled'), '"is empty" sends no value');
        // Kept, given back with "is one of" (as a Filter:Field of the bar): tokens without their button
        self::assertSame(['2', '3'], $empty->filter('option[selected]')->each(static fn (Crawler $option): string => (string) $option->attr('value')));
        self::assertCount(2, $empty->filter('.crudit-ui-combobox__token'));
        self::assertCount(0, $empty->filter('.crudit-ui-combobox__remove'));
        // The controller filter-field follows the condition (an input hidden behind the label of the condition)
        $root = $empty->filter('[data-controller="2lenet--crudit-ui-bundle--filter-field"]');
        self::assertSame('true', $root->attr('data-no-value'));
        self::assertNotNull($root->filter('[data-2lenet--crudit-ui-bundle--filter-field-target="input"]')->attr('hidden'));
        self::assertSame('Is empty', trim($root->filter('[data-2lenet--crudit-ui-bundle--filter-field-target="noValue"]')->text()));
        self::assertSame('false', $field->filter('[data-controller="2lenet--crudit-ui-bundle--filter-field"]')->attr('data-no-value'));
    }

    public function testAFilterWithATemplateOfTheProjectKeepsIt(): void
    {
        $crawler = $this->rows();

        $field = $crawler->filter('dialog.crudit-ui-filter-panel [data-filter-id="email"]');
        self::assertCount(1, $field);
        self::assertCount(1, $field->filter('input.email-filter[type=email][name="filter_client_email_value"]'), 'its own block input');
        self::assertCount(1, $field->filter('.crudit-ui-filter-field__control'), 'in the frame of the bundle');
        self::assertGreaterThan(1, count($field->filter('[name="filter_client_email_op"]')), 'the conditions of the type');
    }

    public function testAFilterIsAppliedAndKeptWhileTheUserComesBack(): void
    {
        $crawler = $this->rows('?filter_client_name_op=contains&filter_client_name_value=ali&client_filter=filter');
        self::assertSame(['Alice'], $this->names($crawler));

        // The list found again, with no parameter: still filtered (the session), and the filter is shown.
        $crawler = $this->rows();
        self::assertSame(['Alice'], $this->names($crawler));
        self::assertSame('ali', $crawler->filter('[name="filter_client_name_value"]')->attr('value'));
        self::assertStringContainsString('ali', $crawler->filter('.crudit-ui-filter-bar__quick-button--active')->text());
    }

    public function testTheChoicesOfAListAreSentAsAnArray(): void
    {
        $crawler = $this->rows('?filter_client_status_op=in&filter_client_status_value[]=prospect&filter_client_status_value[]=customer');

        self::assertSame(['Alice', 'Bob'], $this->names($crawler));
        self::assertCount(2, $crawler->filter('select[name="filter_client_status_value[]"] option[selected]'));
    }

    public function testAFilterThatSendsItsConditionWithNothingElseIsEmptied(): void
    {
        $this->rows('?filter_client_status_op=in&filter_client_status_value[]=prospect');
        $crawler = $this->rows('?filter_client_status_op=in');

        self::assertCount(3, $this->names($crawler), 'nothing chosen: the filter is empty, not kept');
        self::assertCount(0, $crawler->filter('select[name="filter_client_status_value[]"] option[selected]'));
    }

    public function testAFilterThatIsNotInTheFormIsLeftAlone(): void
    {
        $this->rows('?filter_client_status_op=in&filter_client_status_value[]=prospect');
        $crawler = $this->rows('?filter_client_name_op=contains&filter_client_name_value=o');

        self::assertSame(['Bob'], $this->names($crawler), 'the name filter is applied, with the status that stays');
        self::assertCount(1, $crawler->filter('select[name="filter_client_status_value[]"] option[selected]'), 'the status stays');
    }

    public function testAnUnknownConditionIsRefusedWithItsValue(): void
    {
        $this->rows('?filter_client_name_op=contains&filter_client_name_value=ali');
        $crawler = $this->rows('?filter_client_name_op=1%27%20OR%201%3D1&filter_client_name_value=bob');

        self::assertResponseIsSuccessful();
        self::assertSame(['Alice'], $this->names($crawler), 'the filter keeps what it had');
        self::assertSame('ali', $crawler->filter('[name="filter_client_name_value"]')->attr('value'));
    }

    public function testABooleanHasNoCondition(): void
    {
        $crawler = $this->rows();
        $active = $crawler->filter('dialog.crudit-ui-filter-panel [data-filter-id="active"]');
        self::assertCount(0, $active->filter('.crudit-ui-operator'), 'no condition button');
        self::assertSame('eq', $active->filter('input[type=hidden][name="filter_client_active_op"]')->attr('value'));

        // "Not equal" is removed: a link of the 1.x that asks it is refused, as any unknown condition.
        $crawler = $this->rows('?filter_client_active_op=neq&filter_client_active_value=true');
        self::assertSame(['Alice', 'Bob', 'Chloé'], $this->names($crawler));
    }

    public function testAValueOfTheWrongShapeIsIgnored(): void
    {
        $this->rows('?filter_client_name_op=contains&filter_client_name_value=ali');
        $crawler = $this->rows('?filter_client_name_value[a][b]=x&filter_client_amount_value[]=1&filter_client_amount_value[][]=2');

        self::assertResponseIsSuccessful();
        self::assertSame(['Alice'], $this->names($crawler));
    }

    public function testAVeryLongValueIsCut(): void
    {
        $this->rows('?filter_client_name_op=contains&filter_client_name_value=' . str_repeat('a', 5000));

        $crawler = $this->rows();
        self::assertSame(1000, mb_strlen((string) $crawler->filter('[name="filter_client_name_value"]')->attr('value')));
    }

    public function testAHiddenFilterStillFiltersButShowsNowhere(): void
    {
        $crawler = $this->rows('?filter_client_notes_op=contains&filter_client_notes_value=good');

        self::assertSame(['Alice'], $this->names($crawler));
        self::assertCount(0, $crawler->filter('[name^="filter_client_notes"]'));
        self::assertCount(0, $crawler->filter('ul.crudit-ui-chips li'), 'no chip');
    }

    public function testChipsAreTheActiveFiltersOutsideTheBar(): void
    {
        $crawler = $this->rows('?filter_client_active_op=eq&filter_client_active_value=true&filter_client_name_op=contains&filter_client_name_value=a');

        $chips = $crawler->filter('main ul.crudit-ui-chips > li');
        self::assertCount(1, $chips, 'the name is a main filter: its value is in its button');
        self::assertStringContainsString('Yes', $chips->text());
        self::assertSame('active', $chips->filter('button')->attr('data-2lenet--crudit-ui-bundle--filters-id-param'));
    }

    public function testResetBringsTheDefaultsBack(): void
    {
        $this->rows('?filter_client_name_op=contains&filter_client_name_value=ali');
        $crawler = $this->rows('?client_reset=1');

        self::assertCount(3, $this->names($crawler));
        self::assertSame('', (string) $crawler->filter('[name="filter_client_name_value"]')->attr('value'));
        $reset = $crawler->filter('dialog.crudit-ui-filter-panel a.crudit-ui-btn--ghost');
        self::assertSame('/client/?client_reset=1', $reset->attr('href'));
    }
}
