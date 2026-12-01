<?php

/**
 * Tax page props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ShippingMethod;
use ArtisanPackUI\Ecommerce\Models\TaxClass;
use ArtisanPackUI\Ecommerce\Models\TaxRate;
use ArtisanPackUI\Ecommerce\Services\TaxService;
use ArtisanPackUI\Ecommerce\Tax\ManualTaxProvider;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\ControlOptions;
use ArtisanPackUI\EcommerceAdminInertia\Support\Countries;
use ArtisanPackUI\EcommerceAdminInertia\Support\TaxRateCsv;
use ArtisanPackUI\EcommerceAdminInertia\Support\TaxRateImport;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TaxRatesTable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

/**
 * Builds the tax page's props (ecommerce-admin-livewire's `Tax\Index`): the
 * active provider, the tax classes with what uses each, the rates table, the
 * new-rate defaults and the import settings.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class TaxPresenter
{
    /**
     * The action-token context of the tax page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TOKEN_CONTEXT = 'tax';

    /**
     * The page props.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user   The current user.
     * @param  TaxRatesTable         $table  The rates table.
     * @param  TableState            $state  The table state.
     *
     * @return array<string, mixed>
     */
    public static function present( ?Authenticatable $user, TaxRatesTable $table, TableState $state ): array
    {
        $classes   = TaxClass::query()->orderBy( 'label' )->get();
        $usage     = self::classUsage( $classes->pluck( 'key' )->map( static fn ( mixed $key ): string => (string) $key )->all() );
        $canCreate = Gate::forUser( $user )->allows( 'create', TaxRate::class );
        $canUpdate = Authorization::allows( $user, 'taxRate.update' );
        $canDelete = Authorization::allows( $user, 'taxRate.delete' );
        $filters   = $table->normalizedFilters( $state );
        $maxRows   = TaxRateImport::maxRows();

        return [
            'provider'       => self::providerProps(),
            'classes'        => $classes->map( static fn ( TaxClass $class ): array => [
                'id'           => (int) $class->id,
                'key'          => (string) $class->key,
                'label'        => (string) $class->label,
                'usage'        => $usage[ (string) $class->key ],
                'usageSummary' => self::usageSummary( $usage[ (string) $class->key ] ),
                'labels'       => [
                    'edit'   => __( 'Edit :name', [ 'name' => $class->label ] ),
                    'delete' => __( 'Delete :name', [ 'name' => $class->label ] ),
                ],
                'urls'         => [
                    'update' => $canUpdate ? AdminRoutes::url( 'tax.classes.update', [ 'class' => $class->id ] ) : null,
                    'delete' => $canDelete ? AdminRoutes::url( 'tax.classes.deletion', [ 'class' => $class->id ] ) : null,
                ],
            ] )->all(),
            'classOptions'   => ControlOptions::from( $classes->map( static fn ( TaxClass $class ): array => [ 'id' => (string) $class->key, 'name' => (string) $class->label ] )->all() ),
            'countryOptions' => ControlOptions::from( Countries::options() ),
            'table'          => $table->props( $state ),
            'newRate'        => [
                'tax_class_key'       => (string) ( $filters['class'] ?? TaxClass::DEFAULT_KEY ),
                'country_code'        => (string) ( $filters['country'] ?? '' ),
                'region_code'         => '',
                'postal_pattern'      => '',
                'rate_ubps'           => null,
                'label'               => '',
                'is_compound'         => false,
                'is_shipping_taxable' => false,
                'priority'            => 0,
                'is_active'           => true,
            ],
            'canCreate'      => $canCreate,
            'canUpdate'      => $canUpdate,
            'canDelete'      => $canDelete,
            'hasRates'       => TaxRate::query()->exists(),
            'import'         => [
                'maxRows'     => $maxRows,
                'maxRowsHint' => trans_choice( 'At most :count row.|At most :count rows.', $maxRows, [ 'count' => $maxRows ] ),
                'maxUploadKb' => TaxRateImport::MAX_UPLOAD_KB,
                'columns'     => TaxRateCsv::COLUMNS,
                'urls'        => [
                    'check'  => AdminRoutes::url( 'tax.import.check' ),
                    'store'  => AdminRoutes::url( 'tax.import.store' ),
                    'sample' => AdminRoutes::url( 'tax.import.sample' ),
                ],
            ],
            'urls'           => [
                'storeRate'     => AdminRoutes::url( 'tax.rates.store' ),
                'storeClass'    => AdminRoutes::url( 'tax.classes.store' ),
                'downloadRates' => AdminRoutes::url( 'tax.rates.download' ),
            ],
        ];
    }

    /**
     * What the class delete confirmation shows, with its token when the
     * class can go.
     *
     * @since 1.0.0
     *
     * @param  TaxClass  $class  The class.
     *
     * @return array<string, mixed>
     */
    public static function classDeletion( TaxClass $class ): array
    {
        $blocker = self::classBlocker( $class );

        return [
            'id'      => (int) $class->id,
            'key'     => (string) $class->key,
            'title'   => __( 'Delete ":name"?', [ 'name' => $class->label ] ),
            'blocked' => null !== $blocker,
            'message' => null === $blocker
                ? [ 'title' => null, 'description' => __( 'Nothing uses this class. Deleting it cannot be undone.' ) ]
                : [ 'title' => __( 'This class cannot be deleted yet.' ), 'description' => $blocker ],
            'token'   => null === $blocker ? ActionGuard::issue( self::TOKEN_CONTEXT, 'delete-class', $class ) : null,
            'url'     => AdminRoutes::url( 'tax.classes.destroy', [ 'class' => $class->id ] ),
        ];
    }

    /**
     * The active tax provider: its key, label, and whether it reads the
     * rates table.
     *
     * @since 1.0.0
     *
     * @return array{key: string, label: string, manual: bool}
     */
    public static function provider(): array
    {
        $key = (string) config( 'artisanpack.ecommerce.tax.provider', ManualTaxProvider::KEY );

        try {
            $provider = app( TaxService::class )->activeProvider();
            $key      = $provider->key();
            $label    = $provider->label();
        } catch ( Throwable ) {
            $label = Str::headline( $key );
        }

        return [ 'key' => $key, 'label' => $label, 'manual' => ManualTaxProvider::KEY === $key ];
    }

    /**
     * Why a class cannot be deleted, or null when it can.
     *
     * @since 1.0.0
     *
     * @param  TaxClass  $class  Class.
     *
     * @return string|null
     */
    public static function classBlocker( TaxClass $class ): ?string
    {
        $key = (string) $class->key;

        if ( in_array( $key, self::reservedClassKeys(), true ) ) {
            return __( 'This is the store\'s default or shipping tax class, so it cannot be deleted.' );
        }

        $usage = self::classUsage( [ $key ] )[ $key ];
        $parts = array_values( array_filter( [
            $usage['rates'] > 0 ? trans_choice( ':count rate|:count rates', $usage['rates'], [ 'count' => $usage['rates'] ] ) : null,
            $usage['products'] > 0 ? trans_choice( ':count product|:count products', $usage['products'], [ 'count' => $usage['products'] ] ) : null,
            $usage['methods'] > 0 ? trans_choice( ':count shipping method|:count shipping methods', $usage['methods'], [ 'count' => $usage['methods'] ] ) : null,
        ] ) );

        if ( [] === $parts ) {
            return null;
        }

        $last = array_pop( $parts );
        $uses = [] === $parts ? $last : __( ':list and :last', [ 'list' => implode( ', ', $parts ), 'last' => $last ] );
        $one  = [] === $parts && 1 === $usage['rates'] + $usage['products'] + $usage['methods'];

        return trans_choice(
            '{1} :uses uses it. Move it to another class first.|[2,*] :uses use it. Move them to another class first.',
            $one ? 1 : 2,
            [ 'uses' => $uses ],
        );
    }

    /**
     * What uses a class, for its "Used by" cell: every count, zeros included.
     *
     * @since 1.0.0
     *
     * @param  array{rates: int, products: int, methods: int}  $usage  The class's usage from classUsage().
     *
     * @return string
     */
    public static function usageSummary( array $usage ): string
    {
        return implode( ' · ', [
            trans_choice( ':count rate|:count rates', $usage['rates'], [ 'count' => $usage['rates'] ] ),
            trans_choice( ':count product|:count products', $usage['products'], [ 'count' => $usage['products'] ] ),
            trans_choice( ':count shipping method|:count shipping methods', $usage['methods'], [ 'count' => $usage['methods'] ] ),
        ] );
    }

    /**
     * Rates, products, and shipping methods per class key.
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $keys  Class keys.
     *
     * @return array<string, array{rates: int, products: int, methods: int}>
     */
    public static function classUsage( array $keys ): array
    {
        $count = static fn ( string $model ): array => $model::query()
            ->whereIn( 'tax_class_key', $keys )
            ->groupBy( 'tax_class_key' )
            ->select( 'tax_class_key', DB::raw( 'COUNT(*) as aggregate' ) )
            ->pluck( 'aggregate', 'tax_class_key' )
            ->all();

        $rates    = $count( TaxRate::class );
        $products = $count( Product::class );
        $methods  = $count( ShippingMethod::class );
        $usage    = [];

        foreach ( $keys as $key ) {
            $usage[ $key ] = [
                'rates'    => (int) ( $rates[ $key ] ?? 0 ),
                'products' => (int) ( $products[ $key ] ?? 0 ),
                'methods'  => (int) ( $methods[ $key ] ?? 0 ),
            ];
        }

        return $usage;
    }

    /**
     * Class keys the engine falls back to, which must not be deleted.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    public static function reservedClassKeys(): array
    {
        return array_values( array_unique( [
            TaxClass::DEFAULT_KEY,
            (string) config( 'artisanpack.ecommerce.tax.default_class', TaxClass::DEFAULT_KEY ),
            (string) config( 'artisanpack.ecommerce.tax.shipping_tax_class', TaxClass::DEFAULT_KEY ),
        ] ) );
    }

    /**
     * The provider alert's props.
     *
     * @since 1.0.0
     *
     * @return array{key: string, label: string, manual: bool, title: string, description: string|null}
     */
    private static function providerProps(): array
    {
        $provider = self::provider();

        return $provider + ( $provider['manual']
            ? [
                'title'       => __( 'Taxes are calculated by :provider.', [ 'provider' => $provider['label'] ] ) . ' ' . __( 'Checkout uses the active rates below.' ),
                'description' => null,
            ]
            : [
                'title'       => __( 'These rates are not used.' ),
                'description' => __( 'Taxes are calculated by :provider, so checkout ignores the rates on this page. Keep them as a fallback, or switch the provider in Settings.', [ 'provider' => $provider['label'] ] ),
            ] );
    }
}
