<?php
/**
 * Operational VERI*FACTU orchestration service.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;
use WC_Order;
use WP_Error;

/**
 * Generates immutable records, chains them, submits them and schedules retries.
 */
final class VerifactuService {

	private const MAX_AUTOMATIC_ATTEMPTS = 24;

	public function __construct(
		private VerifactuSettings $settings,
		private VerifactuCertificateStore $certificate_store,
		private VerifactuRecordRepository $repository,
		private VerifactuChainStore $chain_store,
		private VerifactuFlowControl $flow_control,
		private VerifactuInvoiceIdentityResolver $identity_resolver,
		private VerifactuOrderMapper $order_mapper,
		private VerifactuHashGenerator $hash_generator,
		private VerifactuQrUrl $qr_url,
		private VerifactuXmlBuilder $xml_builder,
		private VerifactuTransportInterface $transport
	) {}

	/**
	 * Automatic order hook. Never throws into the WooCommerce sale flow.
	 */
	public function maybe_process_order( int $order_id ): void {
		try {
			$this->process_order( $order_id );
		} catch ( Throwable $throwable ) {
			do_action( 'digitalizat360/verifactu/internal_error', $throwable, $order_id );
		}
	}

	/**
	 * @return array<string,mixed>|WP_Error
	 */
	public function process_order( int $order_id, bool $submit_immediately = false ) {
		if ( ! $this->settings->is_enabled() ) {
			return new WP_Error( 'd360_vf_disabled', __( 'VERI*FACTU is not enabled.', 'd360-pos-documents' ) );
		}
		$readiness = $this->settings->readiness( $this->certificate_store );
		if ( empty( $readiness['ready'] ) ) {
			$message = implode( ' ', (array) $readiness['errors'] );
			$this->repository->create_attention( $order_id, $message, $this->settings->get_environment() );
			return new WP_Error( 'd360_vf_not_ready', $message );
		}
		if ( $this->repository->find_alta_by_order( $order_id ) > 0 ) {
			return $this->order_data( $order_id );
		}
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( ! $order instanceof WC_Order ) {
			return new WP_Error( 'd360_vf_order_not_found', __( 'The order was not found.', 'd360-pos-documents' ) );
		}

		$type_result = $this->resolve_invoice_type( $order );
		if ( is_wp_error( $type_result ) ) {
			$this->repository->create_attention( $order_id, $type_result->get_error_message(), $this->settings->get_environment() );
			return $type_result;
		}
		$invoice_type = (string) $type_result;
		$generated_at = $this->now();
		$identity = null;
		if ( 'F1' === $invoice_type ) {
			$identity = $this->identity_resolver->ordinary( $order );
			if ( is_wp_error( $identity ) ) {
				$this->repository->create_attention( $order_id, $identity->get_error_message(), $this->settings->get_environment() );
				return $identity;
			}
		}

		$token = '';
		try {
			$token = $this->chain_store->acquire();
			if ( $this->repository->find_alta_by_order( $order_id ) > 0 ) {
				return $this->order_data( $order_id );
			}
			$settings = $this->settings->all();
			if ( 'F2' === $invoice_type ) {
				$year = (int) substr( $generated_at, 0, 4 );
				$identity = array(
					'number' => $this->chain_store->next_simplified_number( (string) $settings['simplified_prefix'], $year ),
					'date' => $this->date_from_iso( $generated_at ),
				);
			}
			$record = $this->order_mapper->map( $order, $invoice_type, $identity, $generated_at );
			if ( is_wp_error( $record ) ) {
				$this->repository->create_attention( $order_id, $record->get_error_message(), $this->settings->get_environment() );
				return $record;
			}
			$previous = $this->chain_store->previous( (string) $record['environment'], (string) $record['issuer_nif'] );
			$record['previous'] = $previous;
			$record['previous_hash'] = (string) ( $previous['hash'] ?? '' );
			$record['hash'] = $this->hash_generator->alta( array_map( static fn ( $v ): string => is_scalar( $v ) ? (string) $v : '', $record ) );
			$record['qr_url'] = $this->qr_url->build( array_map( static fn ( $v ): string => is_scalar( $v ) ? (string) $v : '', $record ) );
			$record_id = $this->repository->create( $record );
			$this->chain_store->advance( $record );
		} catch ( RuntimeException $exception ) {
			return new WP_Error( 'd360_vf_generation_failed', $exception->getMessage() );
		} finally {
			if ( '' !== $token ) {
				$this->chain_store->release( $token );
			}
		}

		if ( $submit_immediately ) {
			$this->submit_record( $record_id );
		} else {
			$this->enqueue_submission( $record_id );
		}
		return $this->repository->state( $record_id );
	}

	/**
	 * @return array<string,mixed>|WP_Error
	 */
	public function submit_record( int $record_id ) {
		$payload = $this->repository->payload( $record_id );
		if ( null === $payload || ! in_array( (string) ( $payload['operation'] ?? '' ), array( 'alta', 'anulacion' ), true ) ) {
			return new WP_Error( 'd360_vf_record_not_found', __( 'Fiscal record not found.', 'd360-pos-documents' ) );
		}
		$before_submit = $this->repository->state( $record_id );
		if ( in_array( (string) ( $before_submit['submission_status'] ?? '' ), array( 'accepted', 'accepted_with_errors', 'rejected' ), true ) ) {
			return $before_submit;
		}
		$environment = (string) ( $payload['environment'] ?? '' );
		if ( $environment !== $this->settings->get_environment() ) {
			$message = __( 'The record belongs to an AEAT environment different from the one currently configured. Switch to the original environment before retrying.', 'd360-pos-documents' );
			$this->repository->mark_needs_attention( $record_id, $message );
			return new WP_Error( 'd360_vf_environment_mismatch', $message );
		}
		$issuer_nif = (string) ( $payload['issuer_nif'] ?? '' );
		$wait = $this->flow_control->seconds_until_allowed( $environment, $issuer_nif );
		if ( $wait > 0 ) {
			$this->schedule_submission( $record_id, $wait + 1 );
			return $before_submit;
		}
		$send_token = $this->flow_control->acquire( $environment, $issuer_nif );
		if ( '' === $send_token ) {
			$this->schedule_submission( $record_id, 5 );
			return $before_submit;
		}

		// Everything waiting goes in one submission (oldest first), so a busy till never
		// queues records beyond the AEAT time margin. After a SOAP fault, one record at a time.
		$single = (bool) get_option( 'd360_vf_single_next', false );
		if ( $single ) {
			$oldest = $this->repository->pending_ids( $environment, 1 );
			$ids = ! empty( $oldest ) ? array( (int) $oldest[0] ) : array( $record_id );
		} else {
			$ids = $this->repository->pending_ids( $environment, 1000 );
			if ( ! in_array( $record_id, $ids, true ) ) {
				$ids[] = $record_id;
			}
		}
		sort( $ids );
		$records = array();
		$incidence = false;
		foreach ( $ids as $id ) {
			$item = $id === $record_id ? $payload : $this->repository->payload( $id );
			if ( null === $item || (string) ( $item['issuer_nif'] ?? '' ) !== $issuer_nif ) {
				continue;
			}
			$state = $id === $record_id ? $before_submit : $this->repository->state( $id );
			if ( 'transport_error' === (string) ( $state['submission_status'] ?? '' ) && (int) ( $state['attempts'] ?? 0 ) > 0 ) {
				$incidence = true;
			}
			$records[ $id ] = $item;
		}
		try {
			$xml = $this->xml_builder->envelope_batch( array_values( $records ), $incidence );
		} catch ( Throwable $throwable ) {
			$this->flow_control->release( $environment, $issuer_nif, $send_token );
			$this->repository->mark_submission( $record_id, 'rejected', array( 'error' => $throwable->getMessage() ) );
			return new WP_Error( 'd360_vf_xml_failed', $throwable->getMessage() );
		}

		try {
			$result = $this->transport->submit( $xml );
		} finally {
			$this->flow_control->release( $environment, $issuer_nif, $send_token );
		}
		if ( is_wp_error( $result ) ) {
			foreach ( array_keys( $records ) as $id ) {
				$this->repository->mark_submission( $id, 'transport_error', array( 'error' => $result->get_error_message() ) );
			}
			$state = $this->repository->state( $record_id );
			if ( (int) ( $state['attempts'] ?? 0 ) < self::MAX_AUTOMATIC_ATTEMPTS ) {
				$this->schedule_retry( $record_id );
			} else {
				$this->repository->mark_needs_attention( $record_id, __( 'The automatic retry limit has been reached. Check the connection and retry manually.', 'd360-pos-documents' ) );
			}
			return $result;
		}

		$this->flow_control->register_response( $environment, $issuer_nif, (int) ( $result['wait_seconds'] ?? 0 ) );
		$is_fault = 'SOAPFault' === (string) ( $result['send_status'] ?? '' );
		if ( $is_fault && count( $records ) > 1 ) {
			// The whole submission was refused: retry one by one to find the faulty record.
			update_option( 'd360_vf_single_next', true, false );
			$this->schedule_submission( $record_id, max( 1, (int) ( $result['wait_seconds'] ?? 0 ) ) + 1 );
			return $before_submit;
		}
		if ( $single ) {
			delete_option( 'd360_vf_single_next' );
		}
		$parsed = ( new VerifactuResponseParser() )->parse_lines( (string) ( $result['raw'] ?? '' ) );
		unset( $result['raw'] );
		foreach ( $records as $id => $item ) {
			$key = (string) $item['operation'] . '|' . (string) $item['invoice_number'] . '|' . (string) $item['invoice_date'];
			$line = 1 === count( $records ) ? $result : ( $parsed['lines'][ $key ] ?? null );
			if ( null === $line ) {
				$this->repository->mark_submission( $id, 'transport_error', array( 'error' => 'La AEAT no ha devuelto el resultado de este registro.' ) );
				continue;
			}
			$effective_status = (string) ( $line['effective_record_status'] ?? $line['record_status'] ?? '' );
			$status = ! empty( $line['ok'] )
				? ( in_array( $effective_status, array( 'AceptadoConErrores', 'AceptadaConErrores' ), true ) ? 'accepted_with_errors' : 'accepted' )
				: 'rejected';
			$this->repository->mark_submission( $id, $status, $line );
		}
		$left = $this->repository->pending_ids( $environment, 1 );
		if ( ! empty( $left ) ) {
			$this->schedule_submission( (int) $left[0], max( 1, (int) ( $result['wait_seconds'] ?? 0 ) ) + 1 );
		}
		return $this->repository->state( $record_id );
	}


	public function retry_record( int $record_id ): void {
		$state = $this->repository->state( $record_id );
		if ( 'transport_error' !== (string) ( $state['submission_status'] ?? '' ) && 'pending' !== (string) ( $state['submission_status'] ?? '' ) ) {
			return;
		}
		$this->submit_record( $record_id );
	}

	/**
	 * Re-sends an alta that the AEAT rejected (so it does not exist there) after the user fixed
	 * the data: a new chained record with the same invoice key, Subsanacion=S and RechazoPrevio=X.
	 * The rejected record stays untouched.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public function resubmit_rejected( int $record_id ) {
		$original = $this->repository->payload( $record_id );
		$state = $this->repository->state( $record_id );
		if ( null === $original || 'alta' !== (string) ( $original['operation'] ?? '' ) || 'rejected' !== (string) ( $state['submission_status'] ?? '' ) ) {
			return new WP_Error( 'd360_vf_not_rejected', __( 'Only an entry rejected by the AEAT can be corrected and resent.', 'd360-pos-documents' ) );
		}
		$existing = $this->repository->find_correction_of( $record_id );
		if ( $existing > 0 ) {
			return $this->repository->state( $existing );
		}
		if ( (string) ( $original['environment'] ?? '' ) !== $this->settings->get_environment() ) {
			return new WP_Error( 'd360_vf_environment_mismatch', __( 'The record belongs to an AEAT environment different from the one currently configured.', 'd360-pos-documents' ) );
		}
		$readiness = $this->settings->readiness( $this->certificate_store );
		if ( empty( $readiness['ready'] ) ) {
			return new WP_Error( 'd360_vf_not_ready', implode( ' ', (array) $readiness['errors'] ) );
		}
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) ( $original['order_id'] ?? 0 ) ) : null;
		if ( ! $order instanceof WC_Order ) {
			return new WP_Error( 'd360_vf_order_not_found', __( 'The order was not found.', 'd360-pos-documents' ) );
		}
		$settings = $this->settings->all();
		if ( (string) $settings['issuer_nif'] !== (string) ( $original['issuer_nif'] ?? '' ) ) {
			return new WP_Error( 'd360_vf_issuer_changed', __( 'The taxpayer tax ID has changed: the invoice belongs to another issuer and cannot be resent with this tax ID.', 'd360-pos-documents' ) );
		}
		$token = '';
		try {
			$token = $this->chain_store->acquire();
			$existing = $this->repository->find_correction_of( $record_id );
			if ( $existing > 0 ) {
				return $this->repository->state( $existing );
			}
			$identity = array( 'number' => (string) $original['invoice_number'], 'date' => (string) $original['invoice_date'] );
			$record = $this->order_mapper->map( $order, (string) $original['invoice_type'], $identity, $this->now() );
			if ( is_wp_error( $record ) ) {
				return $record;
			}
			$record['subsanacion'] = 'S';
			$record['rechazo_previo'] = 'X';
			$record['corrects_record'] = $record_id;
			$previous = $this->chain_store->previous( (string) $record['environment'], (string) $record['issuer_nif'] );
			$record['previous'] = $previous;
			$record['previous_hash'] = (string) ( $previous['hash'] ?? '' );
			$record['hash'] = $this->hash_generator->alta( array_map( static fn ( $v ): string => is_scalar( $v ) ? (string) $v : '', $record ) );
			$record['qr_url'] = $this->qr_url->build( array_map( static fn ( $v ): string => is_scalar( $v ) ? (string) $v : '', $record ) );
			$new_id = $this->repository->create( $record, 'pending', $record_id );
			$this->chain_store->advance( $record );
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'd360_vf_resubmit_failed', $throwable->getMessage() );
		} finally {
			if ( '' !== $token ) {
				$this->chain_store->release( $token );
			}
		}
		$this->submit_record( $new_id );
		return $this->repository->state( $new_id );
	}

	/**
	 * TPV sale: registers the invoice at once (the submission stays queued) so the ticket
	 * can print its number and QR code. Errors never block the sale.
	 */
	public function process_pos_sale( $order ): void {
		if ( ! $order instanceof WC_Order || ! $this->settings->is_enabled() ) {
			return;
		}
		try {
			$this->process_order( (int) $order->get_id() );
		} catch ( Throwable $throwable ) {
			do_action( 'digitalizat360/verifactu/internal_error', $throwable, (int) $order->get_id() );
		}
	}

	/**
	 * Fiscal block for the TPV ticket, or null when the order has no VERI*FACTU invoice.
	 *
	 * @return array<string,string>|null
	 */
	public function receipt_fiscal( $value, int $order_id, VerifactuQrSvgGenerator $qr ) {
		$data = $this->order_data( $order_id );
		if ( empty( $data['available'] ) || empty( $data['qr_url'] ) || ! in_array( (string) $data['invoice_type'], array( 'F1', 'F2' ), true ) ) {
			return $value;
		}
		return array(
			'title'  => 'F2' === $data['invoice_type'] ? 'Factura simplificada' : 'Factura',
			'number' => (string) $data['invoice_number'],
			'date'   => (string) $data['invoice_date'],
			'svg'    => $qr->svg( (string) $data['qr_url'], 30 ),
			'qr_url' => (string) $data['qr_url'],
			'legend' => 'VERI*FACTU · Factura verificable en la sede electrónica de la AEAT',
			'test'   => 'test' === (string) $data['environment'] ? 'ENTORNO DE PRUEBAS AEAT' : '',
		);
	}

	/** The credit note refers to the invoice that the AEAT knows (VERI*FACTU number and date). */
	public function rectifying_original( $original, $order ) {
		if ( ! $order instanceof WC_Order || ! $this->settings->is_enabled() ) {
			return $original;
		}
		$data = $this->order_data( (int) $order->get_id() );
		if ( empty( $data['available'] ) || 'rejected' === (string) $data['status'] ) {
			return $original;
		}
		$date = DateTimeImmutable::createFromFormat( 'd-m-Y', (string) $data['invoice_date'] );
		return array(
			'number' => (string) $data['invoice_number'],
			'date'   => $date ? $date->format( 'Y-m-d' ) : gmdate( 'Y-m-d' ),
			'type'   => 'F2' === (string) $data['invoice_type'] ? 'simplified' : 'complete',
		);
	}

	/** With VERI*FACTU on, every refund gets its credit note automatically. */
	public function force_rectifying( $force ) {
		return $force || $this->settings->is_enabled();
	}

	/**
	 * Credit note (R5 for simplified invoices, R1 for full invoices), by differences (I),
	 * chained like any other record. Stored under the refund ID.
	 */
	public function process_rectifying( $document, $refund, $order ): void {
		if ( ! is_array( $document ) || ! $order instanceof WC_Order || ! $this->settings->is_enabled() ) {
			return;
		}
		$refund_id = (int) ( $document['refund_id'] ?? 0 );
		if ( $refund_id <= 0 || $this->repository->find_alta_by_order( $refund_id ) > 0 ) {
			return;
		}
		$environment = $this->settings->get_environment();
		$alta_id = $this->repository->find_alta_by_order( (int) $order->get_id() );
		$original = $alta_id > 0 ? $this->repository->payload( $alta_id ) : null;
		$state = $alta_id > 0 ? $this->repository->state( $alta_id ) : array();
		if ( null === $original || 'rejected' === (string) ( $state['submission_status'] ?? '' ) ) {
			$this->repository->create_attention( $refund_id, 'La venta original no consta en VERI*FACTU: no se puede registrar su factura rectificativa.', $environment );
			return;
		}
		$snapshot = json_decode( (string) ( $document['snapshot'] ?? '' ), true );
		$details = array();
		foreach ( is_array( $snapshot['taxes'] ?? null ) ? $snapshot['taxes'] : array() as $row ) {
			$details[] = array(
				'impuesto' => '01',
				'clave_regimen' => '01',
				'calificacion' => 'S1',
				'tipo_impositivo' => number_format( (float) ( $row['rate'] ?? 0 ), 2, '.', '' ),
				'base' => number_format( -abs( (float) ( $row['base'] ?? 0 ) ), 2, '.', '' ),
				'cuota' => number_format( -abs( (float) ( $row['tax'] ?? 0 ) ), 2, '.', '' ),
			);
		}
		if ( ! $details ) {
			$this->repository->create_attention( $refund_id, 'La devolución no tiene líneas con IVA: revisa el reembolso antes de registrar la rectificativa.', $environment );
			return;
		}
		$settings = $this->settings->all();
		$type = 'F2' === (string) ( $original['invoice_type'] ?? '' ) ? 'R5' : 'R1';
		$token = '';
		try {
			$token = $this->chain_store->acquire();
			if ( $this->repository->find_alta_by_order( $refund_id ) > 0 ) {
				return;
			}
			$generated_at = $this->now();
			$record = array(
				'operation'      => 'alta',
				'order_id'       => $refund_id,
				'parent_order_id'=> (int) $order->get_id(),
				'issuer_name'    => (string) $settings['issuer_name'],
				'issuer_nif'     => (string) $settings['issuer_nif'],
				'invoice_number' => (string) $document['number'],
				'invoice_date'   => $this->date_from_iso( $generated_at ),
				'invoice_type'   => $type,
				'rect_type'      => 'I',
				'rectified'      => array(
					'issuer_nif' => (string) $original['issuer_nif'],
					'number'     => (string) $original['invoice_number'],
					'date'       => (string) $original['invoice_date'],
				),
				'description'    => mb_substr( 'Rectificación de ' . (string) $original['invoice_number'] . '. ' . (string) ( $document['reason'] ?? '' ), 0, 500 ),
				'tax_details'    => $details,
				'tax_total'      => number_format( -abs( (float) ( $snapshot['totals']['tax'] ?? 0 ) ), 2, '.', '' ),
				'total'          => number_format( -abs( (float) ( $document['grand_total'] ?? 0 ) ), 2, '.', '' ),
				'generated_at'   => $generated_at,
				'environment'    => $environment,
				'producer_name'  => VerifactuSettings::PRODUCER_NAME,
				'producer_nif'   => VerifactuSettings::producer_nif(),
				'system_name'    => VerifactuSettings::SYSTEM_NAME,
				'system_id'      => VerifactuSettings::SYSTEM_ID,
				'system_version' => defined( 'D360_POS_TOOLKIT_VERSION' ) ? D360_POS_TOOLKIT_VERSION : 'development',
				'installation'   => (string) $settings['installation_number'],
			);
			if ( 'R1' === $type ) {
				$record['recipient_name'] = (string) ( $original['recipient_name'] ?? '' );
				$record['recipient_nif'] = (string) ( $original['recipient_nif'] ?? '' );
			}
			$previous = $this->chain_store->previous( $environment, (string) $record['issuer_nif'] );
			$record['previous'] = $previous;
			$record['previous_hash'] = (string) ( $previous['hash'] ?? '' );
			$record['hash'] = $this->hash_generator->alta( array_map( static fn ( $v ): string => is_scalar( $v ) ? (string) $v : '', $record ) );
			$record['qr_url'] = $this->qr_url->build( array_map( static fn ( $v ): string => is_scalar( $v ) ? (string) $v : '', $record ) );
			$record_id = $this->repository->create( $record, 'pending', $alta_id );
			$this->chain_store->advance( $record );
		} catch ( Throwable $throwable ) {
			$this->repository->create_attention( $refund_id, $throwable->getMessage(), $environment );
			return;
		} finally {
			if ( '' !== $token ) {
				$this->chain_store->release( $token );
			}
		}
		$this->enqueue_submission( $record_id );
	}

	/** QR data for the credit note PDF. */
	public function rectifying_fiscal( $value, $document ) {
		$refund_id = is_array( $document ) ? (int) ( $document['refund_id'] ?? 0 ) : 0;
		$record_id = $refund_id > 0 ? $this->repository->find_alta_by_order( $refund_id ) : 0;
		$payload = $record_id > 0 ? $this->repository->payload( $record_id ) : null;
		if ( ! $payload || empty( $payload['qr_url'] ) ) {
			return $value;
		}
		return array( 'qr_url' => (string) $payload['qr_url'], 'test' => 'test' === (string) ( $payload['environment'] ?? '' ) );
	}

	/**
	 * @return array<string,mixed>|WP_Error
	 */
	public function create_anulacion( int $alta_record_id ) {
		$original = $this->repository->payload( $alta_record_id );
		$state = $this->repository->state( $alta_record_id );
		if ( null === $original || 'alta' !== (string) ( $original['operation'] ?? '' ) ) {
			return new WP_Error( 'd360_vf_invalid_parent', __( 'Only an existing entry record can be cancelled.', 'd360-pos-documents' ) );
		}
		if ( ! in_array( (string) ( $state['submission_status'] ?? '' ), array( 'accepted', 'accepted_with_errors' ), true ) ) {
			return new WP_Error( 'd360_vf_parent_not_accepted', __( 'Cancellation requires an entry accepted by the AEAT.', 'd360-pos-documents' ) );
		}
		$existing_anulacion = $this->repository->find_anulacion_by_parent( $alta_record_id );
		if ( $existing_anulacion > 0 ) {
			return $this->repository->state( $existing_anulacion );
		}

		$token = '';
		try {
			$token = $this->chain_store->acquire();
			$existing_anulacion = $this->repository->find_anulacion_by_parent( $alta_record_id );
			if ( $existing_anulacion > 0 ) {
				return $this->repository->state( $existing_anulacion );
			}
			$previous = $this->chain_store->previous( (string) $original['environment'], (string) $original['issuer_nif'] );
			$record = array(
				'operation' => 'anulacion',
				'order_id' => (int) ( $original['order_id'] ?? 0 ),
				'issuer_name' => (string) $original['issuer_name'],
				'issuer_nif' => (string) $original['issuer_nif'],
				'invoice_number' => (string) $original['invoice_number'],
				'invoice_date' => (string) $original['invoice_date'],
				'generated_at' => $this->now(),
				'environment' => (string) $original['environment'],
				'producer_name' => (string) $original['producer_name'],
				'producer_nif' => (string) $original['producer_nif'],
				'system_name' => (string) $original['system_name'],
				'system_id' => (string) $original['system_id'],
				'system_version' => defined( 'D360_POS_TOOLKIT_VERSION' ) ? D360_POS_TOOLKIT_VERSION : (string) $original['system_version'],
				'installation' => (string) $original['installation'],
				'previous' => $previous,
				'previous_hash' => (string) ( $previous['hash'] ?? '' ),
			);
			$record['hash'] = $this->hash_generator->anulacion( array_map( static fn ( $v ): string => is_scalar( $v ) ? (string) $v : '', $record ) );
			$record_id = $this->repository->create( $record, 'pending', $alta_record_id );
			$this->chain_store->advance( $record );
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'd360_vf_cancel_failed', $throwable->getMessage() );
		} finally {
			if ( '' !== $token ) {
				$this->chain_store->release( $token );
			}
		}
		$this->submit_record( $record_id );
		return $this->repository->state( $record_id );
	}

	/**
	 * @return array<string,mixed>
	 */
	public function order_data( int $order_id ): array {
		$record_id = $this->repository->find_alta_by_order( $order_id );
		if ( $record_id <= 0 ) {
			return array( 'available' => false, 'order_id' => $order_id );
		}
		$payload = $this->repository->payload( $record_id ) ?? array();
		$state = $this->repository->state( $record_id );
		return array(
			'available' => true,
			'order_id' => $order_id,
			'record_id' => $record_id,
			'invoice_type' => (string) ( $payload['invoice_type'] ?? '' ),
			'invoice_number' => (string) ( $payload['invoice_number'] ?? '' ),
			'invoice_date' => (string) ( $payload['invoice_date'] ?? '' ),
			'qr_url' => (string) ( $payload['qr_url'] ?? '' ),
			'hash' => (string) ( $payload['hash'] ?? '' ),
			'environment' => (string) ( $payload['environment'] ?? '' ),
			'status' => (string) ( $state['submission_status'] ?? '' ),
			'aeat_status' => (string) ( $state['aeat_status'] ?? '' ),
		);
	}

	private function resolve_invoice_type( WC_Order $order ) {
		$preference = strtolower( trim( (string) $order->get_meta( '_d360_document_type', true ) ) );
		$settings = $this->settings->all();
		if ( 'invoice' === $preference || $this->order_has_recipient_nif( $order, (string) $settings['customer_tax_id_meta_key'] ) ) {
			return 'F1';
		}
		if ( empty( $settings['simplified_enabled'] ) || empty( $settings['simplified_acknowledged'] ) ) {
			return new WP_Error( 'd360_vf_document_type_required', __( 'The order is not marked as a full invoice and simplified invoices are not enabled.', 'd360-pos-documents' ) );
		}
		$total = (float) $order->get_total();
		if ( $total > (float) $settings['simplified_max'] ) {
			return new WP_Error( 'd360_vf_simplified_limit', __( 'The amount exceeds the limit set for simplified invoices.', 'd360-pos-documents' ) );
		}
		return 'F2';
	}

	private function order_has_recipient_nif( WC_Order $order, string $configured_key ): bool {
		$keys = array_unique( array_filter( array( $configured_key, '_billing_nif', '_billing_dni', '_billing_vat', 'billing_nif' ) ) );
		$keys = apply_filters( 'digitalizat360/verifactu/customer_tax_id_meta_keys', $keys, $order );
		foreach ( is_array( $keys ) ? $keys : array() as $key ) {
			$nif = $this->settings->sanitize_nif( (string) $order->get_meta( (string) $key, true ) );
			if ( $this->settings->is_valid_nif( $nif ) ) {
				return true;
			}
		}
		return false;
	}

	public function enqueue_submission( int $record_id ): void {
		$this->schedule_submission( $record_id, 0 );
	}

	private function schedule_submission( int $record_id, int $delay_seconds ): void {
		if ( $record_id <= 0 ) {
			return;
		}
		$delay_seconds = max( 0, $delay_seconds );
		if ( 0 === $delay_seconds && function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( 'd360_verifactu_submit_record', array( $record_id ), 'd360-pos-documents', false );
			return;
		}
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + max( 1, $delay_seconds ), 'd360_verifactu_submit_record', array( $record_id ), 'd360-pos-documents', false );
			return;
		}
		if ( function_exists( 'wp_schedule_single_event' ) ) {
			wp_schedule_single_event( time() + max( 1, $delay_seconds ), 'd360_verifactu_submit_record', array( $record_id ) );
		}
	}

	private function schedule_retry( int $record_id ): void {
		$settings = $this->settings->all();
		$timestamp = time() + max( 300, (int) $settings['retry_minutes'] * 60 );
		if ( function_exists( 'wp_next_scheduled' ) && wp_next_scheduled( 'd360_verifactu_retry_record', array( $record_id ) ) ) {
			return;
		}
		if ( function_exists( 'wp_schedule_single_event' ) ) {
			wp_schedule_single_event( $timestamp, 'd360_verifactu_retry_record', array( $record_id ) );
		}
	}

	private function now(): string {
		if ( function_exists( 'current_datetime' ) ) {
			return current_datetime()->format( 'Y-m-d\\TH:i:sP' );
		}
		$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		return ( new DateTimeImmutable( 'now', $timezone ) )->format( 'Y-m-d\\TH:i:sP' );
	}

	private function date_from_iso( string $iso ): string {
		$timestamp = strtotime( $iso );
		return false === $timestamp ? gmdate( 'd-m-Y' ) : wp_date( 'd-m-Y', $timestamp );
	}
}
