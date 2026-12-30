<?php

namespace Lle\CruditBundle\Exception;

/**
 * The export has more rows than the exporter accepts (see ExportParams::setMaxRows()).
 */
class ExportLimitException extends ExporterException
{
}
