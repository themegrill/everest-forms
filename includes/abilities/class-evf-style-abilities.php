<?php
/**
 * Styling abilities: read and change one form's Style Customizer design.
 *
 * @package EverestForms\Abilities
 */

defined( 'ABSPATH' ) || exit;

use EverestForms\Addons\StyleCustomizer\V2\Engine;
use EverestForms\Addons\StyleCustomizer\V2\Migrator;
use EverestForms\Addons\StyleCustomizer\V2\RestController;
use EverestForms\Addons\StyleCustomizer\V2\Sanitizer;
use EverestForms\Addons\StyleCustomizer\V2\Schema;
use EverestForms\Addons\StyleCustomizer\V2\Templates;

/**
 * Style abilities. Every change goes through the Style Customizer's own sanitizer and Pro checks, writes only the
 * one form's record, and never touches Custom CSS, saved templates or palettes, which are site-wide.
 */
class EVF_Style_Abilities {

	/**
	 * Option holding every form's style record.
	 */
	const OPTION = 'everest_forms_styles';

	/**
	 * Option holding each form's record from before the last change an AI app made, for restore-form-style.
	 */
	const PREVIOUS_OPTION = 'everest_forms_styles_ai_previous';

	/**
	 * Most style settings one update-form-style call may change.
	 */
	const MAX_TOKENS = 60;

	/**
	 * Palettes, templates and the style settings an AI app can change, with their allowed values.
	 *
	 * @since 3.6.8
	 *
	 * @param array $input section.
	 * @return array|WP_Error
	 */
	public static function get_style_options( $input ) {
		$unavailable = self::unavailable();
		if ( $unavailable ) {
			return $unavailable;
		}

		$pro      = Engine::pro_active();
		$sections = Schema::sections();
		$section  = isset( $input['section'] ) ? sanitize_key( (string) $input['section'] ) : '';

		if ( '' !== $section && ! isset( $sections[ $section ] ) ) {
			return new WP_Error( 'evf_style_unknown_section', sprintf( 'Unknown section. Use one of: %s.', implode( ', ', array_keys( $sections ) ) ), array( 'status' => 400 ) );
		}

		$tokens = array();
		foreach ( self::writable_tokens() as $token ) {
			if ( '' !== $section && $token['section'] !== $section ) {
				continue;
			}

			$item = array(
				'key'        => $token['key'],
				'label'      => wp_strip_all_tags( (string) $token['label'] ),
				'section'    => $token['section'],
				'group'      => isset( $token['group'] ) ? (string) $token['group'] : '',
				'state'      => isset( $token['state'] ) ? $token['state'] : null,
				'type'       => $token['type'],
				'accepts'    => self::expects( $token ),
				'default'    => $token['default'],
				'responsive' => ! empty( $token['responsive'] ),
			);

			$tokens[] = $item;
		}

		$palettes = array();
		foreach ( Schema::palettes() as $palette ) {
			$palettes[] = array(
				'id'        => $palette['id'],
				'name'      => $palette['name'],
				'available' => $pro || empty( $palette['is_pro'] ),
				'colors'    => isset( $palette['colors'] ) ? $palette['colors'] : array(),
			);
		}

		$templates = array();
		foreach ( self::templates() as $template ) {
			if ( ! empty( $template['legacy'] ) ) {
				continue;
			}

			$templates[] = array(
				'id'        => $template['id'],
				'name'      => $template['name'],
				'available' => self::template_allowed( $template ),
				'custom'    => ! empty( $template['custom'] ),
			);
		}

		return array(
			'pro_active' => $pro,
			'sections'   => wp_list_pluck( $sections, 'title' ),
			'palettes'   => $palettes,
			'templates'  => $templates,
			'tokens'     => $tokens,
			'note'       => $pro
				? 'Pass section to list one section\'s settings. Responsive settings take a value or { desktop, tablet, mobile }.'
				: 'Without Everest Forms Pro only the available palettes and templates can be applied; every other setting needs Pro.',
		);
	}

	/**
	 * A form's palette, template and every style setting that differs from its default.
	 *
	 * @since 3.6.8
	 *
	 * @param array $input form_id.
	 * @return array|WP_Error
	 */
	public static function get_form_style( $input ) {
		$form = self::form( $input );
		if ( is_wp_error( $form ) ) {
			return $form;
		}

		list( $stored, $record ) = self::current( $form->ID );

		$changed = array();
		foreach ( Schema::tokens() as $token ) {
			$key = $token['key'];

			if ( isset( $record['tokens'][ $key ] ) && is_array( $record['tokens'][ $key ] ) && self::bag( $record['tokens'][ $key ] ) !== self::bag( array( 'desktop' => $token['default'] ) ) ) {
				$changed[ $key ] = count( $record['tokens'][ $key ] ) > 1 ? $record['tokens'][ $key ] : reset( $record['tokens'][ $key ] );
			}
		}

		return array(
			'form_id'           => (int) $form->ID,
			'title'             => $form->post_title,
			'styled'            => ! empty( $stored ),
			'palette'           => isset( $record['palette'] ) ? (string) $record['palette'] : '',
			'template'          => isset( $record['template'] ) ? (string) $record['template'] : '',
			'apply_theme_style' => self::theme_style( $form->ID ),
			'pro_active'        => Engine::pro_active(),
			'changed_tokens'    => $changed,
			'can_restore'       => null !== self::previous( (int) $form->ID, $stored ),
			'note'              => 'Settings not listed are at their defaults. get-style-options describes each one.',
		);
	}

	/**
	 * Apply a palette and change style settings on one form, on top of its current style.
	 *
	 * @since 3.6.8
	 *
	 * @param array $input form_id, palette, tokens and dry_run.
	 * @return array|WP_Error
	 */
	public static function update_form_style( $input ) {
		$form = self::form( $input );
		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$tokens  = isset( $input['tokens'] ) && is_array( $input['tokens'] ) ? $input['tokens'] : array();
		$palette = isset( $input['palette'] ) ? sanitize_key( (string) $input['palette'] ) : null;
		$pro     = Engine::pro_active();
		$invalid = array();
		$locked  = array();

		if ( empty( $tokens ) && null === $palette ) {
			return new WP_Error( 'evf_style_nothing', 'Send tokens, a palette, or both. get-style-options lists them.', array( 'status' => 400 ) );
		}

		if ( count( $tokens ) > self::MAX_TOKENS ) {
			return new WP_Error( 'evf_style_too_many', sprintf( 'Change at most %d settings per call.', self::MAX_TOKENS ), array( 'status' => 400 ) );
		}

		if ( null !== $palette ) {
			$found = wp_list_filter( Schema::palettes(), array( 'id' => $palette ) );
			$found = reset( $found );

			if ( ! $found ) {
				$invalid['palette'] = sprintf( 'one of: %s', implode( ', ', wp_list_pluck( Schema::palettes(), 'id' ) ) );
			} elseif ( ! $pro && ! empty( $found['is_pro'] ) ) {
				$locked[] = 'palette ' . $palette;
			}
		}

		$writable = self::writable_tokens();

		foreach ( $tokens as $key => $value ) {
			$key = (string) $key;

			if ( ! isset( $writable[ $key ] ) ) {
				$invalid[ $key ] = 'a style setting listed by get-style-options';
				continue;
			}

			if ( ! $pro ) {
				$locked[] = $key;
				continue;
			}

			$problem = self::check( $writable[ $key ], $value );
			if ( $problem ) {
				$invalid[ $key ] = $problem;
			}
		}

		if ( $invalid || $locked ) {
			$parts = array();
			foreach ( $invalid as $key => $expected ) {
				$parts[] = sprintf( '%s expects %s', $key, $expected );
			}
			if ( $locked ) {
				$parts[] = sprintf( 'needs Everest Forms Pro: %s', implode( ', ', $locked ) );
			}

			return new WP_Error(
				'evf_style_invalid',
				'Nothing changed. ' . implode( '; ', $parts ) . '.',
				array(
					'status'       => 400,
					'invalid'      => $invalid,
					'pro_required' => $locked,
				)
			);
		}

		list( , $record ) = self::current( $form->ID );

		$next = array(
			'palette'  => isset( $record['palette'] ) ? (string) $record['palette'] : '',
			'template' => isset( $record['template'] ) ? (string) $record['template'] : '',
			'tokens'   => isset( $record['tokens'] ) && is_array( $record['tokens'] ) ? $record['tokens'] : array(),
		);

		if ( null !== $palette ) {
			foreach ( Schema::palette_token_values( $palette ) as $key => $color ) {
				$next['tokens'][ $key ] = array( 'desktop' => $color );
			}
			$next['palette'] = $palette;
		}

		foreach ( $tokens as $key => $value ) {
			$next['tokens'][ $key ] = self::is_bag( $value ) ? $value : array( 'desktop' => $value );
		}

		return self::commit( $form, $next, ! empty( $input['dry_run'] ), sprintf( 'Change the style of form %d "%s".', $form->ID, $form->post_title ) );
	}

	/**
	 * Apply a style template to one form, the way picking it in the Style Customizer does.
	 *
	 * @since 3.6.8
	 *
	 * @param array $input form_id, template and dry_run.
	 * @return array|WP_Error
	 */
	public static function apply_style_template( $input ) {
		$form = self::form( $input );
		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$id       = isset( $input['template'] ) ? (string) $input['template'] : '';
		$template = wp_list_filter( self::templates(), array( 'id' => $id ) );
		$template = reset( $template );

		if ( ! $template ) {
			return new WP_Error( 'evf_style_template_not_found', 'No template with that id. get-style-options lists them.', array( 'status' => 404 ) );
		}

		if ( ! self::template_allowed( $template ) ) {
			return new WP_Error( 'evf_style_pro_required', sprintf( 'Nothing changed. The "%s" template needs Everest Forms Pro.', $template['name'] ), array( 'status' => 403 ) );
		}

		list( , $record ) = self::current( $form->ID );

		$keep   = self::theme_style( $form->ID ) ? array( 'fonts.theme', 'fonts.family' ) : array();
		$tokens = array();

		foreach ( (array) $template['tokens'] as $key => $bag ) {
			if ( Schema::get( $key ) && is_array( $bag ) && ! in_array( $key, $keep, true ) ) {
				$tokens[ $key ] = $bag;
			}
		}

		foreach ( $keep as $key ) {
			if ( isset( $record['tokens'][ $key ] ) ) {
				$tokens[ $key ] = $record['tokens'][ $key ];
			}
		}

		$next = array(
			'palette'  => isset( $template['palette'] ) ? (string) $template['palette'] : '',
			'template' => $template['id'],
			'tokens'   => $tokens,
		);

		return self::commit( $form, $next, ! empty( $input['dry_run'] ), sprintf( 'Apply the "%s" template to form %d "%s".', $template['name'], $form->ID, $form->post_title ) );
	}

	/**
	 * Put every style setting of one form back to its default, the way Reset all in the Style Customizer does,
	 * without touching Custom CSS.
	 *
	 * @since 3.6.8
	 *
	 * @param array $input form_id and dry_run.
	 * @return array|WP_Error
	 */
	public static function reset_form_style( $input ) {
		$form = self::form( $input );
		if ( is_wp_error( $form ) ) {
			return $form;
		}

		list( $stored ) = self::current( $form->ID );

		if ( empty( $stored ) ) {
			return array(
				'form_id' => (int) $form->ID,
				'changed' => false,
				'message' => 'The form has no custom style, so there is nothing to reset.',
			);
		}

		$tokens = array();
		foreach ( Schema::tokens() as $token ) {
			$tokens[ $token['key'] ] = array( 'desktop' => $token['default'] );
		}

		$next = array(
			'palette'  => '',
			'template' => '',
			'tokens'   => $tokens,
		);

		return self::commit( $form, $next, ! empty( $input['dry_run'] ), sprintf( 'Reset every style setting of form %d "%s" to its default.', $form->ID, $form->post_title ) );
	}

	/**
	 * Undo the last style change an AI app made to one form. Running it again redoes that change.
	 *
	 * @since 3.6.8
	 *
	 * @param array $input form_id and dry_run.
	 * @return array|WP_Error
	 */
	public static function restore_form_style( $input ) {
		$form = self::form( $input );
		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$form_id = (int) $form->ID;

		list( $stored, $record ) = self::current( $form_id );

		$target = self::previous( $form_id, $stored );

		if ( null === $target ) {
			return new WP_Error( 'evf_style_nothing_to_restore', 'There is no earlier style to restore. Only the last style change made by an AI app can be undone this way, and only while nobody has changed the style since.', array( 'status' => 409 ) );
		}

		$changes = self::changes( $record, Migrator::effective_record( $target ) );

		if ( ! empty( $input['dry_run'] ) ) {
			return array(
				'dry_run' => true,
				'would'   => sprintf( 'Put back the style form %d "%s" had before the last AI style change.', $form_id, $form->post_title ),
				'changes' => $changes,
			);
		}

		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? $all : array();

		if ( empty( $target ) ) {
			unset( $all[ $form_id ] );
		} else {
			if ( Engine::is_v2_record( $target ) ) {
				$target['_updated_at'] = time();
			}
			$all[ $form_id ] = $target;
		}

		self::remember( $form_id, $stored, $target );
		update_option( self::OPTION, $all, false );

		return array(
			'form_id' => $form_id,
			'changed' => true,
			'changes' => $changes,
			'note'    => 'Run restore-form-style again to bring back the style you just replaced.',
		);
	}

	/**
	 * Sanitize and save a form's next style record, keeping the one it replaces for restore-form-style.
	 *
	 * @param WP_Post $form    Form.
	 * @param array   $next    Next record: palette, template and tokens.
	 * @param bool    $dry_run Only describe the change.
	 * @param string  $would   What the change does.
	 * @return array
	 */
	private static function commit( $form, $next, $dry_run, $would ) {
		$form_id = (int) $form->ID;

		list( $stored, $record ) = self::current( $form_id );

		$clean = Sanitizer::preserve_stale_pro_tokens( Sanitizer::sanitize_record( $next ), $stored );
		unset( $clean['custom_css'] );

		$changes = self::changes( $record, $clean );

		if ( empty( $changes ) ) {
			return array(
				'form_id' => $form_id,
				'changed' => false,
				'message' => 'The form already looks like this, so nothing changed.',
			);
		}

		if ( $dry_run ) {
			return array(
				'dry_run' => true,
				'would'   => $would,
				'changes' => $changes,
			);
		}

		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? $all : array();

		RestController::maybe_backup_legacy_record( $form_id, $all );

		$all[ $form_id ] = $clean;

		self::remember( $form_id, $stored, $clean );
		update_option( self::OPTION, $all, false );

		return array(
			'form_id'  => $form_id,
			'changed'  => true,
			'palette'  => isset( $clean['palette'] ) ? $clean['palette'] : '',
			'template' => isset( $clean['template'] ) ? $clean['template'] : '',
			'changes'  => $changes,
			'note'     => 'The form shows the new style on its next page load. restore-form-style undoes this change.',
		);
	}

	/**
	 * What differs between two style records: palette, template and each setting, capped at 40 settings.
	 *
	 * @param array $before Record now.
	 * @param array $after  Next record.
	 * @return array
	 */
	private static function changes( $before, $after ) {
		$changes = array();

		foreach ( array( 'palette', 'template' ) as $key ) {
			$old = isset( $before[ $key ] ) ? (string) $before[ $key ] : '';
			$new = isset( $after[ $key ] ) ? (string) $after[ $key ] : '';

			if ( $old !== $new ) {
				$changes[ $key ] = array(
					'before' => $old,
					'after'  => $new,
				);
			}
		}

		$tokens = array();
		foreach ( Schema::tokens() as $token ) {
			$key     = $token['key'];
			$default = array( 'desktop' => $token['default'] );
			$old     = isset( $before['tokens'][ $key ] ) && is_array( $before['tokens'][ $key ] ) ? $before['tokens'][ $key ] : $default;
			$new     = isset( $after['tokens'][ $key ] ) && is_array( $after['tokens'][ $key ] ) ? $after['tokens'][ $key ] : $default;

			if ( self::bag( $old ) !== self::bag( $new ) ) {
				$tokens[ $key ] = array(
					'before' => count( $old ) > 1 ? $old : reset( $old ),
					'after'  => count( $new ) > 1 ? $new : reset( $new ),
				);
			}
		}

		if ( $tokens ) {
			$changes['tokens_changed'] = count( $tokens );
			$changes['tokens']         = array_slice( $tokens, 0, 40, true );
		}

		return $changes;
	}

	/**
	 * Why a value is not valid for a style setting, as what it expects, or '' when it is valid.
	 *
	 * @param array $token Token definition.
	 * @param mixed $value Value or device bag.
	 * @return string
	 */
	private static function check( $token, $value ) {
		$bag = self::is_bag( $value ) ? $value : array( 'desktop' => $value );

		if ( array_diff( array_keys( $bag ), empty( $token['responsive'] ) ? array( 'desktop' ) : array( 'desktop', 'tablet', 'mobile' ) ) ) {
			return empty( $token['responsive'] ) ? 'one value for every screen size' : 'a value or { desktop, tablet, mobile }';
		}

		foreach ( $bag as $device_value ) {
			if ( ! self::valid( $token, $device_value ) ) {
				return self::expects( $token );
			}
		}

		return '';
	}

	/**
	 * Whether a single value is exactly what the Style Customizer would store for a setting, so nothing is silently
	 * changed, clamped or dropped.
	 *
	 * @param array $token Token definition.
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function valid( $token, $value ) {
		if ( ! empty( $token['source'] ) && 'google_fonts' === $token['source'] ) {
			return is_string( $value ) && ( '' === $value || in_array( $value, function_exists( 'evfsc_get_google_font_families' ) ? evfsc_get_google_font_families() : array(), true ) );
		}

		$clean = Sanitizer::sanitize_scalar( $token, $value );

		switch ( $token['type'] ) {
			case 'color':
				return is_string( $value ) && strtolower( trim( $value ) ) === strtolower( (string) $clean );

			case 'slider':
				return is_numeric( $value ) && (float) $clean === (float) $value;

			case 'select':
			case 'align':
				return is_scalar( $value ) && (string) $clean === (string) $value;

			case 'toggle':
				return is_bool( $value );

			case 'box4':
				if ( ! is_array( $value ) || array_diff( array_keys( $value ), array( 'top', 'right', 'bottom', 'left', 'unit' ) ) ) {
					return false;
				}
				foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
					if ( ! isset( $value[ $side ] ) || ! is_numeric( $value[ $side ] ) || (float) $value[ $side ] !== (float) $clean[ $side ] ) {
						return false;
					}
				}
				return ! isset( $value['unit'] ) || ( isset( $clean['unit'] ) && $clean['unit'] === $value['unit'] );

			case 'fontstyle':
				if ( ! is_array( $value ) || array_diff( array_keys( $value ), array( 'bold', 'italic', 'underline', 'uppercase', 'weight' ) ) ) {
					return false;
				}
				foreach ( array( 'bold', 'italic', 'underline', 'uppercase' ) as $flag ) {
					if ( isset( $value[ $flag ] ) && ! is_bool( $value[ $flag ] ) ) {
						return false;
					}
				}
				return ! isset( $value['weight'] ) || (string) $value['weight'] === $clean['weight'];
		}

		return false;
	}

	/**
	 * What a style setting accepts, in words.
	 *
	 * @param array $token Token definition.
	 * @return string
	 */
	private static function expects( $token ) {
		if ( ! empty( $token['source'] ) && 'google_fonts' === $token['source'] ) {
			return 'a Google Font family name such as "Roboto", or "" for the theme\'s font';
		}

		$unit = isset( $token['unit'] ) ? ' ' . $token['unit'] : '';
		$min  = isset( $token['min'] ) ? $token['min'] : 0;

		switch ( $token['type'] ) {
			case 'color':
				return 'a colour such as #1a73e8 or rgba(26,115,232,0.5)' . ( empty( $token['gradientable'] ) ? '' : ', or a linear-gradient() or radial-gradient() of colours' );

			case 'slider':
				return sprintf( 'a number from %s to %s%s%s', $min, isset( $token['max'] ) ? $token['max'] : 9999, $unit, isset( $token['step'] ) && $token['step'] < 1 ? '' : ' (whole numbers)' );

			case 'select':
				return 'one of: ' . implode( ', ', wp_list_pluck( isset( $token['options'] ) ? $token['options'] : array(), 'value' ) );

			case 'align':
				return 'left, center or right';

			case 'toggle':
				return 'true or false';

			case 'box4':
				return sprintf(
					'{ top, right, bottom, left } numbers from %s to %s%s',
					isset( $token['min'] ) ? $token['min'] : ( false !== strpos( $token['key'], 'margin' ) ? -1000 : 0 ),
					isset( $token['max'] ) ? $token['max'] : 1000,
					empty( $token['units'] ) ? '' : ', with an optional unit: ' . implode( ', ', $token['units'] )
				);

			case 'fontstyle':
				return '{ bold, italic, underline, uppercase } as true or false, and an optional weight: ' . implode( ', ', array_filter( wp_list_pluck( isset( $token['weight_options'] ) ? $token['weight_options'] : array(), 'value' ), 'strlen' ) );
		}

		return 'a supported value';
	}

	/**
	 * Style settings AI apps can change, keyed by token key: every visible one except the background image.
	 *
	 * @return array
	 */
	private static function writable_tokens() {
		$tokens = array();

		foreach ( Schema::tokens() as $token ) {
			if ( empty( $token['hidden'] ) && 'media' !== $token['type'] ) {
				$tokens[ $token['key'] ] = $token;
			}
		}

		return $tokens;
	}

	/**
	 * Built-in and saved templates.
	 *
	 * @return array
	 */
	private static function templates() {
		return array_merge( Templates::user_templates(), Templates::all() );
	}

	/**
	 * Whether this site can apply a template: free built-ins always, the rest only with Pro.
	 *
	 * @param array $template Template.
	 * @return bool
	 */
	private static function template_allowed( $template ) {
		return Engine::pro_active() || ( empty( $template['custom'] ) && Templates::is_free_template_id( $template['id'] ) );
	}

	/**
	 * The form from the input, or an error when styling is off, the form is missing, or it is in the trash.
	 *
	 * @param array $input form_id.
	 * @return WP_Post|WP_Error
	 */
	private static function form( $input ) {
		$unavailable = self::unavailable();
		if ( $unavailable ) {
			return $unavailable;
		}

		$form = get_post( isset( $input['form_id'] ) ? (int) $input['form_id'] : 0 );

		if ( ! $form || 'everest_form' !== $form->post_type ) {
			return new WP_Error( 'evf_form_not_found', 'Form not found.', array( 'status' => 404 ) );
		}

		if ( 'trash' === $form->post_status ) {
			return new WP_Error( 'evf_form_trashed', 'The form is in the trash. Use restore-form to bring it back first.', array( 'status' => 409 ) );
		}

		return $form;
	}

	/**
	 * An error when the Style Customizer is switched off on this site, else null.
	 *
	 * @return WP_Error|null
	 */
	private static function unavailable() {
		if ( ! class_exists( 'EverestForms\Addons\StyleCustomizer\V2\Engine' ) || ! Engine::enabled() ) {
			return new WP_Error( 'evf_style_unavailable', 'The Style Customizer is switched off on this site.', array( 'status' => 501 ) );
		}

		return null;
	}

	/**
	 * The record a form had before the last AI style change, or null when there is none or the style changed since.
	 *
	 * @param int   $form_id Form ID.
	 * @param array $stored  Stored record now.
	 * @return array|null
	 */
	private static function previous( $form_id, $stored ) {
		$previous = get_option( self::PREVIOUS_OPTION, array() );

		if ( ! isset( $previous[ $form_id ]['after'] ) || ! array_key_exists( 'record', $previous[ $form_id ] ) ) {
			return null;
		}

		if ( md5( (string) wp_json_encode( $stored ) ) !== $previous[ $form_id ]['after'] ) {
			return null;
		}

		return is_array( $previous[ $form_id ]['record'] ) ? $previous[ $form_id ]['record'] : array();
	}

	/**
	 * Keep the record a form had before an AI style change, and a fingerprint of what replaced it.
	 *
	 * @param int   $form_id Form ID.
	 * @param array $before  Record before.
	 * @param array $after   Record written.
	 */
	private static function remember( $form_id, $before, $after ) {
		$previous = get_option( self::PREVIOUS_OPTION, array() );
		$previous = is_array( $previous ) ? $previous : array();

		foreach ( array_keys( $previous ) as $id ) {
			if ( 'everest_form' !== get_post_type( $id ) ) {
				unset( $previous[ $id ] );
			}
		}

		$previous[ $form_id ] = array(
			'record' => $before,
			'after'  => md5( (string) wp_json_encode( empty( $after ) ? array() : $after ) ),
		);

		update_option( self::PREVIOUS_OPTION, $previous, false );
	}

	/**
	 * A form's stored style record and the record it renders with.
	 *
	 * @param int $form_id Form ID.
	 * @return array Stored record (empty when unstyled) and the effective v2 record.
	 */
	private static function current( $form_id ) {
		$all    = get_option( self::OPTION, array() );
		$stored = isset( $all[ $form_id ] ) && is_array( $all[ $form_id ] ) ? $all[ $form_id ] : array();

		return array( $stored, Migrator::effective_record( $stored ) );
	}

	/**
	 * Whether the form's Apply Theme Style is on, which keeps the theme's font when a template is applied.
	 *
	 * @param int $form_id Form ID.
	 * @return bool
	 */
	private static function theme_style( $form_id ) {
		return 'default' !== get_post_meta( $form_id, 'everest_forms_enable_theme_style', true );
	}

	/**
	 * Whether a value is a per-device bag rather than a single value.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_bag( $value ) {
		return is_array( $value ) && array_intersect( array_keys( $value ), array( 'desktop', 'tablet', 'mobile' ) );
	}

	/**
	 * A device bag in a form that compares equal whatever the key order or number type.
	 *
	 * @param array $bag Device bag.
	 * @return string
	 */
	private static function bag( $bag ) {
		ksort( $bag );

		return wp_json_encode( $bag );
	}
}
