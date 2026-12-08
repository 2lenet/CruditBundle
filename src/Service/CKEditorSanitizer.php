<?php

namespace Lle\CruditBundle\Service;

use HTMLPurifier_Config;

/**
 * HTMLPurifier configuration for the CKEditor fields: keeps the usual CKEditor content
 * (links in a new tab, anchors, pasted images, YouTube and Vimeo videos) and removes anything that runs a script.
 */
class CKEditorSanitizer extends SanitizerService
{
    protected function configure(HTMLPurifier_Config $config): void
    {
        // HTMLPurifier adds rel="noreferrer noopener" to the links with target="_blank"
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        // Anchors (<h2 id="...">, <a href="#...">)
        $config->set('Attr.EnableID', true);
        // HTMLPurifier defaults + data for the pasted images: it only accepts data:image/png, gif and jpeg,
        // and checks the image (no $config->get() here, it would finalize the configuration)
        $config->set('URI.AllowedSchemes', [
            'http' => true,
            'https' => true,
            'mailto' => true,
            'ftp' => true,
            'nntp' => true,
            'news' => true,
            'tel' => true,
            'data' => true,
        ]);
        // Media plugin: YouTube and Vimeo only
        $config->set('HTML.SafeIframe', true);
        $config->set(
            'URI.SafeIframeRegexp',
            '%^(https?:)?//(www\.youtube(?:-nocookie)?\.com/embed/|player\.vimeo\.com/video/)%'
        );
    }
}
