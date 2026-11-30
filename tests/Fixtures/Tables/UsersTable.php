<?php

declare( strict_types=1 );

namespace Tests\Fixtures\Tables;

use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A resource table over the fixture users, for the table tests.
 */
class UsersTable extends ResourceTable
{
    /**
     * Handler calls made, for assertions.
     *
     * @var array<int, array<int, int>>
     */
    public static array $deleted = [];

    public function screen(): string
    {
        return 'test-users';
    }

    protected function query(): ResourceQuery
    {
        return new UsersQuery();
    }

    protected function ability(): string
    {
        return 'customer.viewAny';
    }

    protected function caption(): string
    {
        return 'Users';
    }

    protected function routeBase(): ?string
    {
        return 'test-users';
    }

    protected function rowLabel( Model $row ): string
    {
        return (string) $row->getAttribute( 'name' );
    }

    protected function rowData( Model $row ): array
    {
        return [ 'url' => '/users/' . $row->getKey() ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function columns(): array
    {
        return [
            [ 'key' => 'name', 'label' => 'Name', 'sortable' => true ],
            [ 'key' => 'email', 'label' => 'Email', 'sortable' => true, 'value' => static fn ( Model $row ): string => '=' . $row->getAttribute( 'email' ), 'export' => static fn ( Model $row ): string => (string) $row->getAttribute( 'email' ) ],
            [ 'key' => 'badge', 'label' => 'Badge', 'component' => 'status', 'value' => static fn (): array => [ 'label' => 'Active' ], 'exportable' => false ],
            [ 'key' => 'created_at', 'label' => 'Joined', 'listed' => true ],
            [ 'key' => 'secret', 'label' => 'Secret', 'listed' => false, 'value' => static fn (): string => 'hidden' ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function filters(): array
    {
        return [
            [ 'key' => 'domain', 'label' => 'Domain', 'type' => 'select', 'options' => [ [ 'id' => 'example.test', 'name' => 'example.test' ], [ 'id' => 'other.test', 'name' => 'other.test' ] ] ],
            [ 'key' => 'joined', 'label' => 'Joined', 'type' => 'date-range' ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function bulkActions(): array
    {
        return [
            [
                'key'     => 'touch',
                'label'   => 'Touch',
                'handler' => static fn ( Builder $selection ): string => 'Touched ' . $selection->count() . '.',
            ],
            [
                'key'     => 'delete',
                'label'   => 'Delete',
                'icon'    => 'trash',
                'confirm' => 'Delete them?',
                'ability' => 'customer.delete',
                'handler' => static function ( Builder $selection ): string {
                    $ids             = $selection->pluck( 'id' )->map( static fn ( mixed $id ): int => (int) $id )->all();
                    self::$deleted[] = $ids;
                    $selection->getModel()->newQuery()->whereKey( $ids )->delete();

                    return ResourceTable::withDeniedNote( 'Deleted ' . count( $ids ) . '.', 1 );
                },
            ],
            $this->exportBulkAction(),
        ];
    }
}
