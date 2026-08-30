<?php
/**
 * Date-only recurrence calculations for Site Events.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Site_Events_Recurrence {
	private const MAX_PERIODS = 100000;

	/**
	 * Find the first occurrence whose end date is today or later.
	 *
	 * @param array                  $rule      Normalized recurrence rule.
	 * @param string                 $start     Initial start date in Y-m-d format.
	 * @param string                 $end       Initial end date in Y-m-d format.
	 * @param DateTimeImmutable|null $reference Reference day.
	 * @param DateTimeZone|null      $timezone  Site timezone.
	 * @return array|null Start and end dates, or null when the series has ended.
	 */
	public static function calculate_next( array $rule, string $start, string $end = '', ?DateTimeImmutable $reference = null, ?DateTimeZone $timezone = null ): ?array {
		$timezone   = $timezone ?? new DateTimeZone( 'UTC' );
		$start_date = self::parse_date( $start, $timezone );

		if ( ! $start_date ) {
			return null;
		}

		$end_date = self::parse_date( $end, $timezone );

		if ( ! $end_date || $end_date < $start_date ) {
			$end_date = $start_date;
		}

		$reference = $reference ? $reference->setTimezone( $timezone )->setTime( 0, 0 ) : new DateTimeImmutable( 'today', $timezone );
		$duration  = (int) $start_date->diff( $end_date )->format( '%a' );
		$frequency = isset( $rule['frequency'] ) && is_string( $rule['frequency'] ) ? $rule['frequency'] : 'none';

		if ( ! in_array( $frequency, array( 'daily', 'weekly', 'monthly_date', 'monthly_weekday', 'yearly' ), true ) ) {
			return self::format_occurrence( $start_date, $duration, $reference );
		}

		$end_mode  = isset( $rule['end_mode'] ) && is_string( $rule['end_mode'] ) ? $rule['end_mode'] : 'never';
		$until     = 'until' === $end_mode && isset( $rule['until'] ) && is_string( $rule['until'] ) ? self::parse_date( $rule['until'], $timezone ) : null;
		$count     = 'count' === $end_mode ? max( 1, min( 9999, absint( $rule['count'] ?? 1 ) ) ) : null;
		$exceptions = self::get_exception_set( $rule, $timezone );

		if ( 'until' === $end_mode && ! $until ) {
			return self::format_occurrence( $start_date, $duration, $reference );
		}

		$occurrence_number = 0;

		foreach ( self::generate_starts( $frequency, $rule, $start_date ) as $occurrence_start ) {
			if ( $until && $occurrence_start > $until ) {
				return null;
			}

			if ( isset( $exceptions[ $occurrence_start->format( 'Y-m-d' ) ] ) ) {
				continue;
			}

			++$occurrence_number;

			if ( $count && $occurrence_number > $count ) {
				return null;
			}

			$occurrence_end = $occurrence_start->modify( '+' . $duration . ' days' );

			if ( $occurrence_end >= $reference ) {
				return array(
					'start' => $occurrence_start->format( 'Y-m-d' ),
					'end'   => $occurrence_end->format( 'Y-m-d' ),
				);
			}
		}

		return null;
	}

	/**
	 * Find every occurrence that overlaps an inclusive date range.
	 *
	 * @param array             $rule        Normalized recurrence rule.
	 * @param string            $start       Initial start date in Y-m-d format.
	 * @param string            $end         Initial end date in Y-m-d format.
	 * @param DateTimeImmutable $range_start First visible day.
	 * @param DateTimeImmutable $range_end   Last visible day.
	 * @param DateTimeZone|null $timezone    Site timezone.
	 * @return array<int, array{start:string,end:string}> Chronological occurrences.
	 */
	public static function calculate_range( array $rule, string $start, string $end, DateTimeImmutable $range_start, DateTimeImmutable $range_end, ?DateTimeZone $timezone = null ): array {
		$timezone   = $timezone ?? new DateTimeZone( 'UTC' );
		$start_date = self::parse_date( $start, $timezone );

		if ( ! $start_date ) {
			return array();
		}

		$end_date = self::parse_date( $end, $timezone );

		if ( ! $end_date || $end_date < $start_date ) {
			$end_date = $start_date;
		}

		$range_start = $range_start->setTimezone( $timezone )->setTime( 0, 0 );
		$range_end   = $range_end->setTimezone( $timezone )->setTime( 0, 0 );

		if ( $range_end < $range_start ) {
			return array();
		}

		$duration  = (int) $start_date->diff( $end_date )->format( '%a' );
		$frequency = isset( $rule['frequency'] ) && is_string( $rule['frequency'] ) ? $rule['frequency'] : 'none';

		if ( ! in_array( $frequency, array( 'daily', 'weekly', 'monthly_date', 'monthly_weekday', 'yearly' ), true ) ) {
			return self::occurrence_overlaps_range( $start_date, $duration, $range_start, $range_end )
				? array( self::format_occurrence_dates( $start_date, $duration ) )
				: array();
		}

		$end_mode  = isset( $rule['end_mode'] ) && is_string( $rule['end_mode'] ) ? $rule['end_mode'] : 'never';
		$until     = 'until' === $end_mode && isset( $rule['until'] ) && is_string( $rule['until'] ) ? self::parse_date( $rule['until'], $timezone ) : null;
		$count     = 'count' === $end_mode ? max( 1, min( 9999, absint( $rule['count'] ?? 1 ) ) ) : null;
		$exceptions = self::get_exception_set( $rule, $timezone );

		if ( 'until' === $end_mode && ! $until ) {
			return self::occurrence_overlaps_range( $start_date, $duration, $range_start, $range_end )
				? array( self::format_occurrence_dates( $start_date, $duration ) )
				: array();
		}

		$occurrences       = array();
		$occurrence_number = 0;

		foreach ( self::generate_starts( $frequency, $rule, $start_date ) as $occurrence_start ) {
			if ( ( $until && $occurrence_start > $until ) || $occurrence_start > $range_end ) {
				break;
			}

			if ( isset( $exceptions[ $occurrence_start->format( 'Y-m-d' ) ] ) ) {
				continue;
			}

			++$occurrence_number;

			if ( $count && $occurrence_number > $count ) {
				break;
			}

			if ( self::occurrence_overlaps_range( $occurrence_start, $duration, $range_start, $range_end ) ) {
				$occurrences[] = self::format_occurrence_dates( $occurrence_start, $duration );
			}
		}

		return $occurrences;
	}

	/**
	 * Normalize exception dates into a lookup table.
	 *
	 * @return array<string, bool>
	 */
	private static function get_exception_set( array $rule, DateTimeZone $timezone ): array {
		$values     = isset( $rule['exceptions'] ) && is_array( $rule['exceptions'] ) ? $rule['exceptions'] : array();
		$exceptions = array();

		foreach ( $values as $value ) {
			if ( ! is_string( $value ) ) {
				continue;
			}

			$date = self::parse_date( $value, $timezone );

			if ( $date ) {
				$exceptions[ $date->format( 'Y-m-d' ) ] = true;
			}
		}

		return $exceptions;
	}

	/**
	 * Generate valid occurrence start dates in chronological order.
	 *
	 * @return Generator<DateTimeImmutable>
	 */
	private static function generate_starts( string $frequency, array $rule, DateTimeImmutable $start ): Generator {
		$interval = max( 1, min( 99, absint( $rule['interval'] ?? 1 ) ) );

		if ( 'daily' === $frequency ) {
			for ( $period = 0; $period < self::MAX_PERIODS; ++$period ) {
				yield $start->modify( '+' . ( $period * $interval ) . ' days' );
			}

			return;
		}

		if ( 'weekly' === $frequency ) {
			$weekdays = isset( $rule['weekdays'] ) && is_array( $rule['weekdays'] ) ? array_map( 'absint', $rule['weekdays'] ) : array();
			$weekdays = array_values(
				array_unique(
					array_filter(
						$weekdays,
						static function ( int $day ): bool {
							return 1 <= $day && 7 >= $day;
						}
					)
				)
			);
			sort( $weekdays );

			if ( ! $weekdays ) {
				$weekdays = array( (int) $start->format( 'N' ) );
			}

			$week_start = $start->modify( '-' . ( (int) $start->format( 'N' ) - 1 ) . ' days' );

			for ( $period = 0; $period < self::MAX_PERIODS; ++$period ) {
				$period_start = $week_start->modify( '+' . ( $period * $interval * 7 ) . ' days' );

				foreach ( $weekdays as $weekday ) {
					$candidate = $period_start->modify( '+' . ( $weekday - 1 ) . ' days' );

					if ( $candidate >= $start ) {
						yield $candidate;
					}
				}
			}

			return;
		}

		if ( 'monthly_date' === $frequency || 'monthly_weekday' === $frequency ) {
			$start_month = ( (int) $start->format( 'Y' ) * 12 ) + (int) $start->format( 'n' ) - 1;

			for ( $period = 0; $period < self::MAX_PERIODS; ++$period ) {
				$month_number = $start_month + ( $period * $interval );
				$year         = intdiv( $month_number, 12 );
				$month        = ( $month_number % 12 ) + 1;
				$candidate    = 'monthly_date' === $frequency
					? self::create_date( $year, $month, (int) $start->format( 'j' ), $start->getTimezone() )
					: self::create_monthly_weekday( $year, $month, $rule, $start->getTimezone() );

				if ( $candidate && $candidate >= $start ) {
					yield $candidate;
				}
			}

			return;
		}

		if ( 'yearly' === $frequency ) {
			$month = (int) $start->format( 'n' );
			$day   = (int) $start->format( 'j' );
			$year  = (int) $start->format( 'Y' );

			for ( $period = 0; $period < self::MAX_PERIODS; ++$period ) {
				$candidate = self::create_date( $year + ( $period * $interval ), $month, $day, $start->getTimezone() );

				if ( $candidate ) {
					yield $candidate;
				}
			}
		}
	}

	private static function create_monthly_weekday( int $year, int $month, array $rule, DateTimeZone $timezone ): ?DateTimeImmutable {
		$weekday = max( 1, min( 7, absint( $rule['monthly_weekday'] ?? 1 ) ) );
		$ordinal = isset( $rule['monthly_ordinal'] ) && is_string( $rule['monthly_ordinal'] ) ? $rule['monthly_ordinal'] : '1';
		$first_date = self::create_date( $year, $month, 1, $timezone );
		$days       = (int) $first_date->format( 't' );

		if ( 'last' === $ordinal ) {
			$last_date    = self::create_date( $year, $month, $days, $timezone );
			$last_weekday = (int) $last_date->format( 'N' );
			$day          = $days - ( ( $last_weekday - $weekday + 7 ) % 7 );

			return self::create_date( $year, $month, $day, $timezone );
		}

		$ordinal_number = max( 1, min( 5, absint( $ordinal ) ) );
		$first_weekday  = (int) $first_date->format( 'N' );
		$day            = 1 + ( ( $weekday - $first_weekday + 7 ) % 7 ) + ( 7 * ( $ordinal_number - 1 ) );

		return $day <= $days ? self::create_date( $year, $month, $day, $timezone ) : null;
	}

	private static function create_date( int $year, int $month, int $day, DateTimeZone $timezone ): ?DateTimeImmutable {
		if ( ! checkdate( $month, $day, $year ) ) {
			return null;
		}

		return new DateTimeImmutable( sprintf( '%04d-%02d-%02d', $year, $month, $day ), $timezone );
	}

	private static function parse_date( string $value, DateTimeZone $timezone ): ?DateTimeImmutable {
		if ( '' === $value ) {
			return null;
		}

		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $timezone );

		return $date && $date->format( 'Y-m-d' ) === $value ? $date : null;
	}

	private static function format_occurrence( DateTimeImmutable $start, int $duration, DateTimeImmutable $reference ): ?array {
		$end = $start->modify( '+' . $duration . ' days' );

		if ( $end < $reference ) {
			return null;
		}

		return self::format_occurrence_dates( $start, $duration );
	}

	private static function occurrence_overlaps_range( DateTimeImmutable $start, int $duration, DateTimeImmutable $range_start, DateTimeImmutable $range_end ): bool {
		$end = $start->modify( '+' . $duration . ' days' );

		return $start <= $range_end && $end >= $range_start;
	}

	/**
	 * @return array{start:string,end:string}
	 */
	private static function format_occurrence_dates( DateTimeImmutable $start, int $duration ): array {
		return array(
			'start' => $start->format( 'Y-m-d' ),
			'end'   => $start->modify( '+' . $duration . ' days' )->format( 'Y-m-d' ),
		);
	}
}
