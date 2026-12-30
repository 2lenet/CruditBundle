<?php

namespace Lle\CruditBundle\Exporter;

use Lle\CruditBundle\Dto\FieldView;
use Lle\CruditBundle\Dto\ResourceView;
use Lle\CruditBundle\Exception\ExporterException;
use Symfony\Contracts\Translation\TranslatorInterface;

class CsvExporter extends AbstractExporter
{
    public function __construct(
        protected TranslatorInterface $translator,
    ) {
    }

    public function getSupportedFormat(): string
    {
        return Exporter::CSV;
    }

    public function getContentType(): string
    {
        return 'text/csv';
    }

    public function getFileExtension(): string
    {
        return '.csv';
    }

    public function export(iterable $resources, ExportParams $params, array $total = []): string
    {
        $path = $this->createTempPath(Exporter::CSV);

        try {
            $this->write($path, $resources, $params);
        } catch (\Throwable $e) {
            // not left in the temporary folder
            @unlink($path);

            throw $e;
        }

        return $path;
    }

    private function write(string $path, iterable $resources, ExportParams $params): void
    {
        $file = fopen($path, "w");
        if ($file === false) {
            throw new ExporterException("Unknown CSV exporter error");
        }
        $headersAdded = false;

        try {
            if ($params->getBom()) {
                fwrite($file, "\xEF\xBB\xBF");
            }
            /** @var ResourceView $resource */
            foreach ($resources as $resource) {
                if ($params->getIncludeHeaders() && !$headersAdded) {
                    $this->writeLine($file, $this->getHeaders($resource->getFields()), $params);
                    $headersAdded = true;
                }

                $line = [];

                /** @var FieldView $field */
                foreach ($resource->getFields() as $field) {
                    $line[] = $this->getValue($field);
                }

                $this->writeLine($file, $line, $params);
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * @param resource $file
     * @param string[] $cells
     */
    private function writeLine($file, array $cells, ExportParams $params): void
    {
        // the empty escape character: "\" is not an escape in CSV (and its default is deprecated since PHP 8.4)
        fputcsv($file, array_map($this->neutralizeFormula(...), $cells), $params->getSeparator(), '"', '');
    }

    protected function getHeaders(array $fields): array
    {
        $result = [];

        /** @var FieldView $field */
        foreach ($fields as $field) {
            $result[] = $this->translator->trans($field->getField()->getLabel());
        }

        return $result;
    }
}
