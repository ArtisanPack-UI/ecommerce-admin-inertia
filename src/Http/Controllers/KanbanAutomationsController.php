<?php

/**
 * Kanban board automations controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Kanban\OrderConditionEvaluator;
use ArtisanPackUI\Ecommerce\Models\KanbanAutomation;
use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\KanbanBoards\SaveKanbanAutomationRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\KanbanBoards\AutomationsPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\KanbanBoards\BoardsPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Registries\ConfigFormRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\ConfigForms;
use ArtisanPackUI\EcommerceAdminInertia\Support\KanbanBoards;
use ArtisanPackUI\EcommerceAdminInertia\Support\RuleBuilder;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A board's automations (ecommerce-admin-livewire's
 * `KanbanBoards\Automations`): when a card moves into a column (from one
 * column, or from any), run a trigger.
 *
 * - Triggers come from the engine's `KanbanAutomationRegistry`; a
 *   trigger's settings render from the `kanban-trigger` config form, which
 *   the drawer loads from `config` (JSON) whenever the trigger changes. A
 *   trigger without a schema takes its settings as a JSON object.
 * - Conditions use the rule builder; every condition must match the order
 *   for the trigger to run. Conditions stored with `any` / `not` nesting
 *   are kept unless the form posts `replace_complex_conditions`.
 * - A stored signing `secret` is never sent to the browser: an empty
 *   `config.secret` keeps it (while the trigger stays the same), a typed one
 *   replaces it, and `clear_secret` removes it.
 *
 * Every action is authorized through the board (`update`), as in Livewire.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class KanbanAutomationsController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * The longest settings JSON a trigger without a config form takes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_CONFIG_JSON = 20000;

    /**
     * A trigger's settings form: empty for a new automation or a changed
     * trigger, filled from the automation (`automation`) when it keeps its
     * trigger, with any stored signing secret blanked.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: `key`, `automation`.
     * @param  string   $board    The board id.
     *
     * @return JsonResponse
     */
    public function config( Request $request, string $board ): JsonResponse
    {
        $model      = $this->board( $board );
        $automation = null;

        abort_if( null === $model, 404 );

        if ( $request->filled( 'automation' ) ) {
            $automation = KanbanAutomation::query()->where( 'board_id', $model->id )->find( (int) $request->input( 'automation' ) );
        }

        $key = $request->input( 'key' );
        $key = is_string( $key ) && array_key_exists( trim( $key ), KanbanBoards::triggerLabels() ) ? trim( $key ) : '';

        return new JsonResponse( AutomationsPresenter::triggerConfig( $key, $automation ) );
    }

    /**
     * Adds an automation to a board.
     *
     * @since 1.0.0
     *
     * @param  SaveKanbanAutomationRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function store( SaveKanbanAutomationRequest $request ): RedirectResponse
    {
        $board = $request->board();

        abort_if( null === $board, 404 );

        $board->automations()->create( $this->safeAttributes( $request, null ) );

        Toasts::success( __( 'Automation saved.' ) );

        return back( 303 );
    }

    /**
     * Updates an automation. One deleted meanwhile is not recreated.
     *
     * @since 1.0.0
     *
     * @param  SaveKanbanAutomationRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function update( SaveKanbanAutomationRequest $request ): RedirectResponse
    {
        abort_if( null === $request->board(), 404 );

        $automation = $request->automation();

        if ( null === $automation ) {
            Toasts::warning( __( 'This automation was deleted.' ), __( 'Someone deleted it while you were editing, so your changes were not saved.' ) );

            return back( 303 );
        }

        $automation->fill( $this->safeAttributes( $request, $automation ) )->save();

        Toasts::success( __( 'Automation saved.' ) );

        return back( 303 );
    }

    /**
     * Switches an automation on or off.
     *
     * @since 1.0.0
     *
     * @param  string  $board       The board id.
     * @param  string  $automation  The automation id.
     *
     * @return RedirectResponse
     */
    public function toggle( string $board, string $automation ): RedirectResponse
    {
        $model = $this->find( $board, $automation );

        if ( null === $model ) {
            return back( 303 );
        }

        $model->is_active = ! $model->is_active;
        $model->save();

        Toasts::success( $model->is_active ? __( 'Automation switched on.' ) : __( 'Automation switched off.' ) );

        return back( 303 );
    }

    /**
     * What the delete confirmation shows, with its action token.
     *
     * @since 1.0.0
     *
     * @param  string  $board       The board id.
     * @param  string  $automation  The automation id.
     *
     * @return JsonResponse
     */
    public function deletion( string $board, string $automation ): JsonResponse
    {
        $model = $this->find( $board, $automation );

        abort_if( null === $model, 404 );

        return new JsonResponse( AutomationsPresenter::deletion( $model ) );
    }

    /**
     * Deletes an automation, once per action token.
     *
     * @since 1.0.0
     *
     * @param  Request  $request     The request: `token`.
     * @param  string   $board       The board id.
     * @param  string   $automation  The automation id.
     *
     * @return RedirectResponse
     */
    public function destroy( Request $request, string $board, string $automation ): RedirectResponse
    {
        $model = $this->find( $board, $automation );

        if ( null === $model ) {
            return back( 303 );
        }

        $deleted = ActionGuard::run( (string) $request->input( 'token' ), BoardsPresenter::TOKEN_CONTEXT, 'delete-automation', static function () use ( $model ): bool {
            $model->delete();

            return true;
        }, $model );

        if ( true === $deleted ) {
            Toasts::success( __( 'Automation deleted.' ) );
        }

        return back( 303 );
    }

    /**
     * The attributes to save, with a validation failure redirected back
     * without the typed signing secret in the old input.
     *
     * @since 1.0.0
     *
     * @param  SaveKanbanAutomationRequest  $request     The validated request.
     * @param  KanbanAutomation|null        $automation  The stored automation; null when adding.
     *
     * @throws ValidationException When the settings or conditions are invalid.
     *
     * @return array{from_column_id: int|null, to_column_id: int, trigger_key: string, trigger_config: array<string, mixed>, conditions: array<int|string, mixed>, is_active: bool}
     */
    private function safeAttributes( SaveKanbanAutomationRequest $request, ?KanbanAutomation $automation ): array
    {
        try {
            return $this->attributes( $request, $automation );
        } catch ( ValidationException $exception ) {
            throw $request->withoutSecret( $exception );
        }
    }

    /**
     * The automation attributes to write, with the trigger's settings and
     * the conditions validated.
     *
     * A trigger without a config form takes its settings as JSON text that
     * must decode to an object of at most {@see self::MAX_CONFIG_JSON}
     * characters; anything else is refused on `config` (L-C1).
     *
     * @since 1.0.0
     *
     * @param  SaveKanbanAutomationRequest  $request     The validated request.
     * @param  KanbanAutomation|null        $automation  The stored automation; null when adding.
     *
     * @throws ValidationException When the settings or conditions are invalid.
     *
     * @return array{from_column_id: int|null, to_column_id: int, trigger_key: string, trigger_config: array<string, mixed>, conditions: array<int|string, mixed>, is_active: bool}
     */
    private function attributes( SaveKanbanAutomationRequest $request, ?KanbanAutomation $automation ): array
    {
        $key = (string) $request->validated( 'trigger_key' );

        if ( ! app( ConfigFormRegistry::class )->has( AutomationsPresenter::CONFIG_REGISTRY, $key ) ) {
            $raw = $request->input( 'config' );

            Validator::make( [ 'config' => $raw ], [ 'config' => [ 'nullable', 'string', 'max:' . self::MAX_CONFIG_JSON ] ] )->validate();

            $decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;

            if ( ! is_array( $decoded ) || ( array_is_list( $decoded ) && [] !== $decoded ) ) {
                throw ValidationException::withMessages( [ 'config' => __( 'The settings must be a JSON object.' ) ] );
            }
        }

        $config     = ConfigForms::validate( $request->all(), AutomationsPresenter::CONFIG_REGISTRY, $key );
        $keepStored = null !== $automation
            && null === KanbanBoards::flattenConditions( $automation->conditions ?? [] )
            && ! $request->boolean( 'replace_complex_conditions' );
        $conditions = $keepStored
            ? (array) $automation->conditions
            : RuleBuilder::validate( $request->input( 'rules' ), AutomationsPresenter::conditionLists() )['conditions'];
        $error      = app( OrderConditionEvaluator::class )->validate( $conditions );

        if ( null !== $error ) {
            throw ValidationException::withMessages( [ 'rules.conditions' => $error ] );
        }

        $from = $request->validated( 'from_column_id' );

        return [
            'from_column_id' => null === $from ? null : (int) $from,
            'to_column_id'   => (int) $request->validated( 'to_column_id' ),
            'trigger_key'    => $key,
            'trigger_config' => $this->withStoredSecret( $config, $automation, $key, $request->boolean( 'clear_secret' ) ),
            'conditions'     => $conditions,
            'is_active'      => $request->boolean( 'is_active' ),
        ];
    }

    /**
     * Keeps the stored signing secret when the field was left empty and the
     * trigger is unchanged, or removes it when asked.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>   $config      The validated settings.
     * @param  KanbanAutomation|null  $automation  The stored automation.
     * @param  string                 $key         The trigger key.
     * @param  bool                   $clear       Whether to remove the secret.
     *
     * @return array<string, mixed>
     */
    private function withStoredSecret( array $config, ?KanbanAutomation $automation, string $key, bool $clear ): array
    {
        if ( $clear ) {
            unset( $config['secret'] );

            return $config;
        }

        $stored = null === $automation ? null : ( ( (array) $automation->trigger_config )['secret'] ?? null );
        $typed  = $config['secret'] ?? null;

        if ( ( null === $typed || '' === $typed ) && is_string( $stored ) && '' !== $stored && $key === (string) $automation?->trigger_key ) {
            $config['secret'] = $stored;
        }

        return $config;
    }

    /**
     * A board the user may change, or null when it's gone.
     *
     * A missing board is authorized by the `kanbanBoard.update` ability
     * alone, so the answer is the same 403 whether or not it exists.
     *
     * @since 1.0.0
     *
     * @param  string  $board  The board id.
     *
     * @return KanbanBoard|null
     */
    private function board( string $board ): ?KanbanBoard
    {
        $model = KanbanBoard::query()->find( (int) $board );

        null === $model
            ? $this->authorizeEcommerceAbility( 'kanbanBoard.update' )
            : $this->authorizeEcommerce( 'update', $model );

        return $model;
    }

    /**
     * An automation of a board the user may change, or null when either is gone.
     *
     * @since 1.0.0
     *
     * @param  string  $board       The board id.
     * @param  string  $automation  The automation id.
     *
     * @return KanbanAutomation|null
     */
    private function find( string $board, string $automation ): ?KanbanAutomation
    {
        $model = $this->board( $board );

        return null === $model ? null : KanbanAutomation::query()->where( 'board_id', $model->id )->find( (int) $automation );
    }
}
