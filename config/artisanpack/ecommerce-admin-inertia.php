<?php

/**
 * Ecommerce admin (Inertia) configuration.
 *
 * Read under the `artisanpack.ecommerce-admin-inertia` key. The keys match
 * ecommerce-admin-livewire's `artisanpack.ecommerce-admin-livewire` config,
 * plus the `inertia` block for the front end.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

return [

    /*
    |--------------------------------------------------------------------------
    | Admin routes
    |--------------------------------------------------------------------------
    |
    | `middleware` wraps every admin route, including the JSON routes the
    | screens call (picker searches, the command palette, ...). The engine
    | does not apply 2FA, so add the host's 2FA / `verified` middleware here.
    | Every request that changes data (anything but GET, HEAD and OPTIONS)
    | counts toward the engine's `ecommerce.admin.mutate` rate limiter. Set
    | `routes_enabled` to false to register the routes yourself.
    | `auto_register_cms_nav` injects the admin's navigation into the
    | cms-framework admin menu when present.
    |
    | `route_name_prefix` is the prefix of every route name. Keep the default
    | unless the admin runs beside ecommerce-admin-livewire in one app (for a
    | migration, or to compare the two), where both would otherwise register
    | the same names. Give each its own `route_prefix` too.
    |
    */

    'admin' => [
        'route_prefix'          => 'ecommerce-admin',
        'route_name_prefix'     => 'artisanpack.ecommerce.admin.',
        'middleware'            => [ 'web', 'auth' ],
        'routes_enabled'        => true,
        'auto_register_cms_nav' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Inertia
    |--------------------------------------------------------------------------
    |
    | `stack` is the front end the admin pages are written in: `react`
    | (@artisanpack-ui/ecommerce-admin-react) or `vue`
    | (@artisanpack-ui/ecommerce-admin-vue). `ecommerce-admin:install` sets it.
    | `root_view` is the Blade view every admin page renders into, and
    | `entry` the Vite entry that view loads (it boots Inertia with the
    | admin's page resolver). Publish the view with
    | `--tag=ecommerce-admin-inertia-views` to change it.
    |
    */

    'inertia' => [
        'stack'     => 'react',
        'root_view' => 'ecommerce-admin-inertia::app',
        'entry'     => 'resources/js/ecommerce-admin.tsx',
    ],

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    |
    | `export_max_rows` caps a single CSV export; the user is told when an
    | export was cut short. `max_selection` caps how many rows can be ticked
    | one by one (0: the largest page size times 50); bigger sets use
    | "select all matching".
    |
    */

    'tables' => [
        'per_page'        => 25,
        'per_page_values' => [ 10, 25, 50, 100 ],
        'export_max_rows' => 10000,
        'max_selection'   => 0,
    ],

    /*
    |--------------------------------------------------------------------------
    | Command palette
    |--------------------------------------------------------------------------
    |
    | `limit` caps the results returned per entity type.
    |
    */

    'spotlight' => [
        'enabled'  => true,
        'shortcut' => 'meta.k',
        'limit'    => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Real-time updates
    |--------------------------------------------------------------------------
    |
    | When enabled and Laravel Echo is present, index screens subscribe to the
    | `private-ecommerce.admin` channel.
    |
    */

    'realtime' => [
        'enabled' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Imports
    |--------------------------------------------------------------------------
    */

    'imports' => [
        'disk'     => 'local',
        'max_rows' => 5000,
        'queue'    => null,
    ],
];
