<?php

/**
 * Order detail panel registry.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Registries;

use ArtisanPackUI\Ecommerce\Models\Order;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;
use Throwable;

/**
 * The panels on the order detail page (spec §7.1), in its `main` or `side`
 * column.
 *
 * The server half of an order panel: a key, the client component that draws
 * it, its column and position, and a props provider. The React and Vue
 * admins draw the panel with the component registered under the same key
 * in `@artisanpack-ui/ecommerce-admin-core`'s `orderPanels` registry (with
 * `HOOKS.register`). The order page sends each column's panels as
 * `{ key, component, props }`, sorted by position then key, as
 * ecommerce-admin-livewire does.
 *
 * The props provider is a callable taking the order and the current user and
 * returning the panel's props, or null to leave the panel out for that order
 * or user. Without a provider the panel gets `{ orderId }`.
 *
 * A panel that changes the order should end its write with a redirect back
 * (or, for a JSON write, reload the page's `reload` props): the order page
 * then sends fresh props to every panel, as Livewire's
 * `ecommerce-admin-order-updated` event refreshed them.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class OrderPanelRegistry
{
    /**
     * The columns a panel can sit in.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const COLUMNS = [ 'main', 'side' ];

    /**
     * The registered panels, keyed by panel key.
     *
     * @since 1.0.0
     *
     * @var array<string, array{key: string, component: string, column: string, position: int, props: (Closure(Order, Authenticatable|null): (array<string, mixed>|null))|null}>
     */
    private array $panels = [];

    /**
     * Registers a panel, replacing one with the same key.
     *
     * @since 1.0.0
     *
     * @param  string         $key        The panel key, unique on the page.
     * @param  string         $component  The client component key (usually the panel key).
     * @param  string         $column     `main` or `side`.
     * @param  int            $position   Sort order; lower first. Built-ins use 10, 20, 30.
     * @param  callable|null  $props      `( Order $order, ?Authenticatable $user ): ?array`.
     *
     * @throws InvalidArgumentException For an empty key or component, or an unknown column.
     *
     * @return void
     */
    public function register( string $key, string $component, string $column = 'main', int $position = 100, ?callable $props = null ): void
    {
        if ( '' === trim( $key ) || '' === trim( $component ) ) {
            throw new InvalidArgumentException( 'An order panel needs a key and a client component.' );
        }

        if ( ! in_array( $column, self::COLUMNS, true ) ) {
            throw new InvalidArgumentException( sprintf( 'Order panel "%s" has unknown column "%s"; use "main" or "side".', $key, $column ) );
        }

        $this->panels[ $key ] = [
            'key'       => $key,
            'component' => $component,
            'column'    => $column,
            'position'  => $position,
            'props'     => null === $props ? null : Closure::fromCallable( $props ),
        ];
    }

    /**
     * Removes a panel.
     *
     * @since 1.0.0
     *
     * @param  string  $key  The panel key.
     *
     * @return void
     */
    public function unregister( string $key ): void
    {
        unset( $this->panels[ $key ] );
    }

    /**
     * Whether a panel is registered.
     *
     * @since 1.0.0
     *
     * @param  string  $key  The panel key.
     *
     * @return bool
     */
    public function has( string $key ): bool
    {
        return isset( $this->panels[ $key ] );
    }

    /**
     * Every registered panel, keyed by panel key.
     *
     * @since 1.0.0
     *
     * @return array<string, array{key: string, component: string, column: string, position: int, props: Closure|null}>
     */
    public function all(): array
    {
        return $this->panels;
    }

    /**
     * The panels in one column, by position then key.
     *
     * @since 1.0.0
     *
     * @param  string  $column  `main` or `side`.
     *
     * @return array<int, array{key: string, component: string, column: string, position: int, props: Closure|null}>
     */
    public function forColumn( string $column ): array
    {
        $panels = array_values( array_filter( $this->panels, static fn ( array $panel ): bool => $column === $panel['column'] ) );

        usort( $panels, static fn ( array $a, array $b ): int => [ $a['position'], $a['key'] ] <=> [ $b['position'], $b['key'] ] );

        return $panels;
    }

    /**
     * One column's panels for an order, with their props.
     *
     * A provider that returns null leaves its panel out; one that throws is
     * reported and left out, so a broken satellite can't take the page down.
     *
     * @since 1.0.0
     *
     * @param  string                $column  `main` or `side`.
     * @param  Order                 $order   The order.
     * @param  Authenticatable|null  $user    The current user.
     *
     * @return array<int, array{key: string, component: string, props: array<string, mixed>}>
     */
    public function present( string $column, Order $order, ?Authenticatable $user ): array
    {
        $panels = [];

        foreach ( $this->forColumn( $column ) as $panel ) {
            try {
                $props = null === $panel['props'] ? [ 'orderId' => (int) $order->getKey() ] : ( $panel['props'] )( $order, $user );
            } catch ( Throwable $exception ) {
                report( $exception );

                continue;
            }

            if ( ! is_array( $props ) ) {
                continue;
            }

            $panels[] = [
                'key'       => $panel['key'],
                'component' => $panel['component'],
                'props'     => $props,
            ];
        }

        return $panels;
    }
}
