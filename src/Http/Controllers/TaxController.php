<?php

/**
 * Tax rates controller.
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
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Tax\SaveTaxRateRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\TaxPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\TaxRateCsv;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TaxRatesTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The tax screen (ecommerce-admin-livewire's `Tax\Index`): the provider,
 * the tax classes and the rates table, with the rate writes and the rates
 * CSV download. Classes are in {@see TaxClassesController} and the CSV
 * import in {@see TaxImportController}.
 *
 * The engine has no tax write service; rates are plain model writes behind
 * `TaxRatePolicy`. Deleting a rate is the table's `delete` bulk action on
 * that row (`tax.bulk`), as in Livewire.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class TaxController extends Controller
{
    use AuthorizesEcommerce;
    use HandlesResourceTable;

    /**
     * The tax page.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $this->authorizeEcommerce( 'viewAny', TaxRate::class );

        return Inertia::render( Pages::TAX_INDEX, TaxPresenter::present( $request->user(), new TaxRatesTable(), TableState::fromRequest( $request ) ) );
    }

    /**
     * Creates a rate.
     *
     * @since 1.0.0
     *
     * @param  SaveTaxRateRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function store( SaveTaxRateRequest $request ): RedirectResponse
    {
        $rate = TaxRate::query()->create( $request->rateAttributes() );

        Toasts::success( __( 'Tax rate ":label" (:rate%) saved.', [ 'label' => $rate->label, 'rate' => $rate->percent() ] ) );

        return back( 303 );
    }

    /**
     * Updates a rate. One deleted meanwhile is not recreated.
     *
     * @since 1.0.0
     *
     * @param  SaveTaxRateRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function update( SaveTaxRateRequest $request ): RedirectResponse
    {
        $rate = $request->rate();

        if ( null === $rate ) {
            Toasts::warning( __( 'This tax rate was deleted while you were editing it.' ) );

            return back( 303 );
        }

        $rate->fill( $request->rateAttributes() )->save();

        Toasts::success( __( 'Tax rate ":label" (:rate%) saved.', [ 'label' => $rate->label, 'rate' => $rate->percent() ] ) );

        return back( 303 );
    }

    /**
     * Downloads the rates matching the search and filters in the import
     * format, capped at `tables.export_max_rows`. A download that was cut
     * short carries {@see ResourceTable::TRUNCATED_HEADER}.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: the table state.
     *
     * @return HttpResponse
     */
    public function download( Request $request ): HttpResponse
    {
        $table = new TaxRatesTable();
        $table->authorize();

        $rate  = new TaxRate();
        $query = $table->filteredQuery( TableState::fromRequest( $request ) )
            ->reorder()
            ->orderBy( $rate->qualifyColumn( 'country_code' ) )
            ->orderBy( $rate->qualifyColumn( 'region_code' ) )
            ->orderBy( $rate->qualifyColumn( 'priority' ) )
            ->orderBy( $rate->qualifyColumn( 'id' ) );
        $limit = max( 1, (int) config( 'artisanpack.ecommerce-admin-inertia.tables.export_max_rows', 10_000 ) );

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="tax-rates-' . Carbon::now()->format( 'Y-m-d-His' ) . '.csv"',
        ];

        if ( ( clone $query )->count() > $limit ) {
            $headers[ ResourceTable::TRUNCATED_HEADER ] = (string) $limit;
        }

        return response( TaxRateCsv::export( $query, $limit ), 200, $headers );
    }

    /**
     * The rates table.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return ResourceTable
     */
    protected function resourceTable( Request $request ): ResourceTable
    {
        return new TaxRatesTable();
    }
}
