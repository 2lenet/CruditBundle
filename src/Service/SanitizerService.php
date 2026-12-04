<?php

namespace Lle\CruditBundle\Service;

use HTMLPurifier;
use HTMLPurifier_Config;
use Lle\CruditBundle\Contracts\SanitizerInterface;

class SanitizerService implements SanitizerInterface
{
    private ?HTMLPurifier $purifier = null;

    public function sanitize(?string $dirtyHtml = ""): string
    {
        if ($dirtyHtml === null || $dirtyHtml === '') {
            return '';
        }

        return $this->getPurifier()->purify($dirtyHtml);
    }

    /**
     * Built once: the sanitizer is called for each displayed value (lists included).
     */
    private function getPurifier(): HTMLPurifier
    {
        if ($this->purifier === null) {
            $config = HTMLPurifier_Config::createDefault();
            $config->set('Cache.DefinitionImpl', null);
            $this->purifier = new HTMLPurifier($config);
        }

        return $this->purifier;
    }
}
