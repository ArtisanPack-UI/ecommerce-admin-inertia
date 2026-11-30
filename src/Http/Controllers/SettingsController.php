<?php

/**
 * Settings controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Exceptions\SettingsWriteException;
use ArtisanPackUI\Ecommerce\Models\EcommerceSetting;
use ArtisanPackUI\Ecommerce\Registries\SettingsRegistry;
use ArtisanPackUI\Ecommerce\Settings\SettingsRepository;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Settings\ResetSettingRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Settings\SaveSettingsRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\SettingsPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\SettingsForm;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The store settings, one tab per group (spec §7.9).
 *
 * - **Engine groups** (`general`, `checkout`, `tax`, …) and groups satellites
 *   add to the engine's `SettingsRegistry` get a form built from their
 *   definitions; the engine's `SettingsRepository` validates and stores it.
 *   A changed value can be reset to its configured default.
 * - **Base currency** changes need confirming: a save that changes it
 *   without `confirm_base_currency` stores nothing and comes back with the
 *   page's `baseCurrencyChange` set, so the page asks first.
 * - **Satellites** is a read-only list; **custom tabs** come from
 *   `SettingsTabRegistry` and save through their own routes.
 *
 * Abilities: `settings.view` for the page and `settings.update` to save.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SettingsController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * Shows one tab.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $group    The tab key.
     *
     * @return Response
     */
    public function show( Request $request, string $group ): Response
    {
        $this->authorizeEcommerce( 'view', EcommerceSetting::class );

        $tab = SettingsPresenter::tab( $group, $request->user() );

        abort_if( null === $tab, 404 );

        $pending = $request->session()->get( SettingsPresenter::PENDING_BASE_CURRENCY_SESSION );

        return Inertia::render( Pages::SETTINGS_SHOW, SettingsPresenter::present( $tab, $request->user(), is_string( $pending ) ? $pending : null ) );
    }

    /**
     * Validates and stores the group's values.
     *
     * @since 1.0.0
     *
     * @param  SaveSettingsRequest  $request  The request.
     *
     * @throws ValidationException When the engine refuses a field.
     *
     * @return RedirectResponse
     */
    public function update( SaveSettingsRequest $request ): RedirectResponse
    {
        $tab = $request->tab();

        if ( 'form' !== $tab['kind'] ) {
            return back( 303 );
        }

        $values     = SettingsForm::submitted( $tab['key'], $request->form() );
        $repository = app( SettingsRepository::class );
        $base       = SettingsRepository::BASE_CURRENCY_KEY;
        $confirmed  = $request->confirmsBaseCurrency();

        if (
            ! $confirmed
            && array_key_exists( $base, $values )
            && strtoupper( (string) $values[ $base ] ) !== strtoupper( (string) $repository->get( $base ) )
        ) {
            $request->session()->flash( SettingsPresenter::PENDING_BASE_CURRENCY_SESSION, strtoupper( (string) $values[ $base ] ) );

            return back( 303 );
        }

        try {
            $changes = $repository->update( $tab['key'], $values, $confirmed );
        } catch ( SettingsWriteException $exception ) {
            self::refuse( $exception, $request->form() );
        }

        [] === $changes
            ? Toasts::success( __( 'No changes to save.' ) )
            : Toasts::success( trans_choice( ':count setting saved.|:count settings saved.', count( $changes ), [ 'count' => count( $changes ) ] ) );

        return back( 303 );
    }

    /**
     * Deletes a stored value so the setting falls back to its configured
     * default. The base currency is changed through the form instead, and
     * a setting that isn't stored or isn't in the group is left alone.
     *
     * @since 1.0.0
     *
     * @param  ResetSettingRequest  $request  The request.
     *
     * @throws ValidationException When the engine refuses the reset.
     *
     * @return RedirectResponse
     */
    public function reset( ResetSettingRequest $request ): RedirectResponse
    {
        $tab        = $request->tab();
        $key        = $request->settingKey();
        $registry   = app( SettingsRegistry::class );
        $repository = app( SettingsRepository::class );

        if (
            'form' !== $tab['kind']
            || SettingsRepository::BASE_CURRENCY_KEY === $key
            || ! array_key_exists( $key, $registry->definitions( $tab['key'] ) )
            || ! $repository->isStored( $key )
        ) {
            return back( 303 );
        }

        try {
            $repository->forget( $tab['key'], [ $key ] );
        } catch ( SettingsWriteException $exception ) {
            self::refuse( $exception, [ SettingsForm::field( $key ) => null ] );
        }

        Toasts::success( __( '":setting" is back to its default.', [ 'setting' => $registry->definition( $key )?->label ?? $key ] ) );

        return back( 303 );
    }

    /**
     * Puts each refusal on its field, and the rest in an error toast.
     *
     * @since 1.0.0
     *
     * @param  SettingsWriteException  $exception  The refusal.
     * @param  array<string, mixed>    $form       The submitted form, for the fields it has.
     *
     * @throws ValidationException When a refusal names a field on the form.
     *
     * @return never
     */
    private static function refuse( SettingsWriteException $exception, array $form ): never
    {
        $messages = [];

        foreach ( $exception->errors as $error ) {
            $field = $error['field'] ?? null;

            if ( null !== $field && array_key_exists( SettingsForm::field( $field ), $form ) ) {
                $messages[ 'form.' . SettingsForm::field( $field ) ][] = (string) $error['message'];
            } else {
                Toasts::error( __( 'The settings were not saved.' ), (string) $error['message'] );
            }
        }

        throw ValidationException::withMessages( $messages );
    }
}
