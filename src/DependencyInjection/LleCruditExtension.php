<?php

declare(strict_types=1);

namespace Lle\CruditBundle\DependencyInjection;

use Lle\CruditBundle\Contracts\BrickInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Contracts\ExporterInterface;
use Lle\CruditBundle\Contracts\FieldInterface;
use Lle\CruditBundle\Contracts\FilterSetInterface;
use Lle\CruditBundle\Contracts\MenuProviderInterface;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader;
use Symfony\Component\DependencyInjection\Extension\Extension;

class LleCruditExtension extends Extension implements ExtensionInterface, PrependExtensionInterface
{
    /**
     * Name of the Symfony UX package of the bundle (assets/package.json): the Stimulus controllers and crudit.css.
     */
    public const string ASSETS_PACKAGE = '@2lenet/crudit-bundle';

    /**
     * Under AssetMapper, assets/dist of the bundle is served as @2lenet/crudit-bundle (crudit.css, the controllers).
     * Under Webpack Encore, the project declares the package in its package.json (UPGRADE-2.0.md, §1).
     */
    public function prepend(ContainerBuilder $container): void
    {
        $this->prependSavedFilters($container);

        if (!interface_exists(AssetMapperInterface::class)) {
            return;
        }

        // FrameworkBundle 7+ configures AssetMapper (since 8.2, its key framework.asset_mapper is an alias of the
        // AssetMapperBundle of the component: no longer a file Resources/config/asset_mapper.php to look for)
        /** @var array<string, array{path: string}> $bundlesMetadata */
        $bundlesMetadata = $container->getParameter('kernel.bundles_metadata');
        if (!isset($bundlesMetadata['FrameworkBundle'])) {
            return;
        }

        $container->prependExtensionConfig('framework', [
            'asset_mapper' => [
                'paths' => [
                    \dirname(__DIR__, 2) . '/assets/dist' => self::ASSETS_PACKAGE,
                ],
            ],
        ]);
    }

    /**
     * The entity of the saved filters (lot 3.1.f) is mapped by attributes, in the default entity manager (or the one of
     * `saved_filters.entity_manager`), unless the project turned the feature off. The decision is taken here, while the
     * container is built: `enabled` must be a boolean written in the configuration. A value from an environment variable
     * (`%env(bool:…)%`) is not known yet, the entity is then mapped, and the feature is still off at run time.
     */
    private function prependSavedFilters(ContainerBuilder $container): void
    {
        /** @var array<string, mixed> $bundles */
        $bundles = $container->getParameter('kernel.bundles');
        if (!isset($bundles['DoctrineBundle'])) {
            return;
        }
        // `saved_filters.enabled: false`: no entity, so no table to create in the migrations of the project.
        $enabled = true;
        $entityManager = null;
        foreach ($container->getExtensionConfig('lle_crudit') as $config) {
            // The configurations are merged in this order: the last one that says it wins.
            $enabled = $config['saved_filters']['enabled'] ?? $enabled;
            $entityManager = $config['saved_filters']['entity_manager'] ?? $entityManager;
        }
        if ($enabled === false) {
            return;
        }

        $mapping = [
            'LleCruditBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => \dirname(__DIR__) . '/Entity',
                'prefix' => 'Lle\\CruditBundle\\Entity',
                'alias' => 'LleCrudit',
            ],
        ];

        // A project with `entity_managers` names its managers: a mapping at the root of `orm` would make a manager
        // `default` of its own, with this entity only. The mapping goes to the manager the project chose (or its default one).
        $managers = [];
        $default = null;
        foreach ($container->getExtensionConfig('doctrine') as $config) {
            $orm = is_array($config['orm'] ?? null) ? $config['orm'] : [];
            $managers = array_merge($managers, array_keys(is_array($orm['entity_managers'] ?? null) ? $orm['entity_managers'] : []));
            $default = $orm['default_entity_manager'] ?? $default;
        }
        if ($managers === []) {
            $container->prependExtensionConfig('doctrine', ['orm' => ['mappings' => $mapping]]);

            return;
        }

        $target = $entityManager ?? $default ?? (in_array('default', $managers, true) ? 'default' : $managers[0]);
        if (!in_array($target, $managers, true)) {
            // A name that is none of the managers would make a new one, on the default connection, with this entity only.
            throw new InvalidConfigurationException(sprintf('The entity manager "%s" of "lle_crudit.saved_filters.entity_manager" is not one of those of doctrine.orm.entity_managers (%s).', $target, implode(', ', $managers)));
        }
        $container->prependExtensionConfig('doctrine', ['orm' => ['entity_managers' => [$target => ['mappings' => $mapping]]]]);
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new Loader\YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.yaml');
        $loader->load('listeners.yaml');
        $loader->load('bricks.yaml');
        $loader->load('fields.yaml');
        $loader->load('form.yaml');

        $configuration = new Configuration();
        $processedConfig = $this->processConfiguration($configuration, $configs);

        $container->registerForAutoconfiguration(MenuProviderInterface::class)->addTag('crudit.menu');
        $container->registerForAutoconfiguration(CrudConfigInterface::class)->addTag('crudit.config');
        $container->registerForAutoconfiguration(DatasourceInterface::class)->addTag('crudit.datasource');
        $container->registerForAutoconfiguration(BrickInterface::class)->addTag('crudit.brick');
        $container->registerForAutoconfiguration(FieldInterface::class)->addTag('crudit.field');
        $container->registerForAutoconfiguration(FilterSetInterface::class)->addTag('crudit.filterset');
        $container->registerForAutoconfiguration(ExporterInterface::class)->addTag("crudit.exporter");

        $container->setParameter('lle_crudit.default_currency_alignment', $processedConfig['default_currency_alignment']);
        $container->setParameter('lle_crudit.default_integer_alignment', $processedConfig['default_integer_alignment']);
        $container->setParameter('lle_crudit.default_number_alignment', $processedConfig['default_number_alignment']);
        $container->setParameter('lle_crudit.hide_if_disabled', $processedConfig['hide_if_disabled']);
        $container->setParameter('lle_crudit.delete_hide_if_disabled', $processedConfig['delete_hide_if_disabled']);
        $container->setParameter('lle_crudit.add_connect_profile_link', $processedConfig['add_connect_profile_link']);
        $container->setParameter('lle_crudit.exit_impersonation_path', $processedConfig['exit_impersonation_path']);
        $container->setParameter('lle_crudit.generate_default_role', $processedConfig['generate_default_role']);
        $container->setParameter('lle_crudit.ignore_referer_routes', $processedConfig['ignore_referer_routes']);
        $container->setParameter('lle_crudit.eip_strict', $processedConfig['eip_strict']);
        $container->setParameter('lle_crudit.form_columns', $processedConfig['form_columns']);
        $container->setParameter('lle_crudit.show_columns', $processedConfig['show_columns']);
        $container->setParameter('lle_crudit.sanitizer.extra_elements', $processedConfig['sanitizer']['extra_elements']);
        $container->setParameter('lle_crudit.layout', $processedConfig['layout']);
        $search = $processedConfig['search'];
        $search['entities'] = array_map(
            static fn (array $entity): array => [...$entity, 'limit' => $entity['limit'] ?? $search['limit']],
            $search['entities'],
        );
        $container->setParameter('lle_crudit.search.enabled', $search['enabled']);
        $container->setParameter('lle_crudit.search.min_length', $search['min_length']);
        $container->setParameter('lle_crudit.search.limit', $search['limit']);
        $container->setParameter('lle_crudit.search.screens', $search['screens']);
        $container->setParameter('lle_crudit.search.entities', $search['entities']);
        $container->setParameter('lle_crudit.saved_filters.enabled', $processedConfig['saved_filters']['enabled']);
        $container->setParameter('lle_crudit.saved_filters.max', $processedConfig['saved_filters']['max']);
        $container->setParameter('lle_crudit.saved_filters.max_size', $processedConfig['saved_filters']['max_size']);

        // Load the templates for the Crudit form types
        if ($container->hasParameter('twig.form.resources')) {
            /** @var array $parameter */
            $parameter = $container->getParameter('twig.form.resources');

            $container->setParameter(
                'twig.form.resources',
                array_merge(
                    ['@LleCrudit/form/theme.html.twig'],
                    $parameter
                )
            );
        }
    }
}
