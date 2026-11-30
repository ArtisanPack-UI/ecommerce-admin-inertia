<?php

/**
 * Notes presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerNote;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderNote;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Subjects;
use ArtisanPackUI\EcommerceAdminInertia\Support\UserNames;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * The internal notes of an order or customer (spec §7.7).
 *
 * The Inertia counterpart of ecommerce-admin-livewire's `Notes` component.
 * A detail page embeds {@see self::present()} as a prop; the note form posts
 * to `notes.store` and each note's delete button sends `notes.destroy`, both
 * of which send the user back to the page.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class NotesPresenter
{
    /**
     * The models notes attach to.
     *
     * @since 1.0.0
     *
     * @var array<int, class-string<Model>>
     */
    public const SUBJECTS = [ Order::class, Customer::class ];

    /**
     * The longest note accepted.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_LENGTH = 5000;

    /**
     * The notes prop (typed as `NotesProps` in `-core`).
     *
     * The caller authorizes `view` on the subject.
     *
     * @since 1.0.0
     *
     * @param  Model                 $subject  An order or customer.
     * @param  Authenticatable|null  $user     The user.
     *
     * @throws InvalidArgumentException For an unsupported subject.
     *
     * @return array<string, mixed>
     */
    public static function present( Model $subject, ?Authenticatable $user ): array
    {
        if ( ! in_array( $subject::class, self::SUBJECTS, true ) ) {
            throw new InvalidArgumentException( sprintf( 'Notes cannot be attached to a %s.', $subject::class ) );
        }

        $type    = (string) Subjects::typeOf( $subject );
        $canEdit = self::canEdit( $subject, $user );
        $notes   = self::query( $subject )->orderByDesc( 'created_at' )->orderByDesc( 'id' )->get();
        $authors = UserNames::for( $notes->pluck( 'author_user_id' )->all() );

        return [
            'subject'   => [ 'type' => $type, 'id' => (int) $subject->getKey() ],
            'isOrder'   => $subject instanceof Order,
            'canAdd'    => $canEdit,
            'maxLength' => self::MAX_LENGTH,
            'storeUrl'  => $canEdit && AdminRoutes::has( 'notes.store' ) ? AdminRoutes::url( 'notes.store', [ 'subjectType' => $type, 'subject' => $subject->getKey() ] ) : null,
            'notes'     => $notes->map( static fn ( Model $note ): array => [
                'id'        => (int) $note->getKey(),
                'body'      => (string) $note->getAttribute( 'body' ),
                'author'    => UserNames::label( null === $note->getAttribute( 'author_user_id' ) ? null : (int) $note->getAttribute( 'author_user_id' ), $authors ),
                'time'      => TimePresenter::present( $note->getAttribute( 'created_at' ) ),
                'visible'   => $note instanceof OrderNote && (bool) $note->getAttribute( 'is_customer_visible' ),
                'canDelete' => $canEdit,
                'deleteUrl' => $canEdit && AdminRoutes::has( 'notes.destroy' )
                    ? AdminRoutes::url( 'notes.destroy', [ 'subjectType' => $type, 'subject' => $subject->getKey(), 'note' => $note->getKey() ] )
                    : null,
            ] )->all(),
        ];
    }

    /**
     * Whether the user may add and delete the subject's notes (`update` on it).
     *
     * @since 1.0.0
     *
     * @param  Model                 $subject  The subject.
     * @param  Authenticatable|null  $user     The user.
     *
     * @return bool
     */
    public static function canEdit( Model $subject, ?Authenticatable $user ): bool
    {
        return Gate::forUser( $user )->allows( 'update', $subject );
    }

    /**
     * The subject's notes.
     *
     * @since 1.0.0
     *
     * @param  Model  $subject  An order or customer.
     *
     * @return Builder
     */
    public static function query( Model $subject ): Builder
    {
        return $subject instanceof Order
            ? OrderNote::query()->where( 'order_id', $subject->getKey() )
            : CustomerNote::query()->where( 'customer_id', $subject->getKey() );
    }
}
