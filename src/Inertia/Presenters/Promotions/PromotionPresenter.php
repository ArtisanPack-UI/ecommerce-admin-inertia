<?php

/**
 * Promotion form page props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Promotions;

use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\Ecommerce\Registries\PromotionSourceRegistry;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\TimelinePresenter;
use ArtisanPackUI\EcommerceAdminInertia\Queries\PromotionsQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\RuleBuilder;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Builds the promotion form's props (ecommerce-admin-livewire's
 * `Promotions\Form`), and the labels the promotions list shares with it.
 *
 * Tabs: Details, Rules (the conditions and discounts rule builder) and, once
 * saved, Coupons (coupon promotions only), Usage and Activity. The open tab
 * is the `tab` query parameter. The coupons, usage and timeline props are
 * closures, so a partial reload (`only`) builds just the one the client
 * pages or searches (`code`, `codes-page`, `usage-page`, `timeline_filter`,
 * `timeline_limit`); a full visit builds them all.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class PromotionPresenter
{
    /**
     * The tabs, in order.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const TABS = [ 'details', 'rules', 'coupons', 'usage', 'activity' ];

    /**
     * The `datetime-local` format the window fields use.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DATETIME_FORMAT = 'Y-m-d\TH:i';

    /**
     * Creates the presenter.
     *
     * @since 1.0.0
     *
     * @param  Promotion|null        $promotion  The promotion; null while creating.
     * @param  Authenticatable|null  $user       The current user.
     */
    public function __construct( private readonly ?Promotion $promotion, private readonly ?Authenticatable $user )
    {
    }

    /**
     * The page props (typed as `PromotionFormPageProps` in `-core`).
     *
     * @since 1.0.0
     *
     * @param  string  $tab  The requested tab.
     *
     * @return array<string, mixed>
     */
    public function props( string $tab = 'details' ): array
    {
        $promotion = $this->promotion;
        $tabs      = self::visibleTabs( $promotion );
        $readOnly  = null !== $promotion && ! Authorization::allows( $this->user, 'promotion.update', $promotion );

        $props = [
            'isCreate'      => null === $promotion,
            'readOnly'      => $readOnly,
            'tabs'          => $tabs,
            'tab'           => in_array( $tab, $tabs, true ) ? $tab : 'details',
            'promotion'     => null === $promotion ? null : self::header( $promotion ),
            'values'        => self::values( $promotion ),
            'sourceOptions' => array_map(
                static fn ( array $option ): array => [ 'value' => $option['id'], 'label' => $option['name'], 'icon' => self::sourceIcon( $option['id'] ) ],
                self::sourceOptions(),
            ),
            'sourceLocked'  => null !== $promotion && $promotion->coupons()->exists(),
            'ruleBuilder'   => RuleBuilder::present( self::ruleLists(), null === $promotion ? [] : [
                'conditions' => $promotion->conditions()->get( [ 'type', 'config' ] )->toArray(),
                'actions'    => $promotion->actions()->get( [ 'type', 'config' ] )->toArray(),
            ] ),
            'timezone'      => (string) config( 'app.timezone', 'UTC' ),
            'urls'          => [
                'index'   => AdminRoutes::has( 'promotions.index' ) ? AdminRoutes::url( 'promotions.index' ) : null,
                'save'    => $readOnly ? null : self::saveUrl( $promotion ),
                'summary' => $readOnly || ! AdminRoutes::has( 'promotions.rules.summary' ) ? null : AdminRoutes::url( 'promotions.rules.summary' ),
            ],
        ];

        if ( null === $promotion ) {
            return $props;
        }

        $user = $this->user;

        if ( in_array( 'coupons', $tabs, true ) ) {
            $props['coupons'] = fn (): array => CouponsPresenter::present( $promotion, $user, self::queryString( 'code' ), self::page( 'codes-page' ) );
        }

        $props['usage']    = fn (): array => UsagePresenter::present( $promotion, $user, self::page( 'usage-page' ) );
        $props['timeline'] = fn (): array => self::timeline( $promotion );

        return $props;
    }

    /**
     * The rule lists. Conditions all have to hold; discounts apply in order.
     *
     * @since 1.0.0
     *
     * @return array<string, array{registry: string, label: string, add: string, empty: string, description: string}>
     */
    public static function ruleLists(): array
    {
        return [
            'conditions' => [
                'registry'    => 'promotion-condition',
                'label'       => __( 'Conditions' ),
                'add'         => __( 'Add a condition' ),
                'empty'       => __( 'No conditions: every cart qualifies. Every condition you add must be met.' ),
                'description' => __( 'All of these must be true for the promotion to apply.' ),
            ],
            'actions'    => [
                'registry'    => 'promotion-action',
                'label'       => __( 'Discounts' ),
                'add'         => __( 'Add a discount' ),
                'empty'       => __( 'No discounts yet. Add one to give this promotion an effect.' ),
                'description' => __( 'Applied in this order.' ),
            ],
        ];
    }

    /**
     * The tabs a promotion shows: Details and Rules while creating; then
     * Coupons (coupon promotions only), Usage and Activity too.
     *
     * @since 1.0.0
     *
     * @param  Promotion|null  $promotion  The promotion; null while creating.
     *
     * @return array<int, string>
     */
    public static function visibleTabs( ?Promotion $promotion ): array
    {
        if ( null === $promotion ) {
            return [ 'details', 'rules' ];
        }

        return array_values( array_filter(
            self::TABS,
            static fn ( string $tab ): bool => 'coupons' !== $tab || Promotion::SOURCE_COUPON === $promotion->source_type,
        ) );
    }

    /**
     * A source type's label.
     *
     * @since 1.0.0
     *
     * @param  string  $source  Source key.
     *
     * @return string
     */
    public static function sourceLabel( string $source ): string
    {
        $registry = app( PromotionSourceRegistry::class );

        return $registry->has( $source ) ? (string) ( $registry->meta( $source )['label'] ?? Str::headline( $source ) ) : Str::headline( $source );
    }

    /**
     * Every registered source type as `{ id, name }` options.
     *
     * @since 1.0.0
     *
     * @return array<int, array{id: string, name: string}>
     */
    public static function sourceOptions(): array
    {
        return array_map(
            static fn ( string $key ): array => [ 'id' => $key, 'name' => self::sourceLabel( $key ) ],
            app( PromotionSourceRegistry::class )->keys(),
        );
    }

    /**
     * The icon for a source type: a bolt for automatic, a tag for coupon
     * codes, none otherwise.
     *
     * @since 1.0.0
     *
     * @param  string  $source  Source type key.
     *
     * @return string|null
     */
    public static function sourceIcon( string $source ): ?string
    {
        return match ( $source ) {
            Promotion::SOURCE_AUTOMATIC => 'zap',
            Promotion::SOURCE_COUPON    => 'tag',
            default                     => null,
        };
    }

    /**
     * A state's label.
     *
     * @since 1.0.0
     *
     * @param  string  $state  One of {@see PromotionsQuery::STATES}.
     *
     * @return string
     */
    public static function stateLabel( string $state ): string
    {
        return match ( $state ) {
            'active'    => __( 'Active' ),
            'scheduled' => __( 'Scheduled' ),
            'expired'   => __( 'Expired' ),
            'disabled'  => __( 'Switched off' ),
            default     => Str::headline( $state ),
        };
    }

    /**
     * A promotion's state badge: `{ state, label, color, icon, typeLabel }`.
     *
     * @since 1.0.0
     *
     * @param  Promotion  $promotion  The promotion.
     *
     * @return array{state: string, label: string, color: string, icon: string|null, typeLabel: string}
     */
    public static function stateBadge( Promotion $promotion ): array
    {
        $state            = PromotionsQuery::state( $promotion );
        [ $color, $icon ] = match ( $state ) {
            'active'    => [ 'success', 'check' ],
            'scheduled' => [ 'info', 'clock' ],
            'expired'   => [ 'neutral', 'calendar' ],
            'disabled'  => [ 'warning', 'minus' ],
            default     => [ 'neutral', null ],
        };

        return [
            'state'     => $state,
            'label'     => self::stateLabel( $state ),
            'color'     => $color,
            'icon'      => $icon,
            'typeLabel' => __( 'Promotion state:' ),
        ];
    }

    /**
     * A promotion's source badge: `{ source, label, icon }`.
     *
     * @since 1.0.0
     *
     * @param  Promotion  $promotion  The promotion.
     *
     * @return array{source: string, label: string, icon: string|null}
     */
    public static function sourceBadge( Promotion $promotion ): array
    {
        $source = (string) $promotion->source_type;

        return [ 'source' => $source, 'label' => self::sourceLabel( $source ), 'icon' => self::sourceIcon( $source ) ];
    }

    /**
     * The window a promotion runs in, as text.
     *
     * @since 1.0.0
     *
     * @param  Promotion  $promotion  The promotion.
     *
     * @return string
     */
    public static function windowLabel( Promotion $promotion ): string
    {
        $start = null === $promotion->starts_at ? null : LocalizedDate::format( $promotion->starts_at );
        $end   = null === $promotion->ends_at ? null : LocalizedDate::format( $promotion->ends_at );

        return match ( true ) {
            null === $start && null === $end => __( 'Always' ),
            null === $end                    => __( 'From :start', [ 'start' => $start ] ),
            null === $start                  => __( 'Until :end', [ 'end' => $end ] ),
            default                          => __( ':start – :end', [ 'start' => $start, 'end' => $end ] ),
        };
    }

    /**
     * Times used, as "used / limit" when the promotion has a total limit,
     * grouped in the interface locale.
     *
     * @since 1.0.0
     *
     * @param  Promotion  $promotion  The promotion.
     *
     * @return string
     */
    public static function usesCount( Promotion $promotion ): string
    {
        $locale = app()->getLocale();
        $used   = Number::format( (int) $promotion->times_used, locale: $locale );

        return null === $promotion->usage_limit_total
            ? $used
            : __( ':used / :limit', [ 'used' => $used, 'limit' => Number::format( (int) $promotion->usage_limit_total, locale: $locale ) ] );
    }

    /**
     * The edit page's header: the promotion's name, title and badges.
     *
     * @since 1.0.0
     *
     * @param  Promotion  $promotion  The promotion.
     *
     * @return array<string, mixed>
     */
    public static function header( Promotion $promotion ): array
    {
        return [
            'id'          => (int) $promotion->id,
            'name'        => (string) $promotion->name,
            'title'       => __( 'Edit :name', [ 'name' => $promotion->name ] ),
            'state'       => self::stateBadge( $promotion ),
            'source'      => self::sourceBadge( $promotion ),
            'timelineUrl' => AdminRoutes::has( 'timeline.index' ) ? AdminRoutes::url( 'timeline.index', [ 'subjectType' => 'promotion', 'subject' => $promotion->id ] ) : null,
        ];
    }

    /**
     * The form's starting values: the promotion's, or the defaults.
     *
     * @since 1.0.0
     *
     * @param  Promotion|null  $promotion  The promotion; null while creating.
     *
     * @return array<string, mixed>
     */
    public static function values( ?Promotion $promotion ): array
    {
        if ( null === $promotion ) {
            return [
                'name'                     => '',
                'key'                      => '',
                'description'              => '',
                'source_type'              => Promotion::SOURCE_AUTOMATIC,
                'is_active'                => true,
                'is_exclusive'             => false,
                'priority'                 => 0,
                'starts_at'                => '',
                'ends_at'                  => '',
                'usage_limit_total'        => null,
                'usage_limit_per_customer' => null,
            ];
        }

        return [
            'name'                     => (string) $promotion->name,
            'key'                      => (string) $promotion->key,
            'description'              => (string) $promotion->description,
            'source_type'              => (string) $promotion->source_type,
            'is_active'                => (bool) $promotion->is_active,
            'is_exclusive'             => (bool) $promotion->is_exclusive,
            'priority'                 => (int) $promotion->priority,
            'starts_at'                => $promotion->starts_at?->format( self::DATETIME_FORMAT ) ?? '',
            'ends_at'                  => $promotion->ends_at?->format( self::DATETIME_FORMAT ) ?? '',
            'usage_limit_total'        => null === $promotion->usage_limit_total ? null : (int) $promotion->usage_limit_total,
            'usage_limit_per_customer' => null === $promotion->usage_limit_per_customer ? null : (int) $promotion->usage_limit_per_customer,
        ];
    }

    /**
     * The promotion's activity timeline.
     *
     * @since 1.0.0
     *
     * @param  Promotion  $promotion  The promotion.
     *
     * @return array<string, mixed>
     */
    public static function timeline( Promotion $promotion ): array
    {
        $filter = request()->query( 'timeline_filter' );
        $limit  = request()->query( 'timeline_limit' );

        return ( new TimelinePresenter() )->present(
            $promotion,
            is_string( $filter ) ? $filter : 'all',
            is_numeric( $limit ) ? (int) $limit : TimelinePresenter::PAGE_SIZE,
        );
    }

    /**
     * A string query parameter, or `$default` when it is missing or not a
     * string (`?code[]=x`).
     *
     * @since 1.0.0
     *
     * @param  string  $name     The query parameter.
     * @param  string  $default  The fallback.
     *
     * @return string
     */
    public static function queryString( string $name, string $default = '' ): string
    {
        $value = request()->query( $name );

        return is_string( $value ) ? $value : $default;
    }

    /**
     * Where the form posts: `promotions.store` or `promotions.update`.
     *
     * @since 1.0.0
     *
     * @param  Promotion|null  $promotion  The promotion; null while creating.
     *
     * @return string|null
     */
    private static function saveUrl( ?Promotion $promotion ): ?string
    {
        if ( null === $promotion ) {
            return AdminRoutes::has( 'promotions.store' ) ? AdminRoutes::url( 'promotions.store' ) : null;
        }

        return AdminRoutes::has( 'promotions.update' ) ? AdminRoutes::url( 'promotions.update', [ 'promotion' => $promotion->id ] ) : null;
    }

    /**
     * A page number from the query string.
     *
     * @since 1.0.0
     *
     * @param  string  $name  The query parameter.
     *
     * @return int
     */
    private static function page( string $name ): int
    {
        $page = request()->query( $name );

        return is_numeric( $page ) ? max( 1, (int) $page ) : 1;
    }
}
