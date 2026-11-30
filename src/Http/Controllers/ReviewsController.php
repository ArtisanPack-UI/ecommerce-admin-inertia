<?php

/**
 * Reviews moderation controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\ProductReview;
use ArtisanPackUI\Ecommerce\Services\ReviewService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\BulkActionRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog\ModerateReviewRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog\RejectReviewRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Catalog\ReviewsPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\NavBadges;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use ArtisanPackUI\EcommerceAdminInertia\Tables\Catalog\ReviewsTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The reviews moderation list (`EcommerceAdmin/Reviews/Index`, spec §7.7):
 * read a review in the drawer (`GET reviews/{review}`, JSON), approve,
 * reject, mark as spam or send back to pending one at a time or in bulk,
 * delete and export.
 *
 * The list opens on pending reviews ({@see ReviewsTable::ANY_STATUS} lists
 * every status).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class ReviewsController extends Controller
{
    use AuthorizesEcommerce;
    use HandlesResourceTable {
        bulk as protected runResourceBulk;
        export as protected runResourceExport;
    }

    /**
     * The reviews list.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $this->authorizeEcommerce( 'viewAny', ProductReview::class );
        $this->defaultToPending( $request );

        $user = $request->user();

        return Inertia::render( Pages::REVIEWS_INDEX, [
            'table'         => $this->resourceTable( $request )->props( TableState::fromRequest( $request ) ),
            'canView'       => Authorization::allows( $user, 'review.view' ),
            'canModerate'   => Authorization::allows( $user, 'review.moderate' ),
            'canDelete'     => Authorization::allows( $user, 'review.delete' ),
            'statusFilter'  => [
                'default' => ProductReview::STATUS_PENDING,
                'any'     => ReviewsTable::ANY_STATUS,
            ],
        ] );
    }

    /**
     * A review's drawer (JSON).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $review   The review id.
     *
     * @return JsonResponse
     */
    public function show( Request $request, string $review ): JsonResponse
    {
        $this->authorizeEcommerce( 'viewAny', ProductReview::class );

        $model = ProductReview::query()->with( [ 'product:id,name', 'order:id,order_number', 'media' ] )->find( (int) $review );

        if ( null === $model ) {
            $this->authorizeEcommerceAbility( 'review.view' );

            abort( 404 );
        }

        $this->authorizeEcommerce( 'view', $model );

        $user = $request->user();

        return new JsonResponse( ReviewsPresenter::detail(
            $model,
            Authorization::allows( $user, 'review.moderate' ),
            Authorization::allows( $user, 'review.delete' ),
        ) );
    }

    /**
     * Approves a review, marks it as spam, or sends it back to pending.
     *
     * @since 1.0.0
     *
     * @param  ModerateReviewRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function moderate( ModerateReviewRequest $request ): RedirectResponse
    {
        $review = $request->review();

        if ( null === $review ) {
            return back( 303 );
        }

        $action = (string) $request->validated( 'action' );

        app( ReviewService::class )->moderate( $review, ReviewsPresenter::MODERATIONS[ $action ], null, $this->actorId() );

        NavBadges::flush();
        Toasts::success( ReviewsTable::message( $action, 1 ) );

        return back( 303 );
    }

    /**
     * Rejects a review, with an optional reason.
     *
     * @since 1.0.0
     *
     * @param  RejectReviewRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function reject( RejectReviewRequest $request ): RedirectResponse
    {
        $review = $request->review();

        if ( null === $review ) {
            return back( 303 );
        }

        app( ReviewService::class )->reject( $review, trim( (string) $request->validated( 'reason' ) ), $this->actorId() );

        NavBadges::flush();
        Toasts::success( ReviewsTable::message( 'reject', 1 ) );

        return back( 303 );
    }

    /**
     * Runs a bulk action; Reject first checks its reason.
     *
     * @since 1.0.0
     *
     * @param  BulkActionRequest  $request  The request.
     *
     * @return HttpResponse
     */
    public function bulk( BulkActionRequest $request ): HttpResponse
    {
        if ( 'reject' === $request->input( 'action' ) ) {
            $request->validate(
                [ ReviewsTable::REASON => [ 'nullable', 'string', 'max:500' ] ],
                [],
                [ ReviewsTable::REASON => __( 'reason' ) ],
            );
        }

        $this->defaultToPending( $request );

        return $this->runResourceBulk( $request );
    }

    /**
     * Downloads the filtered reviews as CSV (pending ones by default).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return HttpResponse
     */
    public function export( Request $request ): HttpResponse
    {
        $this->defaultToPending( $request );

        return $this->runResourceExport( $request );
    }

    /**
     * The reviews table.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return ResourceTable
     */
    protected function resourceTable( Request $request ): ResourceTable
    {
        return new ReviewsTable();
    }

    /**
     * Filters a request without a status to pending reviews, as the list
     * opens.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return void
     */
    private function defaultToPending( Request $request ): void
    {
        $filters = $request->input( 'filters' );
        $filters = is_array( $filters ) ? $filters : [];

        if ( ! array_key_exists( 'status', $filters ) ) {
            $request->merge( [ 'filters' => [ 'status' => ProductReview::STATUS_PENDING ] + $filters ] );
        }
    }
}
