<?php

/**
 * Kanban board page props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\KanbanBoards;

use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\KanbanBoards;
use ArtisanPackUI\EcommerceAdminInertia\Support\RuleBuilder;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/**
 * Builds a kanban board's page props (ecommerce-admin-livewire's
 * `KanbanBoards\Edit`, with its `Columns` and `Automations` panels as the
 * `columns` and `automations` sections).
 *
 * Routing rules use the rule builder; every rule must match. Rules stored
 * with `any` / `not` nesting come as `complexRules` (JSON) and show
 * read-only: they are kept on save unless the form posts
 * `replace_complex_rules`. Without `kanbanBoard.update` the page is
 * read-only and carries no write URLs.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class BoardPresenter
{
    /**
     * The page props.
     *
     * @since 1.0.0
     *
     * @param  KanbanBoard           $board  The board.
     * @param  Authenticatable|null  $user   The current user.
     * @param  mixed                 $open   The `automation` query value.
     *
     * @return array<string, mixed>
     */
    public static function present( KanbanBoard $board, ?Authenticatable $user, mixed $open = null ): array
    {
        $canUpdate = Gate::forUser( $user )->allows( 'update', $board );
        $rows      = KanbanBoards::flattenConditions( $board->routing_rules ?? [] );
        $complex   = KanbanBoards::complexJson( $board->routing_rules );
        $name      = (string) $board->name;

        return [
            'board'        => [
                'id'              => (int) $board->id,
                'name'            => $name,
                'key'             => (string) $board->key,
                'title'           => __( 'Edit :name', [ 'name' => $name ] ),
                'active'          => (bool) $board->is_active,
                'default'         => (bool) $board->is_default,
                'hasRoutingRules' => $board->hasRoutingRules(),
            ],
            'readOnly'     => ! $canUpdate,
            'values'       => [
                'name'        => $name,
                'description' => (string) ( $board->description ?? '' ),
                'is_active'   => (bool) $board->is_active,
                'is_default'  => (bool) $board->is_default,
            ],
            'ruleBuilder'  => RuleBuilder::present( self::routingRuleLists(), [ 'conditions' => $rows ?? [] ] ),
            'complexRules' => $complex,
            // The default board with rules only takes matching orders.
            'fallbackNote' => (bool) $board->is_default && ( null !== $complex || [] !== ( $rows ?? [] ) ),
            'columns'      => ColumnsPresenter::present( $board, $canUpdate ),
            'automations'  => AutomationsPresenter::present( $board, $canUpdate, $open ),
            'urls'         => [
                'index'   => AdminRoutes::has( 'kanban-boards.index' ) ? AdminRoutes::url( 'kanban-boards.index' ) : null,
                'open'    => KanbanBoards::boardUrl( $board ),
                'update'  => $canUpdate ? AdminRoutes::url( 'kanban-boards.update', [ 'board' => $board->id ] ) : null,
                'summary' => $canUpdate && AdminRoutes::has( 'kanban-boards.rules.summary' ) ? AdminRoutes::url( 'kanban-boards.rules.summary' ) : null,
            ],
        ];
    }

    /**
     * The rule builder lists of a board's routing rules.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, string>>
     */
    public static function routingRuleLists(): array
    {
        return [
            'conditions' => [
                'registry'    => 'promotion-condition',
                'label'       => __( 'Routing rules' ),
                'add'         => __( 'Add a rule' ),
                'empty'       => __( 'No rules: this board catches every order. Every rule you add must match.' ),
                'description' => __( 'When an order is placed or edited, it goes onto this board if it matches every rule.' ),
            ],
        ];
    }
}
