<?php

namespace Lle\CruditBundle\Service;

use HTMLPurifier;
use HTMLPurifier_Config;
use Lle\CruditBundle\Contracts\SanitizerInterface;

/**
 * Strict HTMLPurifier configuration, shared by the Markdown field and the |sanitize filter.
 * The CKEditor fields use CKEditorSanitizer, which allows more (links in a new tab, data: images, videos...).
 */
class SanitizerService implements SanitizerInterface
{
    private ?HTMLPurifier $purifier = null;

    /**
     * @param string|null $cacheDir where HTMLPurifier stores its definitions (built on each request without it)
     */
    public function __construct(private ?string $cacheDir = null)
    {
    }

    public function sanitize(?string $dirtyHtml = ""): string
    {
        if ($dirtyHtml === null || $dirtyHtml === '') {
            return '';
        }

        return $this->getPurifier()->purify($dirtyHtml);
    }

    /**
     * Override to change the configuration of HTMLPurifier.
     */
    protected function configure(HTMLPurifier_Config $config): void
    {
    }

    /**
     * Built once: the sanitizer is called for each displayed value (lists included).
     */
    private function getPurifier(): HTMLPurifier
    {
        if ($this->purifier === null) {
            $config = HTMLPurifier_Config::createDefault();
            if ($this->isCacheDirWritable()) {
                $config->set('Cache.SerializerPath', $this->cacheDir);
            } else {
                // HTMLPurifier warns when it cannot write its cache, and the warning becomes an exception in debug
                $config->set('Cache.DefinitionImpl', null);
            }
            // the URI scheme registry is a process-wide singleton: check URI.AllowedSchemes for each config
            $config->set('URI.OverrideAllowedSchemes', false);
            $this->configure($config);
            $this->purifier = new HTMLPurifier($config);
        }

        return $this->purifier;
    }

    private function isCacheDirWritable(): bool
    {
        if ($this->cacheDir === null) {
            return false;
        }

        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0775, true);
        }

        return is_dir($this->cacheDir) && is_writable($this->cacheDir);
    }
}
