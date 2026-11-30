<?php

/**
 * Digital product panel.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Products\Panels;

use ArtisanPackUI\Ecommerce\Exceptions\DigitalFileInUseException;
use ArtisanPackUI\Ecommerce\Exceptions\ProductWriteException;
use ArtisanPackUI\Ecommerce\Models\DigitalFile;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Services\DigitalFileService;
use ArtisanPackUI\Ecommerce\Services\ProductService;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\DigitalDisks;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductMedia;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The `digital` type panel (spec §7.2): the files a purchase unlocks, the
 * download limit and expiry, and license-key issuance.
 *
 * - Files have a label, version, and streaming-only flag, and live either in
 *   the media library (when installed) or at a path on one of the engine's
 *   allowed digital disks. Bumping a saved file's version goes through
 *   `DigitalFileService::update()`, which tells past buyers.
 * - The download limit and expiry are stored on the product
 *   (`meta.digital.download_limit`, `meta.digital.download_expiry_days`);
 *   empty uses the store default and 0 means no cap.
 * - License keys are issued when `meta.licensing.enabled` is on, with an
 *   optional activation limit and lifetime.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class DigitalPanel extends ProductTypePanel
{
    /**
     * @since 1.0.0
     *
     * @return string
     */
    public static function label(): string
    {
        return __( 'Downloads' );
    }

    /**
     * @since 1.0.0
     *
     * @param  Product|null  $product  Product.
     *
     * @return array<string, mixed>
     */
    public static function initialState( ?Product $product ): array
    {
        $digital   = (array) ( $product?->meta['digital'] ?? [] );
        $licensing = (array) ( $product?->meta['licensing'] ?? [] );

        return [
            'files'                   => null === $product ? [] : DigitalFile::query()
                ->where( 'product_id', $product->id )
                ->whereNull( 'product_variant_id' )
                ->orderBy( 'id' )
                ->get()
                ->map( static fn ( DigitalFile $file ): array => [
                    'id'                => (int) $file->id,
                    'label'             => (string) $file->label,
                    'version'           => (string) ( $file->version ?? '' ),
                    'is_streaming_only' => (bool) $file->is_streaming_only,
                    'is_archived'       => null !== $file->archived_at,
                    'source'            => null === $file->media_id ? 'path' : 'media',
                    'disk'              => (string) ( $file->disk ?? self::defaultDisk() ),
                    'path'              => (string) ( $file->path ?? '' ),
                    'media_id'          => $file->media_id,
                ] )
                ->all(),
            'download_limit'          => self::stringOrEmpty( $digital['download_limit'] ?? null ),
            'download_expiry_days'    => self::stringOrEmpty( $digital['download_expiry_days'] ?? null ),
            'licensing_enabled'       => true === ( $licensing['enabled'] ?? false ),
            'activations_limit'       => self::stringOrEmpty( $licensing['activations_limit'] ?? null ),
            'license_expires_in_days' => self::stringOrEmpty( $licensing['expires_in_days'] ?? null ),
        ];
    }

    /**
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state    State.
     * @param  Product|null          $product  Product.
     *
     * @return array<string, mixed>
     */
    public static function rules( array $state, ?Product $product ): array
    {
        return [
            ...self::savedVersionRules( $state, $product ),
            ...self::mediaRules( $state, $product ),
            'files'                     => [ 'array', 'max:50' ],
            'files.*.label'             => [ 'required', 'string', 'max:255' ],
            'files.*.version'           => [ 'nullable', 'string', 'max:60' ],
            'files.*.is_streaming_only' => [ 'boolean' ],
            'files.*.is_archived'       => [ 'boolean' ],
            'files.*.source'            => [ 'required', Rule::in( [ 'path', 'media' ] ) ],
            'files.*.disk'              => [ 'nullable', 'required_if:files.*.source,path', Rule::in( self::allowedDisks() ) ],
            'files.*.path'              => [ 'nullable', 'required_if:files.*.source,path', 'string', 'max:1000', self::relativePath() ],
            'files.*.media_id'          => [ 'nullable', 'required_if:files.*.source,media', 'integer', 'min:1', DigitalDisks::privateMedia() ],
            'download_limit'            => [ 'nullable', 'integer', 'min:0', 'max:100000' ],
            'download_expiry_days'      => [ 'nullable', 'integer', 'min:0', 'max:36500' ],
            'licensing_enabled'         => [ 'boolean' ],
            'activations_limit'         => [ 'nullable', 'integer', 'min:1', 'max:100000' ],
            'license_expires_in_days'   => [ 'nullable', 'integer', 'min:1', 'max:36500' ],
        ];
    }

    /**
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public static function validationAttributes(): array
    {
        return [
            'files.*.label'           => __( 'file label' ),
            'files.*.version'         => __( 'version' ),
            'files.*.disk'            => __( 'disk' ),
            'files.*.path'            => __( 'path' ),
            'files.*.media_id'        => __( 'media file' ),
            'download_limit'          => __( 'download limit' ),
            'download_expiry_days'    => __( 'download expiry' ),
            'activations_limit'       => __( 'activation limit' ),
            'license_expires_in_days' => __( 'license lifetime' ),
        ];
    }

    /**
     * @since 1.0.0
     *
     * @param  Product               $product  Saved product.
     * @param  array<string, mixed>  $state    Validated state.
     *
     * @return void
     */
    public static function save( Product $product, array $state ): void
    {
        $files = app( DigitalFileService::class );
        $user  = auth()->user();
        $keep  = [];

        foreach ( array_values( (array) ( $state['files'] ?? [] ) ) as $row ) {
            $media      = 'media' === ( $row['source'] ?? 'path' );
            $attributes = [
                'label'             => trim( sanitizeText( (string) $row['label'] ) ),
                'version'           => '' === trim( (string) ( $row['version'] ?? '' ) ) ? null : trim( sanitizeText( (string) $row['version'] ) ),
                'is_streaming_only' => (bool) ( $row['is_streaming_only'] ?? false ),
                'is_archived'       => (bool) ( $row['is_archived'] ?? false ),
                'media_id'          => $media ? (int) $row['media_id'] : null,
                'disk'              => $media ? null : (string) $row['disk'],
                'path'              => $media ? null : ltrim( (string) $row['path'], '/' ),
            ];

            $existing = isset( $row['id'] )
                ? DigitalFile::query()->where( 'product_id', $product->id )->whereKey( (int) $row['id'] )->first()
                : null;

            // Files are their own resource: the panel needs the same
            // `digitalFile.*` abilities as the Digital files screen.
            if ( null === $existing ) {
                if ( ! Authorization::allows( $user, 'digitalFile.create' ) ) {
                    throw ProductWriteException::field( 'files', 'forbidden', __( 'You may not add downloadable files.' ) );
                }

                $file = $files->create( $attributes + [ 'product_id' => $product->id ] );
            } elseif ( self::fileChanged( $existing, $attributes ) ) {
                if ( ! Authorization::allows( $user, 'digitalFile.update', $existing ) ) {
                    throw ProductWriteException::field( 'files', 'forbidden', __( 'You may not change ":file".', [ 'file' => (string) $existing->label ] ) );
                }

                $file = $files->update( $existing, $attributes );
            } else {
                $file = $existing;
            }

            $keep[] = (int) $file->id;
        }

        // The engine refuses to delete a file customers bought; the whole
        // save rolls back and the panel says to archive it instead.
        foreach ( DigitalFile::query()->where( 'product_id', $product->id )->whereNull( 'product_variant_id' )->whereNotIn( 'id', $keep )->get() as $file ) {
            if ( ! Authorization::allows( $user, 'digitalFile.delete', $file ) ) {
                throw ProductWriteException::field( 'files', 'forbidden', __( 'You may not remove ":file".', [ 'file' => (string) $file->label ] ) );
            }

            try {
                $files->delete( $file );
            } catch ( DigitalFileInUseException $exception ) {
                throw ProductWriteException::field( 'files', 'file-in-use', __( 'Customers bought ":file", so it can\'t be removed. Keep it and turn on Archived instead.', [ 'file' => (string) $file->label ] ) );
            }
        }

        // The engine replaces each top-level meta key, so start from the
        // stored values and change only the keys this panel manages
        // (licensing.types, set through the API, must survive).
        $digital   = self::withManaged( (array) ( $product->meta['digital'] ?? [] ), [
            'download_limit'       => self::intOrNull( $state['download_limit'] ?? null ),
            'download_expiry_days' => self::intOrNull( $state['download_expiry_days'] ?? null ),
        ] );
        $licensing = self::withManaged( (array) ( $product->meta['licensing'] ?? [] ), [
            'enabled'           => (bool) ( $state['licensing_enabled'] ?? false ),
            'activations_limit' => self::intOrNull( $state['activations_limit'] ?? null ),
            'expires_in_days'   => self::intOrNull( $state['license_expires_in_days'] ?? null ),
        ] );

        app( ProductService::class )->update( $product, [ 'meta' => [
            'digital'   => $digital,
            'licensing' => $licensing,
        ] ] );
    }

    /**
     * The panel's props: the chosen media files' names and sizes, whether
     * the media library is installed, the allowed disks, and the store's
     * download defaults.
     *
     * @since 1.0.0
     *
     * @param  Product|null          $product  The product, or null when creating.
     * @param  Authenticatable|null  $user     The current user.
     * @param  array<string, mixed>  $state    The panel state the page sends.
     *
     * @return array{mediaDetails: object, mediaLibrary: bool, diskOptions: array<int, array{value: string, label: string}>, defaultDisk: string, defaultLimit: int, defaultExpiry: int}
     */
    public static function props( ?Product $product, ?Authenticatable $user, array $state ): array
    {
        $mediaIds = array_filter( array_map(
            static fn ( mixed $file ): ?int => is_array( $file ) && 'media' === ( $file['source'] ?? 'path' ) && is_numeric( $file['media_id'] ?? null ) ? (int) $file['media_id'] : null,
            (array) ( $state['files'] ?? [] ),
        ) );

        $saved = null === $product ? [] : DigitalFile::query()
            ->where( 'product_id', $product->id )
            ->whereNotNull( 'media_id' )
            ->pluck( 'media_id' )
            ->map( static fn ( mixed $id ): int => (int) $id )
            ->all();

        return [
            'mediaDetails'  => (object) self::mediaDetails( array_values( array_unique( $mediaIds ) ), $saved ),
            'mediaLibrary'  => ProductMedia::libraryInstalled(),
            'diskOptions'   => array_map( static fn ( string $disk ): array => [ 'value' => $disk, 'label' => $disk ], self::allowedDisks() ),
            'defaultDisk'   => self::defaultDisk(),
            'defaultLimit'  => (int) config( 'artisanpack.ecommerce.digital.download_limit', 5 ),
            'defaultExpiry' => (int) config( 'artisanpack.ecommerce.digital.download_expiry_days', 30 ),
        ];
    }

    /**
     * File names and sizes of media-library items, for the file chips,
     * keyed by media id. Empty when the library isn't installed; an item
     * that can't be found is left out.
     *
     * The ids come from client-writable state, so an item is only named
     * when the product's saved files already use it or the user may view
     * it in the media library; any other id would let a user read the
     * library's file names.
     *
     * @since 1.0.0
     *
     * @param  array<int, int>  $ids       Media ids.
     * @param  array<int, int>  $savedIds  Media ids the product's saved files use.
     *
     * @return array<int, array{name: string, size: string|null}>
     */
    protected static function mediaDetails( array $ids, array $savedIds = [] ): array
    {
        $model = DigitalFile::MEDIA_MODEL;

        if ( [] === $ids || ! class_exists( $model ) ) {
            return [];
        }

        $details = [];

        foreach ( $model::query()->whereKey( $ids )->get() as $media ) {
            if ( ! in_array( (int) $media->getKey(), $savedIds, true ) && ! Gate::allows( 'view', $media ) ) {
                continue;
            }

            $details[ (int) $media->getKey() ] = [
                'name' => (string) ( $media->getAttribute( 'file_name' ) ?? '' ),
                'size' => method_exists( $media, 'humanFileSize' ) && null !== $media->getAttribute( 'file_size' ) ? (string) $media->humanFileSize() : null,
            ];
        }

        return $details;
    }

    /**
     * The engine's allowed digital disks.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    protected static function allowedDisks(): array
    {
        return DigitalDisks::allowed();
    }

    /**
     * The default digital disk.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected static function defaultDisk(): string
    {
        return DigitalDisks::default();
    }

    /**
     * Rule: a path inside the disk (no `..`, not absolute), as the engine
     * requires.
     *
     * @since 1.0.0
     *
     * @return Closure
     */
    protected static function relativePath(): Closure
    {
        return DigitalDisks::relativePath();
    }

    /**
     * A stored number as form text.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  Stored value.
     *
     * @return string
     */
    protected static function stringOrEmpty( mixed $value ): string
    {
        return is_numeric( $value ) ? (string) (int) $value : '';
    }

    /**
     * `$stored` with the managed keys set (or removed when null), other keys
     * kept as they were.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $stored   The stored meta section.
     * @param  array<string, mixed>  $managed  The managed keys' new values.
     *
     * @return array<string, mixed>
     */
    protected static function withManaged( array $stored, array $managed ): array
    {
        foreach ( $managed as $key => $value ) {
            if ( null === $value ) {
                unset( $stored[ $key ] );
            } else {
                $stored[ $key ] = $value;
            }
        }

        return $stored;
    }

    /**
     * Per-row media rules: a newly chosen media item must be one the user
     * may view (see {@see DigitalDisks::viewableMedia()}). The media a row's
     * saved file already uses stays valid, resolved by the row's `id` on
     * this product, so a client can't vouch for an id by typing it.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state    Panel state.
     * @param  Product|null          $product  The saved product.
     *
     * @return array<string, array<int, mixed>>
     */
    protected static function mediaRules( array $state, ?Product $product ): array
    {
        $files = array_values( (array) ( $state['files'] ?? [] ) );
        $ids   = array_values( array_filter( array_map( static fn ( mixed $row ): ?int => is_array( $row ) && is_numeric( $row['id'] ?? null ) ? (int) $row['id'] : null, $files ) ) );
        $saved = null === $product || [] === $ids ? [] : DigitalFile::query()
            ->where( 'product_id', $product->id )
            ->whereNull( 'product_variant_id' )
            ->whereKey( $ids )
            ->whereNotNull( 'media_id' )
            ->pluck( 'media_id', 'id' )
            ->all();
        $rules = [];

        foreach ( $files as $index => $row ) {
            $savedMedia = is_array( $row ) && is_numeric( $row['id'] ?? null ) ? ( $saved[ (int) $row['id'] ] ?? null ) : null;

            $rules[ "files.{$index}.media_id" ] = [ DigitalDisks::viewableMedia( null === $savedMedia ? [] : [ (int) $savedMedia ] ) ];
        }

        return $rules;
    }

    /**
     * Whether a row's attributes differ from its saved file, so an
     * untouched file needs no `digitalFile.update` and isn't rewritten.
     *
     * @since 1.0.0
     *
     * @param  DigitalFile           $file        Saved file.
     * @param  array<string, mixed>  $attributes  The row's attributes.
     *
     * @return bool
     */
    protected static function fileChanged( DigitalFile $file, array $attributes ): bool
    {
        return $attributes['label'] !== (string) $file->label
            || $attributes['version'] !== ( null === $file->version ? null : (string) $file->version )
            || $attributes['is_streaming_only'] !== (bool) $file->is_streaming_only
            || $attributes['is_archived'] !== ( null !== $file->archived_at )
            || $attributes['media_id'] !== ( null === $file->media_id ? null : (int) $file->media_id )
            || $attributes['disk'] !== ( null === $file->disk ? null : (string) $file->disk )
            || $attributes['path'] !== ( null === $file->path ? null : (string) $file->path );
    }

    /**
     * A version can be changed but not cleared on a saved file that has
     * one: the engine emails buyers whenever a saved version changes,
     * including to nothing. The stored versions load in one query.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state    Panel state.
     * @param  Product|null          $product  The saved product.
     *
     * @return array<string, array<int, string>>
     */
    protected static function savedVersionRules( array $state, ?Product $product ): array
    {
        $files = array_values( (array) ( $state['files'] ?? [] ) );
        $ids   = array_values( array_filter( array_map( static fn ( mixed $row ): ?int => is_array( $row ) && is_numeric( $row['id'] ?? null ) ? (int) $row['id'] : null, $files ) ) );

        if ( null === $product || [] === $ids ) {
            return [];
        }

        $versioned = DigitalFile::query()
            ->where( 'product_id', $product->id )
            ->whereKey( $ids )
            ->whereNotNull( 'version' )
            ->pluck( 'id' )
            ->map( static fn ( mixed $id ): int => (int) $id )
            ->all();
        $rules     = [];

        foreach ( $files as $index => $row ) {
            if ( is_array( $row ) && is_numeric( $row['id'] ?? null ) && in_array( (int) $row['id'], $versioned, true ) ) {
                $rules[ "files.{$index}.version" ] = [ 'required', 'string', 'max:60' ];
            }
        }

        return $rules;
    }

    /**
     * Form text as a number, or null.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  Input.
     *
     * @return int|null
     */
    protected static function intOrNull( mixed $value ): ?int
    {
        return is_numeric( $value ) ? (int) $value : null;
    }
}
