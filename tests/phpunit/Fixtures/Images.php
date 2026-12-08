<?php

namespace phpunit\Fixtures;

final class Images
{
    /**
     * Valid 1×1 PNG: HTMLPurifier checks the image of the data: URIs.
     */
    public const PNG = 'data:image/png;base64,'
        . 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
}
