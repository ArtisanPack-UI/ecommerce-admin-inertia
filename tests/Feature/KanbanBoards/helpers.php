<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;

if ( ! function_exists( 'kanbanRoute' ) ) {
    /**
     * A kanban boards route's URL.
     *
     * @param  string                $name        Route name after `kanban-boards.`.
     * @param  array<string, mixed>  $parameters  Route parameters.
     *
     * @return string
     */
    function kanbanRoute( string $name, array $parameters = [] ): string
    {
        return route( 'artisanpack.ecommerce.admin.kanban-boards.' . $name, $parameters );
    }
}

if ( ! function_exists( 'kanbanBoardsPage' ) ) {
    /**
     * The boards list's props.
     *
     * @return array<string, mixed>
     */
    function kanbanBoardsPage(): array
    {
        return pageProps( test()->get( kanbanRoute( 'index' ) )->assertOk() );
    }
}

if ( ! function_exists( 'kanbanBoardPage' ) ) {
    /**
     * A board page's props.
     *
     * @param  KanbanBoard           $board  The board.
     * @param  array<string, mixed>  $query  Query parameters.
     *
     * @return array<string, mixed>
     */
    function kanbanBoardPage( KanbanBoard $board, array $query = [] ): array
    {
        return pageProps( test()->get( kanbanRoute( 'edit', [ 'board' => $board->id ] + $query ) )->assertOk() );
    }
}

if ( ! function_exists( 'defaultBoardKeys' ) ) {
    /**
     * The keys of the boards flagged as the default.
     *
     * @return array<int, string>
     */
    function defaultBoardKeys(): array
    {
        return KanbanBoard::query()->where( 'is_default', true )->pluck( 'key' )->all();
    }
}

if ( ! function_exists( 'substatusId' ) ) {
    /**
     * A seeded sub-status's id.
     *
     * @param  string  $key  The sub-status key.
     *
     * @return int
     */
    function substatusId( string $key ): int
    {
        return (int) OrderSubstatus::query()->where( 'key', $key )->value( 'id' );
    }
}
