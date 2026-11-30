<?php

/**
 * Shipping page props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\CustomerAddress;
use ArtisanPackUI\Ecommerce\Models\ShippingMethod;
use ArtisanPackUI\Ecommerce\Models\ShippingZone;
use ArtisanPackUI\Ecommerce\Models\TaxClass;
use ArtisanPackUI\Ecommerce\Models\TaxRate;
use ArtisanPackUI\Ecommerce\Registries\ShippingMethodTypeRegistry;
use ArtisanPackUI\Ecommerce\Registries\ShippingRateProviderRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\ControlOptions;
use ArtisanPackUI\EcommerceAdminInertia\Support\Countries;
use ArtisanPackUI\EcommerceAdminInertia\Support\ShippingMethods;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

/**
 * Builds the shipping page's props (ecommerce-admin-livewire's
 * `Shipping\Index`): zones in match order with their methods, the coverage
 * warning, and the choices the zone and method drawers offer.
 *
 * Coverage: the engine has no "selling countries" setting, so the countries
 * the store "has reason to ship to" are those of inactive zones, active tax
 * rates and saved customer addresses. A country an active zone lists
 * without region or postal limits is covered; one listed only by limited
 * zones is partly covered.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class ShippingPresenter
{
    /**
     * The action-token context of the shipping page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TOKEN_CONTEXT = 'shipping';

    /**
     * Cache key for {@see self::storeCountries()}.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const COUNTRIES_CACHE_KEY = 'ecommerce-admin.shipping.store-countries';

    /**
     * Seconds {@see self::storeCountries()} is cached.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const COUNTRIES_TTL = 300;

    /**
     * How many country names a zone row shows before "+N more".
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const COUNTRIES_SHOWN = 3;

    /**
     * The page props.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The current user.
     *
     * @return array<string, mixed>
     */
    public static function present( ?Authenticatable $user ): array
    {
        $zones = ShippingZone::query()
            ->with( 'methods' )
            ->orderBy( 'priority' )
            ->orderBy( 'id' )
            ->get();

        $canUpdate      = Authorization::allows( $user, 'shippingZone.update' );
        $canDelete      = Authorization::allows( $user, 'shippingZone.delete' );
        $taxClassLabels = TaxClass::query()->pluck( 'label', 'key' )->all();

        return [
            'zones'           => $zones->map( static fn ( ShippingZone $zone ): array => self::zone( $zone, $canUpdate, $canDelete, $taxClassLabels ) )->all(),
            'coverage'        => self::coverageProps( self::coverage( $zones ) ),
            'canCreate'       => Gate::forUser( $user )->allows( 'create', ShippingZone::class ),
            'canUpdate'       => $canUpdate,
            'canDelete'       => $canDelete,
            'countryOptions'  => ControlOptions::from( Countries::options() ),
            'typeOptions'     => ControlOptions::from( self::methodTypeOptions() ),
            'taxClassOptions' => ControlOptions::from( self::taxClassOptions() ),
            'nextPriority'    => (int) ShippingZone::query()->max( 'priority' ) + 1,
            'urls'            => [
                'storeZone'    => AdminRoutes::url( 'shipping.zones.store' ),
                'methodConfig' => AdminRoutes::url( 'shipping.methods.config' ),
            ],
        ];
    }

    /**
     * What the delete confirmation shows for a zone, with its token.
     *
     * @since 1.0.0
     *
     * @param  ShippingZone  $zone  The zone.
     *
     * @return array<string, mixed>
     */
    public static function zoneDeletion( ShippingZone $zone ): array
    {
        $methods = $zone->methods()->count();
        $codes   = self::codes( $zone->country_codes );
        $regions = array_values( array_map( 'strval', (array) ( $zone->region_codes ?? [] ) ) );
        $places  = [] === $regions
            ? self::countryShort( $codes )
            : __( ':regions in :countries', [ 'regions' => implode( ', ', $regions ), 'countries' => self::countryShort( $codes ) ] );

        return [
            'type'         => 'zone',
            'id'           => (int) $zone->id,
            'title'        => __( 'Delete ":name"?', [ 'name' => $zone->name ] ),
            'body'         => trans_choice( '{0} It has no shipping methods.|{1} Its :count shipping method is deleted with it.|[2,*] Its :count shipping methods are deleted with it.', $methods, [ 'count' => $methods ] ),
            'impact'       => $zone->is_active
                ? __( 'Shoppers in :places will see no shipping methods unless another zone covers them.', [ 'places' => $places ] )
                : __( 'The zone is inactive, so no shopper uses it at the moment.' ),
            'confirmLabel' => __( 'Delete zone' ),
            'token'        => ActionGuard::issue( self::TOKEN_CONTEXT, 'delete-zone', $zone ),
            'url'          => AdminRoutes::url( 'shipping.zones.destroy', [ 'zone' => $zone->id ] ),
        ];
    }

    /**
     * What the delete confirmation shows for a method, with its token.
     *
     * @since 1.0.0
     *
     * @param  ShippingMethod  $method  The method, with its zone.
     *
     * @return array<string, mixed>
     */
    public static function methodDeletion( ShippingMethod $method ): array
    {
        $zone = $method->zone;
        $name = (string) $method->label;

        return [
            'type'         => 'method',
            'id'           => (int) $method->id,
            'title'        => __( 'Delete ":name"?', [ 'name' => $name ] ),
            'body'         => null,
            'impact'       => match ( true ) {
                ! $method->is_active          => __( 'The method is inactive, so shoppers don’t see it at checkout now.' ),
                ! (bool) $zone?->is_active    => __( 'Its zone is inactive, so shoppers don’t see it at checkout now.' ),
                default                       => __( 'Shoppers in :zone can no longer choose :method at checkout.', [ 'zone' => (string) ( $zone?->name ?? '' ), 'method' => $name ] ),
            },
            'confirmLabel' => __( 'Delete method' ),
            'token'        => ActionGuard::issue( self::TOKEN_CONTEXT, 'delete-method', $method ),
            'url'          => AdminRoutes::url( 'shipping.methods.destroy', [ 'method' => $method->id ] ),
        ];
    }

    /**
     * A method type's display name.
     *
     * @since 1.0.0
     *
     * @param  string  $key  Method key (`provider:{key}` for a rate provider).
     *
     * @return string
     */
    public static function methodTypeLabel( string $key ): string
    {
        foreach ( self::methodTypeOptions() as $option ) {
            if ( $key === $option['id'] ) {
                return $option['name'];
            }
        }

        return ShippingMethods::label( $key );
    }

    /**
     * The method types to choose from: registered types, then live-rate
     * providers as `provider:{key}`, then `$current` when it is neither.
     *
     * @since 1.0.0
     *
     * @param  string|null  $current  The method's current key.
     *
     * @return array<int, array{id: string, name: string}>
     */
    public static function methodTypeOptions( ?string $current = null ): array
    {
        $options = [];

        foreach ( ShippingMethods::options() as $option ) {
            $options[ $option['id'] ] = $option;
        }

        try {
            foreach ( app( ShippingRateProviderRegistry::class )->all() as $key => $provider ) {
                $id             = ShippingMethod::PROVIDER_PREFIX . $key;
                $options[ $id ] = [
                    'id'   => $id,
                    'name' => __( 'Live rates: :provider', [ 'provider' => method_exists( $provider, 'label' ) ? (string) $provider->label() : Str::headline( (string) $key ) ] ),
                ];
            }
        } catch ( Throwable ) {
            // No providers; offer the method types only.
        }

        if ( null !== $current && '' !== $current && ! isset( $options[ $current ] ) ) {
            $options[ $current ] = [ 'id' => $current, 'name' => Str::headline( $current ) ];
        }

        return array_values( $options );
    }

    /**
     * Whether `$key` names a registered method type or rate provider.
     *
     * @since 1.0.0
     *
     * @param  string  $key  Method key.
     *
     * @return bool
     */
    public static function isKnownMethodKey( string $key ): bool
    {
        try {
            if ( str_starts_with( $key, ShippingMethod::PROVIDER_PREFIX ) ) {
                return app( ShippingRateProviderRegistry::class )->has( substr( $key, strlen( ShippingMethod::PROVIDER_PREFIX ) ) );
            }

            return app( ShippingMethodTypeRegistry::class )->has( $key );
        } catch ( Throwable ) {
            return false;
        }
    }

    /**
     * Which countries lack an active zone.
     *
     * @since 1.0.0
     *
     * @param  Collection<int, ShippingZone>  $zones  Every zone.
     *
     * @return array{active: int, uncovered: array<int, string>, partial: array<int, string>}
     */
    public static function coverage( Collection $zones ): array
    {
        $full    = [];
        $partial = [];
        $wanted  = [];

        foreach ( $zones as $zone ) {
            $countries = self::codes( $zone->country_codes );

            if ( ! $zone->is_active ) {
                array_push( $wanted, ...$countries );

                continue;
            }

            $limited = [] !== array_filter( (array) ( $zone->region_codes ?? [] ) ) || [] !== array_filter( (array) ( $zone->postal_patterns ?? [] ) );

            foreach ( $countries as $code ) {
                if ( $limited ) {
                    $partial[ $code ] = true;
                } else {
                    $full[ $code ] = true;
                }
            }
        }

        array_push( $wanted, ...self::storeCountries() );

        $wanted = array_unique( array_filter( array_map( static fn ( mixed $code ): string => strtoupper( trim( (string) $code ) ), $wanted ) ) );
        sort( $wanted );

        $uncovered = [];
        $partly    = [];

        foreach ( $wanted as $code ) {
            if ( isset( $full[ $code ] ) ) {
                continue;
            }

            if ( isset( $partial[ $code ] ) ) {
                $partly[] = $code;
            } else {
                $uncovered[] = $code;
            }
        }

        return [
            'active'    => $zones->where( 'is_active', true )->count(),
            'uncovered' => $uncovered,
            'partial'   => $partly,
        ];
    }

    /**
     * Countries the store taxes or ships to: those of active tax rates and
     * customer addresses. Cached for {@see self::COUNTRIES_TTL} seconds, since
     * scanning the address table on every request is slow on large stores.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    public static function storeCountries(): array
    {
        return (array) Cache::remember( self::COUNTRIES_CACHE_KEY, self::COUNTRIES_TTL, static fn (): array => array_values( array_unique( array_merge(
            TaxRate::query()->where( 'is_active', true )->distinct()->pluck( 'country_code' )->all(),
            CustomerAddress::query()->whereNotNull( 'country_code' )->distinct()->pluck( 'country_code' )->all(),
        ) ) ) );
    }

    /**
     * The tax class choices.
     *
     * @since 1.0.0
     *
     * @return array<int, array{id: string, name: string}>
     */
    public static function taxClassOptions(): array
    {
        return TaxClass::query()
            ->orderBy( 'label' )
            ->get( [ 'key', 'label' ] )
            ->map( static fn ( TaxClass $class ): array => [ 'id' => (string) $class->key, 'name' => $class->label . ' (' . $class->key . ')' ] )
            ->all();
    }

    /**
     * Country names, comma-separated.
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $codes  ISO codes.
     *
     * @return string
     */
    public static function countryList( array $codes ): string
    {
        return implode( ', ', array_map( static fn ( string $code ): string => Countries::name( $code ), $codes ) );
    }

    /**
     * Up to {@see self::COUNTRIES_SHOWN} country names and "+N more"; a list
     * one longer is shown in full rather than "+1 more".
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $codes  ISO codes.
     *
     * @return string
     */
    public static function countryShort( array $codes ): string
    {
        if ( count( $codes ) <= self::COUNTRIES_SHOWN + 1 ) {
            return self::countryList( $codes );
        }

        return __( ':countries, +:count more', [
            'countries' => self::countryList( array_slice( $codes, 0, self::COUNTRIES_SHOWN ) ),
            'count'     => count( $codes ) - self::COUNTRIES_SHOWN,
        ] );
    }

    /**
     * One zone row.
     *
     * @since 1.0.0
     *
     * @param  ShippingZone           $zone            The zone, with its methods.
     * @param  bool                   $canUpdate       Whether the user may change zones.
     * @param  bool                   $canDelete       Whether the user may delete zones.
     * @param  array<string, string>  $taxClassLabels  Tax class labels by key.
     *
     * @return array<string, mixed>
     */
    private static function zone( ShippingZone $zone, bool $canUpdate, bool $canDelete, array $taxClassLabels ): array
    {
        $codes    = self::codes( $zone->country_codes );
        $regions  = array_values( array_map( 'strval', (array) ( $zone->region_codes ?? [] ) ) );
        $patterns = array_values( array_map( 'strval', (array) ( $zone->postal_patterns ?? [] ) ) );
        $methods  = $zone->methods;
        $name     = (string) $zone->name;

        return [
            'id'                => (int) $zone->id,
            'name'              => $name,
            'countryCodes'      => $codes,
            'countries'         => self::countryList( $codes ),
            'countriesShort'    => self::countryShort( $codes ),
            'regions'           => $regions,
            'postalPatterns'    => $patterns,
            'priority'          => (int) $zone->priority,
            'priorityLabel'     => __( 'Priority :priority', [ 'priority' => (int) $zone->priority ] ),
            'active'            => (bool) $zone->is_active,
            'methodCount'       => $methods->count(),
            'methodCountLabel'  => trans_choice( ':count method|:count methods', $methods->count(), [ 'count' => $methods->count() ] ),
            'form'              => [
                'name'            => $name,
                'country_codes'   => $codes,
                'region_codes'    => implode( ', ', $regions ),
                'postal_patterns' => implode( ', ', $patterns ),
                'priority'        => (int) $zone->priority,
                'is_active'       => (bool) $zone->is_active,
            ],
            'labels'            => [
                'show'      => __( 'Show the methods of :name', [ 'name' => $name ] ),
                'hide'      => __( 'Hide the methods of :name', [ 'name' => $name ] ),
                'edit'      => __( 'Edit :name', [ 'name' => $name ] ),
                'delete'    => __( 'Delete :name', [ 'name' => $name ] ),
                'methods'   => __( 'Methods of :name', [ 'name' => $name ] ),
                'addMethod' => __( 'Add method to :name', [ 'name' => $name ] ),
            ],
            'methods'           => $methods->map( static fn ( ShippingMethod $method ): array => self::method( $method, $canUpdate, $taxClassLabels ) )->values()->all(),
            'urls'              => [
                'update'      => $canUpdate ? AdminRoutes::url( 'shipping.zones.update', [ 'zone' => $zone->id ] ) : null,
                'delete'      => $canDelete ? AdminRoutes::url( 'shipping.zones.deletion', [ 'zone' => $zone->id ] ) : null,
                'storeMethod' => $canUpdate ? AdminRoutes::url( 'shipping.methods.store', [ 'zone' => $zone->id ] ) : null,
            ],
        ];
    }

    /**
     * One method row.
     *
     * @since 1.0.0
     *
     * @param  ShippingMethod         $method          The method.
     * @param  bool                   $canUpdate       Whether the user may change zones (and so methods).
     * @param  array<string, string>  $taxClassLabels  Tax class labels by key.
     *
     * @return array<string, mixed>
     */
    private static function method( ShippingMethod $method, bool $canUpdate, array $taxClassLabels ): array
    {
        $label = (string) $method->label;
        $key   = (string) $method->key;
        $class = $method->tax_class_key;

        return [
            'id'            => (int) $method->id,
            'label'         => $label,
            'key'           => $key,
            'typeLabel'     => self::methodTypeLabel( $key ),
            'knownType'     => $known = self::isKnownMethodKey( $key ),
            'typeOptions'   => $known ? null : ControlOptions::from( self::methodTypeOptions( $key ) ),
            'taxClassLabel' => null === $class
                ? __( 'Tax class: shipping default' )
                : __( 'Tax class: :class', [ 'class' => $taxClassLabels[ $class ] ?? $class ] ),
            'active'        => (bool) $method->is_active,
            'form'          => [
                'key'           => $key,
                'label'         => $label,
                'tax_class_key' => $class,
                'is_active'     => (bool) $method->is_active,
            ],
            'labels'        => [
                'up'     => __( 'Move :name up', [ 'name' => $label ] ),
                'down'   => __( 'Move :name down', [ 'name' => $label ] ),
                'edit'   => __( 'Edit :name', [ 'name' => $label ] ),
                'delete' => __( 'Delete :name', [ 'name' => $label ] ),
            ],
            'urls'          => [
                'update' => $canUpdate ? AdminRoutes::url( 'shipping.methods.update', [ 'method' => $method->id ] ) : null,
                'move'   => $canUpdate ? AdminRoutes::url( 'shipping.methods.move', [ 'method' => $method->id ] ) : null,
                'delete' => $canUpdate ? AdminRoutes::url( 'shipping.methods.deletion', [ 'method' => $method->id ] ) : null,
            ],
        ];
    }

    /**
     * The coverage warning's props.
     *
     * @since 1.0.0
     *
     * @param  array{active: int, uncovered: array<int, string>, partial: array<int, string>}  $coverage  The coverage.
     *
     * @return array<string, mixed>
     */
    private static function coverageProps( array $coverage ): array
    {
        $named = static fn ( array $codes ): array => array_map( static fn ( string $code ): array => [ 'code' => $code, 'name' => Countries::name( $code ) ], $codes );

        return [
            'active'           => $coverage['active'],
            'noActiveZones'    => 0 === $coverage['active'],
            'uncovered'        => $named( $coverage['uncovered'] ),
            'partial'          => $named( $coverage['partial'] ),
            'uncoveredMessage' => [] === $coverage['uncovered'] ? null : trans_choice(
                'No active zone covers :countries.|No active zone covers these countries: :countries.',
                count( $coverage['uncovered'] ),
                [ 'countries' => self::countryList( $coverage['uncovered'] ) ],
            ),
            'partialMessage'   => [] === $coverage['partial'] ? null : trans_choice(
                'Only part of :countries is covered (by region or postal code).|Only parts of these countries are covered (by region or postal code): :countries.',
                count( $coverage['partial'] ),
                [ 'countries' => self::countryList( $coverage['partial'] ) ],
            ),
        ];
    }

    /**
     * A zone's country codes, upper-cased strings.
     *
     * @since 1.0.0
     *
     * @param  mixed  $codes  The stored codes.
     *
     * @return array<int, string>
     */
    private static function codes( mixed $codes ): array
    {
        return array_values( array_map( static fn ( mixed $code ): string => strtoupper( (string) $code ), (array) $codes ) );
    }
}
