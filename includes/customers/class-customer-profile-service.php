<?php
/**
 * Canonical customer profile shared by WooCommerce, VitePOS and Documents.
 *
 * @package Digitalizat360\POSToolkit
 */

declare(strict_types=1);

namespace Digitalizat360\Customers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use RuntimeException;
use WC_Order;
use WP_Error;
use WP_User;

final class CustomerProfileService {
	public const TAX_META_KEY = 'billing_nif';
	public const VITEPOS_TAX_FIELD = 'd360_tax_id';
	public const VITEPOS_COMPANY_FIELD = 'd360_company';

	/** @var list<string> */
	private const LEGACY_TAX_KEYS = array(
		'billing_nif',
		'_billing_nif',
		'billing_vat',
		'_billing_vat',
		'billing_cif',
		'_billing_cif',
		'billing_tax_id',
		'_billing_tax_id',
		'vat_number',
		'_vat_number',
		'tax_id',
		'cif',
		'nif',
		'business_tax_id',
		'_business_tax_id',
		'd360_tax_id',
	);

	/**
	 * Returns the canonical profile for one WordPress/WooCommerce customer.
	 *
	 * @return array<string,mixed>|null
	 */
	public function get( int $user_id ): ?array {
		$user = get_user_by( 'id', $user_id );
		if ( ! $user instanceof WP_User ) {
			return null;
		}

		$first_name = trim( (string) get_user_meta( $user_id, 'billing_first_name', true ) );
		if ( '' === $first_name ) {
			$first_name = trim( (string) get_user_meta( $user_id, 'first_name', true ) );
		}
		$last_name = trim( (string) get_user_meta( $user_id, 'billing_last_name', true ) );
		if ( '' === $last_name ) {
			$last_name = trim( (string) get_user_meta( $user_id, 'last_name', true ) );
		}

		$name = trim( $first_name . ' ' . $last_name );
		if ( '' === $name ) {
			$name = trim( (string) $user->display_name );
		}

		return array(
			'id'         => (int) $user->ID,
			'first_name' => $first_name,
			'last_name'  => $last_name,
			'name'       => $name,
			'username'   => (string) $user->user_login,
			'email'      => (string) ( $user->user_email ?: get_user_meta( $user_id, 'billing_email', true ) ),
			'phone'      => (string) get_user_meta( $user_id, 'billing_phone', true ),
			'city'       => (string) get_user_meta( $user_id, 'billing_city', true ),
			'address'    => (string) get_user_meta( $user_id, 'billing_address_1', true ),
			'country'    => (string) ( get_user_meta( $user_id, 'billing_country', true ) ?: 'ES' ),
			'postcode'   => (string) get_user_meta( $user_id, 'billing_postcode', true ),
			'state'      => (string) get_user_meta( $user_id, 'billing_state', true ),
			'company'    => $this->company( $user_id ),
			'tax_id'     => $this->tax_id( $user_id ),
			'roles'      => array_values( (array) $user->roles ),
		);
	}

	/**
	 * Creates a customer using the same WordPress identity model used by VitePOS.
	 *
	 * @param array<string,mixed> $data Customer data.
	 * @return int|WP_Error
	 */
	public function create( array $data ) {
		$first_name = $this->text( $data['first_name'] ?? '' );
		$last_name  = $this->text( $data['last_name'] ?? '' );
		$email      = sanitize_email( (string) ( $data['email'] ?? '' ) );
		$username   = sanitize_user( (string) ( $data['username'] ?? '' ), true );

		if ( '' === $username ) {
			$username = $this->generate_username( $email, $first_name, $last_name );
		}
		if ( username_exists( $username ) ) {
			return new WP_Error( 'd360_customer_username_exists', __( 'That username already exists.', 'd360-pos-documents' ) );
		}
		if ( '' !== $email && email_exists( $email ) ) {
			return new WP_Error( 'd360_customer_email_exists', __( 'A customer with that email already exists.', 'd360-pos-documents' ) );
		}

		$user_id = wp_insert_user(
			array(
				'user_login'   => $username,
				'user_pass'    => wp_generate_password( 24, true, true ),
				'user_email'   => $email,
				'display_name' => trim( $first_name . ' ' . $last_name ) ?: $username,
				'first_name'   => $first_name,
				'last_name'    => $last_name,
				'role'         => 'subscriber', // VitePOS uses subscriber for customers.
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		$result = $this->save( (int) $user_id, $data );
		if ( is_wp_error( $result ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( (int) $user_id );
			return $result;
		}

		update_user_meta( (int) $user_id, 'added_by', get_current_user_id() );
		do_action( 'digitalizat360/customer_created', (int) $user_id, $this->get( (int) $user_id ) );
		return (int) $user_id;
	}

	/**
	 * Updates a customer profile. CIF/NIF/DNI is deliberately optional.
	 *
	 * @param array<string,mixed> $data Customer data.
	 * @return true|WP_Error
	 */
	public function save( int $user_id, array $data ) {
		$user = get_user_by( 'id', $user_id );
		if ( ! $user instanceof WP_User ) {
			return new WP_Error( 'd360_customer_not_found', __( 'The given customer does not exist.', 'd360-pos-documents' ) );
		}

		$first_name = $this->text( $data['first_name'] ?? '' );
		$last_name  = $this->text( $data['last_name'] ?? '' );
		$email      = sanitize_email( (string) ( $data['email'] ?? '' ) );

		if ( '' !== $email ) {
			$existing = email_exists( $email );
			if ( $existing && (int) $existing !== $user_id ) {
				return new WP_Error( 'd360_customer_email_exists', __( 'That email belongs to another user.', 'd360-pos-documents' ) );
			}
		}

		$wp_update = array(
			'ID'           => $user_id,
			'first_name'   => $first_name,
			'last_name'    => $last_name,
			'display_name' => trim( $first_name . ' ' . $last_name ) ?: (string) $user->display_name,
		);
		if ( '' !== $email || '' !== (string) $user->user_email ) {
			$wp_update['user_email'] = $email;
		}
		$updated = wp_update_user( $wp_update );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		$billing = array(
			'billing_first_name' => $first_name,
			'billing_last_name'  => $last_name,
			'billing_email'      => $email,
			'billing_phone'      => $this->text( $data['phone'] ?? '' ),
			'billing_city'       => $this->text( $data['city'] ?? '' ),
			'billing_address_1'  => $this->text( $data['address'] ?? '' ),
			'billing_country'    => strtoupper( substr( $this->text( $data['country'] ?? 'ES' ), 0, 2 ) ),
			'billing_postcode'   => $this->text( $data['postcode'] ?? '' ),
			'billing_state'      => $this->text( $data['state'] ?? '' ),
			'billing_company'    => $this->text( $data['company'] ?? '' ),
		);
		foreach ( $billing as $key => $value ) {
			update_user_meta( $user_id, $key, $value );
		}

		$this->set_tax_id( $user_id, $this->text( $data['tax_id'] ?? '' ) );
		$this->sync_vitepos_custom_fields( $user_id );
		do_action( 'digitalizat360/customer_saved', $user_id, $this->get( $user_id ) );
		return true;
	}

	public function set_tax_id( int $user_id, string $tax_id ): void {
		$tax_id = trim( sanitize_text_field( $tax_id ) );
		update_user_meta( $user_id, self::TAX_META_KEY, $tax_id );
		// Compatibility mirror for older Documents builds. billing_nif is authoritative.
		update_user_meta( $user_id, '_billing_nif', $tax_id );
	}

	public function set_company( int $user_id, string $company ): void {
		update_user_meta( $user_id, 'billing_company', trim( sanitize_text_field( $company ) ) );
		$this->sync_vitepos_custom_fields( $user_id );
	}

	public function tax_id( int $user_id ): string {
		$canonical = trim( (string) get_user_meta( $user_id, self::TAX_META_KEY, true ) );
		if ( '' !== $canonical ) {
			return $canonical;
		}

		$custom = $this->vitepos_custom_fields( $user_id );
		if ( isset( $custom[ self::VITEPOS_TAX_FIELD ] ) && is_scalar( $custom[ self::VITEPOS_TAX_FIELD ] ) ) {
			$value = trim( (string) $custom[ self::VITEPOS_TAX_FIELD ] );
			if ( '' !== $value ) {
				return $value;
			}
		}

		foreach ( self::LEGACY_TAX_KEYS as $key ) {
			$value = trim( (string) get_user_meta( $user_id, $key, true ) );
			if ( '' !== $value ) {
				return $value;
			}
		}

		$legacy_vitepos = $this->vitepos_field_by_label( $user_id, '/(?:cif|nif|dni|vat|tax|fiscal)/i' );
		return '' !== $legacy_vitepos ? $legacy_vitepos : '';
	}

	public function company( int $user_id ): string {
		$company = trim( (string) get_user_meta( $user_id, 'billing_company', true ) );
		if ( '' !== $company ) {
			return $company;
		}
		$custom = $this->vitepos_custom_fields( $user_id );
		if ( isset( $custom[ self::VITEPOS_COMPANY_FIELD ] ) && is_scalar( $custom[ self::VITEPOS_COMPANY_FIELD ] ) ) {
			$value = trim( (string) $custom[ self::VITEPOS_COMPANY_FIELD ] );
			if ( '' !== $value ) {
				return $value;
			}
		}
		return $this->vitepos_field_by_label( $user_id, '/(?:empresa|raz[oó]n\s*social|company)/i' );
	}

	/** @return array<string,mixed> */
	public function vitepos_custom_fields( int $user_id ): array {
		$value = get_user_meta( $user_id, 'custom_field', true );
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		return is_array( $value ) ? $value : array();
	}

	public function sync_vitepos_custom_fields( int $user_id ): void {
		$custom = $this->vitepos_custom_fields( $user_id );
		$tax_field = (string) get_option( 'd360_vitepos_tax_field_id', self::VITEPOS_TAX_FIELD );
		$company_field = (string) get_option( 'd360_vitepos_company_field_id', self::VITEPOS_COMPANY_FIELD );
		$custom[ '' !== $tax_field ? $tax_field : self::VITEPOS_TAX_FIELD ] = $this->tax_id_without_custom_fallback( $user_id );
		$custom[ '' !== $company_field ? $company_field : self::VITEPOS_COMPANY_FIELD ] = (string) get_user_meta( $user_id, 'billing_company', true );
		update_user_meta( $user_id, 'custom_field', $custom );
	}

	/**
	 * Copies current customer data into the order. This snapshot is intentionally
	 * independent from future edits to the master profile.
	 */
	public function apply_to_order( WC_Order $order, int $user_id ): void {
		$profile = $this->get( $user_id );
		if ( null === $profile ) {
			throw new RuntimeException( esc_html__( 'The customer profile could not be loaded.', 'd360-pos-documents' ) );
		}

		$order->set_customer_id( $user_id );
		$order->set_billing_first_name( (string) $profile['first_name'] );
		$order->set_billing_last_name( (string) $profile['last_name'] );
		$order->set_billing_email( (string) $profile['email'] );
		$order->set_billing_phone( (string) $profile['phone'] );
		$order->set_billing_company( (string) $profile['company'] );
		$order->set_billing_address_1( (string) $profile['address'] );
		$order->set_billing_postcode( (string) $profile['postcode'] );
		$order->set_billing_city( (string) $profile['city'] );
		$order->set_billing_state( (string) $profile['state'] );
		$order->set_billing_country( (string) $profile['country'] );

		$tax_id = (string) $profile['tax_id'];
		foreach ( array( '_billing_nif', 'billing_nif', '_billing_vat', 'billing_vat', 'vat_number', 'billing_tax_id', 'billing_cif' ) as $key ) {
			$order->update_meta_data( $key, $tax_id );
		}
		$order->update_meta_data(
			'_d360_customer_profile_snapshot',
			array(
				'user_id'     => $user_id,
				'name'        => (string) $profile['name'],
				'company'     => (string) $profile['company'],
				'tax_id'      => $tax_id,
				'email'       => (string) $profile['email'],
				'phone'       => (string) $profile['phone'],
				'address'     => (string) $profile['address'],
				'postcode'    => (string) $profile['postcode'],
				'city'        => (string) $profile['city'],
				'state'       => (string) $profile['state'],
				'country'     => (string) $profile['country'],
				'captured_at' => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Small-business friendly search shared by the master page and historical invoices.
	 *
	 * @return list<array<string,mixed>>
	 */
	public function search( string $term = '', int $limit = 50 ): array {
		$raw_term = trim( $term );
		$term = strtolower( remove_accents( $raw_term ) );
		$limit = max( 1, $limit );

		// A VitePOS customer is a real WordPress user, but newly-created customers
		// may not yet exist in WooCommerce Analytics or have any orders. When a
		// search term is present, query the actual user/user-meta records directly
		// instead of relying on a fixed-size scan of the site's users.
		if ( '' !== $raw_term ) {
			// Search the authoritative WordPress users/usermeta tables first. VitePOS
			// stores customers there, so this path does not depend on WooCommerce
			// Analytics, WP_User_Query search filters, VitePOS hooks or customer orders.
			$users = $this->search_database_users( $raw_term, $limit );
			if ( empty( $users ) ) {
				$users = $this->search_vitepos_native_users( $raw_term, $limit );
			}
			if ( empty( $users ) ) {
				$users = $this->search_candidate_users( $raw_term, $limit );
			}
		} else {
			$users = get_users(
				array(
					'number'  => 5000,
					'orderby' => 'display_name',
					'order'   => 'ASC',
				)
			);
		}

		$results = array();
		foreach ( $users as $user ) {
			if ( is_numeric( $user ) ) {
				$user = get_user_by( 'id', (int) $user );
			}
			if ( ! $user instanceof WP_User ) {
				continue;
			}
			$profile = $this->get( (int) $user->ID );
			if ( null === $profile || ! $this->looks_like_customer( $profile ) ) {
				continue;
			}
			if ( '' !== $term && ! $this->profile_matches_term( $profile, $term ) ) {
				continue;
			}
			$results[] = $profile;
			if ( count( $results ) >= $limit ) {
				break;
			}
		}

		// Some VitePOS versions can save a new customer's visible name only in
		// first_name/last_name user meta while WordPress search indexes still lag
		// behind. If the indexed pass produced no final match, scan the authoritative
		// WordPress users and compare the canonical profile fields directly.
		if ( '' !== $term && empty( $results ) ) {
			$fallback_users = get_users(
				array(
					'number'  => 5000,
					'orderby' => 'ID',
					'order'   => 'DESC',
				)
			);
			foreach ( $fallback_users as $user ) {
				if ( ! $user instanceof WP_User ) {
					continue;
				}
				$profile = $this->get( (int) $user->ID );
				if ( null === $profile || ! $this->looks_like_customer( $profile ) || ! $this->profile_matches_term( $profile, $term ) ) {
					continue;
				}
				$results[] = $profile;
				if ( count( $results ) >= $limit ) {
					break;
				}
			}
		}
		return $results;
	}

	/**
	 * Finds VitePOS/WooCommerce customers directly in the canonical WordPress
	 * user tables. This deliberately bypasses WP_User_Query because third-party
	 * pre_get_users/get_meta_sql hooks can change its semantics in wp-admin AJAX.
	 *
	 * @return list<WP_User>
	 */
	private function search_database_users( string $term, int $limit ): array {
		global $wpdb;

		$term = trim( $term );
		if ( '' === $term || ! isset( $wpdb->users, $wpdb->usermeta ) ) {
			return array();
		}

		$like = '%' . $wpdb->esc_like( $term ) . '%';
		$meta_keys = array(
			'first_name',
			'last_name',
			'billing_first_name',
			'billing_last_name',
			'billing_email',
			'billing_phone',
			'billing_company',
			'billing_nif',
			'_billing_nif',
			'billing_cif',
			'billing_tax_id',
			'vat_number',
			'billing_address_1',
			'billing_city',
			'billing_postcode',
			'custom_field',
		);

		$limit_rows   = max( 50, min( 1000, $limit * 25 ) );
		$placeholders = implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) );
		$args         = array_merge( array( $wpdb->users, $wpdb->usermeta ), $meta_keys, array( $like, $like, $like, $like, $like, $limit_rows ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Live customer search at the till; every value goes through a placeholder ($placeholders is only a list of %s).
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT u.ID FROM %i u LEFT JOIN %i um ON um.user_id = u.ID AND um.meta_key IN ({$placeholders}) WHERE u.user_login LIKE %s OR u.user_nicename LIKE %s OR u.display_name LIKE %s OR u.user_email LIKE %s OR um.meta_value LIKE %s ORDER BY u.ID DESC LIMIT %d",
				...$args
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		if ( ! is_array( $ids ) ) {
			return array();
		}

		$users = array();
		foreach ( $ids as $id ) {
			$user = get_user_by( 'id', (int) $id );
			if ( $user instanceof WP_User ) {
				$users[] = $user;
			}
		}
		return $users;
	}

	/** @param array<string,mixed> $profile */
	private function profile_matches_term( array $profile, string $term ): bool {
		$haystack = strtolower(
			remove_accents(
				implode(
					' ',
					array(
						(string) $profile['first_name'],
						(string) $profile['last_name'],
						(string) $profile['name'],
						(string) $profile['username'],
						(string) $profile['email'],
						(string) $profile['phone'],
						(string) $profile['company'],
						(string) $profile['tax_id'],
						(string) $profile['address'],
						(string) $profile['postcode'],
						(string) $profile['city'],
					)
				)
			)
		);
		return false !== strpos( $haystack, $term );
	}

	/**
	 * Uses VitePOS' own customer search implementation when the plugin is active.
	 * This mirrors /vitepos/v1/customer/customer-list: customer/subscriber roles
	 * plus POS_Customer::set_search_param() with the global (*) search.
	 *
	 * @return list<WP_User>
	 */
	private function search_vitepos_native_users( string $term, int $limit ): array {
		$class = '\\VitePos\\Libs\\POS_Customer';
		if ( ! class_exists( $class ) || ! method_exists( $class, 'set_search_param' ) ) {
			return array();
		}

		$args = array(
			'role__in'    => array( 'customer', 'subscriber' ),
			'count_total' => false,
			'number'      => max( 20, min( 200, $limit * 5 ) ),
			'orderby'     => 'display_name',
			'order'       => 'ASC',
		);
		$src_props = array(
			array(
				'prop' => '*',
				'val'  => trim( $term ),
			),
		);

		try {
			$class::set_search_param( $src_props, $args );
			$query = new \WP_User_Query( wp_parse_args( $args ) );
			$users = $query->get_results();
			return array_values( array_filter( $users, static fn( $user ): bool => $user instanceof WP_User ) );
		} catch ( \Throwable $exception ) {
			do_action( 'digitalizat360/customer_vitepos_search_failed', $exception, $term );
			return array();
		}
	}

	/**
	 * Finds candidates in the authoritative WordPress user store. This includes
	 * subscribers created moments ago by VitePOS, even before their first order.
	 *
	 * @return list<WP_User>
	 */
	private function search_candidate_users( string $term, int $limit ): array {
		$candidate_ids = array();
		$query_limit = max( 100, min( 1000, $limit * 20 ) );

		$identity_users = get_users(
			array(
				'number'         => $query_limit,
				'orderby'        => 'display_name',
				'order'          => 'ASC',
				'search'         => '*' . $term . '*',
				'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
				'fields'         => 'ID',
			)
		);
		foreach ( $identity_users as $user_id ) {
			$candidate_ids[ (int) $user_id ] = true;
		}

		$meta_keys = array(
			'first_name', 'last_name', 'billing_first_name', 'billing_last_name',
			'billing_email', 'billing_phone', 'billing_company', 'billing_nif',
			'_billing_nif', 'billing_cif', 'billing_tax_id', 'vat_number',
			'billing_address_1', 'billing_city', 'billing_postcode', 'custom_field',
		);
		$meta_query = array( 'relation' => 'OR' );
		foreach ( $meta_keys as $meta_key ) {
			$meta_query[] = array(
				'key'     => $meta_key,
				'value'   => $term,
				'compare' => 'LIKE',
			);
		}
		$meta_users = get_users(
			array(
				'number'     => $query_limit,
				'orderby'    => 'display_name',
				'order'      => 'ASC',
				'fields'     => 'ID',
				'meta_query' => $meta_query,
			)
		);
		foreach ( $meta_users as $user_id ) {
			$candidate_ids[ (int) $user_id ] = true;
		}

		// Final compatibility fallback for unusual VitePOS/custom-field storage.
		// It is intentionally only used when indexed WordPress searches found no
		// candidates, so normal searches remain efficient.
		if ( empty( $candidate_ids ) ) {
			$fallback = get_users(
				array(
					'number'  => 5000,
					'orderby' => 'display_name',
					'order'   => 'ASC',
				)
			);
			return array_values( array_filter( $fallback, static fn( $user ): bool => $user instanceof WP_User ) );
		}

		$users = array();
		foreach ( array_keys( $candidate_ids ) as $user_id ) {
			$user = get_user_by( 'id', (int) $user_id );
			if ( $user instanceof WP_User ) {
				$users[] = $user;
			}
		}
		usort(
			$users,
			static fn( WP_User $a, WP_User $b ): int => strcasecmp( (string) $a->display_name, (string) $b->display_name )
		);
		return $users;
	}

	/** @param array<string,mixed> $profile */
	private function looks_like_customer( array $profile ): bool {
		$roles = array_map( 'strval', (array) ( $profile['roles'] ?? array() ) );
		if ( array_intersect( array( 'subscriber', 'customer' ), $roles ) ) {
			return true;
		}

		$user_id = absint( $profile['id'] ?? 0 );
		if ( $user_id > 0 ) {
			foreach ( array( 'added_by', '_vtpos_outlet_id', 'outlet_id' ) as $marker ) {
				$marker_value = get_user_meta( $user_id, $marker, true );
				if ( is_array( $marker_value ) ? ! empty( $marker_value ) : '' !== trim( (string) $marker_value ) ) {
					return true;
				}
			}
		}

		foreach ( array( 'phone', 'company', 'tax_id', 'address' ) as $key ) {
			if ( '' !== trim( (string) ( $profile[ $key ] ?? '' ) ) ) {
				return true;
			}
		}
		return false;
	}

	private function tax_id_without_custom_fallback( int $user_id ): string {
		$canonical = trim( (string) get_user_meta( $user_id, self::TAX_META_KEY, true ) );
		if ( '' !== $canonical ) {
			return $canonical;
		}
		foreach ( self::LEGACY_TAX_KEYS as $key ) {
			if ( self::VITEPOS_TAX_FIELD === $key || self::TAX_META_KEY === $key ) {
				continue;
			}
			$value = trim( (string) get_user_meta( $user_id, $key, true ) );
			if ( '' !== $value ) {
				return $value;
			}
		}
		return '';
	}

	private function vitepos_field_by_label( int $user_id, string $pattern ): string {
		$custom = $this->vitepos_custom_fields( $user_id );
		foreach ( $custom as $key => $raw ) {
			if ( preg_match( $pattern, (string) $key ) && is_scalar( $raw ) ) {
				$value = trim( (string) $raw );
				if ( '' !== $value ) {
					return $value;
				}
			}
		}

		$class = '\\Vitepos\\Models\\Database\\Mapbd_Pos_Custom_Field';
		if ( ! class_exists( $class ) ) {
			return '';
		}
		try {
			$model = new $class();
			if ( method_exists( $model, 'status' ) ) {
				$model->status( 'A' );
			}
			$fields = method_exists( $model, 'select_all_grid_data' ) ? $model->select_all_grid_data( '', 'fld_order', 'ASC' ) : array();
			foreach ( is_array( $fields ) ? $fields : array() as $field ) {
				$id = is_object( $field ) ? (string) ( $field->id ?? '' ) : ( is_array( $field ) ? (string) ( $field['id'] ?? '' ) : '' );
				$label = is_object( $field ) ? (string) ( $field->label ?? '' ) : ( is_array( $field ) ? (string) ( $field['label'] ?? '' ) : '' );
				$where = is_object( $field ) ? (string) ( $field->show_where ?? '' ) : ( is_array( $field ) ? (string) ( $field['show_where'] ?? '' ) : '' );
				if ( '' === $id || 'C' !== strtoupper( $where ) || ! preg_match( $pattern, $label ) || ! isset( $custom[ $id ] ) || ! is_scalar( $custom[ $id ] ) ) {
					continue;
				}
				$value = trim( (string) $custom[ $id ] );
				if ( '' !== $value ) {
					return $value;
				}
			}
		} catch ( \Throwable $exception ) {
			do_action( 'digitalizat360/customer_vitepos_legacy_field_read_failed', $exception );
		}
		return '';
	}

	private function generate_username( string $email, string $first_name, string $last_name ): string {
		$base = '' !== $email ? strstr( $email, '@', true ) : trim( $first_name . '.' . $last_name, '.' );
		$base = sanitize_user( (string) $base, true );
		if ( '' === $base ) {
			$base = 'cliente';
		}
		$candidate = $base;
		$i = 2;
		while ( username_exists( $candidate ) ) {
			$candidate = $base . $i;
			++$i;
		}
		return $candidate;
	}

	private function text( $value ): string {
		return sanitize_text_field( wp_unslash( (string) $value ) );
	}
}
