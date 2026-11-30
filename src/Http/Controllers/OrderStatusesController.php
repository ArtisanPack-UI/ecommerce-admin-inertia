<?php

/**
 * Order statuses (sub-statuses) controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Exceptions\OrderSubstatusWriteException;
use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use ArtisanPackUI\Ecommerce\Services\OrderSubstatusService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\OrderStatuses\SaveOrderSubstatusRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders\OrderStatusesPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The order statuses manager (ecommerce-admin-livewire's
 * `OrderStatuses\Index`): sub-statuses grouped by system status, created,
 * edited, reordered and deleted through the engine's
 * `OrderSubstatusService`.
 *
 * Each write is authorized against the sub-status record (L-S6). Deleting
 * first asks `deletion` (JSON) for what the confirmation shows and its
 * action token.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class OrderStatusesController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * The manager page.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $this->authorizeEcommerce( 'viewAny', OrderSubstatus::class );

        return Inertia::render( Pages::ORDER_STATUSES_INDEX, OrderStatusesPresenter::present( $request->user() ) );
    }

    /**
     * Creates a sub-status.
     *
     * @since 1.0.0
     *
     * @param  SaveOrderSubstatusRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function store( SaveOrderSubstatusRequest $request ): RedirectResponse
    {
        $data = $this->attributes( $request );

        $data['system_status'] = (string) $request->validated( 'system_status' );

        $key = trim( (string) $request->validated( 'key' ) );

        if ( '' !== $key ) {
            $data['key'] = $key;
        }

        $substatus = $this->write( static fn (): OrderSubstatus => app( OrderSubstatusService::class )->create( $data ) );

        Toasts::success( __( 'Sub-status ":name" saved.', [ 'name' => $substatus->label ] ) );

        return back( 303 );
    }

    /**
     * Updates a sub-status. One deleted meanwhile is not recreated.
     *
     * @since 1.0.0
     *
     * @param  SaveOrderSubstatusRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function update( SaveOrderSubstatusRequest $request ): RedirectResponse
    {
        $substatus = $request->substatus();

        if ( null === $substatus ) {
            Toasts::warning( __( 'This sub-status was deleted.' ), __( 'Someone deleted it while you were editing, so your changes were not saved.' ) );

            return back( 303 );
        }

        $data  = $this->attributes( $request );
        $saved = $this->write( static fn (): OrderSubstatus => app( OrderSubstatusService::class )->update( $substatus, $data ) );

        Toasts::success( __( 'Sub-status ":name" saved.', [ 'name' => $saved->label ] ) );

        return back( 303 );
    }

    /**
     * Moves a sub-status one place up (`direction` -1) or down (1) within its status.
     *
     * @since 1.0.0
     *
     * @param  Request  $request    The request.
     * @param  string   $substatus  The sub-status id.
     *
     * @return RedirectResponse
     */
    public function move( Request $request, string $substatus ): RedirectResponse
    {
        $model = $this->find( 'update', $substatus );

        if ( null === $model ) {
            return back( 303 );
        }

        $offset = (int) $request->input( 'direction' );

        if ( ! in_array( $offset, [ -1, 1 ], true ) ) {
            return back( 303 );
        }

        $siblings = OrderSubstatus::query()
            ->where( 'system_status', $model->system_status )
            ->orderBy( 'position' )
            ->orderBy( 'id' )
            ->pluck( 'id' )
            ->map( static fn ( mixed $sibling ): int => (int) $sibling )
            ->all();

        $from = array_search( (int) $model->id, $siblings, true );
        $to   = false === $from ? false : $from + $offset;

        if ( false === $to || $to < 0 || $to >= count( $siblings ) ) {
            return back( 303 );
        }

        [ $siblings[ $from ], $siblings[ $to ] ] = [ $siblings[ $to ], $siblings[ $from ] ];

        app( OrderSubstatusService::class )->reorder( (string) $model->system_status, $siblings );

        return back( 303 );
    }

    /**
     * What the delete confirmation shows, with its action token.
     *
     * @since 1.0.0
     *
     * @param  string  $substatus  The sub-status id.
     *
     * @return JsonResponse
     */
    public function deletion( string $substatus ): JsonResponse
    {
        $model = $this->find( 'delete', $substatus );

        abort_if( null === $model, 404 );

        return new JsonResponse( OrderStatusesPresenter::deletion( $model ) );
    }

    /**
     * Deletes a sub-status, once per action token.
     *
     * @since 1.0.0
     *
     * @param  Request  $request    The request: `token`.
     * @param  string   $substatus  The sub-status id.
     *
     * @return RedirectResponse
     */
    public function destroy( Request $request, string $substatus ): RedirectResponse
    {
        $model = $this->find( 'delete', $substatus );

        if ( null === $model ) {
            return back( 303 );
        }

        $label = (string) $model->label;

        try {
            $deleted = ActionGuard::run( (string) $request->input( 'token' ), OrderStatusesPresenter::TOKEN_CONTEXT, 'delete', static function () use ( $model ): bool {
                app( OrderSubstatusService::class )->delete( $model );

                return true;
            }, $model );
        } catch ( OrderSubstatusWriteException $exception ) {
            Toasts::error( __( 'The sub-status was not deleted.' ), (string) ( $exception->errors[0]['message'] ?? $exception->getMessage() ) );

            return back( 303 );
        }

        if ( true === $deleted ) {
            Toasts::success( __( 'Sub-status ":name" deleted.', [ 'name' => $label ] ) );
        }

        return back( 303 );
    }

    /**
     * The writable attributes from a save request.
     *
     * @since 1.0.0
     *
     * @param  SaveOrderSubstatusRequest  $request  The request.
     *
     * @return array{label: string, color: string|null, icon: string|null, is_terminal: bool}
     */
    private function attributes( SaveOrderSubstatusRequest $request ): array
    {
        $color = (string) $request->validated( 'color' );
        $icon  = trim( (string) $request->validated( 'icon' ) );

        return [
            'label'       => (string) $request->validated( 'label' ),
            'color'       => '' === $color ? null : $color,
            'icon'        => '' === $icon ? null : $icon,
            'is_terminal' => $request->boolean( 'is_terminal' ),
        ];
    }

    /**
     * Runs a service write, mapping the engine's refusals onto the form's fields.
     *
     * @since 1.0.0
     *
     * @param  callable(): OrderSubstatus  $write  The write.
     *
     * @throws ValidationException When the engine refuses the write.
     *
     * @return OrderSubstatus
     */
    private function write( callable $write ): OrderSubstatus
    {
        try {
            return $write();
        } catch ( OrderSubstatusWriteException $exception ) {
            $messages = [];

            foreach ( $exception->errors as $error ) {
                $field = in_array( $error['field'] ?? null, [ 'key', 'label', 'color', 'icon' ], true ) ? $error['field'] : 'label';

                $messages[ $field ][] = (string) $error['message'];
            }

            throw ValidationException::withMessages( $messages );
        }
    }

    /**
     * A sub-status the user may act on, or null when it's gone.
     *
     * A missing record is authorized by the ability alone, so the answer is
     * the same 403 whether or not it exists.
     *
     * @since 1.0.0
     *
     * @param  string  $action  `update` or `delete`.
     * @param  string  $id      The sub-status id.
     *
     * @return OrderSubstatus|null
     */
    private function find( string $action, string $id ): ?OrderSubstatus
    {
        $substatus = OrderSubstatus::query()->find( (int) $id );

        null === $substatus
            ? $this->authorizeEcommerceAbility( 'orderSubstatus.' . $action )
            : $this->authorizeEcommerce( $action, $substatus );

        return $substatus;
    }
}
