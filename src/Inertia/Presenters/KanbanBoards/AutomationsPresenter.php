<?php

/**
 * Kanban board automations props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\KanbanBoards;

use ArtisanPackUI\Ecommerce\Models\KanbanAutomation;
use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\KanbanColumn;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\ConfigForms;
use ArtisanPackUI\EcommerceAdminInertia\Support\ControlOptions;
use ArtisanPackUI\EcommerceAdminInertia\Support\KanbanBoards;
use ArtisanPackUI\EcommerceAdminInertia\Support\RuleBuilder;
use ArtisanPackUI\EcommerceAdminInertia\Support\RuleSummary;

/**
 * Builds the automations section of a kanban board's page
 * (ecommerce-admin-livewire's `KanbanBoards\Automations`): when a card moves
 * into a column (from one column, or from any), run a trigger.
 *
 * Each automation carries everything its edit drawer starts from: the
 * form, the trigger's settings form and the conditions' rule builder. A
 * stored signing `secret` is never sent: the settings form gets an empty
 * `secret` and `secretIsSet` says one is stored. Conditions stored with
 * `any` / `not` nesting come as `complexConditions` (JSON) and are kept
 * until replaced.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class AutomationsPresenter
{
    /**
     * The config-form registry the trigger settings come from.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CONFIG_REGISTRY = 'kanban-trigger';

    /**
     * The automations section's props.
     *
     * @since 1.0.0
     *
     * @param  KanbanBoard  $board      The board.
     * @param  bool         $canUpdate  Whether the user may change the board.
     * @param  mixed        $open       The `automation` query value: `new` or an automation id.
     *
     * @return array<string, mixed>
     */
    public static function present( KanbanBoard $board, bool $canUpdate, mixed $open = null ): array
    {
        $columns     = KanbanColumn::query()->where( 'board_id', $board->id )->with( 'substatus' )->orderBy( 'position' )->orderBy( 'id' )->get();
        $labels      = $columns->mapWithKeys( static fn ( KanbanColumn $column ): array => [ (int) $column->id => $column->displayLabel() ] )->all();
        $triggers    = KanbanBoards::triggerLabels();
        $automations = KanbanAutomation::query()->where( 'board_id', $board->id )->orderBy( 'id' )->get();

        return [
            'automations'    => $automations->map( static fn ( KanbanAutomation $automation ): array => self::automation( $automation, $labels, $triggers, $canUpdate ) )->all(),
            'hasColumns'     => [] !== $labels,
            'canUpdate'      => $canUpdate,
            'columnOptions'  => ControlOptions::from( array_map( static fn ( int $id, string $label ): array => [ 'id' => $id, 'name' => $label ], array_keys( $labels ), $labels ) ),
            'triggerOptions' => ControlOptions::from( array_map( static fn ( string $key, string $label ): array => [ 'id' => $key, 'name' => $label ], array_keys( $triggers ), $triggers ) ),
            'newAutomation'  => [
                'from_column_id' => '',
                'to_column_id'   => '',
                'trigger_key'    => '',
                'is_active'      => true,
            ],
            'ruleBuilder'    => RuleBuilder::present( self::conditionLists(), [ 'conditions' => [] ] ),
            'open'           => $canUpdate ? self::linked( $board, $open, [] !== $labels ) : null,
            'urls'           => [
                'store'   => $canUpdate ? AdminRoutes::url( 'kanban-boards.automations.store', [ 'board' => $board->id ] ) : null,
                'config'  => $canUpdate ? AdminRoutes::url( 'kanban-boards.automations.config', [ 'board' => $board->id ] ) : null,
                'summary' => $canUpdate && AdminRoutes::has( 'kanban-boards.rules.summary' ) ? AdminRoutes::url( 'kanban-boards.rules.summary' ) : null,
            ],
        ];
    }

    /**
     * The rule builder lists of an automation's conditions.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, string>>
     */
    public static function conditionLists(): array
    {
        return [
            'conditions' => [
                'registry' => 'promotion-condition',
                'label'    => __( 'Conditions' ),
                'add'      => __( 'Add a condition' ),
                'empty'    => __( 'No conditions: the automation runs for every card. Every condition you add must match.' ),
            ],
        ];
    }

    /**
     * A trigger's settings form, with any stored signing secret blanked.
     *
     * Filled from `$automation` when it keeps its trigger; empty otherwise.
     *
     * @since 1.0.0
     *
     * @param  string                 $key         The trigger key.
     * @param  KanbanAutomation|null  $automation  The automation being edited.
     *
     * @return array{configForm: array<string, mixed>|null, secretIsSet: bool}
     */
    public static function triggerConfig( string $key, ?KanbanAutomation $automation ): array
    {
        if ( '' === $key ) {
            return [ 'configForm' => null, 'secretIsSet' => false ];
        }

        $config      = null !== $automation && $key === (string) $automation->trigger_key ? (array) $automation->trigger_config : [];
        $secretIsSet = is_string( $config['secret'] ?? null ) && '' !== $config['secret'];

        if ( $secretIsSet ) {
            $config['secret'] = '';
        }

        return [
            'configForm'  => ConfigForms::present( self::CONFIG_REGISTRY, $key, $config ),
            'secretIsSet' => $secretIsSet,
        ];
    }

    /**
     * What the delete confirmation shows for an automation, with its token.
     *
     * @since 1.0.0
     *
     * @param  KanbanAutomation  $automation  The automation.
     *
     * @return array<string, mixed>
     */
    public static function deletion( KanbanAutomation $automation ): array
    {
        $summary = self::summary( $automation, self::columnLabels( (int) $automation->board_id ), KanbanBoards::triggerLabels() );

        return [
            'id'           => (int) $automation->id,
            'title'        => __( 'Delete this automation?' ),
            'body'         => __( ':from to :to: :trigger. Deleting it cannot be undone.', $summary ),
            'confirmLabel' => __( 'Delete automation' ),
            'token'        => ActionGuard::issue( BoardsPresenter::TOKEN_CONTEXT, 'delete-automation', $automation ),
            'url'          => AdminRoutes::url( 'kanban-boards.automations.destroy', [ 'board' => $automation->board_id, 'automation' => $automation->id ] ),
        ];
    }

    /**
     * The drawer a `?automation=` link opens: `new` for the add form (on a
     * board with columns), or the id of an automation on this board for its
     * edit form. Null for anything else.
     *
     * @since 1.0.0
     *
     * @param  KanbanBoard  $board       The board.
     * @param  mixed        $requested   The `automation` query value.
     * @param  bool         $hasColumns  Whether the board has columns.
     *
     * @return int|string|null `new`, an automation id, or null.
     */
    public static function linked( KanbanBoard $board, mixed $requested, bool $hasColumns ): int|string|null
    {
        if ( ! is_string( $requested ) || '' === $requested ) {
            return null;
        }

        if ( 'new' === $requested ) {
            return $hasColumns ? 'new' : null;
        }

        if ( 1 === preg_match( '/^[1-9][0-9]{0,17}$/D', $requested )
            && KanbanAutomation::query()->where( 'board_id', $board->id )->whereKey( (int) $requested )->exists() ) {
            return (int) $requested;
        }

        return null;
    }

    /**
     * One automation row.
     *
     * @since 1.0.0
     *
     * @param  KanbanAutomation       $automation  The automation.
     * @param  array<int, string>     $labels      Column labels by id.
     * @param  array<string, string>  $triggers    Trigger labels by key.
     * @param  bool                   $canUpdate   Whether the user may change the board.
     *
     * @return array<string, mixed>
     */
    private static function automation( KanbanAutomation $automation, array $labels, array $triggers, bool $canUpdate ): array
    {
        $flat    = KanbanBoards::flattenConditions( $automation->conditions ?? [] );
        $summary = self::summary( $automation, $labels, $triggers );
        $name    = __( ':from to :to: :trigger', $summary );
        $params  = [ 'board' => $automation->board_id, 'automation' => $automation->id ];
        $trigger = self::triggerConfig( (string) $automation->trigger_key, $automation );

        return [
            'id'                => (int) $automation->id,
            'from'              => $summary['from'],
            'to'                => $summary['to'],
            'trigger'           => $summary['trigger'],
            'name'              => $name,
            'conditions'        => null === $flat ? __( 'Orders match nested conditions.' ) : RuleSummary::conditions( $flat ),
            'active'            => (bool) $automation->is_active,
            'form'              => [
                'from_column_id' => null === $automation->from_column_id ? '' : (int) $automation->from_column_id,
                'to_column_id'   => (int) $automation->to_column_id,
                'trigger_key'    => (string) $automation->trigger_key,
                'is_active'      => (bool) $automation->is_active,
            ],
            'configForm'        => $trigger['configForm'],
            'secretIsSet'       => $trigger['secretIsSet'],
            'ruleBuilder'       => RuleBuilder::present( self::conditionLists(), [ 'conditions' => $flat ?? [] ] ),
            'complexConditions' => KanbanBoards::complexJson( $automation->conditions ),
            'labels'            => [
                'edit'   => __( 'Edit :name', [ 'name' => $name ] ),
                'delete' => __( 'Delete :name', [ 'name' => $name ] ),
            ],
            'urls'              => [
                'update' => $canUpdate ? AdminRoutes::url( 'kanban-boards.automations.update', $params ) : null,
                'toggle' => $canUpdate ? AdminRoutes::url( 'kanban-boards.automations.toggle', $params ) : null,
                'delete' => $canUpdate ? AdminRoutes::url( 'kanban-boards.automations.deletion', $params ) : null,
            ],
        ];
    }

    /**
     * An automation's from, to and trigger names.
     *
     * @since 1.0.0
     *
     * @param  KanbanAutomation       $automation  The automation.
     * @param  array<int, string>     $labels      Column labels by id.
     * @param  array<string, string>  $triggers    Trigger labels by key.
     *
     * @return array{from: string, to: string, trigger: string}
     */
    private static function summary( KanbanAutomation $automation, array $labels, array $triggers ): array
    {
        return [
            'from'    => null === $automation->from_column_id ? __( 'Any column' ) : ( $labels[ (int) $automation->from_column_id ] ?? __( 'Unknown column' ) ),
            'to'      => $labels[ (int) $automation->to_column_id ] ?? __( 'Unknown column' ),
            'trigger' => $triggers[ (string) $automation->trigger_key ] ?? __( 'Unavailable (:type)', [ 'type' => $automation->trigger_key ] ),
        ];
    }

    /**
     * A board's column labels by id.
     *
     * @since 1.0.0
     *
     * @param  int  $boardId  The board id.
     *
     * @return array<int, string>
     */
    private static function columnLabels( int $boardId ): array
    {
        return KanbanColumn::query()->where( 'board_id', $boardId )->with( 'substatus' )->get()
            ->mapWithKeys( static fn ( KanbanColumn $column ): array => [ (int) $column->id => $column->displayLabel() ] )
            ->all();
    }
}
