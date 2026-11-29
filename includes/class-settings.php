<?php
/**
 * Reading, validating and writing the plugin settings.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings.
 */
final class Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'cspp_settings';

	/**
	 * Settings API option group.
	 */
	const GROUP = 'cspp_settings_group';

	const MODE_OFF         = 'off';
	const MODE_REPORT_ONLY = 'report-only';
	const MODE_ENFORCE     = 'enforce';

	const RETENTION_MIN     = 7;
	const RETENTION_MAX     = 90;
	const RETENTION_DEFAULT = 30;

	const MAX_ROWS_MIN     = 1000;
	const MAX_ROWS_MAX     = 20000;
	const MAX_ROWS_DEFAULT = 5000;

	/**
	 * Allowed values of "collect reports for": number of days, 0 = without limit.
	 *
	 * @var int[]
	 */
	const CAPTURE_CHOICES = array( 0, 1, 7, 30 );

	/**
	 * Valid modes.
	 *
	 * @return string[]
	 */
	public static function modes() {
		return array( self::MODE_OFF, self::MODE_REPORT_ONLY, self::MODE_ENFORCE );
	}

	/**
	 * Default settings (also what a fresh activation stores): Report-Only with template "Basis".
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'mode'            => self::MODE_REPORT_ONLY,
			'mode_since'      => 0,
			'skip_admins'     => 1,
			'skip_builders'   => 1,
			'drop_extensions' => 1,
			'retention_days'  => self::RETENTION_DEFAULT,
			'max_rows'        => self::MAX_ROWS_DEFAULT,
			'capture_days'    => 0,
			'capture_since'   => 0,
			'analytics_host'  => '',
			'directives'      => Policy_Builder::template( 'basis' ),
			// Draft: the next, stricter version of the policy, sent as Report-Only next to the
			// enforced one. Null when there is none.
			'draft'           => null,
		);
	}

	/**
	 * Normalises a stored directive map: every directive present, lists of strings only.
	 *
	 * @param mixed $stored   Stored value.
	 * @param array $fallback Values for directives that are missing from the stored map (a plugin
	 *                        update that adds a directive); an existing, empty list stays empty.
	 * @return array<string, string[]>
	 */
	private static function normalize_directives( $stored, array $fallback ) {
		$stored     = is_array( $stored ) ? $stored : null;
		$directives = array();
		foreach ( Policy_Builder::DIRECTIVES as $name ) {
			if ( null === $stored ) {
				$value = $fallback[ $name ];
			} elseif ( ! array_key_exists( $name, $stored ) ) {
				$value = $fallback[ $name ];
			} elseif ( is_array( $stored[ $name ] ) ) {
				$value = array_values( array_filter( $stored[ $name ], 'is_string' ) );
			} else {
				$value = array();
			}
			$directives[ $name ] = $value;
		}
		return $directives;
	}

	/**
	 * Current settings, always complete and type-safe, whatever is stored.
	 *
	 * @return array
	 */
	public static function get() {
		$defaults = self::defaults();
		$stored   = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$settings = array_merge( $defaults, array_intersect_key( $stored, $defaults ) );

		if ( ! in_array( $settings['mode'], self::modes(), true ) ) {
			$settings['mode'] = self::MODE_REPORT_ONLY;
		}
		$constant = self::mode_constant();
		if ( '' !== $constant ) {
			$settings['mode'] = $constant;
		}
		$settings['mode_since']      = max( 0, (int) $settings['mode_since'] );
		$settings['skip_admins']     = empty( $settings['skip_admins'] ) ? 0 : 1;
		$settings['skip_builders']   = empty( $settings['skip_builders'] ) ? 0 : 1;
		$settings['drop_extensions'] = empty( $settings['drop_extensions'] ) ? 0 : 1;
		$settings['retention_days']  = self::clamp_retention( $settings['retention_days'] );
		$settings['max_rows']        = self::clamp_max_rows( $settings['max_rows'] );
		$settings['capture_days']    = in_array( (int) $settings['capture_days'], self::CAPTURE_CHOICES, true ) ? (int) $settings['capture_days'] : 0;
		$settings['capture_since']   = max( 0, (int) $settings['capture_since'] );
		$settings['analytics_host']  = is_string( $settings['analytics_host'] ) ? $settings['analytics_host'] : '';

		$settings['directives'] = self::normalize_directives( isset( $stored['directives'] ) ? $stored['directives'] : null, $defaults['directives'] );

		// A draft only exists next to an enforced policy.
		$empty_map         = array_fill_keys( Policy_Builder::DIRECTIVES, array() );
		$settings['draft'] = ( is_array( $settings['draft'] ) && self::MODE_ENFORCE === $settings['mode'] )
			? self::normalize_directives( $settings['draft'], $empty_map )
			: null;

		return $settings;
	}

	/**
	 * Is the collection of reports running? With a collection period (1, 7 or 30 days) it ends by
	 * itself; a restart is one click on the Reports tab.
	 *
	 * @param array|null $settings Settings; null reads them.
	 * @param int        $now      Timestamp (for tests); 0 means now.
	 * @return bool
	 */
	public static function capture_active( $settings = null, $now = 0 ) {
		$settings = is_array( $settings ) ? $settings : self::get();
		if ( $settings['capture_days'] <= 0 || $settings['capture_since'] <= 0 ) {
			return true;
		}
		$now = $now > 0 ? (int) $now : time();
		return $now < $settings['capture_since'] + $settings['capture_days'] * DAY_IN_SECONDS;
	}

	/**
	 * Mode set in wp-config.php with the constant CSPP_MODE ("report-only" or "enforce").
	 *
	 * @return string Empty when not set or invalid.
	 */
	public static function mode_constant() {
		if ( defined( 'CSPP_MODE' ) && is_string( CSPP_MODE ) && in_array( CSPP_MODE, array( self::MODE_REPORT_ONLY, self::MODE_ENFORCE ), true ) ) {
			return CSPP_MODE;
		}
		return '';
	}

	/**
	 * Capability needed to manage the plugin.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters the capability that allows managing CSP Pilot.
		 *
		 * @param string $capability Capability, default manage_options.
		 */
		$capability = apply_filters( 'cspp_capability', 'manage_options' );
		return ( is_string( $capability ) && '' !== $capability ) ? $capability : 'manage_options';
	}

	/**
	 * Directives as they are sent: the stored ones plus the network defaults on multisite.
	 *
	 * @param array<string, string[]> $directives Stored directives of this site.
	 * @return array<string, string[]>
	 */
	public static function effective_directives( array $directives ) {
		/**
		 * Filters the directives right before the header is built (used for network defaults).
		 *
		 * @param array<string, string[]> $directives Directive => sources.
		 */
		$filtered = apply_filters( 'cspp_effective_directives', $directives );
		return is_array( $filtered ) ? $filtered : $directives;
	}

	/**
	 * Saves settings without validation (callers pass already validated data).
	 *
	 * The sanitize callback of the Settings API is switched off for this call. WordPress runs it on
	 * every update_option() once register_setting() has been called, and it expects form input
	 * (text areas), not an already validated array: it would silently discard the change.
	 *
	 * @param array $settings Complete settings.
	 * @return void
	 */
	public static function save( array $settings ) {
		$hook     = 'sanitize_option_' . self::OPTION;
		$callback = array( __CLASS__, 'sanitize' );
		$priority = has_filter( $hook, $callback );
		if ( false !== $priority ) {
			remove_filter( $hook, $callback, $priority );
		}
		update_option( self::OPTION, $settings );
		if ( false !== $priority ) {
			add_filter( $hook, $callback, $priority );
		}
	}

	/**
	 * Is the emergency switch set in wp-config.php?
	 *
	 * @return bool
	 */
	public static function is_disabled_by_constant() {
		return defined( 'CSPP_DISABLE' ) && CSPP_DISABLE;
	}

	/**
	 * Retention in days, limited to 7 to 90.
	 *
	 * @param mixed $days Value.
	 * @return int
	 */
	public static function clamp_retention( $days ) {
		$days = (int) $days;
		if ( $days <= 0 ) {
			return self::RETENTION_DEFAULT;
		}
		return max( self::RETENTION_MIN, min( self::RETENTION_MAX, $days ) );
	}

	/**
	 * Upper limit of stored report rows, limited to 1,000 to 20,000.
	 *
	 * @param mixed $rows Value.
	 * @return int
	 */
	public static function clamp_max_rows( $rows ) {
		$rows = (int) $rows;
		if ( $rows <= 0 ) {
			return self::MAX_ROWS_DEFAULT;
		}
		return max( self::MAX_ROWS_MIN, min( self::MAX_ROWS_MAX, $rows ) );
	}

	/**
	 * Human-readable text for a validation error code.
	 *
	 * @param string $code   Error code from Source_Validator.
	 * @param string $source The offending value (already shortened).
	 * @return string
	 */
	public static function error_text( $code, $source = '' ) {
		switch ( $code ) {
			case 'unquoted_keyword':
				/* translators: %s: the value that was entered, for example self */
				return sprintf( __( '“%s” needs single quotes, for example \'self\'.', 'csp-pilot' ), $source );
			case 'keyword_not_allowed':
				/* translators: %s: the keyword, for example 'unsafe-inline' */
				return sprintf( __( '%s is not allowed in this directive.', 'csp-pilot' ), $source );
			case 'none_combined':
				return __( '\'none\' must stand alone. Remove the other sources or remove \'none\'.', 'csp-pilot' );
			case 'too_many':
				return __( 'Too many sources in this directive.', 'csp-pilot' );
			case 'risky_scheme':
				/* translators: %s: the value that was entered, for example https: */
				return sprintf( __( '%s allows content from a whole class of addresses in this directive, which practically switches the policy off here. Name the hosts you need instead. If you know what you are doing, tick “I know that this practically switches the policy off” and save again.', 'csp-pilot' ), $source );
			case 'too_broad':
				/* translators: %s: the value that was entered, for example *.com */
				return sprintf( __( '%s covers a whole top-level domain. Name the hosts you need instead. If you know what you are doing, tick “I know that this practically switches the policy off” and save again.', 'csp-pilot' ), $source );
			case 'public_host':
				/* translators: %s: the value that was entered, for example https://cdn.example.net */
				return sprintf( __( '%s is a public host or shared domain where anybody can publish files, so allowing all of it for scripts lets an attacker run their own code. Allow the exact file instead (for example https://cdn.example.net/lib/file.js). If you know what you are doing, tick “I know that this practically switches the policy off” and save again.', 'csp-pilot' ), $source );
			default:
				/* translators: %s: the value that was entered */
				return sprintf( __( '“%s” is not a valid source. Allowed are the keywords \'self\', \'none\', \'unsafe-inline\', \'unsafe-eval\', \'strict-dynamic\', data:, blob:, https: and host names such as https://example.de or *.example.de (optionally with a path to one file, but no query string and no special characters; write internationalised domains in punycode, for example xn--bcher-kva.de).', 'csp-pilot' ), $source );
		}
	}

	/**
	 * Mode as stored, ignoring the constant CSPP_MODE.
	 *
	 * @return string
	 */
	private static function stored_mode() {
		$stored = get_option( self::OPTION, array() );
		if ( is_array( $stored ) && isset( $stored['mode'] ) && in_array( $stored['mode'], self::modes(), true ) ) {
			return $stored['mode'];
		}
		return self::MODE_REPORT_ONLY;
	}

	/**
	 * Settings API sanitize callback. Invalid input is not saved and explained.
	 *
	 * @param mixed $input Submitted values.
	 * @return array Settings to store.
	 */
	public static function sanitize( $input ) {
		$old   = self::get();
		$new   = $old;
		$input = is_array( $input ) ? wp_unslash( $input ) : array();

		// Mode, with explicit confirmation when switching to "enforce". A mode set with the
		// constant CSPP_MODE wins, the form cannot change it.
		if ( '' !== self::mode_constant() ) {
			$mode        = $old['mode'];
			$new['mode'] = self::stored_mode();
		} else {
			$mode = isset( $input['mode'] ) ? (string) $input['mode'] : $old['mode'];
			if ( ! in_array( $mode, self::modes(), true ) ) {
				$mode = $old['mode'];
			}
			if ( self::MODE_ENFORCE === $mode && self::MODE_ENFORCE !== $old['mode'] && empty( $input['confirm_enforce'] ) ) {
				add_settings_error(
					self::OPTION,
					'cspp_confirm_enforce',
					__( 'The mode was not changed to “Enforce”: please tick the confirmation box first.', 'csp-pilot' ),
					'error'
				);
				$mode = $old['mode'];
			}
			if ( $mode !== $old['mode'] ) {
				$new['mode_since'] = time();
			}
			$new['mode'] = $mode;
		}

		$new['skip_admins']     = empty( $input['skip_admins'] ) ? 0 : 1;
		$new['skip_builders']   = empty( $input['skip_builders'] ) ? 0 : 1;
		$new['drop_extensions'] = empty( $input['drop_extensions'] ) ? 0 : 1;
		$new['retention_days']  = isset( $input['retention_days'] ) ? self::clamp_retention( $input['retention_days'] ) : $old['retention_days'];
		$new['max_rows']        = isset( $input['max_rows'] ) ? self::clamp_max_rows( $input['max_rows'] ) : $old['max_rows'];

		if ( isset( $input['capture_days'] ) && in_array( (int) $input['capture_days'], self::CAPTURE_CHOICES, true ) ) {
			$new['capture_days'] = (int) $input['capture_days'];
			if ( $new['capture_days'] !== $old['capture_days'] ) {
				$new['capture_since'] = time();
			}
		}

		// Directives. Changes go to a working copy first.
		$enforced_before = self::MODE_ENFORCE === $old['mode'];
		$enforced_after  = self::MODE_ENFORCE === $new['mode'];
		$allow_risky     = ! empty( $input['confirm_risky'] );
		$baseline        = ( null !== $old['draft'] ) ? $old['draft'] : $old['directives'];
		$working         = $baseline;

		// Template: replaces all directive fields at once.
		$template = isset( $input['template'] ) ? (string) $input['template'] : 'keep';
		$applied  = false;
		if ( in_array( $template, Policy_Builder::TEMPLATES, true ) ) {
			$host    = '';
			$host_ok = true;
			if ( 'basis_analytics' === $template ) {
				$host = Source_Validator::normalize( isset( $input['analytics_host'] ) ? (string) $input['analytics_host'] : '' );
				if ( '' === $host || ! Source_Validator::is_host_source( $host ) || false !== strpos( $host, '*' ) ) {
					$host_ok = false;
					add_settings_error(
						self::OPTION,
						'cspp_analytics_host',
						__( 'The template was not applied: please enter the analytics host as a plain address, for example https://stats.example.de.', 'csp-pilot' ),
						'error'
					);
				}
			}
			if ( $host_ok ) {
				$working               = Policy_Builder::template( $template, $host );
				$new['analytics_host'] = $host;
				$applied               = true;
				add_settings_error(
					self::OPTION,
					'cspp_template_applied',
					__( 'The template was applied. All directive fields were replaced by the template values.', 'csp-pilot' ),
					'info'
				);
			}
		}

		// Directive fields.
		if ( ! $applied && isset( $input['directives'] ) && is_array( $input['directives'] ) ) {
			$rejected = array();
			foreach ( Policy_Builder::DIRECTIVES as $name ) {
				if ( ! isset( $input['directives'][ $name ] ) || ! is_string( $input['directives'][ $name ] ) ) {
					continue;
				}
				$parsed = Source_Validator::parse_list( $input['directives'][ $name ], $name, ! $allow_risky );
				if ( array() !== $parsed['errors'] ) {
					$rejected[ $name ] = $input['directives'][ $name ];
					foreach ( $parsed['errors'] as $error ) {
						add_settings_error(
							self::OPTION,
							'cspp_invalid_' . $name,
							/* translators: 1: directive name, 2: explanation */
							sprintf( __( '%1$s was not saved. %2$s', 'csp-pilot' ), $name, self::error_text( $error['code'], $error['source'] ) ),
							'error'
						);
					}
					continue;
				}
				$working[ $name ] = $parsed['values'];
			}
			if ( array() !== $rejected ) {
				// Keep what was typed so the form can show it again next to the error.
				set_transient( 'cspp_form_' . get_current_user_id(), $rejected, 300 );
			}
		}

		// Where the change goes. A policy that is enforced already is only changed directly when
		// the change allows more; anything that could block something goes to the draft, which
		// runs as Report-Only next to it. While a draft is open, all changes go to the draft.
		if ( $enforced_before && $enforced_after ) {
			if ( null !== $old['draft'] ) {
				$new['draft'] = $working;
			} elseif ( $working !== $old['directives'] ) {
				if ( Policy_Diff::is_tightening( $old['directives'], $working ) ) {
					$new['draft'] = $working;
					add_settings_error(
						self::OPTION,
						'cspp_draft_created',
						__( 'This change could block something that loads today, so it was not applied. It was saved as a draft: the draft is sent as Report-Only next to the enforced policy. Watch the reports, then adopt the draft.', 'csp-pilot' ),
						'info'
					);
				} else {
					$new['directives'] = $working;
				}
			}
			if ( null !== $new['draft'] && $new['draft'] === $new['directives'] ) {
				$new['draft'] = null;
			}
		} else {
			$new['directives'] = $working;
			if ( null !== $old['draft'] && ! $enforced_after ) {
				add_settings_error(
					self::OPTION,
					'cspp_draft_dropped',
					__( 'The draft was discarded because the mode is no longer “Enforce”. Your edits were saved in the policy itself.', 'csp-pilot' ),
					'info'
				);
			}
			$new['draft'] = null;
		}

		if ( $new === $old ) {
			return $old;
		}

		return $new;
	}
}
