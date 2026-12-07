<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Twig;

use Lle\CruditBundle\Action\ActionView;
use Lle\CruditBundle\Dto\FieldView;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * `crudit_eip(view, resource, type, raw, extra)`: the data of the edition in place of a value (Field::setEditable()), or
 * null when the value is not editable here (not asked, `setEditableIf()` says no, the role `editRole` is not granted
 * for this element). The templates of the fields (views/field) put `attr` on the root of the value, and show
 * `field/_eip_trigger.html.twig` after it: the button, the editor itself is built by the controller inline-edit.
 *
 * type: text, textarea, email, tel, url, number, date, datetime-local, choice, entity, switch (the type of the editor);
 * raw: the value of the editor (the raw value, not the formatted one); extra: `step`, `min`, `max`, `maxlength`,
 * `required`, `query` (the query of the address: the options of the datasource).
 */
class EditInPlaceExtension
{
    private const CONTROLLER = '2lenet--crudit-bundle--inline-edit';

    /** Prefix of the CSRF token id: followed by the path of the address (without the base URL and the query). */
    public const TOKEN_PREFIX = 'crudit_eip_';

    public function __construct(
        private AuthorizationCheckerInterface $authorizationChecker,
        private RouterInterface $router,
        private CruditExtension $crudit,
        private TranslatorInterface $translator,
        private CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array{attr: array<string, string>, label: string, entity: string, type: string}|null
     */
    #[AsTwigFunction('crudit_eip')]
    public function eip(FieldView $view, mixed $resource, string $type, mixed $raw, array $extra = []): ?array
    {
        $field = $view->getField();
        if (!$field->getEditInPlace() || !is_object($resource) || !$view->isEditable($resource)) {
            return null;
        }

        $role = $field->getOptions()['editRole'] ?? null;
        if ($role && !$this->authorizationChecker->isGranted($role, $resource)) {
            return null;
        }

        $id = $resource->getId();
        $params = ['id' => $id];
        $route = $field->getOptions()['edit_route'] ?? null;
        if (!$route) {
            $route = $this->crudit->getCruditRouteNameForKeyByObject($resource, 'editdata', $params);
        }
        if (!$route) {
            return null;
        }
        try {
            $path = $this->router->generate($route, $params);
            $url = $this->router->generate($route, $params + ($extra['query'] ?? []));
        } catch (RouteNotFoundException) {
            return null;
        }

        $label = $this->translator->trans($field->getLabel(), [], $view->getConfig()?->getTranslationDomain());
        $entity = ActionView::labelOf($resource, (string) $id);
        $attr = [
            'data-controller' => self::CONTROLLER,
            'data-' . self::CONTROLLER . '-url-value' => $url,
            'data-' . self::CONTROLLER . '-token-value' => $this->csrfTokenManager->getToken(self::TOKEN_PREFIX . substr($path, strlen($this->router->getContext()->getBaseUrl())))->getValue(),
            'data-' . self::CONTROLLER . '-field-value' => $field->getName(),
            'data-' . self::CONTROLLER . '-type-value' => $type,
            'data-' . self::CONTROLLER . '-raw-value' => json_encode($raw, JSON_THROW_ON_ERROR),
            'data-' . self::CONTROLLER . '-label-value' => $label,
            'data-' . self::CONTROLLER . '-entity-value' => $entity,
        ];
        foreach (['step', 'min', 'max', 'maxlength'] as $key) {
            if (isset($extra[$key])) {
                $attr['data-' . self::CONTROLLER . '-' . $key . '-value'] = (string) $extra[$key];
            }
        }
        if (!empty($extra['required'])) {
            $attr['data-' . self::CONTROLLER . '-required-value'] = 'true';
        }

        return [
            'attr' => $attr,
            'label' => $label,
            'entity' => $entity,
            'type' => $type,
        ];
    }
}
