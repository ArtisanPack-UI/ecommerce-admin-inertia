<?php

/**
 * Tax rates import controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\TaxRate;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Tax\ImportTaxRatesRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\TaxPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\TaxRateCsv;
use ArtisanPackUI\EcommerceAdminInertia\Support\TaxRateImport;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;

/**
 * The tax rates CSV import: a dry run first, then the apply.
 *
 * `check` (JSON) reads the file and answers the report with an action token
 * bound to the file's hash; nothing changes. `store` posts the same file with
 * that token, plans it again and writes the valid rows, once. The format and
 * the matching rule are {@see TaxRateCsv}'s; a row that would update an
 * existing rate needs `update` on that rate. Both routes count toward the
 * admin's mutation rate limit, since each reads the whole file.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class TaxImportController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * The dry-run report of an uploaded file, with the apply's token when
     * there is anything to import.
     *
     * @since 1.0.0
     *
     * @param  ImportTaxRatesRequest  $request  The request.
     *
     * @return JsonResponse
     */
    public function check( ImportTaxRatesRequest $request ): JsonResponse
    {
        $file   = $request->csv();
        $report = TaxRateImport::report( TaxRateImport::plan( $file, $request->user() ) );

        $report['token'] = $report['importCount'] > 0 ? ActionGuard::issue( TaxPresenter::TOKEN_CONTEXT, 'import', TaxRateImport::subject( $file ) ) : null;

        return new JsonResponse( $report );
    }

    /**
     * Writes the valid rows of the checked file, once per token.
     *
     * @since 1.0.0
     *
     * @param  ImportTaxRatesRequest  $request  The request: `rates_csv`, `token`.
     *
     * @return RedirectResponse
     */
    public function store( ImportTaxRatesRequest $request ): RedirectResponse
    {
        $file = $request->csv();
        $plan = [];

        // The plan is built only once the token checks out, so a forged or
        // spent token costs no parsing or queries.
        $result = ActionGuard::run(
            (string) $request->input( 'token' ),
            TaxPresenter::TOKEN_CONTEXT,
            'import',
            static function () use ( $file, $request, &$plan ): array {
                $plan = TaxRateImport::plan( $file, $request->user() );

                return TaxRateImport::apply( $plan );
            },
            TaxRateImport::subject( $file ),
        );

        if ( ! is_array( $result ) ) {
            return back( 303 );
        }

        [ $created, $updated ] = $result;
        $skipped               = count( $plan ) - $created - $updated;

        Toasts::success(
            __( 'Rates imported: :created added, :updated updated.', [ 'created' => $created, 'updated' => $updated ] ),
            $skipped > 0 ? trans_choice( ':count row was skipped.|:count rows were skipped.', $skipped, [ 'count' => $skipped ] ) : null,
        );

        return back( 303 );
    }

    /**
     * Downloads a sample rates file.
     *
     * @since 1.0.0
     *
     * @return Response
     */
    public function sample(): Response
    {
        $this->authorizeEcommerce( 'viewAny', TaxRate::class );

        return response( TaxRateCsv::sample(), 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="tax-rates-sample.csv"',
        ] );
    }
}
