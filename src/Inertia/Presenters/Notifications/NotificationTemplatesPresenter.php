<?php

/**
 * Notification templates presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Notifications;

use ArtisanPackUI\Ecommerce\Models\NotificationTemplate;
use ArtisanPackUI\Ecommerce\Services\NotificationTemplateService;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Notifications\TemplateEditor;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\ControlOptions;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Locale;

/**
 * Props of the notification templates list and editor (spec §7.8).
 *
 * The labels, icons and "last edited" rules of ecommerce-admin-livewire's
 * `Notifications\Index`, and the editor's props (typed as
 * `NotificationTemplatesPageProps` and `NotificationTemplateEditPageProps` in
 * `@artisanpack-ui/ecommerce-admin-core`).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class NotificationTemplatesPresenter
{
    /**
     * The list's props: the templates grouped by key (by label), each row a
     * channel and locale, after the channel and locale filters.
     *
     * @since 1.0.0
     *
     * @param  string  $channel  The channel filter; empty for every channel.
     * @param  string  $locale   The locale filter; empty for every locale.
     *
     * @return array<string, mixed>
     */
    public static function index( string $channel, string $locale ): array
    {
        $rows = NotificationTemplate::query()
            ->orderBy( 'key' )
            ->orderBy( 'channel' )
            ->orderBy( 'locale' )
            ->get( [ 'id', 'key', 'channel', 'locale', 'subject', 'body', 'is_active', 'created_at', 'updated_at' ] );

        $channels = $rows->pluck( 'channel' )->map( static fn ( mixed $value ): string => (string) $value )->unique()->sort()->values();
        $locales  = $rows->pluck( 'locale' )->map( static fn ( mixed $value ): string => (string) $value )->unique()->sort()->values();

        $filtered = $rows
            ->when( '' !== $channel, static fn ( Collection $collection ) => $collection->where( 'channel', $channel ) )
            ->when( '' !== $locale, static fn ( Collection $collection ) => $collection->where( 'locale', $locale ) );

        $groups = $filtered
            ->groupBy( 'key' )
            ->map( static function ( Collection $templates, string $key ): array {
                $label = self::label( $templates->first() );

                return [
                    'key'       => $key,
                    'label'     => $label,
                    'caption'   => __( ':template templates', [ 'template' => $label ] ),
                    'templates' => $templates->map( static fn ( NotificationTemplate $template ): array => self::row( $template, $label ) )->values()->all(),
                ];
            } )
            ->sortBy( 'label', SORT_NATURAL | SORT_FLAG_CASE )
            ->values()
            ->all();

        return [
            'groups'         => $groups,
            'total'          => $rows->count(),
            'channelOptions' => ControlOptions::from( $channels->map( static fn ( string $value ): array => [ 'id' => $value, 'name' => self::channelLabel( $value ) ] )->all() ),
            'localeOptions'  => ControlOptions::from( $locales->map( static fn ( string $value ): array => [ 'id' => $value, 'name' => self::localeLabel( $value ) ] )->all() ),
            'filters'        => [ 'channel' => $channel, 'locale' => $locale ],
            'filtersActive'  => '' !== $channel || '' !== $locale,
            'urls'           => [ 'index' => AdminRoutes::url( 'notifications.index' ) ],
        ];
    }

    /**
     * The editor's props, with the preview of the stored copy.
     *
     * @since 1.0.0
     *
     * @param  NotificationTemplate                                                 $template    The template.
     * @param  bool                                                                 $canUpdate   Whether the user may edit it.
     * @param  array{subject: string|null, body: string, errors: array<int, array>}  $preview     The preview of the stored copy.
     * @param  array<int, array{field: string, message: string, line: int|null}>    $saveErrors  Every error of a failed save, if one just failed.
     *
     * @return array<string, mixed>
     */
    public static function edit( NotificationTemplate $template, bool $canUpdate, array $preview, array $saveErrors ): array
    {
        $service  = app( NotificationTemplateService::class );
        $id       = (int) $template->id;
        $siblings = NotificationTemplate::query()
            ->where( 'key', $template->key )
            ->where( 'channel', $template->channel )
            ->orderBy( 'locale' )
            ->get( [ 'id', 'locale' ] );

        return [
            'template'     => [
                'id'       => $id,
                'key'      => (string) $template->key,
                'channel'  => (string) $template->channel,
                'locale'   => (string) $template->locale,
                'isActive' => (bool) $template->is_active,
            ],
            'label'        => self::label( $template ),
            'channelLabel' => self::channelLabel( (string) $template->channel ),
            'hasSubject'   => TemplateEditor::hasSubject( $template ),
            'isHtml'       => 'mail' === $template->channel,
            'isSms'        => 'sms' === $template->channel,
            'hasDefault'   => null !== $template->definition(),
            'canUpdate'    => $canUpdate,
            'form'         => self::form( $template ),
            'preview'      => self::preview( $template, $preview ),
            'saveErrors'   => $saveErrors,
            'variables'    => TemplateEditor::variableSnippets( $service->declaredVariables( $template ) ),
            'translations' => $siblings->map( static fn ( NotificationTemplate $row ): array => [
                'id'      => (int) $row->id,
                'locale'  => (string) $row->locale,
                'label'   => self::localeLabel( (string) $row->locale ),
                'current' => (int) $row->id === $id,
                'url'     => AdminRoutes::url( 'notifications.edit', [ 'template' => $row->id ] ),
            ] )->all(),
            'newLocales'   => $canUpdate ? ControlOptions::from( array_map(
                static fn ( string $locale ): array => [ 'id' => $locale, 'name' => self::localeLabel( $locale ) ],
                TemplateEditor::availableLocales( $template ),
            ) ) : [],
            'limits'       => [
                'subject'      => TemplateEditor::MAX_SUBJECT,
                'body'         => TemplateEditor::MAX_BODY,
                'previewBytes' => TemplateEditor::MAX_PREVIEW_BYTES,
                'previewItems' => TemplateEditor::MAX_PREVIEW_ITEMS,
            ],
            'urls'         => [
                'index'        => AdminRoutes::has( 'notifications.index' ) ? AdminRoutes::url( 'notifications.index' ) : null,
                'update'       => AdminRoutes::url( 'notifications.update', [ 'template' => $id ] ),
                'preview'      => AdminRoutes::url( 'notifications.preview', [ 'template' => $id ] ),
                'active'       => AdminRoutes::url( 'notifications.active', [ 'template' => $id ] ),
                'reset'        => AdminRoutes::url( 'notifications.reset', [ 'template' => $id ] ),
                'translations' => AdminRoutes::url( 'notifications.translations.store', [ 'template' => $id ] ),
                'test'         => AdminRoutes::url( 'notifications.test', [ 'template' => $id ] ),
            ],
        ];
    }

    /**
     * A preview as the editor shows it (typed as `NotificationPreview` in
     * `-core`): the rendered copy, its errors, the body's code-editor
     * diagnostics, and for SMS how the text splits into messages.
     *
     * @since 1.0.0
     *
     * @param  NotificationTemplate                                                                                         $template  The template.
     * @param  array{subject: string|null, body: string, errors: array<int, array{field: string, message: string, line: int|null}>}  $preview   The rendered preview.
     *
     * @return array<string, mixed>
     */
    public static function preview( NotificationTemplate $template, array $preview ): array
    {
        return [
            'subject'     => $preview['subject'],
            'body'        => $preview['body'],
            'errors'      => $preview['errors'],
            'diagnostics' => [
                'subject' => TemplateEditor::diagnosticsFor( $preview['errors'], 'subject' ),
                'body'    => TemplateEditor::diagnosticsFor( $preview['errors'], 'body' ),
            ],
            'sms'         => 'sms' === $template->channel ? TemplateEditor::smsSegments( $preview['body'] ) : null,
        ];
    }

    /**
     * The form values of a template's stored copy.
     *
     * @since 1.0.0
     *
     * @param  NotificationTemplate  $template  The template.
     *
     * @return array{subject: string, body: string, preview_json: string}
     */
    public static function form( NotificationTemplate $template ): array
    {
        return [
            'subject'      => (string) ( $template->subject ?? '' ),
            'body'         => (string) $template->body,
            'preview_json' => (string) json_encode(
                (object) ( (array) $template->preview_data ),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            ),
        ];
    }

    /**
     * A template's name: its catalog label, or its key as a headline.
     *
     * @since 1.0.0
     *
     * @param  NotificationTemplate  $template  The template.
     *
     * @return string
     */
    public static function label( NotificationTemplate $template ): string
    {
        $definition = $template->definition();

        return null === $definition ? Str::headline( (string) $template->key ) : (string) $definition->label();
    }

    /**
     * A readable name for a channel.
     *
     * @since 1.0.0
     *
     * @param  string  $channel  Channel key.
     *
     * @return string
     */
    public static function channelLabel( string $channel ): string
    {
        return match ( $channel ) {
            'mail'     => __( 'Email' ),
            'database' => __( 'In-app' ),
            'sms'      => __( 'SMS' ),
            default    => Str::headline( $channel ),
        };
    }

    /**
     * The Lucide icon drawn beside a channel's name.
     *
     * @since 1.0.0
     *
     * @param  string  $channel  Channel key.
     *
     * @return string
     */
    public static function channelIcon( string $channel ): string
    {
        return match ( $channel ) {
            'mail'     => 'mail',
            'sms'      => 'message-square',
            'database' => 'bell',
            default    => 'megaphone',
        };
    }

    /**
     * A readable name for a locale, e.g. "German (de)".
     *
     * @since 1.0.0
     *
     * @param  string  $locale  Locale code.
     *
     * @return string
     */
    public static function localeLabel( string $locale ): string
    {
        $name = class_exists( Locale::class ) ? (string) Locale::getDisplayName( $locale, app()->getLocale() ) : '';

        return '' === $name || $name === $locale ? $locale : $name . ' (' . $locale . ')';
    }

    /**
     * Whether a template row's copy differs from what the store shipped.
     *
     * Compares the subject and body with the catalog defaults for the row's
     * locale, so a catalog sync (which re-saves rows when a definition's
     * variables change), switching a row on or off, or a reset to default
     * all leave it reading "Never". A row with no catalog definition on its
     * channel falls back to whether it was saved after it was created.
     *
     * @since 1.0.0
     *
     * @param  NotificationTemplate  $template  The template row.
     *
     * @return bool
     */
    public static function wasEdited( NotificationTemplate $template ): bool
    {
        $definition = $template->definition();

        if ( null !== $definition && $definition->channel() === $template->channel ) {
            $normalize = static fn ( ?string $copy ): string => str_replace( "\r\n", "\n", (string) $copy );

            return $normalize( $template->subject ) !== $normalize( $definition->defaultSubject( $template->locale ) )
                || $normalize( $template->body ) !== $normalize( $definition->defaultBody( $template->locale ) );
        }

        if ( null === $template->updated_at ) {
            return false;
        }

        return null === $template->created_at || $template->updated_at->greaterThan( $template->created_at );
    }

    /**
     * One row of the list (typed as `NotificationTemplateRow` in `-core`).
     *
     * `lastEdited.state` is `never` (the shipped copy), `unknown` (edited,
     * with no saved time) or `edited` (with the localized date).
     *
     * @since 1.0.0
     *
     * @param  NotificationTemplate  $template  The row.
     * @param  string                $label     The template's name.
     *
     * @return array<string, mixed>
     */
    private static function row( NotificationTemplate $template, string $label ): array
    {
        $channel      = (string) $template->channel;
        $channelLabel = self::channelLabel( $channel );
        $localeLabel  = self::localeLabel( (string) $template->locale );
        $edited       = self::wasEdited( $template );

        return [
            'id'           => (int) $template->id,
            'channel'      => $channel,
            'channelLabel' => $channelLabel,
            'channelIcon'  => self::channelIcon( $channel ),
            'locale'       => (string) $template->locale,
            'localeLabel'  => $localeLabel,
            'isActive'     => (bool) $template->is_active,
            'lastEdited'   => match ( true ) {
                $edited && null !== $template->updated_at => [ 'state' => 'edited', 'iso' => $template->updated_at->toIso8601String(), 'label' => LocalizedDate::format( $template->updated_at ) ],
                $edited                                   => [ 'state' => 'unknown', 'iso' => null, 'label' => __( 'Unknown' ) ],
                default                                   => [ 'state' => 'never', 'iso' => null, 'label' => __( 'Never' ) ],
            },
            'editLabel'    => __( 'Edit :template (:channel, :language)', [ 'template' => $label, 'channel' => $channelLabel, 'language' => $localeLabel ] ),
            'url'          => AdminRoutes::url( 'notifications.edit', [ 'template' => $template->id ] ),
        ];
    }
}
