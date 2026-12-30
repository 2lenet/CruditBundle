<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Twig;

use Lle\CruditBundle\Action\ActionView;
use Lle\CruditBundle\Dto\Action\EditAction;
use Lle\CruditBundle\Dto\FieldView;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * `crudit_eip(view, resource, type, raw, extra)`: the data of the edition in place of a value (Field::setEditable()), or
 * null when the value is not editable here (not asked, `setEditableIf()` or `canEdit()` of the element says no, the role `editRole` is not granted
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

    /** The id of the CSRF token of the editors: one for all (the session keeps one token per id, not one per cell). */
    public const TOKEN_ID = 'crudit_eip';

    /** How long a signed scope is good for, in seconds (the page may stay open) */
    private const SCOPE_TTL = 43200;

    public function __construct(
        private AuthorizationCheckerInterface $authorizationChecker,
        private RouterInterface $router,
        private CruditExtension $crudit,
        private TranslatorInterface $translator,
        private CsrfTokenManagerInterface $csrfTokenManager,
        private string $secret,
    ) {
    }

    /**
     * The scope of an editor, signed: the path of `editdata` (the CRUD and the element), the name of the field, its
     * `editRole`, an expiry and, in a sublist, the config that declares it. The cell of a sublist is declared on the
     * parent CRUD but saved by the CRUD of the element, which does not know that field: it accepts it with this scope,
     * for this element only, once the field found again in that config allows it.
     */
    public function scope(string $path, string $field, ?string $role, ?string $sublistOwner = null): string
    {
        $payload = rtrim(strtr(base64_encode(json_encode([$path, $field, $role, time() + self::SCOPE_TTL, $sublistOwner], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return $payload . '.' . $this->sign($payload);
    }

    /**
     * @param string $path the path of the request (without the base URL and the query)
     *
     * @return array{role: ?string, sublistOwner: ?string}|null the scope when the signature is right, for this path and this field, and not
     *                                   expired; else null
     */
    public function verifyScope(string $scope, string $path, string $field): ?array
    {
        [$payload, $signature] = array_pad(explode('.', $scope, 2), 2, '');
        if (!hash_equals($this->sign($payload), $signature)) {
            return null;
        }
        $data = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);
        if (
            !is_array($data)
            || ($data[0] ?? null) !== $path
            || ($data[1] ?? null) !== $field
            || !(is_string($data[2] ?? null) || ($data[2] ?? null) === null)
            || !is_int($data[3] ?? null)
            || $data[3] < time()
            || !(is_string($data[4] ?? null) || ($data[4] ?? null) === null)
        ) {
            return null;
        }

        return ['role' => $data[2], 'sublistOwner' => $data[4] ?? null];
    }

    /** A key of its own for this use, not the secret of the application itself */
    private function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, hash_hmac('sha256', 'crudit_eip', $this->secret));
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

        // canEdit() of the element: editdata would refuse it
        if (EditAction::lockedReasonOf($resource) !== null) {
            return null;
        }

        if (!method_exists($resource, 'getId')) {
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
            $path = substr($this->router->generate($route, $params), strlen($this->router->getContext()->getBaseUrl()));
            $url = $this->router->generate($route, $params + ($extra['query'] ?? []));
        } catch (RouteNotFoundException) {
            return null;
        }

        $label = $this->translator->trans($field->getLabel(), [], $view->getConfig()?->getTranslationDomain());
        $entity = ActionView::labelOf($resource, (string) $id);
        $attr = [
            'data-controller' => self::CONTROLLER,
            'data-' . self::CONTROLLER . '-url-value' => $url,
            'data-' . self::CONTROLLER . '-token-value' => $this->csrfTokenManager->getToken(self::TOKEN_ID)->getValue(),
            'data-' . self::CONTROLLER . '-field-value' => $field->getName(),
            'data-' . self::CONTROLLER . '-scope-value' => $this->scope($path, $field->getName(), is_string($role) ? $role : null, $field->getSublistOwner()),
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
