<?php

/**
 * Timeline controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\TimelinePresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\Subjects;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Loads a timeline's entries (`GET timeline/{subjectType}/{subject}`), for
 * "Load more" and the filter buttons.
 *
 * Query: `filter` (`all`, `notes`, `system`) and `limit` (rounded up to whole
 * pages, at most `TimelinePresenter::MAX_LIMIT`). Needs `view` on the subject.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class TimelineController extends Controller
{
    /**
     * The timeline, as JSON in the shape of the `timeline` prop.
     *
     * @since 1.0.0
     *
     * @param  Request  $request      The request.
     * @param  string   $subjectType  `order`, `customer`, `product` or `promotion`.
     * @param  string   $subject      The subject's id.
     *
     * @return JsonResponse
     */
    public function index( Request $request, string $subjectType, string $subject ): JsonResponse
    {
        $model = Subjects::find( $subjectType, $subject, TimelinePresenter::SUBJECTS );

        if ( ! Gate::forUser( $request->user() )->allows( 'view', $model ) ) {
            abort( 403, __( 'You are not allowed to do that.' ) );
        }

        $filter = $request->query( 'filter' );
        $limit  = $request->query( 'limit' );

        return new JsonResponse( ( new TimelinePresenter() )->present(
            $model,
            is_string( $filter ) ? $filter : 'all',
            is_numeric( $limit ) ? (int) $limit : TimelinePresenter::PAGE_SIZE,
        ) );
    }
}
