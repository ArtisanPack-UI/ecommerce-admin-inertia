<?php

/**
 * Reports controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Registries\ReportRegistry;
use ArtisanPackUI\Ecommerce\Reports\Report;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\ReportsPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The reports screen (ecommerce-admin-livewire's `Reports\Show`): one
 * report on the shared report frame, and its table as CSV.
 *
 * The range and options are the query string, so both routes are plain
 * GETs a report link can share. Ability: `report.view`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class ReportsController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * A report (`EcommerceAdmin/Reports/Show`).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: the range and options.
     * @param  string   $report   The report key.
     *
     * @return Response
     */
    public function show( Request $request, string $report ): Response
    {
        $this->authorizeReport( $report );

        return Inertia::render( Pages::REPORTS_SHOW, ReportsPresenter::fromRequest( $report, $request )->props() );
    }

    /**
     * Downloads the report's table as CSV, money in major units. An invalid
     * range goes back to the report, which says why.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: the range and options.
     * @param  string   $report   The report key.
     *
     * @return RedirectResponse|StreamedResponse
     */
    public function export( Request $request, string $report ): StreamedResponse|RedirectResponse
    {
        $this->authorizeReport( $report );

        $export = ReportsPresenter::fromRequest( $report, $request )->export();

        if ( null === $export ) {
            return redirect()->to( AdminRoutes::url( 'reports.show', [ ...$request->query(), 'report' => $report ] ), 303 );
        }

        $csv = Csv::build( $export['headers'], $export['rows'] );

        return response()->streamDownload( static function () use ( $csv ): void {
            echo $csv;
        }, $export['name'], [ 'Content-Type' => 'text/csv; charset=UTF-8' ] );
    }

    /**
     * Checks `report.view`, then that the report exists.
     *
     * @since 1.0.0
     *
     * @param  string  $report  The report key.
     *
     * @return void
     */
    private function authorizeReport( string $report ): void
    {
        $this->authorizeEcommerce( 'view', Report::class );

        abort_unless( app( ReportRegistry::class )->has( $report ), 404 );
    }
}
