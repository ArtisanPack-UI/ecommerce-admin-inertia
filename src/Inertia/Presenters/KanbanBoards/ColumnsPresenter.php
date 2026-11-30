<?php

/**
 * Kanban board columns props.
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
use ArtisanPackUI\Ecommerce\Models\OrderBoardAssignment;
use ArtisanPackUI\EcommerceAdminInertia\Spotlight\AdminSpotlight;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\ColorContrast;
use ArtisanPackUI\EcommerceAdminInertia\Support\ControlOptions;
use ArtisanPackUI\EcommerceAdminInertia\Support\IconChoices;
use ArtisanPackUI\EcommerceAdminInertia\Support\KanbanBoards;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Builds the columns section of a kanban board's page
 * (ecommerce-admin-livewire's `KanbanBoards\Columns`): one column per order
 * sub-status, left to right, with its overrides, WIP limit, card count and
 * card widgets, and what the delete confirmation shows.
 *
 * Card widgets are added, removed and reordered in the drawer's form state
 * on the client; the save validates the whole list.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class ColumnsPresenter
{
    /**
     * The most widgets one column shows.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_WIDGETS = 12;

    /**
     * The columns section's props.
     *
     * @since 1.0.0
     *
     * @param  KanbanBoard  $board      The board.
     * @param  bool         $canUpdate  Whether the user may change the board.
     *
     * @return array<string, mixed>
     */
    public static function present( KanbanBoard $board, bool $canUpdate ): array
    {
        $columns  = KanbanColumn::query()->where( 'board_id', $board->id )->with( 'substatus' )->orderBy( 'position' )->orderBy( 'id' )->get();
        $cards    = self::cardCounts( $board );
        $widgets  = KanbanBoards::widgetLabels();
        $defaults = self::defaultWidgets( $board );
        $options  = KanbanBoards::substatusOptions();
        $used     = $columns->pluck( 'substatus_id' )->map( static fn ( mixed $id ): int => (int) $id )->all();
        $rows     = [];

        foreach ( $columns->values() as $index => $column ) {
            $rows[] = self::column( $column, $index + 1, (int) ( $cards[ $column->substatus_id ] ?? 0 ), $widgets, $options, $used, $canUpdate );
        }

        return [
            'columns'             => $rows,
            'canUpdate'           => $canUpdate,
            'widgetOptions'       => ControlOptions::from( array_map( static fn ( string $key, string $label ): array => [ 'id' => $key, 'name' => $label ], array_keys( $widgets ), $widgets ) ),
            'defaultWidgets'      => $defaults,
            'defaultWidgetsLabel' => [] === $defaults
                ? __( 'What each card shows, top to bottom. Leave empty to use the board default.' )
                : __( 'What each card shows, top to bottom. Leave empty to use the board default: :widgets.', [ 'widgets' => self::widgetList( $defaults, $widgets ) ] ),
            'maxWidgets'          => self::MAX_WIDGETS,
            'substatusOptions'    => ControlOptions::from( self::unused( $options, $used, null ) ),
            'newColumn'           => [
                'substatus_id'   => '',
                'label_override' => '',
                'color_override' => '',
                'icon_override'  => '',
                'wip_limit'      => '',
                'card_widgets'   => [],
            ],
            'iconPicker'          => IconChoices::isAvailable(),
            'iconOptions'         => IconChoices::isAvailable()
                ? array_map( static fn ( array $option ): array => [ 'value' => $option['id'], 'label' => $option['name'] ], IconChoices::options() )
                : [],
            'contrastCheck'       => ColorContrast::isAvailable(),
            'urls'                => [
                'store' => $canUpdate ? AdminRoutes::url( 'kanban-boards.columns.store', [ 'board' => $board->id ] ) : null,
            ],
        ];
    }

    /**
     * What the delete confirmation shows for a column, with its token.
     *
     * A column holding cards can't be deleted, so it gets no token.
     *
     * @since 1.0.0
     *
     * @param  KanbanColumn  $column  The column.
     *
     * @return array<string, mixed>
     */
    public static function deletion( KanbanColumn $column ): array
    {
        $cards = $column->cardCount();
        $rules = KanbanAutomation::query()
            ->where( 'board_id', $column->board_id )
            ->where( static fn ( Builder $query ): Builder => $query->where( 'from_column_id', $column->id )->orWhere( 'to_column_id', $column->id ) )
            ->count();

        return [
            'id'                 => (int) $column->id,
            'title'              => __( 'Delete ":name"?', [ 'name' => $column->load( 'substatus' )->displayLabel() ] ),
            'body'               => __( 'The sub-status itself is kept. Deleting the column cannot be undone.' ),
            'cards'              => $cards,
            'blocked'            => $cards > 0,
            'blockedMessage'     => $cards > 0
                ? trans_choice( ':count card is in this column. Move it to another column first.|:count cards are in this column. Move them to another column first.', $cards, [ 'count' => $cards ] )
                : null,
            'automations'        => $rules,
            'automationsMessage' => 0 === $rules
                ? null
                : trans_choice( ':count automation that starts or ends in this column is deleted too.|:count automations that start or end in this column are deleted too.', $rules, [ 'count' => $rules ] ),
            'confirmLabel'       => __( 'Delete column' ),
            'token'              => $cards > 0 ? null : ActionGuard::issue( BoardsPresenter::TOKEN_CONTEXT, 'delete-column', $column ),
            'url'                => AdminRoutes::url( 'kanban-boards.columns.destroy', [ 'board' => $column->board_id, 'column' => $column->id ] ),
        ];
    }

    /**
     * Active card counts on a board by sub-status id.
     *
     * @since 1.0.0
     *
     * @param  KanbanBoard  $board  The board.
     *
     * @return array<int, int>
     */
    public static function cardCounts( KanbanBoard $board ): array
    {
        return array_map( 'intval', OrderBoardAssignment::query()
            ->active()
            ->where( 'board_id', $board->id )
            ->groupBy( 'substatus_id' )
            ->select( 'substatus_id', DB::raw( 'COUNT(*) as aggregate' ) )
            ->pluck( 'aggregate', 'substatus_id' )
            ->all() );
    }

    /**
     * The board's default widgets: its own setting, else the store's.
     *
     * @since 1.0.0
     *
     * @param  KanbanBoard  $board  The board.
     *
     * @return array<int, string>
     */
    public static function defaultWidgets( KanbanBoard $board ): array
    {
        return array_values( array_filter(
            (array) ( $board->settings['card_widgets'] ?? config( 'artisanpack.ecommerce.kanban.default_card_widgets', [] ) ),
            'is_string',
        ) );
    }

    /**
     * One column row.
     *
     * @since 1.0.0
     *
     * @param  KanbanColumn                              $column     The column, with its sub-status.
     * @param  int                                       $number     Its place on the board, from 1.
     * @param  int                                       $cards      The cards it holds.
     * @param  array<string, string>                     $widgets    Registered widget labels.
     * @param  array<int, array{id: int, name: string}>  $options    Every sub-status option.
     * @param  array<int, int>                           $used       Sub-status ids the board's columns use.
     * @param  bool                                      $canUpdate  Whether the user may change the board.
     *
     * @return array<string, mixed>
     */
    private static function column( KanbanColumn $column, int $number, int $cards, array $widgets, array $options, array $used, bool $canUpdate ): array
    {
        $label     = $column->displayLabel();
        $substatus = $column->substatus;
        $chosen    = array_values( array_filter( (array) $column->card_widgets, 'is_string' ) );
        $icon      = (string) ( $column->icon_override ?? $substatus?->icon ?? '' );
        $limit     = null === $column->wip_limit ? null : (int) $column->wip_limit;
        $params    = [ 'board' => $column->board_id, 'column' => $column->id ];

        return [
            'id'             => (int) $column->id,
            'number'         => $number,
            'substatusKey'   => $substatus?->key,
            'label'          => $label,
            'substatusLabel' => null !== $substatus && null !== $column->label_override
                ? __( '(:substatus)', [ 'substatus' => $substatus->label ] )
                : null,
            'color'          => ColorContrast::safeHex( $column->color_override ?? $substatus?->color ),
            'iconName'       => '' === $icon ? null : $icon,
            'icon'           => IconChoices::exists( $icon ) ? AdminSpotlight::icon( $icon ) : null,
            'cardCount'      => $cards,
            'cardCountLabel' => null === $limit
                ? trans_choice( ':count card|:count cards', $cards, [ 'count' => $cards ] )
                : __( ':count of :limit cards', [ 'count' => $cards, 'limit' => $limit ] ),
            'wipLimit'       => $limit,
            'full'           => null !== $limit && $cards >= $limit,
            'widgets'        => array_map( static fn ( string $key ): array => [
                'key'       => $key,
                'label'     => $widgets[ $key ] ?? __( 'Unavailable (:type)', [ 'type' => $key ] ),
                'available' => isset( $widgets[ $key ] ),
            ], $chosen ),
            'widgetsLabel'   => [] === $chosen
                ? __( 'Card widgets: board default' )
                : __( 'Card widgets: :widgets', [ 'widgets' => self::widgetList( $chosen, $widgets ) ] ),
            'form'           => [
                'substatus_id'   => (int) $column->substatus_id,
                'label_override' => (string) ( $column->label_override ?? '' ),
                'color_override' => (string) ( $column->color_override ?? '' ),
                'icon_override'  => (string) ( $column->icon_override ?? '' ),
                'wip_limit'      => null === $limit ? '' : $limit,
                'card_widgets'   => $chosen,
            ],
            // Its own sub-status, and those no other column uses.
            'substatusOptions' => ControlOptions::from( self::unused( $options, $used, (int) $column->substatus_id ) ),
            'labels'           => [
                'up'     => __( 'Move :name up', [ 'name' => $label ] ),
                'down'   => __( 'Move :name down', [ 'name' => $label ] ),
                'edit'   => __( 'Edit :name', [ 'name' => $label ] ),
                'delete' => __( 'Delete :name', [ 'name' => $label ] ),
            ],
            'urls'           => [
                'update' => $canUpdate ? AdminRoutes::url( 'kanban-boards.columns.update', $params ) : null,
                'move'   => $canUpdate ? AdminRoutes::url( 'kanban-boards.columns.move', $params ) : null,
                'delete' => $canUpdate ? AdminRoutes::url( 'kanban-boards.columns.deletion', $params ) : null,
            ],
        ];
    }

    /**
     * The sub-status options no column uses, plus `$current`.
     *
     * @since 1.0.0
     *
     * @param  array<int, array{id: int, name: string}>  $options  Every option.
     * @param  array<int, int>                           $used     Ids in use.
     * @param  int|null                                  $current  The column's own sub-status.
     *
     * @return array<int, array{id: int, name: string}>
     */
    private static function unused( array $options, array $used, ?int $current ): array
    {
        return array_values( array_filter(
            $options,
            static fn ( array $option ): bool => $option['id'] === $current || ! in_array( $option['id'], $used, true ),
        ) );
    }

    /**
     * Widget keys as a comma-separated list of labels.
     *
     * @since 1.0.0
     *
     * @param  array<int, string>     $keys     Widget keys.
     * @param  array<string, string>  $widgets  Registered widget labels.
     *
     * @return string
     */
    private static function widgetList( array $keys, array $widgets ): string
    {
        return implode( ', ', array_map( static fn ( string $key ): string => $widgets[ $key ] ?? $key, $keys ) );
    }
}
