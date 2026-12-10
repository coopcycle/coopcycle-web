<?php

// This file is auto-generated and is for apps only. Bundles SHOULD NOT rely on its content.

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\Config\Loader\ParamConfigurator as Param;

/**
 * This class provides array-shapes for configuring the services and bundles of an application.
 *
 * Services declared with the config() method below are autowired and autoconfigured by default.
 *
 * This is for apps only. Bundles SHOULD NOT use it.
 *
 * Example:
 *
 *     ```php
 *     // config/services.php
 *     namespace Symfony\Component\DependencyInjection\Loader\Configurator;
 *
 *     return App::config([
 *         'services' => [
 *             'App\\' => [
 *                 'resource' => '../src/',
 *             ],
 *         ],
 *     ]);
 *     ```
 *
 * @psalm-type ImportsConfig = list<string|array{
 *     resource: string,
 *     type?: string|null,
 *     ignore_errors?: bool|'not_found',
 * }>
 * @psalm-type ParametersConfig = array<string, scalar|\UnitEnum|array<scalar|\UnitEnum|array<mixed>|Param|null>|Param|null>
 * @psalm-type ArgumentsType = list<mixed>|array<string, mixed>
 * @psalm-type CallType = array<string, ArgumentsType>|array{0:string, 1?:ArgumentsType, 2?:bool}|array{method:string, arguments?:ArgumentsType, returns_clone?:bool}
 * @psalm-type TagsType = list<string|array<string, array<string, mixed>>> // arrays inside the list must have only one element, with the tag name as the key
 * @psalm-type CallbackType = string|array{0:string|ReferenceConfigurator,1:string}|\Closure|ReferenceConfigurator|ExpressionConfigurator
 * @psalm-type DeprecationType = array{package: string, version: string, message?: string}
 * @psalm-type DefaultsType = array{
 *     public?: bool,
 *     tags?: TagsType,
 *     resource_tags?: TagsType,
 *     autowire?: bool,
 *     autoconfigure?: bool,
 *     bind?: array<string, mixed>,
 * }
 * @psalm-type InstanceofType = array{
 *     shared?: bool,
 *     lazy?: bool|string,
 *     public?: bool,
 *     properties?: array<string, mixed>,
 *     configurator?: CallbackType,
 *     calls?: list<CallType>,
 *     tags?: TagsType,
 *     resource_tags?: TagsType,
 *     autowire?: bool,
 *     bind?: array<string, mixed>,
 *     constructor?: string,
 * }
 * @psalm-type DefinitionType = array{
 *     class?: string,
 *     file?: string,
 *     parent?: string,
 *     shared?: bool,
 *     synthetic?: bool,
 *     lazy?: bool|string,
 *     public?: bool,
 *     abstract?: bool,
 *     deprecated?: DeprecationType,
 *     factory?: CallbackType,
 *     configurator?: CallbackType,
 *     arguments?: ArgumentsType,
 *     properties?: array<string, mixed>,
 *     calls?: list<CallType>,
 *     tags?: TagsType,
 *     resource_tags?: TagsType,
 *     decorates?: string,
 *     decoration_inner_name?: string,
 *     decoration_priority?: int,
 *     decoration_on_invalid?: 'exception'|'ignore'|null,
 *     autowire?: bool,
 *     autoconfigure?: bool,
 *     bind?: array<string, mixed>,
 *     constructor?: string,
 *     from_callable?: CallbackType,
 * }
 * @psalm-type AliasType = string|array{
 *     alias: string,
 *     public?: bool,
 *     deprecated?: DeprecationType,
 * }
 * @psalm-type PrototypeType = array{
 *     resource: string,
 *     namespace?: string,
 *     exclude?: string|list<string>,
 *     parent?: string,
 *     shared?: bool,
 *     lazy?: bool|string,
 *     public?: bool,
 *     abstract?: bool,
 *     deprecated?: DeprecationType,
 *     factory?: CallbackType,
 *     arguments?: ArgumentsType,
 *     properties?: array<string, mixed>,
 *     configurator?: CallbackType,
 *     calls?: list<CallType>,
 *     tags?: TagsType,
 *     resource_tags?: TagsType,
 *     autowire?: bool,
 *     autoconfigure?: bool,
 *     bind?: array<string, mixed>,
 *     constructor?: string,
 * }
 * @psalm-type StackType = array{
 *     stack: list<DefinitionType|AliasType|PrototypeType|array<class-string, ArgumentsType|null>>,
 *     public?: bool,
 *     deprecated?: DeprecationType,
 * }
 * @psalm-type ServicesConfig = array{
 *     _defaults?: DefaultsType,
 *     _instanceof?: array<class-string, InstanceofType>,
 *     ...<string, DefinitionType|AliasType|PrototypeType|StackType|ArgumentsType|null>
 * }
 * @psalm-type ExtensionType = array<string, mixed>
 * @psalm-type SyliusResourceConfig = array{
 *     resources?: array<string, array{ // Default: []
 *         driver?: scalar|Param|null, // Default: "doctrine/orm"
 *         options?: mixed, // Deprecated: The "options" node at "sylius_resource.resources..options" is deprecated and will be removed in 2.0.
 *         templates?: scalar|Param|null,
 *         state_machine_component?: scalar|Param|null, // Default: null
 *         classes?: array{
 *             model?: scalar|Param|null,
 *             interface?: scalar|Param|null,
 *             controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *             repository?: scalar|Param|null,
 *             factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *             form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Form\\Type\\DefaultResourceType"
 *         },
 *         translation?: array{
 *             options?: mixed, // Deprecated: The "options" node at "sylius_resource.resources..translation.options" is deprecated and will be removed in 2.0.
 *             classes?: array{
 *                 model?: scalar|Param|null,
 *                 interface?: scalar|Param|null,
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Form\\Type\\DefaultResourceType"
 *             },
 *         },
 *     }>,
 *     settings?: array{
 *         paginate?: mixed, // Default: null
 *         limit?: mixed, // Default: null
 *         allowed_paginate?: list<int|Param>,
 *         default_page_size?: int|Param, // Default: 10
 *         default_templates_dir?: scalar|Param|null, // Default: null
 *         sortable?: bool|Param, // Default: false
 *         sorting?: mixed, // Default: null
 *         filterable?: bool|Param, // Default: false
 *         criteria?: mixed, // Default: null
 *         state_machine_component?: scalar|Param|null, // Default: null
 *     },
 *     translation?: bool|array{
 *         enabled?: bool|Param, // Default: true
 *         locale_provider?: scalar|Param|null, // Default: "sylius.translation_locale_provider.immutable"
 *     },
 *     drivers?: list<"doctrine/orm"|"doctrine/mongodb-odm"|"doctrine/phpcr-odm"|Param>,
 *     mapping?: array{
 *         imports?: list<scalar|Param|null>,
 *         paths?: list<scalar|Param|null>,
 *     },
 *     authorization_checker?: scalar|Param|null, // Default: "sylius.resource_controller.authorization_checker.disabled"
 *     routing_path_bc_layer?: bool|Param,
 *     path_segment_name_generator?: scalar|Param|null, // Specify a path name generator to use. // Default: "sylius.metadata.path_segment_name_generator.dash"
 * }
 * @psalm-type SyliusLocaleConfig = array{
 *     driver?: scalar|Param|null, // Default: "doctrine/orm"
 *     locale?: scalar|Param|null, // Default: "en"
 *     resources?: array{
 *         locale?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Locale\\Model\\Locale"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Locale\\Model\\LocaleInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\LocaleBundle\\Form\\Type\\LocaleType"
 *             },
 *         },
 *     },
 * }
 * @psalm-type SyliusAttributeConfig = array{
 *     driver?: scalar|Param|null, // Default: "doctrine/orm"
 *     resources?: array<string, array{ // Default: []
 *         subject?: scalar|Param|null,
 *         attribute?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Attribute\\Model\\Attribute"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Attribute\\Model\\AttributeInterface"
 *                 controller?: scalar|Param|null,
 *                 repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\AttributeBundle\\Doctrine\\ORM\\AttributeRepository"
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\TranslatableFactory"
 *                 form?: scalar|Param|null,
 *             },
 *             translation?: array{
 *                 classes?: array{
 *                     model?: scalar|Param|null, // Default: "Sylius\\Component\\Attribute\\Model\\AttributeTranslation"
 *                     interface?: scalar|Param|null, // Default: "Sylius\\Component\\Attribute\\Model\\AttributeTranslationInterface"
 *                     controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                     repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\AttributeBundle\\Doctrine\\ORM\\AttributeTranslationRepository"
 *                     factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                     form?: scalar|Param|null,
 *                 },
 *             },
 *         },
 *         attribute_value?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null,
 *                 interface?: scalar|Param|null,
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\AttributeBundle\\Doctrine\\ORM\\AttributeValueRepository"
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null,
 *             },
 *         },
 *     }>,
 * }
 * @psalm-type SyliusTaxationConfig = array{
 *     driver?: scalar|Param|null, // Default: "doctrine/orm"
 *     resources?: array{
 *         tax_category?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Taxation\\Model\\TaxCategory"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Taxation\\Model\\TaxCategoryInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\TaxationBundle\\Form\\Type\\TaxCategoryType"
 *             },
 *         },
 *         tax_rate?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Taxation\\Model\\TaxRate"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Taxation\\Model\\TaxRateInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\TaxationBundle\\Form\\Type\\TaxRateType"
 *             },
 *         },
 *     },
 * }
 * @psalm-type SyliusMoneyConfig = array{
 *     locale?: scalar|Param|null, // Default: "en"
 *     currency?: scalar|Param|null, // Default: "USD"
 * }
 * @psalm-type SyliusOrderConfig = array{
 *     driver?: scalar|Param|null, // Default: "doctrine/orm"
 *     resources?: array{
 *         order?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Order\\Model\\Order"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Order\\Model\\OrderInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\OrderBundle\\Form\\Type\\OrderType"
 *             },
 *         },
 *         order_item?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Order\\Model\\OrderItem"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Order\\Model\\OrderItemInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\OrderBundle\\Form\\Type\\OrderItemType"
 *             },
 *         },
 *         order_item_unit?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Order\\Model\\OrderItemUnit"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Order\\Model\\OrderItemUnitInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Component\\Order\\Factory\\OrderItemUnitFactory"
 *             },
 *         },
 *         adjustment?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Order\\Model\\Adjustment"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Order\\Model\\AdjustmentInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *             },
 *         },
 *         order_sequence?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Order\\Model\\OrderSequence"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Order\\Model\\OrderSequenceInterface"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *             },
 *         },
 *     },
 *     expiration?: array{
 *         cart?: scalar|Param|null, // Default: "2 days"
 *         order?: scalar|Param|null, // Default: "5 days"
 *     },
 * }
 * @psalm-type SyliusProductConfig = array{
 *     driver?: scalar|Param|null, // Default: "doctrine/orm"
 *     resources?: array{
 *         product?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\Product"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Doctrine\\ORM\\ProductRepository"
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\TranslatableFactory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Form\\Type\\ProductType"
 *             },
 *             translation?: array{
 *                 classes?: array{
 *                     model?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductTranslation"
 *                     interface?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductTranslationInterface"
 *                     controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                     repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Doctrine\\ORM\\ProductTranslationRepository"
 *                     factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                     form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Form\\Type\\ProductTranslationType"
 *                 },
 *             },
 *         },
 *         product_variant?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductVariant"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductVariantInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Doctrine\\ORM\\ProductVariantRepository"
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\TranslatableFactory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Form\\Type\\ProductVariantType"
 *             },
 *             translation?: array{
 *                 classes?: array{
 *                     model?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductVariantTranslation"
 *                     interface?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductVariantTranslationInterface"
 *                     controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                     repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Doctrine\\ORM\\ProductVariantTranslationRepository"
 *                     factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                     form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Form\\Type\\ProductVariantTranslationType"
 *                 },
 *             },
 *         },
 *         product_option?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductOption"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductOptionInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Doctrine\\ORM\\ProductOptionRepository"
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\TranslatableFactory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Form\\Type\\ProductOptionType"
 *             },
 *             translation?: array{
 *                 classes?: array{
 *                     model?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductOptionTranslation"
 *                     interface?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductOptionTranslationInterface"
 *                     controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                     repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Doctrine\\ORM\\ProductOptionTranslationRepository"
 *                     factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                     form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Form\\Type\\ProductOptionTranslationType"
 *                 },
 *             },
 *         },
 *         product_option_value?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductOptionValue"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductOptionValueInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Doctrine\\ORM\\ProductOptionValueRepository"
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\TranslatableFactory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Form\\Type\\ProductOptionValueType"
 *             },
 *             translation?: array{
 *                 classes?: array{
 *                     model?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductOptionValueTranslation"
 *                     interface?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductOptionValueTranslationInterface"
 *                     controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                     repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Doctrine\\ORM\\ProductOptionValueTranslationRepository"
 *                     factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                     form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Form\\Type\\ProductOptionValueTranslationType"
 *                 },
 *             },
 *         },
 *         product_association?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductAssociation"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductAssociationInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Doctrine\\ORM\\ProductAssociationRepository"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Form\\Type\\ProductAssociationType"
 *             },
 *         },
 *         product_association_type?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductAssociationType"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductAssociationTypeInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\TranslatableFactory"
 *                 repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Doctrine\\ORM\\ProductAssociationTypeRepository"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Form\\Type\\ProductAssociationTypeType"
 *             },
 *             translation?: array{
 *                 classes?: array{
 *                     model?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductAssociationTypeTranslation"
 *                     interface?: scalar|Param|null, // Default: "Sylius\\Component\\Product\\Model\\ProductAssociationTypeTranslationInterface"
 *                     controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                     repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Doctrine\\ORM\\ProductAssociationTypeTranslationRepository"
 *                     factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                     form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ProductBundle\\Form\\Type\\ProductAssociationTypeTranslationType"
 *                 },
 *             },
 *         },
 *     },
 * }
 * @psalm-type SyliusTaxonomyConfig = array{
 *     driver?: scalar|Param|null, // Default: "doctrine/orm"
 *     resources?: array{
 *         taxon?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Taxonomy\\Model\\Taxon"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Taxonomy\\Model\\TaxonInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\TranslatableFactory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\TaxonomyBundle\\Form\\Type\\TaxonType"
 *             },
 *             translation?: array{
 *                 classes?: array{
 *                     model?: scalar|Param|null, // Default: "Sylius\\Component\\Taxonomy\\Model\\TaxonTranslation"
 *                     interface?: scalar|Param|null, // Default: "Sylius\\Component\\Taxonomy\\Model\\TaxonTranslationInterface"
 *                     controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                     repository?: scalar|Param|null,
 *                     factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                     form?: scalar|Param|null, // Default: "Sylius\\Bundle\\TaxonomyBundle\\Form\\Type\\TaxonTranslationType"
 *                 },
 *             },
 *         },
 *     },
 * }
 * @psalm-type SyliusCurrencyConfig = array{
 *     driver?: scalar|Param|null, // Default: "doctrine/orm"
 *     resources?: array{
 *         currency?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Currency\\Model\\Currency"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Currency\\Model\\CurrencyInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\CurrencyBundle\\Doctrine\\ORM\\CurrencyRepository"
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\CurrencyBundle\\Form\\Type\\CurrencyType"
 *             },
 *         },
 *         exchange_rate?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Currency\\Model\\ExchangeRate"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Currency\\Model\\ExchangeRateInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\CurrencyBundle\\Doctrine\\ORM\\ExchangeRateRepository"
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\CurrencyBundle\\Form\\Type\\ExchangeRateType"
 *             },
 *         },
 *     },
 * }
 * @psalm-type SyliusChannelConfig = array{
 *     driver?: scalar|Param|null, // Default: "doctrine/orm"
 *     debug?: bool|Param|null, // Default: null
 *     resources?: array{
 *         channel?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Channel\\Model\\Channel"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Channel\\Model\\ChannelInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ChannelBundle\\Form\\Type\\ChannelType"
 *             },
 *         },
 *     },
 * }
 * @psalm-type SyliusPromotionConfig = array{
 *     promotion_action?: array{
 *         validation_groups?: array<string, mixed>,
 *     },
 *     promotion_rule?: array{
 *         validation_groups?: array<string, mixed>,
 *     },
 *     catalog_promotion_action?: array{
 *         validation_groups?: array<string, mixed>,
 *     },
 *     catalog_promotion_scope?: array{
 *         validation_groups?: array<string, mixed>,
 *     },
 *     driver?: scalar|Param|null, // Default: "doctrine/orm"
 *     resources?: array{
 *         promotion_subject?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null,
 *             },
 *         },
 *         promotion?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\Promotion"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\PromotionInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\PromotionBundle\\Form\\Type\\PromotionType"
 *             },
 *             translation?: array{
 *                 classes?: array{
 *                     model?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\PromotionTranslation"
 *                     interface?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\PromotionTranslationInterface"
 *                     controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                     repository?: scalar|Param|null,
 *                     factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                     form?: scalar|Param|null, // Default: "Sylius\\Bundle\\PromotionBundle\\Form\\Type\\PromotionTranslationType"
 *                 },
 *             },
 *         },
 *         catalog_promotion?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\CatalogPromotion"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\CatalogPromotionInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\PromotionBundle\\Form\\Type\\CatalogPromotionType"
 *             },
 *             translation?: array{
 *                 classes?: array{
 *                     model?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\CatalogPromotionTranslation"
 *                     interface?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\CatalogPromotionTranslationInterface"
 *                     controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                     repository?: scalar|Param|null,
 *                     factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                     form?: scalar|Param|null, // Default: "Sylius\\Bundle\\PromotionBundle\\Form\\Type\\CatalogPromotionTranslationType"
 *                 },
 *             },
 *         },
 *         catalog_promotion_scope?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\CatalogPromotionScope"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\CatalogPromotionScopeInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Form\\Type\\DefaultResourceType"
 *             },
 *         },
 *         catalog_promotion_action?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\CatalogPromotionAction"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\CatalogPromotionActionInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Form\\Type\\DefaultResourceType"
 *             },
 *         },
 *         promotion_rule?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\PromotionRule"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\PromotionRuleInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\PromotionBundle\\Form\\Type\\PromotionRuleType"
 *             },
 *         },
 *         promotion_action?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\PromotionAction"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\PromotionActionInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\PromotionBundle\\Form\\Type\\PromotionActionType"
 *             },
 *         },
 *         promotion_coupon?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\PromotionCoupon"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Promotion\\Model\\PromotionCouponInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\PromotionBundle\\Controller\\PromotionCouponController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\PromotionBundle\\Form\\Type\\PromotionCouponType"
 *             },
 *         },
 *     },
 * }
 * @psalm-type SyliusPaymentConfig = array{
 *     driver?: scalar|Param|null, // Default: "doctrine/orm"
 *     encryption?: array{
 *         enabled?: bool|Param, // Default: true
 *         strict_mode?: bool|Param, // Default: false
 *         disabled_for_factories?: list<scalar|Param|null>,
 *         allowed_classes?: mixed, // Classes allowed during decryption (unserialize). Use "true" to allow all classes, "false" to allow none, or a list of class-strings to allow only specific ones. // Default: true
 *     },
 *     gateways?: array<string, scalar|Param|null>,
 *     gateway_config?: array{
 *         validation_groups?: array<string, mixed>,
 *     },
 *     payment_request?: array{
 *         states_to_be_cancelled_when_payment_method_changed?: list<scalar|Param|null>,
 *     },
 *     resources?: array{
 *         gateway_config?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Payment\\Model\\GatewayConfig"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Payment\\Model\\GatewayConfigInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\PaymentBundle\\Form\\Type\\GatewayConfigType"
 *             },
 *         },
 *         payment_method?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Payment\\Model\\PaymentMethod"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Payment\\Model\\PaymentMethodInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\PaymentBundle\\Doctrine\\ORM\\PaymentMethodRepository"
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\TranslatableFactory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\PaymentBundle\\Form\\Type\\PaymentMethodType"
 *             },
 *             translation?: array{
 *                 classes?: array{
 *                     model?: scalar|Param|null, // Default: "Sylius\\Component\\Payment\\Model\\PaymentMethodTranslation"
 *                     interface?: scalar|Param|null, // Default: "Sylius\\Component\\Payment\\Model\\PaymentMethodTranslationInterface"
 *                     controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                     repository?: scalar|Param|null,
 *                     factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                     form?: scalar|Param|null, // Default: "Sylius\\Bundle\\PaymentBundle\\Form\\Type\\PaymentMethodTranslationType"
 *                 },
 *             },
 *         },
 *         payment?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Payment\\Model\\Payment"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Payment\\Model\\PaymentInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\PaymentBundle\\Form\\Type\\PaymentType"
 *             },
 *         },
 *         payment_request?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Payment\\Model\\PaymentRequest"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Payment\\Model\\PaymentRequestInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\PaymentBundle\\Doctrine\\ORM\\PaymentRequestRepository"
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Component\\Payment\\Factory\\PaymentRequestFactory"
 *                 form?: scalar|Param|null, // Default: null
 *             },
 *         },
 *     },
 * }
 * @psalm-type SyliusCustomerConfig = array{
 *     driver?: scalar|Param|null, // Default: "doctrine/orm"
 *     resources?: array{
 *         customer?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Customer\\Model\\Customer"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Customer\\Model\\CustomerInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null,
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\CustomerBundle\\Form\\Type\\CustomerType"
 *             },
 *         },
 *         customer_group?: array{
 *             classes?: array{
 *                 model?: scalar|Param|null, // Default: "Sylius\\Component\\Customer\\Model\\CustomerGroup"
 *                 interface?: scalar|Param|null, // Default: "Sylius\\Component\\Customer\\Model\\CustomerGroupInterface"
 *                 controller?: scalar|Param|null, // Default: "Sylius\\Bundle\\ResourceBundle\\Controller\\ResourceController"
 *                 repository?: scalar|Param|null, // Default: "Sylius\\Bundle\\CustomerBundle\\Doctrine\\ORM\\CustomerGroupRepository"
 *                 factory?: scalar|Param|null, // Default: "Sylius\\Resource\\Factory\\Factory"
 *                 form?: scalar|Param|null, // Default: "Sylius\\Bundle\\CustomerBundle\\Form\\Type\\CustomerGroupType"
 *             },
 *         },
 *     },
 * }
 * @psalm-type AcseoTypesenseConfig = array{
 *     typesense?: array{ // Typesense server information
 *         url?: scalar|Param|null,
 *         key?: scalar|Param|null,
 *         collection_prefix?: scalar|Param|null,
 *     },
 *     collections?: array<string, array{ // Default: []
 *         collection_name?: scalar|Param|null,
 *         enable_nested_fields?: bool|Param,
 *         entity?: scalar|Param|null,
 *         fields?: list<array{ // Default: []
 *             entity_attribute?: scalar|Param|null,
 *             name?: scalar|Param|null,
 *             type?: scalar|Param|null,
 *             locale?: scalar|Param|null,
 *             facet?: bool|Param,
 *             infix?: bool|Param,
 *             optional?: bool|Param,
 *             sort?: bool|Param,
 *             collection_field?: scalar|Param|null,
 *             embed?: array{
 *                 from?: list<scalar|Param|null>,
 *                 model_config?: array{
 *                     model_name?: scalar|Param|null,
 *                     api_key?: scalar|Param|null,
 *                     url?: scalar|Param|null,
 *                 },
 *             },
 *         }>,
 *         default_sorting_field?: scalar|Param|null,
 *         finders?: array<string, array{ // Default: []
 *             finder_service?: scalar|Param|null,
 *             finder_parameters?: list<scalar|Param|null>,
 *         }>,
 *         token_separators?: list<scalar|Param|null>,
 *         symbols_to_index?: list<scalar|Param|null>,
 *     }>,
 * }
 * @psalm-type ApiPlatformConfig = array{
 *     title?: scalar|Param|null, // The title of the API. // Default: ""
 *     description?: scalar|Param|null, // The description of the API. // Default: ""
 *     version?: scalar|Param|null, // The version of the API. // Default: "0.0.0"
 *     show_webby?: bool|Param, // If true, show Webby on the documentation page // Default: true
 *     event_listeners_backward_compatibility_layer?: bool|Param|null, // If true API Platform uses Symfony event listeners instead of providers and processors. // Default: null
 *     use_deprecated_json_schema_type_factory?: bool|Param|null, // Use the deprecated type factory, this option will be removed in 4.0. // Default: null
 *     use_symfony_listeners?: bool|Param|null, // Uses Symfony event listeners instead of the ApiPlatform\Symfony\Controller\MainController. // Default: null
 *     name_converter?: scalar|Param|null, // Specify a name converter to use. // Default: null
 *     asset_package?: scalar|Param|null, // Specify an asset package name to use. // Default: null
 *     path_segment_name_generator?: scalar|Param|null, // Specify a path name generator to use. // Default: "api_platform.metadata.path_segment_name_generator.underscore"
 *     inflector?: scalar|Param|null, // Specify an inflector to use. // Default: "api_platform.metadata.inflector"
 *     validator?: array{
 *         serialize_payload_fields?: mixed, // Set to null to serialize all payload fields when a validation error is thrown, or set the fields you want to include explicitly. // Default: []
 *         query_parameter_validation?: bool|Param, // Default: true
 *         legacy_validation_exception?: bool|Param, // Uses the legacy "%s" instead of "%s". // Default: true
 *         legacy_query_parameter_validation?: bool|Param, // Use the legacy query validation system. // Default: true
 *     },
 *     eager_loading?: bool|array{
 *         enabled?: bool|Param, // Default: true
 *         fetch_partial?: bool|Param, // Fetch only partial data according to serialization groups. If enabled, Doctrine ORM entities will not work as expected if any of the other fields are used. // Default: false
 *         max_joins?: int|Param, // Max number of joined relations before EagerLoading throws a RuntimeException // Default: 30
 *         force_eager?: bool|Param, // Force join on every relation. If disabled, it will only join relations having the EAGER fetch mode. // Default: true
 *     },
 *     handle_symfony_errors?: bool|Param, // Allows to handle symfony exceptions. // Default: false
 *     enable_swagger?: bool|Param, // Enable the Swagger documentation and export. // Default: true
 *     enable_swagger_ui?: bool|Param, // Enable Swagger UI // Default: true
 *     enable_re_doc?: bool|Param, // Enable ReDoc // Default: true
 *     enable_entrypoint?: bool|Param, // Enable the entrypoint // Default: true
 *     enable_docs?: bool|Param, // Enable the docs // Default: true
 *     enable_profiler?: bool|Param, // Enable the data collector and the WebProfilerBundle integration. // Default: true
 *     keep_legacy_inflector?: bool|Param, // Keep doctrine/inflector instead of symfony/string to generate plurals for routes. // Default: true
 *     enable_link_security?: bool|Param, // Enable security for Links (sub resources) // Default: false
 *     collection?: array{
 *         exists_parameter_name?: scalar|Param|null, // The name of the query parameter to filter on nullable field values. // Default: "exists"
 *         order?: scalar|Param|null, // The default order of results. // Default: "ASC"
 *         order_parameter_name?: scalar|Param|null, // The name of the query parameter to order results. // Default: "order"
 *         order_nulls_comparison?: "nulls_smallest"|"nulls_largest"|"nulls_always_first"|"nulls_always_last"|Param|null, // The nulls comparison strategy. // Default: null
 *         pagination?: bool|array{
 *             enabled?: bool|Param, // Default: true
 *             page_parameter_name?: scalar|Param|null, // The default name of the parameter handling the page number. // Default: "page"
 *             enabled_parameter_name?: scalar|Param|null, // The name of the query parameter to enable or disable pagination. // Default: "pagination"
 *             items_per_page_parameter_name?: scalar|Param|null, // The name of the query parameter to set the number of items per page. // Default: "itemsPerPage"
 *             partial_parameter_name?: scalar|Param|null, // The name of the query parameter to enable or disable partial pagination. // Default: "partial"
 *         },
 *     },
 *     mapping?: array{
 *         paths?: list<scalar|Param|null>,
 *     },
 *     resource_class_directories?: list<scalar|Param|null>,
 *     serializer?: array{
 *         hydra_prefix?: bool|Param|null, // Use the "hydra:" prefix. // Default: null
 *     },
 *     doctrine?: bool|array{
 *         enabled?: bool|Param, // Default: true
 *     },
 *     doctrine_mongodb_odm?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *     },
 *     oauth?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         clientId?: scalar|Param|null, // The oauth client id. // Default: ""
 *         clientSecret?: scalar|Param|null, // The OAuth client secret. Never use this parameter in your production environment. It exposes crucial security information. This feature is intended for dev/test environments only. Enable "oauth.pkce" instead // Default: ""
 *         pkce?: bool|Param, // Enable the oauth PKCE. // Default: false
 *         type?: scalar|Param|null, // The oauth type. // Default: "oauth2"
 *         flow?: scalar|Param|null, // The oauth flow grant type. // Default: "application"
 *         tokenUrl?: scalar|Param|null, // The oauth token url. // Default: ""
 *         authorizationUrl?: scalar|Param|null, // The oauth authentication url. // Default: ""
 *         refreshUrl?: scalar|Param|null, // The oauth refresh url. // Default: ""
 *         scopes?: list<scalar|Param|null>,
 *     },
 *     graphql?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         default_ide?: scalar|Param|null, // Default: "graphiql"
 *         graphiql?: bool|array{
 *             enabled?: bool|Param, // Default: false
 *         },
 *         graphql_playground?: bool|array{
 *             enabled?: bool|Param, // Default: false
 *         },
 *         introspection?: bool|array{
 *             enabled?: bool|Param, // Default: true
 *         },
 *         nesting_separator?: scalar|Param|null, // The separator to use to filter nested fields. // Default: "_"
 *         collection?: array{
 *             pagination?: bool|array{
 *                 enabled?: bool|Param, // Default: true
 *             },
 *         },
 *     },
 *     swagger?: array{
 *         versions?: list<scalar|Param|null>,
 *         api_keys?: array<string, array{ // Default: []
 *             name?: scalar|Param|null, // The name of the header or query parameter containing the api key.
 *             type?: "query"|"header"|Param, // Whether the api key should be a query parameter or a header.
 *         }>,
 *         swagger_ui_extra_configuration?: mixed, // To pass extra configuration to Swagger UI, like docExpansion or filter. // Default: []
 *     },
 *     http_cache?: array{
 *         public?: bool|Param|null, // To make all responses public by default. // Default: null
 *         invalidation?: bool|array{ // Enable the tags-based cache invalidation system.
 *             enabled?: bool|Param, // Default: false
 *             varnish_urls?: list<scalar|Param|null>,
 *             urls?: list<scalar|Param|null>,
 *             scoped_clients?: list<scalar|Param|null>,
 *             max_header_length?: int|Param, // Max header length supported by the cache server. // Default: 7500
 *             request_options?: mixed, // To pass options to the client charged with the request. // Default: []
 *             purger?: scalar|Param|null, // Specify a purger to use (available values: "api_platform.http_cache.purger.varnish.ban", "api_platform.http_cache.purger.varnish.xkey", "api_platform.http_cache.purger.souin"). // Default: "api_platform.http_cache.purger.varnish"
 *             xkey?: array{ // Deprecated: The "xkey" configuration is deprecated, use your own purger to customize surrogate keys or the appropriate paramters.
 *                 glue?: scalar|Param|null, // xkey glue between keys // Default: " "
 *             },
 *         },
 *     },
 *     mercure?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         hub_url?: scalar|Param|null, // The URL sent in the Link HTTP header. If not set, will default to the URL for MercureBundle's default hub. // Default: null
 *         include_type?: bool|Param, // Always include @type in updates (including delete ones). // Default: false
 *     },
 *     messenger?: bool|array{
 *         enabled?: bool|Param, // Default: true
 *     },
 *     elasticsearch?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         hosts?: list<scalar|Param|null>,
 *         mapping?: array<string, array{ // Default: []
 *             index?: scalar|Param|null, // Default: null
 *             type?: scalar|Param|null, // Default: "_doc"
 *         }>,
 *     },
 *     openapi?: array{
 *         contact?: array{
 *             name?: scalar|Param|null, // The identifying name of the contact person/organization. // Default: null
 *             url?: scalar|Param|null, // The URL pointing to the contact information. MUST be in the format of a URL. // Default: null
 *             email?: scalar|Param|null, // The email address of the contact person/organization. MUST be in the format of an email address. // Default: null
 *         },
 *         termsOfService?: scalar|Param|null, // A URL to the Terms of Service for the API. MUST be in the format of a URL. // Default: null
 *         license?: array{
 *             name?: scalar|Param|null, // The license name used for the API. // Default: null
 *             url?: scalar|Param|null, // URL to the license used for the API. MUST be in the format of a URL. // Default: null
 *         },
 *         swagger_ui_extra_configuration?: mixed, // To pass extra configuration to Swagger UI, like docExpansion or filter. // Default: []
 *         overrideResponses?: bool|Param, // Whether API Platform adds automatic responses to the OpenAPI documentation. // Default: true
 *     },
 *     maker?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *     },
 *     exception_to_status?: array<string, int|Param>,
 *     formats?: array<string, array{ // Default: []
 *         mime_types?: list<scalar|Param|null>,
 *     }>,
 *     patch_formats?: array<string, array{ // Default: {"json":{"mime_types":["application/merge-patch+json"]}}
 *         mime_types?: list<scalar|Param|null>,
 *     }>,
 *     docs_formats?: array<string, array{ // Default: {"jsonopenapi":{"mime_types":["application/vnd.openapi+json"]},"yamlopenapi":{"mime_types":["application/vnd.openapi+yaml"]},"json":{"mime_types":["application/json"]},"jsonld":{"mime_types":["application/ld+json"]},"html":{"mime_types":["text/html"]}}
 *         mime_types?: list<scalar|Param|null>,
 *     }>,
 *     error_formats?: array<string, array{ // Default: {"jsonld":{"mime_types":["application/ld+json"]},"jsonproblem":{"mime_types":["application/problem+json"]},"json":{"mime_types":["application/problem+json","application/json"]}}
 *         mime_types?: list<scalar|Param|null>,
 *     }>,
 *     jsonschema_formats?: list<scalar|Param|null>,
 *     defaults?: array{
 *         uri_template?: mixed,
 *         short_name?: mixed,
 *         description?: mixed,
 *         types?: mixed,
 *         operations?: mixed,
 *         formats?: mixed,
 *         input_formats?: mixed,
 *         output_formats?: mixed,
 *         uri_variables?: mixed,
 *         route_prefix?: mixed,
 *         defaults?: mixed,
 *         requirements?: mixed,
 *         options?: mixed,
 *         stateless?: mixed,
 *         sunset?: mixed,
 *         accept_patch?: mixed,
 *         status?: mixed,
 *         host?: mixed,
 *         schemes?: mixed,
 *         condition?: mixed,
 *         controller?: mixed,
 *         class?: mixed,
 *         url_generation_strategy?: mixed,
 *         deprecation_reason?: mixed,
 *         headers?: mixed,
 *         cache_headers?: mixed,
 *         normalization_context?: mixed,
 *         denormalization_context?: mixed,
 *         collect_denormalization_errors?: mixed,
 *         hydra_context?: mixed,
 *         openapi_context?: mixed,
 *         openapi?: mixed,
 *         validation_context?: mixed,
 *         filters?: mixed,
 *         elasticsearch?: mixed,
 *         mercure?: mixed,
 *         messenger?: mixed,
 *         input?: mixed,
 *         output?: mixed,
 *         order?: mixed,
 *         fetch_partial?: mixed,
 *         force_eager?: mixed,
 *         pagination_client_enabled?: mixed,
 *         pagination_client_items_per_page?: mixed,
 *         pagination_client_partial?: mixed,
 *         pagination_via_cursor?: mixed,
 *         pagination_enabled?: mixed,
 *         pagination_fetch_join_collection?: mixed,
 *         pagination_use_output_walkers?: mixed,
 *         pagination_items_per_page?: mixed,
 *         pagination_maximum_items_per_page?: mixed,
 *         pagination_partial?: mixed,
 *         pagination_type?: mixed,
 *         security?: mixed,
 *         security_message?: mixed,
 *         security_post_denormalize?: mixed,
 *         security_post_denormalize_message?: mixed,
 *         security_post_validation?: mixed,
 *         security_post_validation_message?: mixed,
 *         composite_identifier?: mixed,
 *         exception_to_status?: mixed,
 *         query_parameter_validation_enabled?: mixed,
 *         links?: mixed,
 *         graph_ql_operations?: mixed,
 *         provider?: mixed,
 *         processor?: mixed,
 *         state_options?: mixed,
 *         parameters?: mixed,
 *         extra_properties?: mixed,
 *         route_name?: mixed,
 *         errors?: mixed,
 *         read?: mixed,
 *         deserialize?: mixed,
 *         validate?: mixed,
 *         write?: mixed,
 *         serialize?: mixed,
 *         priority?: mixed,
 *         name?: mixed,
 *         allow_create?: mixed,
 *         item_uri_template?: mixed,
 *         ...<string, mixed>
 *     },
 *     ...<string, mixed>
 * }
 * @psalm-type BabdevPagerfantaConfig = array{
 *     default_view?: scalar|Param|null, // Default: "default"
 *     default_sequential_view?: scalar|Param|null, // The view to render pagers which the default view cannot render (i.e. cursor pagers with a numbered view), defaults to the "<default_view>_sequential" view when one exists // Default: null
 *     default_twig_template?: scalar|Param|null, // Default: "@BabDevPagerfanta/default.html.twig"
 *     exceptions_strategy?: array{
 *         out_of_range_page?: "to_http_not_found"|"custom"|Param, // Default: "to_http_not_found"
 *         not_valid_current_page?: "to_http_not_found"|"custom"|Param, // Default: "to_http_not_found"
 *         invalid_cursor?: "to_http_bad_request"|"custom"|Param, // Default: "to_http_bad_request"
 *     },
 * }
 * @psalm-type DoctrineConfig = array{
 *     dbal?: array{
 *         default_connection?: scalar|Param|null,
 *         types?: array<string, Param|string|array{ // Default: []
 *             class?: scalar|Param|null,
 *             commented?: bool|Param, // Deprecated: The doctrine-bundle type commenting features were removed; the corresponding config parameter was deprecated in 2.0 and will be dropped in 3.0.
 *         }>,
 *         driver_schemes?: array<string, scalar|Param|null>,
 *         connections?: array<string, array{ // Default: []
 *             url?: scalar|Param|null, // A URL with connection information; any parameter value parsed from this string will override explicitly set parameters
 *             dbname?: scalar|Param|null,
 *             host?: scalar|Param|null, // Defaults to "localhost" at runtime.
 *             port?: scalar|Param|null, // Defaults to null at runtime.
 *             user?: scalar|Param|null, // Defaults to "root" at runtime.
 *             password?: scalar|Param|null, // Defaults to null at runtime.
 *             override_url?: bool|Param, // Deprecated: The "doctrine.dbal.override_url" configuration key is deprecated.
 *             dbname_suffix?: scalar|Param|null, // Adds the given suffix to the configured database name, this option has no effects for the SQLite platform
 *             application_name?: scalar|Param|null,
 *             charset?: scalar|Param|null,
 *             path?: scalar|Param|null,
 *             memory?: bool|Param,
 *             unix_socket?: scalar|Param|null, // The unix socket to use for MySQL
 *             persistent?: bool|Param, // True to use as persistent connection for the ibm_db2 driver
 *             protocol?: scalar|Param|null, // The protocol to use for the ibm_db2 driver (default to TCPIP if omitted)
 *             service?: bool|Param, // True to use SERVICE_NAME as connection parameter instead of SID for Oracle
 *             servicename?: scalar|Param|null, // Overrules dbname parameter if given and used as SERVICE_NAME or SID connection parameter for Oracle depending on the service parameter.
 *             sessionMode?: scalar|Param|null, // The session mode to use for the oci8 driver
 *             server?: scalar|Param|null, // The name of a running database server to connect to for SQL Anywhere.
 *             default_dbname?: scalar|Param|null, // Override the default database (postgres) to connect to for PostgreSQL connection.
 *             sslmode?: scalar|Param|null, // Determines whether or with what priority a SSL TCP/IP connection will be negotiated with the server for PostgreSQL.
 *             sslrootcert?: scalar|Param|null, // The name of a file containing SSL certificate authority (CA) certificate(s). If the file exists, the server's certificate will be verified to be signed by one of these authorities.
 *             sslcert?: scalar|Param|null, // The path to the SSL client certificate file for PostgreSQL.
 *             sslkey?: scalar|Param|null, // The path to the SSL client key file for PostgreSQL.
 *             sslcrl?: scalar|Param|null, // The file name of the SSL certificate revocation list for PostgreSQL.
 *             pooled?: bool|Param, // True to use a pooled server with the oci8/pdo_oracle driver
 *             MultipleActiveResultSets?: bool|Param, // Configuring MultipleActiveResultSets for the pdo_sqlsrv driver
 *             use_savepoints?: bool|Param, // Use savepoints for nested transactions
 *             instancename?: scalar|Param|null, // Optional parameter, complete whether to add the INSTANCE_NAME parameter in the connection. It is generally used to connect to an Oracle RAC server to select the name of a particular instance.
 *             connectstring?: scalar|Param|null, // Complete Easy Connect connection descriptor, see https://docs.oracle.com/database/121/NETAG/naming.htm.When using this option, you will still need to provide the user and password parameters, but the other parameters will no longer be used. Note that when using this parameter, the getHost and getPort methods from Doctrine\DBAL\Connection will no longer function as expected.
 *             driver?: scalar|Param|null, // Default: "pdo_mysql"
 *             platform_service?: scalar|Param|null, // Deprecated: The "platform_service" configuration key is deprecated since doctrine-bundle 2.9. DBAL 4 will not support setting a custom platform via connection params anymore.
 *             auto_commit?: bool|Param,
 *             schema_filter?: scalar|Param|null,
 *             logging?: bool|Param, // Default: true
 *             profiling?: bool|Param, // Default: true
 *             profiling_collect_backtrace?: bool|Param, // Enables collecting backtraces when profiling is enabled // Default: false
 *             profiling_collect_schema_errors?: bool|Param, // Enables collecting schema errors when profiling is enabled // Default: true
 *             disable_type_comments?: bool|Param,
 *             server_version?: scalar|Param|null,
 *             idle_connection_ttl?: int|Param, // Default: 600
 *             driver_class?: scalar|Param|null,
 *             wrapper_class?: scalar|Param|null,
 *             keep_slave?: bool|Param, // Deprecated: The "keep_slave" configuration key is deprecated since doctrine-bundle 2.2. Use the "keep_replica" configuration key instead.
 *             keep_replica?: bool|Param,
 *             options?: array<string, mixed>,
 *             mapping_types?: array<string, scalar|Param|null>,
 *             default_table_options?: array<string, scalar|Param|null>,
 *             schema_manager_factory?: scalar|Param|null, // Default: "doctrine.dbal.legacy_schema_manager_factory"
 *             result_cache?: scalar|Param|null,
 *             slaves?: array<string, array{ // Default: []
 *                 url?: scalar|Param|null, // A URL with connection information; any parameter value parsed from this string will override explicitly set parameters
 *                 dbname?: scalar|Param|null,
 *                 host?: scalar|Param|null, // Defaults to "localhost" at runtime.
 *                 port?: scalar|Param|null, // Defaults to null at runtime.
 *                 user?: scalar|Param|null, // Defaults to "root" at runtime.
 *                 password?: scalar|Param|null, // Defaults to null at runtime.
 *                 override_url?: bool|Param, // Deprecated: The "doctrine.dbal.override_url" configuration key is deprecated.
 *                 dbname_suffix?: scalar|Param|null, // Adds the given suffix to the configured database name, this option has no effects for the SQLite platform
 *                 application_name?: scalar|Param|null,
 *                 charset?: scalar|Param|null,
 *                 path?: scalar|Param|null,
 *                 memory?: bool|Param,
 *                 unix_socket?: scalar|Param|null, // The unix socket to use for MySQL
 *                 persistent?: bool|Param, // True to use as persistent connection for the ibm_db2 driver
 *                 protocol?: scalar|Param|null, // The protocol to use for the ibm_db2 driver (default to TCPIP if omitted)
 *                 service?: bool|Param, // True to use SERVICE_NAME as connection parameter instead of SID for Oracle
 *                 servicename?: scalar|Param|null, // Overrules dbname parameter if given and used as SERVICE_NAME or SID connection parameter for Oracle depending on the service parameter.
 *                 sessionMode?: scalar|Param|null, // The session mode to use for the oci8 driver
 *                 server?: scalar|Param|null, // The name of a running database server to connect to for SQL Anywhere.
 *                 default_dbname?: scalar|Param|null, // Override the default database (postgres) to connect to for PostgreSQL connection.
 *                 sslmode?: scalar|Param|null, // Determines whether or with what priority a SSL TCP/IP connection will be negotiated with the server for PostgreSQL.
 *                 sslrootcert?: scalar|Param|null, // The name of a file containing SSL certificate authority (CA) certificate(s). If the file exists, the server's certificate will be verified to be signed by one of these authorities.
 *                 sslcert?: scalar|Param|null, // The path to the SSL client certificate file for PostgreSQL.
 *                 sslkey?: scalar|Param|null, // The path to the SSL client key file for PostgreSQL.
 *                 sslcrl?: scalar|Param|null, // The file name of the SSL certificate revocation list for PostgreSQL.
 *                 pooled?: bool|Param, // True to use a pooled server with the oci8/pdo_oracle driver
 *                 MultipleActiveResultSets?: bool|Param, // Configuring MultipleActiveResultSets for the pdo_sqlsrv driver
 *                 use_savepoints?: bool|Param, // Use savepoints for nested transactions
 *                 instancename?: scalar|Param|null, // Optional parameter, complete whether to add the INSTANCE_NAME parameter in the connection. It is generally used to connect to an Oracle RAC server to select the name of a particular instance.
 *                 connectstring?: scalar|Param|null, // Complete Easy Connect connection descriptor, see https://docs.oracle.com/database/121/NETAG/naming.htm.When using this option, you will still need to provide the user and password parameters, but the other parameters will no longer be used. Note that when using this parameter, the getHost and getPort methods from Doctrine\DBAL\Connection will no longer function as expected.
 *                 ...<string, mixed>
 *             }>,
 *             replicas?: array<string, array{ // Default: []
 *                 url?: scalar|Param|null, // A URL with connection information; any parameter value parsed from this string will override explicitly set parameters
 *                 dbname?: scalar|Param|null,
 *                 host?: scalar|Param|null, // Defaults to "localhost" at runtime.
 *                 port?: scalar|Param|null, // Defaults to null at runtime.
 *                 user?: scalar|Param|null, // Defaults to "root" at runtime.
 *                 password?: scalar|Param|null, // Defaults to null at runtime.
 *                 override_url?: bool|Param, // Deprecated: The "doctrine.dbal.override_url" configuration key is deprecated.
 *                 dbname_suffix?: scalar|Param|null, // Adds the given suffix to the configured database name, this option has no effects for the SQLite platform
 *                 application_name?: scalar|Param|null,
 *                 charset?: scalar|Param|null,
 *                 path?: scalar|Param|null,
 *                 memory?: bool|Param,
 *                 unix_socket?: scalar|Param|null, // The unix socket to use for MySQL
 *                 persistent?: bool|Param, // True to use as persistent connection for the ibm_db2 driver
 *                 protocol?: scalar|Param|null, // The protocol to use for the ibm_db2 driver (default to TCPIP if omitted)
 *                 service?: bool|Param, // True to use SERVICE_NAME as connection parameter instead of SID for Oracle
 *                 servicename?: scalar|Param|null, // Overrules dbname parameter if given and used as SERVICE_NAME or SID connection parameter for Oracle depending on the service parameter.
 *                 sessionMode?: scalar|Param|null, // The session mode to use for the oci8 driver
 *                 server?: scalar|Param|null, // The name of a running database server to connect to for SQL Anywhere.
 *                 default_dbname?: scalar|Param|null, // Override the default database (postgres) to connect to for PostgreSQL connection.
 *                 sslmode?: scalar|Param|null, // Determines whether or with what priority a SSL TCP/IP connection will be negotiated with the server for PostgreSQL.
 *                 sslrootcert?: scalar|Param|null, // The name of a file containing SSL certificate authority (CA) certificate(s). If the file exists, the server's certificate will be verified to be signed by one of these authorities.
 *                 sslcert?: scalar|Param|null, // The path to the SSL client certificate file for PostgreSQL.
 *                 sslkey?: scalar|Param|null, // The path to the SSL client key file for PostgreSQL.
 *                 sslcrl?: scalar|Param|null, // The file name of the SSL certificate revocation list for PostgreSQL.
 *                 pooled?: bool|Param, // True to use a pooled server with the oci8/pdo_oracle driver
 *                 MultipleActiveResultSets?: bool|Param, // Configuring MultipleActiveResultSets for the pdo_sqlsrv driver
 *                 use_savepoints?: bool|Param, // Use savepoints for nested transactions
 *                 instancename?: scalar|Param|null, // Optional parameter, complete whether to add the INSTANCE_NAME parameter in the connection. It is generally used to connect to an Oracle RAC server to select the name of a particular instance.
 *                 connectstring?: scalar|Param|null, // Complete Easy Connect connection descriptor, see https://docs.oracle.com/database/121/NETAG/naming.htm.When using this option, you will still need to provide the user and password parameters, but the other parameters will no longer be used. Note that when using this parameter, the getHost and getPort methods from Doctrine\DBAL\Connection will no longer function as expected.
 *                 ...<string, mixed>
 *             }>,
 *             ...<string, mixed>
 *         }>,
 *         ...<string, mixed>
 *     },
 *     orm?: array{
 *         default_entity_manager?: scalar|Param|null,
 *         auto_generate_proxy_classes?: scalar|Param|null, // Auto generate mode possible values are: "NEVER", "ALWAYS", "FILE_NOT_EXISTS", "EVAL", "FILE_NOT_EXISTS_OR_CHANGED", this option is ignored when the "enable_native_lazy_objects" option is true // Default: false
 *         enable_lazy_ghost_objects?: bool|Param, // Enables the new implementation of proxies based on lazy ghosts instead of using the legacy implementation // Default: false
 *         enable_native_lazy_objects?: bool|Param, // Enables the new native implementation of PHP lazy objects instead of generated proxies // Default: false
 *         proxy_dir?: scalar|Param|null, // Configures the path where generated proxy classes are saved when using non-native lazy objects, this option is ignored when the "enable_native_lazy_objects" option is true // Default: "%kernel.build_dir%/doctrine/orm/Proxies"
 *         proxy_namespace?: scalar|Param|null, // Defines the root namespace for generated proxy classes when using non-native lazy objects, this option is ignored when the "enable_native_lazy_objects" option is true // Default: "Proxies"
 *         controller_resolver?: bool|array{
 *             enabled?: bool|Param, // Default: true
 *             auto_mapping?: bool|Param|null, // Set to false to disable using route placeholders as lookup criteria when the primary key doesn't match the argument name // Default: null
 *             evict_cache?: bool|Param, // Set to true to fetch the entity from the database instead of using the cache, if any // Default: false
 *         },
 *         entity_managers?: array<string, array{ // Default: []
 *             query_cache_driver?: Param|string|array{
 *                 type?: scalar|Param|null, // Default: null
 *                 id?: scalar|Param|null,
 *                 pool?: scalar|Param|null,
 *             },
 *             metadata_cache_driver?: Param|string|array{
 *                 type?: scalar|Param|null, // Default: null
 *                 id?: scalar|Param|null,
 *                 pool?: scalar|Param|null,
 *             },
 *             result_cache_driver?: Param|string|array{
 *                 type?: scalar|Param|null, // Default: null
 *                 id?: scalar|Param|null,
 *                 pool?: scalar|Param|null,
 *             },
 *             entity_listeners?: array{
 *                 entities?: array<string, array{ // Default: []
 *                     listeners?: array<string, array{ // Default: []
 *                         events?: list<array{ // Default: []
 *                             type?: scalar|Param|null,
 *                             method?: scalar|Param|null, // Default: null
 *                         }>,
 *                     }>,
 *                 }>,
 *                 ...<string, mixed>
 *             },
 *             connection?: scalar|Param|null,
 *             class_metadata_factory_name?: scalar|Param|null, // Default: "Doctrine\\ORM\\Mapping\\ClassMetadataFactory"
 *             default_repository_class?: scalar|Param|null, // Default: "Doctrine\\ORM\\EntityRepository"
 *             auto_mapping?: scalar|Param|null, // Default: false
 *             naming_strategy?: scalar|Param|null, // Default: "doctrine.orm.naming_strategy.default"
 *             quote_strategy?: scalar|Param|null, // Default: "doctrine.orm.quote_strategy.default"
 *             typed_field_mapper?: scalar|Param|null, // Default: "doctrine.orm.typed_field_mapper.default"
 *             entity_listener_resolver?: scalar|Param|null, // Default: null
 *             fetch_mode_subselect_batch_size?: scalar|Param|null,
 *             repository_factory?: scalar|Param|null, // Default: "doctrine.orm.container_repository_factory"
 *             schema_ignore_classes?: list<scalar|Param|null>,
 *             report_fields_where_declared?: bool|Param, // Set to "true" to opt-in to the new mapping driver mode that was added in Doctrine ORM 2.16 and will be mandatory in ORM 3.0. See https://github.com/doctrine/orm/pull/10455. // Default: false
 *             validate_xml_mapping?: bool|Param, // Set to "true" to opt-in to the new mapping driver mode that was added in Doctrine ORM 2.14. See https://github.com/doctrine/orm/pull/6728. // Default: false
 *             second_level_cache?: array{
 *                 region_cache_driver?: Param|string|array{
 *                     type?: scalar|Param|null, // Default: null
 *                     id?: scalar|Param|null,
 *                     pool?: scalar|Param|null,
 *                 },
 *                 region_lock_lifetime?: scalar|Param|null, // Default: 60
 *                 log_enabled?: bool|Param, // Default: true
 *                 region_lifetime?: scalar|Param|null, // Default: 3600
 *                 enabled?: bool|Param, // Default: true
 *                 factory?: scalar|Param|null,
 *                 regions?: array<string, array{ // Default: []
 *                     cache_driver?: Param|string|array{
 *                         type?: scalar|Param|null, // Default: null
 *                         id?: scalar|Param|null,
 *                         pool?: scalar|Param|null,
 *                     },
 *                     lock_path?: scalar|Param|null, // Default: "%kernel.cache_dir%/doctrine/orm/slc/filelock"
 *                     lock_lifetime?: scalar|Param|null, // Default: 60
 *                     type?: scalar|Param|null, // Default: "default"
 *                     lifetime?: scalar|Param|null, // Default: 0
 *                     service?: scalar|Param|null,
 *                     name?: scalar|Param|null,
 *                 }>,
 *                 loggers?: array<string, array{ // Default: []
 *                     name?: scalar|Param|null,
 *                     service?: scalar|Param|null,
 *                 }>,
 *             },
 *             hydrators?: array<string, scalar|Param|null>,
 *             mappings?: array<string, Param|bool|string|array{ // Default: []
 *                 mapping?: scalar|Param|null, // Default: true
 *                 type?: scalar|Param|null,
 *                 dir?: scalar|Param|null,
 *                 alias?: scalar|Param|null,
 *                 prefix?: scalar|Param|null,
 *                 is_bundle?: bool|Param,
 *             }>,
 *             dql?: array{
 *                 string_functions?: array<string, scalar|Param|null>,
 *                 numeric_functions?: array<string, scalar|Param|null>,
 *                 datetime_functions?: array<string, scalar|Param|null>,
 *             },
 *             filters?: array<string, Param|string|array{ // Default: []
 *                 class?: scalar|Param|null,
 *                 enabled?: bool|Param, // Default: false
 *                 parameters?: array<string, mixed>,
 *                 ...<string, mixed>
 *             }>,
 *             identity_generation_preferences?: array<string, scalar|Param|null>,
 *         }>,
 *         resolve_target_entities?: array<string, scalar|Param|null>,
 *         ...<string, mixed>
 *     },
 * }
 * @psalm-type CraueConfigConfig = array{
 *     db_driver?: "doctrine_orm"|Param, // Default: "doctrine_orm"
 *     entity_manager?: scalar|Param|null, // Default: "default"
 *     entity_name?: scalar|Param|null, // Default: "Craue\\ConfigBundle\\Entity\\Setting"
 * }
 * @psalm-type DoctrineMigrationsConfig = array{
 *     enable_service_migrations?: bool|Param, // Whether to enable fetching migrations from the service container. // Default: false
 *     migrations_paths?: array<string, scalar|Param|null>,
 *     services?: array<string, scalar|Param|null>,
 *     factories?: array<string, scalar|Param|null>,
 *     storage?: array{ // Storage to use for migration status metadata.
 *         table_storage?: array{ // The default metadata storage, implemented as a table in the database.
 *             table_name?: scalar|Param|null, // Default: null
 *             version_column_name?: scalar|Param|null, // Default: null
 *             version_column_length?: scalar|Param|null, // Default: null
 *             executed_at_column_name?: scalar|Param|null, // Default: null
 *             execution_time_column_name?: scalar|Param|null, // Default: null
 *         },
 *     },
 *     migrations?: list<scalar|Param|null>,
 *     connection?: scalar|Param|null, // Connection name to use for the migrations database. // Default: null
 *     em?: scalar|Param|null, // Entity manager name to use for the migrations database (available when doctrine/orm is installed). // Default: null
 *     all_or_nothing?: scalar|Param|null, // Run all migrations in a transaction. // Default: false
 *     check_database_platform?: scalar|Param|null, // Adds an extra check in the generated migrations to allow execution only on the same platform as they were initially generated on. // Default: true
 *     custom_template?: scalar|Param|null, // Custom template path for generated migration classes. // Default: null
 *     organize_migrations?: scalar|Param|null, // Organize migrations mode. Possible values are: "BY_YEAR", "BY_YEAR_AND_MONTH", false // Default: false
 *     enable_profiler?: bool|Param, // Whether or not to enable the profiler collector to calculate and visualize migration status. This adds some queries overhead. // Default: false
 *     transactional?: bool|Param, // Whether or not to wrap migrations in a single transaction. // Default: true
 * }
 * @psalm-type FosJsRoutingConfig = array{
 *     serializer?: scalar|Param|null,
 *     routes_to_expose?: list<scalar|Param|null>,
 *     router?: scalar|Param|null, // Default: "router"
 *     request_context_base_url?: scalar|Param|null, // Default: null
 *     cache_control?: array{
 *         public?: bool|Param, // Default: false
 *         expires?: scalar|Param|null, // Default: null
 *         maxage?: scalar|Param|null, // Default: null
 *         smaxage?: scalar|Param|null, // Default: null
 *         vary?: list<scalar|Param|null>,
 *     },
 * }
 * @psalm-type FosRestConfig = array{
 *     disable_csrf_role?: scalar|Param|null, // Default: null
 *     unauthorized_challenge?: scalar|Param|null, // Default: null
 *     param_fetcher_listener?: Param|bool|string|array{
 *         enabled?: bool|Param, // Default: false
 *         force?: bool|Param, // Default: false
 *         service?: scalar|Param|null, // Default: null
 *     },
 *     cache_dir?: scalar|Param|null, // Default: "%kernel.cache_dir%/fos_rest"
 *     allowed_methods_listener?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         service?: scalar|Param|null, // Default: null
 *     },
 *     routing_loader?: bool|Param, // Default: false
 *     body_converter?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         validate?: scalar|Param|null, // Default: false
 *         validation_errors_argument?: scalar|Param|null, // Default: "validationErrors"
 *     },
 *     service?: array{
 *         serializer?: scalar|Param|null, // Default: null
 *         view_handler?: scalar|Param|null, // Default: "fos_rest.view_handler.default"
 *         validator?: scalar|Param|null, // Default: "validator"
 *     },
 *     serializer?: array{
 *         version?: scalar|Param|null, // Default: null
 *         groups?: list<scalar|Param|null>,
 *         serialize_null?: bool|Param, // Default: false
 *     },
 *     zone?: list<array{ // Default: []
 *         path?: scalar|Param|null, // use the urldecoded format // Default: null
 *         host?: scalar|Param|null, // Default: null
 *         methods?: Param|string|list<scalar|Param|null>,
 *         ips?: Param|string|list<scalar|Param|null>,
 *     }>,
 *     view?: array{
 *         mime_types?: bool|array{
 *             enabled?: bool|Param, // Default: false
 *             service?: scalar|Param|null, // Default: null
 *             formats?: array<string, Param|string|list<scalar|Param|null>>,
 *         },
 *         formats?: array<string, bool|Param>,
 *         view_response_listener?: Param|bool|string|array{
 *             enabled?: bool|Param, // Default: false
 *             force?: bool|Param, // Default: false
 *             service?: scalar|Param|null, // Default: null
 *         },
 *         failed_validation?: scalar|Param|null, // Default: 400
 *         empty_content?: scalar|Param|null, // Default: 204
 *         serialize_null?: bool|Param, // Default: false
 *         jsonp_handler?: array{
 *             callback_param?: scalar|Param|null, // Default: "callback"
 *             mime_type?: scalar|Param|null, // Default: "application/javascript+jsonp"
 *         },
 *     },
 *     exception?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         map_exception_codes?: bool|Param, // Enables an event listener that maps exception codes to response status codes based on the map configured with the "fos_rest.exception.codes" option. // Default: false
 *         exception_listener?: bool|Param, // Default: false
 *         serialize_exceptions?: bool|Param, // Default: false
 *         flatten_exception_format?: "legacy"|"rfc7807"|Param, // Default: "legacy"
 *         serializer_error_renderer?: bool|Param, // Default: false
 *         codes?: array<string, int|Param>,
 *         messages?: array<string, bool|Param>,
 *         debug?: bool|Param, // Default: true
 *     },
 *     body_listener?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         service?: scalar|Param|null, // Default: null
 *         default_format?: scalar|Param|null, // Default: null
 *         throw_exception_on_unsupported_content_type?: bool|Param, // Default: false
 *         decoders?: array<string, scalar|Param|null>,
 *         array_normalizer?: Param|string|array{
 *             service?: scalar|Param|null, // Default: null
 *             forms?: bool|Param, // Default: false
 *         },
 *     },
 *     format_listener?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         service?: scalar|Param|null, // Default: null
 *         rules?: list<array{ // Default: []
 *             path?: scalar|Param|null, // URL path info // Default: null
 *             host?: scalar|Param|null, // URL host name // Default: null
 *             methods?: mixed, // Method for URL // Default: null
 *             attributes?: array<string, mixed>,
 *             stop?: bool|Param, // Default: false
 *             prefer_extension?: bool|Param, // Default: true
 *             fallback_format?: scalar|Param|null, // Default: "html"
 *             priorities?: Param|string|list<scalar|Param|null>,
 *         }>,
 *         ...<string, mixed>
 *     },
 *     versioning?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         default_version?: scalar|Param|null, // Default: null
 *         resolvers?: array{
 *             query?: bool|array{
 *                 enabled?: bool|Param, // Default: true
 *                 parameter_name?: scalar|Param|null, // Default: "version"
 *             },
 *             custom_header?: bool|array{
 *                 enabled?: bool|Param, // Default: true
 *                 header_name?: scalar|Param|null, // Default: "X-Accept-Version"
 *             },
 *             media_type?: bool|array{
 *                 enabled?: bool|Param, // Default: true
 *                 regex?: scalar|Param|null, // Default: "/(v|version)=(?P<version>[0-9\\.]+)/"
 *             },
 *         },
 *         guessing_order?: list<scalar|Param|null>,
 *     },
 * }
 * @psalm-type LexikJwtAuthenticationConfig = array{
 *     public_key?: scalar|Param|null, // The key used to sign tokens (useless for HMAC). If not set, the key will be automatically computed from the secret key. // Default: null
 *     additional_public_keys?: list<scalar|Param|null>,
 *     secret_key?: scalar|Param|null, // The key used to sign tokens. It can be a raw secret (for HMAC), a raw RSA/ECDSA key or the path to a file itself being plaintext or PEM. // Default: null
 *     pass_phrase?: scalar|Param|null, // The key passphrase (useless for HMAC) // Default: ""
 *     token_ttl?: scalar|Param|null, // Default: 3600
 *     allow_no_expiration?: bool|Param, // Allow tokens without "exp" claim (i.e. indefinitely valid, no lifetime) to be considered valid. Caution: usage of this should be rare. // Default: false
 *     clock_skew?: scalar|Param|null, // Default: 0
 *     encoder?: array{
 *         service?: scalar|Param|null, // Default: "lexik_jwt_authentication.encoder.lcobucci"
 *         signature_algorithm?: scalar|Param|null, // Default: "RS256"
 *     },
 *     user_id_claim?: scalar|Param|null, // Default: "username"
 *     token_extractors?: array{
 *         authorization_header?: bool|array{
 *             enabled?: bool|Param, // Default: true
 *             prefix?: scalar|Param|null, // Default: "Bearer"
 *             name?: scalar|Param|null, // Default: "Authorization"
 *         },
 *         cookie?: bool|array{
 *             enabled?: bool|Param, // Default: false
 *             name?: scalar|Param|null, // Default: "BEARER"
 *         },
 *         query_parameter?: bool|array{
 *             enabled?: bool|Param, // Default: false
 *             name?: scalar|Param|null, // Default: "bearer"
 *         },
 *         split_cookie?: bool|array{
 *             enabled?: bool|Param, // Default: false
 *             cookies?: list<scalar|Param|null>,
 *         },
 *     },
 *     remove_token_from_body_when_cookies_used?: scalar|Param|null, // Default: true
 *     set_cookies?: array<string, array{ // Default: []
 *         lifetime?: scalar|Param|null, // The cookie lifetime. If null, the "token_ttl" option value will be used // Default: null
 *         samesite?: "none"|"lax"|"strict"|Param, // Default: "lax"
 *         path?: scalar|Param|null, // Default: "/"
 *         domain?: scalar|Param|null, // Default: null
 *         secure?: scalar|Param|null, // Default: true
 *         httpOnly?: scalar|Param|null, // Default: true
 *         partitioned?: scalar|Param|null, // Default: false
 *         split?: list<scalar|Param|null>,
 *     }>,
 *     api_platform?: bool|array{ // API Platform compatibility: add check_path in OpenAPI documentation.
 *         enabled?: bool|Param, // Default: false
 *         check_path?: scalar|Param|null, // The login check path to add in OpenAPI. // Default: null
 *         username_path?: scalar|Param|null, // The path to the username in the JSON body. // Default: null
 *         password_path?: scalar|Param|null, // The path to the password in the JSON body. // Default: null
 *     },
 *     access_token_issuance?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         signature?: array{
 *             algorithm?: scalar|Param|null, // The algorithm use to sign the access tokens.
 *             key?: scalar|Param|null, // The signature key. It shall be JWK encoded.
 *         },
 *         encryption?: bool|array{
 *             enabled?: bool|Param, // Default: false
 *             key_encryption_algorithm?: scalar|Param|null, // The key encryption algorithm is used to encrypt the token.
 *             content_encryption_algorithm?: scalar|Param|null, // The key encryption algorithm is used to encrypt the token.
 *             key?: scalar|Param|null, // The encryption key. It shall be JWK encoded.
 *         },
 *     },
 *     access_token_verification?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         signature?: array{
 *             header_checkers?: list<scalar|Param|null>,
 *             claim_checkers?: list<scalar|Param|null>,
 *             mandatory_claims?: list<scalar|Param|null>,
 *             allowed_algorithms?: list<scalar|Param|null>,
 *             keyset?: scalar|Param|null, // The signature keyset. It shall be JWKSet encoded.
 *         },
 *         encryption?: bool|array{
 *             enabled?: bool|Param, // Default: false
 *             continue_on_decryption_failure?: bool|Param, // If enable, non-encrypted tokens or tokens that failed during decryption or verification processes are accepted. // Default: false
 *             header_checkers?: list<scalar|Param|null>,
 *             allowed_key_encryption_algorithms?: list<scalar|Param|null>,
 *             allowed_content_encryption_algorithms?: list<scalar|Param|null>,
 *             keyset?: scalar|Param|null, // The encryption keyset. It shall be JWKSet encoded.
 *         },
 *     },
 *     blocklist_token?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         cache?: scalar|Param|null, // Storage to track blocked tokens // Default: "cache.app"
 *     },
 * }
 * @psalm-type GesdinetJwtRefreshTokenConfig = array{
 *     ttl?: int|Param, // The default TTL for all authenticators. // Default: 2592000
 *     ttl_update?: bool|Param, // The default update TTL flag for all authenticators. // Default: false
 *     firewall?: scalar|Param|null, // Deprecated: The "firewall" node is deprecated without replacement. // Default: "api"
 *     user_provider?: scalar|Param|null, // Deprecated: The "user_provider" node is deprecated without replacement. // Default: null
 *     user_identity_field?: scalar|Param|null, // Deprecated: The "user_identity_field" node is deprecated without replacement. // Default: "username"
 *     manager_type?: scalar|Param|null, // Set the type of object manager to use (default: orm) // Default: "orm"
 *     refresh_token_class?: scalar|Param|null, // Set the refresh token class to use (default: Gesdinet\JWTRefreshTokenBundle\Entity\RefreshToken) // Default: null
 *     object_manager?: scalar|Param|null, // Set the object manager to use (default: doctrine.orm.entity_manager) // Default: null
 *     user_checker?: scalar|Param|null, // Deprecated: The "user_checker" node is deprecated without replacement. // Default: "security.user_checker"
 *     refresh_token_entity?: scalar|Param|null, // Deprecated: The "refresh_token_entity" node is deprecated, use the "refresh_token_class" node instead. // Set the refresh token class to use (default: Gesdinet\JWTRefreshTokenBundle\Entity\RefreshToken) // Default: null
 *     entity_manager?: scalar|Param|null, // Deprecated: The "entity_manager" node is deprecated, use the "object_manager" node instead. // Set the entity manager to use // Default: null
 *     single_use?: scalar|Param|null, // When true, generate a new refresh token on consumption (deleting the old one) // Default: false
 *     token_parameter_name?: scalar|Param|null, // The default request parameter name containing the refresh token for all authenticators. // Default: "refresh_token"
 *     doctrine_mappings?: bool|Param, // Deprecated: The "doctrine_mappings" node is deprecated without replacement. // When true, resolving of Doctrine mapping is done automatically to use either ORM or ODM object manager // Default: true
 *     cookie?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         same_site?: "none"|"lax"|"strict"|Param, // Default: "lax"
 *         path?: scalar|Param|null, // Default: "/"
 *         domain?: scalar|Param|null, // Default: null
 *         http_only?: scalar|Param|null, // Default: true
 *         secure?: scalar|Param|null, // Default: true
 *         partitioned?: scalar|Param|null, // Default: false
 *         remove_token_from_body?: scalar|Param|null, // Default: true
 *     },
 *     logout_firewall?: scalar|Param|null, // Name of the firewall that triggers the logout event to hook into (default: api) // Default: "api"
 *     return_expiration?: scalar|Param|null, // When true, the response will include the token expiration timestamp // Default: false
 *     return_expiration_parameter_name?: scalar|Param|null, // The default response parameter name containing the refresh token expiration timestamp // Default: "refresh_token_expiration"
 * }
 * @psalm-type NelmioAliceConfig = array{
 *     locale?: scalar|Param|null, // Default locale for the Faker Generator // Default: "en_US"
 *     seed?: scalar|Param|null, // Value used make sure Faker generates data consistently across runs, set to null to disable. // Default: 1
 *     functions_blacklist?: list<scalar|Param|null>,
 *     loading_limit?: int|Param, // Alice may do some recursion to resolve certain values. This parameter defines a limit which will stop the resolution once reached. // Default: 5
 *     max_unique_values_retry?: int|Param, // Maximum number of time Alice can try to generate a unique value before stopping and failing. // Default: 150
 * }
 * @psalm-type FidryAliceDataFixturesConfig = array{
 *     default_purge_mode?: scalar|Param|null, // Default: "delete"
 *     db_drivers?: array{ // The list of enabled drivers.
 *         doctrine_orm?: bool|Param|null, // Default: null
 *         doctrine_mongodb_odm?: bool|Param|null, // Default: null
 *         doctrine_phpcr_odm?: bool|Param|null, // Default: null
 *         eloquent_orm?: bool|Param|null, // Default: null
 *     },
 * }
 * @psalm-type HautelookAliceConfig = array{
 *     fixtures_path?: list<scalar|Param|null>,
 *     root_dirs?: list<scalar|Param|null>,
 * }
 * @psalm-type KnpPaginatorConfig = array{
 *     default_options?: array{
 *         sort_field_name?: scalar|Param|null, // Default: "sort"
 *         sort_direction_name?: scalar|Param|null, // Default: "direction"
 *         filter_field_name?: scalar|Param|null, // Default: "filterField"
 *         filter_value_name?: scalar|Param|null, // Default: "filterValue"
 *         page_name?: scalar|Param|null, // Default: "page"
 *         distinct?: bool|Param, // Default: true
 *         wrap_queries?: bool|Param, // Default: false
 *         page_out_of_range?: scalar|Param|null, // Default: "ignore"
 *         default_limit?: scalar|Param|null, // Default: 10
 *     },
 *     template?: array{
 *         pagination?: scalar|Param|null, // Default: "@KnpPaginator/Pagination/sliding.html.twig"
 *         rel_links?: scalar|Param|null, // Default: "@KnpPaginator/Pagination/rel_links.html.twig"
 *         filtration?: scalar|Param|null, // Default: "@KnpPaginator/Pagination/filtration.html.twig"
 *         sortable?: scalar|Param|null, // Default: "@KnpPaginator/Pagination/sortable_link.html.twig"
 *     },
 *     page_range?: scalar|Param|null, // Default: 5
 *     page_limit?: scalar|Param|null, // Default: null
 *     convert_exception?: bool|Param, // Default: false
 *     remove_first_page_param?: bool|Param, // Default: false
 * }
 * @psalm-type KreaitFirebaseConfig = array{
 *     projects?: array<string, array{ // Default: []
 *         credentials?: mixed, // Path to the project's Service Account credentials file or the json/array credentials parameters. If omitted, the credentials will be auto-dicovered as described in https://firebase-php.readthedocs.io/en/stable/setup.html
 *         project_id?: scalar|Param|null, // Override the project id. Useful when credentials and service are from different projects // Default: null
 *         public?: scalar|Param|null, // If set to false, the service and its alias can only be used via dependency injection, and not be retrieved from the container directly. // Default: true
 *         default?: scalar|Param|null, // If set to true, this project will be used when type hinting the component classes of the Firebase SDK, e.g. Kreait\Firebase\Auth, Kreait\Firebase\Database, Kreait\Firebase\Messaging, etc. // Default: null
 *         database_uri?: scalar|Param|null, // Should only be used if the URL of your Realtime Database can not be generated with the project id of the given Service Account
 *         tenant_id?: scalar|Param|null, // Make the client tenant aware // Default: null
 *         default_dynamic_links_domain?: scalar|Param|null, // The default domain for dynamic links
 *         verifier_cache?: scalar|Param|null, // Used to cache Google's public keys. // Default: null
 *         auth_token_cache?: scalar|Param|null, // Used to cache the authentication tokens for connecting to the Firebase servers. // Default: null
 *         http_request_logger?: scalar|Param|null, // If set, logs simple HTTP request and response statuses // Default: null
 *         http_request_debug_logger?: scalar|Param|null, // If set, logs detailed HTTP request and response statuses // Default: null
 *     }>,
 * }
 * @psalm-type LeagueOauth2ServerConfig = array{
 *     authorization_server?: array{
 *         private_key?: scalar|Param|null, // Full path to the private key file. How to generate a private key: https://oauth2.thephpleague.com/installation/#generating-public-and-private-keys
 *         private_key_passphrase?: scalar|Param|null, // Passphrase of the private key, if any // Default: null
 *         encryption_key?: scalar|Param|null, // The plain string or the ascii safe string used to create a Defuse\Crypto\Key to be used as an encryption key. How to generate an encryption key: https://oauth2.thephpleague.com/installation/#string-password
 *         encryption_key_type?: scalar|Param|null, // The type of value of 'encryption_key' Should be either 'plain' or 'defuse' // Default: "plain"
 *         access_token_ttl?: scalar|Param|null, // How long the issued access token should be valid for. The value should be a valid interval: http://php.net/manual/en/dateinterval.construct.php#refsect1-dateinterval.construct-parameters // Default: "PT1H"
 *         refresh_token_ttl?: scalar|Param|null, // How long the issued refresh token should be valid for. The value should be a valid interval: http://php.net/manual/en/dateinterval.construct.php#refsect1-dateinterval.construct-parameters // Default: "P1M"
 *         auth_code_ttl?: scalar|Param|null, // How long the issued auth code should be valid for. The value should be a valid interval: http://php.net/manual/en/dateinterval.construct.php#refsect1-dateinterval.construct-parameters // Default: "PT10M"
 *         enable_client_credentials_grant?: bool|Param, // Whether to enable the client credentials grant // Default: true
 *         enable_password_grant?: bool|Param, // Whether to enable the password grant // Default: true
 *         enable_refresh_token_grant?: bool|Param, // Whether to enable the refresh token grant // Default: true
 *         enable_auth_code_grant?: bool|Param, // Whether to enable the authorization code grant // Default: true
 *         require_code_challenge_for_public_clients?: bool|Param, // Whether to require code challenge for public clients for the auth code grant // Default: true
 *         enable_implicit_grant?: bool|Param, // Whether to enable the implicit grant // Default: true
 *         persist_access_token?: bool|Param, // Whether to enable access token saving to persistence layer // Default: true
 *     },
 *     resource_server?: array{
 *         public_key?: scalar|Param|null, // Full path to the public key file How to generate a public key: https://oauth2.thephpleague.com/installation/#generating-public-and-private-keys
 *     },
 *     scopes?: array{
 *         available?: list<scalar|Param|null>,
 *         default?: list<scalar|Param|null>,
 *     },
 *     persistence?: array{ // Configures different persistence methods that can be used by the bundle for saving client and token data. Only one persistence method can be configured at a time.
 *         doctrine?: array{
 *             entity_manager?: scalar|Param|null, // Name of the entity manager that you wish to use for managing clients and tokens. // Default: "default"
 *             table_prefix?: scalar|Param|null, // Table name prefix. // Default: "oauth2_"
 *         },
 *         in_memory?: scalar|Param|null,
 *     },
 *     client?: array{
 *         classname?: scalar|Param|null, // Set a custom client class. Must be a League\Bundle\OAuth2ServerBundle\Model\AbstractClient // Default: "League\\Bundle\\OAuth2ServerBundle\\Model\\Client"
 *     },
 *     role_prefix?: scalar|Param|null, // Set a custom prefix that replaces the default 'ROLE_OAUTH2_' role prefix // Default: "ROLE_OAUTH2_"
 * }
 * @psalm-type LiipImagineConfig = array{
 *     resolvers?: array<string, array{ // Default: []
 *         web_path?: array{
 *             web_root?: scalar|Param|null, // Default: "%kernel.project_dir%/public"
 *             cache_prefix?: scalar|Param|null, // Default: "media/cache"
 *         },
 *         aws_s3?: array{
 *             bucket?: scalar|Param|null,
 *             cache?: scalar|Param|null, // Default: false
 *             use_psr_cache?: bool|Param, // Default: false
 *             acl?: scalar|Param|null, // Default: "public-read"
 *             cache_prefix?: scalar|Param|null, // Default: ""
 *             client_id?: scalar|Param|null, // Default: null
 *             client_config?: list<mixed>,
 *             get_options?: array<string, scalar|Param|null>,
 *             put_options?: array<string, scalar|Param|null>,
 *             proxies?: array<string, scalar|Param|null>,
 *             ...<string, mixed>
 *         },
 *         flysystem?: array{
 *             filesystem_service?: scalar|Param|null,
 *             cache_prefix?: scalar|Param|null, // Default: ""
 *             root_url?: scalar|Param|null,
 *             visibility?: "public"|"private"|"noPredefinedVisibility"|Param, // Default: "public"
 *         },
 *     }>,
 *     loaders?: array<string, array{ // Default: []
 *         stream?: array{
 *             wrapper?: scalar|Param|null,
 *             context?: scalar|Param|null, // Default: null
 *         },
 *         filesystem?: array{
 *             locator?: "filesystem"|"filesystem_insecure"|Param, // Using the "filesystem_insecure" locator is not recommended due to a less secure resolver mechanism, but is provided for those using heavily symlinked projects. // Default: "filesystem"
 *             data_root?: Param|string|list<scalar|Param|null>,
 *             allow_unresolvable_data_roots?: bool|Param, // Default: false
 *             bundle_resources?: array{
 *                 enabled?: bool|Param, // Default: false
 *                 access_control_type?: "blacklist"|"whitelist"|Param, // Sets the access control method applied to bundle names in "access_control_list" into a blacklist or whitelist. // Default: "blacklist"
 *                 access_control_list?: list<scalar|Param|null>,
 *             },
 *         },
 *         flysystem?: array{
 *             filesystem_service?: scalar|Param|null,
 *         },
 *         asset_mapper?: array<mixed>,
 *         chain?: array{
 *             loaders?: list<scalar|Param|null>,
 *         },
 *     }>,
 *     driver?: scalar|Param|null, // Default: "gd"
 *     cache?: scalar|Param|null, // Default: "default"
 *     cache_base_path?: scalar|Param|null, // Default: ""
 *     data_loader?: scalar|Param|null, // Default: "default"
 *     default_image?: scalar|Param|null, // Default: null
 *     default_filter_set_settings?: array{
 *         quality?: scalar|Param|null, // Default: 100
 *         jpeg_quality?: scalar|Param|null, // Default: null
 *         png_compression_level?: scalar|Param|null, // Default: null
 *         png_compression_filter?: scalar|Param|null, // Default: null
 *         format?: scalar|Param|null, // Default: null
 *         animated?: bool|Param, // Default: false
 *         cache?: scalar|Param|null, // Default: null
 *         data_loader?: scalar|Param|null, // Default: null
 *         default_image?: scalar|Param|null, // Default: null
 *         filters?: array<string, array<string, mixed>>,
 *         post_processors?: array<string, array<string, mixed>>,
 *     },
 *     controller?: array{
 *         filter_action?: scalar|Param|null, // Default: "Liip\\ImagineBundle\\Controller\\ImagineController::filterAction"
 *         filter_runtime_action?: scalar|Param|null, // Default: "Liip\\ImagineBundle\\Controller\\ImagineController::filterRuntimeAction"
 *         redirect_response_code?: int|Param, // Default: 302
 *     },
 *     filter_sets?: array<string, array{ // Default: []
 *         quality?: scalar|Param|null,
 *         jpeg_quality?: scalar|Param|null,
 *         png_compression_level?: scalar|Param|null,
 *         png_compression_filter?: scalar|Param|null,
 *         format?: scalar|Param|null,
 *         animated?: bool|Param,
 *         cache?: scalar|Param|null,
 *         data_loader?: scalar|Param|null,
 *         default_image?: scalar|Param|null,
 *         filters?: array<string, array<string, mixed>>,
 *         post_processors?: array<string, array<string, mixed>>,
 *     }>,
 *     twig?: array{
 *         mode?: "none"|"lazy"|"legacy"|Param, // Twig mode: none/lazy/legacy (default) // Default: "legacy"
 *         assets_version?: scalar|Param|null, // Default: null
 *     },
 *     enqueue?: bool|Param, // Enables integration with enqueue if set true. Allows resolve image caches in background by sending messages to MQ. // Default: false
 *     messenger?: bool|array{ // Enables integration with symfony/messenger if set true. Warmup image caches in background by sending messages to MQ.
 *         enabled?: bool|Param, // Default: false
 *     },
 *     templating?: bool|Param, // Enables integration with symfony/templating component // Default: true
 *     webp?: array{
 *         generate?: bool|Param, // Default: false
 *         quality?: int|Param, // Default: 100
 *         cache?: scalar|Param|null, // Default: null
 *         data_loader?: scalar|Param|null, // Default: null
 *         post_processors?: array<string, array<string, mixed>>,
 *     },
 *     ...<string, mixed>
 * }
 * @psalm-type M6WebDaemonConfig = array{
 *     iterations_events?: list<array{ // Default: []
 *         count?: int|Param,
 *         name?: scalar|Param|null,
 *     }>,
 * }
 * @psalm-type NelmioCorsConfig = array{
 *     defaults?: array{
 *         allow_credentials?: bool|Param, // Default: false
 *         allow_origin?: list<scalar|Param|null>,
 *         allow_headers?: list<scalar|Param|null>,
 *         allow_methods?: list<scalar|Param|null>,
 *         allow_private_network?: bool|Param, // Default: false
 *         expose_headers?: list<scalar|Param|null>,
 *         max_age?: scalar|Param|null, // Default: 0
 *         hosts?: list<scalar|Param|null>,
 *         origin_regex?: bool|Param, // Default: false
 *         forced_allow_origin_value?: scalar|Param|null, // Default: null
 *         skip_same_as_origin?: bool|Param, // Default: true
 *     },
 *     paths?: array<string, array{ // Default: []
 *         allow_credentials?: bool|Param,
 *         allow_origin?: list<scalar|Param|null>,
 *         allow_headers?: list<scalar|Param|null>,
 *         allow_methods?: list<scalar|Param|null>,
 *         allow_private_network?: bool|Param,
 *         expose_headers?: list<scalar|Param|null>,
 *         max_age?: scalar|Param|null, // Default: 0
 *         hosts?: list<scalar|Param|null>,
 *         origin_regex?: bool|Param,
 *         forced_allow_origin_value?: scalar|Param|null, // Default: null
 *         skip_same_as_origin?: bool|Param,
 *     }>,
 * }
 * @psalm-type MjmlConfig = array{
 *     renderer?: "binary"|"service"|Param, // Default: "binary"
 *     options?: array{
 *         binary?: scalar|Param|null, // Path to the MJML binary // Default: null
 *         node?: scalar|Param|null, // Path to node // Default: null
 *         service_id?: scalar|Param|null, // Service id when renderer is defined to "service"
 *         validation_level?: scalar|Param|null, // Validation level. See https://github.com/mjmlio/mjml/tree/master/packages/mjml-validator#validating-mjml // Default: "strict"
 *         minify?: bool|Param, // Default: false
 *         mjml_version?: int|Param, // Mjml version // Default: null
 *     },
 * }
 * @psalm-type NucleosUserConfig = array{
 *     db_driver?: scalar|Param|null, // Default: "noop"
 *     user_class?: scalar|Param|null,
 *     firewall_name?: scalar|Param|null,
 *     model_manager_name?: scalar|Param|null, // Default: null
 *     use_authentication_listener?: bool|Param, // Default: true
 *     use_listener?: bool|Param, // Default: true
 *     use_flash_notifications?: bool|Param, // Default: true
 *     from_email?: scalar|Param|null,
 *     resetting?: array{
 *         retry_ttl?: scalar|Param|null, // Default: 7200
 *         token_ttl?: scalar|Param|null, // Default: 86400
 *         from_email?: scalar|Param|null,
 *     },
 *     deletion?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *     },
 *     group?: array{
 *         group_class?: scalar|Param|null,
 *         group_manager?: scalar|Param|null, // Default: "nucleos_user.group_manager.default"
 *     },
 *     service?: array{
 *         mailer?: scalar|Param|null, // Default: "nucleos_user.mailer.simple"
 *         token_generator?: scalar|Param|null, // Default: "nucleos_user.util.token_generator.simple"
 *         user_manager?: scalar|Param|null, // Default: "nucleos_user.user_manager.default"
 *     },
 *     loggedin?: array{
 *         route?: scalar|Param|null,
 *     },
 * }
 * @psalm-type NucleosProfileConfig = array{
 *     registration?: array{
 *         confirmation?: array{
 *             enabled?: bool|Param, // Default: false
 *             from_email?: scalar|Param|null, // Default: null
 *         },
 *     },
 *     service?: array{
 *         mailer?: scalar|Param|null, // Default: "nucleos_profile.mailer.simple"
 *     },
 * }
 * @psalm-type MisdPhoneNumberConfig = array{
 *     twig?: array{
 *         enabled?: scalar|Param|null, // Default: true
 *         ...<string, mixed>
 *     },
 *     form?: array{
 *         enabled?: scalar|Param|null, // Default: true
 *         ...<string, mixed>
 *     },
 *     serializer?: array{
 *         enabled?: scalar|Param|null, // Default: true
 *         default_region?: scalar|Param|null, // Default: "ZZ"
 *         format?: scalar|Param|null, // Default: 0
 *         ...<string, mixed>
 *     },
 *     validator?: array{
 *         enabled?: scalar|Param|null, // Default: true
 *         default_region?: scalar|Param|null, // Default: "ZZ"
 *         format?: scalar|Param|null, // Default: 1
 *         ...<string, mixed>
 *     },
 * }
 * @psalm-type OneupFlysystemConfig = array{
 *     adapters?: array<string, array{ // Default: []
 *         local?: array{
 *             lazy?: bool|Param, // Default: false
 *             location?: scalar|Param|null,
 *             permissions?: array{
 *                 file?: array{
 *                     public?: int|Param, // Default: null
 *                     private?: int|Param, // Default: null
 *                 },
 *                 dir?: array{
 *                     public?: int|Param, // Default: null
 *                     private?: int|Param, // Default: null
 *                 },
 *             },
 *             writeFlags?: scalar|Param|null, // Default: 2
 *             linkHandling?: scalar|Param|null, // Default: 2
 *             mimeTypeDetector?: scalar|Param|null, // Default: null
 *             lazyRootCreation?: scalar|Param|null, // Default: false
 *         },
 *         awss3v3?: array{
 *             client?: scalar|Param|null,
 *             bucket?: scalar|Param|null,
 *             prefix?: scalar|Param|null, // Default: ""
 *             visibilityConverter?: scalar|Param|null, // Default: null
 *             mimeTypeDetector?: scalar|Param|null, // Default: null
 *             options?: list<scalar|Param|null>,
 *             streamReads?: bool|Param, // Default: true
 *         },
 *         ftp?: array{
 *             options?: array{
 *                 host?: scalar|Param|null,
 *                 root?: scalar|Param|null,
 *                 username?: scalar|Param|null,
 *                 password?: scalar|Param|null,
 *                 port?: scalar|Param|null, // Default: 21
 *                 ssl?: bool|Param, // Default: false
 *                 timeout?: scalar|Param|null, // Default: 90
 *                 utf8?: bool|Param, // Default: false
 *                 passive?: bool|Param, // Default: true
 *                 transferMode?: scalar|Param|null, // Default: 2
 *                 systemType?: scalar|Param|null, // Default: null
 *                 ignorePassiveAddress?: bool|Param|null, // Default: null
 *                 timestampsOnUnixListingsEnabled?: bool|Param, // Default: false
 *                 recurseManually?: bool|Param, // Default: false
 *                 useRawListOptions?: bool|Param, // Default: false
 *             },
 *             connectionProvider?: scalar|Param|null, // Default: null
 *             connectivityChecker?: scalar|Param|null, // Default: null
 *             visibilityConverter?: scalar|Param|null, // Default: null
 *             mimeTypeDetector?: scalar|Param|null, // Default: null
 *         },
 *         sftp?: array{
 *             options?: array{
 *                 host?: scalar|Param|null,
 *                 username?: scalar|Param|null,
 *                 password?: scalar|Param|null, // Default: null
 *                 privateKey?: scalar|Param|null, // Default: null
 *                 passphrase?: scalar|Param|null, // Default: null
 *                 port?: scalar|Param|null, // Default: 22
 *                 useAgent?: bool|Param, // Default: false
 *                 timeout?: scalar|Param|null, // Default: 10
 *                 maxTries?: scalar|Param|null, // Default: 4
 *                 hostFingerprint?: scalar|Param|null, // Default: null
 *                 connectivityChecker?: scalar|Param|null, // Default: null
 *                 root?: scalar|Param|null,
 *             },
 *             permissions?: array{
 *                 file?: array{
 *                     public?: int|Param, // Default: null
 *                     private?: int|Param, // Default: null
 *                 },
 *                 dir?: array{
 *                     public?: int|Param, // Default: null
 *                     private?: int|Param, // Default: null
 *                 },
 *             },
 *             mimeTypeDetector?: scalar|Param|null, // Default: null
 *         },
 *         memory?: array{
 *             defaultVisibility?: scalar|Param|null, // Default: "public"
 *         },
 *         custom?: array{
 *             service?: mixed,
 *         },
 *         async_aws_s3?: array{
 *             client?: scalar|Param|null,
 *             bucket?: scalar|Param|null,
 *             prefix?: scalar|Param|null, // Default: ""
 *             visibilityConverter?: scalar|Param|null, // Default: null
 *         },
 *         googlecloudstorage?: array{
 *             client?: scalar|Param|null,
 *             bucket?: scalar|Param|null,
 *             prefix?: scalar|Param|null, // Default: ""
 *             visibilityHandler?: scalar|Param|null, // Default: null
 *             defaultVisibility?: scalar|Param|null, // Default: "private"
 *             mimeTypeDetector?: scalar|Param|null, // Default: null
 *         },
 *         gitlab?: array{
 *             client?: scalar|Param|null,
 *             prefix?: scalar|Param|null, // Default: ""
 *         },
 *         azureblob?: array{
 *             client?: scalar|Param|null,
 *             container?: scalar|Param|null,
 *             prefix?: scalar|Param|null, // Default: null
 *         },
 *     }>,
 *     filesystems?: array<string, array{ // Default: []
 *         adapter?: scalar|Param|null,
 *         alias?: scalar|Param|null, // Default: null
 *         mount?: scalar|Param|null, // Default: null
 *         visibility?: scalar|Param|null,
 *         directory_visibility?: scalar|Param|null,
 *     }>,
 * }
 * @psalm-type OneupUploaderConfig = array{
 *     chunks?: array{
 *         maxage?: scalar|Param|null, // Default: 604800
 *         storage?: array{
 *             type?: "filesystem"|"gaufrette"|"flysystem"|Param, // Default: "filesystem"
 *             filesystem?: scalar|Param|null, // Default: null
 *             directory?: scalar|Param|null, // Default: null
 *             stream_wrapper?: scalar|Param|null, // Default: null
 *             sync_buffer_size?: scalar|Param|null, // Default: "100K"
 *             prefix?: scalar|Param|null, // Default: "chunks"
 *         },
 *         load_distribution?: bool|Param, // Default: true
 *     },
 *     orphanage?: array{
 *         maxage?: scalar|Param|null, // Default: 604800
 *         directory?: scalar|Param|null, // Default: null
 *     },
 *     twig?: scalar|Param|null, // Default: true
 *     mappings?: array<string, array{ // Default: []
 *         frontend?: "fineuploader"|"blueimp"|"uploadify"|"yui3"|"fancyupload"|"mooupload"|"plupload"|"dropzone"|"custom"|Param,
 *         custom_frontend?: array{
 *             name?: scalar|Param|null, // Default: null
 *             class?: scalar|Param|null, // Default: null
 *         },
 *         storage?: array{
 *             service?: scalar|Param|null, // Default: null
 *             type?: "filesystem"|"gaufrette"|"flysystem"|Param, // Default: "filesystem"
 *             filesystem?: scalar|Param|null, // Default: null
 *             directory?: scalar|Param|null, // Default: null
 *             stream_wrapper?: scalar|Param|null, // Default: null
 *             sync_buffer_size?: scalar|Param|null, // Default: "100K"
 *         },
 *         route_prefix?: scalar|Param|null, // Default: ""
 *         endpoints?: Param|string|array{
 *             upload?: scalar|Param|null, // Default: null
 *             progress?: scalar|Param|null, // Default: null
 *             cancel?: scalar|Param|null, // Default: null
 *         },
 *         allowed_mimetypes?: array<string, list<scalar|Param|null>>,
 *         disallowed_mimetypes?: list<scalar|Param|null>,
 *         error_handler?: scalar|Param|null, // Default: null
 *         max_size?: scalar|Param|null, // Set max_size to -1 for gracefully downgrade this number to the systems max upload size. // Default: 9223372036854775807
 *         use_orphanage?: bool|Param, // Default: false
 *         enable_progress?: bool|Param, // Default: false
 *         enable_cancelation?: bool|Param, // Default: false
 *         namer?: scalar|Param|null, // Default: "oneup_uploader.namer.uniqid"
 *         root_folder?: bool|Param, // Default: false
 *     }>,
 * }
 * @psalm-type HttplugConfig = array{
 *     clients?: array<string, array{ // Default: []
 *         factory?: scalar|Param|null, // The service id of a factory to use when creating the adapter. // Default: "httplug.factory.auto"
 *         service?: scalar|Param|null, // The service id of the client to use. // Default: null
 *         public?: bool|Param|null, // Set to true if you really cannot use dependency injection and need to make the client service public. // Default: null
 *         flexible_client?: bool|Param, // Set to true to get the client wrapped in a FlexibleHttpClient which emulates async or sync behavior. // Default: false
 *         http_methods_client?: bool|Param, // Set to true to get the client wrapped in a HttpMethodsClient which emulates provides functions for HTTP verbs. // Default: false
 *         batch_client?: bool|Param, // Set to true to get the client wrapped in a BatchClient which allows you to send multiple request at the same time. // Default: false
 *         config?: mixed, // Default: []
 *         plugins?: list<array{ // Default: []
 *             authentication?: array<string, array{ // Default: []
 *                 type?: "basic"|"bearer"|"wsse"|"service"|"query_param"|"header"|Param,
 *                 username?: scalar|Param|null,
 *                 password?: scalar|Param|null,
 *                 token?: scalar|Param|null,
 *                 service?: scalar|Param|null,
 *                 header_name?: scalar|Param|null,
 *                 header_value?: scalar|Param|null,
 *                 params?: list<scalar|Param|null>,
 *             }>,
 *             cache?: bool|array{ // Configure HTTP caching, requires the php-http/cache-plugin package
 *                 enabled?: bool|Param, // Default: false
 *                 cache_pool?: scalar|Param|null, // This must be a service id to a service implementing Psr\Cache\CacheItemPoolInterface
 *                 stream_factory?: scalar|Param|null, // This must be a service id to a service implementing Psr\Http\Message\StreamFactoryInterface // Default: "httplug.psr17_stream_factory"
 *                 config?: array{
 *                     cache_key_generator?: scalar|Param|null, // This must be a service id to a service implementing Http\Client\Common\Plugin\Cache\Generator\CacheKeyGenerator
 *                     cache_lifetime?: scalar|Param|null, // The minimum time we should store a cache item
 *                     default_ttl?: scalar|Param|null, // The default max age of a Response
 *                     blacklisted_paths?: list<scalar|Param|null>,
 *                     hash_algo?: "md2"|"md4"|"md5"|"sha1"|"sha224"|"sha256"|"sha384"|"sha512/224"|"sha512/256"|"sha512"|"sha3-224"|"sha3-256"|"sha3-384"|"sha3-512"|"ripemd128"|"ripemd160"|"ripemd256"|"ripemd320"|"whirlpool"|"tiger128,3"|"tiger160,3"|"tiger192,3"|"tiger128,4"|"tiger160,4"|"tiger192,4"|"snefru"|"snefru256"|"gost"|"gost-crypto"|"adler32"|"crc32"|"crc32b"|"crc32c"|"fnv132"|"fnv1a32"|"fnv164"|"fnv1a64"|"joaat"|"murmur3a"|"murmur3c"|"murmur3f"|"xxh32"|"xxh64"|"xxh3"|"xxh128"|"haval128,3"|"haval160,3"|"haval192,3"|"haval224,3"|"haval256,3"|"haval128,4"|"haval160,4"|"haval192,4"|"haval224,4"|"haval256,4"|"haval128,5"|"haval160,5"|"haval192,5"|"haval224,5"|"haval256,5"|Param, // Hashing algorithm to use
 *                     methods?: list<scalar|Param|null>,
 *                     cache_listeners?: list<scalar|Param|null>,
 *                     respect_cache_headers?: scalar|Param|null, // Whether we should care about cache headers or not [DEPRECATED]
 *                     respect_response_cache_directives?: mixed, // A list of cache directives to respect when caching responses. Omit or set to null to respect the default set of directives.
 *                 },
 *             },
 *             cookie?: bool|array{
 *                 enabled?: bool|Param, // Default: false
 *                 cookie_jar?: scalar|Param|null, // This must be a service id to a service implementing Http\Message\CookieJar
 *             },
 *             history?: bool|array{
 *                 enabled?: bool|Param, // Default: false
 *                 journal?: scalar|Param|null, // This must be a service id to a service implementing Http\Client\Common\Plugin\Journal
 *             },
 *             decoder?: bool|array{
 *                 enabled?: bool|Param, // Default: false
 *                 use_content_encoding?: scalar|Param|null, // Default: true
 *             },
 *             logger?: bool|array{
 *                 enabled?: bool|Param, // Default: false
 *                 logger?: scalar|Param|null, // This must be a service id to a service implementing Psr\Log\LoggerInterface // Default: "logger"
 *                 formatter?: scalar|Param|null, // This must be a service id to a service implementing Http\Message\Formatter // Default: null
 *             },
 *             redirect?: bool|array{
 *                 enabled?: bool|Param, // Default: false
 *                 preserve_header?: scalar|Param|null, // Default: true
 *                 use_default_for_multiple?: scalar|Param|null, // Default: true
 *             },
 *             retry?: bool|array{
 *                 enabled?: bool|Param, // Default: false
 *                 retry?: scalar|Param|null, // Default: 1
 *             },
 *             stopwatch?: bool|array{
 *                 enabled?: bool|Param, // Default: false
 *                 stopwatch?: scalar|Param|null, // This must be a service id to a service extending Symfony\Component\Stopwatch\Stopwatch // Default: "debug.stopwatch"
 *             },
 *             error?: bool|array{
 *                 enabled?: bool|Param, // Default: false
 *                 only_server_exception?: scalar|Param|null, // Default: false
 *             },
 *             throttle?: bool|array{
 *                 enabled?: bool|Param, // Default: false
 *                 name?: scalar|Param|null, // Rate limiter service name from symfony/rate-limiter configuration. E.g. for a rate limiter http_client you specify limiter.http_client here
 *                 key?: scalar|Param|null, // Key to avoid sharing this rate limiter with other clients or other services. You can use the name of the client for example. // Default: null
 *                 tokens?: int|Param, // How many tokens spending per request // Default: 1
 *                 max_time?: float|Param, // Maximum accepted waiting time in seconds // Default: null
 *             },
 *             reference?: bool|array{ // Reference to a plugin service
 *                 enabled?: bool|Param, // Default: false
 *                 id?: scalar|Param|null, // Service id of a plugin
 *             },
 *             add_host?: bool|array{ // Set scheme, host and port in the request URI.
 *                 enabled?: bool|Param, // Default: false
 *                 host?: scalar|Param|null, // Host name including protocol and optionally the port number, e.g. https://api.local:8000
 *                 replace?: scalar|Param|null, // Whether to replace the host if request already specifies one // Default: false
 *             },
 *             add_path?: bool|array{ // Add a base path to the request.
 *                 enabled?: bool|Param, // Default: false
 *                 path?: scalar|Param|null, // Path to be added, e.g. /api/v1
 *             },
 *             base_uri?: bool|array{ // Set a base URI to the request.
 *                 enabled?: bool|Param, // Default: false
 *                 uri?: scalar|Param|null, // Base Uri including protocol, optionally the port number and prepend path, e.g. https://api.local:8000/api
 *                 replace?: scalar|Param|null, // Whether to replace the host if request already specifies one // Default: false
 *             },
 *             content_type?: bool|array{ // Detect the content type of a request body and set the Content-Type header if it is not already set.
 *                 enabled?: bool|Param, // Default: false
 *                 skip_detection?: bool|Param, // Whether to skip detection when request body is larger than size_limit // Default: false
 *                 size_limit?: scalar|Param|null, // Skip content type detection if request body is larger than size_limit bytes
 *             },
 *             header_append?: bool|array{ // Append headers to the request. If the header already exists the value will be appended to the current value.
 *                 enabled?: bool|Param, // Default: false
 *                 headers?: array<string, scalar|Param|null>,
 *             },
 *             header_defaults?: bool|array{ // Set header to default value if it does not exist.
 *                 enabled?: bool|Param, // Default: false
 *                 headers?: array<string, scalar|Param|null>,
 *             },
 *             header_set?: bool|array{ // Set headers to requests. If the header does not exist it wil be set, if the header already exists it will be replaced.
 *                 enabled?: bool|Param, // Default: false
 *                 headers?: array<string, scalar|Param|null>,
 *             },
 *             header_remove?: bool|array{ // Remove headers from requests.
 *                 enabled?: bool|Param, // Default: false
 *                 headers?: list<scalar|Param|null>,
 *             },
 *             query_defaults?: bool|array{ // Sets query parameters to default value if they are not present in the request.
 *                 enabled?: bool|Param, // Default: false
 *                 parameters?: array<string, scalar|Param|null>,
 *             },
 *             request_seekable_body?: bool|array{ // Ensure that the request body is seekable so that several plugins can look into it.
 *                 enabled?: bool|Param, // Default: false
 *                 use_file_buffer?: bool|Param, // Whether to use a file buffer if the stream is too big for a memory buffer // Default: true
 *                 memory_buffer_size?: scalar|Param|null, // Maximum memory size in bytes before using a file buffer if use_file_buffer is true. Defaults to 2097152 (2 MB)
 *             },
 *             response_seekable_body?: bool|array{ // Ensure that the response body is seekable so that several plugins can look into it.
 *                 enabled?: bool|Param, // Default: false
 *                 use_file_buffer?: bool|Param, // Whether to use a file buffer if the stream is too big for a memory buffer // Default: true
 *                 memory_buffer_size?: scalar|Param|null, // Maximum memory size in bytes before using a file buffer if use_file_buffer is true. Defaults to 2097152 (2 MB)
 *             },
 *             vcr?: bool|array{ // Record response to be replayed during tests or development cycle.
 *                 enabled?: bool|Param, // Default: false
 *                 mode?: "record"|"replay"|"replay_or_record"|Param, // What should be the behavior of the plugin?
 *                 recorder?: scalar|Param|null, // Which recorder to use. Can be "in_memory", "filesystem" or the ID of your service implementing Http\Client\Plugin\Vcr\Recorder\RecorderInterface and Http\Client\Plugin\Vcr\Recorder\PlayerInterface. When using filesystem, specify "fixtures_directory" as well. // Default: "filesystem"
 *                 naming_strategy?: scalar|Param|null, // Which naming strategy to use. Add the ID of your service implementing Http\Client\Plugin\Vcr\NamingStrategy\NamingStrategyInterface to override the default one. // Default: "default"
 *                 naming_strategy_options?: array{ // See http://docs.php-http.org/en/latest/plugins/vcr.html#the-naming-strategy for more details
 *                     hash_headers?: list<scalar|Param|null>,
 *                     hash_body_methods?: list<scalar|Param|null>,
 *                 },
 *                 fixtures_directory?: scalar|Param|null, // Where the responses will be stored and replay from when using the filesystem recorder. Should be accessible to your VCS.
 *             },
 *             ...<string, mixed>
 *         }>,
 *     }>,
 *     plugins?: array{ // Global plugin configuration. Plugins need to be explicitly added to clients.
 *         authentication?: array<string, array{ // Default: []
 *             type?: "basic"|"bearer"|"wsse"|"service"|"query_param"|"header"|Param,
 *             username?: scalar|Param|null,
 *             password?: scalar|Param|null,
 *             token?: scalar|Param|null,
 *             service?: scalar|Param|null,
 *             header_name?: scalar|Param|null,
 *             header_value?: scalar|Param|null,
 *             params?: list<scalar|Param|null>,
 *         }>,
 *         cache?: bool|array{ // Configure HTTP caching, requires the php-http/cache-plugin package
 *             enabled?: bool|Param, // Default: false
 *             cache_pool?: scalar|Param|null, // This must be a service id to a service implementing Psr\Cache\CacheItemPoolInterface
 *             stream_factory?: scalar|Param|null, // This must be a service id to a service implementing Psr\Http\Message\StreamFactoryInterface // Default: "httplug.psr17_stream_factory"
 *             config?: array{
 *                 cache_key_generator?: scalar|Param|null, // This must be a service id to a service implementing Http\Client\Common\Plugin\Cache\Generator\CacheKeyGenerator
 *                 cache_lifetime?: scalar|Param|null, // The minimum time we should store a cache item
 *                 default_ttl?: scalar|Param|null, // The default max age of a Response
 *                 blacklisted_paths?: list<scalar|Param|null>,
 *                 hash_algo?: "md2"|"md4"|"md5"|"sha1"|"sha224"|"sha256"|"sha384"|"sha512/224"|"sha512/256"|"sha512"|"sha3-224"|"sha3-256"|"sha3-384"|"sha3-512"|"ripemd128"|"ripemd160"|"ripemd256"|"ripemd320"|"whirlpool"|"tiger128,3"|"tiger160,3"|"tiger192,3"|"tiger128,4"|"tiger160,4"|"tiger192,4"|"snefru"|"snefru256"|"gost"|"gost-crypto"|"adler32"|"crc32"|"crc32b"|"crc32c"|"fnv132"|"fnv1a32"|"fnv164"|"fnv1a64"|"joaat"|"murmur3a"|"murmur3c"|"murmur3f"|"xxh32"|"xxh64"|"xxh3"|"xxh128"|"haval128,3"|"haval160,3"|"haval192,3"|"haval224,3"|"haval256,3"|"haval128,4"|"haval160,4"|"haval192,4"|"haval224,4"|"haval256,4"|"haval128,5"|"haval160,5"|"haval192,5"|"haval224,5"|"haval256,5"|Param, // Hashing algorithm to use
 *                 methods?: list<scalar|Param|null>,
 *                 cache_listeners?: list<scalar|Param|null>,
 *                 respect_cache_headers?: scalar|Param|null, // Whether we should care about cache headers or not [DEPRECATED]
 *                 respect_response_cache_directives?: mixed, // A list of cache directives to respect when caching responses. Omit or set to null to respect the default set of directives.
 *             },
 *         },
 *         cookie?: bool|array{
 *             enabled?: bool|Param, // Default: false
 *             cookie_jar?: scalar|Param|null, // This must be a service id to a service implementing Http\Message\CookieJar
 *         },
 *         history?: bool|array{
 *             enabled?: bool|Param, // Default: false
 *             journal?: scalar|Param|null, // This must be a service id to a service implementing Http\Client\Common\Plugin\Journal
 *         },
 *         decoder?: bool|array{
 *             enabled?: bool|Param, // Default: true
 *             use_content_encoding?: scalar|Param|null, // Default: true
 *         },
 *         logger?: bool|array{
 *             enabled?: bool|Param, // Default: true
 *             logger?: scalar|Param|null, // This must be a service id to a service implementing Psr\Log\LoggerInterface // Default: "logger"
 *             formatter?: scalar|Param|null, // This must be a service id to a service implementing Http\Message\Formatter // Default: null
 *         },
 *         redirect?: bool|array{
 *             enabled?: bool|Param, // Default: true
 *             preserve_header?: scalar|Param|null, // Default: true
 *             use_default_for_multiple?: scalar|Param|null, // Default: true
 *         },
 *         retry?: bool|array{
 *             enabled?: bool|Param, // Default: true
 *             retry?: scalar|Param|null, // Default: 1
 *         },
 *         stopwatch?: bool|array{
 *             enabled?: bool|Param, // Default: true
 *             stopwatch?: scalar|Param|null, // This must be a service id to a service extending Symfony\Component\Stopwatch\Stopwatch // Default: "debug.stopwatch"
 *         },
 *         error?: bool|array{
 *             enabled?: bool|Param, // Default: false
 *             only_server_exception?: scalar|Param|null, // Default: false
 *         },
 *         throttle?: bool|array{
 *             enabled?: bool|Param, // Default: false
 *             name?: scalar|Param|null, // Rate limiter service name from symfony/rate-limiter configuration. E.g. for a rate limiter http_client you specify limiter.http_client here
 *             key?: scalar|Param|null, // Key to avoid sharing this rate limiter with other clients or other services. You can use the name of the client for example. // Default: null
 *             tokens?: int|Param, // How many tokens spending per request // Default: 1
 *             max_time?: float|Param, // Maximum accepted waiting time in seconds // Default: null
 *         },
 *     },
 *     default_client_autowiring?: bool|Param, // Set to false to not autowire HttpClient and HttpAsyncClient. // Default: true
 *     main_alias?: array{ // Configure which service the main alias point to.
 *         client?: scalar|Param|null, // Default: "httplug.client.default"
 *         psr18_client?: scalar|Param|null, // Default: "httplug.psr18_client.default"
 *         message_factory?: scalar|Param|null, // Default: "httplug.message_factory.default"
 *         uri_factory?: scalar|Param|null, // Default: "httplug.uri_factory.default"
 *         stream_factory?: scalar|Param|null, // Default: "httplug.stream_factory.default"
 *         psr17_request_factory?: scalar|Param|null, // Default: "httplug.psr17_request_factory.default"
 *         psr17_response_factory?: scalar|Param|null, // Default: "httplug.psr17_response_factory.default"
 *         psr17_stream_factory?: scalar|Param|null, // Default: "httplug.psr17_stream_factory.default"
 *         psr17_uri_factory?: scalar|Param|null, // Default: "httplug.psr17_uri_factory.default"
 *         psr17_uploaded_file_factory?: scalar|Param|null, // Default: "httplug.psr17_uploaded_file_factory.default"
 *         psr17_server_request_factory?: scalar|Param|null, // Default: "httplug.psr17_server_request_factory.default"
 *     },
 *     classes?: array{ // Overwrite a service class instead of using the discovery mechanism.
 *         client?: scalar|Param|null, // Default: null
 *         psr18_client?: scalar|Param|null, // Default: null
 *         message_factory?: scalar|Param|null, // Default: null
 *         uri_factory?: scalar|Param|null, // Default: null
 *         stream_factory?: scalar|Param|null, // Default: null
 *         psr17_request_factory?: scalar|Param|null, // Default: null
 *         psr17_response_factory?: scalar|Param|null, // Default: null
 *         psr17_stream_factory?: scalar|Param|null, // Default: null
 *         psr17_uri_factory?: scalar|Param|null, // Default: null
 *         psr17_uploaded_file_factory?: scalar|Param|null, // Default: null
 *         psr17_server_request_factory?: scalar|Param|null, // Default: null
 *     },
 *     profiling?: bool|array{ // Extend the debug profiler with information about requests.
 *         enabled?: bool|Param, // Turn the toolbar on or off. Defaults to kernel debug mode. // Default: true
 *         formatter?: scalar|Param|null, // Default: null
 *         captured_body_length?: scalar|Param|null, // Limit long HTTP message bodies to x characters. If set to 0 we do not read the message body. If null the body will not be truncated. Only available with the default formatter (FullHttpMessageFormatter). // Default: 0
 *     },
 *     discovery?: array{ // Control what clients should be found by the discovery.
 *         client?: scalar|Param|null, // Set to "auto" to see auto discovered client in the web profiler. If provided a service id for a client then this client will be found by auto discovery. // Default: "auto"
 *         async_client?: scalar|Param|null, // Set to "auto" to see auto discovered client in the web profiler. If provided a service id for a client then this client will be found by auto discovery. // Default: null
 *     },
 *     ...<string, mixed>
 * }
 * @psalm-type SentryConfig = array{
 *     dsn?: scalar|Param|null, // If this value is not provided, the SDK will try to read it from the SENTRY_DSN environment variable. If that variable also does not exist, the SDK will not send any events.
 *     register_error_listener?: bool|Param, // Default: true
 *     register_error_handler?: bool|Param, // Default: true
 *     logger?: scalar|Param|null, // The service ID of the PSR-3 logger used to log messages coming from the SDK client. Be aware that setting the same logger of the application may create a circular loop when an event fails to be sent. // Default: null
 *     options?: array{
 *         integrations?: mixed, // Default: []
 *         default_integrations?: bool|Param,
 *         prefixes?: list<scalar|Param|null>,
 *         sample_rate?: float|Param, // The sampling factor to apply to events. A value of 0 will deny sending any event, and a value of 1 will send all events.
 *         enable_tracing?: bool|Param,
 *         traces_sample_rate?: float|Param, // The sampling factor to apply to transactions. A value of 0 will deny sending any transaction, and a value of 1 will send all transactions.
 *         traces_sampler?: scalar|Param|null,
 *         profiles_sample_rate?: float|Param, // The sampling factor to apply to profiles. A value of 0 will deny sending any profiles, and a value of 1 will send all profiles. Profiles are sampled in relation to traces_sample_rate
 *         enable_logs?: bool|Param,
 *         enable_metrics?: bool|Param, // Default: true
 *         attach_stacktrace?: bool|Param,
 *         attach_metric_code_locations?: bool|Param,
 *         context_lines?: int|Param,
 *         environment?: scalar|Param|null, // Default: "%kernel.environment%"
 *         logger?: scalar|Param|null,
 *         spotlight?: bool|Param,
 *         spotlight_url?: scalar|Param|null,
 *         release?: scalar|Param|null, // Default: "%env(default::SENTRY_RELEASE)%"
 *         server_name?: scalar|Param|null,
 *         ignore_exceptions?: list<scalar|Param|null>,
 *         ignore_transactions?: list<scalar|Param|null>,
 *         before_send?: scalar|Param|null,
 *         before_send_transaction?: scalar|Param|null,
 *         before_send_check_in?: scalar|Param|null,
 *         before_send_metrics?: scalar|Param|null,
 *         before_send_log?: scalar|Param|null,
 *         before_send_metric?: scalar|Param|null,
 *         trace_propagation_targets?: mixed,
 *         tags?: array<string, scalar|Param|null>,
 *         error_types?: scalar|Param|null,
 *         max_breadcrumbs?: int|Param,
 *         before_breadcrumb?: mixed,
 *         in_app_exclude?: list<scalar|Param|null>,
 *         in_app_include?: list<scalar|Param|null>,
 *         send_default_pii?: bool|Param,
 *         max_value_length?: int|Param,
 *         transport?: scalar|Param|null,
 *         http_client?: scalar|Param|null,
 *         http_proxy?: scalar|Param|null,
 *         http_proxy_authentication?: scalar|Param|null,
 *         http_connect_timeout?: float|Param, // The maximum number of seconds to wait while trying to connect to a server. It works only when using the default transport.
 *         http_timeout?: float|Param, // The maximum execution time for the request+response as a whole. It works only when using the default transport.
 *         http_ssl_verify_peer?: bool|Param,
 *         http_compression?: bool|Param,
 *         capture_silenced_errors?: bool|Param,
 *         max_request_body_size?: "none"|"never"|"small"|"medium"|"always"|Param,
 *         class_serializers?: array<string, scalar|Param|null>,
 *     },
 *     messenger?: bool|array{
 *         enabled?: bool|Param, // Default: true
 *         capture_soft_fails?: bool|Param, // Default: true
 *         isolate_breadcrumbs_by_message?: bool|Param, // Default: false
 *     },
 *     tracing?: bool|array{
 *         enabled?: bool|Param, // Default: true
 *         dbal?: bool|array{
 *             enabled?: bool|Param, // Default: true
 *             connections?: list<scalar|Param|null>,
 *         },
 *         twig?: bool|array{
 *             enabled?: bool|Param, // Default: true
 *         },
 *         cache?: bool|array{
 *             enabled?: bool|Param, // Default: true
 *         },
 *         http_client?: bool|array{
 *             enabled?: bool|Param, // Default: true
 *         },
 *         console?: array{
 *             excluded_commands?: list<scalar|Param|null>,
 *         },
 *     },
 * }
 * @psalm-type SncRedisConfig = array{
 *     class?: array{
 *         client?: scalar|Param|null, // Default: "Predis\\Client"
 *         client_options?: scalar|Param|null, // Default: "Predis\\Configuration\\Options"
 *         connection_parameters?: scalar|Param|null, // Default: "Predis\\Connection\\Parameters"
 *         connection_factory?: scalar|Param|null, // Default: "Snc\\RedisBundle\\Client\\Predis\\Connection\\ConnectionFactory"
 *         connection_wrapper?: scalar|Param|null, // Default: "Snc\\RedisBundle\\Client\\Predis\\Connection\\ConnectionWrapper"
 *         phpredis_client?: scalar|Param|null, // Default: "Redis"
 *         relay_client?: scalar|Param|null, // Default: "Relay\\Relay"
 *         phpredis_clusterclient?: scalar|Param|null, // Default: "RedisCluster"
 *         logger?: scalar|Param|null, // Default: "Snc\\RedisBundle\\Logger\\RedisLogger"
 *         data_collector?: scalar|Param|null, // Default: "Snc\\RedisBundle\\DataCollector\\RedisDataCollector"
 *         monolog_handler?: scalar|Param|null, // Default: "Monolog\\Handler\\RedisHandler"
 *     },
 *     clients?: array<string, array{ // Default: []
 *         type?: scalar|Param|null,
 *         alias?: scalar|Param|null,
 *         logging?: bool|Param, // Default: true
 *         dsns?: Param|string|list<mixed>,
 *         options?: array{
 *             commands?: array<string, scalar|Param|null>,
 *             connection_async?: bool|Param, // Default: false
 *             connection_persistent?: mixed, // Default: false
 *             connection_timeout?: scalar|Param|null, // Default: 5
 *             scan?: int|Param, // Default: null
 *             read_write_timeout?: scalar|Param|null, // Default: null
 *             iterable_multibulk?: bool|Param, // Default: false
 *             throw_errors?: bool|Param, // Default: true
 *             serialization?: scalar|Param|null, // Default: "default"
 *             cluster?: scalar|Param|null, // Default: null
 *             prefix?: scalar|Param|null, // Default: null
 *             replication?: true|"predis"|"sentinel"|Param,
 *             service?: scalar|Param|null, // Default: null
 *             slave_failover?: "none"|"error"|"distribute"|"distribute_slaves"|Param,
 *             parameters?: array{
 *                 database?: scalar|Param|null, // Default: null
 *                 username?: scalar|Param|null, // Default: null
 *                 password?: scalar|Param|null, // Default: null
 *                 sentinel_username?: scalar|Param|null, // Default: null
 *                 sentinel_password?: scalar|Param|null, // Default: null
 *                 logging?: bool|Param, // Default: true
 *                 ssl_context?: mixed, // Default: null
 *             },
 *         },
 *     }>,
 *     monolog?: array{
 *         client?: scalar|Param|null,
 *         key?: scalar|Param|null,
 *         formatter?: scalar|Param|null,
 *     },
 * }
 * @psalm-type SonataFormConfig = array{
 *     form_type?: scalar|Param|null, // Must be one of standard, horizontal // Default: "standard"
 * }
 * @psalm-type SonataExporterConfig = array{
 *     exporter?: array{
 *         default_writers?: list<scalar|Param|null>,
 *     },
 *     writers?: array{
 *         csv?: array{
 *             filename?: scalar|Param|null, // path to the output file // Default: "php://output"
 *             delimiter?: scalar|Param|null, // delimits csv values // Default: ","
 *             enclosure?: scalar|Param|null, // will be used when a value contains the delimiter // Default: "\""
 *             escape?: scalar|Param|null, // will be used when a value contains the enclosure // Default: "\\"
 *             show_headers?: bool|Param, // add column names as the first line // Default: true
 *             with_bom?: bool|Param, // include the byte order mark // Default: false
 *         },
 *         json?: array{
 *             filename?: scalar|Param|null, // path to the output file // Default: "php://output"
 *         },
 *         xls?: array{
 *             filename?: scalar|Param|null, // path to the output file // Default: "php://output"
 *             show_headers?: bool|Param, // add column names as the first line // Default: true
 *         },
 *         xlsx?: array{
 *             filename?: scalar|Param|null, // path to the output file // Default: "php://output"
 *             show_headers?: bool|Param, // add column names as the first line // Default: true
 *             show_filters?: bool|Param, // add filters in the first line // Default: true
 *         },
 *         xml?: array{
 *             filename?: scalar|Param|null, // path to the output file // Default: "php://output"
 *             show_headers?: bool|Param, // add column names as the first line // Default: true
 *             main_element?: scalar|Param|null, // name of the wrapping element // Default: "datas"
 *             child_element?: scalar|Param|null, // name of elements corresponding to rows // Default: "data"
 *         },
 *     },
 * }
 * @psalm-type SonataBlockConfig = array{
 *     profiler?: array{
 *         enabled?: scalar|Param|null, // Default: "%kernel.debug%"
 *         template?: scalar|Param|null, // Default: "@SonataBlock/Profiler/block.html.twig"
 *     },
 *     default_contexts?: list<scalar|Param|null>,
 *     context_manager?: scalar|Param|null, // Default: "sonata.block.context_manager.default"
 *     http_cache?: bool|Param, // Deprecated: The "http_cache" option is deprecated and not doing anything anymore since sonata-project/block-bundle 5.0. It will be removed in 6.0. // Default: false
 *     templates?: array{
 *         block_base?: scalar|Param|null, // Default: null
 *         block_container?: scalar|Param|null, // Default: null
 *     },
 *     container?: array{ // block container configuration
 *         types?: list<scalar|Param|null>,
 *         templates?: list<scalar|Param|null>,
 *     },
 *     blocks?: array<string, array{ // Default: []
 *         contexts?: list<scalar|Param|null>,
 *         templates?: list<array{ // Default: []
 *             name?: scalar|Param|null,
 *             template?: scalar|Param|null,
 *         }>,
 *         settings?: array<string, scalar|Param|null>,
 *         exception?: array{
 *             filter?: scalar|Param|null, // Default: null
 *             renderer?: scalar|Param|null, // Default: null
 *         },
 *     }>,
 *     blocks_by_class?: array<string, array{ // Default: []
 *         settings?: array<string, scalar|Param|null>,
 *     }>,
 *     exception?: array{
 *         default?: array{
 *             filter?: scalar|Param|null, // Default: "debug_only"
 *             renderer?: scalar|Param|null, // Default: "throw"
 *         },
 *         filters?: array<string, scalar|Param|null>,
 *         renderers?: array<string, scalar|Param|null>,
 *     },
 * }
 * @psalm-type SonataSeoConfig = array{
 *     encoding?: scalar|Param|null, // Default: "UTF-8"
 *     page?: array{
 *         default?: scalar|Param|null, // Default: "sonata.seo.page.default"
 *         head?: array<string, scalar|Param|null>,
 *         metas?: array<string, array<string, scalar|Param|null>>,
 *         separator?: scalar|Param|null, // Default: " - "
 *         title?: scalar|Param|null, // Default: ""
 *         title_prefix?: scalar|Param|null, // Default: null
 *         title_suffix?: scalar|Param|null, // Default: null
 *     },
 *     sitemap?: array{
 *         doctrine_orm?: list<mixed>,
 *         services?: list<mixed>,
 *     },
 * }
 * @psalm-type WinzouStateMachineConfig = array<string, array{ // Default: []
 *     class?: scalar|Param|null,
 *     graph?: scalar|Param|null, // Default: "default"
 *     property_path?: scalar|Param|null, // Default: "state"
 *     state_machine_class?: scalar|Param|null, // Default: "SM\\StateMachine\\StateMachine"
 *     states?: array<string, scalar|Param|null>,
 *     transitions?: array<string, array{ // Default: []
 *         from?: list<scalar|Param|null>,
 *         to?: scalar|Param|null,
 *     }>,
 *     callbacks?: array{
 *         guard?: array<string, array{ // Default: []
 *             on?: mixed,
 *             from?: mixed,
 *             to?: mixed,
 *             excluded_on?: mixed,
 *             excluded_from?: mixed,
 *             excluded_to?: mixed,
 *             do?: mixed,
 *             disabled?: scalar|Param|null, // Default: false
 *             priority?: scalar|Param|null, // Default: 0
 *             args?: list<scalar|Param|null>,
 *         }>,
 *         before?: array<string, array{ // Default: []
 *             on?: mixed,
 *             from?: mixed,
 *             to?: mixed,
 *             excluded_on?: mixed,
 *             excluded_from?: mixed,
 *             excluded_to?: mixed,
 *             do?: mixed,
 *             disabled?: scalar|Param|null, // Default: false
 *             priority?: scalar|Param|null, // Default: 0
 *             args?: list<scalar|Param|null>,
 *         }>,
 *         after?: array<string, array{ // Default: []
 *             on?: mixed,
 *             from?: mixed,
 *             to?: mixed,
 *             excluded_on?: mixed,
 *             excluded_from?: mixed,
 *             excluded_to?: mixed,
 *             do?: mixed,
 *             disabled?: scalar|Param|null, // Default: false
 *             priority?: scalar|Param|null, // Default: 0
 *             args?: list<scalar|Param|null>,
 *         }>,
 *     },
 * }>
 * @psalm-type SyliusStateMachineAbstractionConfig = array{
 *     default_adapter?: scalar|Param|null, // Default: "symfony_workflow"
 *     graphs_to_adapters_mapping?: array<string, scalar|Param|null>,
 * }
 * @psalm-type JmsSerializerConfig = array{
 *     twig_enabled?: scalar|Param|null, // Default: "default"
 *     profiler?: scalar|Param|null, // Default: true
 *     enum_support?: scalar|Param|null, // Default: false
 *     default_value_property_reader_support?: scalar|Param|null, // Default: false
 *     handlers?: array{
 *         datetime?: array{
 *             default_format?: scalar|Param|null, // Default: "Y-m-d\\TH:i:sP"
 *             default_deserialization_formats?: list<scalar|Param|null>,
 *             default_timezone?: scalar|Param|null, // Default: "Europe/Paris"
 *             cdata?: scalar|Param|null, // Default: true
 *         },
 *         array_collection?: array{
 *             initialize_excluded?: bool|Param, // Default: false
 *         },
 *         symfony_uid?: array{
 *             default_format?: scalar|Param|null, // Default: "canonical"
 *             cdata?: scalar|Param|null, // Default: true
 *         },
 *     },
 *     subscribers?: array{
 *         doctrine_proxy?: array{
 *             initialize_excluded?: bool|Param, // Default: false
 *             initialize_virtual_types?: bool|Param, // Default: false
 *         },
 *     },
 *     object_constructors?: array{
 *         doctrine?: bool|array{
 *             enabled?: bool|Param, // Default: true
 *             fallback_strategy?: "null"|"exception"|"fallback"|Param, // Default: "null"
 *         },
 *     },
 *     property_naming?: Param|string|array{
 *         id?: scalar|Param|null,
 *         separator?: scalar|Param|null, // Default: "_"
 *         lower_case?: bool|Param, // Default: true
 *     },
 *     expression_evaluator?: Param|string|array{
 *         id?: scalar|Param|null, // Default: "jms_serializer.expression_evaluator"
 *     },
 *     metadata?: array{
 *         warmup?: array{
 *             paths?: array{
 *                 included?: list<scalar|Param|null>,
 *                 excluded?: list<scalar|Param|null>,
 *             },
 *         },
 *         cache?: scalar|Param|null, // Default: "file"
 *         debug?: bool|Param, // Default: true
 *         file_cache?: array{
 *             dir?: scalar|Param|null, // Default: null
 *         },
 *         include_interfaces?: bool|Param, // Default: false
 *         auto_detection?: bool|Param, // Default: true
 *         infer_types_from_doc_block?: bool|Param, // Default: false
 *         infer_types_from_doctrine_metadata?: bool|Param, // Infers type information from Doctrine metadata if no explicit type has been defined for a property. // Default: true
 *         directories?: array<string, array{ // Default: []
 *             path?: scalar|Param|null,
 *             namespace_prefix?: scalar|Param|null, // Default: ""
 *         }>,
 *     },
 *     visitors?: array{
 *         json_serialization?: array{
 *             depth?: scalar|Param|null,
 *             options?: scalar|Param|null, // Default: 1024
 *         },
 *         json_deserialization?: array{
 *             options?: scalar|Param|null, // Default: 0
 *             strict?: bool|Param, // Default: false
 *         },
 *         xml_serialization?: array{
 *             version?: scalar|Param|null,
 *             encoding?: scalar|Param|null,
 *             format_output?: bool|Param, // Default: false
 *             default_root_name?: scalar|Param|null,
 *             default_root_ns?: scalar|Param|null, // Default: ""
 *         },
 *         xml_deserialization?: array{
 *             doctype_whitelist?: list<scalar|Param|null>,
 *             external_entities?: bool|Param, // Default: false
 *             options?: scalar|Param|null, // Default: 0
 *         },
 *     },
 *     default_context?: array{
 *         serialization?: Param|string|array{
 *             id?: scalar|Param|null,
 *             serialize_null?: scalar|Param|null, // Flag if null values should be serialized
 *             enable_max_depth_checks?: scalar|Param|null, // Flag to enable the max-depth exclusion strategy
 *             attributes?: array<string, scalar|Param|null>,
 *             groups?: list<scalar|Param|null>,
 *             version?: scalar|Param|null, // Application version to use in exclusion strategies
 *         },
 *         deserialization?: Param|string|array{
 *             id?: scalar|Param|null,
 *             serialize_null?: scalar|Param|null, // Flag if null values should be serialized
 *             enable_max_depth_checks?: scalar|Param|null, // Flag to enable the max-depth exclusion strategy
 *             attributes?: array<string, scalar|Param|null>,
 *             groups?: list<scalar|Param|null>,
 *             version?: scalar|Param|null, // Application version to use in exclusion strategies
 *         },
 *     },
 *     instances?: array<string, array{ // Default: []
 *         inherit?: bool|Param, // Default: false
 *         enum_support?: scalar|Param|null, // Default: false
 *         default_value_property_reader_support?: scalar|Param|null, // Default: false
 *         handlers?: array{
 *             datetime?: array{
 *                 default_format?: scalar|Param|null, // Default: "Y-m-d\\TH:i:sP"
 *                 default_deserialization_formats?: list<scalar|Param|null>,
 *                 default_timezone?: scalar|Param|null, // Default: "Europe/Paris"
 *                 cdata?: scalar|Param|null, // Default: true
 *             },
 *             array_collection?: array{
 *                 initialize_excluded?: bool|Param, // Default: false
 *             },
 *             symfony_uid?: array{
 *                 default_format?: scalar|Param|null, // Default: "canonical"
 *                 cdata?: scalar|Param|null, // Default: true
 *             },
 *         },
 *         subscribers?: array{
 *             doctrine_proxy?: array{
 *                 initialize_excluded?: bool|Param, // Default: false
 *                 initialize_virtual_types?: bool|Param, // Default: false
 *             },
 *         },
 *         object_constructors?: array{
 *             doctrine?: bool|array{
 *                 enabled?: bool|Param, // Default: true
 *                 fallback_strategy?: "null"|"exception"|"fallback"|Param, // Default: "null"
 *             },
 *         },
 *         property_naming?: Param|string|array{
 *             id?: scalar|Param|null,
 *             separator?: scalar|Param|null, // Default: "_"
 *             lower_case?: bool|Param, // Default: true
 *         },
 *         expression_evaluator?: Param|string|array{
 *             id?: scalar|Param|null, // Default: "jms_serializer.expression_evaluator"
 *         },
 *         metadata?: array{
 *             warmup?: array{
 *                 paths?: array{
 *                     included?: list<scalar|Param|null>,
 *                     excluded?: list<scalar|Param|null>,
 *                 },
 *             },
 *             cache?: scalar|Param|null, // Default: "file"
 *             debug?: bool|Param, // Default: true
 *             file_cache?: array{
 *                 dir?: scalar|Param|null, // Default: null
 *             },
 *             include_interfaces?: bool|Param, // Default: false
 *             auto_detection?: bool|Param, // Default: true
 *             infer_types_from_doc_block?: bool|Param, // Default: false
 *             infer_types_from_doctrine_metadata?: bool|Param, // Infers type information from Doctrine metadata if no explicit type has been defined for a property. // Default: true
 *             directories?: array<string, array{ // Default: []
 *                 path?: scalar|Param|null,
 *                 namespace_prefix?: scalar|Param|null, // Default: ""
 *             }>,
 *         },
 *         visitors?: array{
 *             json_serialization?: array{
 *                 depth?: scalar|Param|null,
 *                 options?: scalar|Param|null, // Default: 1024
 *             },
 *             json_deserialization?: array{
 *                 options?: scalar|Param|null, // Default: 0
 *                 strict?: bool|Param, // Default: false
 *             },
 *             xml_serialization?: array{
 *                 version?: scalar|Param|null,
 *                 encoding?: scalar|Param|null,
 *                 format_output?: bool|Param, // Default: false
 *                 default_root_name?: scalar|Param|null,
 *                 default_root_ns?: scalar|Param|null, // Default: ""
 *             },
 *             xml_deserialization?: array{
 *                 doctype_whitelist?: list<scalar|Param|null>,
 *                 external_entities?: bool|Param, // Default: false
 *                 options?: scalar|Param|null, // Default: 0
 *             },
 *         },
 *         default_context?: array{
 *             serialization?: Param|string|array{
 *                 id?: scalar|Param|null,
 *                 serialize_null?: scalar|Param|null, // Flag if null values should be serialized
 *                 enable_max_depth_checks?: scalar|Param|null, // Flag to enable the max-depth exclusion strategy
 *                 attributes?: array<string, scalar|Param|null>,
 *                 groups?: list<scalar|Param|null>,
 *                 version?: scalar|Param|null, // Application version to use in exclusion strategies
 *             },
 *             deserialization?: Param|string|array{
 *                 id?: scalar|Param|null,
 *                 serialize_null?: scalar|Param|null, // Flag if null values should be serialized
 *                 enable_max_depth_checks?: scalar|Param|null, // Flag to enable the max-depth exclusion strategy
 *                 attributes?: array<string, scalar|Param|null>,
 *                 groups?: list<scalar|Param|null>,
 *                 version?: scalar|Param|null, // Application version to use in exclusion strategies
 *             },
 *         },
 *     }>,
 * }
 * @psalm-type BazingaHateoasConfig = array{
 *     metadata?: array{
 *         cache?: scalar|Param|null, // Default: "file"
 *         file_cache?: array{
 *             dir?: scalar|Param|null, // Default: "%kernel.cache_dir%/hateoas"
 *         },
 *     },
 *     serializer?: array{
 *         json?: scalar|Param|null, // Default: "hateoas.serializer.json_hal"
 *         xml?: scalar|Param|null, // Default: "hateoas.serializer.xml"
 *     },
 *     twig_extension?: bool|array{
 *         enabled?: bool|Param, // Default: true
 *     },
 * }
 * @psalm-type FrameworkConfig = array{
 *     secret?: scalar|Param|null,
 *     http_method_override?: bool|Param, // Set true to enable support for the '_method' request parameter to determine the intended HTTP method on POST requests. // Default: false
 *     allowed_http_method_override?: null|list<string|Param>,
 *     trust_x_sendfile_type_header?: scalar|Param|null, // Set true to enable support for xsendfile in binary file responses. // Default: "%env(bool:default::SYMFONY_TRUST_X_SENDFILE_TYPE_HEADER)%"
 *     ide?: scalar|Param|null, // Default: "%env(default::SYMFONY_IDE)%"
 *     test?: bool|Param,
 *     default_locale?: scalar|Param|null, // Default: "en"
 *     set_locale_from_accept_language?: bool|Param, // Whether to use the Accept-Language HTTP header to set the Request locale (only when the "_locale" request attribute is not passed). // Default: false
 *     set_content_language_from_locale?: bool|Param, // Whether to set the Content-Language HTTP header on the Response using the Request locale. // Default: false
 *     enabled_locales?: list<scalar|Param|null>,
 *     trusted_hosts?: Param|string|list<scalar|Param|null>,
 *     trusted_proxies?: mixed, // Default: ["%env(default::SYMFONY_TRUSTED_PROXIES)%"]
 *     trusted_headers?: Param|string|list<scalar|Param|null>,
 *     error_controller?: scalar|Param|null, // Default: "error_controller"
 *     handle_all_throwables?: bool|Param, // HttpKernel will handle all kinds of \Throwable. // Default: true
 *     csrf_protection?: bool|array{
 *         enabled?: scalar|Param|null, // Default: null
 *         stateless_token_ids?: list<scalar|Param|null>,
 *         check_header?: scalar|Param|null, // Whether to check the CSRF token in a header in addition to a cookie when using stateless protection. // Default: false
 *         cookie_name?: scalar|Param|null, // The name of the cookie to use when using stateless protection. // Default: "csrf-token"
 *     },
 *     form?: bool|array{ // Form configuration
 *         enabled?: bool|Param, // Default: true
 *         csrf_protection?: bool|array{
 *             enabled?: scalar|Param|null, // Default: null
 *             token_id?: scalar|Param|null, // Default: null
 *             field_name?: scalar|Param|null, // Default: "_token"
 *             field_attr?: array<string, scalar|Param|null>,
 *         },
 *     },
 *     http_cache?: bool|array{ // HTTP cache configuration
 *         enabled?: bool|Param, // Default: false
 *         debug?: bool|Param, // Default: "%kernel.debug%"
 *         trace_level?: "none"|"short"|"full"|Param,
 *         trace_header?: scalar|Param|null,
 *         default_ttl?: int|Param,
 *         private_headers?: list<scalar|Param|null>,
 *         skip_response_headers?: list<scalar|Param|null>,
 *         allow_reload?: bool|Param,
 *         allow_revalidate?: bool|Param,
 *         stale_while_revalidate?: int|Param,
 *         stale_if_error?: int|Param,
 *         terminate_on_cache_hit?: bool|Param,
 *     },
 *     esi?: bool|array{ // ESI configuration
 *         enabled?: bool|Param, // Default: false
 *     },
 *     ssi?: bool|array{ // SSI configuration
 *         enabled?: bool|Param, // Default: false
 *     },
 *     fragments?: bool|array{ // Fragments configuration
 *         enabled?: bool|Param, // Default: false
 *         hinclude_default_template?: scalar|Param|null, // Default: null
 *         path?: scalar|Param|null, // Default: "/_fragment"
 *     },
 *     profiler?: bool|array{ // Profiler configuration
 *         enabled?: bool|Param, // Default: false
 *         collect?: bool|Param, // Default: true
 *         collect_parameter?: scalar|Param|null, // The name of the parameter to use to enable or disable collection on a per request basis. // Default: null
 *         only_exceptions?: bool|Param, // Default: false
 *         only_main_requests?: bool|Param, // Default: false
 *         dsn?: scalar|Param|null, // Default: "file:%kernel.cache_dir%/profiler"
 *         collect_serializer_data?: bool|Param, // Enables the serializer data collector and profiler panel. // Default: false
 *     },
 *     workflows?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *         workflows?: array<string, array{ // Default: []
 *             audit_trail?: bool|array{
 *                 enabled?: bool|Param, // Default: false
 *             },
 *             type?: "workflow"|"state_machine"|Param, // Default: "state_machine"
 *             marking_store?: array{
 *                 type?: "method"|Param,
 *                 property?: scalar|Param|null,
 *                 service?: scalar|Param|null,
 *             },
 *             supports?: Param|string|list<scalar|Param|null>,
 *             definition_validators?: list<scalar|Param|null>,
 *             support_strategy?: scalar|Param|null,
 *             initial_marking?: \BackedEnum|Param|string|list<scalar|Param|null>,
 *             events_to_dispatch?: null|list<string|Param>,
 *             places?: Param|string|list<array{ // Default: []
 *                 name?: scalar|Param|null,
 *                 metadata?: array<string, mixed>,
 *             }>,
 *             transitions?: list<array{ // Default: []
 *                 name?: string|Param,
 *                 guard?: string|Param, // An expression to block the transition.
 *                 from?: \BackedEnum|Param|string|list<array{ // Default: []
 *                     place?: string|Param,
 *                     weight?: int|Param, // Default: 1
 *                 }>,
 *                 to?: \BackedEnum|Param|string|list<array{ // Default: []
 *                     place?: string|Param,
 *                     weight?: int|Param, // Default: 1
 *                 }>,
 *                 weight?: int|Param, // Default: 1
 *                 metadata?: array<string, mixed>,
 *             }>,
 *             metadata?: array<string, mixed>,
 *         }>,
 *     },
 *     router?: bool|array{ // Router configuration
 *         enabled?: bool|Param, // Default: false
 *         resource?: scalar|Param|null,
 *         type?: scalar|Param|null,
 *         cache_dir?: scalar|Param|null, // Deprecated: Setting the "framework.router.cache_dir.cache_dir" configuration option is deprecated. It will be removed in version 8.0. // Default: "%kernel.build_dir%"
 *         default_uri?: scalar|Param|null, // The default URI used to generate URLs in a non-HTTP context. // Default: null
 *         http_port?: scalar|Param|null, // Default: 80
 *         https_port?: scalar|Param|null, // Default: 443
 *         strict_requirements?: scalar|Param|null, // set to true to throw an exception when a parameter does not match the requirements set to false to disable exceptions when a parameter does not match the requirements (and return null instead) set to null to disable parameter checks against requirements 'true' is the preferred configuration in development mode, while 'false' or 'null' might be preferred in production // Default: true
 *         utf8?: bool|Param, // Default: true
 *     },
 *     session?: bool|array{ // Session configuration
 *         enabled?: bool|Param, // Default: false
 *         storage_factory_id?: scalar|Param|null, // Default: "session.storage.factory.native"
 *         handler_id?: scalar|Param|null, // Defaults to using the native session handler, or to the native *file* session handler if "save_path" is not null.
 *         name?: scalar|Param|null,
 *         cookie_lifetime?: scalar|Param|null,
 *         cookie_path?: scalar|Param|null,
 *         cookie_domain?: scalar|Param|null,
 *         cookie_secure?: true|false|"auto"|Param, // Default: "auto"
 *         cookie_httponly?: bool|Param, // Default: true
 *         cookie_samesite?: null|"lax"|"strict"|"none"|Param, // Default: "lax"
 *         use_cookies?: bool|Param,
 *         gc_divisor?: scalar|Param|null,
 *         gc_probability?: scalar|Param|null,
 *         gc_maxlifetime?: scalar|Param|null,
 *         save_path?: scalar|Param|null, // Defaults to "%kernel.share_dir%/sessions" if the "handler_id" option is not null.
 *         metadata_update_threshold?: int|Param, // Seconds to wait between 2 session metadata updates. // Default: 0
 *         sid_length?: int|Param, // Deprecated: Setting the "framework.session.sid_length.sid_length" configuration option is deprecated. It will be removed in version 8.0. No alternative is provided as PHP 8.4 has deprecated the related option.
 *         sid_bits_per_character?: int|Param, // Deprecated: Setting the "framework.session.sid_bits_per_character.sid_bits_per_character" configuration option is deprecated. It will be removed in version 8.0. No alternative is provided as PHP 8.4 has deprecated the related option.
 *     },
 *     request?: bool|array{ // Request configuration
 *         enabled?: bool|Param, // Default: false
 *         formats?: array<string, Param|string|list<scalar|Param|null>>,
 *     },
 *     assets?: bool|array{ // Assets configuration
 *         enabled?: bool|Param, // Default: true
 *         strict_mode?: bool|Param, // Throw an exception if an entry is missing from the manifest.json. // Default: false
 *         version_strategy?: scalar|Param|null, // Default: null
 *         version?: scalar|Param|null, // Default: null
 *         version_format?: scalar|Param|null, // Default: "%%s?%%s"
 *         json_manifest_path?: scalar|Param|null, // Default: null
 *         base_path?: scalar|Param|null, // Default: ""
 *         base_urls?: Param|string|list<scalar|Param|null>,
 *         packages?: array<string, array{ // Default: []
 *             strict_mode?: bool|Param, // Throw an exception if an entry is missing from the manifest.json. // Default: false
 *             version_strategy?: scalar|Param|null, // Default: null
 *             version?: scalar|Param|null,
 *             version_format?: scalar|Param|null, // Default: null
 *             json_manifest_path?: scalar|Param|null, // Default: null
 *             base_path?: scalar|Param|null, // Default: ""
 *             base_urls?: Param|string|list<scalar|Param|null>,
 *         }>,
 *     },
 *     asset_mapper?: bool|array{ // Asset Mapper configuration
 *         enabled?: bool|Param, // Default: false
 *         paths?: Param|string|array<string, scalar|Param|null>,
 *         excluded_patterns?: list<scalar|Param|null>,
 *         exclude_dotfiles?: bool|Param, // If true, any files starting with "." will be excluded from the asset mapper. // Default: true
 *         server?: bool|Param, // If true, a "dev server" will return the assets from the public directory (true in "debug" mode only by default). // Default: true
 *         public_prefix?: scalar|Param|null, // The public path where the assets will be written to (and served from when "server" is true). // Default: "/assets/"
 *         missing_import_mode?: "strict"|"warn"|"ignore"|Param, // Behavior if an asset cannot be found when imported from JavaScript or CSS files - e.g. "import './non-existent.js'". "strict" means an exception is thrown, "warn" means a warning is logged, "ignore" means the import is left as-is. // Default: "warn"
 *         extensions?: array<string, scalar|Param|null>,
 *         importmap_path?: scalar|Param|null, // The path of the importmap.php file. // Default: "%kernel.project_dir%/importmap.php"
 *         importmap_polyfill?: scalar|Param|null, // The importmap name that will be used to load the polyfill. Set to false to disable. // Default: "es-module-shims"
 *         importmap_script_attributes?: array<string, scalar|Param|null>,
 *         vendor_dir?: scalar|Param|null, // The directory to store JavaScript vendors. // Default: "%kernel.project_dir%/assets/vendor"
 *         precompress?: bool|array{ // Precompress assets with Brotli, Zstandard and gzip.
 *             enabled?: bool|Param, // Default: false
 *             formats?: list<scalar|Param|null>,
 *             extensions?: list<scalar|Param|null>,
 *         },
 *     },
 *     translator?: bool|array{ // Translator configuration
 *         enabled?: bool|Param, // Default: true
 *         fallbacks?: Param|string|list<scalar|Param|null>,
 *         logging?: bool|Param, // Default: false
 *         formatter?: scalar|Param|null, // Default: "translator.formatter.default"
 *         cache_dir?: scalar|Param|null, // Default: "%kernel.cache_dir%/translations"
 *         default_path?: scalar|Param|null, // The default path used to load translations. // Default: "%kernel.project_dir%/translations"
 *         paths?: list<scalar|Param|null>,
 *         pseudo_localization?: bool|array{
 *             enabled?: bool|Param, // Default: false
 *             accents?: bool|Param, // Default: true
 *             expansion_factor?: float|Param, // Default: 1.0
 *             brackets?: bool|Param, // Default: true
 *             parse_html?: bool|Param, // Default: false
 *             localizable_html_attributes?: list<scalar|Param|null>,
 *         },
 *         providers?: array<string, array{ // Default: []
 *             dsn?: scalar|Param|null,
 *             domains?: list<scalar|Param|null>,
 *             locales?: list<scalar|Param|null>,
 *         }>,
 *         globals?: array<string, Param|string|array{ // Default: []
 *             value?: mixed,
 *             message?: string|Param,
 *             parameters?: array<string, scalar|Param|null>,
 *             domain?: string|Param,
 *         }>,
 *     },
 *     validation?: bool|array{ // Validation configuration
 *         enabled?: bool|Param, // Default: true
 *         cache?: scalar|Param|null, // Deprecated: Setting the "framework.validation.cache.cache" configuration option is deprecated. It will be removed in version 8.0.
 *         enable_attributes?: bool|Param, // Default: true
 *         static_method?: Param|string|list<scalar|Param|null>,
 *         translation_domain?: scalar|Param|null, // Default: "validators"
 *         email_validation_mode?: "html5"|"html5-allow-no-tld"|"strict"|"loose"|Param, // Default: "html5"
 *         mapping?: array{
 *             paths?: list<scalar|Param|null>,
 *         },
 *         not_compromised_password?: bool|array{
 *             enabled?: bool|Param, // When disabled, compromised passwords will be accepted as valid. // Default: true
 *             endpoint?: scalar|Param|null, // API endpoint for the NotCompromisedPassword Validator. // Default: null
 *         },
 *         disable_translation?: bool|Param, // Default: false
 *         auto_mapping?: array<string, array{ // Default: []
 *             services?: list<scalar|Param|null>,
 *         }>,
 *     },
 *     annotations?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *     },
 *     serializer?: bool|array{ // Serializer configuration
 *         enabled?: bool|Param, // Default: true
 *         enable_attributes?: bool|Param, // Default: true
 *         name_converter?: scalar|Param|null,
 *         circular_reference_handler?: scalar|Param|null,
 *         max_depth_handler?: scalar|Param|null,
 *         mapping?: array{
 *             paths?: list<scalar|Param|null>,
 *         },
 *         default_context?: array<string, mixed>,
 *         named_serializers?: array<string, array{ // Default: []
 *             name_converter?: scalar|Param|null,
 *             default_context?: array<string, mixed>,
 *             include_built_in_normalizers?: bool|Param, // Whether to include the built-in normalizers // Default: true
 *             include_built_in_encoders?: bool|Param, // Whether to include the built-in encoders // Default: true
 *         }>,
 *     },
 *     property_access?: bool|array{ // Property access configuration
 *         enabled?: bool|Param, // Default: true
 *         magic_call?: bool|Param, // Default: false
 *         magic_get?: bool|Param, // Default: true
 *         magic_set?: bool|Param, // Default: true
 *         throw_exception_on_invalid_index?: bool|Param, // Default: false
 *         throw_exception_on_invalid_property_path?: bool|Param, // Default: true
 *     },
 *     type_info?: bool|array{ // Type info configuration
 *         enabled?: bool|Param, // Default: true
 *         aliases?: array<string, scalar|Param|null>,
 *     },
 *     property_info?: bool|array{ // Property info configuration
 *         enabled?: bool|Param, // Default: true
 *         with_constructor_extractor?: bool|Param, // Registers the constructor extractor.
 *     },
 *     cache?: array{ // Cache configuration
 *         prefix_seed?: scalar|Param|null, // Used to namespace cache keys when using several apps with the same shared backend. // Default: "_%kernel.project_dir%.%kernel.container_class%"
 *         app?: scalar|Param|null, // App related cache pools configuration. // Default: "cache.adapter.filesystem"
 *         system?: scalar|Param|null, // System related cache pools configuration. // Default: "cache.adapter.system"
 *         directory?: scalar|Param|null, // Default: "%kernel.share_dir%/pools/app"
 *         default_psr6_provider?: scalar|Param|null,
 *         default_redis_provider?: scalar|Param|null, // Default: "redis://localhost"
 *         default_valkey_provider?: scalar|Param|null, // Default: "valkey://localhost"
 *         default_memcached_provider?: scalar|Param|null, // Default: "memcached://localhost"
 *         default_doctrine_dbal_provider?: scalar|Param|null, // Default: "database_connection"
 *         default_pdo_provider?: scalar|Param|null, // Default: null
 *         pools?: array<string, array{ // Default: []
 *             adapters?: Param|string|list<scalar|Param|null>,
 *             tags?: scalar|Param|null, // Default: null
 *             public?: bool|Param, // Default: false
 *             default_lifetime?: scalar|Param|null, // Default lifetime of the pool.
 *             provider?: scalar|Param|null, // Overwrite the setting from the default provider for this adapter.
 *             early_expiration_message_bus?: scalar|Param|null,
 *             clearer?: scalar|Param|null,
 *         }>,
 *     },
 *     php_errors?: array{ // PHP errors handling configuration
 *         log?: mixed, // Use the application logger instead of the PHP logger for logging PHP errors. // Default: true
 *         throw?: bool|Param, // Throw PHP errors as \ErrorException instances. // Default: true
 *     },
 *     exceptions?: array<string, array{ // Default: []
 *         log_level?: scalar|Param|null, // The level of log message. Null to let Symfony decide. // Default: null
 *         status_code?: scalar|Param|null, // The status code of the response. Null or 0 to let Symfony decide. // Default: null
 *         log_channel?: scalar|Param|null, // The channel of log message. Null to let Symfony decide. // Default: null
 *     }>,
 *     web_link?: bool|array{ // Web links configuration
 *         enabled?: bool|Param, // Default: true
 *     },
 *     lock?: Param|bool|string|array{ // Lock configuration
 *         enabled?: bool|Param, // Default: true
 *         resources?: Param|string|array<string, Param|string|list<scalar|Param|null>>,
 *     },
 *     semaphore?: Param|bool|string|array{ // Semaphore configuration
 *         enabled?: bool|Param, // Default: false
 *         resources?: Param|string|array<string, scalar|Param|null>,
 *     },
 *     messenger?: bool|array{ // Messenger configuration
 *         enabled?: bool|Param, // Default: true
 *         routing?: array<string, Param|string|array{ // Default: []
 *             senders?: list<scalar|Param|null>,
 *         }>,
 *         serializer?: array{
 *             default_serializer?: scalar|Param|null, // Service id to use as the default serializer for the transports. // Default: "messenger.transport.native_php_serializer"
 *             symfony_serializer?: array{
 *                 format?: scalar|Param|null, // Serialization format for the messenger.transport.symfony_serializer service (which is not the serializer used by default). // Default: "json"
 *                 context?: array<string, mixed>,
 *             },
 *         },
 *         transports?: array<string, Param|string|array{ // Default: []
 *             dsn?: scalar|Param|null,
 *             serializer?: scalar|Param|null, // Service id of a custom serializer to use. // Default: null
 *             options?: array<string, mixed>,
 *             failure_transport?: scalar|Param|null, // Transport name to send failed messages to (after all retries have failed). // Default: null
 *             retry_strategy?: Param|string|array{
 *                 service?: scalar|Param|null, // Service id to override the retry strategy entirely. // Default: null
 *                 max_retries?: int|Param, // Default: 3
 *                 delay?: int|Param, // Time in ms to delay (or the initial value when multiplier is used). // Default: 1000
 *                 multiplier?: float|Param, // If greater than 1, delay will grow exponentially for each retry: this delay = (delay * (multiple ^ retries)). // Default: 2
 *                 max_delay?: int|Param, // Max time in ms that a retry should ever be delayed (0 = infinite). // Default: 0
 *                 jitter?: float|Param, // Randomness to apply to the delay (between 0 and 1). // Default: 0.1
 *             },
 *             rate_limiter?: scalar|Param|null, // Rate limiter name to use when processing messages. // Default: null
 *         }>,
 *         failure_transport?: scalar|Param|null, // Transport name to send failed messages to (after all retries have failed). // Default: null
 *         stop_worker_on_signals?: Param|int|string|list<scalar|Param|null>,
 *         default_bus?: scalar|Param|null, // Default: null
 *         buses?: array<string, array{ // Default: {"messenger.bus.default":{"default_middleware":{"enabled":true,"allow_no_handlers":false,"allow_no_senders":true},"middleware":[]}}
 *             default_middleware?: Param|bool|string|array{
 *                 enabled?: bool|Param, // Default: true
 *                 allow_no_handlers?: bool|Param, // Default: false
 *                 allow_no_senders?: bool|Param, // Default: true
 *             },
 *             middleware?: Param|string|list<Param|string|array{ // Default: []
 *                 id?: scalar|Param|null,
 *                 arguments?: list<mixed>,
 *             }>,
 *         }>,
 *     },
 *     scheduler?: bool|array{ // Scheduler configuration
 *         enabled?: bool|Param, // Default: true
 *     },
 *     disallow_search_engine_index?: bool|Param, // Enabled by default when debug is enabled. // Default: true
 *     http_client?: bool|array{ // HTTP Client configuration
 *         enabled?: bool|Param, // Default: true
 *         max_host_connections?: int|Param, // The maximum number of connections to a single host.
 *         default_options?: array{
 *             headers?: array<string, mixed>,
 *             vars?: array<string, mixed>,
 *             max_redirects?: int|Param, // The maximum number of redirects to follow.
 *             http_version?: scalar|Param|null, // The default HTTP version, typically 1.1 or 2.0, leave to null for the best version.
 *             resolve?: array<string, scalar|Param|null>,
 *             proxy?: scalar|Param|null, // The URL of the proxy to pass requests through or null for automatic detection.
 *             no_proxy?: scalar|Param|null, // A comma separated list of hosts that do not require a proxy to be reached.
 *             timeout?: float|Param, // The idle timeout, defaults to the "default_socket_timeout" ini parameter.
 *             max_duration?: float|Param, // The maximum execution time for the request+response as a whole.
 *             bindto?: scalar|Param|null, // A network interface name, IP address, a host name or a UNIX socket to bind to.
 *             verify_peer?: bool|Param, // Indicates if the peer should be verified in a TLS context.
 *             verify_host?: bool|Param, // Indicates if the host should exist as a certificate common name.
 *             cafile?: scalar|Param|null, // A certificate authority file.
 *             capath?: scalar|Param|null, // A directory that contains multiple certificate authority files.
 *             local_cert?: scalar|Param|null, // A PEM formatted certificate file.
 *             local_pk?: scalar|Param|null, // A private key file.
 *             passphrase?: scalar|Param|null, // The passphrase used to encrypt the "local_pk" file.
 *             ciphers?: scalar|Param|null, // A list of TLS ciphers separated by colons, commas or spaces (e.g. "RC3-SHA:TLS13-AES-128-GCM-SHA256"...)
 *             peer_fingerprint?: array{ // Associative array: hashing algorithm => hash(es).
 *                 sha1?: mixed,
 *                 pin-sha256?: mixed,
 *                 md5?: mixed,
 *             },
 *             crypto_method?: scalar|Param|null, // The minimum version of TLS to accept; must be one of STREAM_CRYPTO_METHOD_TLSv*_CLIENT constants.
 *             extra?: array<string, mixed>,
 *             rate_limiter?: scalar|Param|null, // Rate limiter name to use for throttling requests. // Default: null
 *             caching?: bool|array{ // Caching configuration.
 *                 enabled?: bool|Param, // Default: false
 *                 cache_pool?: string|Param, // The taggable cache pool to use for storing the responses. // Default: "cache.http_client"
 *                 shared?: bool|Param, // Indicates whether the cache is shared (public) or private. // Default: true
 *                 max_ttl?: int|Param, // The maximum TTL (in seconds) allowed for cached responses. Null means no cap. // Default: null
 *             },
 *             retry_failed?: bool|array{
 *                 enabled?: bool|Param, // Default: false
 *                 retry_strategy?: scalar|Param|null, // service id to override the retry strategy. // Default: null
 *                 http_codes?: Param|int|string|array<string, array{ // Default: []
 *                     code?: int|Param,
 *                     methods?: Param|string|list<string|Param>,
 *                 }>,
 *                 max_retries?: int|Param, // Default: 3
 *                 delay?: int|Param, // Time in ms to delay (or the initial value when multiplier is used). // Default: 1000
 *                 multiplier?: float|Param, // If greater than 1, delay will grow exponentially for each retry: delay * (multiple ^ retries). // Default: 2
 *                 max_delay?: int|Param, // Max time in ms that a retry should ever be delayed (0 = infinite). // Default: 0
 *                 jitter?: float|Param, // Randomness in percent (between 0 and 1) to apply to the delay. // Default: 0.1
 *             },
 *         },
 *         mock_response_factory?: scalar|Param|null, // The id of the service that should generate mock responses. It should be either an invokable or an iterable.
 *         scoped_clients?: array<string, Param|string|array{ // Default: []
 *             scope?: scalar|Param|null, // The regular expression that the request URL must match before adding the other options. When none is provided, the base URI is used instead. The regular expression should end with a "/", for example "https://api\.github\.com/", so that it doesn't match other hosts.
 *             base_uri?: scalar|Param|null, // The URI to resolve relative URLs, following rules in RFC 3985, section 2.
 *             auth_basic?: scalar|Param|null, // An HTTP Basic authentication "username:password".
 *             auth_bearer?: scalar|Param|null, // A token enabling HTTP Bearer authorization.
 *             auth_ntlm?: scalar|Param|null, // A "username:password" pair to use Microsoft NTLM authentication (requires the cURL extension).
 *             query?: array<string, scalar|Param|null>,
 *             headers?: array<string, mixed>,
 *             max_redirects?: int|Param, // The maximum number of redirects to follow.
 *             http_version?: scalar|Param|null, // The default HTTP version, typically 1.1 or 2.0, leave to null for the best version.
 *             resolve?: array<string, scalar|Param|null>,
 *             proxy?: scalar|Param|null, // The URL of the proxy to pass requests through or null for automatic detection.
 *             no_proxy?: scalar|Param|null, // A comma separated list of hosts that do not require a proxy to be reached.
 *             timeout?: float|Param, // The idle timeout, defaults to the "default_socket_timeout" ini parameter.
 *             max_duration?: float|Param, // The maximum execution time for the request+response as a whole.
 *             bindto?: scalar|Param|null, // A network interface name, IP address, a host name or a UNIX socket to bind to.
 *             verify_peer?: bool|Param, // Indicates if the peer should be verified in a TLS context.
 *             verify_host?: bool|Param, // Indicates if the host should exist as a certificate common name.
 *             cafile?: scalar|Param|null, // A certificate authority file.
 *             capath?: scalar|Param|null, // A directory that contains multiple certificate authority files.
 *             local_cert?: scalar|Param|null, // A PEM formatted certificate file.
 *             local_pk?: scalar|Param|null, // A private key file.
 *             passphrase?: scalar|Param|null, // The passphrase used to encrypt the "local_pk" file.
 *             ciphers?: scalar|Param|null, // A list of TLS ciphers separated by colons, commas or spaces (e.g. "RC3-SHA:TLS13-AES-128-GCM-SHA256"...).
 *             peer_fingerprint?: array{ // Associative array: hashing algorithm => hash(es).
 *                 sha1?: mixed,
 *                 pin-sha256?: mixed,
 *                 md5?: mixed,
 *             },
 *             crypto_method?: scalar|Param|null, // The minimum version of TLS to accept; must be one of STREAM_CRYPTO_METHOD_TLSv*_CLIENT constants.
 *             extra?: array<string, mixed>,
 *             rate_limiter?: scalar|Param|null, // Rate limiter name to use for throttling requests. // Default: null
 *             caching?: bool|array{ // Caching configuration.
 *                 enabled?: bool|Param, // Default: false
 *                 cache_pool?: string|Param, // The taggable cache pool to use for storing the responses. // Default: "cache.http_client"
 *                 shared?: bool|Param, // Indicates whether the cache is shared (public) or private. // Default: true
 *                 max_ttl?: int|Param, // The maximum TTL (in seconds) allowed for cached responses. Null means no cap. // Default: null
 *             },
 *             retry_failed?: bool|array{
 *                 enabled?: bool|Param, // Default: false
 *                 retry_strategy?: scalar|Param|null, // service id to override the retry strategy. // Default: null
 *                 http_codes?: Param|int|string|array<string, array{ // Default: []
 *                     code?: int|Param,
 *                     methods?: Param|string|list<string|Param>,
 *                 }>,
 *                 max_retries?: int|Param, // Default: 3
 *                 delay?: int|Param, // Time in ms to delay (or the initial value when multiplier is used). // Default: 1000
 *                 multiplier?: float|Param, // If greater than 1, delay will grow exponentially for each retry: delay * (multiple ^ retries). // Default: 2
 *                 max_delay?: int|Param, // Max time in ms that a retry should ever be delayed (0 = infinite). // Default: 0
 *                 jitter?: float|Param, // Randomness in percent (between 0 and 1) to apply to the delay. // Default: 0.1
 *             },
 *         }>,
 *     },
 *     mailer?: bool|array{ // Mailer configuration
 *         enabled?: bool|Param, // Default: true
 *         message_bus?: scalar|Param|null, // The message bus to use. Defaults to the default bus if the Messenger component is installed. // Default: null
 *         dsn?: scalar|Param|null, // Default: null
 *         transports?: array<string, scalar|Param|null>,
 *         envelope?: array{ // Mailer Envelope configuration
 *             sender?: scalar|Param|null,
 *             recipients?: Param|string|list<scalar|Param|null>,
 *             allowed_recipients?: Param|string|list<scalar|Param|null>,
 *         },
 *         headers?: array<string, Param|string|array{ // Default: []
 *             value?: mixed,
 *         }>,
 *         dkim_signer?: bool|array{ // DKIM signer configuration
 *             enabled?: bool|Param, // Default: false
 *             key?: scalar|Param|null, // Key content, or path to key (in PEM format with the `file://` prefix) // Default: ""
 *             domain?: scalar|Param|null, // Default: ""
 *             select?: scalar|Param|null, // Default: ""
 *             passphrase?: scalar|Param|null, // The private key passphrase // Default: ""
 *             options?: array<string, mixed>,
 *         },
 *         smime_signer?: bool|array{ // S/MIME signer configuration
 *             enabled?: bool|Param, // Default: false
 *             key?: scalar|Param|null, // Path to key (in PEM format) // Default: ""
 *             certificate?: scalar|Param|null, // Path to certificate (in PEM format without the `file://` prefix) // Default: ""
 *             passphrase?: scalar|Param|null, // The private key passphrase // Default: null
 *             extra_certificates?: scalar|Param|null, // Default: null
 *             sign_options?: int|Param, // Default: null
 *         },
 *         smime_encrypter?: bool|array{ // S/MIME encrypter configuration
 *             enabled?: bool|Param, // Default: false
 *             repository?: scalar|Param|null, // S/MIME certificate repository service. This service shall implement the `Symfony\Component\Mailer\EventListener\SmimeCertificateRepositoryInterface`. // Default: ""
 *             cipher?: int|Param, // A set of algorithms used to encrypt the message // Default: null
 *         },
 *     },
 *     secrets?: bool|array{
 *         enabled?: bool|Param, // Default: true
 *         vault_directory?: scalar|Param|null, // Default: "%kernel.project_dir%/config/secrets/%kernel.runtime_environment%"
 *         local_dotenv_file?: scalar|Param|null, // Default: "%kernel.project_dir%/.env.%kernel.environment%.local"
 *         decryption_env_var?: scalar|Param|null, // Default: "base64:default::SYMFONY_DECRYPTION_SECRET"
 *     },
 *     notifier?: bool|array{ // Notifier configuration
 *         enabled?: bool|Param, // Default: false
 *         message_bus?: scalar|Param|null, // The message bus to use. Defaults to the default bus if the Messenger component is installed. // Default: null
 *         chatter_transports?: array<string, scalar|Param|null>,
 *         texter_transports?: array<string, scalar|Param|null>,
 *         notification_on_failed_messages?: bool|Param, // Default: false
 *         channel_policy?: array<string, Param|string|list<scalar|Param|null>>,
 *         admin_recipients?: list<array{ // Default: []
 *             email?: scalar|Param|null,
 *             phone?: scalar|Param|null, // Default: ""
 *         }>,
 *     },
 *     rate_limiter?: bool|array{ // Rate limiter configuration
 *         enabled?: bool|Param, // Default: false
 *         limiters?: array<string, array{ // Default: []
 *             lock_factory?: scalar|Param|null, // The service ID of the lock factory used by this limiter (or null to disable locking). // Default: "auto"
 *             cache_pool?: scalar|Param|null, // The cache pool to use for storing the current limiter state. // Default: "cache.rate_limiter"
 *             storage_service?: scalar|Param|null, // The service ID of a custom storage implementation, this precedes any configured "cache_pool". // Default: null
 *             policy?: "fixed_window"|"token_bucket"|"sliding_window"|"compound"|"no_limit"|Param, // The algorithm to be used by this limiter.
 *             limiters?: Param|string|list<scalar|Param|null>,
 *             limit?: int|Param, // The maximum allowed hits in a fixed interval or burst.
 *             interval?: scalar|Param|null, // Configures the fixed interval if "policy" is set to "fixed_window" or "sliding_window". The value must be a number followed by "second", "minute", "hour", "day", "week" or "month" (or their plural equivalent).
 *             rate?: array{ // Configures the fill rate if "policy" is set to "token_bucket".
 *                 interval?: scalar|Param|null, // Configures the rate interval. The value must be a number followed by "second", "minute", "hour", "day", "week" or "month" (or their plural equivalent).
 *                 amount?: int|Param, // Amount of tokens to add each interval. // Default: 1
 *             },
 *         }>,
 *     },
 *     uid?: bool|array{ // Uid configuration
 *         enabled?: bool|Param, // Default: true
 *         default_uuid_version?: 7|6|4|1|Param, // Default: 7
 *         name_based_uuid_version?: 5|3|Param, // Default: 5
 *         name_based_uuid_namespace?: scalar|Param|null,
 *         time_based_uuid_version?: 7|6|1|Param, // Default: 7
 *         time_based_uuid_node?: scalar|Param|null,
 *     },
 *     html_sanitizer?: bool|array{ // HtmlSanitizer configuration
 *         enabled?: bool|Param, // Default: false
 *         sanitizers?: array<string, array{ // Default: []
 *             allow_safe_elements?: bool|Param, // Allows "safe" elements and attributes. // Default: false
 *             allow_static_elements?: bool|Param, // Allows all static elements and attributes from the W3C Sanitizer API standard. // Default: false
 *             allow_elements?: array<string, mixed>,
 *             block_elements?: Param|string|list<string|Param>,
 *             drop_elements?: Param|string|list<string|Param>,
 *             allow_attributes?: array<string, mixed>,
 *             drop_attributes?: array<string, mixed>,
 *             force_attributes?: array<string, array<string, string|Param>>,
 *             force_https_urls?: bool|Param, // Transforms URLs using the HTTP scheme to use the HTTPS scheme instead. // Default: false
 *             allowed_link_schemes?: Param|string|list<string|Param>,
 *             allowed_link_hosts?: Param|null|string|list<string|Param>,
 *             allow_relative_links?: bool|Param, // Allows relative URLs to be used in links href attributes. // Default: false
 *             allowed_media_schemes?: Param|string|list<string|Param>,
 *             allowed_media_hosts?: Param|null|string|list<string|Param>,
 *             allow_relative_medias?: bool|Param, // Allows relative URLs to be used in media source attributes (img, audio, video, ...). // Default: false
 *             with_attribute_sanitizers?: Param|string|list<string|Param>,
 *             without_attribute_sanitizers?: Param|string|list<string|Param>,
 *             max_input_length?: int|Param, // The maximum length allowed for the sanitized input. // Default: 0
 *         }>,
 *     },
 *     webhook?: bool|array{ // Webhook configuration
 *         enabled?: bool|Param, // Default: false
 *         message_bus?: scalar|Param|null, // The message bus to use. // Default: "messenger.default_bus"
 *         routing?: array<string, array{ // Default: []
 *             service?: scalar|Param|null,
 *             secret?: scalar|Param|null, // The secret used to verify incoming request signatures. It must be set in production: with an empty value, depending on the parser, requests from any sender are accepted or every request is rejected. // Default: ""
 *         }>,
 *     },
 *     remote_event?: bool|array{ // RemoteEvent configuration
 *         enabled?: bool|Param, // Default: false
 *     },
 *     json_streamer?: bool|array{ // JSON streamer configuration
 *         enabled?: bool|Param, // Default: false
 *     },
 * }
 * @psalm-type SecurityConfig = array{
 *     access_denied_url?: scalar|Param|null, // Default: null
 *     session_fixation_strategy?: "none"|"migrate"|"invalidate"|Param, // Default: "migrate"
 *     hide_user_not_found?: bool|Param, // Deprecated: The "hide_user_not_found" option is deprecated and will be removed in 8.0. Use the "expose_security_errors" option instead.
 *     expose_security_errors?: \Symfony\Component\Security\Http\Authentication\ExposeSecurityLevel::None|\Symfony\Component\Security\Http\Authentication\ExposeSecurityLevel::AccountStatus|\Symfony\Component\Security\Http\Authentication\ExposeSecurityLevel::All|Param, // Default: "none"
 *     erase_credentials?: bool|Param, // Default: true
 *     access_decision_manager?: array{
 *         strategy?: "affirmative"|"consensus"|"unanimous"|"priority"|Param,
 *         service?: scalar|Param|null,
 *         strategy_service?: scalar|Param|null,
 *         allow_if_all_abstain?: bool|Param, // Default: false
 *         allow_if_equal_granted_denied?: bool|Param, // Default: true
 *     },
 *     password_hashers?: array<string, Param|string|array{ // Default: []
 *         algorithm?: scalar|Param|null,
 *         migrate_from?: Param|string|list<scalar|Param|null>,
 *         hash_algorithm?: scalar|Param|null, // Name of hashing algorithm for PBKDF2 (i.e. sha256, sha512, etc..) See hash_algos() for a list of supported algorithms. // Default: "sha512"
 *         key_length?: scalar|Param|null, // Default: 40
 *         ignore_case?: bool|Param, // Default: false
 *         encode_as_base64?: bool|Param, // Default: true
 *         iterations?: scalar|Param|null, // Default: 5000
 *         cost?: int|Param, // Default: null
 *         memory_cost?: scalar|Param|null, // Default: null
 *         time_cost?: scalar|Param|null, // Default: null
 *         id?: scalar|Param|null,
 *     }>,
 *     providers?: array<string, array{ // Default: []
 *         id?: scalar|Param|null,
 *         chain?: array{
 *             providers?: Param|string|list<scalar|Param|null>,
 *         },
 *         entity?: array{
 *             class?: scalar|Param|null, // The full entity class name of your user class.
 *             property?: scalar|Param|null, // Default: null
 *             manager_name?: scalar|Param|null, // Default: null
 *         },
 *         lexik_jwt?: array{
 *             class?: scalar|Param|null, // Default: "Lexik\\Bundle\\JWTAuthenticationBundle\\Security\\User\\JWTUser"
 *         },
 *         memory?: array{
 *             users?: array<string, array{ // Default: []
 *                 password?: scalar|Param|null, // Default: null
 *                 roles?: Param|string|list<scalar|Param|null>,
 *             }>,
 *         },
 *         ldap?: array{
 *             service?: scalar|Param|null,
 *             base_dn?: scalar|Param|null,
 *             search_dn?: scalar|Param|null, // Default: null
 *             search_password?: scalar|Param|null, // Default: null
 *             extra_fields?: list<scalar|Param|null>,
 *             default_roles?: Param|string|list<scalar|Param|null>,
 *             role_fetcher?: scalar|Param|null, // Default: null
 *             uid_key?: scalar|Param|null, // Default: "sAMAccountName"
 *             filter?: scalar|Param|null, // Default: "({uid_key}={user_identifier})"
 *             password_attribute?: scalar|Param|null, // Default: null
 *         },
 *     }>,
 *     firewalls?: array<string, array{ // Default: []
 *         pattern?: scalar|Param|null,
 *         host?: scalar|Param|null,
 *         methods?: Param|string|list<scalar|Param|null>,
 *         security?: bool|Param, // Default: true
 *         user_checker?: scalar|Param|null, // The UserChecker to use when authenticating users in this firewall. // Default: "security.user_checker"
 *         request_matcher?: scalar|Param|null,
 *         access_denied_url?: scalar|Param|null,
 *         access_denied_handler?: scalar|Param|null,
 *         entry_point?: scalar|Param|null, // An enabled authenticator name or a service id that implements "Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface".
 *         provider?: scalar|Param|null,
 *         stateless?: bool|Param, // Default: false
 *         lazy?: bool|Param, // Default: false
 *         context?: scalar|Param|null,
 *         logout?: array{
 *             enable_csrf?: bool|Param|null, // Default: null
 *             csrf_token_id?: scalar|Param|null, // Default: "logout"
 *             csrf_parameter?: scalar|Param|null, // Default: "_csrf_token"
 *             csrf_token_manager?: scalar|Param|null,
 *             path?: scalar|Param|null, // Default: "/logout"
 *             target?: scalar|Param|null, // Default: "/"
 *             invalidate_session?: bool|Param, // Default: true
 *             clear_site_data?: Param|string|list<"*"|"cache"|"cookies"|"storage"|"executionContexts"|Param>,
 *             delete_cookies?: Param|string|array<string, array{ // Default: []
 *                 path?: scalar|Param|null, // Default: null
 *                 domain?: scalar|Param|null, // Default: null
 *                 secure?: scalar|Param|null, // Default: false
 *                 samesite?: scalar|Param|null, // Default: null
 *                 partitioned?: scalar|Param|null, // Default: false
 *             }>,
 *         },
 *         switch_user?: array{
 *             provider?: scalar|Param|null,
 *             parameter?: scalar|Param|null, // Default: "_switch_user"
 *             role?: scalar|Param|null, // Default: "ROLE_ALLOWED_TO_SWITCH"
 *             target_route?: scalar|Param|null, // Default: null
 *         },
 *         required_badges?: list<scalar|Param|null>,
 *         bearer_token?: array<mixed>,
 *         custom_authenticators?: list<scalar|Param|null>,
 *         login_throttling?: array{
 *             limiter?: scalar|Param|null, // A service id implementing "Symfony\Component\HttpFoundation\RateLimiter\RequestRateLimiterInterface".
 *             max_attempts?: int|Param, // Default: 5
 *             interval?: scalar|Param|null, // Default: "1 minute"
 *             lock_factory?: scalar|Param|null, // The service ID of the lock factory used by the login rate limiter ("auto" to use the default one when the Lock component is configured, or null to disable locking). // Default: "auto"
 *             cache_pool?: string|Param, // The cache pool to use for storing the limiter state // Default: "cache.rate_limiter"
 *             storage_service?: string|Param, // The service ID of a custom storage implementation, this precedes any configured "cache_pool" // Default: null
 *         },
 *         two_factor?: array{
 *             check_path?: scalar|Param|null, // Default: "/2fa_check"
 *             post_only?: bool|Param, // Default: true
 *             auth_form_path?: scalar|Param|null, // Default: "/2fa"
 *             always_use_default_target_path?: bool|Param, // Default: false
 *             default_target_path?: scalar|Param|null, // Default: "/"
 *             success_handler?: scalar|Param|null, // Default: null
 *             failure_handler?: scalar|Param|null, // Default: null
 *             authentication_required_handler?: scalar|Param|null, // Default: null
 *             auth_code_parameter_name?: scalar|Param|null, // Default: "_auth_code"
 *             trusted_parameter_name?: scalar|Param|null, // Default: "_trusted"
 *             remember_me_sets_trusted?: scalar|Param|null, // Default: false
 *             multi_factor?: bool|Param, // Default: false
 *             prepare_on_login?: bool|Param, // Default: false
 *             prepare_on_access_denied?: bool|Param, // Default: false
 *             enable_csrf?: scalar|Param|null, // Default: false
 *             csrf_parameter?: scalar|Param|null, // Default: "_csrf_token"
 *             csrf_token_id?: scalar|Param|null, // Default: "two_factor"
 *             csrf_header?: scalar|Param|null, // Default: null
 *             csrf_token_manager?: scalar|Param|null, // Default: "scheb_two_factor.csrf_token_manager"
 *             provider?: scalar|Param|null, // Default: null
 *         },
 *         jwt?: array{
 *             provider?: scalar|Param|null, // Default: null
 *             authenticator?: scalar|Param|null, // Default: "lexik_jwt_authentication.security.jwt_authenticator"
 *         },
 *         oauth2?: array<mixed>,
 *         x509?: array{
 *             provider?: scalar|Param|null,
 *             user?: scalar|Param|null, // Default: "SSL_CLIENT_S_DN_Email"
 *             credentials?: scalar|Param|null, // Default: "SSL_CLIENT_S_DN"
 *             user_identifier?: scalar|Param|null, // Default: "emailAddress"
 *         },
 *         remote_user?: array{
 *             provider?: scalar|Param|null,
 *             user?: scalar|Param|null, // Default: "REMOTE_USER"
 *         },
 *         login_link?: array{
 *             check_route?: scalar|Param|null, // Route that will validate the login link - e.g. "app_login_link_verify".
 *             check_post_only?: scalar|Param|null, // If true, only HTTP POST requests to "check_route" will be handled by the authenticator. // Default: false
 *             signature_properties?: list<scalar|Param|null>,
 *             lifetime?: int|Param, // The lifetime of the login link in seconds. // Default: 600
 *             max_uses?: int|Param, // Max number of times a login link can be used - null means unlimited within lifetime. // Default: null
 *             used_link_cache?: scalar|Param|null, // Cache service id used to expired links of max_uses is set.
 *             success_handler?: scalar|Param|null, // A service id that implements Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface.
 *             failure_handler?: scalar|Param|null, // A service id that implements Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface.
 *             provider?: scalar|Param|null, // The user provider to load users from.
 *             secret?: scalar|Param|null, // Default: "%kernel.secret%"
 *             always_use_default_target_path?: bool|Param, // Default: false
 *             default_target_path?: scalar|Param|null, // Default: "/"
 *             login_path?: scalar|Param|null, // Default: "/login"
 *             target_path_parameter?: scalar|Param|null, // Default: "_target_path"
 *             use_referer?: bool|Param, // Default: false
 *             failure_path?: scalar|Param|null, // Default: null
 *             failure_forward?: bool|Param, // Default: false
 *             failure_path_parameter?: scalar|Param|null, // Default: "_failure_path"
 *         },
 *         form_login?: array{
 *             provider?: scalar|Param|null,
 *             remember_me?: bool|Param, // Default: true
 *             success_handler?: scalar|Param|null,
 *             failure_handler?: scalar|Param|null,
 *             check_path?: scalar|Param|null, // Default: "/login_check"
 *             use_forward?: bool|Param, // Default: false
 *             login_path?: scalar|Param|null, // Default: "/login"
 *             username_parameter?: scalar|Param|null, // Default: "_username"
 *             password_parameter?: scalar|Param|null, // Default: "_password"
 *             csrf_parameter?: scalar|Param|null, // Default: "_csrf_token"
 *             csrf_token_id?: scalar|Param|null, // Default: "authenticate"
 *             enable_csrf?: bool|Param, // Default: false
 *             post_only?: bool|Param, // Default: true
 *             form_only?: bool|Param, // Default: false
 *             always_use_default_target_path?: bool|Param, // Default: false
 *             default_target_path?: scalar|Param|null, // Default: "/"
 *             target_path_parameter?: scalar|Param|null, // Default: "_target_path"
 *             use_referer?: bool|Param, // Default: false
 *             failure_path?: scalar|Param|null, // Default: null
 *             failure_forward?: bool|Param, // Default: false
 *             failure_path_parameter?: scalar|Param|null, // Default: "_failure_path"
 *         },
 *         form_login_ldap?: array{
 *             provider?: scalar|Param|null,
 *             remember_me?: bool|Param, // Default: true
 *             success_handler?: scalar|Param|null,
 *             failure_handler?: scalar|Param|null,
 *             check_path?: scalar|Param|null, // Default: "/login_check"
 *             use_forward?: bool|Param, // Default: false
 *             login_path?: scalar|Param|null, // Default: "/login"
 *             username_parameter?: scalar|Param|null, // Default: "_username"
 *             password_parameter?: scalar|Param|null, // Default: "_password"
 *             csrf_parameter?: scalar|Param|null, // Default: "_csrf_token"
 *             csrf_token_id?: scalar|Param|null, // Default: "authenticate"
 *             enable_csrf?: bool|Param, // Default: false
 *             post_only?: bool|Param, // Default: true
 *             form_only?: bool|Param, // Default: false
 *             always_use_default_target_path?: bool|Param, // Default: false
 *             default_target_path?: scalar|Param|null, // Default: "/"
 *             target_path_parameter?: scalar|Param|null, // Default: "_target_path"
 *             use_referer?: bool|Param, // Default: false
 *             failure_path?: scalar|Param|null, // Default: null
 *             failure_forward?: bool|Param, // Default: false
 *             failure_path_parameter?: scalar|Param|null, // Default: "_failure_path"
 *             service?: scalar|Param|null, // Default: "ldap"
 *             dn_string?: scalar|Param|null, // Default: "{user_identifier}"
 *             query_string?: scalar|Param|null,
 *             search_dn?: scalar|Param|null, // Default: ""
 *             search_password?: scalar|Param|null, // Default: ""
 *         },
 *         json_login?: array{
 *             provider?: scalar|Param|null,
 *             remember_me?: bool|Param, // Default: true
 *             success_handler?: scalar|Param|null,
 *             failure_handler?: scalar|Param|null,
 *             check_path?: scalar|Param|null, // Default: "/login_check"
 *             use_forward?: bool|Param, // Default: false
 *             login_path?: scalar|Param|null, // Default: "/login"
 *             username_path?: scalar|Param|null, // Default: "username"
 *             password_path?: scalar|Param|null, // Default: "password"
 *         },
 *         json_login_ldap?: array{
 *             provider?: scalar|Param|null,
 *             remember_me?: bool|Param, // Default: true
 *             success_handler?: scalar|Param|null,
 *             failure_handler?: scalar|Param|null,
 *             check_path?: scalar|Param|null, // Default: "/login_check"
 *             use_forward?: bool|Param, // Default: false
 *             login_path?: scalar|Param|null, // Default: "/login"
 *             username_path?: scalar|Param|null, // Default: "username"
 *             password_path?: scalar|Param|null, // Default: "password"
 *             service?: scalar|Param|null, // Default: "ldap"
 *             dn_string?: scalar|Param|null, // Default: "{user_identifier}"
 *             query_string?: scalar|Param|null,
 *             search_dn?: scalar|Param|null, // Default: ""
 *             search_password?: scalar|Param|null, // Default: ""
 *         },
 *         access_token?: array{
 *             provider?: scalar|Param|null,
 *             remember_me?: bool|Param, // Default: true
 *             success_handler?: scalar|Param|null,
 *             failure_handler?: scalar|Param|null,
 *             realm?: scalar|Param|null, // Default: null
 *             token_extractors?: Param|string|list<scalar|Param|null>,
 *             token_handler?: Param|string|array{
 *                 id?: scalar|Param|null,
 *                 oidc_user_info?: Param|string|array{
 *                     base_uri?: scalar|Param|null, // Base URI of the userinfo endpoint on the OIDC server, or the OIDC server URI to use the discovery (require "discovery" to be configured). The latter must end with a slash when it has a path, as the discovery path is resolved against it as a relative URL.
 *                     discovery?: array{ // Enable the OIDC discovery.
 *                         cache?: array{
 *                             id?: scalar|Param|null, // Cache service id to use to cache the OIDC discovery configuration.
 *                         },
 *                     },
 *                     claim?: scalar|Param|null, // Claim which contains the user identifier (e.g. sub, email, etc.). // Default: "sub"
 *                     client?: scalar|Param|null, // HttpClient service id to use to call the OIDC server.
 *                 },
 *                 oidc?: array{
 *                     discovery?: array{ // Enable the OIDC discovery.
 *                         base_uri?: Param|string|list<scalar|Param|null>,
 *                         cache?: array{
 *                             id?: scalar|Param|null, // Cache service id to use to cache the OIDC discovery configuration.
 *                         },
 *                     },
 *                     claim?: scalar|Param|null, // Claim which contains the user identifier (e.g.: sub, email..). // Default: "sub"
 *                     audience?: scalar|Param|null, // Audience set in the token, for validation purpose.
 *                     issuers?: list<scalar|Param|null>,
 *                     algorithm?: array<mixed>,
 *                     algorithms?: list<scalar|Param|null>,
 *                     key?: scalar|Param|null, // Deprecated: The "key" option is deprecated and will be removed in 8.0. Use the "keyset" option instead. // JSON-encoded JWK used to sign the token (must contain a "kty" key).
 *                     keyset?: scalar|Param|null, // JSON-encoded JWKSet used to sign the token (must contain a list of valid public keys).
 *                     encryption?: bool|array{
 *                         enabled?: bool|Param, // Default: false
 *                         enforce?: bool|Param, // When enabled, the token shall be encrypted. // Default: false
 *                         algorithms?: list<scalar|Param|null>,
 *                         keyset?: scalar|Param|null, // JSON-encoded JWKSet used to decrypt the token (must contain a list of valid private keys).
 *                     },
 *                 },
 *                 cas?: array{
 *                     validation_url?: scalar|Param|null, // CAS server validation URL
 *                     prefix?: scalar|Param|null, // CAS prefix // Default: "cas"
 *                     http_client?: scalar|Param|null, // HTTP Client service // Default: null
 *                 },
 *                 oauth2?: scalar|Param|null,
 *             },
 *         },
 *         refresh_jwt?: array{
 *             check_path?: scalar|Param|null, // Default: null
 *             provider?: scalar|Param|null,
 *             success_handler?: scalar|Param|null,
 *             failure_handler?: scalar|Param|null,
 *         },
 *         http_basic?: array{
 *             provider?: scalar|Param|null,
 *             realm?: scalar|Param|null, // Default: "Secured Area"
 *         },
 *         http_basic_ldap?: array{
 *             provider?: scalar|Param|null,
 *             realm?: scalar|Param|null, // Default: "Secured Area"
 *             service?: scalar|Param|null, // Default: "ldap"
 *             dn_string?: scalar|Param|null, // Default: "{user_identifier}"
 *             query_string?: scalar|Param|null,
 *             search_dn?: scalar|Param|null, // Default: ""
 *             search_password?: scalar|Param|null, // Default: ""
 *         },
 *         remember_me?: array{
 *             secret?: scalar|Param|null, // Default: "%kernel.secret%"
 *             service?: scalar|Param|null,
 *             user_providers?: Param|string|list<scalar|Param|null>,
 *             catch_exceptions?: bool|Param, // Default: true
 *             signature_properties?: list<scalar|Param|null>,
 *             token_provider?: Param|string|array{
 *                 service?: scalar|Param|null, // The service ID of a custom remember-me token provider.
 *                 doctrine?: bool|array{
 *                     enabled?: bool|Param, // Default: false
 *                     connection?: scalar|Param|null, // Default: null
 *                 },
 *             },
 *             token_verifier?: scalar|Param|null, // The service ID of a custom rememberme token verifier.
 *             name?: scalar|Param|null, // Default: "REMEMBERME"
 *             lifetime?: int|Param, // Default: 31536000
 *             path?: scalar|Param|null, // Default: "/"
 *             domain?: scalar|Param|null, // Default: null
 *             secure?: true|false|"auto"|Param, // Defaults to the value of "framework.session.cookie_secure", or to "auto".
 *             httponly?: bool|Param, // Default: true
 *             samesite?: null|"lax"|"strict"|"none"|Param, // Defaults to the value of "framework.session.cookie_samesite", or to "lax".
 *             always_remember_me?: bool|Param, // Default: false
 *             remember_me_parameter?: scalar|Param|null, // Default: "_remember_me"
 *         },
 *     }>,
 *     access_control?: list<array{ // Default: []
 *         request_matcher?: scalar|Param|null, // Default: null
 *         requires_channel?: scalar|Param|null, // Default: null
 *         path?: scalar|Param|null, // Use the urldecoded format. // Default: null
 *         host?: scalar|Param|null, // Default: null
 *         port?: int|Param, // Default: null
 *         ips?: Param|string|list<scalar|Param|null>,
 *         attributes?: array<string, scalar|Param|null>,
 *         route?: scalar|Param|null, // Default: null
 *         methods?: Param|string|list<scalar|Param|null>,
 *         allow_if?: scalar|Param|null, // Default: null
 *         roles?: Param|string|list<scalar|Param|null>,
 *     }>,
 *     role_hierarchy?: array<string, Param|string|list<scalar|Param|null>>,
 * }
 * @psalm-type TwigConfig = array{
 *     form_themes?: list<scalar|Param|null>,
 *     globals?: array<string, array{ // Default: []
 *         id?: scalar|Param|null,
 *         type?: scalar|Param|null,
 *         value?: mixed,
 *         ...<string, mixed>
 *     }>,
 *     autoescape_service?: scalar|Param|null, // Default: null
 *     autoescape_service_method?: scalar|Param|null, // Default: null
 *     base_template_class?: scalar|Param|null, // Deprecated: The child node "base_template_class" at path "twig.base_template_class" is deprecated.
 *     cache?: scalar|Param|null, // Default: true
 *     charset?: scalar|Param|null, // Default: "%kernel.charset%"
 *     debug?: bool|Param, // Default: "%kernel.debug%"
 *     strict_variables?: bool|Param, // Default: "%kernel.debug%"
 *     auto_reload?: scalar|Param|null,
 *     optimizations?: int|Param,
 *     default_path?: scalar|Param|null, // The default path used to load templates. // Default: "%kernel.project_dir%/templates"
 *     file_name_pattern?: Param|string|list<scalar|Param|null>,
 *     paths?: array<string, mixed>,
 *     date?: array{ // The default format options used by the date filter.
 *         format?: scalar|Param|null, // Default: "F j, Y H:i"
 *         interval_format?: scalar|Param|null, // Default: "%d days"
 *         timezone?: scalar|Param|null, // The timezone used when formatting dates, when set to null, the timezone returned by date_default_timezone_get() is used. // Default: null
 *     },
 *     number_format?: array{ // The default format options for the number_format filter.
 *         decimals?: int|Param, // Default: 0
 *         decimal_point?: scalar|Param|null, // Default: "."
 *         thousands_separator?: scalar|Param|null, // Default: ","
 *     },
 *     mailer?: array{
 *         html_to_text_converter?: scalar|Param|null, // A service implementing the "Symfony\Component\Mime\HtmlToTextConverter\HtmlToTextConverterInterface". // Default: null
 *     },
 * }
 * @psalm-type StofDoctrineExtensionsConfig = array{
 *     orm?: array<string, array{ // Default: []
 *         translatable?: scalar|Param|null, // Default: false
 *         timestampable?: scalar|Param|null, // Default: false
 *         blameable?: scalar|Param|null, // Default: false
 *         sluggable?: scalar|Param|null, // Default: false
 *         tree?: scalar|Param|null, // Default: false
 *         loggable?: scalar|Param|null, // Default: false
 *         ip_traceable?: scalar|Param|null, // Default: false
 *         sortable?: scalar|Param|null, // Default: false
 *         softdeleteable?: scalar|Param|null, // Default: false
 *         uploadable?: scalar|Param|null, // Default: false
 *         reference_integrity?: scalar|Param|null, // Default: false
 *     }>,
 *     mongodb?: array<string, array{ // Default: []
 *         translatable?: scalar|Param|null, // Default: false
 *         timestampable?: scalar|Param|null, // Default: false
 *         blameable?: scalar|Param|null, // Default: false
 *         sluggable?: scalar|Param|null, // Default: false
 *         tree?: scalar|Param|null, // Default: false
 *         loggable?: scalar|Param|null, // Default: false
 *         ip_traceable?: scalar|Param|null, // Default: false
 *         sortable?: scalar|Param|null, // Default: false
 *         softdeleteable?: scalar|Param|null, // Default: false
 *         uploadable?: scalar|Param|null, // Default: false
 *         reference_integrity?: scalar|Param|null, // Default: false
 *     }>,
 *     class?: array{
 *         translatable?: scalar|Param|null, // Default: "Gedmo\\Translatable\\TranslatableListener"
 *         timestampable?: scalar|Param|null, // Default: "Gedmo\\Timestampable\\TimestampableListener"
 *         blameable?: scalar|Param|null, // Default: "Gedmo\\Blameable\\BlameableListener"
 *         sluggable?: scalar|Param|null, // Default: "Gedmo\\Sluggable\\SluggableListener"
 *         tree?: scalar|Param|null, // Default: "Gedmo\\Tree\\TreeListener"
 *         loggable?: scalar|Param|null, // Default: "Gedmo\\Loggable\\LoggableListener"
 *         sortable?: scalar|Param|null, // Default: "Gedmo\\Sortable\\SortableListener"
 *         softdeleteable?: scalar|Param|null, // Default: "Gedmo\\SoftDeleteable\\SoftDeleteableListener"
 *         uploadable?: scalar|Param|null, // Default: "Gedmo\\Uploadable\\UploadableListener"
 *         reference_integrity?: scalar|Param|null, // Default: "Gedmo\\ReferenceIntegrity\\ReferenceIntegrityListener"
 *     },
 *     softdeleteable?: array{
 *         handle_post_flush_event?: bool|Param, // Default: false
 *     },
 *     uploadable?: array{
 *         default_file_path?: scalar|Param|null, // Default: null
 *         mime_type_guesser_class?: scalar|Param|null, // Default: "Stof\\DoctrineExtensionsBundle\\Uploadable\\MimeTypeGuesserAdapter"
 *         default_file_info_class?: scalar|Param|null, // Default: "Stof\\DoctrineExtensionsBundle\\Uploadable\\UploadedFileInfo"
 *         validate_writable_directory?: bool|Param, // Default: true
 *     },
 *     default_locale?: scalar|Param|null, // Default: "en"
 *     translation_fallback?: bool|Param, // Default: false
 *     persist_default_translation?: bool|Param, // Default: false
 *     skip_translation_on_load?: bool|Param, // Default: false
 *     metadata_cache_pool?: scalar|Param|null, // Default: null
 * }
 * @psalm-type MonologConfig = array{
 *     use_microseconds?: scalar|Param|null, // Default: true
 *     timezone?: string|Param, // The timezone used for the timestamp of every log record (e.g. "UTC" or "Europe/Paris"). Defaults to the PHP default timezone. // Default: null
 *     channels?: list<scalar|Param|null>,
 *     handlers?: array<string, array{ // Default: []
 *         type?: scalar|Param|null,
 *         id?: scalar|Param|null,
 *         enabled?: bool|Param, // Default: true
 *         priority?: scalar|Param|null, // Default: 0
 *         level?: scalar|Param|null, // Default: "DEBUG"
 *         bubble?: bool|Param, // Default: true
 *         interactive_only?: bool|Param, // Default: false
 *         app_name?: scalar|Param|null, // Default: null
 *         include_stacktraces?: bool|Param, // Default: false
 *         base_path?: scalar|Param|null, // Default: null
 *         process_psr_3_messages?: array{
 *             enabled?: bool|Param|null, // Default: null
 *             date_format?: scalar|Param|null,
 *             remove_used_context_fields?: bool|Param,
 *             ...<string, mixed>
 *         },
 *         path?: scalar|Param|null, // Default: "%kernel.logs_dir%/%kernel.environment%.log"
 *         file_permission?: scalar|Param|null, // Default: null
 *         use_locking?: bool|Param, // Default: false
 *         filename_format?: scalar|Param|null, // Default: "{filename}-{date}"
 *         date_format?: scalar|Param|null, // Default: "Y-m-d"
 *         ident?: scalar|Param|null, // Default: "php"
 *         logopts?: scalar|Param|null, // Default: 1
 *         facility?: scalar|Param|null, // Default: "user"
 *         max_files?: scalar|Param|null, // Default: 0
 *         action_level?: scalar|Param|null, // Default: "WARNING"
 *         activation_strategy?: scalar|Param|null, // Default: null
 *         stop_buffering?: bool|Param, // Default: true
 *         passthru_level?: scalar|Param|null, // Default: null
 *         excluded_http_codes?: list<array{ // Default: []
 *             code?: scalar|Param|null,
 *             urls?: list<scalar|Param|null>,
 *         }>,
 *         accepted_levels?: list<scalar|Param|null>,
 *         min_level?: scalar|Param|null, // Default: "DEBUG"
 *         max_level?: scalar|Param|null, // Default: "EMERGENCY"
 *         buffer_size?: scalar|Param|null, // Default: 0
 *         flush_on_overflow?: bool|Param, // Default: false
 *         handler?: scalar|Param|null,
 *         url?: scalar|Param|null,
 *         exchange?: scalar|Param|null,
 *         exchange_name?: scalar|Param|null, // Default: "log"
 *         channel?: scalar|Param|null, // Default: null
 *         bot_name?: scalar|Param|null, // Default: "Monolog"
 *         use_attachment?: scalar|Param|null, // Default: true
 *         use_short_attachment?: scalar|Param|null, // Default: false
 *         include_extra?: scalar|Param|null, // Default: false
 *         icon_emoji?: scalar|Param|null, // Default: null
 *         webhook_url?: scalar|Param|null,
 *         exclude_fields?: list<scalar|Param|null>,
 *         token?: scalar|Param|null,
 *         region?: scalar|Param|null,
 *         source?: scalar|Param|null,
 *         use_ssl?: bool|Param, // Default: true
 *         user?: mixed,
 *         title?: scalar|Param|null, // Default: null
 *         host?: scalar|Param|null, // Default: null
 *         port?: scalar|Param|null, // Default: 514
 *         rfc?: scalar|Param|null, // Default: 1
 *         config?: list<scalar|Param|null>,
 *         members?: list<scalar|Param|null>,
 *         connection_string?: scalar|Param|null,
 *         timeout?: scalar|Param|null,
 *         time?: scalar|Param|null, // Default: 60
 *         deduplication_level?: scalar|Param|null, // Default: 400
 *         store?: scalar|Param|null, // Default: null
 *         connection_timeout?: scalar|Param|null,
 *         persistent?: bool|Param,
 *         message_type?: scalar|Param|null, // Default: 0
 *         expand_newlines?: bool|Param, // Default: false
 *         parse_mode?: scalar|Param|null, // Default: null
 *         disable_webpage_preview?: bool|Param|null, // Default: null
 *         disable_notification?: bool|Param|null, // Default: null
 *         split_long_messages?: bool|Param, // Default: false
 *         delay_between_messages?: bool|Param, // Default: false
 *         topic?: int|Param, // Default: null
 *         factor?: int|Param, // Default: 1
 *         tags?: Param|string|list<scalar|Param|null>,
 *         console_formatter_options?: mixed, // Default: []
 *         formatter?: scalar|Param|null,
 *         nested?: bool|Param, // Default: false
 *         publisher?: Param|string|array{
 *             id?: scalar|Param|null,
 *             hostname?: scalar|Param|null,
 *             port?: scalar|Param|null, // Default: 12201
 *             chunk_size?: scalar|Param|null, // Default: 1420
 *             encoder?: "json"|"compressed_json"|Param,
 *         },
 *         mongodb?: Param|string|array{
 *             id?: scalar|Param|null, // ID of a MongoDB\Client service
 *             uri?: scalar|Param|null,
 *             username?: scalar|Param|null,
 *             password?: scalar|Param|null,
 *             database?: scalar|Param|null, // Default: "monolog"
 *             collection?: scalar|Param|null, // Default: "logs"
 *         },
 *         elasticsearch?: Param|string|array{
 *             id?: scalar|Param|null,
 *             hosts?: list<scalar|Param|null>,
 *             host?: scalar|Param|null,
 *             port?: scalar|Param|null, // Default: 9200
 *             transport?: scalar|Param|null, // Default: "Http"
 *             user?: scalar|Param|null, // Default: null
 *             password?: scalar|Param|null, // Default: null
 *         },
 *         index?: scalar|Param|null, // Default: "monolog"
 *         document_type?: scalar|Param|null, // Default: "logs"
 *         ignore_error?: scalar|Param|null, // Default: false
 *         redis?: Param|string|array{
 *             id?: scalar|Param|null,
 *             host?: scalar|Param|null,
 *             password?: scalar|Param|null, // Default: null
 *             port?: scalar|Param|null, // Default: 6379
 *             database?: scalar|Param|null, // Default: 0
 *             key_name?: scalar|Param|null, // Default: "monolog_redis"
 *         },
 *         predis?: Param|string|array{ // Deprecated: The "predis" option is deprecated and ignored, use the "redis" option to configure the Predis client.
 *             id?: scalar|Param|null,
 *             host?: scalar|Param|null,
 *         },
 *         from_email?: scalar|Param|null,
 *         to_email?: Param|string|list<scalar|Param|null>,
 *         subject?: scalar|Param|null,
 *         content_type?: scalar|Param|null, // Default: null
 *         headers?: list<scalar|Param|null>,
 *         parameters?: list<scalar|Param|null>,
 *         mailer?: scalar|Param|null, // Default: null
 *         email_prototype?: Param|string|array{
 *             id?: scalar|Param|null,
 *             method?: scalar|Param|null, // Default: null
 *         },
 *         verbosity_levels?: array{
 *             VERBOSITY_QUIET?: scalar|Param|null, // Default: "ERROR"
 *             VERBOSITY_NORMAL?: scalar|Param|null, // Default: "WARNING"
 *             VERBOSITY_VERBOSE?: scalar|Param|null, // Default: "NOTICE"
 *             VERBOSITY_VERY_VERBOSE?: scalar|Param|null, // Default: "INFO"
 *             VERBOSITY_DEBUG?: scalar|Param|null, // Default: "DEBUG"
 *         },
 *         channels?: Param|string|array{
 *             type?: scalar|Param|null,
 *             elements?: list<scalar|Param|null>,
 *             ...<string, mixed>
 *         },
 *     }>,
 * }
 * @psalm-type StimulusConfig = array{
 *     controller_paths?: list<scalar|Param|null>,
 *     controllers_json?: scalar|Param|null, // Default: "%kernel.project_dir%/assets/controllers.json"
 * }
 * @psalm-type ReactConfig = array{
 *     controllers_path?: scalar|Param|null, // The path to the directory where React controller components are stored - relevant only when using symfony/asset-mapper. // Default: "%kernel.project_dir%/assets/react/controllers"
 *     name_glob?: list<scalar|Param|null>,
 * }
 * @psalm-type WebpackEncoreConfig = array{
 *     output_path?: scalar|Param|null, // The path where Encore is building the assets - i.e. Encore.setOutputPath()
 *     crossorigin?: false|"anonymous"|"use-credentials"|Param, // crossorigin value when Encore.enableIntegrityHashes() is used, can be false (default), anonymous or use-credentials // Default: false
 *     preload?: bool|Param, // preload all rendered script and link tags automatically via the http2 Link header. // Default: false
 *     cache?: bool|Param, // Enable caching of the entry point file(s) // Default: false
 *     strict_mode?: bool|Param, // Throw an exception if the entrypoints.json file is missing or an entry is missing from the data // Default: true
 *     builds?: array<string, scalar|Param|null>,
 *     script_attributes?: array<string, scalar|Param|null>,
 *     link_attributes?: array<string, scalar|Param|null>,
 * }
 * @psalm-type VichUploaderConfig = array{
 *     default_filename_attribute_suffix?: scalar|Param|null, // Default: "_name"
 *     db_driver?: scalar|Param|null,
 *     storage?: scalar|Param|null, // Default: "file_system"
 *     use_flysystem_to_resolve_uri?: bool|Param, // Default: false
 *     twig?: scalar|Param|null, // twig requires templating // Default: true
 *     form?: scalar|Param|null, // Default: true
 *     metadata?: array{
 *         cache?: scalar|Param|null, // Default: "file"
 *         type?: scalar|Param|null, // Default: "attribute"
 *         file_cache?: array{
 *             dir?: scalar|Param|null, // Default: "%kernel.cache_dir%/vich_uploader"
 *         },
 *         auto_detection?: bool|Param, // Default: true
 *         directories?: list<array{ // Default: []
 *             path?: scalar|Param|null,
 *             namespace_prefix?: scalar|Param|null, // Default: ""
 *         }>,
 *     },
 *     mappings?: array<string, array{ // Default: []
 *         uri_prefix?: scalar|Param|null, // Default: "/uploads"
 *         upload_destination?: scalar|Param|null, // Default: null
 *         namer?: Param|string|array{
 *             service?: scalar|Param|null, // Default: null
 *             options?: mixed, // Default: null
 *         },
 *         directory_namer?: Param|string|array{
 *             service?: scalar|Param|null, // Default: null
 *             options?: mixed, // Default: null
 *         },
 *         delete_on_remove?: scalar|Param|null, // Default: true
 *         erase_fields?: scalar|Param|null, // Default: true
 *         delete_on_update?: scalar|Param|null, // Default: true
 *         inject_on_load?: scalar|Param|null, // Default: false
 *         namer_keep_extension?: scalar|Param|null, // Default: false
 *         db_driver?: scalar|Param|null, // Default: null
 *     }>,
 * }
 * @psalm-type DebugConfig = array{
 *     max_items?: int|Param, // Max number of displayed items past the first level, -1 means no limit. // Default: 2500
 *     min_depth?: int|Param, // Minimum tree depth to clone all the items, 1 is default. // Default: 1
 *     max_string_length?: int|Param, // Max length of displayed strings, -1 means no limit. // Default: -1
 *     dump_destination?: scalar|Param|null, // A stream URL where dumps should be written to. // Default: null
 *     theme?: "dark"|"light"|Param, // Changes the color of the dump() output when rendered directly on the templating. "dark" (default) or "light". // Default: "dark"
 * }
 * @psalm-type WebProfilerConfig = array{
 *     toolbar?: bool|array{ // Profiler toolbar configuration
 *         enabled?: bool|Param, // Default: false
 *         ajax_replace?: bool|Param, // Replace toolbar on AJAX requests // Default: false
 *     },
 *     intercept_redirects?: bool|Param, // Default: false
 *     excluded_ajax_paths?: scalar|Param|null, // Default: "^/((index|app(_[\\w]+)?)\\.php/)?_wdt"
 * }
 * @psalm-type TwigExtraConfig = array{
 *     cache?: bool|array{
 *         enabled?: bool|Param, // Default: true
 *     },
 *     html?: bool|array{
 *         enabled?: bool|Param, // Default: true
 *     },
 *     markdown?: bool|array{
 *         enabled?: bool|Param, // Default: true
 *     },
 *     intl?: bool|array{
 *         enabled?: bool|Param, // Default: true
 *     },
 *     cssinliner?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *     },
 *     inky?: bool|array{
 *         enabled?: bool|Param, // Default: false
 *     },
 *     string?: bool|array{
 *         enabled?: bool|Param, // Default: true
 *     },
 *     commonmark?: array{
 *         renderer?: array{ // Array of options for rendering HTML.
 *             block_separator?: scalar|Param|null,
 *             inner_separator?: scalar|Param|null,
 *             soft_break?: scalar|Param|null,
 *         },
 *         html_input?: "strip"|"allow"|"escape"|Param, // How to handle HTML input.
 *         allow_unsafe_links?: bool|Param, // Remove risky link and image URLs by setting this to false. // Default: true
 *         max_nesting_level?: int|Param, // The maximum nesting level for blocks. // Default: 9223372036854775807
 *         max_delimiters_per_line?: int|Param, // The maximum number of strong/emphasis delimiters per line. // Default: 9223372036854775807
 *         slug_normalizer?: array{ // Array of options for configuring how URL-safe slugs are created.
 *             instance?: mixed,
 *             max_length?: int|Param, // Default: 255
 *             unique?: mixed,
 *         },
 *         commonmark?: array{ // Array of options for configuring the CommonMark core extension.
 *             enable_em?: bool|Param, // Default: true
 *             enable_strong?: bool|Param, // Default: true
 *             use_asterisk?: bool|Param, // Default: true
 *             use_underscore?: bool|Param, // Default: true
 *             unordered_list_markers?: list<scalar|Param|null>,
 *         },
 *         ...<string, mixed>
 *     },
 * }
 * @psalm-type CocurSlugifyConfig = array{
 *     lowercase?: bool|Param,
 *     lowercase_after_regexp?: bool|Param,
 *     trim?: bool|Param,
 *     strip_tags?: bool|Param,
 *     separator?: scalar|Param|null,
 *     regexp?: scalar|Param|null,
 *     rulesets?: list<scalar|Param|null>,
 * }
 * @psalm-type TwigComponentConfig = array{
 *     defaults?: array<string, Param|string|array{ // Default: ["__deprecated__use_old_naming_behavior"]
 *         template_directory?: scalar|Param|null, // Default: "components"
 *         name_prefix?: scalar|Param|null, // Default: ""
 *     }>,
 *     anonymous_template_directory?: scalar|Param|null, // Defaults to `components`
 *     profiler?: bool|array{ // Enables the profiler for Twig Component
 *         enabled?: bool|Param, // Default: "%kernel.debug%"
 *         collect_components?: bool|Param, // Collect components instances // Default: true
 *     },
 *     controllers_json?: scalar|Param|null, // Deprecated: The "twig_component.controllers_json" config option is deprecated, and will be removed in 3.0. // Default: null
 * }
 * @psalm-type LiveComponentConfig = array{
 *     secret?: scalar|Param|null, // The secret used to compute fingerprints and checksums // Default: "%kernel.secret%"
 *     fetch_credentials?: "same-origin"|"include"|"omit"|Param, // The default fetch credentials mode for all Live Components ('same-origin', 'include', 'omit') // Default: "same-origin"
 * }
 * @psalm-type UxIconsConfig = array{
 *     icon_dir?: scalar|Param|null, // The local directory where icons are stored. // Default: "%kernel.project_dir%/assets/icons"
 *     default_icon_attributes?: array<string, scalar|Param|null>,
 *     icon_sets?: array<string, array{ // the icon set prefix (e.g. "acme") // Default: []
 *         path?: scalar|Param|null, // The local icon set directory path. (cannot be used with 'alias')
 *         alias?: scalar|Param|null, // The remote icon set identifier. (cannot be used with 'path')
 *         icon_attributes?: array<string, scalar|Param|null>,
 *         suffixes?: array<string, array{ // The suffix name (e.g. "solid", "20-solid") // Default: []
 *             icon_attributes?: array<string, scalar|Param|null>,
 *         }>,
 *     }>,
 *     aliases?: array<string, string|Param>,
 *     iconify?: bool|array{ // Configuration for the remote icon service.
 *         enabled?: bool|Param, // Default: true
 *         on_demand?: bool|Param, // Whether to download icons "on demand". // Default: true
 *         endpoint?: scalar|Param|null, // The endpoint for the Iconify icons API. // Default: "https://api.iconify.design"
 *     },
 *     ignore_not_found?: bool|Param, // Ignore error when an icon is not found. Set to 'true' to fail silently. // Default: false
 * }
 * @psalm-type SchebTwoFactorConfig = array{
 *     persister?: scalar|Param|null, // Default: "scheb_two_factor.persister.doctrine"
 *     model_manager_name?: scalar|Param|null, // Default: null
 *     security_tokens?: list<scalar|Param|null>,
 *     ip_whitelist?: list<scalar|Param|null>,
 *     ip_whitelist_provider?: scalar|Param|null, // Default: "scheb_two_factor.default_ip_whitelist_provider"
 *     two_factor_token_factory?: scalar|Param|null, // Default: "scheb_two_factor.default_token_factory"
 *     two_factor_provider_decider?: scalar|Param|null, // Default: "scheb_two_factor.default_provider_decider"
 *     two_factor_condition?: scalar|Param|null, // Default: null
 *     code_reuse_cache?: scalar|Param|null, // Default: null
 *     code_reuse_cache_duration?: int|Param, // Default: 60
 *     code_reuse_default_handler?: scalar|Param|null, // Default: null
 *     email?: bool|array{
 *         enabled?: scalar|Param|null, // Default: false
 *         mailer?: scalar|Param|null, // Default: null
 *         code_generator?: scalar|Param|null, // Default: "scheb_two_factor.security.email.default_code_generator"
 *         form_renderer?: scalar|Param|null, // Default: null
 *         sender_email?: scalar|Param|null, // Default: null
 *         sender_name?: scalar|Param|null, // Default: null
 *         template?: scalar|Param|null, // Default: "@SchebTwoFactor/Authentication/form.html.twig"
 *         digits?: int|Param, // Default: 4
 *     },
 * }
 * @psalm-type WhiteOctoberPagerfantaConfig = array{ // Deprecated: The "white_october_pagerfanta" configuration node is deprecated, migrate your configuration to the "babdev_pagerfanta" configuration node.
 *     exceptions_strategy?: array{
 *         out_of_range_page?: scalar|Param|null, // Default: "to_http_not_found"
 *         not_valid_current_page?: scalar|Param|null, // Default: "to_http_not_found"
 *     },
 *     default_view?: scalar|Param|null, // Default: "default"
 * }
 * @psalm-type ConfigType = array{
 *     imports?: ImportsConfig,
 *     parameters?: ParametersConfig,
 *     services?: ServicesConfig,
 *     sylius_resource?: SyliusResourceConfig,
 *     sylius_locale?: SyliusLocaleConfig,
 *     sylius_attribute?: SyliusAttributeConfig,
 *     sylius_taxation?: SyliusTaxationConfig,
 *     sylius_money?: SyliusMoneyConfig,
 *     sylius_order?: SyliusOrderConfig,
 *     sylius_product?: SyliusProductConfig,
 *     sylius_taxonomy?: SyliusTaxonomyConfig,
 *     sylius_currency?: SyliusCurrencyConfig,
 *     sylius_channel?: SyliusChannelConfig,
 *     sylius_promotion?: SyliusPromotionConfig,
 *     sylius_payment?: SyliusPaymentConfig,
 *     sylius_customer?: SyliusCustomerConfig,
 *     acseo_typesense?: AcseoTypesenseConfig,
 *     api_platform?: ApiPlatformConfig,
 *     babdev_pagerfanta?: BabdevPagerfantaConfig,
 *     doctrine?: DoctrineConfig,
 *     craue_config?: CraueConfigConfig,
 *     doctrine_migrations?: DoctrineMigrationsConfig,
 *     fos_js_routing?: FosJsRoutingConfig,
 *     fos_rest?: FosRestConfig,
 *     lexik_jwt_authentication?: LexikJwtAuthenticationConfig,
 *     gesdinet_jwt_refresh_token?: GesdinetJwtRefreshTokenConfig,
 *     nelmio_alice?: NelmioAliceConfig,
 *     fidry_alice_data_fixtures?: FidryAliceDataFixturesConfig,
 *     hautelook_alice?: HautelookAliceConfig,
 *     knp_paginator?: KnpPaginatorConfig,
 *     kreait_firebase?: KreaitFirebaseConfig,
 *     league_oauth2_server?: LeagueOauth2ServerConfig,
 *     liip_imagine?: LiipImagineConfig,
 *     m6_web_daemon?: M6WebDaemonConfig,
 *     nelmio_cors?: NelmioCorsConfig,
 *     mjml?: MjmlConfig,
 *     nucleos_user?: NucleosUserConfig,
 *     nucleos_profile?: NucleosProfileConfig,
 *     misd_phone_number?: MisdPhoneNumberConfig,
 *     oneup_flysystem?: OneupFlysystemConfig,
 *     oneup_uploader?: OneupUploaderConfig,
 *     httplug?: HttplugConfig,
 *     snc_redis?: SncRedisConfig,
 *     sonata_form?: SonataFormConfig,
 *     sonata_exporter?: SonataExporterConfig,
 *     sonata_block?: SonataBlockConfig,
 *     sonata_seo?: SonataSeoConfig,
 *     winzou_state_machine?: WinzouStateMachineConfig,
 *     sylius_state_machine_abstraction?: SyliusStateMachineAbstractionConfig,
 *     jms_serializer?: JmsSerializerConfig,
 *     bazinga_hateoas?: BazingaHateoasConfig,
 *     framework?: FrameworkConfig,
 *     security?: SecurityConfig,
 *     twig?: TwigConfig,
 *     stof_doctrine_extensions?: StofDoctrineExtensionsConfig,
 *     monolog?: MonologConfig,
 *     stimulus?: StimulusConfig,
 *     react?: ReactConfig,
 *     webpack_encore?: WebpackEncoreConfig,
 *     vich_uploader?: VichUploaderConfig,
 *     twig_extra?: TwigExtraConfig,
 *     cocur_slugify?: CocurSlugifyConfig,
 *     twig_component?: TwigComponentConfig,
 *     live_component?: LiveComponentConfig,
 *     ux_icons?: UxIconsConfig,
 *     scheb_two_factor?: SchebTwoFactorConfig,
 *     white_october_pagerfanta?: WhiteOctoberPagerfantaConfig,
 *     "when@dev"?: array{
 *         imports?: ImportsConfig,
 *         parameters?: ParametersConfig,
 *         services?: ServicesConfig,
 *         sylius_resource?: SyliusResourceConfig,
 *         sylius_locale?: SyliusLocaleConfig,
 *         sylius_attribute?: SyliusAttributeConfig,
 *         sylius_taxation?: SyliusTaxationConfig,
 *         sylius_money?: SyliusMoneyConfig,
 *         sylius_order?: SyliusOrderConfig,
 *         sylius_product?: SyliusProductConfig,
 *         sylius_taxonomy?: SyliusTaxonomyConfig,
 *         sylius_currency?: SyliusCurrencyConfig,
 *         sylius_channel?: SyliusChannelConfig,
 *         sylius_promotion?: SyliusPromotionConfig,
 *         sylius_payment?: SyliusPaymentConfig,
 *         sylius_customer?: SyliusCustomerConfig,
 *         acseo_typesense?: AcseoTypesenseConfig,
 *         api_platform?: ApiPlatformConfig,
 *         babdev_pagerfanta?: BabdevPagerfantaConfig,
 *         doctrine?: DoctrineConfig,
 *         craue_config?: CraueConfigConfig,
 *         doctrine_migrations?: DoctrineMigrationsConfig,
 *         fos_js_routing?: FosJsRoutingConfig,
 *         fos_rest?: FosRestConfig,
 *         lexik_jwt_authentication?: LexikJwtAuthenticationConfig,
 *         gesdinet_jwt_refresh_token?: GesdinetJwtRefreshTokenConfig,
 *         nelmio_alice?: NelmioAliceConfig,
 *         fidry_alice_data_fixtures?: FidryAliceDataFixturesConfig,
 *         hautelook_alice?: HautelookAliceConfig,
 *         knp_paginator?: KnpPaginatorConfig,
 *         kreait_firebase?: KreaitFirebaseConfig,
 *         league_oauth2_server?: LeagueOauth2ServerConfig,
 *         liip_imagine?: LiipImagineConfig,
 *         m6_web_daemon?: M6WebDaemonConfig,
 *         nelmio_cors?: NelmioCorsConfig,
 *         mjml?: MjmlConfig,
 *         nucleos_user?: NucleosUserConfig,
 *         nucleos_profile?: NucleosProfileConfig,
 *         misd_phone_number?: MisdPhoneNumberConfig,
 *         oneup_flysystem?: OneupFlysystemConfig,
 *         oneup_uploader?: OneupUploaderConfig,
 *         httplug?: HttplugConfig,
 *         snc_redis?: SncRedisConfig,
 *         sonata_form?: SonataFormConfig,
 *         sonata_exporter?: SonataExporterConfig,
 *         sonata_block?: SonataBlockConfig,
 *         sonata_seo?: SonataSeoConfig,
 *         winzou_state_machine?: WinzouStateMachineConfig,
 *         sylius_state_machine_abstraction?: SyliusStateMachineAbstractionConfig,
 *         jms_serializer?: JmsSerializerConfig,
 *         bazinga_hateoas?: BazingaHateoasConfig,
 *         framework?: FrameworkConfig,
 *         security?: SecurityConfig,
 *         twig?: TwigConfig,
 *         stof_doctrine_extensions?: StofDoctrineExtensionsConfig,
 *         monolog?: MonologConfig,
 *         stimulus?: StimulusConfig,
 *         react?: ReactConfig,
 *         webpack_encore?: WebpackEncoreConfig,
 *         vich_uploader?: VichUploaderConfig,
 *         debug?: DebugConfig,
 *         web_profiler?: WebProfilerConfig,
 *         twig_extra?: TwigExtraConfig,
 *         cocur_slugify?: CocurSlugifyConfig,
 *         twig_component?: TwigComponentConfig,
 *         live_component?: LiveComponentConfig,
 *         ux_icons?: UxIconsConfig,
 *         scheb_two_factor?: SchebTwoFactorConfig,
 *     },
 *     "when@prod"?: array{
 *         imports?: ImportsConfig,
 *         parameters?: ParametersConfig,
 *         services?: ServicesConfig,
 *         sylius_resource?: SyliusResourceConfig,
 *         sylius_locale?: SyliusLocaleConfig,
 *         sylius_attribute?: SyliusAttributeConfig,
 *         sylius_taxation?: SyliusTaxationConfig,
 *         sylius_money?: SyliusMoneyConfig,
 *         sylius_order?: SyliusOrderConfig,
 *         sylius_product?: SyliusProductConfig,
 *         sylius_taxonomy?: SyliusTaxonomyConfig,
 *         sylius_currency?: SyliusCurrencyConfig,
 *         sylius_channel?: SyliusChannelConfig,
 *         sylius_promotion?: SyliusPromotionConfig,
 *         sylius_payment?: SyliusPaymentConfig,
 *         sylius_customer?: SyliusCustomerConfig,
 *         acseo_typesense?: AcseoTypesenseConfig,
 *         api_platform?: ApiPlatformConfig,
 *         babdev_pagerfanta?: BabdevPagerfantaConfig,
 *         doctrine?: DoctrineConfig,
 *         craue_config?: CraueConfigConfig,
 *         doctrine_migrations?: DoctrineMigrationsConfig,
 *         fos_js_routing?: FosJsRoutingConfig,
 *         fos_rest?: FosRestConfig,
 *         lexik_jwt_authentication?: LexikJwtAuthenticationConfig,
 *         gesdinet_jwt_refresh_token?: GesdinetJwtRefreshTokenConfig,
 *         nelmio_alice?: NelmioAliceConfig,
 *         fidry_alice_data_fixtures?: FidryAliceDataFixturesConfig,
 *         hautelook_alice?: HautelookAliceConfig,
 *         knp_paginator?: KnpPaginatorConfig,
 *         kreait_firebase?: KreaitFirebaseConfig,
 *         league_oauth2_server?: LeagueOauth2ServerConfig,
 *         liip_imagine?: LiipImagineConfig,
 *         m6_web_daemon?: M6WebDaemonConfig,
 *         nelmio_cors?: NelmioCorsConfig,
 *         mjml?: MjmlConfig,
 *         nucleos_user?: NucleosUserConfig,
 *         nucleos_profile?: NucleosProfileConfig,
 *         misd_phone_number?: MisdPhoneNumberConfig,
 *         oneup_flysystem?: OneupFlysystemConfig,
 *         oneup_uploader?: OneupUploaderConfig,
 *         httplug?: HttplugConfig,
 *         sentry?: SentryConfig,
 *         snc_redis?: SncRedisConfig,
 *         sonata_form?: SonataFormConfig,
 *         sonata_exporter?: SonataExporterConfig,
 *         sonata_block?: SonataBlockConfig,
 *         sonata_seo?: SonataSeoConfig,
 *         winzou_state_machine?: WinzouStateMachineConfig,
 *         sylius_state_machine_abstraction?: SyliusStateMachineAbstractionConfig,
 *         jms_serializer?: JmsSerializerConfig,
 *         bazinga_hateoas?: BazingaHateoasConfig,
 *         framework?: FrameworkConfig,
 *         security?: SecurityConfig,
 *         twig?: TwigConfig,
 *         stof_doctrine_extensions?: StofDoctrineExtensionsConfig,
 *         monolog?: MonologConfig,
 *         stimulus?: StimulusConfig,
 *         react?: ReactConfig,
 *         webpack_encore?: WebpackEncoreConfig,
 *         vich_uploader?: VichUploaderConfig,
 *         twig_extra?: TwigExtraConfig,
 *         cocur_slugify?: CocurSlugifyConfig,
 *         twig_component?: TwigComponentConfig,
 *         live_component?: LiveComponentConfig,
 *         ux_icons?: UxIconsConfig,
 *         scheb_two_factor?: SchebTwoFactorConfig,
 *     },
 *     "when@test"?: array{
 *         imports?: ImportsConfig,
 *         parameters?: ParametersConfig,
 *         services?: ServicesConfig,
 *         sylius_resource?: SyliusResourceConfig,
 *         sylius_locale?: SyliusLocaleConfig,
 *         sylius_attribute?: SyliusAttributeConfig,
 *         sylius_taxation?: SyliusTaxationConfig,
 *         sylius_money?: SyliusMoneyConfig,
 *         sylius_order?: SyliusOrderConfig,
 *         sylius_product?: SyliusProductConfig,
 *         sylius_taxonomy?: SyliusTaxonomyConfig,
 *         sylius_currency?: SyliusCurrencyConfig,
 *         sylius_channel?: SyliusChannelConfig,
 *         sylius_promotion?: SyliusPromotionConfig,
 *         sylius_payment?: SyliusPaymentConfig,
 *         sylius_customer?: SyliusCustomerConfig,
 *         acseo_typesense?: AcseoTypesenseConfig,
 *         api_platform?: ApiPlatformConfig,
 *         babdev_pagerfanta?: BabdevPagerfantaConfig,
 *         doctrine?: DoctrineConfig,
 *         craue_config?: CraueConfigConfig,
 *         doctrine_migrations?: DoctrineMigrationsConfig,
 *         fos_js_routing?: FosJsRoutingConfig,
 *         fos_rest?: FosRestConfig,
 *         lexik_jwt_authentication?: LexikJwtAuthenticationConfig,
 *         gesdinet_jwt_refresh_token?: GesdinetJwtRefreshTokenConfig,
 *         nelmio_alice?: NelmioAliceConfig,
 *         fidry_alice_data_fixtures?: FidryAliceDataFixturesConfig,
 *         hautelook_alice?: HautelookAliceConfig,
 *         knp_paginator?: KnpPaginatorConfig,
 *         kreait_firebase?: KreaitFirebaseConfig,
 *         league_oauth2_server?: LeagueOauth2ServerConfig,
 *         liip_imagine?: LiipImagineConfig,
 *         m6_web_daemon?: M6WebDaemonConfig,
 *         nelmio_cors?: NelmioCorsConfig,
 *         mjml?: MjmlConfig,
 *         nucleos_user?: NucleosUserConfig,
 *         nucleos_profile?: NucleosProfileConfig,
 *         misd_phone_number?: MisdPhoneNumberConfig,
 *         oneup_flysystem?: OneupFlysystemConfig,
 *         oneup_uploader?: OneupUploaderConfig,
 *         httplug?: HttplugConfig,
 *         snc_redis?: SncRedisConfig,
 *         sonata_form?: SonataFormConfig,
 *         sonata_exporter?: SonataExporterConfig,
 *         sonata_block?: SonataBlockConfig,
 *         sonata_seo?: SonataSeoConfig,
 *         winzou_state_machine?: WinzouStateMachineConfig,
 *         sylius_state_machine_abstraction?: SyliusStateMachineAbstractionConfig,
 *         jms_serializer?: JmsSerializerConfig,
 *         bazinga_hateoas?: BazingaHateoasConfig,
 *         framework?: FrameworkConfig,
 *         security?: SecurityConfig,
 *         twig?: TwigConfig,
 *         stof_doctrine_extensions?: StofDoctrineExtensionsConfig,
 *         monolog?: MonologConfig,
 *         stimulus?: StimulusConfig,
 *         react?: ReactConfig,
 *         webpack_encore?: WebpackEncoreConfig,
 *         vich_uploader?: VichUploaderConfig,
 *         web_profiler?: WebProfilerConfig,
 *         twig_extra?: TwigExtraConfig,
 *         cocur_slugify?: CocurSlugifyConfig,
 *         twig_component?: TwigComponentConfig,
 *         live_component?: LiveComponentConfig,
 *         ux_icons?: UxIconsConfig,
 *         scheb_two_factor?: SchebTwoFactorConfig,
 *     },
 *     ...<string, ExtensionType|array{ // extra keys must follow the when@%env% pattern or match an extension alias
 *         imports?: ImportsConfig,
 *         parameters?: ParametersConfig,
 *         services?: ServicesConfig,
 *         ...<string, ExtensionType>,
 *     }>
 * }
 */
final class App
{
    /**
     * @param ConfigType $config
     *
     * @psalm-return ConfigType
     */
    public static function config(array $config): array
    {
        /** @var ConfigType $config */
        $config = AppReference::config($config);

        return $config;
    }
}

namespace Symfony\Component\Routing\Loader\Configurator;

/**
 * This class provides array-shapes for configuring the routes of an application.
 *
 * Example:
 *
 *     ```php
 *     // config/routes.php
 *     namespace Symfony\Component\Routing\Loader\Configurator;
 *
 *     return Routes::config([
 *         'controllers' => [
 *             'resource' => 'routing.controllers',
 *         ],
 *     ]);
 *     ```
 *
 * @psalm-type RouteConfig = array{
 *     path: string|array<string,string>,
 *     controller?: string,
 *     methods?: string|list<string>,
 *     requirements?: array<string,string>,
 *     defaults?: array<string,mixed>,
 *     options?: array<string,mixed>,
 *     host?: string|array<string,string>,
 *     schemes?: string|list<string>,
 *     condition?: string,
 *     locale?: string,
 *     format?: string,
 *     utf8?: bool,
 *     stateless?: bool,
 * }
 * @psalm-type ImportConfig = array{
 *     resource: string,
 *     type?: string,
 *     exclude?: string|list<string>,
 *     prefix?: string|array<string,string>,
 *     name_prefix?: string,
 *     trailing_slash_on_root?: bool,
 *     controller?: string,
 *     methods?: string|list<string>,
 *     requirements?: array<string,string>,
 *     defaults?: array<string,mixed>,
 *     options?: array<string,mixed>,
 *     host?: string|array<string,string>,
 *     schemes?: string|list<string>,
 *     condition?: string,
 *     locale?: string,
 *     format?: string,
 *     utf8?: bool,
 *     stateless?: bool,
 * }
 * @psalm-type AliasConfig = array{
 *     alias: string,
 *     deprecated?: array{package:string, version:string, message?:string},
 * }
 * @psalm-type RoutesConfig = array{
 *     "when@dev"?: array<string, RouteConfig|ImportConfig|AliasConfig>,
 *     "when@prod"?: array<string, RouteConfig|ImportConfig|AliasConfig>,
 *     "when@test"?: array<string, RouteConfig|ImportConfig|AliasConfig>,
 *     ...<string, RouteConfig|ImportConfig|AliasConfig>
 * }
 */
final class Routes
{
    /**
     * @param RoutesConfig $config
     *
     * @psalm-return RoutesConfig
     */
    public static function config(array $config): array
    {
        return $config;
    }
}
