<?php

/**
 * Customer page presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Customers;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\TimelinePresenter;
use ArtisanPackUI\EcommerceAdminInertia\Registries\CustomerTabRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\StoreCurrencies;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * Builds the customer detail page's props (ecommerce-admin-livewire's
 * `Customers\Show`).
 *
 * The header carries the account and marketing badges and five stats:
 * lifetime value, orders, average order value, and the first and last order
 * dates. The Contact card sits beside the tabs from the
 * {@see CustomerTabRegistry}; editing swaps it for a form that `PATCH`es
 * `customers.update`. Deleting is the GDPR delete-and-anonymize: the dialog
 * asks for the customer's email typed back and `DELETE`s `customers.destroy`
 * with the one-time token in `deletion.token`.
 *
 * The open tab comes from the `tab` query parameter, falling back to the
 * first tab the user may see; only its props are built (`tabContent`).
 * After a write, reload {@see self::RELOAD} (a redirect back reloads them
 * all).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class CustomerPresenter
{
    /**
     * The context the page's action tokens are issued for.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TOKEN_CONTEXT = 'customers.show';

    /**
     * The props a write reloads.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const RELOAD = [ 'customer', 'stats', 'can', 'deletion', 'tabs', 'tab', 'tabContent', 'ecommerceAdmin' ];

    /**
     * Creates the presenter.
     *
     * @since 1.0.0
     *
     * @param  Customer              $customer  The customer.
     * @param  Authenticatable|null  $user      The current user.
     * @param  string                $tab       The tab the URL asks for.
     */
    public function __construct( private readonly Customer $customer, private readonly ?Authenticatable $user, private readonly string $tab = '' )
    {
    }

    /**
     * A customer's full name, or null when neither name is set.
     *
     * @since 1.0.0
     *
     * @param  Customer  $customer  The customer.
     *
     * @return string|null
     */
    public static function name( Customer $customer ): ?string
    {
        $name = trim( ( $customer->first_name ?? '' ) . ' ' . ( $customer->last_name ?? '' ) );

        return '' === $name ? null : $name;
    }

    /**
     * The currency a customer's total spent is kept in.
     *
     * @since 1.0.0
     *
     * @param  Customer  $customer  The customer.
     *
     * @return string
     */
    public static function spentCurrency( Customer $customer ): string
    {
        $currency = (string) $customer->total_spent_currency;

        return '' === $currency ? StoreCurrencies::base() : strtoupper( $currency );
    }

    /**
     * A date as `{ iso, label }`, or null.
     *
     * @since 1.0.0
     *
     * @param  DateTimeInterface|null  $date  The date.
     *
     * @return array{iso: string, label: string}|null
     */
    public static function date( ?DateTimeInterface $date ): ?array
    {
        if ( null === $date ) {
            return null;
        }

        $carbon = Carbon::instance( $date );

        return [ 'iso' => $carbon->toIso8601String(), 'label' => LocalizedDate::format( $carbon ) ];
    }

    /**
     * The activity tab's timeline, keeping the filter and length from the
     * `timeline_filter` and `timeline_limit` query parameters.
     *
     * @since 1.0.0
     *
     * @param  Customer  $customer  The customer.
     *
     * @return array<string, mixed>
     */
    public static function timeline( Customer $customer ): array
    {
        $filter = request()->query( 'timeline_filter' );
        $limit  = request()->query( 'timeline_limit' );

        return ( new TimelinePresenter() )->present(
            $customer,
            is_string( $filter ) ? $filter : 'all',
            is_numeric( $limit ) ? (int) $limit : TimelinePresenter::PAGE_SIZE,
        );
    }

    /**
     * The page props. Each is a closure, so a partial reload builds only what it asks for.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function props(): array
    {
        $tabs = app( CustomerTabRegistry::class )->visible( $this->customer, $this->user );
        $keys = array_column( $tabs, 'key' );
        $open = in_array( $this->tab, $keys, true ) ? $this->tab : ( $keys[0] ?? null );

        return [
            'customerId' => (int) $this->customer->getKey(),
            'customer'   => fn (): array => $this->customer(),
            'stats'      => fn (): array => $this->stats(),
            'can'        => fn (): array => [
                'update' => $this->can( 'update' ),
                'delete' => $this->can( 'delete' ),
            ],
            'deletion'   => fn (): ?array => $this->deletion(),
            'tabs'       => $tabs,
            'tab'        => $open,
            'tabContent' => fn (): ?array => null === $open ? null : app( CustomerTabRegistry::class )->present( $open, $this->customer, $this->user ),
            'urls'       => [
                'index'  => AdminRoutes::has( 'customers.index' ) ? AdminRoutes::url( 'customers.index' ) : null,
                'update' => AdminRoutes::has( 'customers.update' ) ? AdminRoutes::url( 'customers.update', [ 'customer' => $this->customer->getKey() ] ) : null,
            ],
            'reload'     => self::RELOAD,
        ];
    }

    /**
     * The customer's details for the header and the Contact card.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function customer(): array
    {
        $customer = $this->customer;
        $name     = self::name( $customer );
        $phone    = (string) $customer->phone;

        return [
            'id'                 => (int) $customer->id,
            'name'               => $name,
            'title'              => $name ?? (string) $customer->email,
            'firstName'          => (string) $customer->first_name,
            'lastName'           => (string) $customer->last_name,
            'email'              => (string) $customer->email,
            'phone'              => '' === $phone ? null : $phone,
            'userId'             => null === $customer->user_id ? null : (int) $customer->user_id,
            'hasAccount'         => null !== $customer->user_id,
            'acceptsMarketing'   => (bool) $customer->accepts_marketing,
            'acceptsMarketingAt' => self::date( $customer->accepts_marketing_at ),
            'createdAt'          => self::date( $customer->created_at ),
        ];
    }

    /**
     * The header stats: lifetime value, order count, average order value,
     * and first and last order dates.
     *
     * Lifetime value and the order count are the counters the engine keeps
     * on the customer; the first order date is read from the orders.
     *
     * @since 1.0.0
     *
     * @return array{currency: string, lifetimeValue: array<string, mixed>|null, orderCount: int, averageOrderValue: array<string, mixed>|null, firstOrderAt: array{iso: string, label: string}|null, lastOrderAt: array{iso: string, label: string}|null}
     */
    public function stats(): array
    {
        $customer = $this->customer;
        $currency = self::spentCurrency( $customer );
        $lifetime = (int) $customer->total_spent_amount;
        $count    = (int) $customer->orders_count;
        $first    = Order::query()->where( 'customer_id', $customer->id )->whereNotNull( 'placed_at' )->min( 'placed_at' );

        return [
            'currency'          => $currency,
            'lifetimeValue'     => MoneyPresenter::present( $lifetime, $currency ),
            'orderCount'        => $count,
            'averageOrderValue' => $count > 0 ? MoneyPresenter::present( intdiv( $lifetime, $count ), $currency ) : null,
            'firstOrderAt'      => null === $first ? null : self::date( Carbon::parse( $first ) ),
            'lastOrderAt'       => self::date( $customer->last_ordered_at ),
        ];
    }

    /**
     * The delete dialog: where to send it, the email to type back and the
     * one-time token. Null for a user who may not delete.
     *
     * @since 1.0.0
     *
     * @return array{url: string|null, email: string, token: string}|null
     */
    public function deletion(): ?array
    {
        if ( ! $this->can( 'delete' ) ) {
            return null;
        }

        return [
            'url'   => AdminRoutes::has( 'customers.destroy' ) ? AdminRoutes::url( 'customers.destroy', [ 'customer' => $this->customer->getKey() ] ) : null,
            'email' => (string) $this->customer->email,
            'token' => ActionGuard::issue( self::TOKEN_CONTEXT, 'delete', $this->customer ),
        ];
    }

    /**
     * Whether the user may do something to the customer.
     *
     * @since 1.0.0
     *
     * @param  string  $ability  The customer policy ability.
     *
     * @return bool
     */
    private function can( string $ability ): bool
    {
        return Gate::forUser( $this->user )->allows( $ability, $this->customer );
    }
}
