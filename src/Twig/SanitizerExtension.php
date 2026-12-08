<?php

namespace Lle\CruditBundle\Twig;

use Lle\CruditBundle\Contracts\SanitizerInterface;
use Lle\CruditBundle\Service\CKEditorSanitizer;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

class SanitizerExtension extends AbstractExtension
{
    private SanitizerInterface $sanitizer;

    private CKEditorSanitizer $ckeditorSanitizer;

    public function __construct(SanitizerInterface $sanitizer, ?CKEditorSanitizer $ckeditorSanitizer = null)
    {
        $this->sanitizer = $sanitizer;
        $this->ckeditorSanitizer = $ckeditorSanitizer ?? new CKEditorSanitizer();
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('sanitize', [$this, 'sanitize']),
            new TwigFilter('sanitize_ckeditor', [$this, 'sanitizeCKEditor']),
        ];
    }

    public function sanitize(?string $html): string
    {
        return $this->sanitizer->sanitize($html);
    }

    public function sanitizeCKEditor(?string $html): string
    {
        return $this->ckeditorSanitizer->sanitize($html);
    }
}
