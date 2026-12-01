<?php

/**
 * Activity timeline presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use ArtisanPackUI\Ecommerce\Models\OrderTimelineEntry;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\Ecommerce\Services\ActivityLogService;
use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\StatusPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\Subjects;
use ArtisanPackUI\EcommerceAdminInertia\Support\UserNames;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Throwable;

/**
 * The activity timeline of an order, product, customer or promotion (spec §7.7).
 *
 * The Inertia counterpart of ecommerce-admin-livewire's `Timeline`
 * component. A detail page embeds {@see self::present()} as a prop, and the
 * client loads further pages and switches the filter through the
 * `timeline.index` JSON route, which answers with the same shape.
 *
 * Orders read their own timeline; the others read the engine's activity log.
 * Known events are described in words; a satellite describes or tones its own
 * with the `ap.ecommerceAdminInertia.timeline.entry` filter; anything else
 * shows its raw type and a payload with personal and secret values hidden.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class TimelinePresenter
{
    /**
     * Models the timeline can show.
     *
     * @since 1.0.0
     *
     * @var array<int, class-string<Model>>
     */
    public const SUBJECTS = [ Order::class, Product::class, Customer::class, Promotion::class ];

    /**
     * The filter values.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const FILTERS = [ 'all', 'notes', 'system' ];

    /**
     * Marker tones by event type. A marker takes a tone only when the event
     * needs attention or completes money movement; every other event, and
     * any type not listed here, stays neutral.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const TONES = [
        'payment.capture_failed'   => 'error',
        'payment.fraud_blocked'    => 'error',
        'payment.amount_mismatch'  => 'error',
        'refund.failed'            => 'error',
        'refund.amount_mismatch'   => 'error',
        'kanban.automation_failed' => 'error',
        'payment.fraud_challenged' => 'warning',
        'payment.action_required'  => 'warning',
        'payment.captured'         => 'success',
        'order.refunded'           => 'success',
    ];

    /**
     * The tones a satellite's filter may give a marker.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const TONE_COLORS = [ 'success', 'warning', 'error', 'info' ];

    /**
     * Entries shown at first and added by each "load more".
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PAGE_SIZE = 20;

    /**
     * Payload keys whose values are hidden in an unknown entry's details
     * when the key contains one of these (case-insensitive).
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const REDACTED_KEY_PARTS = [ 'email', 'phone', 'token', 'secret', 'address', 'fingerprint', 'password' ];

    /**
     * Payload keys whose values are hidden when one of the key's words
     * (split on `_`, `-`, `.`, spaces and camelCase) is one of these. Kept
     * to whole words because they are short (`ip` is inside "description").
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const REDACTED_KEY_WORDS = [ 'ip', 'card' ];

    /**
     * The most entries one request may load.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_LIMIT = 500;

    /**
     * Board names and sub-status labels for the entries being presented.
     *
     * @since 1.0.0
     *
     * @var array{boards: array<int, string>, substatuses: array<int, string>}
     */
    private array $lookups = [ 'boards' => [], 'substatuses' => [] ];

    /**
     * The timeline prop for a subject (typed as `TimelineProps` in
     * `@artisanpack-ui/ecommerce-admin-core`).
     *
     * The caller authorizes `view` on the subject. An unknown filter falls
     * back to `all`, and the limit to at least one page, so a client cannot
     * ask for more than it could load page by page.
     *
     * @since 1.0.0
     *
     * @param  Model   $subject  An order, product, customer or promotion.
     * @param  string  $filter   `all`, `notes` or `system`.
     * @param  int     $limit    How many entries to show.
     *
     * @throws InvalidArgumentException For an unsupported subject.
     *
     * @return array<string, mixed>
     */
    public function present( Model $subject, string $filter = 'all', int $limit = self::PAGE_SIZE ): array
    {
        if ( ! in_array( $subject::class, self::SUBJECTS, true ) ) {
            throw new InvalidArgumentException( sprintf( 'The timeline cannot show a %s.', $subject::class ) );
        }

        $filter = in_array( $filter, self::FILTERS, true ) ? $filter : 'all';
        $limit  = max( self::PAGE_SIZE, intdiv( max( 1, $limit ) + self::PAGE_SIZE - 1, self::PAGE_SIZE ) * self::PAGE_SIZE );
        $limit  = min( $limit, self::MAX_LIMIT );
        $rows   = $this->query( $subject, $filter )->limit( $limit + 1 )->get();

        $hasMore = $rows->count() > $limit;
        $rows    = $rows->take( $limit );

        $this->loadLookups( $rows->all() );

        $actors  = UserNames::for( $rows->pluck( 'actor_user_id' )->filter()->map( static fn ( mixed $id ): int => (int) $id )->unique()->values()->all() );
        $type    = Subjects::typeOf( $subject );
        $entries = $rows->map( fn ( Model $row ): array => $this->presentEntry( $row, $subject, $actors ) )->values()->all();

        return [
            'subject'  => [ 'type' => $type, 'id' => (int) $subject->getKey() ],
            'filter'   => $filter,
            'filters'  => [
                [ 'value' => 'all', 'label' => __( 'All' ) ],
                [ 'value' => 'notes', 'label' => __( 'Notes' ) ],
                [ 'value' => 'system', 'label' => __( 'System events' ) ],
            ],
            'entries'  => $entries,
            'hasMore'  => $hasMore,
            'limit'    => $limit,
            'pageSize' => self::PAGE_SIZE,
            'url'      => AdminRoutes::has( 'timeline.index' ) && null !== $type
                ? AdminRoutes::url( 'timeline.index', [ 'subjectType' => $type, 'subject' => $subject->getKey() ] )
                : null,
        ];
    }

    /**
     * A payload with personal and secret values hidden (emails, phone
     * numbers, IP addresses, tokens, secrets, addresses, card details and
     * fingerprints), at any depth, for showing an unknown entry's details
     * to anyone who can view the subject.
     *
     * @since 1.0.0
     *
     * @param  array<array-key, mixed>  $payload  The payload.
     *
     * @return array<array-key, mixed>
     */
    public static function redactedPayload( array $payload ): array
    {
        $redacted = [];

        foreach ( $payload as $key => $value ) {
            if ( is_string( $key ) && self::isRedactedKey( $key ) ) {
                $redacted[ $key ] = __( '(hidden)' );

                continue;
            }

            $redacted[ $key ] = is_array( $value ) ? self::redactedPayload( $value ) : $value;
        }

        return $redacted;
    }

    /**
     * Whether a payload key names a value {@see self::redactedPayload()}
     * hides.
     *
     * @since 1.0.0
     *
     * @param  string  $key  The key.
     *
     * @return bool
     */
    protected static function isRedactedKey( string $key ): bool
    {
        $lower = strtolower( $key );

        foreach ( self::REDACTED_KEY_PARTS as $part ) {
            if ( str_contains( $lower, $part ) ) {
                return true;
            }
        }

        $words = preg_split( '/[^a-z0-9]+/', strtolower( (string) preg_replace( '/(?<=[a-z0-9])(?=[A-Z])/', ' ', $key ) ) ) ?: [];

        return [] !== array_intersect( $words, self::REDACTED_KEY_WORDS );
    }

    /**
     * The query for a subject's entries, newest first, narrowed by the filter.
     *
     * @since 1.0.0
     *
     * @param  Model   $subject  The subject.
     * @param  string  $filter   The filter.
     *
     * @return Builder
     */
    protected function query( Model $subject, string $filter ): Builder
    {
        $query = $subject instanceof Order
            ? OrderTimelineEntry::query()->where( 'order_id', $subject->getKey() )->orderByDesc( 'created_at' )->orderByDesc( 'id' )
            : app( ActivityLogService::class )->forSubject( $subject );

        return match ( $filter ) {
            'notes'  => $query->where( 'event_type', 'like', 'note.%' ),
            'system' => $query->where( 'event_type', 'not like', 'note.%' ),
            default  => $query,
        };
    }

    /**
     * One entry: its icon and tone, its description (or raw type and
     * payload), actor and time.
     *
     * @since 1.0.0
     *
     * @param  Model                $row      The timeline or activity-log row.
     * @param  Model                $subject  The subject.
     * @param  array<int, string>   $actors   Actor names by user id.
     *
     * @return array<string, mixed>
     */
    protected function presentEntry( Model $row, Model $subject, array $actors ): array
    {
        $type    = (string) $row->getAttribute( 'event_type' );
        $payload = (array) ( $row->getAttribute( 'payload' ) ?? [] );
        $known   = $this->describe( $type, $payload, $subject );

        $presented = [
            'icon'        => $known['icon'] ?? null,
            'tone'        => self::TONES[ $type ] ?? null,
            'description' => $known['description'] ?? null,
            'known'       => null !== $known,
        ];

        /**
         * Filters how a timeline entry is shown, so a satellite can describe,
         * icon and tone its own events.
         *
         * Return `{ icon?, tone?, description?, known? }`; a tone outside
         * success, warning, error and info is dropped.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceAdminInertia.timeline.entry
         *
         * @param  array<string, mixed>  $presented  `{ icon, tone, description, known }`.
         * @param  Model                 $row        The timeline or activity-log row.
         * @param  Model                 $subject    The subject.
         *
         * @return array<string, mixed>
         */
        $filtered = applyFilters( 'ap.ecommerceAdminInertia.timeline.entry', $presented, $row, $subject );

        if ( is_array( $filtered ) ) {
            $description = $filtered['description'] ?? null;
            $icon        = $filtered['icon'] ?? null;
            $tone        = $filtered['tone'] ?? $presented['tone'];

            $presented = [
                'icon'        => is_string( $icon ) && '' !== $icon ? $icon : $presented['icon'],
                'tone'        => in_array( $tone, self::TONE_COLORS, true ) ? $tone : null,
                'description' => is_string( $description ) && '' !== trim( $description ) ? $description : null,
                'known'       => ( $filtered['known'] ?? false ) === true || ( is_string( $description ) && '' !== trim( $description ) ),
            ];
        }

        $known    = $presented['known'] && null !== $presented['description'];
        $actorId  = $row->getAttribute( 'actor_user_id' );
        $created  = $row->getAttribute( 'created_at' );
        $rendered = null;

        if ( ! $known ) {
            $json     = json_encode( self::redactedPayload( $payload ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
            $rendered = false === $json ? '' : $json;
        }

        return [
            'id'          => (int) $row->getKey(),
            'type'        => $type,
            'icon'        => $presented['icon'] ?? 'info',
            'tone'        => $presented['tone'],
            'description' => $known ? (string) $presented['description'] : $type,
            'known'       => $known,
            'actor'       => null === $actorId ? __( 'System' ) : ( $actors[ (int) $actorId ] ?? __( 'User #:id', [ 'id' => (int) $actorId ] ) ),
            'time'        => TimePresenter::present( $created instanceof Carbon ? $created : ( null === $created ? null : Carbon::parse( (string) $created ) ) ),
            'payload'     => $rendered,
            'isNote'      => str_starts_with( $type, 'note.' ),
        ];
    }

    /**
     * The icon and description of a known event type, or null.
     *
     * @since 1.0.0
     *
     * @param  string                $type     Event type.
     * @param  array<string, mixed>  $payload  Payload.
     * @param  Model                 $subject  The subject.
     *
     * @return array{icon: string, description: string}|null
     */
    protected function describe( string $type, array $payload, Model $subject ): ?array
    {
        $currency = (string) ( $payload['currency'] ?? ( $subject instanceof Order ? $subject->currency : '' ) );
        $reason   = $this->withReason( $payload );

        $entry = match ( $type ) {
            'order.placed'            => [ 'shopping-bag', __( 'Order placed' ) . $this->amountSuffix( $payload['total'] ?? null, $currency ) ],
            'order.status_changed'    => [ 'refresh-cw', __( 'Status changed from :from to :to', [
                'from' => $this->statusLabel( $payload['from'] ?? null ),
                'to'   => $this->statusLabel( $payload['to'] ?? null ),
            ] ) . $reason ],
            'order.substatus_changed'    => [ 'tag', $this->describeSubstatus( $payload ) . $reason ],
            'order.cancelled'            => [ 'circle-x', $this->describeCancel( $payload, $currency ) ],
            'order.refunded'             => [ 'undo-2', __( 'Refunded :amount', [ 'amount' => $this->money( $payload['amount'] ?? 0, $currency ) ] ) . $reason ],
            'order.edited'               => [ 'pencil', $this->describeEdit( $payload, $currency ) ],
            'note.added'                 => [ 'message-square', $this->describeNote( $payload, true ) ],
            'note.deleted'               => [ 'trash', $this->describeNote( $payload, false ) ],
            'payment.authorized'         => [ 'credit-card', __( 'Payment of :amount authorized via :gateway', [ 'amount' => $this->money( $payload['amount'] ?? 0, $currency ), 'gateway' => (string) ( $payload['gateway'] ?? '' ) ] ) ],
            'payment.captured'           => [ 'banknote', __( 'Payment of :amount captured via :gateway', [ 'amount' => $this->money( $payload['amount'] ?? 0, $currency ), 'gateway' => (string) ( $payload['gateway'] ?? '' ) ] ) ],
            'payment.capture_failed'     => [ 'triangle-alert', __( 'Payment capture failed: :message', [ 'message' => (string) ( $payload['message'] ?? __( 'unknown error' ) ) ] ) ],
            'payment.fraud_blocked'      => [ 'shield-alert', __( 'Blocked by the fraud check (score :score)', [ 'score' => (string) ( $payload['score'] ?? '—' ) ] ) ],
            'payment.fraud_challenged'   => [ 'shield-alert', __( 'Challenged by the fraud check (score :score)', [ 'score' => (string) ( $payload['score'] ?? '—' ) ] ) ],
            'payment.action_required'    => [ 'lock', __( 'Payment action required' ) ],
            'payment.amount_mismatch'    => [ 'triangle-alert', __( 'The gateway reported :refunded but :requested was requested. Needs reconciliation.', [
                'refunded'  => $this->money( $payload['actual'] ?? null, (string) ( $payload['currency'] ?? $currency ) ),
                'requested' => $this->money( $payload['expected'] ?? null, (string) ( $payload['currency'] ?? $currency ) ),
            ] ) ],
            'refund.failed'              => [ 'triangle-alert', __( 'Refund of :amount failed: :error', [
                'amount' => $this->money( $payload['amount'] ?? null, (string) ( $payload['currency'] ?? $currency ) ),
                'error'  => (string) ( $payload['error'] ?? __( 'unknown error' ) ),
            ] ) ],
            'refund.amount_mismatch'     => [ 'triangle-alert', __( 'The gateway reported :refunded but :requested was requested. Needs reconciliation.', [
                'refunded'  => $this->money( $payload['refunded'] ?? null, (string) ( $payload['refunded_currency'] ?? $currency ) ),
                'requested' => $this->money( $payload['requested'] ?? null, (string) ( $payload['requested_currency'] ?? $currency ) ),
            ] ) ],
            'kanban.assignment_added'    => [ 'columns-3', __( 'Added to board ":board"', [ 'board' => $this->boardName( $payload ) ] ) ],
            'kanban.assignment_removed'  => [ 'columns-3', __( 'Removed from board ":board"', [ 'board' => $this->boardName( $payload ) ] ) ],
            'kanban.automation_fired'    => [ 'zap', __( 'Automation ":trigger" ran on board ":board"', [ 'trigger' => (string) ( $payload['trigger_key'] ?? '' ), 'board' => $this->boardName( $payload ) ] ) ],
            'kanban.automation_failed'   => [ 'zap-off', __( 'Automation ":trigger" failed: :error', [ 'trigger' => (string) ( $payload['trigger_key'] ?? '' ), 'error' => (string) ( $payload['error'] ?? __( 'unknown error' ) ) ] ) ],
            'kanban.order_field_updated' => [ 'zap', __( 'An automation updated the order\'s :field', [ 'field' => (string) ( $payload['field'] ?? '' ) ] ) ],
            'product.created'            => [ 'box', __( 'Product ":name" created', [ 'name' => (string) ( $payload['name'] ?? '' ) ] ) ],
            'product.updated'            => [ 'box', $this->describeChanges( __( 'Product changed' ), $payload ) ],
            'product.deleted'            => [ 'trash', __( 'Product ":name" deleted', [ 'name' => (string) ( $payload['name'] ?? '' ) ] ) ],
            'variant.created'            => [ 'layout-grid', __( 'Variant :variant added', [ 'variant' => $this->variantLabel( $payload ) ] ) ],
            'variant.updated'            => [ 'layout-grid', $this->describeChanges( __( 'Variant :variant changed', [ 'variant' => $this->variantLabel( $payload ) ] ), $payload ) ],
            'variant.deleted'            => [ 'trash', __( 'Variant :variant removed', [ 'variant' => $this->variantLabel( $payload ) ] ) ],
            'price.created'              => [ 'wallet', __( 'Price added: :amount', [ 'amount' => $this->money( $payload['amount'] ?? 0, $currency ) ] ) ],
            'price.updated'              => [ 'wallet', $this->describeChanges( __( 'Price changed' ), $payload ) ],
            'price.deleted'              => [ 'trash', __( 'Price removed: :amount', [ 'amount' => $this->money( $payload['amount'] ?? 0, $currency ) ] ) ],
            'inventory.adjusted'         => [ 'archive', $this->describeInventory( $payload ) ],
            'customer.created'           => [ 'user-plus', __( 'Customer created' ) ],
            'customer.updated'           => [ 'user', $this->describeChanges( __( 'Customer changed' ), $payload ) ],
            'customer.deleted'           => [ 'user-minus', __( 'Customer deleted' ) ],
            'address.added'              => [ 'map-pin', __( 'Address added' ) ],
            'address.updated'            => [ 'map-pin', $this->describeFields( __( 'Address changed' ), $payload ) ],
            'address.deleted'            => [ 'trash', __( 'Address deleted' ) ],
            'promotion.created'          => [ 'megaphone', __( 'Promotion ":name" created', [ 'name' => (string) ( $payload['name'] ?? '' ) ] ) ],
            'promotion.updated'          => [ 'megaphone', $this->describeChanges( __( 'Promotion changed' ), $payload ) ],
            'promotion.deleted'          => [ 'trash', __( 'Promotion ":name" deleted', [ 'name' => (string) ( $payload['name'] ?? '' ) ] ) ],
            'coupon.created'             => [ 'ticket', __( 'Coupon :code added', [ 'code' => (string) ( $payload['code'] ?? '' ) ] ) ],
            'coupon.updated'             => [ 'ticket', $this->describeChanges( __( 'Coupon :code changed', [ 'code' => (string) ( $payload['code'] ?? '' ) ] ), $payload ) ],
            'coupon.deleted'             => [ 'trash', __( 'Coupon :code removed', [ 'code' => (string) ( $payload['code'] ?? '' ) ] ) ],
            'coupons.generated'          => [ 'star', trans_choice( ':count coupon code generated|:count coupon codes generated', (int) ( $payload['count'] ?? 0 ), [ 'count' => (int) ( $payload['count'] ?? 0 ) ] ) ],
            default                      => null,
        };

        return null === $entry ? null : [ 'icon' => $entry[0], 'description' => $entry[1] ];
    }

    /**
     * Loads the board and sub-status names the entries refer to.
     *
     * @since 1.0.0
     *
     * @param  array<int, Model>  $rows  Entries.
     *
     * @return void
     */
    protected function loadLookups( array $rows ): void
    {
        $boardIds     = [];
        $substatusIds = [];

        foreach ( $rows as $row ) {
            $payload = (array) ( $row->getAttribute( 'payload' ) ?? [] );

            foreach ( [ 'board_id' ] as $key ) {
                if ( isset( $payload[ $key ] ) && is_numeric( $payload[ $key ] ) ) {
                    $boardIds[] = (int) $payload[ $key ];
                }
            }

            foreach ( [ 'from_id', 'to_id', 'substatus_id' ] as $key ) {
                if ( isset( $payload[ $key ] ) && is_numeric( $payload[ $key ] ) ) {
                    $substatusIds[] = (int) $payload[ $key ];
                }
            }
        }

        $this->lookups = [
            'boards'      => [] === $boardIds ? [] : KanbanBoard::query()->whereIn( 'id', array_unique( $boardIds ) )->pluck( 'name', 'id' )->map( static fn ( mixed $name ): string => (string) $name )->all(),
            'substatuses' => [] === $substatusIds ? [] : OrderSubstatus::query()->whereIn( 'id', array_unique( $substatusIds ) )->pluck( 'label', 'id' )->map( static fn ( mixed $label ): string => (string) $label )->all(),
        ];
    }

    /**
     * Actor names by user id, from the host's user model.
     *
     * @since 1.0.0
     *
     * @param  array<int, int>  $ids  User ids.
     *
     * @return array<int, string>
     */
    protected function actorNames( array $ids ): array
    {
        return UserNames::for( $ids );
    }

    /**
     * ` — reason` when the payload carries one.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $payload  Payload.
     *
     * @return string
     */
    protected function withReason( array $payload ): string
    {
        $reason = $payload['reason'] ?? null;

        return is_string( $reason ) && '' !== trim( $reason ) ? ' — ' . __( 'Reason: :reason', [ 'reason' => trim( $reason ) ] ) : '';
    }

    /**
     * Formats minor units, or an empty string without a currency.
     *
     * @since 1.0.0
     *
     * @param  mixed   $amount    Minor units.
     * @param  string  $currency  Currency.
     *
     * @return string
     */
    protected function money( mixed $amount, string $currency ): string
    {
        if ( ! is_numeric( $amount ) ) {
            return '—';
        }

        if ( 3 !== strlen( $currency ) ) {
            return (string) (int) $amount;
        }

        try {
            return MoneyFormatter::format( (int) $amount, strtoupper( $currency ) );
        } catch ( Throwable ) {
            return (int) $amount . ' ' . strtoupper( $currency );
        }
    }

    /**
     * `: amount` when there is one.
     *
     * @since 1.0.0
     *
     * @param  mixed   $amount    Minor units.
     * @param  string  $currency  Currency.
     *
     * @return string
     */
    protected function amountSuffix( mixed $amount, string $currency ): string
    {
        return is_numeric( $amount ) ? ' — ' . $this->money( $amount, $currency ) : '';
    }

    /**
     * A system status label.
     *
     * @since 1.0.0
     *
     * @param  mixed  $status  Status value.
     *
     * @return string
     */
    protected function statusLabel( mixed $status ): string
    {
        return is_string( $status ) && '' !== $status ? StatusPresenter::present( 'system', $status )['label'] : '—';
    }

    /**
     * A sub-status change.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $payload  Payload.
     *
     * @return string
     */
    protected function describeSubstatus( array $payload ): string
    {
        $to   = $this->substatusLabel( $payload['to_id'] ?? null, $payload['to_key'] ?? null );
        $from = $this->substatusLabel( $payload['from_id'] ?? null, $payload['from_key'] ?? null );

        $text = null === $from
            ? __( 'Sub-status set to ":to"', [ 'to' => $to ?? '—' ] )
            : __( 'Sub-status changed from ":from" to ":to"', [ 'from' => $from, 'to' => $to ?? '—' ] );

        if ( isset( $payload['board_id'] ) && null !== $payload['board_id'] ) {
            $text .= ' ' . __( 'on board ":board"', [ 'board' => $this->boardName( $payload ) ] );
        }

        return $text;
    }

    /**
     * A sub-status label by id, falling back to its key.
     *
     * @since 1.0.0
     *
     * @param  mixed  $id   Sub-status id.
     * @param  mixed  $key  Sub-status key.
     *
     * @return string|null
     */
    protected function substatusLabel( mixed $id, mixed $key ): ?string
    {
        if ( is_numeric( $id ) && isset( $this->lookups['substatuses'][ (int) $id ] ) ) {
            return $this->lookups['substatuses'][ (int) $id ];
        }

        return is_string( $key ) && '' !== $key ? $key : null;
    }

    /**
     * A board's name, falling back to its key.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $payload  Payload.
     *
     * @return string
     */
    protected function boardName( array $payload ): string
    {
        $id = $payload['board_id'] ?? null;

        if ( is_numeric( $id ) && isset( $this->lookups['boards'][ (int) $id ] ) ) {
            return $this->lookups['boards'][ (int) $id ];
        }

        $key = $payload['board_key'] ?? null;

        return is_string( $key ) && '' !== $key ? $key : __( 'Deleted board' );
    }

    /**
     * A cancellation.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $payload   Payload.
     * @param  string                $currency  Order currency.
     *
     * @return string
     */
    protected function describeCancel( array $payload, string $currency ): string
    {
        $parts = [ __( 'Order canceled' ) . $this->withReason( $payload ) ];
        $units = array_sum( array_map( static fn ( mixed $line ): int => is_array( $line ) ? (int) ( $line['quantity'] ?? 0 ) : 0, (array) ( $payload['released'] ?? [] ) ) );

        if ( $units > 0 ) {
            $parts[] = trans_choice( ':count reserved unit released|:count reserved units released', $units, [ 'count' => $units ] );
        }

        if ( true === ( $payload['payment_voided'] ?? false ) ) {
            $parts[] = __( 'payment voided' );
        }

        if ( is_numeric( $payload['refund_owed'] ?? null ) && (int) $payload['refund_owed'] > 0 ) {
            $parts[] = __( ':amount still to refund', [ 'amount' => $this->money( $payload['refund_owed'], $currency ) ] );
        }

        return implode( '; ', $parts );
    }

    /**
     * An order edit.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $payload   Payload.
     * @param  string                $currency  Order currency.
     *
     * @return string
     */
    protected function describeEdit( array $payload, string $currency ): string
    {
        $before = $payload['totals']['before']['total_amount'] ?? null;
        $after  = $payload['totals']['after']['total_amount'] ?? null;
        $text   = __( 'Order edited' );

        if ( is_numeric( $before ) && is_numeric( $after ) && (int) $before !== (int) $after ) {
            $currency = (string) ( $payload['totals']['after']['currency'] ?? $currency );
            $text .= ' — ' . __( 'total :before → :after', [ 'before' => $this->money( $before, $currency ), 'after' => $this->money( $after, $currency ) ] );
        }

        return $text . $this->withReason( $payload );
    }

    /**
     * A note added or deleted.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $payload  Payload.
     * @param  bool                  $added    Added (else deleted).
     *
     * @return string
     */
    protected function describeNote( array $payload, bool $added ): string
    {
        $excerpt = is_string( $payload['excerpt'] ?? null ) ? (string) $payload['excerpt'] : '';

        if ( ! $added ) {
            return '' === $excerpt ? __( 'Note deleted' ) : __( 'Note deleted: ":excerpt"', [ 'excerpt' => $excerpt ] );
        }

        $text = '' === $excerpt ? __( 'Note added' ) : __( 'Note added: ":excerpt"', [ 'excerpt' => $excerpt ] );

        return true === ( $payload['is_customer_visible'] ?? false ) ? $text . ' ' . __( '(visible to the customer)' ) : $text;
    }

    /**
     * An update, listing the changed fields.
     *
     * @since 1.0.0
     *
     * @param  string                $prefix   What changed.
     * @param  array<string, mixed>  $payload  Payload with `changes`.
     *
     * @return string
     */
    protected function describeChanges( string $prefix, array $payload ): string
    {
        $fields = array_map(
            static fn ( int|string $field ): string => str_replace( '_', ' ', (string) $field ),
            array_keys( (array) ( $payload['changes'] ?? [] ) ),
        );

        return [] === $fields ? $prefix : __( ':what: :fields', [ 'what' => $prefix, 'fields' => implode( ', ', $fields ) ] );
    }

    /**
     * A prefix plus the changed field names from a `fields` list payload.
     *
     * @since 1.0.0
     *
     * @param  string                $prefix   What changed.
     * @param  array<string, mixed>  $payload  Payload.
     *
     * @return string
     */
    protected function describeFields( string $prefix, array $payload ): string
    {
        $fields = array_map(
            static fn ( mixed $field ): string => str_replace( '_', ' ', (string) $field ),
            array_filter( (array) ( $payload['fields'] ?? [] ), 'is_scalar' ),
        );

        return [] === $fields ? $prefix : __( ':what: :fields', [ 'what' => $prefix, 'fields' => implode( ', ', $fields ) ] );
    }

    /**
     * A variant's label: its SKU, name, or id.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $payload  Payload.
     *
     * @return string
     */
    protected function variantLabel( array $payload ): string
    {
        foreach ( [ 'sku', 'name' ] as $key ) {
            if ( is_string( $payload[ $key ] ?? null ) && '' !== $payload[ $key ] ) {
                return (string) $payload[ $key ];
            }
        }

        return '#' . (int) ( $payload['variant_id'] ?? 0 );
    }

    /**
     * A stock adjustment.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $payload  Payload.
     *
     * @return string
     */
    protected function describeInventory( array $payload ): string
    {
        $delta = (int) ( $payload['delta'] ?? 0 );
        $after = $payload['quantity_on_hand']['after'] ?? null;

        $text = $delta >= 0
            ? trans_choice( 'Stock increased by :count|Stock increased by :count', $delta, [ 'count' => $delta ] )
            : trans_choice( 'Stock decreased by :count|Stock decreased by :count', abs( $delta ), [ 'count' => abs( $delta ) ] );

        if ( is_numeric( $after ) ) {
            $text .= ' ' . __( '(now :count on hand)', [ 'count' => (int) $after ] );
        }

        return $text;
    }
}
