<?php
/**
 * PRDDD Availability check on product page
 *
 * @author Tyche Softwares
 * @package Product-Delivery-Date-Lite/Frontend
 * @since 2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Availability check on product page class
 *
 * @since 2.0
 */
class Prdd_Lite_Validation {

	/**
	 * Returns the delivery weekdays of a product. All the weekdays when none is selected.
	 *
	 * @param int $settings_id ID of the product the settings are read from.
	 * @return array English weekday names.
	 * @since 4.0.2
	 */
	public static function prdd_lite_get_delivery_days( $settings_id ) {
		$days = get_post_meta( $settings_id, '_woo_prdd_lite_delivery_days', true );
		if ( empty( $days ) || ! is_array( $days ) ) {
			$days = array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );
		}
		return $days;
	}

	/**
	 * Returns the first date of the delivery calendar. Used by the calendar and by the
	 * validation of the submitted date, so that both follow the same rule.
	 *
	 * @param int $settings_id ID of the product the settings are read from.
	 * @return DateTimeImmutable Date in the timezone of the site, at midnight.
	 * @since 4.0.2
	 */
	public static function prdd_lite_get_min_date( $settings_id ) {
		$date  = current_datetime();
		$hours = get_post_meta( $settings_id, '_woo_prdd_lite_minimum_delivery_time', true );

		if ( '' !== $hours && 0 !== $hours ) {
			// The minimum time is calculated from the first available weekday for delivery.
			$days = self::prdd_lite_get_delivery_days( $settings_id );
			for ( $i = 0; $i < 7 && ! in_array( $date->format( 'l' ), $days, true ); $i++ ) {
				$date = $date->modify( '+1 day' );
			}
			// Limited to 10 years. A value that is not a number counts as 0.
			$hours   = is_numeric( $hours ) ? min( 87600, max( 0, (float) $hours ) ) : 0;
			$minutes = (int) round( $hours * 60 );
			// Added to the local time, so that a daylight saving change does not move the date.
			$date = new DateTimeImmutable( $date->format( 'Y-m-d H:i:s' ), new DateTimeZone( 'UTC' ) );
			$date = $date->modify( "+{$minutes} minutes" );
		}

		return new DateTimeImmutable( $date->format( 'Y-m-d' ), wp_timezone() );
	}

	/**
	 * Returns the number of days shown in the delivery calendar. Used by the calendar and by the
	 * validation of the submitted date, so that both follow the same rule.
	 *
	 * @param int $settings_id ID of the product the settings are read from.
	 * @return int Number of days. 30 when the stored value is empty or not a number.
	 * @since 4.0.2
	 */
	public static function prdd_lite_get_max_days( $settings_id ) {
		$max_days = get_post_meta( $settings_id, '_woo_prdd_lite_maximum_number_days', true );
		return is_numeric( $max_days ) ? (int) min( 36500, max( 0, (float) $max_days ) ) : 30;
	}

	/**
	 * Returns the ID of the product whose delivery settings apply to a product that is being
	 * added to the cart. This is the product of the submitted page when the product has no
	 * delivery settings itself, or when it is added from the page of its grouped product,
	 * as the calendar of that page follows the settings of the grouped product.
	 *
	 * @param int $product_id Product ID.
	 * @return int
	 * @since 4.0.2
	 */
	public static function prdd_lite_get_settings_id( $product_id ) {
		$settings_id = (int) Prdd_Lite_Common::prdd_lite_get_product_id( $product_id );
		$page_id     = isset( $_REQUEST['add-to-cart'] ) && is_scalar( $_REQUEST['add-to-cart'] ) ? absint( $_REQUEST['add-to-cart'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification

		if ( ! $page_id || (int) $product_id === $page_id ) {
			return $settings_id;
		}

		$page_settings_id = (int) Prdd_Lite_Common::prdd_lite_get_product_id( $page_id );
		if ( 'on' !== get_post_meta( $page_settings_id, '_woo_prdd_lite_enable_delivery_date', true ) ) {
			return $settings_id;
		}

		$page_product = wc_get_product( $page_id );
		$is_child     = $page_product && $page_product->is_type( 'grouped' ) && in_array( (int) $product_id, array_map( 'intval', $page_product->get_children() ), true );

		if ( $is_child || 'on' !== get_post_meta( $settings_id, '_woo_prdd_lite_enable_delivery_date', true ) ) {
			return $page_settings_id;
		}
		return $settings_id;
	}

	/**
	 * Returns the delivery date submitted with the add to cart form.
	 *
	 * @return string Sanitized value, empty when no date is submitted.
	 * @since 4.0.2
	 */
	public static function prdd_lite_get_posted_date() {
		return isset( $_POST['prdd_lite_hidden_date'] ) ? sanitize_text_field( wp_unslash( $_POST['prdd_lite_hidden_date'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	}

	/**
	 * Checks a submitted date with the rules of the delivery calendar.
	 *
	 * @param string $raw         Date in the Y-n-j format.
	 * @param int    $settings_id ID of the product the settings are read from.
	 * @return DateTimeImmutable|false The date, false when it can not be selected in the calendar.
	 * @since 4.0.2
	 */
	public static function prdd_lite_parse_allowed_date( $raw, $settings_id ) {
		if ( ! preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/D', $raw, $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return false;
		}

		if ( 'on' !== get_post_meta( $settings_id, '_woo_prdd_lite_enable_delivery_date', true ) ) {
			return false;
		}

		$min_date = self::prdd_lite_get_min_date( $settings_id );
		$max_days = self::prdd_lite_get_max_days( $settings_id );
		$max_date = $min_date->modify( ( $max_days - 1 ) . ' days' );
		$date     = $min_date->setDate( (int) $parts[1], (int) $parts[2], (int) $parts[3] );

		if ( $date < $min_date || $date > $max_date || ! in_array( $date->format( 'l' ), self::prdd_lite_get_delivery_days( $settings_id ), true ) ) {
			return false;
		}

		$product_holidays = apply_filters( 'prdd_lite_additional_holidays', get_post_meta( $settings_id, '_woo_prdd_lite_holidays', true ) );
		$holidays         = explode( ',', get_option( 'prdd_lite_global_holidays', '' ) . ',' . $product_holidays );

		return in_array( $date->format( 'j-n-Y' ), $holidays, true ) ? false : $date;
	}

	/**
	 * Returns a date in the date format and the language of the delivery calendar.
	 *
	 * @param DateTimeImmutable $date Date.
	 * @return string
	 * @since 4.0.2
	 */
	public static function prdd_lite_get_date_label( $date ) {
		$formats = prdd_lite_get_delivery_arrays( 'prdd_lite_date_formats' );
		$format  = get_option( 'prdd_lite_date_format', 'mm/dd/y' );
		$format  = isset( $formats[ $format ] ) ? $formats[ $format ] : 'm/d/y';
		$names   = array(
			'F' => array( 'monthNames', (int) $date->format( 'n' ) - 1 ),
			'M' => array( 'monthNamesShort', (int) $date->format( 'n' ) - 1 ),
			'l' => array( 'dayNames', (int) $date->format( 'w' ) ),
			'D' => array( 'dayNamesShort', (int) $date->format( 'w' ) ),
		);

		$label = '';
		foreach ( str_split( $format ) as $char ) {
			$name   = isset( $names[ $char ] ) ? self::prdd_lite_get_calendar_name( $names[ $char ][0], $names[ $char ][1] ) : '';
			$label .= '' !== $name ? $name : $date->format( $char );
		}
		return sanitize_text_field( $label );
	}

	/**
	 * Returns a month or weekday name from the language file of the delivery calendar.
	 *
	 * @param string $key   Name of the list, e.g. monthNames.
	 * @param int    $index Position in the list.
	 * @return string Empty when the name is not found.
	 * @since 4.0.2
	 */
	private static function prdd_lite_get_calendar_name( $key, $index ) {
		static $files = array();

		$language = get_option( 'prdd_lite_language', 'en-GB' );
		if ( ! is_string( $language ) || ! array_key_exists( $language, prdd_lite_get_delivery_arrays( 'prdd_lite_languages' ) ) ) {
			$language = 'en-GB';
		}

		if ( ! isset( $files[ $language ] ) ) {
			$file               = dirname( __DIR__ ) . '/js/i18n/jquery.ui.datepicker-' . $language . '.js';
			$files[ $language ] = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		}

		if ( ! preg_match( '/\b' . $key . '\s*:\s*\[(.*?)\]/s', $files[ $language ], $list ) ) {
			return '';
		}
		preg_match_all( '/\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)"/s', $list[1], $matches, PREG_SET_ORDER );
		return isset( $matches[ $index ] ) ? stripslashes( end( $matches[ $index ] ) ) : '';
	}

	/**
	 * This functions validates the Availability for the selected date and timeslots.
	 *
	 * @hook woocommerce_add_to_cart_validation
	 *
	 * @param bool $passed - Whether the product should be added to the cart or no.
	 * @param int  $product_id Product ID.
	 * @param int  $qty - Qty of the product being added.
	 *
	 * @return bool True if product should be added to cart, else false.
	 * @since 2.0
	 */
	public static function prdd_lite_get_validate_add_cart_item( $passed, $product_id, $qty ) {// phpcs:ignore

		$duplicate_of = Prdd_Lite_Common::prdd_lite_get_product_id( $product_id );

		$prdd_settings                 = get_post_meta( $duplicate_of, '_woo_prdd_lite_enable_delivery_date', true );
		$prdd_delivery_field_mandatory = get_post_meta( $duplicate_of, '_woo_prdd_lite_delivery_field_mandatory', true );

		$posted_date = self::prdd_lite_get_posted_date();

		if ( '' === $posted_date && 'on' === $prdd_delivery_field_mandatory && 'on' === $prdd_settings ) {

			wc_add_notice( '<b>' . __( 'Delivery Date', 'product-delivery-date-for-woocommerce-lite' ) . '</b>' . __( ' is a required field.', 'product-delivery-date-for-woocommerce-lite' ), 'error' );

			$passed = false;
		} elseif ( '' !== $posted_date ) {
			$settings_id = self::prdd_lite_get_settings_id( $product_id );

			// The date of a product without delivery settings is not saved, so it is not an error.
			if ( 'on' === get_post_meta( $settings_id, '_woo_prdd_lite_enable_delivery_date', true ) && ! self::prdd_lite_parse_allowed_date( $posted_date, $settings_id ) ) {
				$message = __( 'Please choose an available delivery date.', 'product-delivery-date-for-woocommerce-lite' );
				if ( ! wc_has_notice( $message, 'error' ) ) {
					wc_add_notice( $message, 'error' );
				}
				$passed = false;
			}
		}

		// Keeps the result of the earlier checks, e.g. a failed check of another plugin.
		return $passed;
	}

	/**
	 * Messages for the products removed from the cart in this request, shown by the Store API.
	 *
	 * @var string[]
	 */
	private static $removed_messages = array();

	/**
	 * Checks the delivery dates of the cart again each time the cart is loaded, and removes the
	 * products whose date can no longer be selected, for example because it has passed. The
	 * customer is asked to add the product again with a new date. This runs before the classic
	 * checkout and the Store API, used by the cart and checkout blocks, place an order.
	 *
	 * @hook woocommerce_cart_loaded_from_session
	 *
	 * @param WC_Cart $cart Cart.
	 * @since 4.0.2
	 */
	public static function prdd_lite_check_cart_dates( $cart ) {
		foreach ( $cart->get_cart() as $key => $item ) {
			$deliveries = isset( $item['prdd_lite_delivery'] ) && is_array( $item['prdd_lite_delivery'] ) ? $item['prdd_lite_delivery'] : array();

			foreach ( $deliveries as $delivery ) {
				if ( empty( $delivery['delivery_hidden_date'] ) ) {
					continue;
				}

				$settings_id = ! empty( $delivery['settings_id'] ) ? absint( $delivery['settings_id'] ) : (int) Prdd_Lite_Common::prdd_lite_get_product_id( $item['product_id'] );

				// When the delivery date has been switched off for the product, the product stays in the cart.
				if ( 'on' !== get_post_meta( $settings_id, '_woo_prdd_lite_enable_delivery_date', true ) || self::prdd_lite_parse_allowed_date( (string) $delivery['delivery_hidden_date'], $settings_id ) ) {
					continue;
				}

				$product = $item['data'];
				$name    = $product instanceof WC_Product ? $product->get_name() : get_the_title( $item['product_id'] );
				$link    = $product instanceof WC_Product ? $product->get_permalink() : get_permalink( $item['product_id'] );
				$label   = isset( $delivery['delivery_date'] ) && '' !== $delivery['delivery_date'] ? $delivery['delivery_date'] : $delivery['delivery_hidden_date'];

				$cart->remove_cart_item( $key );

				/* translators: 1: delivery date, 2: product name. */
				$text = sprintf( __( 'The delivery date %1$s for %2$s is no longer available, so the product has been removed from your cart. Please add it again with a new delivery date.', 'product-delivery-date-for-woocommerce-lite' ), $label, $name );

				if ( WC()->is_store_api_request() ) {
					// The cart and checkout blocks show the errors of the Store API response, not the notices.
					self::$removed_messages[] = $text;
				} else {
					wc_add_notice( esc_html( $text ) . ' <a href="' . esc_url( $link ) . '">' . esc_html__( 'Choose a new date', 'product-delivery-date-for-woocommerce-lite' ) . '</a>', 'error' );
				}
				break;
			}
		}
	}

	/**
	 * Adds the products removed in this request to the errors of the Store API, so that the cart and
	 * checkout blocks show them and an order is not placed without the customer seeing them.
	 *
	 * @hook woocommerce_store_api_cart_errors
	 *
	 * @param WP_Error $errors Errors of the cart.
	 * @since 4.0.2
	 */
	public static function prdd_lite_store_api_cart_errors( $errors ) {
		foreach ( self::$removed_messages as $message ) {
			$errors->add( 'prdd_lite_delivery_date_unavailable', $message );
		}
	}
}
