<?php

namespace Lle\CruditBundle\Exporter;

use Doctrine\Common\Collections\Collection;
use Lle\CruditBundle\Contracts\ExporterInterface;
use Lle\CruditBundle\Dto\FieldView;
use Lle\CruditBundle\Exception\ExporterException;
use Lle\CruditBundle\Field\CurrencyField;
use Lle\CruditBundle\Field\DateField;
use Lle\CruditBundle\Field\DateTimeField;
use Lle\CruditBundle\Field\DoctrineEntityField;

abstract class AbstractExporter implements ExporterInterface
{
    /**
     * Neutralizes a text that a spreadsheet would run as a formula (CSV injection): a text starting with
     * =, @, a tab or a carriage return is prefixed with an apostrophe, and so is a text starting with + or -
     * unless it is a number (-12.5, -12,50, -1.0E-5, +1 234,5 €, +33 6 12 34 56 78).
     */
    protected function neutralizeFormula(string $value): string
    {
        if ($value === '' || !str_contains("=+-@\t\r", $value[0])) {
            return $value;
        }

        // = @ tab and CR are always prefixed; + and - only when what follows is not a number
        if (($value[0] === '+' || $value[0] === '-') && $this->isNumber($value)) {
            return $value;
        }

        return "'" . $value;
    }

    private function isNumber(string $value): bool
    {
        $compact = (string)preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $value);

        return preg_match('/^[+-]\d+(?:[.,\']\d+)*(?:[eE][+-]?\d+)?[€$£%]?$/u', $compact) === 1;
    }

    protected function createTempPath(string $prefix): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);
        if ($path === false) {
            throw new ExporterException(sprintf('Unknown %s exporter error', strtoupper($prefix)));
        }

        return $path;
    }

    protected function getValue(FieldView $field): string
    {
        if ($field->getField()->getTemplate()) {
            $result = $field->getValue();
        } else {
            switch ($field->getField()->getType()) {
                case "date":
                case "datetime":
                    $format = $this->getDateFormat($field);
                    if ($field->getRawValue()) {
                        $result = $field->getRawValue()->format($format);
                    } else {
                        $result = "";
                    }
                    break;
                case "decimal":
                    $result = $field->getValue();
                    break;
                case DoctrineEntityField::class:
                    if ($field->getRawValue() instanceof Collection) {
                        $result = $field->getRawValue()->count();
                    } else {
                        $result = (string)$field->getRawValue();
                    }
                    break;
                case CurrencyField::class:
                    $result = $field->getRawValue();
                    if ($field->getOptions()['isInt'] ?? false) {
                        $result /= 100;
                    }
                    break;
                default:
                    $result = $field->getRawValue();
            }
        }

        return trim($this->toString($result));
    }

    /**
     * The text of a value: a list (an array, a Doctrine collection) is its values joined by a comma, an enumeration its
     * value, a date the format of the exports (`d/m/Y H:i`, or `d/m/Y` when the time is exactly 00:00:00: a datetime at
     * midnight comes out without its time), an object that has no text is empty.
     */
    private function toString(mixed $value): string
    {
        if (is_iterable($value)) {
            return implode(', ', array_map(fn ($item): string => $this->toString($item), [...$value]));
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format($value->format('H:i:s') === '00:00:00' ? DateField::EXPORT_FORMAT : DateTimeField::EXPORT_FORMAT);
        }
        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }
        if ($value instanceof \UnitEnum) {
            return $value->name;
        }
        if (is_object($value) && !$value instanceof \Stringable) {
            return '';
        }

        return (string) $value;
    }

    /**
     * Format of a date: the one of the field, or the format of the exports (the screens use the format of the locale).
     */
    protected function getDateFormat(FieldView $field): string
    {
        $type = $field->getField()->getType();
        $default = \in_array($type, ['datetime', DateTimeField::class], true) ? DateTimeField::EXPORT_FORMAT : DateField::EXPORT_FORMAT;

        return $field->getOptions()['format'] ?? $default;
    }
}
