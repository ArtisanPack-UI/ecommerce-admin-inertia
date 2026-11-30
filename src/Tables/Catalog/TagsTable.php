<?php

/**
 * Tags table.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables\Catalog;

use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\Ecommerce\Services\ProductTagService;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Queries\TagsQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The tags list (spec §7.3): name, slug and product count, with Merge,
 * Delete and Export as bulk actions.
 *
 * Merge moves every product of the selected tags onto `merge_target_id`
 * and deletes the others. Its token is bound to that target, so the client
 * asks `tags.merge` for the confirmation (and token) once a target is
 * chosen; the token in the table props is for no target.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class TagsTable extends ResourceTable
{
    /**
     * The merge action's key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const MERGE = 'merge';

    /**
     * The delete action's key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DELETE = 'delete';

    /**
     * The request field naming the tag to merge into.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const MERGE_TARGET = 'merge_target_id';

    /**
     * The screen key.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function screen(): string
    {
        return 'tags';
    }

    /**
     * The merge confirmation for a target (or the generic one).
     *
     * @since 1.0.0
     *
     * @param  ProductTag|null  $target  The tag to merge into.
     *
     * @return string
     */
    public static function mergeConfirmation( ?ProductTag $target ): string
    {
        if ( null === $target ) {
            return __( 'Move every product from the selected tags onto the chosen tag, then delete the selected tags?' );
        }

        return __( 'Move every product from the selected tags onto ":tag", then delete the other selected tags? This can\'t be undone.', [ 'tag' => $target->name ] );
    }

    /**
     * The token subject of the merge action: its target.
     *
     * @since 1.0.0
     *
     * @param  int  $targetId  The target tag id.
     *
     * @return string
     */
    public static function mergeTokenSubject( int $targetId ): string
    {
        return 'target:' . $targetId;
    }

    /**
     * Merges the selected tags into the request's target.
     *
     * @since 1.0.0
     *
     * @param  Builder  $selection  The selected tags.
     *
     * @return string|null
     */
    public function mergeSelection( Builder $selection ): ?string
    {
        $target  = ProductTag::query()->findOrFail( (int) request()->input( self::MERGE_TARGET ) );
        $service = app( ProductTagService::class );
        $ids     = ( clone $selection )->reorder()->pluck( $selection->qualifyColumn( 'id' ) )->map( static fn ( mixed $id ): int => (int) $id )->all();
        $merged  = 0;

        DB::transaction( static function () use ( $ids, $target, $service, &$merged ): void {
            foreach ( ProductTag::query()->whereKey( $ids )->whereKeyNot( $target->id )->get() as $source ) {
                $service->merge( $source, $target );
                ++$merged;
            }
        } );

        return trans_choice(
            'Merged :count tag into ":tag".|Merged :count tags into ":tag".',
            $merged,
            [ 'count' => $merged, 'tag' => $target->name ],
        );
    }

    /**
     * Deletes the selected tags; products keep everything else.
     *
     * @since 1.0.0
     *
     * @param  Builder  $selection  The selected tags.
     *
     * @return string|null
     */
    public function deleteSelection( Builder $selection ): ?string
    {
        $service = app( ProductTagService::class );
        $ids     = ( clone $selection )->reorder()->pluck( $selection->qualifyColumn( 'id' ) )->all();
        $deleted = 0;

        DB::transaction( static function () use ( $ids, $service, &$deleted ): void {
            foreach ( ProductTag::query()->whereKey( $ids )->get() as $tag ) {
                $service->delete( $tag );
                ++$deleted;
            }
        } );

        return trans_choice( ':count tag deleted.|:count tags deleted.', $deleted, [ 'count' => $deleted ] );
    }

    /**
     * The query.
     *
     * @since 1.0.0
     *
     * @return ResourceQuery
     */
    protected function query(): ResourceQuery
    {
        return new TagsQuery();
    }

    /**
     * The ability that opens the table.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function ability(): string
    {
        return 'product.viewAny';
    }

    /**
     * The caption.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function caption(): string
    {
        return __( 'Tags' );
    }

    /**
     * The route-name base.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    protected function routeBase(): ?string
    {
        return 'tags';
    }

    /**
     * A row's name.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The tag.
     *
     * @return string
     */
    protected function rowLabel( Model $row ): string
    {
        return (string) $row->getAttribute( 'name' );
    }

    /**
     * The merge action's token is bound to the request's target.
     *
     * @since 1.0.0
     *
     * @param  string  $key  The action key.
     *
     * @return mixed
     */
    protected function bulkActionTokenSubject( string $key ): mixed
    {
        return self::MERGE === $key ? self::mergeTokenSubject( (int) request()->input( self::MERGE_TARGET ) ) : null;
    }

    /**
     * The columns.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function columns(): array
    {
        $user        = $this->user();
        $canUpdate   = Authorization::allows( $user, 'product.update' );
        $canDelete   = Authorization::allows( $user, 'product.delete' );
        $productsUrl = AdminRoutes::has( 'products.index' ) ? AdminRoutes::url( 'products.index' ) : null;

        return [
            [
                'key'      => 'name',
                'label'    => __( 'Name' ),
                'sortable' => true,
            ],
            [
                'key'      => 'slug',
                'label'    => __( 'Slug' ),
                'sortable' => true,
            ],
            [
                'key'       => 'products',
                'label'     => __( 'Products' ),
                'sortable'  => true,
                'numeric'   => true,
                'component' => 'tagProducts',
                'value'     => static fn ( ProductTag $tag ): array => [
                    'count' => (int) $tag->products_count,
                    'url'   => null === $productsUrl || (int) $tag->products_count < 1 ? null : $productsUrl . '?' . http_build_query( [ 'filters' => [ 'tag' => $tag->getKey() ] ] ),
                    'label' => trans_choice( ':count product tagged :name|:count products tagged :name', (int) $tag->products_count, [ 'count' => (int) $tag->products_count, 'name' => $tag->name ] ),
                ],
                'export'    => static fn ( ProductTag $tag ): int => (int) $tag->products_count,
            ],
            [
                'key'         => 'actions',
                'label'       => __( 'Actions' ),
                'labelHidden' => true,
                'component'   => 'tagActions',
                'exportable'  => false,
                'value'       => static fn ( ProductTag $tag ): array => [
                    'renameUrl' => $canUpdate ? AdminRoutes::url( 'tags.update', [ 'tag' => $tag->getKey() ] ) : null,
                    'deletable' => $canDelete,
                    'labels'    => [
                        'rename' => __( 'Rename :name', [ 'name' => $tag->name ] ),
                        'delete' => __( 'Delete :name', [ 'name' => $tag->name ] ),
                    ],
                ],
            ],
        ];
    }

    /**
     * The bulk actions: Merge, Delete and Export.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function bulkActions(): array
    {
        $targetId = request()->input( self::MERGE_TARGET );

        return [
            [
                'key'     => self::MERGE,
                'label'   => __( 'Merge' ),
                'icon'    => 'zap',
                'ability' => 'product.update',
                'confirm' => self::mergeConfirmation( is_numeric( $targetId ) ? ProductTag::query()->find( (int) $targetId ) : null ),
                'handler' => fn ( Builder $selection ): ?string => $this->mergeSelection( $selection ),
            ],
            [
                'key'     => self::DELETE,
                'label'   => __( 'Delete' ),
                'icon'    => 'trash',
                'ability' => 'product.delete',
                'confirm' => __( 'Delete the selected tags? Products keep everything else; only these tags are removed from them.' ),
                'handler' => fn ( Builder $selection ): ?string => $this->deleteSelection( $selection ),
            ],
            $this->exportBulkAction(),
        ];
    }
}
