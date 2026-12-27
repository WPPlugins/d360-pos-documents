<?php
/**
 * Document Center order query.
 *
 * @package Digitalizat360\POSToolkit\Admin
 */

namespace Digitalizat360\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Platform\Documents\DocumentRequest;
use Digitalizat360\Platform\Documents\DocumentService;
use Digitalizat360\Sources\WooCommerce\WooCommerceOrderSource;
use WC_Order;
use WP_Error;

/**
 * Queries WooCommerce through its public order API and prepares Document Center rows.
 */
final class DocumentCenterQuery {

	private const DEFAULT_PER_PAGE = 20;

	private const MAX_PER_PAGE = 50;

	private WooCommerceOrderSource $order_source;

	private DocumentService $document_service;

	public function __construct(
		WooCommerceOrderSource $order_source,
		DocumentService $document_service
	) {
		$this->order_source = $order_source;
		$this->document_service = $document_service;
	}

	/**
	 * @param array<string,mixed> $filters Query filters.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public function query( array $filters ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return new WP_Error(
				'd360_woocommerce_orders_unavailable',
				__( 'WooCommerce is not available to query orders.', 'd360-pos-documents' ),
				array( 'status' => 424 )
			);
		}

		$page = max( 1, absint( $filters['page'] ?? 1 ) );
		$per_page = absint( $filters['per_page'] ?? self::DEFAULT_PER_PAGE );
		$per_page = min( self::MAX_PER_PAGE, max( 1, $per_page ) );
		$order = 'ASC' === strtoupper( (string) ( $filters['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC';
		$orderby = $this->normalize_orderby( (string) ( $filters['orderby'] ?? 'date' ) );
		$status = $this->normalize_status( (string) ( $filters['status'] ?? '' ) );
		$search = sanitize_text_field( (string) ( $filters['search'] ?? '' ) );
		$date_from = $this->normalize_date( (string) ( $filters['date_from'] ?? '' ) );
		$date_to = $this->normalize_date( (string) ( $filters['date_to'] ?? '' ) );

		$args = array(
			'paginate' => true,
			'limit' => $per_page,
			'page' => $page,
			'orderby' => $orderby,
			'order' => $order,
			'return' => 'objects',
			'type' => 'shop_order',
		);

		if ( '' !== $status ) {
			$args['status'] = $status;
		}

		if ( '' !== $search ) {
			$args['search'] = '*' . $search . '*';
		}

		$date_query = $this->build_date_query( $date_from, $date_to );
		if ( '' !== $date_query ) {
			$args['date_created'] = $date_query;
		}

		$result = wc_get_orders( $args );

		if ( ! is_object( $result ) || ! isset( $result->orders ) ) {
			return new WP_Error(
				'd360_document_center_query_failed',
				__( 'The Document Center could not be queried.', 'd360-pos-documents' ),
				array( 'status' => 500 )
			);
		}

		$rows = array();
		foreach ( (array) $result->orders as $order_object ) {
			if ( $order_object instanceof WC_Order ) {
				$rows[] = $this->present_order( $order_object );
			}
		}

		return array(
			'items' => $rows,
			'pagination' => array(
				'page' => $page,
				'per_page' => $per_page,
				'total' => isset( $result->total ) ? absint( $result->total ) : count( $rows ),
				'total_pages' => isset( $result->max_num_pages ) ? absint( $result->max_num_pages ) : 1,
			),
			'summary' => $this->build_summary( $rows ),
			'filters' => array(
				'search' => $search,
				'status' => $status,
				'date_from' => $date_from,
				'date_to' => $date_to,
				'orderby' => strtolower( $orderby ),
				'order' => strtolower( $order ),
			),
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function present_order( WC_Order $order ): array {
		$order_id = $order->get_id();
		$request = new DocumentRequest(
			WooCommerceOrderSource::CONTEXT_TYPE,
			$order_id,
			'invoice',
			'pdf'
		);
		$document_available = $this->document_service->is_available( $request );
		$email = $this->order_source->get_customer_email( $order );
		$date_created = $order->get_date_created();
		$date_iso = is_object( $date_created ) && is_callable( array( $date_created, 'date' ) )
			? $date_created->date( 'c' )
			: '';
		$date_display = is_object( $date_created ) && is_callable( array( $date_created, 'date_i18n' ) )
			? $date_created->date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) )
			: '';
		$status = sanitize_key( (string) $order->get_status() );
		$status_label = function_exists( 'wc_get_order_status_name' )
			? (string) wc_get_order_status_name( $status )
			: ucfirst( str_replace( '-', ' ', $status ) );
		$total = is_callable( array( $order, 'get_formatted_order_total' ) )
			? html_entity_decode( wp_strip_all_tags( (string) $order->get_formatted_order_total() ), ENT_QUOTES | ENT_HTML5, 'UTF-8' )
			: (string) $order->get_total();
		$total = str_replace( "\xc2\xa0", ' ', $total );
		$edit_url = is_callable( array( $order, 'get_edit_order_url' ) )
			? (string) $order->get_edit_order_url()
			: admin_url( 'post.php?post=' . $order_id . '&action=edit' );

		return array(
			'id' => $order_id,
			'number' => $this->order_source->get_order_number( $order ),
			'date' => array(
				'iso' => $date_iso,
				'display' => $date_display,
			),
			'customer' => array(
				'name' => $this->order_source->get_customer_name( $order ),
				'email' => $email,
				'has_email' => '' !== $email,
			),
			'total' => $total,
			'order_status' => array(
				'id' => $status,
				'label' => $status_label,
			),
			'document_status' => array(
				'id' => $document_available ? 'available' : 'unavailable',
				'label' => $document_available
					? __( 'PDF available', 'd360-pos-documents' )
					: __( 'PDF not available', 'd360-pos-documents' ),
			),
			'actions' => array(
				'preview_url' => $document_available ? DocumentFileController::build_url( $order_id, 'preview' ) : '',
				'download_url' => $document_available ? DocumentFileController::build_url( $order_id, 'download' ) : '',
				'print_url' => $document_available ? DocumentFileController::build_url( $order_id, 'print' ) : '',
				'edit_order_url' => esc_url_raw( $edit_url ),
				'email_available' => $document_available,
			),
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Rows.
	 *
	 * @return array<string,int>
	 */
	private function build_summary( array $rows ): array {
		$documents = 0;
		$emails = 0;

		foreach ( $rows as $row ) {
			if ( 'available' === ( $row['document_status']['id'] ?? '' ) ) {
				++$documents;
			}
			if ( ! empty( $row['customer']['has_email'] ) ) {
				++$emails;
			}
		}

		return array(
			'visible_orders' => count( $rows ),
			'available_documents' => $documents,
			'orders_with_email' => $emails,
		);
	}

	private function normalize_orderby( string $orderby ): string {
		$allowed = array(
			'date' => 'date',
			'id' => 'ID',
			'order' => 'ID',
			'total' => 'total',
		);

		$orderby = sanitize_key( $orderby );
		return $allowed[ $orderby ] ?? 'date';
	}

	private function normalize_status( string $status ): string {
		$status = sanitize_key( $status );
		$status = preg_replace( '/^wc-/', '', $status ) ?: '';

		if ( '' === $status || ! function_exists( 'wc_get_order_statuses' ) ) {
			return '';
		}

		$allowed = array_map(
			static fn( string $key ): string => preg_replace( '/^wc-/', '', $key ) ?: '',
			array_keys( wc_get_order_statuses() )
		);

		return in_array( $status, $allowed, true ) ? $status : '';
	}

	private function normalize_date( string $date ): string {
		$date = sanitize_text_field( $date );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return '';
		}

		$parts = array_map( 'intval', explode( '-', $date ) );
		return checkdate( $parts[1], $parts[2], $parts[0] ) ? $date : '';
	}

	private function build_date_query( string $date_from, string $date_to ): string {
		if ( '' !== $date_from && '' !== $date_to ) {
			return $date_from . ' 00:00:00...' . $date_to . ' 23:59:59';
		}

		if ( '' !== $date_from ) {
			return '>=' . $date_from . ' 00:00:00';
		}

		if ( '' !== $date_to ) {
			return '<=' . $date_to . ' 23:59:59';
		}

		return '';
	}
}
