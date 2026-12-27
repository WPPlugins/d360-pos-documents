<?php
/**
 * Immutable VERI*FACTU record repository using WordPress APIs only.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use RuntimeException;

/**
 * Stores immutable fiscal payloads in a private custom post type.
 * Submission state is kept separately in post meta.
 */
final class VerifactuRecordRepository {

	public const POST_TYPE = 'd360_vf_record';
	public const META_ORDER_ID = '_d360_vf_order_id';
	public const META_OPERATION = '_d360_vf_operation';
	public const META_STATUS = '_d360_vf_status';
	public const META_HASH = '_d360_vf_hash';
	public const META_INVOICE_NUMBER = '_d360_vf_invoice_number';
	public const META_INVOICE_DATE = '_d360_vf_invoice_date';
	public const META_ENVIRONMENT = '_d360_vf_environment';
	public const META_ATTEMPTS = '_d360_vf_attempts';
	public const META_LAST_ERROR = '_d360_vf_last_error';
	public const META_CSV = '_d360_vf_csv';
	public const META_AEAT_STATUS = '_d360_vf_aeat_status';
	public const META_WAIT_SECONDS = '_d360_vf_wait_seconds';
	public const META_LAST_SUBMITTED_AT = '_d360_vf_last_submitted_at';
	public const META_PARENT_RECORD = '_d360_vf_parent_record';
	public const META_DUPLICATE_STATUS = '_d360_vf_duplicate_status';

	public function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels' => array( 'name' => 'Registros VERI*FACTU' ),
				'public' => false,
				'show_ui' => false,
				'show_in_rest' => false,
				'supports' => array( 'title', 'editor' ),
				'capability_type' => 'post',
				'map_meta_cap' => true,
			)
		);
	}

	/**
	 * @param array<string,mixed> $payload Immutable fiscal payload.
	 */
	public function create( array $payload, string $status = 'pending', int $parent_record_id = 0 ): int {
		$json = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) ) {
			throw new RuntimeException( 'No se ha podido serializar el registro fiscal.' );
		}
		$title = strtoupper( (string) ( $payload['operation'] ?? 'record' ) ) . ' ' . (string) ( $payload['invoice_number'] ?? '' );
		$post_id = wp_insert_post(
			array(
				'post_type' => self::POST_TYPE,
				'post_status' => 'private',
				'post_title' => $title,
				'post_content' => $json,
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			throw new RuntimeException( esc_html( $post_id->get_error_message() ) );
		}
		$post_id = (int) $post_id;
		update_post_meta( $post_id, self::META_ORDER_ID, (int) ( $payload['order_id'] ?? 0 ) );
		update_post_meta( $post_id, self::META_OPERATION, (string) ( $payload['operation'] ?? '' ) );
		update_post_meta( $post_id, self::META_STATUS, $status );
		update_post_meta( $post_id, self::META_HASH, (string) ( $payload['hash'] ?? '' ) );
		update_post_meta( $post_id, self::META_INVOICE_NUMBER, (string) ( $payload['invoice_number'] ?? '' ) );
		update_post_meta( $post_id, self::META_INVOICE_DATE, (string) ( $payload['invoice_date'] ?? '' ) );
		update_post_meta( $post_id, self::META_ENVIRONMENT, (string) ( $payload['environment'] ?? '' ) );
		update_post_meta( $post_id, self::META_ATTEMPTS, 0 );
		if ( $parent_record_id > 0 ) {
			update_post_meta( $post_id, self::META_PARENT_RECORD, $parent_record_id );
		}
		return $post_id;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function payload( int $record_id ): ?array {
		$post = get_post( $record_id );
		if ( ! is_object( $post ) || self::POST_TYPE !== (string) $post->post_type ) {
			return null;
		}
		$data = json_decode( (string) $post->post_content, true );
		return is_array( $data ) ? $data : null;
	}

	public function create_attention( int $order_id, string $message, string $environment ): int {
		$existing = get_posts(
			array(
				'post_type' => self::POST_TYPE,
				'post_status' => 'private',
				'posts_per_page' => 1,
				'fields' => 'ids',
				'orderby' => 'ID',
				'order' => 'DESC',
				'meta_query' => array(
					'relation' => 'AND',
					array( 'key' => self::META_ORDER_ID, 'value' => $order_id, 'compare' => '=' ),
					array( 'key' => self::META_OPERATION, 'value' => 'attention', 'compare' => '=' ),
				),
			)
		);
		if ( ! empty( $existing ) ) {
			update_post_meta( (int) $existing[0], self::META_LAST_ERROR, sanitize_text_field( $message ) );
			return (int) $existing[0];
		}
		$record_id = $this->create(
			array(
				'operation' => 'attention',
				'order_id' => $order_id,
				'environment' => $environment,
				'message' => sanitize_text_field( $message ),
			),
			'needs_attention'
		);
		update_post_meta( $record_id, self::META_LAST_ERROR, sanitize_text_field( $message ) );
		return $record_id;
	}

	public function find_anulacion_by_parent( int $parent_record_id ): int {
		$posts = get_posts(
			array(
				'post_type' => self::POST_TYPE,
				'post_status' => 'private',
				'posts_per_page' => 1,
				'fields' => 'ids',
				'orderby' => 'ID',
				'order' => 'ASC',
				'meta_query' => array(
					'relation' => 'AND',
					array( 'key' => self::META_OPERATION, 'value' => 'anulacion', 'compare' => '=' ),
					array( 'key' => self::META_PARENT_RECORD, 'value' => $parent_record_id, 'compare' => '=' ),
				),
			)
		);
		return ! empty( $posts ) ? (int) $posts[0] : 0;
	}

	/** Latest alta of the order (a correction after a rejection supersedes the rejected one). */
	public function find_alta_by_order( int $order_id ): int {
		$posts = get_posts(
			array(
				'post_type' => self::POST_TYPE,
				'post_status' => 'private',
				'posts_per_page' => 1,
				'fields' => 'ids',
				'orderby' => 'ID',
				'order' => 'DESC',
				'meta_query' => array(
					'relation' => 'AND',
					array( 'key' => self::META_ORDER_ID, 'value' => $order_id, 'compare' => '=' ),
					array( 'key' => self::META_OPERATION, 'value' => 'alta', 'compare' => '=' ),
				),
			)
		);
		return ! empty( $posts ) ? (int) $posts[0] : 0;
	}

	/**
	 * Records waiting to be sent in this environment, oldest first (chain order).
	 *
	 * @return list<int>
	 */
	public function pending_ids( string $environment, int $limit = 1000 ): array {
		$posts = get_posts(
			array(
				'post_type' => self::POST_TYPE,
				'post_status' => 'private',
				'posts_per_page' => max( 1, min( 1000, $limit ) ),
				'fields' => 'ids',
				'orderby' => 'ID',
				'order' => 'ASC',
				'meta_query' => array(
					'relation' => 'AND',
					array( 'key' => self::META_STATUS, 'value' => array( 'pending', 'transport_error' ), 'compare' => 'IN' ),
					array( 'key' => self::META_ENVIRONMENT, 'value' => $environment, 'compare' => '=' ),
					array( 'key' => self::META_OPERATION, 'value' => array( 'alta', 'anulacion' ), 'compare' => 'IN' ),
				),
			)
		);
		return array_map( 'intval', $posts );
	}

	/** Correction record generated for a rejected alta, or 0. */
	public function find_correction_of( int $rejected_record_id ): int {
		$posts = get_posts(
			array(
				'post_type' => self::POST_TYPE,
				'post_status' => 'private',
				'posts_per_page' => 1,
				'fields' => 'ids',
				'meta_query' => array(
					'relation' => 'AND',
					array( 'key' => self::META_OPERATION, 'value' => 'alta', 'compare' => '=' ),
					array( 'key' => self::META_PARENT_RECORD, 'value' => $rejected_record_id, 'compare' => '=' ),
				),
			)
		);
		return ! empty( $posts ) ? (int) $posts[0] : 0;
	}

	/**
	 * @return list<int>
	 */
	public function recent( int $limit = 25 ): array {
		$ids = get_posts(
			array(
				'post_type' => self::POST_TYPE,
				'post_status' => 'private',
				'posts_per_page' => max( 1, min( 100, $limit ) ),
				'fields' => 'ids',
				'orderby' => 'ID',
				'order' => 'DESC',
			)
		);
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * @return array<string,mixed>
	 */
	public function state( int $record_id ): array {
		return array(
			'id' => $record_id,
			'order_id' => (int) get_post_meta( $record_id, self::META_ORDER_ID, true ),
			'operation' => (string) get_post_meta( $record_id, self::META_OPERATION, true ),
			'submission_status' => (string) get_post_meta( $record_id, self::META_STATUS, true ),
			'hash' => (string) get_post_meta( $record_id, self::META_HASH, true ),
			'invoice_number' => (string) get_post_meta( $record_id, self::META_INVOICE_NUMBER, true ),
			'invoice_date' => (string) get_post_meta( $record_id, self::META_INVOICE_DATE, true ),
			'environment' => (string) get_post_meta( $record_id, self::META_ENVIRONMENT, true ),
			'attempts' => (int) get_post_meta( $record_id, self::META_ATTEMPTS, true ),
			'last_error' => (string) get_post_meta( $record_id, self::META_LAST_ERROR, true ),
			'csv' => (string) get_post_meta( $record_id, self::META_CSV, true ),
			'aeat_status' => (string) get_post_meta( $record_id, self::META_AEAT_STATUS, true ),
			'wait_seconds' => (int) get_post_meta( $record_id, self::META_WAIT_SECONDS, true ),
			'last_submitted_at' => (string) get_post_meta( $record_id, self::META_LAST_SUBMITTED_AT, true ),
			'parent_record_id' => (int) get_post_meta( $record_id, self::META_PARENT_RECORD, true ),
			'duplicate_status' => (string) get_post_meta( $record_id, self::META_DUPLICATE_STATUS, true ),
		);
	}

	/**
	 * @param array<string,mixed> $result Parsed AEAT or transport result.
	 */
	public function mark_submission( int $record_id, string $status, array $result = array() ): void {
		$attempts = (int) get_post_meta( $record_id, self::META_ATTEMPTS, true );
		update_post_meta( $record_id, self::META_ATTEMPTS, $attempts + 1 );
		update_post_meta( $record_id, self::META_STATUS, $status );
		update_post_meta( $record_id, self::META_LAST_SUBMITTED_AT, gmdate( 'c' ) );
		update_post_meta( $record_id, self::META_LAST_ERROR, sanitize_text_field( (string) ( $result['error'] ?? '' ) ) );
		update_post_meta( $record_id, self::META_CSV, sanitize_text_field( (string) ( $result['csv'] ?? '' ) ) );
		update_post_meta( $record_id, self::META_AEAT_STATUS, sanitize_text_field( (string) ( $result['effective_record_status'] ?? $result['record_status'] ?? $result['send_status'] ?? '' ) ) );
		update_post_meta( $record_id, self::META_DUPLICATE_STATUS, sanitize_text_field( (string) ( $result['duplicate_status'] ?? '' ) ) );
		update_post_meta( $record_id, self::META_WAIT_SECONDS, max( 0, (int) ( $result['wait_seconds'] ?? 0 ) ) );
	}

	public function mark_needs_attention( int $record_id, string $message ): void {
		update_post_meta( $record_id, self::META_STATUS, 'needs_attention' );
		update_post_meta( $record_id, self::META_LAST_ERROR, sanitize_text_field( $message ) );
	}
}

