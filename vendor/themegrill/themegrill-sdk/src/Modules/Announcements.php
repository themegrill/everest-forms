<?php
/**
 * File responsible for announcements.
 *
 * This is used to display information about limited events, such as Black Friday.
 *
 * @package     ThemeGrillSDK
 * @subpackage  Modules
 * @copyright   Copyright (c) 2025, ThemeGrill
 * @license     http://opensource.org/licenses/gpl-3.0.php GNU Public License
 * @since       1.0.0
 */

namespace ThemeGrillSDK\Modules;

use DateTime;
use ThemeGrillSDK\Common\AbstractModule;
use ThemeGrillSDK\Loader;
use ThemeGrillSDK\Product;

/**
 * Announcement module for the ThemeGrill SDK.
 */
class Announcements extends AbstractModule {

	const SALE_DURATION_BLACK_FRIDAY = '+11 days'; // DateTime modifier, runs through Cyber Week.

	/**
	 * Days to hide the notice after it is closed, before showing it again.
	 */
	const SNOOZE_DAYS = 2;

	/**
	 * Sale events the SDK knows about.
	 */
	const EVENTS = array( 'black_friday', 'holiday' );

	/**
	 * Freemius slugs of ThemeGrill paid products, mapped to the parent theme they need, if any.
	 */
	const FREEMIUS_SLUGS = array(
		'zakra-pro'           => 'zakra',
		'colormag'            => '',
		'blockart-blocks-pro' => '',
		'magazine-blocks-pro' => '',
	);

	/**
	 * Unlicensed products named first in the notice, by install count. Others follow in any order.
	 */
	const UNLICENSED_PRIORITY = array( 'user-registration', 'everest-forms-pro', 'colormag', 'zakra-pro' );

	/**
	 * Mark if the notice was already loaded.
	 *
	 * @var boolean
	 */
	private static $notice_loaded = false;

	/**
	 * Cached license state of the site's ThemeGrill pro products.
	 *
	 * @var array|null
	 */
	private static $license_state = null;

	/**
	 * The product to be used.
	 *
	 * @var string
	 */
	private static $current_product = '';

	/**
	 * Check if the module can be loaded.
	 *
	 * @param Product $product Product data.
	 *
	 * @return bool
	 */
	public function can_load( $product ) {
		if ( $this->is_from_partner( $product ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Load the module for the selected product.
	 *
	 * @param Product $product Product data.
	 *
	 * @return void
	 */
	public function load( $product ) {
		$this->product = $product;

		add_filter(
			'themegrill_sdk_is_black_friday_sale',
			function ( $is_black_friday ) {
				return $this->is_black_friday_sale( $this->get_current_date() );
			}
		);

		add_action( 'admin_init', array( $this, 'load_announcements' ) );
	}

	/**
	 * Load all valid announcements.
	 *
	 * @return void
	 */
	public function load_announcements() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( '' === $this->get_active_event( $this->get_current_date() ) ) {
			return;
		}

		$license_state = $this->get_license_state();
		if ( 'active' === $license_state['status'] ) {
			return;
		}

		add_action( 'admin_notices', array( $this, 'black_friday_notice_render' ) );
		add_action( 'wp_ajax_themegrill_sdk_dismiss_event_notice', array( $this, 'disable_notification_ajax' ) );
		// Close links rendered by SDK 1.0.6 and older use this action.
		add_action( 'wp_ajax_themegrill_sdk_dismiss_black_friday_notice', array( $this, 'disable_notification_ajax' ) );
		add_action(
			'themegrill_internal_page',
			function ( $plugin, $page_slug ) {
				self::$current_product = $plugin;
			},
			10,
			2
		);
	}



	/**
	 * Get the remaining time for the event in a human-readable format.
	 *
	 * @param DateTime $end_date The end date for event.
	 *
	 * @return string Remaining time for the event.
	 */
	public function get_remaining_time_for_event( $end_date ) {
		return human_time_diff( $this->get_current_date()->getTimestamp(), $end_date->getTimestamp() );
	}

	/**
	 * Check if the announcement can be shown.
	 *
	 * @param DateTime $current_date The announcement to check.
	 * @param int      $user_id      The user id to show the notice.
	 * @param string   $event        Sale event slug.
	 *
	 * @return bool
	 */
	public function can_show_notice( $current_date, $user_id, $event = 'black_friday' ) {
		$dates = $this->get_event_dates( $event, $current_date );

		// Unknown event: never show, rather than fall back to another event's dismissal state.
		if ( empty( $dates ) ) {
			return false;
		}

		$user_notice_dismiss_timestamp = (int) get_user_meta( $user_id, 'themegrill_sdk_dismissed_notice_' . $event, true );

		// Compare with the sale start, as the holiday sale spans two years.
		if ( $user_notice_dismiss_timestamp >= $dates['start']->getTimestamp() ) {
			return false;
		}

		$user_notice_snooze_timestamp = (int) get_user_meta( $user_id, 'themegrill_sdk_snoozed_notice_' . $event, true );

		return ( $current_date->getTimestamp() - $user_notice_snooze_timestamp ) >= self::SNOOZE_DAYS * DAY_IN_SECONDS;
	}

	/**
	 * Get the sale event running on the given date.
	 *
	 * @since 1.0.7
	 *
	 * @param DateTime $current_date The date to check.
	 * @return string Event slug, empty when no sale is running.
	 */
	public function get_active_event( $current_date ) {
		foreach ( self::EVENTS as $event ) {
			$dates = $this->get_event_dates( $event, $current_date );

			if ( ! empty( $dates ) && $dates['start'] <= $current_date && $current_date <= $dates['end'] ) {
				return $event;
			}
		}

		return '';
	}

	/**
	 * Get the start and end dates of a sale event.
	 *
	 * The holiday sale runs from December 14 to January 6, so in January it belongs to the previous year.
	 *
	 * @since 1.0.7
	 *
	 * @param string   $event        Sale event slug.
	 * @param DateTime $current_date The date used to pick the year.
	 * @return DateTime[] Array with start and end keys, empty for an unknown event.
	 */
	public function get_event_dates( $event, $current_date ) {
		switch ( $event ) {
			case 'black_friday':
				$start = $this->get_start_date( $current_date );

				return array(
					'start' => $start,
					'end'   => $this->get_end_date( $start ),
				);

			case 'holiday':
				$year = (int) $current_date->format( 'Y' );
				if ( '01' === $current_date->format( 'm' ) ) {
					--$year;
				}

				return array(
					'start' => new DateTime( "{$year}-12-14 00:00:00" ),
					'end'   => new DateTime( ( $year + 1 ) . '-01-06 23:59:59' ),
				);
		}

		// Every event in EVENTS needs a case above, an unknown one must not borrow another event's dates.
		return array();
	}

	/**
	 * Get the license state of the ThemeGrill pro products on the site.
	 *
	 * Status is active when any pro product has a valid license, inactive when a pro product has none, otherwise none.
	 *
	 * @since 1.0.7
	 *
	 * @return array Array with status and the name of an unlicensed product.
	 */
	public function get_license_state() {
		if ( null !== self::$license_state ) {
			return self::$license_state;
		}

		$unlicensed = array();

		foreach ( Loader::get_products() as $product ) {
			if ( $this->is_sdk_license_active( $product ) ) {
				self::$license_state = array(
					'status'  => 'active',
					'product' => '',
				);

				return self::$license_state;
			}

			$id = basename( $product->get_file(), '.php' );

			// User Registration Pro has no Requires License header, it flags itself with a constant.
			if ( $product->requires_license() || ( 'user-registration' === $id && defined( 'UR_PRO_ACTIVE' ) && UR_PRO_ACTIVE ) ) {
				$unlicensed[ $id ] = preg_replace( '/\s*\(\s*Pro\s*\)/i', ' Pro', $product->get_name() );
			}
		}

		if ( class_exists( '\Freemius' ) && method_exists( '\Freemius', '_get_all_instances' ) ) {
			foreach ( \Freemius::_get_all_instances() as $freemius ) {
				$slug = $freemius->get_slug();

				if ( ! isset( self::FREEMIUS_SLUGS[ $slug ] ) || ! $freemius->is_premium() ) {
					continue;
				}

				if ( '' !== self::FREEMIUS_SLUGS[ $slug ] && get_template() !== self::FREEMIUS_SLUGS[ $slug ] ) {
					continue;
				}

				if ( $freemius->can_use_premium_code() ) {
					self::$license_state = array(
						'status'  => 'active',
						'product' => '',
					);

					return self::$license_state;
				}

				$unlicensed[ $slug ] = $freemius->get_plugin_title();
			}
		}

		$product = '';
		foreach ( self::UNLICENSED_PRIORITY as $id ) {
			if ( isset( $unlicensed[ $id ] ) ) {
				$product = $unlicensed[ $id ];
				break;
			}
		}

		if ( '' === $product && ! empty( $unlicensed ) ) {
			$product = reset( $unlicensed );
		}

		// A network-wide license may not be visible from a subsite, so never tell multisite users they lack one.
		if ( '' === $product || is_multisite() ) {
			self::$license_state = array(
				'status'  => 'none',
				'product' => '',
			);

			return self::$license_state;
		}

		self::$license_state = array(
			'status'  => 'inactive',
			'product' => $product,
		);

		return self::$license_state;
	}

	/**
	 * Check if an SDK registered product has a valid license.
	 *
	 * Covers the SDK licenser and the EDD updaters used by Everest Forms Pro and User Registration Pro.
	 *
	 * @since 1.0.7
	 *
	 * @param Product $product Product data.
	 * @return bool
	 */
	private function is_sdk_license_active( $product ) {
		if ( 'valid' === $this->get_site_or_network_option( $product->get_key() . '_license_status' ) ) {
			return true;
		}

		$edd_data = $this->get_site_or_network_option( basename( $product->get_file(), '.php' ) . '_license_active' );

		if ( ! is_object( $edd_data ) || ! isset( $edd_data->license ) || 'valid' !== $edd_data->license ) {
			return false;
		}

		if ( empty( $edd_data->expires ) || 'lifetime' === $edd_data->expires ) {
			return true;
		}

		return strtotime( $edd_data->expires ) > $this->get_current_date()->getTimestamp();
	}

	/**
	 * Get an option from the site, falling back to the network on multisite.
	 *
	 * @since 1.0.7
	 *
	 * @param string $name Option name.
	 * @return mixed Option value, empty string when missing.
	 */
	private function get_site_or_network_option( $name ) {
		$value = get_option( $name, '' );

		if ( '' === $value && is_multisite() ) {
			$value = get_site_option( $name, '' );
		}

		return $value;
	}

	/**
	 * Calculate the start date for Black Friday based on the year of the given date.
	 *
	 * Black Friday is the day after the Thanksgiving and the sale starts on the Monday of that week.
	 *
	 * @param DateTime $date The current date object, used to determine the year.
	 * @return DateTime The start date of Black Friday for the given year.
	 */
	public function get_start_date( $date ) {
		$year         = $date->format( 'Y' );
		$black_friday = new DateTime( "last friday of november {$year}" );

		$sale_start = clone $black_friday;
		$sale_start->modify( 'monday this week' );
		$sale_start->setTime( 0, 0 );

		return $sale_start;
	}

	/**
	 * Calculate the event end date.
	 *
	 * @param DateTime $start_date The start date.
	 * @return DateTime The end date.
	 */
	public function get_end_date( $start_date ) {
		$black_friday_end = clone $start_date;
		$black_friday_end->modify( self::SALE_DURATION_BLACK_FRIDAY );
		$black_friday_end->setTime( 23, 59, 59 );
		return $black_friday_end;
	}

	/**
	 * Check if the current date falls within the Black Friday sale period.
	 *
	 * @param DateTime $current_date The date to check.
	 * @return bool True if the date is within the Black Friday sale period, false otherwise.
	 */
	public function is_black_friday_sale( $current_date ) {
		$black_friday_start_date = $this->get_start_date( $current_date );
		$black_friday_end        = $this->get_end_date( $black_friday_start_date );
		return $black_friday_start_date <= $current_date && $current_date <= $black_friday_end;
	}

	/**
	 * Get the notice data.
	 *
	 * @param string $event Sale event slug.
	 * @return array The notice data, empty for an unknown event.
	 */
	public function get_notice_data( $event = 'black_friday' ) {
		$labels          = Loader::$labels['announcements'];
		$dates           = $this->get_event_dates( $event, $this->get_current_date() );
		$time_left_label = $labels['one_time_offer'];

		$utm_location = 'globalnotice';
		if ( ! empty( $this->product ) ) {
			$utm_location = $this->product->get_friendly_name();
		}

		switch ( $event ) {
			case 'holiday':
				$sale_title   = $labels['holiday'];
				$sale_message = $labels['holiday_message'];
				$sale_url     = tgsdk_utmify( 'https://themegrill.com/holiday-sale/', 'holiday' . $dates['start']->format( 'y' ), $utm_location );
				break;

			case 'black_friday':
				$sale_title   = $labels['black_friday'];
				$sale_message = sprintf( $labels['max_savings'], '45%' );
				$sale_url     = tgsdk_utmify(
					apply_filters( 'themegrill_sdk_black_friday_url', 'https://themegrill.com/blackfriday/' ),
					apply_filters( 'themegrill_sdk_black_friday_campaign_name', 'bfcm' . $this->get_current_date()->format( 'y' ) ),
					$utm_location
				);
				break;

			default:
				// Unknown event: no notice, rather than Black Friday content.
				return array();
		}

		$license_state = $this->get_license_state();
		$link_label    = $labels['notice_link_label'];

		if ( 'inactive' === $license_state['status'] ) {
			$sale_message = sprintf( $labels['unlicensed_message'], $sale_title );
			$sale_title   = sprintf( $labels['unlicensed_title'], $license_state['product'] );
			$link_label   = $labels['unlicensed_link_label'];
		}

		return array(
			'title'      => $sale_title,
			'sale_url'   => add_query_arg( 'utm_term', 'inactive' === $license_state['status'] ? 'unlicensed' : 'free', $sale_url ),
			'message'    => $sale_message,
			'time_left'  => $time_left_label,
			'link_label' => $link_label,
		);
	}

	/**
	 * Render the notice of the running sale event.
	 *
	 * @return void
	 */
	public function black_friday_notice_render() {

		// Prevent the notice from being rendered twice.
		if ( self::$notice_loaded ) {
			return;
		}
		self::$notice_loaded = true;

		$event = $this->get_active_event( $this->get_current_date() );

		// No sale running, e.g. it ended between admin_init and admin_notices. Never fall back to another event.
		if ( '' === $event ) {
			return;
		}

		$all_configs = array( 'default' => $this->get_notice_data( $event ) );

		if ( 'holiday' === $event ) {
			/**
			 * Filters the Christmas and New Year sale notice data, keyed by product slug. Return an empty array to hide it.
			 *
			 * @since 1.0.7
			 *
			 * @param array $all_configs Notice data, keyed by product slug.
			 */
			$all_configs = apply_filters( 'themegrill_sdk_holiday_data', $all_configs );
		} elseif ( 'black_friday' === $event ) {
			$all_configs = apply_filters( 'themegrill_sdk_blackfriday_data', $all_configs );
		}

		if ( empty( $all_configs ) ) {
			return;
		}

		$data = end( $all_configs );

		if ( ! empty( self::$current_product ) && isset( $all_configs[ self::$current_product ] ) ) {
			$data = $all_configs[ self::$current_product ];
		}

		if ( empty( $data ) || ! is_array( $data ) ) {
			return;
		}

		$current_user_id = get_current_user_id();
		// wp.org requires site-wide notices to be dismissible, so only an explicit false disables it.
		$can_dismiss = ! isset( $data['dismiss'] ) || false !== $data['dismiss'];

		if ( $can_dismiss && ! $this->can_show_notice( $this->get_current_date(), $current_user_id, $event ) ) {
			return;
		}

		$sale_url           = ! empty( $data['sale_url'] ) ? $data['sale_url'] : '';
		$hide_other_notices = ! empty( $data['hide_other_notices'] ) ? $data['hide_other_notices'] : ! $can_dismiss;
		$dismiss_notice_url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'themegrill_sdk_dismiss_event_notice',
					'event'  => $event,
				),
				admin_url( 'admin-ajax.php' )
			),
			// Tie the nonce to the event, so a close link can only dismiss the notice it belongs to.
			'dismiss_themegrill_event_notice_' . $event
		);
		$dont_show_again_url = add_query_arg( 'permanent', '1', $dismiss_notice_url );

		if ( empty( $sale_url ) ) {
			return;
		}

		if ( ! current_user_can( 'install_plugins' ) ) {
			$sale_url = remove_query_arg( 'lkey', $sale_url );
		}

		?>
		<style>
			.themegrill-sale {
				border-left-color: #0466CB;
			}
			.themegrill-sale :is(.themegrill-sale-title, p) {
				margin: 0;
			}
			.themegrill-sale-container {
				display: flex;
				align-items: flex-start;
				gap: 12px;
				padding: 12px 10px 12px 0;
			}
			.themegrill-sale-content {
				display: flex;
				flex-direction: column;
				flex-grow: 1;
				gap: 4px;
			}
			.themegrill-sale a {
				text-decoration: none;
			}
			.themegrill-sale p a {
				margin-left: 1rem;
				padding: 7px 12px;
				border-radius: 4px;
				background: #0466CB;
				color: white;
				font-weight: 700;
			}
			.themegrill-sale a.themegrill-sale-dont-show {
				color: #787c82;
				font-size: 12px;
				text-decoration: underline;
			}
			.themegrill-sale-dismiss {
				margin-left: auto;
			}
			.themegrill-sale-dismiss span {
				color: #787c82;
				font-size: 16px;
			}
			.notice.themegrill-sale {
				padding: 0;
			}
			.themegrill-sale-logo {
				display: flex;
				flex-shrink: 0;
				margin-left: 10px;
			}
			.themegrill-sale-time-left {
				margin-left: 5px;
				padding: 3px 5px;
				border-radius: 4px;
				background-color: #dfdfdf;
				font-weight: 600;
				font-size: x-small;
				line-height: 1;
			}
			.themegrill-sale-title {
				font-size: 14px;
				display: flex;
				align-items: center;
			}
			.themegrill-sale-action {
				display: flex;
				align-items: center;
				gap: 12px;
				margin-top: 6px;
			}
			<?php if ( $hide_other_notices ) : ?>
				.notice:not(.themegrill-sale) {
					display: none;
				}
			<?php endif; ?>
		</style>
		<div class="themegrill-sale notice notice-info" data-event-slug="<?php echo esc_attr( $event ); ?>">
			<div class="themegrill-sale-container">
				<div class="themegrill-sale-logo">
					<img
						width="45"
						height="45"
						src="<?php echo esc_url( $this->get_sdk_uri() . 'assets/images/themegrill-logo.png' ); ?>"
						alt="ThemeGrill"
					/>
				</div>
				<div class="themegrill-sale-content">
					<h4 class="themegrill-sale-title">
						<?php echo esc_html( $data['title'] ); ?>
						<span class="themegrill-sale-time-left">
							<?php echo esc_html( $data['time_left'] ); ?>
						</span>
					</h4>
					<p>
						<?php echo wp_kses_post( $data['message'] ); ?>
					</p>
					<div class="themegrill-sale-action">
						<a
							href="<?php echo esc_url( $sale_url ); ?>"
							target="_blank"
							class="button button-primary themegrill-sale-button"
						>
						<?php echo esc_html( ! empty( $data['link_label'] ) ? $data['link_label'] : Loader::$labels['announcements']['notice_link_label'] ); ?>
						</a>
						<?php if ( $can_dismiss ) : ?>
						<a href="<?php echo esc_url( $dont_show_again_url ); ?>" class="themegrill-sale-dont-show">
							<?php echo esc_html( Loader::$labels['announcements']['dont_show_again'] ); ?>
						</a>
						<?php endif; ?>
					</div>
				</div>
				<?php if ( $can_dismiss ) : ?>
				<a href="<?php echo esc_url( $dismiss_notice_url ); ?>" class="themegrill-sale-dismiss">
					<span class="dashicons dashicons-dismiss"></span>
				</a>
				<?php endif; ?>
			</div>
		</div>
		<script>
			// Note: Some plugins use React and the content is ready after the `DOMContentLoaded` event. Use this function to reposition the notice after components have rendered.
			window.tgsdk_reposition_notice = function() {
				const bannerRoot = document.getElementById('tgsdk_banner');
				const saleNotice = document.querySelector('.themegrill-sale');
				if ( ! bannerRoot || ! saleNotice ) {
					return;
				}

				bannerRoot.appendChild(saleNotice);
			};

			document.addEventListener( 'DOMContentLoaded', function() {
				window.tgsdk_reposition_notice();
			} );
		</script>
		<?php
	}

	/**
	 * Disable the notification via ajax.
	 *
	 * @return void
	 */
	public function disable_notification_ajax() {
		// The nonce is checked below, its action depends on the event.
		$event = isset( $_GET['event'] ) ? sanitize_key( wp_unslash( $_GET['event'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' === $event ) {
			// Close links rendered by SDK 1.0.6 and older carry no event and were only ever for Black Friday.
			check_ajax_referer( 'dismiss_themegrill_event_notice' );
			$event = 'black_friday';
		} elseif ( in_array( $event, self::EVENTS, true ) ) {
			check_ajax_referer( 'dismiss_themegrill_event_notice_' . $event );
		} else {
			// Unknown event: dismiss nothing, rather than another event's notice.
			wp_die( '', '', array( 'response' => 400 ) );
		}

		$meta_key = ( isset( $_GET['permanent'] ) && '1' === sanitize_key( wp_unslash( $_GET['permanent'] ) ) )
			? 'themegrill_sdk_dismissed_notice_' . $event
			: 'themegrill_sdk_snoozed_notice_' . $event;

		update_user_meta( get_current_user_id(), $meta_key, $this->get_current_date()->getTimestamp() );

		$return_page_url = wp_get_referer();
		if ( empty( $return_page_url ) ) {
			$return_page_url = admin_url();
		}

		wp_safe_redirect( $return_page_url );
		exit;
	}
}
