<?php

/**
 * Line and area chart geometry.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

/**
 * The SVG geometry of a line or area chart: the line and area part of the
 * design system's `ChartGeometry` (livewire-ui-components 3.0, itself a port
 * of `chartGeometry` in `@artisanpack-ui/behavior`), so the reports screen
 * draws the same grid, ticks, lines, areas, points and tooltip columns as
 * ecommerce-admin-livewire without a Livewire dependency.
 *
 * Coordinates are strings with one decimal, as JavaScript's `toFixed`
 * writes them. Series take `--apui-chart-1…6` in order: `series` is that
 * number. Bar and donut charts and compact notation are left out: the
 * reports draw ranked lists as bars of their own.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class ChartGeometry
{
    /**
     * The default viewBox width.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const WIDTH = 520;

    /**
     * The default viewBox height.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const HEIGHT = 220;

    /**
     * How many series colors the design system has.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const COLORS = 6;

    /**
     * The largest magnitude the y axis spans.
     *
     * @since 1.0.0
     *
     * @var float
     */
    public const LIMIT = 1e300;

    /**
     * The finest step between y-axis ticks.
     *
     * @since 1.0.0
     *
     * @var float
     */
    public const MIN_STEP = 1e-10;

    /**
     * Space left of the plot, for the tick labels.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const PAD_LEFT = 40;

    /**
     * Space right of the plot.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const PAD_RIGHT = 8;

    /**
     * Space above the plot.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const PAD_TOP = 12;

    /**
     * Space below the plot, for the category labels.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const PAD_BOTTOM = 24;

    /**
     * About how many intervals the y axis has.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const TICK_COUNT = 5;

    /**
     * The most decimals a value or tick prints.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_DIGITS = 10;

    /**
     * Heckbert's nice number: 1, 2, 5 or 10 times a power of ten.
     *
     * @since 1.0.0
     *
     * @param  float  $value  A positive number.
     * @param  bool   $round  Round to the nearest, rather than up.
     *
     * @return float
     */
    public static function niceNumber( float $value, bool $round ): float
    {
        if ( ! ( $value > 0 ) ) {
            return 1.0;
        }

        $base     = self::pow10( self::exponentOf( $value ) );
        $fraction = $value / $base;

        if ( $round ) {
            $nice = $fraction < 1.5 ? 1 : ( $fraction < 3 ? 2 : ( $fraction < 7 ? 5 : 10 ) );
        } else {
            $nice = $fraction <= 1 ? 1 : ( $fraction <= 2 ? 2 : ( $fraction <= 5 ? 5 : 10 ) );
        }

        return $nice * $base;
    }

    /**
     * The y axis's values: nice steps from at or below the smallest value
     * (or zero) to at or above the largest (or zero), about five intervals.
     *
     * @since 1.0.0
     *
     * @param  float|int  $min  The smallest value.
     * @param  float|int  $max  The largest value.
     *
     * @return array<int, float|int>
     */
    public static function ticks( int|float $min, int|float $max ): array
    {
        $low  = min( 0, self::axisValue( $min ) );
        $high = max( 0, self::axisValue( $max ) );

        if ( $high == $low ) {
            $high = $low + 1;
        }

        $range  = max( self::MIN_STEP, (float) ( $high - $low ) );
        $step   = max( self::MIN_STEP, self::niceNumber( self::niceNumber( $range, false ) / self::TICK_COUNT, true ) );
        $digits = max( 0, -self::exponentOf( $step ) );
        $start  = self::roundTo( floor( $low / $step ) * $step, $digits );
        $end    = self::roundTo( ceil( $high / $step ) * $step, $digits );
        $ticks  = [];

        for ( $index = 0; ; $index++ ) {
            $tick    = self::roundTo( $start + $index * $step, $digits );
            $ticks[] = $tick;

            if ( $tick >= $end ) {
                break;
            }
        }

        return $ticks;
    }

    /**
     * A value as the tooltip prints it: up to two decimals, or two
     * significant digits below 1.
     *
     * @since 1.0.0
     *
     * @param  float|int                                     $value    The value.
     * @param  array{prefix?: string|null, suffix?: string|null}  $options  Text around the digits.
     *
     * @return string
     */
    public static function formatValue( int|float $value, array $options = [] ): string
    {
        $magnitude = abs( $value );

        return self::signed( $value, self::plain( $magnitude, self::valueDigits( $magnitude ), true ), (string) ( $options['prefix'] ?? '' ), (string) ( $options['suffix'] ?? '' ) );
    }

    /**
     * The y-axis labels: up to two decimals, or as many as the step needs.
     *
     * @since 1.0.0
     *
     * @param  array<int, float|int>                         $ticks    The tick values.
     * @param  array{prefix?: string|null, suffix?: string|null}  $options  Text around the digits.
     *
     * @return array<int, string>
     */
    public static function formatTicks( array $ticks, array $options = [] ): array
    {
        $ticks  = array_values( $ticks );
        $step   = count( $ticks ) > 1 ? abs( $ticks[1] - $ticks[0] ) : 0;
        $digits = $step > 0 ? min( self::MAX_DIGITS, max( 2, -self::exponentOf( self::niceNumber( (float) $step, true ) ) ) ) : 2;

        return array_map( static fn ( int|float $tick ): string => self::signed( $tick, self::plain( abs( $tick ), $digits, true ), (string) ( $options['prefix'] ?? '' ), (string) ( $options['suffix'] ?? '' ) ), $ticks );
    }

    /**
     * The series color number, 1 to 6, for the series at an index.
     *
     * @since 1.0.0
     *
     * @param  int  $index  The series index.
     *
     * @return int
     */
    public static function color( int $index ): int
    {
        return ( $index % self::COLORS ) + 1;
    }

    /**
     * Everything a line or area chart draws: the same keys and strings as
     * the design system's geometry.
     *
     * @since 1.0.0
     *
     * @param  array<int, array{name: string, data: array<int, mixed>}>                                                          $series   The series.
     * @param  array{type?: string, labels?: array<int, mixed>, width?: float|int, height?: float|int, prefix?: string|null, suffix?: string|null}  $options  The options.
     *
     * @return array<string, mixed>
     */
    public static function compute( array $series, array $options = [] ): array
    {
        $type   = 'line' === ( $options['type'] ?? null ) ? 'line' : 'area';
        $format = [ 'prefix' => $options['prefix'] ?? null, 'suffix' => $options['suffix'] ?? null ];
        $drawn  = array_map( static fn ( array $entry ): array => [
            'name' => (string) ( $entry['name'] ?? '' ),
            'data' => array_map( self::toNumber( ... ), array_values( (array) ( $entry['data'] ?? [] ) ) ),
        ], array_values( $series ) );
        $labels = array_map( static fn ( mixed $label ): string => is_scalar( $label ) ? (string) $label : '', array_values( (array) ( $options['labels'] ?? [] ) ) );
        $width  = self::dimension( $options['width'] ?? null, self::PAD_LEFT + self::PAD_RIGHT, self::WIDTH );
        $height = self::dimension( $options['height'] ?? null, self::PAD_TOP + self::PAD_BOTTOM, self::HEIGHT );
        $count  = count( $labels );

        foreach ( $drawn as $entry ) {
            $count = max( $count, count( $entry['data'] ) );
        }

        $label = static fn ( int $index ): string => $labels[ $index ] ?? '';
        $min   = 0;
        $max   = 0;

        foreach ( $drawn as $entry ) {
            foreach ( $entry['data'] as $value ) {
                if ( null !== $value ) {
                    $min = min( $min, $value );
                    $max = max( $max, $value );
                }
            }
        }

        $ticks      = self::ticks( $min, $max );
        $tickLabels = self::formatTicks( $ticks, $format );
        $low        = $ticks[0];
        $high       = $ticks[ count( $ticks ) - 1 ];
        $left       = self::PAD_LEFT;
        $right      = $width - self::PAD_RIGHT;
        $top        = self::PAD_TOP;
        $bottom     = $height - self::PAD_BOTTOM;
        $toY        = static fn ( int|float $value ): float => $top + ( ( $high - self::axisValue( $value ) ) / ( $high - $low ) ) * ( $bottom - $top );
        $zero       = $toY( 0 );
        $plotWidth  = $right - $left;
        $legend     = [];

        if ( count( $drawn ) > 1 ) {
            foreach ( $drawn as $index => $entry ) {
                $legend[] = [ 'name' => $entry['name'], 'series' => self::color( $index ), 'value' => null ];
            }
        }

        $geometry = [
            'type'       => $type,
            'width'      => $width,
            'height'     => $height,
            'left'       => self::fixed( $left ),
            'right'      => self::fixed( $right ),
            'tickX'      => self::fixed( $left - 8 ),
            'labelY'     => self::fixed( $height - 6 ),
            'ticks'      => array_map( static fn ( int|float $tick, string $text ): array => [
                'y'     => self::fixed( $toY( $tick ) ),
                'textY' => self::fixed( $toY( $tick ) + 4 ),
                'label' => $text,
            ], $ticks, $tickLabels ),
            'categories' => [],
            'legend'     => $legend,
            'marks'      => [],
            'lines'      => [],
            'areas'      => [],
            'points'     => [],
        ];

        $step = $count > 1 ? $plotWidth / ( $count - 1 ) : 0;
        $xOf  = static fn ( int $index ): float|int => $count > 1 ? $left + $index * $step : $left + $plotWidth / 2;

        for ( $index = 0; $index < $count; $index++ ) {
            $geometry['categories'][] = [ 'x' => self::fixed( $xOf( $index ) ), 'label' => $label( $index ) ];
        }

        $segment = static function ( array $points ): string {
            $parts = [];

            foreach ( $points as $index => $point ) {
                $parts[] = ( 0 === $index ? 'M' : 'L' ) . self::fixed( $point[0] ) . ',' . self::fixed( $point[1] );
            }

            return implode( ' ', $parts );
        };

        foreach ( $drawn as $seriesIndex => $entry ) {
            $runs = [];
            $run  = [];

            for ( $index = 0; $index < $count; $index++ ) {
                $value = $entry['data'][ $index ] ?? null;

                if ( null === $value ) {
                    if ( [] !== $run ) {
                        $runs[] = $run;
                    }

                    $run = [];

                    continue;
                }

                $run[] = [ $xOf( $index ), $toY( $value ) ];
            }

            if ( [] !== $run ) {
                $runs[] = $run;
            }

            $line = implode( ' ', array_map( $segment, $runs ) );

            if ( '' === $line ) {
                continue;
            }

            $geometry['lines'][] = [ 'series' => self::color( $seriesIndex ), 'd' => $line ];

            if ( 'area' === $type ) {
                $geometry['areas'][] = [
                    'series' => self::color( $seriesIndex ),
                    'd'      => implode( ' ', array_map( static fn ( array $points ): string => $segment( $points )
                        . ' L' . self::fixed( $points[ count( $points ) - 1 ][0] ) . ',' . self::fixed( $zero )
                        . ' L' . self::fixed( $points[0][0] ) . ',' . self::fixed( $zero ) . ' Z', $runs ) ),
                ];
            }
        }

        $many = count( $drawn ) > 1;

        for ( $index = 0; $index < $count; $index++ ) {
            $x      = $xOf( $index );
            $dots   = [];
            $parts  = [];
            $anchor = $bottom;

            foreach ( $drawn as $seriesIndex => $entry ) {
                $value = $entry['data'][ $index ] ?? null;

                if ( null === $value ) {
                    continue;
                }

                $y       = $toY( $value );
                $anchor  = min( $anchor, $y );
                $dots[]  = [ 'series' => self::color( $seriesIndex ), 'cx' => self::fixed( $x ), 'cy' => self::fixed( $y ) ];
                $text    = self::formatValue( $value, $format );
                $parts[] = $many ? $entry['name'] . ' ' . $text : $text;
            }

            if ( [] === $dots ) {
                continue;
            }

            $geometry['points'][] = [
                'index'  => $index,
                'x'      => self::fixed( $x ),
                'top'    => self::fixed( $top ),
                'bottom' => self::fixed( $bottom ),
                'dots'   => $dots,
            ];

            $start = $count > 1 ? max( $left, $x - $step / 2 ) : $left;
            $end   = $count > 1 ? min( $right, $x + $step / 2 ) : $right;

            $geometry['marks'][] = [
                'index'   => $index,
                'series'  => self::color( 0 ),
                'x'       => self::fixed( $start ),
                'y'       => self::fixed( $top ),
                'width'   => self::fixed( $end - $start ),
                'height'  => self::fixed( $bottom - $top ),
                'title'   => $label( $index ),
                'body'    => implode( ' · ', $parts ),
                'label'   => $label( $index ) . ': ' . implode( ', ', $parts ),
                'anchorX' => self::fixed( $x ),
                'anchorY' => self::fixed( $anchor ),
            ];
        }

        return $geometry;
    }

    /**
     * A number with fixed decimals, exactly as JavaScript's
     * `Number.prototype.toFixed` writes it: rounded from the double's exact
     * binary value, ties away from zero.
     *
     * @since 1.0.0
     *
     * @param  float|int  $value   The number.
     * @param  int        $digits  The decimals.
     *
     * @return string
     */
    public static function toFixed( int|float $value, int $digits ): string
    {
        $value = (float) $value;

        if ( ! is_finite( $value ) ) {
            return is_nan( $value ) ? 'NaN' : ( $value > 0 ? 'Infinity' : '-Infinity' );
        }

        $negative             = $value < 0;
        [ $whole, $fraction ] = explode( '.', sprintf( '%.53F', abs( $value ) ) );
        $kept                 = $whole . substr( $fraction, 0, $digits );

        if ( ( $fraction[ $digits ] ?? '0' ) >= '5' ) {
            $index = strlen( $kept ) - 1;

            while ( $index >= 0 && '9' === $kept[ $index ] ) {
                $kept[ $index ] = '0';
                $index--;
            }

            $kept = $index < 0 ? '1' . $kept : substr_replace( $kept, (string) ( (int) $kept[ $index ] + 1 ), $index, 1 );
        }

        $text = $digits > 0 ? substr( $kept, 0, strlen( $kept ) - $digits ) . '.' . substr( $kept, -$digits ) : $kept;

        return ( $negative ? '-' : '' ) . $text;
    }

    /**
     * A finite number, a numeric string as a number, or null.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The value.
     *
     * @return float|int|null
     */
    private static function toNumber( mixed $value ): int|float|null
    {
        if ( is_int( $value ) ) {
            return $value;
        }

        if ( is_float( $value ) ) {
            return is_finite( $value ) ? $value : null;
        }

        if ( is_string( $value ) && '' !== trim( $value ) && is_numeric( trim( $value ) ) ) {
            $number = (float) trim( $value );

            return is_finite( $number ) ? $number : null;
        }

        return null;
    }

    /**
     * A value as the y axis places it: within `LIMIT`, and NAN as 0.
     *
     * @since 1.0.0
     *
     * @param  float|int  $value  The value.
     *
     * @return float|int
     */
    private static function axisValue( int|float $value ): int|float
    {
        if ( is_nan( (float) $value ) ) {
            return 0;
        }

        return max( -self::LIMIT, min( self::LIMIT, $value ) );
    }

    /**
     * A viewBox size: `$value` if it is a finite number above `$padding`,
     * else `$fallback`.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value     The size asked for.
     * @param  int    $padding   The padding it must exceed.
     * @param  int    $fallback  The default size.
     *
     * @return float|int
     */
    private static function dimension( mixed $value, int $padding, int $fallback ): int|float
    {
        return ( is_int( $value ) || is_float( $value ) ) && is_finite( (float) $value ) && $value > $padding ? $value : $fallback;
    }

    /**
     * 10 to a whole power, parsed from `1e…` as the TypeScript does.
     *
     * @since 1.0.0
     *
     * @param  int  $exponent  The power.
     *
     * @return float
     */
    private static function pow10( int $exponent ): float
    {
        return (float) ( '1e' . $exponent );
    }

    /**
     * The power of ten at or below a positive number.
     *
     * @since 1.0.0
     *
     * @param  float  $value  The number.
     *
     * @return int
     */
    private static function exponentOf( float $value ): int
    {
        $exponent = (int) floor( log10( $value ) );

        while ( self::pow10( $exponent + 1 ) <= $value ) {
            $exponent++;
        }

        while ( self::pow10( $exponent ) > $value ) {
            $exponent--;
        }

        return $exponent;
    }

    /**
     * The decimals a value prints: two, or enough for two significant
     * digits below 1.
     *
     * @since 1.0.0
     *
     * @param  float|int  $magnitude  The absolute value.
     *
     * @return int
     */
    private static function valueDigits( int|float $magnitude ): int
    {
        if ( ! ( $magnitude > 0 ) || $magnitude >= 1 ) {
            return 2;
        }

        return min( self::MAX_DIGITS, max( 2, 1 - self::exponentOf( (float) $magnitude ) ) );
    }

    /**
     * Rounds to the decimals, as `Number( value.toFixed( digits ) )` does.
     *
     * @since 1.0.0
     *
     * @param  float|int  $value   The number.
     * @param  int        $digits  The decimals.
     *
     * @return float|int
     */
    private static function roundTo( int|float $value, int $digits ): float|int
    {
        $rounded = (float) self::toFixed( $value, $digits );

        if ( 0.0 === $rounded ) {
            return 0;
        }

        return floor( $rounded ) === $rounded && abs( $rounded ) < 1e15 ? (int) $rounded : $rounded;
    }

    /**
     * Digits with thousands separators, up to `$digits` decimals.
     *
     * @since 1.0.0
     *
     * @param  float|int  $value   The number.
     * @param  int        $digits  The decimals.
     * @param  bool       $trim    Drop trailing zeros.
     *
     * @return string
     */
    private static function plain( int|float $value, int $digits, bool $trim ): string
    {
        $text = self::toFixed( $value, $digits );

        if ( $trim && str_contains( $text, '.' ) ) {
            $text = (string) preg_replace( '/\.?0+$/', '', $text );
        }

        $parts = explode( '.', $text, 2 );

        return preg_replace( '/\B(?=(\d{3})+(?!\d))/', ',', $parts[0] ) . ( isset( $parts[1] ) && '' !== $parts[1] ? '.' . $parts[1] : '' );
    }

    /**
     * The sign, prefix, digits and suffix; no sign when the digits are zero.
     *
     * @since 1.0.0
     *
     * @param  float|int  $value   The value.
     * @param  string     $digits  The digits.
     * @param  string     $prefix  Text before the digits.
     * @param  string     $suffix  Text after the digits.
     *
     * @return string
     */
    private static function signed( int|float $value, string $digits, string $prefix, string $suffix ): string
    {
        $sign = $value < 0 && 1 === preg_match( '/[1-9]/', $digits ) ? '-' : '';

        return $sign . $prefix . $digits . $suffix;
    }

    /**
     * A coordinate with fixed decimals, as JavaScript's `toFixed` writes it.
     *
     * @since 1.0.0
     *
     * @param  float|int  $value   The coordinate.
     * @param  int        $digits  The decimals.
     *
     * @return string
     */
    private static function fixed( int|float $value, int $digits = 1 ): string
    {
        $fixed = self::toFixed( $value, $digits );

        return 1 === preg_match( '/^-0\.0+$/', $fixed ) ? substr( $fixed, 1 ) : $fixed;
    }
}
