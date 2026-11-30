<?php

/**
 * Customer detail tab registry.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Registries;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;
use Throwable;

/**
 * The tabs on the customer detail page (spec §7.4, §8.5).
 *
 * The server half of a customer tab: a key (also the `tab` query value), a
 * label, the client component that draws it, its position, a props provider
 * and an optional ability. The React and Vue admins draw the tab with the
 * component registered under the same key in
 * `@artisanpack-ui/ecommerce-admin-core`'s `customerTabs` registry (with
 * `HOOKS.register`). The package registers orders, addresses, notification
 * preferences, notes and activity at positions 10–50; satellites register
 * theirs after them (default position 100), for example
 * `ecommerce-loyalty-points`:
 *
 * ```php
 * app( CustomerTabRegistry::class )->register(
 *     'points',
 *     fn (): string => __( 'Points' ),
 *     'loyalty-points',
 *     props: fn ( Customer $customer, ?Authenticatable $user ): array => [ 'balance' => ... ],
 * );
 * ```
 *
 * A satellite may also unregister or replace a built-in tab by key. As in
 * ecommerce-admin-livewire, only the open tab is built: the page lists every
 * tab the user may see and sends the open tab's props alone. The props
 * provider is a callable taking the customer and the current user and
 * returning the tab's props; without one the tab gets `{ customerId }`. It
 * should authorize what it shows itself; `$ability`, when set, also hides
 * the tab from users who lack it.
 *
 * A tab that changes the customer should end its write with a redirect back:
 * the page then sends fresh header props, as Livewire's
 * `ecommerce-admin-customer-updated` event refreshed them.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class CustomerTabRegistry
{
    /**
     * The registered tabs, keyed by tab key.
     *
     * @since 1.0.0
     *
     * @var array<string, array{key: string, label: Closure(): string|string, component: string, position: int, props: (Closure(Customer, Authenticatable|null): (array<string, mixed>|null))|null, ability: string|null}>
     */
    private array $tabs = [];

    /**
     * Registers (or replaces) a tab.
     *
     * @since 1.0.0
     *
     * @param  string                    $key        Unique kebab-case key; also the tab's `tab` query value.
     * @param  Closure(): string|string  $label      The label, or a closure returning it (so it is translated per request).
     * @param  string                    $component  The client component key (usually the tab key).
     * @param  int                       $position   Lower positions come first. Built-ins use 10–50.
     * @param  callable|null             $props      `( Customer $customer, ?Authenticatable $user ): ?array`.
     * @param  string|null               $ability    An ecommerce ability (`{resource}.{action}`) the tab needs.
     *
     * @throws InvalidArgumentException For a key that isn't kebab-case, or an empty component.
     *
     * @return void
     */
    public function register( string $key, string|Closure $label, string $component, int $position = 100, ?callable $props = null, ?string $ability = null ): void
    {
        if ( 1 !== preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $key ) || '' === trim( $component ) ) {
            throw new InvalidArgumentException( 'A customer tab needs a kebab-case key and a client component.' );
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
     * Every tab in display order, with labels resolved.
     *
     * @since 1.0.0
     *
     * @return array<int, array{key: string, label: string, component: string, position: int, props: Closure|null, ability: string|null}>
     */
    public function all(): array
    {
        $tabs = array_map( static function ( array $tab ): array {
            $tab['label'] = (string) ( $tab['label'] instanceof Closure ? ( $tab['label'] )() : $tab['label'] );

            return $tab;
        }, array_values( $this->tabs ) );

        usort( $tabs, static fn ( array $a, array $b ): int => [ $a['position'], $a['key'] ] <=> [ $b['position'], $b['key'] ] );

        return $tabs;
    }

    /**
     * The tabs a user may see on a customer's page, as `{ key, label, component }`.
     *
     * @since 1.0.0
     *
     * @param  Customer              $customer  The customer.
     * @param  Authenticatable|null  $user      The current user.
     *
     * @return array<int, array{key: string, label: string, component: string}>
     */
    public function visible( Customer $customer, ?Authenticatable $user ): array
    {
        $tabs = [];

        foreach ( $this->all() as $tab ) {
            if ( null !== $tab['ability'] && ! Authorization::allows( $user, $tab['ability'], $customer ) ) {
                continue;
            }

            $tabs[] = [ 'key' => $tab['key'], 'label' => $tab['label'], 'component' => $tab['component'] ];
        }

        return $tabs;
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
     * @param  string                $key       The tab key.
     * @param  Customer              $customer  The customer.
     * @param  Authenticatable|null  $user      The current user.
     *
     * @return array{key: string, component: string, props: array<string, mixed>|null}|null
     */
    public function present( string $key, Customer $customer, ?Authenticatable $user ): ?array
    {
        $tab = $this->tabs[ $key ] ?? null;

        if ( null === $tab || ( null !== $tab['ability'] && ! Authorization::allows( $user, $tab['ability'], $customer ) ) ) {
            return null;
        }

        try {
            $props = null === $tab['props'] ? [ 'customerId' => (int) $customer->getKey() ] : ( $tab['props'] )( $customer, $user );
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
}
