<?php

/**
 * Product-type panel registry.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Registries;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceAdminInertia\Products\Panels\ProductTypePanel;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;

/**
 * The product form's type panels (spec §7.2), keyed by product type.
 *
 * The Inertia counterpart of ecommerce-admin-livewire's registry: a type maps
 * to a {@see ProductTypePanel} subclass (the server half) and a client
 * component key, or to null for a type that needs no panel (`simple`). The
 * React and Vue admins draw the panel with the component registered under
 * that key in `@artisanpack-ui/ecommerce-admin-core`'s `productTypePanels`
 * registry. The key defaults to the type; types that share a panel share a
 * key (`grouped` and `bundled` both use `children`).
 *
 * A satellite with its own product type registers its panel from a service
 * provider:
 *
 * ```php
 * $this->app->afterResolving( ProductTypePanelRegistry::class, static function ( ProductTypePanelRegistry $panels ): void {
 *     $panels->register( 'subscription', SubscriptionPanel::class );
 * } );
 * ```
 *
 * A registered type without a panel class shows no panel tab; an
 * unregistered type shows a notice that it has no settings panel here.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class ProductTypePanelRegistry
{
    /**
     * The registered panels, keyed by type.
     *
     * @since 1.0.0
     *
     * @var array<string, array{class: class-string<ProductTypePanel>|null, component: string|null}>
     */
    private array $panels = [];

    /**
     * Registers a type's panel, replacing an earlier one.
     *
     * @since 1.0.0
     *
     * @param  string                                 $typeKey     The product type key.
     * @param  class-string<ProductTypePanel>|null    $panelClass  The panel class, or null for no panel.
     * @param  string|null                            $component   The client component key; defaults to the type.
     *
     * @throws InvalidArgumentException When the type is empty or the class is not a panel.
     *
     * @return void
     */
    public function register( string $typeKey, ?string $panelClass, ?string $component = null ): void
    {
        if ( '' === trim( $typeKey ) ) {
            throw new InvalidArgumentException( 'A product-type panel needs a type key.' );
        }

        if ( null !== $panelClass && ! is_subclass_of( $panelClass, ProductTypePanel::class ) ) {
            throw new InvalidArgumentException( sprintf( 'The "%s" product-type panel must extend %s.', $typeKey, ProductTypePanel::class ) );
        }

        $this->panels[ $typeKey ] = [
            'class'     => $panelClass,
            'component' => null === $panelClass ? null : ( null === $component || '' === trim( $component ) ? $typeKey : $component ),
        ];
    }

    /**
     * Removes a type's registration.
     *
     * @since 1.0.0
     *
     * @param  string  $typeKey  The product type key.
     *
     * @return void
     */
    public function forget( string $typeKey ): void
    {
        unset( $this->panels[ $typeKey ] );
    }

    /**
     * Whether a type is registered (with or without a panel).
     *
     * @since 1.0.0
     *
     * @param  string  $typeKey  The product type key.
     *
     * @return bool
     */
    public function has( string $typeKey ): bool
    {
        return array_key_exists( $typeKey, $this->panels );
    }

    /**
     * A type's panel class, or null.
     *
     * @since 1.0.0
     *
     * @param  string  $typeKey  The product type key.
     *
     * @return class-string<ProductTypePanel>|null
     */
    public function panelClass( string $typeKey ): ?string
    {
        return $this->panels[ $typeKey ]['class'] ?? null;
    }

    /**
     * A type's client component key, or null.
     *
     * @since 1.0.0
     *
     * @param  string  $typeKey  The product type key.
     *
     * @return string|null
     */
    public function component( string $typeKey ): ?string
    {
        return $this->panels[ $typeKey ]['component'] ?? null;
    }

    /**
     * Every registration, keyed by type.
     *
     * @since 1.0.0
     *
     * @return array<string, array{class: class-string<ProductTypePanel>|null, component: string|null}>
     */
    public function all(): array
    {
        return $this->panels;
    }

    /**
     * A type's panel for the product form: its component, tab label, initial
     * state and props, or null when the type has no panel.
     *
     * @since 1.0.0
     *
     * @param  string                $typeKey  The product type key.
     * @param  Product|null          $product  The product, or null when creating.
     * @param  Authenticatable|null  $user     The current user.
     *
     * @return array{type: string, component: string, label: string, state: array<string, mixed>, props: array<string, mixed>}|null
     */
    public function present( string $typeKey, ?Product $product, ?Authenticatable $user ): ?array
    {
        $class = $this->panelClass( $typeKey );

        if ( null === $class ) {
            return null;
        }

        $state = $class::initialState( $product );

        return [
            'type'      => $typeKey,
            'component' => (string) $this->component( $typeKey ),
            'label'     => $class::label(),
            'state'     => $state,
            'props'     => $class::props( $product, $user, $state ),
        ];
    }
}
