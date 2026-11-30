<?php

/**
 * Notes controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderNote;
use ArtisanPackUI\Ecommerce\Services\CustomerNoteService;
use ArtisanPackUI\Ecommerce\Services\OrderNoteService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\StoreNoteRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\NotesPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\Subjects;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Adds and deletes the notes of an order or customer.
 *
 * Both need `view` and `update` on the subject, as in ecommerce-admin-livewire,
 * and send the user back to the page, whose notes and timeline reload with it.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class NotesController extends Controller
{
    /**
     * Adds a note (`POST notes/{subjectType}/{subject}`).
     *
     * @since 1.0.0
     *
     * @param  StoreNoteRequest  $request      The request.
     * @param  string            $subjectType  `order` or `customer`.
     * @param  string            $subject      The subject's id.
     *
     * @throws ValidationException When the engine refuses the note.
     *
     * @return RedirectResponse
     */
    public function store( StoreNoteRequest $request, string $subjectType, string $subject ): RedirectResponse
    {
        $model = $this->subject( $request, $subjectType, $subject );
        $body  = trim( (string) $request->validated( 'body' ) );

        try {
            $model instanceof Order
                ? app( OrderNoteService::class )->add( $model, $body, $this->actorId( $request ), $request->boolean( 'is_customer_visible' ) )
                : app( CustomerNoteService::class )->add( $model, $body, $this->actorId( $request ) );
        } catch ( InvalidArgumentException $exception ) {
            throw ValidationException::withMessages( [ 'body' => $exception->getMessage() ] );
        }

        Toasts::success( __( 'Note added.' ) );

        return back( 303 );
    }

    /**
     * Deletes a note (`DELETE notes/{subjectType}/{subject}/{note}`).
     *
     * Only a note of this subject: another subject's id, or a note already
     * gone, changes nothing and says so.
     *
     * @since 1.0.0
     *
     * @param  Request  $request      The request.
     * @param  string   $subjectType  `order` or `customer`.
     * @param  string   $subject      The subject's id.
     * @param  string   $note         The note's id.
     *
     * @return RedirectResponse
     */
    public function destroy( Request $request, string $subjectType, string $subject, string $note ): RedirectResponse
    {
        $model = $this->subject( $request, $subjectType, $subject );
        $found = NotesPresenter::query( $model )->whereKey( (int) $note )->first();

        if ( null === $found ) {
            Toasts::warning( __( 'That note no longer exists.' ) );

            return back( 303 );
        }

        $found instanceof OrderNote
            ? app( OrderNoteService::class )->delete( $found, $this->actorId( $request ) )
            : app( CustomerNoteService::class )->delete( $found, $this->actorId( $request ) );

        Toasts::success( __( 'Note deleted.' ) );

        return back( 303 );
    }

    /**
     * The subject, after checking the user may view and update it.
     *
     * @since 1.0.0
     *
     * @param  Request  $request      The request.
     * @param  string   $subjectType  The subject type.
     * @param  string   $subject      The subject's id.
     *
     * @return Model
     */
    private function subject( Request $request, string $subjectType, string $subject ): Model
    {
        $model = Subjects::find( $subjectType, $subject, NotesPresenter::SUBJECTS );
        $gate  = Gate::forUser( $request->user() );

        if ( ! $gate->allows( 'view', $model ) || ! $gate->allows( 'update', $model ) ) {
            abort( 403, __( 'You are not allowed to do that.' ) );
        }

        return $model;
    }

    /**
     * The acting user's id.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return int|null
     */
    private function actorId( Request $request ): ?int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_numeric( $id ) ? (int) $id : null;
    }
}
