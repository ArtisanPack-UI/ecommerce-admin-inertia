<?php

/**
 * Notification template editor logic.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Notifications;

use ArtisanPackUI\Ecommerce\Exceptions\NotificationTemplateException;
use ArtisanPackUI\Ecommerce\Models\NotificationTemplate;
use ArtisanPackUI\Ecommerce\Services\NotificationTemplateService;
use Illuminate\Support\Facades\RateLimiter;
use JsonException;
use stdClass;

/**
 * What the notification template editor checks and renders (spec §7.8).
 *
 * The Inertia counterpart of the rules in ecommerce-admin-livewire's
 * `Notifications\Edit`: the source and preview data caps, the JSON-object
 * check on the preview data, the per-user preview limit, the rendered output
 * cap, the line a Twig error points at, how an SMS splits into messages and
 * the Twig a variable inserts. The editor's JSON preview route, its save and
 * its test send all go through here, so they refuse the same input with the
 * same messages.
 *
 * Errors are reported per field, with the field names the editor posts:
 * `subject`, `body` and `preview_json`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class TemplateEditor
{
    /**
     * Test sends allowed per user per minute.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const TEST_SENDS_PER_MINUTE = 5;

    /**
     * Locales a translation can always be added in, besides those in use.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const DEFAULT_LOCALES = [ 'en', 'es', 'fr', 'de' ];

    /**
     * Longest subject source, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_SUBJECT = 2000;

    /**
     * Longest body source, in characters. Matches the engine's API limit, so
     * any template the API accepts can be edited here; the preview's cost is
     * bounded by its rate limit and output cap instead.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_BODY = 100000;

    /**
     * Previews allowed per user per minute.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PREVIEWS_PER_MINUTE = 60;

    /**
     * Longest rendered subject plus body the preview shows, in bytes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_PREVIEW_OUTPUT = 1048576;

    /**
     * Largest preview data, in bytes of JSON.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_PREVIEW_BYTES = 65536;

    /**
     * Most entries any one list or object in the preview data may have, so
     * nested loops in a template can't be made to run for minutes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_PREVIEW_ITEMS = 100;

    /**
     * The hook that changes the locales a translation can be added in.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const LOCALES_FILTER = 'ap.ecommerceAdminInertia.notifications.locales';

    /**
     * The rate limiter key prefix of the preview.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PREVIEW_LIMITER = 'ecommerce-admin:notification-preview:';

    /**
     * The rate limiter key prefix of the test send.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TEST_LIMITER = 'ecommerce-admin:notification-test:';

    /**
     * Renders a preview of unsaved sources, or the problems that stop it.
     *
     * Checks the size caps and the preview data first, then the user's
     * preview limit, then renders through
     * `NotificationTemplateService::preview()` and caps the output. With
     * errors, `subject` is null and `body` empty.
     *
     * @since 1.0.0
     *
     * @param  NotificationTemplate  $template     The template.
     * @param  string                $subject      Subject source.
     * @param  string                $body         Body source.
     * @param  string                $previewJson  Preview data as JSON.
     * @param  int|string|null       $userId       The user the preview limit counts for.
     *
     * @return array{subject: string|null, body: string, errors: array<int, array{field: string, message: string, line: int|null}>}
     */
    public static function preview( NotificationTemplate $template, string $subject, string $body, string $previewJson, int|string|null $userId ): array
    {
        $failed = static fn ( array $errors ): array => [ 'subject' => null, 'body' => '', 'errors' => $errors ];
        $limit  = self::limitError( $subject, $body, $previewJson );

        if ( null !== $limit ) {
            return $failed( [ $limit ] );
        }

        $data = self::previewData( $previewJson );

        if ( null === $data ) {
            return $failed( [ self::notAnObject() ] );
        }

        $key = self::PREVIEW_LIMITER . $userId;

        if ( RateLimiter::tooManyAttempts( $key, self::PREVIEWS_PER_MINUTE ) ) {
            return $failed( [ self::error( 'body', __( 'The preview is paused after too many updates. It refreshes again in :seconds seconds.', [ 'seconds' => RateLimiter::availableIn( $key ) ] ), null ) ] );
        }

        RateLimiter::hit( $key, 60 );

        try {
            $rendered = app( NotificationTemplateService::class )->preview(
                $template,
                self::hasSubject( $template ) ? $subject : null,
                $body,
                $data,
            );
        } catch ( NotificationTemplateException $exception ) {
            return $failed( self::errorsFrom( $exception ) );
        }

        if ( strlen( (string) $rendered['subject'] ) + strlen( (string) $rendered['body'] ) > self::MAX_PREVIEW_OUTPUT ) {
            return $failed( [ self::error( 'body', __( 'The rendered template is over :max KB, too long to preview or send. Shorten its loops and lists.', [ 'max' => intdiv( self::MAX_PREVIEW_OUTPUT, 1024 ) ] ), null ) ] );
        }

        return [
            'subject' => null === $rendered['subject'] ? null : (string) $rendered['subject'],
            'body'    => (string) $rendered['body'],
            'errors'  => [],
        ];
    }

    /**
     * The first size limit the sources or preview data break, checked before
     * anything is rendered.
     *
     * @since 1.0.0
     *
     * @param  string  $subject      Subject source.
     * @param  string  $body         Body source.
     * @param  string  $previewJson  Preview data as JSON.
     *
     * @return array{field: string, message: string, line: int|null}|null
     */
    public static function limitError( string $subject, string $body, string $previewJson ): ?array
    {
        if ( mb_strlen( $subject ) > self::MAX_SUBJECT ) {
            return self::error( 'subject', __( 'Keep the subject to :max characters or fewer.', [ 'max' => self::MAX_SUBJECT ] ), null );
        }

        if ( mb_strlen( $body ) > self::MAX_BODY ) {
            return self::error( 'body', __( 'Keep the body to :max characters or fewer.', [ 'max' => self::MAX_BODY ] ), null );
        }

        if ( strlen( $previewJson ) > self::MAX_PREVIEW_BYTES ) {
            return self::error( 'preview_json', __( 'Keep the preview data to :max KB or less.', [ 'max' => intdiv( self::MAX_PREVIEW_BYTES, 1024 ) ] ), null );
        }

        $data = self::previewData( $previewJson );

        if ( null !== $data && self::exceedsItems( $data ) ) {
            return self::error( 'preview_json', __( 'Lists in the preview data can have at most :max items.', [ 'max' => self::MAX_PREVIEW_ITEMS ] ), null );
        }

        return null;
    }

    /**
     * The preview data, or null when it is not a JSON object. Empty JSON is
     * an empty object.
     *
     * @since 1.0.0
     *
     * @param  string  $previewJson  Preview data as JSON.
     *
     * @return array<string, mixed>|null
     */
    public static function previewData( string $previewJson ): ?array
    {
        $json = trim( $previewJson );

        if ( '' === $json ) {
            return [];
        }

        try {
            $data = json_decode( $json, false, 64, JSON_THROW_ON_ERROR );
        } catch ( JsonException ) {
            return null;
        }

        if ( ! $data instanceof stdClass ) {
            return null;
        }

        return (array) json_decode( $json, true, 64, JSON_THROW_ON_ERROR );
    }

    /**
     * The "not a JSON object" error of the preview data.
     *
     * @since 1.0.0
     *
     * @return array{field: string, message: string, line: int|null}
     */
    public static function notAnObject(): array
    {
        return self::error( 'preview_json', __( 'The preview data must be a JSON object.' ), null );
    }

    /**
     * An engine template error list as editor errors, each under the field
     * it belongs to, with the line it points at when it names one.
     *
     * @since 1.0.0
     *
     * @param  NotificationTemplateException  $exception  The error.
     *
     * @return array<int, array{field: string, message: string, line: int|null}>
     */
    public static function errorsFrom( NotificationTemplateException $exception ): array
    {
        $errors = [];

        foreach ( $exception->errors as $error ) {
            $field = match ( (string) ( $error['field'] ?? '' ) ) {
                'subject'      => 'subject',
                'preview_data' => 'preview_json',
                default        => 'body',
            };
            $message = (string) ( $error['message'] ?? $exception->getMessage() );

            $errors[] = self::error(
                $field,
                $message,
                isset( $error['line'] ) && is_numeric( $error['line'] ) ? (int) $error['line'] : self::errorLine( $message ),
            );
        }

        return $errors;
    }

    /**
     * The errors grouped by field, for a validation error bag.
     *
     * @since 1.0.0
     *
     * @param  array<int, array{field: string, message: string, line?: int|null}>  $errors  Editor errors.
     *
     * @return array<string, array<int, string>>
     */
    public static function messagesByField( array $errors ): array
    {
        $messages = [];

        foreach ( $errors as $error ) {
            $messages[ $error['field'] ][] = $error['message'];
        }

        return $messages;
    }

    /**
     * The line a template error points at, read from its "Line N:" prefix.
     *
     * The engine puts the line only in the message, so this matches the
     * translated prefixes of its two line-bearing messages. Null when the
     * message carries no line.
     *
     * @since 1.0.0
     *
     * @param  string  $message  The error message.
     *
     * @return int|null
     */
    public static function errorLine( string $message ): ?int
    {
        $templates = [
            __( 'Line :line: :message' ),
            __( 'Line :line: ":variable" is not an available variable for this template.' ),
        ];

        foreach ( $templates as $template ) {
            $position = strpos( $template, ':line' );

            if ( false === $position ) {
                continue;
            }

            $prefix  = substr( $template, 0, $position );
            $pattern = '' === $prefix ? '/^(\d+)/u' : '/' . preg_quote( $prefix, '/' ) . '(\d+)/u';

            if ( 1 === preg_match( $pattern, $message, $matches ) ) {
                return max( 1, (int) $matches[1] );
            }
        }

        return null;
    }

    /**
     * Code editor diagnostics for one field: each error with a line.
     *
     * @since 1.0.0
     *
     * @param  array<int, array{field: string, message: string, line?: int|null}>  $errors  Editor errors.
     * @param  string                                                              $field   Field name.
     *
     * @return array<int, array{line: int, message: string, severity: string}>
     */
    public static function diagnosticsFor( array $errors, string $field ): array
    {
        $diagnostics = [];

        foreach ( $errors as $error ) {
            $line = $error['line'] ?? null;

            if ( $field !== ( $error['field'] ?? null ) || ! is_int( $line ) ) {
                continue;
            }

            $diagnostics[] = [ 'line' => $line, 'message' => (string) $error['message'], 'severity' => 'error' ];
        }

        return $diagnostics;
    }

    /**
     * How an SMS splits: its length, the most the messages it takes can
     * hold, and how many messages that is.
     *
     * Text in the GSM 7-bit alphabet fits 160 characters in one message and
     * 153 in each part of a longer one (extension characters such as `€`
     * count twice); anything else is sent as UCS-2, at 70 and 67 (emoji
     * count twice). A character never splits across two messages, so an
     * extension character or emoji that would straddle a boundary starts
     * the next message.
     *
     * @since 1.0.0
     *
     * @param  string  $text  The rendered message.
     *
     * @return array{characters: int, limit: int, messages: int}
     */
    public static function smsSegments( string $text ): array
    {
        $basic     = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
        $extension = "^{}\\[~]|€\f";
        $septets   = [];
        $isGsm     = true;

        foreach ( mb_str_split( $text ) as $character ) {
            if ( str_contains( $basic, $character ) ) {
                $septets[] = 1;
            } elseif ( str_contains( $extension, $character ) ) {
                $septets[] = 2;
            } else {
                $isGsm = false;

                break;
            }
        }

        if ( $isGsm ) {
            $units  = $septets;
            $single = 160;
            $part   = 153;
        } else {
            $units = array_map(
                static fn ( string $character ): int => intdiv( strlen( (string) mb_convert_encoding( $character, 'UTF-16BE', 'UTF-8' ) ), 2 ),
                mb_str_split( $text ),
            );
            $single = 70;
            $part   = 67;
        }

        $characters = array_sum( $units );
        $messages   = 1;

        if ( $characters > $single ) {
            $used = 0;

            foreach ( $units as $unit ) {
                if ( $used + $unit > $part ) {
                    $messages++;
                    $used = 0;
                }

                $used += $unit;
            }
        }

        return [
            'characters' => $characters,
            'limit'      => 1 === $messages ? $single : $messages * $part,
            'messages'   => $messages,
        ];
    }

    /**
     * Each declared variable with the Twig to insert for it. Paths through a
     * list (`Order.items.*.name`) insert a loop over the list, one nested
     * loop per list (`item`, `item2`, …) for paths through several.
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $paths  Declared variable paths.
     *
     * @return array<int, array{path: string, snippet: string}>
     */
    public static function variableSnippets( array $paths ): array
    {
        $snippets = [];

        foreach ( $paths as $path ) {
            $path       = (string) $path;
            $snippets[] = [ 'path' => $path, 'snippet' => self::variableSnippet( $path ) ];
        }

        return $snippets;
    }

    /**
     * Whether the template's channel carries a subject line.
     *
     * @since 1.0.0
     *
     * @param  NotificationTemplate  $template  The template.
     *
     * @return bool
     */
    public static function hasSubject( NotificationTemplate $template ): bool
    {
        return 'mail' === $template->channel || null !== $template->subject;
    }

    /**
     * Locales the template is not translated into yet: the defaults and the
     * store's default locale, after the
     * `ap.ecommerceAdminInertia.notifications.locales` filter, less the ones
     * in use. Values that don't look like a locale code are dropped.
     *
     * @since 1.0.0
     *
     * @param  NotificationTemplate  $template  The template.
     *
     * @return array<int, string>
     */
    public static function availableLocales( NotificationTemplate $template ): array
    {
        $used = NotificationTemplate::query()
            ->where( 'key', $template->key )
            ->where( 'channel', $template->channel )
            ->pluck( 'locale' )
            ->map( static fn ( mixed $locale ): string => (string) $locale )
            ->all();

        /**
         * Filters the locales a notification template can be translated
         * into, besides those it is translated into already.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceAdminInertia.notifications.locales
         *
         * @param  array<int, string>  $locales  Locale codes, such as `en` or `pt_BR`.
         *
         * @return array<int, string>
         */
        $locales = (array) applyFilters(
            self::LOCALES_FILTER,
            array_values( array_unique( [ ...self::DEFAULT_LOCALES, app( NotificationTemplateService::class )->defaultLocale() ] ) ),
        );

        $locales = array_filter(
            array_map( static fn ( mixed $locale ): string => is_scalar( $locale ) ? (string) $locale : '', $locales ),
            static fn ( string $locale ): bool => 1 === preg_match( '/^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})*$/', $locale ),
        );

        return array_values( array_diff( array_unique( $locales ), $used ) );
    }

    /**
     * The Twig to insert for one variable path: a plain output, or one loop
     * per list the path runs through, with the field inside the innermost.
     *
     * @since 1.0.0
     *
     * @param  string  $path  The variable path.
     *
     * @return string
     */
    private static function variableSnippet( string $path ): string
    {
        $endsInList = str_ends_with( $path, '.*' );
        $segments   = explode( '.*.', $endsInList ? substr( $path, 0, -2 ) : $path );

        if ( 1 === count( $segments ) && ! $endsInList ) {
            return '{{ ' . $path . ' }}';
        }

        $field  = $endsInList ? null : array_pop( $segments );
        $open   = '';
        $close  = '';
        $source = null;

        foreach ( $segments as $index => $list ) {
            $loop   = 0 === $index ? 'item' : 'item' . ( $index + 1 );
            $open .= '{% for ' . $loop . ' in ' . ( null === $source ? $list : $source . '.' . $list ) . ' %}';
            $close .= '{% endfor %}';
            $source = $loop;
        }

        return $open . '{{ ' . $source . ( null === $field ? '' : '.' . $field ) . ' }}' . $close;
    }

    /**
     * An editor error.
     *
     * @since 1.0.0
     *
     * @param  string    $field    `subject`, `body` or `preview_json`.
     * @param  string    $message  The message.
     * @param  int|null  $line     The line it points at, if any.
     *
     * @return array{field: string, message: string, line: int|null}
     */
    private static function error( string $field, string $message, ?int $line ): array
    {
        return [ 'field' => $field, 'message' => $message, 'line' => $line ];
    }

    /**
     * Whether any array in `$data`, at any depth, has more than
     * {@see self::MAX_PREVIEW_ITEMS} entries.
     *
     * @since 1.0.0
     *
     * @param  array<mixed>  $data  Decoded preview data.
     *
     * @return bool
     */
    private static function exceedsItems( array $data ): bool
    {
        if ( count( $data ) > self::MAX_PREVIEW_ITEMS ) {
            return true;
        }

        foreach ( $data as $value ) {
            if ( is_array( $value ) && self::exceedsItems( $value ) ) {
                return true;
            }
        }

        return false;
    }
}
