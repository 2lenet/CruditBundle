<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * The preview of the Markdown editor (MarkdownType, controller markdown-editor of CruditUiBundle): POST /crudit/markdown/preview
 * with `markdown` and the CSRF token `_token` (id TOKEN_ID), answers the HTML fragment the page shows for this text
 * (the template of the field MarkdownField: converted, then cleaned by SanitizerInterface). The editor does not convert
 * on its own, so that what it shows is what will be read. Nothing is stored. Imported by the project
 * (`@LleCruditBundle/Resources/config/routes.yaml`, UPGRADE-2.0.md).
 */
class MarkdownPreviewController
{
    public const string TOKEN_ID = 'crudit_markdown_preview';

    /** Characters: far more than a text typed by hand, a limit against a request that only costs time */
    public const int MAX_LENGTH = 200_000;

    public function __construct(
        private readonly Environment $twig,
        private readonly CsrfTokenManagerInterface $csrf,
    ) {
    }

    #[Route('/crudit/markdown/preview', name: 'lle_crudit_markdown_preview', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        if (!$this->csrf->isTokenValid(new CsrfToken(self::TOKEN_ID, $request->request->getString('_token')))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
        if (!$request->request->has('markdown') || !\is_string($request->request->all()['markdown'])) {
            throw new BadRequestHttpException('The Markdown text is missing.');
        }
        $markdown = $request->request->getString('markdown');
        if (mb_strlen($markdown) > self::MAX_LENGTH) {
            throw new HttpException(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, 'The Markdown text is too long.');
        }

        $response = new Response($this->twig->render('@LleCrudit/field/_markdown_html.html.twig', ['value' => str_replace(["\r\n", "\r"], "\n", $markdown)]));
        $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        // What a user typed: neither kept by a shared cache nor by the browser.
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
