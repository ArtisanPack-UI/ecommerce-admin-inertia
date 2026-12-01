---
title: Config Forms
menu_order: 80
meta_description: Describe the settings of your promotion rules, shipping method types and kanban triggers so the admin renders a form instead of raw JSON.
---

# Config Forms

Promotion conditions and actions, shipping method types, kanban automation triggers and kanban card widgets each store a free-form `config` JSON blob. The admin needs a schema per entry to render a form for it. Schemas come from two places:

- **The engine entry itself.** An entry that implements the engine's `DescribesConfig` contract declares its fields with `configSchema()`. Every engine 1.0 built-in does, and that schema always wins.
- **`ArtisanPackUI\EcommerceAdminInertia\Registries\ConfigFormRegistry`**, for entries that don't describe themselves.

If your satellite adds an entry to one of these engine registries, describe its config one way or the other. Without a schema, admins edit the entry's config as a raw JSON object.

Config forms are server-driven. The server sends the fields, values and picker options as props, and the React or Vue admin draws them from the `ConfigFormProps` type in `-core`. You don't write a client component.

## Registry names

| Name | Engine registry | Used on |
| --- | --- | --- |
| `promotion-condition` | `PromotionConditionRegistry` | Promotion rule builder (Conditions), kanban board routing rules, kanban automation conditions |
| `promotion-action` | `PromotionActionRegistry` | Promotion rule builder (Actions) |
| `shipping-method` | `ShippingMethodTypeRegistry` | Shipping method form |
| `kanban-trigger` | `KanbanAutomationRegistry` | Kanban automation form |
| `kanban-widget` | `KanbanCardWidgetRegistry` | Accepted, but no screen renders a settings form for it yet: card widgets are picked by key |

The map is `ConfigFormRegistry::REGISTRIES`.

## Registering a schema

```php
public function register( string $registry, string $key, array|Closure $schema ): void
public function refine( string $registry, string $key, array $rules ): void
public function has( string $registry, string $key ): bool
public function schema( string $registry, string $key ): ?array
public function keys(): array
```

- `$key` is the entry's key in the engine registry.
- `$schema` is a list of fields, or a closure returning one. Use a closure so labels and options are translated in the request's locale and dynamic options are read when the form renders.
- An array schema is checked immediately; a closure is checked when it's resolved. A malformed field, or an empty registry name or key, throws `InvalidArgumentException`.
- An empty schema (`[]`) says the entry has no settings. The form says so instead of showing the JSON editor.
- If the engine entry declares its own schema, that schema wins over one registered here.
- `has()` and `schema()` cover both sources. `keys()` lists only the `{registry}:{key}` names registered here.
- `refine()` adds validation rules to an entry's fields. See [Cross-field validation](#cross-field-validation).

The registry's other public methods (`rules()`, `attributes()`, `defaults()`, `formValues()`, `validateDeclared()`, `emptyRow()`, `cast()` and `normalize()`) are listed in the [PHP API reference](../reference/php-api.md).

## Field definition

| Key | Required | Meaning |
| --- | --- | --- |
| `name` | Yes | Config key. Letters, digits and underscores, starting with a letter. Unique within the schema. |
| `type` | Yes | One of the types below (`ConfigFormRegistry::TYPES`). |
| `label` | Yes | Visible label. |
| `hint` | No | Help text under the field. |
| `rules` | No | Extra Laravel rules, as an array or a pipe-delimited string. Fields are optional unless the rules include `required`. A rule may name a sibling field as `@name`, such as `required_without:@amount`. |
| `options` | No | For `select` and `multiselect`: `[ value => label ]` or `[ [ 'id' => …, 'name' => … ] ]`. |
| `default` | No | Starting value for a new entry. |
| `multiple` | No | For `product`, `category` and `product-tag`: pick many or one. Defaults to `true` (a list of IDs) in schemas you register, and to `false` (one ID) in fields the engine declares. |
| `source` | No | For `product`: `product` (default) or `variant`. |
| `fields` | No | For `repeater`: the row's fields. Repeaters can't nest. |

A `text` field named `secret` renders as a password input.

## Field types

| Type | Input | Stored as |
| --- | --- | --- |
| `text` | Text input (max 1,000 characters) | string |
| `textarea` | Multi-line text (max 10,000 characters) | string |
| `template` | Long text (max 10,000 characters) | string |
| `number` | Number input | number |
| `money` | Money input in the base currency | integer minor units |
| `percent` | Percent input (0 to 100) | number, such as `12.5` |
| `boolean` | Toggle | bool |
| `select` | Select from `options` | string |
| `multiselect` | Multi-select from `options` | list of strings |
| `product` | Product or variant picker | ID, or list of IDs |
| `category` | Category picker | list of IDs, or one ID when `multiple` is `false` |
| `tag` | Free-form tags (up to 100) | list of strings |
| `product-tag` | Product tag picker | list of IDs, or one ID when `multiple` is `false` |
| `date` | Date picker | `Y-m-d` |
| `daterange` | Start and end dates | `[ 'start' => 'Y-m-d', 'end' => 'Y-m-d' ]` |
| `weekday` | Days of the week, starting on the locale's first day | list of ISO day numbers (1 = Monday) |
| `json` | JSON text editor | the decoded JSON value |
| `repeater` | Rows of the `fields` (up to 50, `ConfigFormRegistry::MAX_ROWS`) | list of row arrays |

On save, keys outside the schema and empty values are dropped and the rest are cast to their types.

### Engine-declared fields

Fields an engine entry declares in the engine's `ConfigSchema` format are adapted to this shape: `required: true` adds the `required` rule, `help` becomes `hint`, `{ value, label }` options become `{ id, name }`, `variant` becomes a `product` field with the `variant` source, `url` becomes `text` with the `url` rule, `list` becomes `tag`, and the engine's `tag` (product tag IDs) becomes `product-tag`. A `text` field with the `timezone` rule becomes a time zone select, money fields get a store-currency hint and template fields list their placeholders. An unknown type is edited as `json`.

After the admin casts an engine-declared config, it checks it again with the engine's `ConfigSchema::validate()` before saving. A declared schema that can't be adapted is reported once, and the form falls back to the JSON editor.

## Example

```php
use ArtisanPackUI\EcommerceAdminInertia\Registries\ConfigFormRegistry;

app( ConfigFormRegistry::class )->register( 'promotion-condition', 'customer-has-points', fn (): array => [
	[
		'name'  => 'min_points',
		'type'  => 'number',
		'label' => __( 'Minimum points' ),
		'rules' => [ 'required', 'integer', 'min:1' ],
	],
	[
		'name'    => 'tier',
		'type'    => 'select',
		'label'   => __( 'Tier' ),
		'options' => [ 'silver' => __( 'Silver' ), 'gold' => __( 'Gold' ) ],
	],
] );
```

A tiered example with a repeater:

```php
use ArtisanPackUI\EcommerceAdminInertia\Registries\ConfigFormRegistry;

app( ConfigFormRegistry::class )->register( 'promotion-action', 'points-multiplier', fn (): array => [
	[
		'name'   => 'tiers',
		'type'   => 'repeater',
		'label'  => __( 'Tiers' ),
		'rules'  => [ 'required', 'min:1' ],
		'fields' => [
			[ 'name' => 'min_subtotal', 'type' => 'money', 'label' => __( 'From subtotal' ), 'rules' => [ 'required' ] ],
			[ 'name' => 'multiplier', 'type' => 'number', 'label' => __( 'Multiplier' ), 'rules' => [ 'required', 'numeric', 'min:1' ] ],
		],
	],
] );
```

## Cross-field validation

A field's `rules` can already name a sibling with `@name`. `refine()` adds rules to an entry you don't own, most often one whose schema the engine declares, where you can't edit the field definitions. Use it for checks a schema can't express, such as "one of these two fields is required".

### `ConfigFormRegistry::refine()`

Appends validation rules to fields of an entry's schema, whether the schema is registered here or declared by the engine.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `string` | The registry name, such as `promotion-action`. |
| `$key` | `string` | The entry key. |
| `$rules` | `array<string, array>` | Rules keyed by field path. `amount` is a top-level field; `tiers.percent` is the `percent` column of the `tiers` repeater. |

**Returns:** `void`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceAdminInertia\Registries\ConfigFormRegistry;

$forms = app( ConfigFormRegistry::class );

// A top-level field: a tier is required once a minimum is set.
$forms->refine( 'promotion-condition', 'customer-has-points', [
	'tier' => [ 'required_with:@min_points' ],
] );
```

- Rules are appended to the field's own rules. Calling `refine()` again for the same path adds to what's there; it never replaces.
- `@name` points at a sibling field: a top-level field for a top-level path, or a column of the same row for a repeater column. `required_without:@amount` on `tiers.percent` becomes `required_without:config.tiers.*.amount`, and Laravel matches the `*` to the same row.
- A `required` rule makes an optional field required.
- A path that names no field in the schema is ignored.
- Refinements apply when the schema is read, so call `refine()` in `boot()`, before or after the schema is registered.

The admin refines two engine entries itself (`ConfigSchemas::refinements()`): each tier of the `promotion-action` `tiered-discount` needs a percent or an amount, and the `kanban-trigger` `webhook` URL gets the same public-address check as webhook subscriptions.

## Describing a rule in the summary

The promotion form, kanban board routing rules and kanban automation conditions show a plain-language summary built from their rows. Describe your own condition or action with the `ap.ecommerceAdminInertia.ruleBuilder.describe` filter. It receives `null`, the registry name (`promotion-condition` or `promotion-action`), the entry key and the config, and returns a lower-case phrase that reads in the middle of a sentence:

```php
addFilter( 'ap.ecommerceAdminInertia.ruleBuilder.describe', function ( ?string $text, string $registry, string $type, array $config ): ?string {
	if ( 'promotion-condition' !== $registry || 'customer-has-points' !== $type ) {
		return $text;
	}

	return __( 'the customer has at least :points points', [ 'points' => $config['min_points'] ?? 0 ] );
} );
```

Keys nobody describes fall back to their registry label in quotes. A subscriber that throws is reported and the row falls back the same way.

## Using a config form on your own screen

`ArtisanPackUI\EcommerceAdminInertia\Support\ConfigForms` renders and validates a config form anywhere, as the shipping method and kanban automation screens do:

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\ConfigForms;

// In the controller that renders the page: the `ConfigFormProps` prop.
$configForm = ConfigForms::present( 'promotion-condition', 'customer-has-points', $existingConfig );

// In the controller that saves it: validated, then cast to the field types.
$config = ConfigForms::validate( $request->all(), 'promotion-condition', 'customer-has-points' );
```

| Method | Description |
| --- | --- |
| `present( string $registry, string $entry, array $config, string $model = 'config' ): array` | The config form prop. `mode` is `form` (fields from a schema), `empty` (no settings) or `json` (no schema). `$model` is the form field the settings post under. |
| `validate( array $data, string $registry, string $entry, string $property = 'config' ): array` | Validates the settings at `$property` in `$data` with the schema's rules, casts them, and runs the engine's declared-schema check. Throws `ValidationException`. Without a schema it decodes the posted JSON object. |
| `weekdays(): array` | The days of the week as `{ id, name, short }`, starting on the locale's first day. |

Repeater rows are added and removed on the client, from each repeater field's `emptyRow` and the form's `maxRows`. Picker fields carry their picker props, so they need no extra setup. See [Pickers](pickers.md).

For lists of rules with a live summary, like the promotion form, use `ArtisanPackUI\EcommerceAdminInertia\Support\RuleBuilder` (`present()`, `validate()`, `preview()`, `summary()`). Its methods are in the [PHP API reference](../reference/php-api.md).

## Related

- [Hooks reference](../reference/hooks.md)
