<?php

/**
 * Kanban boards controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Kanban\OrderConditionEvaluator;
use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\KanbanBoards\StoreKanbanBoardRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\KanbanBoards\UpdateKanbanBoardRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\KanbanBoards\BoardPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\KanbanBoards\BoardsPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\KanbanBoards;
use ArtisanPackUI\EcommerceAdminInertia\Support\RuleBuilder;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The kanban boards list (`EcommerceAdmin/KanbanBoards/Index`) and a
 * board's page (`EcommerceAdmin/KanbanBoards/Edit`), ported from
 * ecommerce-admin-livewire's `KanbanBoards\Index` and `KanbanBoards\Edit`
 * (spec §7.10).
 *
 * - Exactly one board is the default. The first board is the default; a
 *   board becomes the default with "Make default" (switched-on boards
 *   only), which takes the flag from the old one; deleting the default
 *   hands the flag to the next switched-on board.
 * - Reordering is "move up" / "move down", the order routing walks the
 *   boards in.
 * - A board's key is permanent.
 * - Deleting first asks `deletion` (JSON) for what the confirmation shows
 *   and its action token.
 *
 * A board's columns and automations are in {@see KanbanColumnsController}
 * and {@see KanbanAutomationsController}.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class KanbanBoardsController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * The boards list.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $this->authorizeEcommerce( 'viewAny', KanbanBoard::class );

        return Inertia::render( Pages::KANBAN_BOARDS_INDEX, BoardsPresenter::present( $request->user() ) );
    }

    /**
     * Creates a board and goes to its page.
     *
     * The first board is always the default, so it must be switched on.
     *
     * @since 1.0.0
     *
     * @param  StoreKanbanBoardRequest  $request  The request.
     *
     * @throws ValidationException When a default board would be switched off.
     *
     * @return RedirectResponse
     */
    public function store( StoreKanbanBoardRequest $request ): RedirectResponse
    {
        $isActive    = $request->boolean( 'is_active' );
        $makeDefault = $request->boolean( 'is_default' ) || ! KanbanBoard::query()->exists();

        if ( $makeDefault && ! $isActive ) {
            throw ValidationException::withMessages( [ 'is_active' => __( 'The default board must be switched on.' ) ] );
        }

        $description = (string) $request->validated( 'description' );

        $board = DB::transaction( static function () use ( $request, $description, $isActive, $makeDefault ): KanbanBoard {
            $board = KanbanBoard::query()->create( [
                'name'          => (string) $request->validated( 'name' ),
                'key'           => (string) $request->validated( 'key' ),
                'description'   => '' === $description ? null : $description,
                'routing_rules' => [],
                'is_active'     => $isActive,
                'is_default'    => false,
                'position'      => (int) KanbanBoard::query()->max( 'position' ) + 1,
                'settings'      => [],
            ] );

            if ( $makeDefault ) {
                KanbanBoards::makeDefault( $board );
            }

            KanbanBoards::ensureDefault();

            return $board;
        } );

        Toasts::success( __( 'Board ":name" created. Add its columns next.', [ 'name' => $board->name ] ) );

        return AdminRoutes::has( 'kanban-boards.edit' )
            ? redirect( AdminRoutes::url( 'kanban-boards.edit', [ 'board' => $board->id ] ), 303 )
            : back( 303 );
    }

    /**
     * A board's page: its details and routing rules, with its columns and
     * automations. `?automation=new` or `?automation={id}` opens the
     * automation drawer (the kanban satellite links here).
     *
     * A missing board is a 404 only for users who may list boards; anyone
     * else gets a 403, so ids can't be probed. Users who may view but not
     * update it get the page read-only.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $board    The board id.
     *
     * @return Response
     */
    public function edit( Request $request, string $board ): Response
    {
        $model = KanbanBoard::query()->find( (int) $board );

        if ( null === $model ) {
            $this->authorizeEcommerce( 'viewAny', KanbanBoard::class );

            abort( 404 );
        }

        $this->authorizeEcommerce( 'view', $model );

        return Inertia::render( Pages::KANBAN_BOARDS_EDIT, BoardPresenter::present( $model, $request->user(), $request->query( 'automation' ) ) );
    }

    /**
     * Saves a board's details and routing rules.
     *
     * Routing rules stored with `any` / `not` nesting are kept unless the
     * form posts `replace_complex_rules`; otherwise the posted rules replace
     * the stored ones. The default board must stay switched on.
     *
     * @since 1.0.0
     *
     * @param  UpdateKanbanBoardRequest  $request  The request.
     *
     * @throws ValidationException When the board or its rules are invalid.
     *
     * @return RedirectResponse
     */
    public function update( UpdateKanbanBoardRequest $request ): RedirectResponse
    {
        $board = $request->board();

        abort_if( null === $board, 404 );

        $isActive    = $request->boolean( 'is_active' );
        $makeDefault = $request->boolean( 'is_default' );

        if ( ( $board->is_default || $makeDefault ) && ! $isActive ) {
            throw self::inactiveDefault();
        }

        $keepStored = null === KanbanBoards::flattenConditions( $board->routing_rules ?? [] ) && ! $request->boolean( 'replace_complex_rules' );
        $routing    = $keepStored
            ? (array) $board->routing_rules
            : RuleBuilder::validate( $request->input( 'rules' ), BoardPresenter::routingRuleLists() )['conditions'];
        $error      = app( OrderConditionEvaluator::class )->validate( $routing );

        if ( null !== $error ) {
            throw ValidationException::withMessages( [ 'rules.conditions' => $error ] );
        }

        $description = (string) $request->validated( 'description' );

        DB::transaction( static function () use ( $board, $request, $description, $isActive, $routing, $makeDefault ): void {
            // Re-check on the locked row: the board may have been made the
            // default since it was read, and the default must stay on.
            $locked = KanbanBoard::query()->whereKey( $board->id )->lockForUpdate()->first();

            if ( null !== $locked && $locked->is_default && ! $isActive ) {
                throw self::inactiveDefault();
            }

            $board->is_default = (bool) ( $locked->is_default ?? $board->is_default );

            $board->fill( [
                'name'          => (string) $request->validated( 'name' ),
                'description'   => '' === $description ? null : $description,
                'is_active'     => $isActive,
                'routing_rules' => $routing,
            ] )->save();

            if ( $makeDefault && ! $board->is_default ) {
                KanbanBoards::makeDefault( $board );
            }

            KanbanBoards::ensureDefault();
        } );

        Toasts::success( __( 'Board ":name" saved.', [ 'name' => $board->name ] ) );

        return back( 303 );
    }

    /**
     * Makes a switched-on board the default.
     *
     * @since 1.0.0
     *
     * @param  string  $board  The board id.
     *
     * @return RedirectResponse
     */
    public function makeDefault( string $board ): RedirectResponse
    {
        $model = $this->find( 'update', $board );

        if ( null === $model ) {
            return back( 303 );
        }

        // Re-check on the locked row: the board may have been switched off
        // since it was read, and the default must stay on.
        $promoted = DB::transaction( static function () use ( $model ): bool {
            $locked = KanbanBoard::query()->whereKey( $model->id )->lockForUpdate()->first();

            if ( null === $locked || ! $locked->is_active ) {
                return false;
            }

            KanbanBoards::makeDefault( $model );

            return true;
        } );

        if ( ! $promoted ) {
            Toasts::error( __( 'The board was not made the default.' ), __( 'Switch the board on first: the default board must be active.' ) );

            return back( 303 );
        }

        Toasts::success( __( '":name" is now the default board.', [ 'name' => $model->name ] ) );

        return back( 303 );
    }

    /**
     * Moves a board one place up (`direction` -1) or down (1) in routing
     * order. Both boards that change places must be updatable.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: `direction`.
     * @param  string   $board    The board id.
     *
     * @return RedirectResponse
     */
    public function move( Request $request, string $board ): RedirectResponse
    {
        $model = $this->find( 'update', $board );

        if ( null === $model ) {
            return back( 303 );
        }

        $offset = (int) $request->input( 'direction' );
        $ids    = KanbanBoard::query()->orderBy( 'position' )->orderBy( 'id' )->pluck( 'id' )
            ->map( static fn ( mixed $id ): int => (int) $id )
            ->all();
        $order  = KanbanBoards::swap( $ids, (int) $model->id, $offset );

        if ( null === $order ) {
            return back( 303 );
        }

        $neighbour = KanbanBoard::query()->find( $ids[ (int) array_search( (int) $model->id, $ids, true ) + $offset ] );

        if ( null !== $neighbour ) {
            $this->authorizeEcommerce( 'update', $neighbour );
        }

        KanbanBoards::writePositions( KanbanBoard::class, $order );

        return back( 303 );
    }

    /**
     * What the delete confirmation shows, with its action token.
     *
     * @since 1.0.0
     *
     * @param  string  $board  The board id.
     *
     * @return JsonResponse
     */
    public function deletion( string $board ): JsonResponse
    {
        $model = $this->find( 'delete', $board );

        abort_if( null === $model, 404 );

        return new JsonResponse( BoardsPresenter::deletion( $model ) );
    }

    /**
     * Deletes a board, once per action token. Its columns, automations and
     * cards go with it; the orders stay. The default flag passes to the
     * next switched-on board; the default can't be deleted while every
     * other board is switched off.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: `token`.
     * @param  string   $board    The board id.
     *
     * @return RedirectResponse
     */
    public function destroy( Request $request, string $board ): RedirectResponse
    {
        $model = $this->find( 'delete', $board );

        if ( null === $model ) {
            return back( 303 );
        }

        if ( KanbanBoards::deleteLeavesNoActiveDefault( $model ) ) {
            Toasts::error( __( 'The default board can\'t be deleted yet.' ), __( 'Switch on another board first, so it can become the default.' ) );

            return back( 303 );
        }

        $name = (string) $model->name;

        try {
            $deleted = ActionGuard::run( (string) $request->input( 'token' ), BoardsPresenter::TOKEN_CONTEXT, 'delete', static fn (): bool => DB::transaction( static function () use ( $model ): bool {
                // Re-check with every board locked: another board may have
                // been switched off since the check above. A refusal throws,
                // which releases the token for a retry.
                $locked = KanbanBoard::query()->orderBy( 'id' )->lockForUpdate()->get()->firstWhere( 'id', $model->id );

                if ( null !== $locked && KanbanBoards::deleteLeavesNoActiveDefault( $locked ) ) {
                    throw new DomainException( 'no-active-successor' );
                }

                $model->delete();
                KanbanBoards::ensureDefault();

                return true;
            } ), $model );
        } catch ( DomainException ) {
            Toasts::error( __( 'The default board can\'t be deleted yet.' ), __( 'Switch on another board first, so it can become the default.' ) );

            return back( 303 );
        }

        if ( true === $deleted ) {
            Toasts::success( __( 'Board ":name" deleted.', [ 'name' => $name ] ) );
        }

        return back( 303 );
    }

    /**
     * The plain-language summary of unsaved routing rules or automation
     * conditions, and each row's description (JSON), for users who may
     * change boards.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: `rules`.
     *
     * @return JsonResponse
     */
    public function summary( Request $request ): JsonResponse
    {
        if ( ! Authorization::allows( $request->user(), 'kanbanBoard.update' ) ) {
            $this->denyEcommerce();
        }

        return new JsonResponse( RuleBuilder::preview( BoardPresenter::routingRuleLists(), $request->input( 'rules' ) ) );
    }

    /**
     * The refusal to switch off the default board.
     *
     * @since 1.0.0
     *
     * @return ValidationException
     */
    private static function inactiveDefault(): ValidationException
    {
        return ValidationException::withMessages( [ 'is_active' => __( 'The default board must be switched on. Make another board the default first.' ) ] );
    }

    /**
     * A board the user may act on, or null when it's gone.
     *
     * A missing board is authorized by the `kanbanBoard.{action}` ability
     * alone, so the answer is the same 403 whether or not it exists.
     *
     * @since 1.0.0
     *
     * @param  string  $action  `update` or `delete`.
     * @param  string  $id      The board id.
     *
     * @return KanbanBoard|null
     */
    private function find( string $action, string $id ): ?KanbanBoard
    {
        $this->authorizeEcommerceAbility( 'kanbanBoard.' . $action );

        $board = KanbanBoard::query()->find( (int) $id );

        if ( null !== $board ) {
            $this->authorizeEcommerce( $action, $board );
        }

        return $board;
    }
}
