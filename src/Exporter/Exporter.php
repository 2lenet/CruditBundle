<?php

namespace Lle\CruditBundle\Exporter;

use Lle\CruditBundle\Contracts\ExporterInterface;
use Lle\CruditBundle\Exception\ExportLimitException;
use Lle\CruditBundle\Exception\ExporterException;

class Exporter
{
    public const CSV = 'csv';
    public const EXCEL = 'xls';
    public const PDF = 'pdf';

    public function __construct(
        protected iterable $exporters,
    ) {
    }

    public function export(iterable $resources, string $format, ExportParams $params, array $totals = []): string
    {
        return $this->getExporter($format)->export($this->limit($resources, $params), $params, $totals);
    }

    /**
     * Refuses an export of more than ExportParams::getMaxRows() rows, whatever the exporter: the exception is thrown
     * while the exporter reads the rows, so that its own cleanup applies.
     */
    private function limit(iterable $resources, ExportParams $params): iterable
    {
        $max = $params->getMaxRows();
        $count = 0;
        foreach ($resources as $key => $resource) {
            if ($max > 0 && ++$count > $max) {
                throw new ExportLimitException(sprintf('The export has more than %d rows.', $max));
            }

            yield $key => $resource;
        }
    }

    public function getContentType(string $format): string
    {
        return $this->getExporter($format)->getContentType();
    }

    public function getFileExtension(string $format): string
    {
        return $this->getExporter($format)->getFileExtension();
    }

    protected function getExporter(string $format): ExporterInterface
    {
        /** @var ExporterInterface $exporter */
        foreach ($this->exporters as $exporter) {
            if ($format === $exporter->getSupportedFormat()) {
                return $exporter;
            }
        }

        throw new ExporterException("Export action: format '$format' is not supported");
    }
}
