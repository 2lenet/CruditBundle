<?php

namespace Lle\CruditBundle\Exporter;

use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

class ExportParams
{
    public const DEFAULT_MAX_ROWS = 20000;

    protected ?string $filename = null;
    protected string $separator = ";";
    protected bool $includeHeaders = true;
    protected bool $bom = true;
    protected int $maxRows = self::DEFAULT_MAX_ROWS;
    protected array $pdfParams = [
        'title' => 'Export',
        'paper_size' => PageSetup::PAPERSIZE_A4,
        'orientation' => PageSetup::ORIENTATION_LANDSCAPE,
        'decimal_separator' => ',',
        'thousands_separator' => '.',
        'locale' => 'fr',
        'header-footer' => [],
        'margin-top' => 0.8,
        'margin-bottom' => 0.8,
        'margin-left' => 0.25,
        'margin-right' => 0.25,
    ];

    public static function new(): self
    {
        return new self();
    }

    /**
     * Supported by: CSV, Excel
     */
    public function getFilename(): ?string
    {
        return $this->filename;
    }

    public function setFilename(?string $filename): self
    {
        $this->filename = $filename;

        return $this;
    }

    /**
     * Supported by: CSV
     */
    public function getSeparator(): string
    {
        return $this->separator;
    }

    public function setSeparator(string $separator): self
    {
        $this->separator = $separator;

        return $this;
    }

    /**
     * Supported by: CSV, Excel
     */
    public function getIncludeHeaders(): bool
    {
        return $this->includeHeaders;
    }

    public function setIncludeHeaders(bool $includeHeaders): self
    {
        $this->includeHeaders = $includeHeaders;

        return $this;
    }

    /**
     * A byte order mark (UTF-8) at the start of the file, so that Excel reads the accents. Supported by: CSV
     */
    public function getBom(): bool
    {
        return $this->bom;
    }

    public function setBom(bool $bom): self
    {
        $this->bom = $bom;

        return $this;
    }

    /**
     * Maximum number of exported rows, headers not included (0: no limit). Beyond it, the export is refused
     * with an ExportLimitException instead of loading everything in memory.
     * The Excel format (.xls) is also limited to 65 536 rows (headers included) by the format itself.
     *
     * Supported by: CSV, Excel, PDF
     */
    public function getMaxRows(): int
    {
        return $this->maxRows;
    }

    public function setMaxRows(int $maxRows): self
    {
        $this->maxRows = max(0, $maxRows);

        return $this;
    }

    public function getPdfParams(): array
    {
        return $this->pdfParams;
    }

    public function setPdfParams(array $pdfParams): self
    {
        $this->pdfParams = $pdfParams;

        return $this;
    }
}
