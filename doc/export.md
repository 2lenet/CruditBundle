# How to export data

Crudit adds an exporter that handles data export for multiple configurable formats.

By default, Crudit adds an "Export" button for all lists and will export index fields.

### Usage

In your CrudConfig::getListActions, you can add the export action manually.

This is already configured by default.

```php

public function getListActions(): array
{
    $actions[] = ListAction::new(
        "action.export",
        $this->getPath(CrudConfigInterface::EXPORT),
        Icon::new("file-export")
    )
        ->setModal("@LleCrudit/modal/_export.html.twig")
        ->setConfig(
            [
                // you can change this part to put whatever you want
                "export" => [Exporter::CSV, Exporter::EXCEL],
            ]
        );
}

public function getFields($key): array
{
    if ($key === CrudConfigInterface::EXPORT) {
        return [
            Field::new(...)
        ];
    }

    // if EXPORT is not filled, INDEX is used instead
}
```

Crudit already comes with some exporters:

- CsvExporter for csv files
- ExcelExporter for xls files
- PdfExporter for pdf files

### Configuration

If you want to change the behaviour of the exporters, you can edit your CrudConfig::getExportParams.

```php
public function getExportParams(string $format): ExportParams
{
    // $format contains Exporter::CSV, Exporter:EXCEL or whatever else you added
    return ExportParams::new()
        ->setFilename($this->getName())
        ->setSeparator(";")
        ->setMaxRows(10000);
}
```

`setMaxRows()` is the maximum number of exported rows (20 000 by default, `0` for no limit). Above it, the export is not
done: the dialog of the export says to refine the filters (from a link, the user goes back to the list with this message). The `.xls` format is also
limited to 65 536 rows (headers included) and 256 columns by the format itself.

In the CSV, a text starting with `=`, `+`, `-` or `@` (that a spreadsheet would run as a formula) is prefixed with an
apostrophe. A number (`-12.5`, `-12,50`, `+1 234,5 €`) and a phone number written with digits and spaces (`+33 6 12 34 56 78`)
are left as is.

### The dialog

The action opens the dialog `LleCruditUi:ExportDialog`: the format as cards, and a sentence that says the file holds
**all the results** of the list with the current filters and sort order. The formats are those of the `export` key of the
action (in this order); without that key, the formats of the bundle (csv, xls, pdf) are offered: an exporter of your project appears only where the action lists it, and the controller refuses a format the action does not offer. The download is followed by the controller
`export` of CruditUiBundle (enable it in `assets/controllers.json`): the dialog closes and a toast says it is done; a page
answered in place of the file (an error, the login) is an error shown in the dialog. A route of your own behind the dialog
puts the cookie of the download with `DownloadCookie::attach($request, $response)` (do not write it by hand: it must be
readable by the script and at the path `/`).

The CSV starts with a UTF-8 byte order mark so that Excel reads the accents: `ExportParams::setBom(false)` leaves it out.
Details and migration: `UPGRADE-2.0.md`, "The export".

### Extending

You can add your own exporters.

Your exporter must implement `Lle\CruditBundle\Contracts\ExporterInterface` (autoconfigured, tag `crudit.exporter`):

* `getSupportedFormat`: your format (`custom`). Add it to the `export` config of your ListAction, or leave that key out to
  offer every exporter.
* `getFileExtension` (`.json`) and `getContentType` (`application/json`).
* `export`: writes the file and **returns its path**; the controller sends it and deletes it. Throw an
  `ExporterException` for a failure: the user goes back to the list with a message.

To name the format in the dialog, implement `DescribedExporterInterface` instead: `getLabel()`, `getDescription()` and
`getIcon()` (`file-excel`, `file-csv`, `file-pdf`, or `file`). Without it, the dialog uses the translation `export.<format>`
of the domain of the list, else the code in capitals.

Example:

```php
<?php

namespace App\Service\CustomExporter;

use Lle\CruditBundle\Contracts\DescribedExporterInterface;
use Lle\CruditBundle\Exporter\ExportParams;

class JsonExporter implements DescribedExporterInterface
{
    public function getSupportedFormat(): string
    {
        return 'json';
    }

    public function getFileExtension(): string
    {
        return '.json';
    }

    public function getContentType(): string
    {
        return 'application/json';
    }

    public function getLabel(): string
    {
        return 'JSON';
    }

    public function getDescription(): ?string
    {
        return 'For other programs';
    }

    public function getIcon(): ?string
    {
        return null;
    }

    public function export(iterable $resources, ExportParams $params, array $totals = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'json');
        $rows = [];
        foreach ($resources as $resource) {
            $row = [];
            foreach ($resource->getFields() as $field) {
                $row[$field->getField()->getName()] = $field->getRawValue();
            }
            $rows[] = $row;
        }
        file_put_contents($path, json_encode($rows));

        return $path;
    }
}
```

### Pdf exporter

The PDF exporter can be personalized in the crud config: 

```php

public function getExportParams(string $format): ExportParams
    {
        $exportParams = parent::getExportParams($format);
        $params = $exportParams->getPdfParams();
        $params['locale'] = 'fr'
        $params['header-footer'] = [
                'header-left' => 'I am the page header',
                'footer-center' => 'Made with Crudit',
        ];
        $exportParams->setPdfParams($params);

        return $exportParams;
    }
```

The default values are:

```php
[
    'title' => 'Export',
    'paper_size' => 9, //A4
    'orientation' => 'landscape',
    'decimal_separator' => ',',
    'thousands_separator' => '.',
    'locale' => 'fr',
    'header-footer' => [
        'header-left' => '',
        'header-center' => '',
        'header-right' => '',
        'footer-left' => '',
        'footer-center' => '',
        'footer-right' => '',
    ],
];
```

The PDF is rendered with [tc-lib-pdf](https://github.com/tecnickcom/tc-lib-pdf) (the successor of TCPDF),
directly from the exported rows: PhpSpreadsheet is not involved. In the header and footer values,
`{PAGENO}` is replaced by the current page number and `{nbpg}` by the total number of pages. The values are
written as plain text, and the `size-*` keys accept the CSS keywords `xx-small` to `xx-large`.

`paper_size` (PhpSpreadsheet `PageSetup::PAPERSIZE_*` constants: A3, A4, A5, Letter and Legal are supported),
`orientation` and the `margin-*` keys (in inches) keep their meaning.

#### Fonts

The bundle ships the Helvetica family (about 100 KB, Adobe core font metrics, licence file included) and points
`K_PATH_FONTS` at it, so nothing has to be installed or generated.

Helvetica only covers the Western European characters (WinAnsi): accents and `€` are fine, but other scripts
(Polish `ŁŻ`, Cyrillic, Greek...) are replaced by `?`. If your data needs them, generate a Unicode font
(for instance DejaVu Sans, see the
[tc-lib-pdf fonts documentation](https://github.com/tecnickcom/tc-lib-pdf/blob/main/doc/FONTS.md)), define
`K_PATH_FONTS` to the directory holding it before the first export, and select it with the `font` key of the
PDF params (`$params['font'] = 'dejavusans';`).

`K_PATH_FONTS` is a process-wide constant, also defined by the classic `tecnickcom/tcpdf` library with its own
font format. If the application uses both, define `K_PATH_FONTS` yourself (to a directory containing the fonts
Crudit needs) before either is loaded; otherwise the first one loaded wins and the other breaks. Crudit raises an
`ExporterException` when the constant points to a directory without the requested font.

#### Layout and memory

The columns are sized from their content: each one is as wide as its longest value (capped at 40 characters, so a
long text or URL cannot take the whole page) and never narrower than the longest word of its header. When the
table is still too wide for the page, the font shrinks (down to 5 pt) to make it fit, as the former "fit to width"
did. The header and footer are centered in the top and bottom margins.

The rows and the HTML table are held in memory while the document is built: expect about 20 MB per 1 000 rows.
With a `memory_limit` of 128M, an export is limited to roughly 6 000 rows.

Compared with the former output, the vertical borders of the data cells are kept, and the zebra striping starts on
the second data row.

### Upgrade note: PdfExporter rewritten on tc-lib-pdf

`mpdf/mpdf` (GPL) and `dompdf/dompdf` are no longer dependencies of the bundle; PDFs are rendered with
`tecnickcom/tc-lib-pdf` (LGPL). An application that uses mPDF directly must require it itself.

`PdfExporter` no longer goes through PhpSpreadsheet. Removed: `getHeaderAndFooter()`, `pageSetup()`,
`getNumberDecimalFormat()`, and the protected `getType()` and `formatParticularFieldType()`; the
`setEditHtmlCallback()` injection is gone too. A class extending `PdfExporter` that calls or overrides them must be
adapted: the cell formatting is now done by `formatField()`, `formatBoolean()` and `formatCurrency()`, which return
strings, and `createWriter()` builds the writer.

Header and footer values are passed to `Lle\CruditBundle\Exporter\Pdf\PdfWriter` and written as plain text, so
HTML in those values is no longer interpreted. The font is Helvetica instead of Arial, so exported PDFs look
slightly different.
