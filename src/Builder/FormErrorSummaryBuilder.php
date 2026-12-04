<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Builder;

use Lle\CruditBundle\Twig\FormExtension;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormErrorIterator;
use Symfony\Component\Form\FormView;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The summary of the errors of a form (lot 3.2.d): the list of the props `errors` of the component
 * `Form:ErrorSummary` of CruditUiBundle, one entry `{message, target}` per error message, in the order of the page.
 *
 * - a field: "Label: message", `target` the id of the field;
 * - a sub-form laid out field by field: its fields in the order of the grid; its own errors (a constraint on the object)
 *   point to its first field;
 * - a collection: each line is named "Line N" (its position, from 1), the error of the collection itself points to the
 *   field of its first line, or to the collection when it is empty;
 * - a translated field: the message names the language, `target` is the field of that language (the tab is shown by the
 *   link);
 * - the errors of the whole form: text only, without a link;
 * - a label missing or hidden (`label: false`): `attr.aria-label`, else the name of the field.
 */
class FormErrorSummaryBuilder
{
    private const string TRANSLATABLE_PREFIX = 'crudit_gedmo_translatable';

    private const string DOMAIN = 'LleCruditBundle';

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    /**
     * @return list<array{message: string, target: string|null}>
     */
    public function build(FormView $form): array
    {
        $entries = [];
        foreach ($this->messages($form) as $message) {
            $entries[] = ['message' => $message, 'target' => null];
        }
        foreach ($form->children as $child) {
            if ($this->skipped($child)) {
                continue;
            }
            $this->collect($child, $entries);
        }

        return $entries;
    }

    /**
     * @param list<array{message: string, target: string|null}> $entries
     */
    private function collect(FormView $field, array &$entries): void
    {
        $label = $this->label($field);
        $prefixes = $this->prefixes($field);

        if (\in_array(self::TRANSLATABLE_PREFIX, $prefixes, true)) {
            $this->collectTranslatable($field, $label, $entries);

            return;
        }

        if (\in_array('collection', $prefixes, true)) {
            $this->collectCollection($field, $label, $entries);

            return;
        }

        if (FormExtension::isFlattened($field)) {
            foreach ($this->messages($field) as $message) {
                $entries[] = ['message' => $message, 'target' => $this->firstId($field)];
            }
            foreach ($field->children as $child) {
                if (!$this->skipped($child)) {
                    $this->collect($child, $entries);
                }
            }

            return;
        }

        // A compound field shown as one input (a telephone, choices as checkboxes, a date in three selects…): its errors, linked
        // to its first input (the container itself cannot take the focus)
        foreach ($this->messages($field) as $message) {
            $entries[] = ['message' => $this->named($label, $message), 'target' => $this->firstId($field)];
        }
        // A widget that holds fields of its own with errors (a date in three selects shows the error on the parent)
        foreach ($field->children as $child) {
            foreach ($this->messages($child) as $message) {
                $entries[] = ['message' => $this->named($label, $message), 'target' => $this->id($child)];
            }
        }
    }

    /**
     * @param list<array{message: string, target: string|null}> $entries
     */
    private function collectTranslatable(FormView $field, string $label, array &$entries): void
    {
        $tabs = \is_array($field->vars['tablabels'] ?? null) ? $field->vars['tablabels'] : [];
        foreach ($this->messages($field) as $message) {
            $entries[] = ['message' => $this->named($label, $message), 'target' => $this->id($field)];
        }
        foreach ($field->children as $locale => $child) {
            $language = isset($tabs[$locale]) && \is_string($tabs[$locale]) ? $tabs[$locale] : (string) $locale;
            foreach ($this->messages($child) as $message) {
                $entries[] = ['message' => $this->named(sprintf('%s (%s)', $label, $language), $message), 'target' => $this->id($child)];
            }
        }
    }

    /**
     * @param list<array{message: string, target: string|null}> $entries
     */
    private function collectCollection(FormView $field, string $label, array &$entries): void
    {
        foreach ($this->messages($field) as $message) {
            $first = null;
            foreach ($field->children as $child) {
                $first = $this->firstId($child);
                break;
            }
            $entries[] = ['message' => $this->named($label, $message), 'target' => $first ?? $this->id($field)];
        }

        $position = 0;
        foreach ($field->children as $child) {
            ++$position;
            $line = $this->translator->trans('crudit.form.collection_line', ['%position%' => $position], self::DOMAIN);
            $name = sprintf('%s – %s', $label, $line);
            foreach ($this->messages($child) as $message) {
                $entries[] = ['message' => $this->named($name, $message), 'target' => $this->firstId($child)];
            }
            foreach ($child->children as $sub) {
                if ($this->skipped($sub)) {
                    continue;
                }
                $inner = [];
                $this->collect($sub, $inner);
                foreach ($inner as $entry) {
                    $entries[] = ['message' => sprintf('%s – %s', $name, $entry['message']), 'target' => $entry['target']];
                }
            }
        }
    }

    private function named(string $label, string $message): string
    {
        // The punctuation is the language's (a space before the colon in French): a translation, not a format
        return '' === $label ? $message : $this->translator->trans('crudit.form.error_entry', ['%label%' => $label, '%message%' => $message], self::DOMAIN);
    }

    /**
     * @return list<string>
     */
    private function messages(FormView $view): array
    {
        $errors = $view->vars['errors'] ?? null;
        if (!$errors instanceof FormErrorIterator) {
            return [];
        }
        $messages = [];
        foreach ($errors as $error) {
            if ($error instanceof FormError) {
                $messages[] = $error->getMessage();
            }
        }

        return $messages;
    }

    private function label(FormView $field): string
    {
        $vars = $field->vars;
        $label = $vars['label'] ?? null;
        if (false === $label || null === $label || '' === $label) {
            $aria = $vars['attr']['aria-label'] ?? null;
            if (\is_string($aria) && '' !== $aria) {
                return $aria;
            }
            $format = $vars['label_format'] ?? null;
            $name = (string) ($vars['name'] ?? '');
            $label = \is_string($format) && '' !== $format
                ? str_replace(['%name%', '%id%'], [$name, (string) ($vars['id'] ?? '')], $format)
                : ucfirst(trim((string) preg_replace('/[_\s]+/', ' ', $name)));
        }
        $domain = $vars['translation_domain'] ?? null;
        if (false === $domain || !\is_string($label)) {
            return \is_string($label) ? $label : '';
        }
        $parameters = \is_array($vars['label_translation_parameters'] ?? null) ? $vars['label_translation_parameters'] : [];

        return $this->translator->trans($label, $parameters, \is_string($domain) ? $domain : null);
    }

    /**
     * Not shown as a field: the CSRF token, hidden fields, the sections (fieldsets without a value).
     */
    private function skipped(FormView $field): bool
    {
        return ($field->vars['isGroup'] ?? false)
            || '_token' === ($field->vars['name'] ?? null)
            || \in_array('hidden', $this->prefixes($field), true);
    }

    /**
     * @return list<string>
     */
    private function prefixes(FormView $field): array
    {
        /** @var list<string> $prefixes */
        $prefixes = $field->vars['block_prefixes'] ?? [];

        return $prefixes;
    }

    private function id(FormView $field): ?string
    {
        $id = $field->vars['id'] ?? null;

        return \is_string($id) && '' !== $id ? $id : null;
    }

    /**
     * The id of the first field shown inside a sub-form (or of the sub-form itself when it has none).
     */
    private function firstId(FormView $form): ?string
    {
        foreach ($form->children as $child) {
            if ($this->skipped($child)) {
                continue;
            }

            return $this->id($child) ?? $this->firstId($child);
        }

        return $this->id($form);
    }
}
