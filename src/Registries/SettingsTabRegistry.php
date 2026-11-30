<?php

/**
 * Settings tab registry.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Registries;

use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;
use Throwable;

/**
 * Custom tabs on the settings screen (spec §7.9, §8.5).
 *
 * Every group in the engine's `SettingsRegistry` gets a tab with a form
 * built from its definitions, so a satellite that only needs fields adds
 * them to the engine registry and is done. A satellite that needs its own
 * screen registers the server half of a tab here: a key (also the URL
 * segment, `/settings/{key}`), a label, the client component that draws it,
 * its position, a props provider and an optional ability. The React and Vue
 * admins draw the tab with the component registered under the same key in
 * `@artisanpack-ui/ecommerce-admin-core`'s `settingsTabs` registry (with
 * `HOOKS.register`), for example `ecommerce-paypal`:
 *
 * ```php
 * app( SettingsTabRegistry::class )->register(
 *     'paypal',
 *     fn (): string => __( 'PayPal' ),
 *     'paypal-settings',
 *     60,
 *     props: fn ( ?Authenticatable $user ): array => [ 'mode' => ... ],
 * );
 * ```
 *
 * A key that matches an engine group replaces that group's generated form,
 * and `satellites` replaces the built-in Satellites tab. The page has already
 * checked `settings.view`; the props provider is a callable taking the
 * current user and returning the tab's props (without one the tab gets
 * `{ tab }`), and it must authorize what it shows. Its writes go to the
 * satellite's own routes, which authorize what they save and end with a
 * redirect back. `$ability`, when set, also hides the tab (and answers its
 * URL with a 404) for users who lack it.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SettingsTabRegistry
{
    /**
     * The registered tabs, keyed by tab key.
     *
     * @since 1.0.0
     *
     * @var array<string, array{key: string, label: Closure(): string|string, component: string, position: int, props: (Closure(Authenticatable|null): (array<string, mixed>|null))|null, ability: string|null}>
     */
    private array $tabs = [];

    /**
     * Registers (or replaces) a tab.
     *
     * @since 1.0.0
     *
     * @param  string                    $key        Unique key of lower-case letters and digits, separated by `-` or `_`; also the URL segment.
     * @param  Closure(): string|string  $label      The label, or a closure returning it (so it is translated per request).
     * @param  string                    $component  The client component key (usually the tab key).
     * @param  int                       $position   Lower positions come first. The engine's groups sit at 10–100.
     * @param  callable|null             $props      `( ?Authenticatable $user ): ?array`.
     * @param  string|null               $ability    An ecommerce ability (`{resource}.{action}`) the tab needs besides `settings.view`.
     *
     * @throws InvalidArgumentException When the key is malformed or the component is blank.
     *
     * @return void
     */
    public function register( string $key, string|Closure $label, string $component, int $position = 100, ?callable $props = null, ?string $ability = null ): void
    {
        if ( 1 !== preg_match( '/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/D', $key ) || '' === trim( $component ) ) {
            throw new InvalidArgumentException( 'A settings tab needs a key of lower-case letters and digits (separated by - or _) and a client component.' );
        }

        $this->tabs[ $key ] = [
            'key'       => $key,
            'label'     => $label,
            'component' => $component,
            'position'  => $position,
            'props'     => null === $props ? null : Closure::fromCallable( $props ),
            'ability'   => null === $ability || '' === $ability ? null : $ability,
        ];
    }

    /**
     * Removes a tab.
     *
     * @since 1.0.0
     *
     * @param  string  $key  The tab key.
     *
     * @return void
     */
    public function unregister( string $key ): void
    {
        unset( $this->tabs[ $key ] );
    }

    /**
     * Whether a tab is registered.
     *
     * @since 1.0.0
     *
     * @param  string  $key  The tab key.
     *
     * @return bool
     */
    public function has( string $key ): bool
    {
        return isset( $this->tabs[ $key ] );
    }

    /**
     * One tab, with its label resolved.
     *
     * @since 1.0.0
     *
     * @param  string  $key  The tab key.
     *
     * @return array{key: string, label: string, component: string, position: int, props: Closure|null, ability: string|null}|null
     */
    public function get( string $key ): ?array
    {
        return isset( $this->tabs[ $key ] ) ? self::resolve( $this->tabs[ $key ] ) : null;
    }

    /**
     * Every tab in display order, with labels resolved.
     *
     * @since 1.0.0
     *
     * @return array<int, array{key: string, label: string, component: string, position: int, props: Closure|null, ability: string|null}>
     */
    public function all(): array
    {
        $tabs = array_map( self::resolve( ... ), array_values( $this->tabs ) );

        usort( $tabs, static fn ( array $a, array $b ): int => [ $a['position'], $a['key'] ] <=> [ $b['position'], $b['key'] ] );

        return $tabs;
    }

    /**
     * The tabs a user may see, in display order.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The current user.
     *
     * @return array<int, array{key: string, label: string, component: string, position: int, props: Closure|null, ability: string|null}>
     */
    public function visible( ?Authenticatable $user ): array
    {
        return array_values( array_filter(
            $this->all(),
            static fn ( array $tab ): bool => null === $tab['ability'] || Authorization::allows( $user, $tab['ability'] ),
        ) );
    }

    /**
     * One visible tab with its props: `{ key, component, props }`.
     *
     * Null for an unknown or hidden tab. A provider that returns null, or
     * throws (reported, so a broken satellite can't take the page down),
     * leaves `props` null; the client shows the tab empty.
     *
     * @since 1.0.0
     *
     * @param  string                $key   The tab key.
     * @param  Authenticatable|null  $user  The current user.
     *
     * @return array{key: string, component: string, props: array<string, mixed>|null}|null
     */
    public function present( string $key, ?Authenticatable $user ): ?array
    {
        $tab = $this->tabs[ $key ] ?? null;

        if ( null === $tab || ( null !== $tab['ability'] && ! Authorization::allows( $user, $tab['ability'] ) ) ) {
            return null;
        }

        try {
            $props = null === $tab['props'] ? [ 'tab' => $tab['key'] ] : ( $tab['props'] )( $user );
        } catch ( Throwable $exception ) {
            report( $exception );

            $props = null;
        }

        return [
            'key'       => $tab['key'],
            'component' => $tab['component'],
            'props'     => is_array( $props ) ? $props : null,
        ];
    }

    /**
     * Resolves a tab's label.
     *
     * @since 1.0.0
     *
     * @param  array{key: string, label: Closure(): string|string, component: string, position: int, props: Closure|null, ability: string|null}  $tab  The tab.
     *
     * @return array{key: string, label: string, component: string, position: int, props: Closure|null, ability: string|null}
     */
    private static function resolve( array $tab ): array
    {
        $tab['label'] = (string) ( $tab['label'] instanceof Closure ? ( $tab['label'] )() : $tab['label'] );

        return $tab;
    }
}
