<?php

declare( strict_types=1 );

namespace Tests\Fixtures\Tables;

use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\User;

/**
 * A resource query over the fixture users, for the table tests.
 */
class UsersQuery extends ResourceQuery
{
    /**
     * @return array<string, string>
     */
    public function sorts(): array
    {
        return [ 'name' => 'name', 'email' => 'email' ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function defaultSort(): array
    {
        return [ 'name', 'asc' ];
    }

    protected function baseQuery(): Builder
    {
        return User::query();
    }

    protected function applySearch( Builder $query, string $search ): void
    {
        $query->where( static function ( Builder $inner ) use ( $search ): void {
            ResourceQuery::orWhereContains( $inner, 'name', $search );
            ResourceQuery::orWhereContains( $inner, 'email', $search );
        } );
    }

    /**
     * @return array<string, Closure>
     */
    protected function filters(): array
    {
        return [
            'domain' => static fn ( Builder $query, mixed $value ) => $query->where( 'email', 'like', '%@' . $value ),
            'joined' => static function ( Builder $query, mixed $value ): void {
                if ( null !== ( $value['from'] ?? null ) ) {
                    $query->whereDate( 'created_at', '>=', $value['from'] );
                }
            },
        ];
    }
}
