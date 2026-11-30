<?php

/**
 * Promotions list and form controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\Ecommerce\Models\PromotionAction;
use ArtisanPackUI\Ecommerce\Models\PromotionCondition;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Promotions\SavePromotionRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Promotions\PromotionPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\RuleBuilder;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use ArtisanPackUI\EcommerceAdminInertia\Tables\PromotionsTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The promotions list (`EcommerceAdmin/Promotions/Index`) and the promotion
 * form (`EcommerceAdmin/Promotions/Form`), ported from
 * ecommerce-admin-livewire's `Promotions\Index` and `Promotions\Form`.
 *
 * The form posts its details and its rule rows together
 * (`rules[conditions|actions][] = { type, config }`); the promotion and its
 * rules are saved in one transaction. The engine evaluates conditions and
 * actions in id order, so saving replaces the rows in the order posted. While
 * the rows are edited, the client asks `promotions.rules.summary` (JSON) for
 * the plain-language summary.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class PromotionsController extends Controller
{
    use AuthorizesEcommerce;
    use HandlesResourceTable;

    /**
     * The promotions list.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $this->authorizeEcommerce( 'viewAny', Promotion::class );

        return Inertia::render( Pages::PROMOTIONS_INDEX, [
            'table'     => $this->resourceTable( $request )->props( TableState::fromRequest( $request ) ),
            'createUrl' => AdminRoutes::has( 'promotions.create' ) && $this->canEcommerce( 'create', Promotion::class )
                ? AdminRoutes::url( 'promotions.create' )
                : null,
        ] );
    }

    /**
     * The new promotion form.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function create( Request $request ): Response
    {
        $this->authorizeEcommerce( 'create', Promotion::class );

        return Inertia::render( Pages::PROMOTIONS_FORM, ( new PromotionPresenter( null, $request->user() ) )->props( PromotionPresenter::queryString( 'tab', 'details' ) ) );
    }

    /**
     * A promotion's form.
     *
     * A missing promotion is a 404 only for users who may list promotions;
     * anyone else gets a 403, so ids can't be probed. Users who may view but
     * not update it get the form read-only.
     *
     * @since 1.0.0
     *
     * @param  Request  $request    The request.
     * @param  string   $promotion  The promotion id.
     *
     * @return Response
     */
    public function edit( Request $request, string $promotion ): Response
    {
        $model = Promotion::query()->find( (int) $promotion );

        if ( null === $model ) {
            $this->authorizeEcommerce( 'viewAny', Promotion::class );

            abort( 404 );
        }

        $this->authorizeEcommerce( 'view', $model );

        return Inertia::render( Pages::PROMOTIONS_FORM, ( new PromotionPresenter( $model, $request->user() ) )->props( PromotionPresenter::queryString( 'tab', 'details' ) ) );
    }

    /**
     * Creates a promotion with its rules and goes to its edit page.
     *
     * @since 1.0.0
     *
     * @param  SavePromotionRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function store( SavePromotionRequest $request ): RedirectResponse
    {
        $saved = $this->save( $request, null );

        Toasts::success( __( 'Promotion created.' ) );

        return AdminRoutes::has( 'promotions.edit' )
            ? redirect( AdminRoutes::url( 'promotions.edit', [ 'promotion' => $saved->id ] ), 303 )
            : back( 303 );
    }

    /**
     * Saves a promotion and its rules.
     *
     * @since 1.0.0
     *
     * @param  SavePromotionRequest  $request    The request.
     * @param  string                $promotion  The promotion id.
     *
     * @return RedirectResponse
     */
    public function update( SavePromotionRequest $request, string $promotion ): RedirectResponse
    {
        $model = $request->promotion();

        abort_if( null === $model, 404 );

        $this->save( $request, $model );

        Toasts::success( __( 'Promotion saved.' ) );

        return back( 303 );
    }

    /**
     * The plain-language summary of unsaved rule rows, and each row's
     * description (JSON), for users who may create or change promotions.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: `rules`.
     *
     * @return JsonResponse
     */
    public function summary( Request $request ): JsonResponse
    {
        $user = $request->user();

        if ( ! Authorization::allows( $user, 'promotion.create' ) && ! Authorization::allows( $user, 'promotion.update' ) ) {
            $this->denyEcommerce();
        }

        return new JsonResponse( RuleBuilder::preview( PromotionPresenter::ruleLists(), $request->input( 'rules' ) ) );
    }

    /**
     * The promotions table.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return ResourceTable
     */
    protected function resourceTable( Request $request ): ResourceTable
    {
        return new PromotionsTable();
    }

    /**
     * Validates the rule rows, then saves the promotion and replaces its
     * rules in one transaction.
     *
     * @since 1.0.0
     *
     * @param  SavePromotionRequest  $request    The validated request.
     * @param  Promotion|null        $promotion  The promotion; null to create.
     *
     * @return Promotion
     */
    private function save( SavePromotionRequest $request, ?Promotion $promotion ): Promotion
    {
        $rules = RuleBuilder::validate( $request->input( 'rules' ), PromotionPresenter::ruleLists() );
        $data  = $request->promotionData();

        return DB::transaction( static function () use ( $promotion, $rules, $data ): Promotion {
            $model = $promotion ?? new Promotion();

            $model->fill( $data )->save();

            PromotionCondition::query()->where( 'promotion_id', $model->id )->delete();
            PromotionAction::query()->where( 'promotion_id', $model->id )->delete();

            foreach ( $rules['conditions'] as $row ) {
                PromotionCondition::query()->create( [ 'promotion_id' => $model->id, 'type' => $row['type'], 'config' => $row['config'] ] );
            }

            foreach ( $rules['actions'] as $row ) {
                PromotionAction::query()->create( [ 'promotion_id' => $model->id, 'type' => $row['type'], 'config' => $row['config'] ] );
            }

            return $model;
        } );
    }
}
