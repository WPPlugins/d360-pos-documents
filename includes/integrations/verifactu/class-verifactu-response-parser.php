<?php
/**
 * AEAT VERI*FACTU SOAP response parser.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extracts the batch and line status without requiring the PHP SOAP extension.
 */
final class VerifactuResponseParser {

	/**
	 * @return array<string,mixed>
	 */
	public function parse( string $xml ): array {
		$fault = $this->value( $xml, 'faultstring' );
		if ( '' !== $fault ) {
			return array( 'ok' => false, 'error' => $fault, 'send_status' => 'SOAPFault', 'record_status' => 'Incorrecto', 'retryable' => false );
		}
		$send_status = $this->value( $xml, 'EstadoEnvio' );
		$record_status = $this->value( $xml, 'EstadoRegistro' );
		$error_code = $this->value( $xml, 'CodigoErrorRegistro' );
		$error_description = $this->value( $xml, 'DescripcionErrorRegistro' );
		$csv = $this->value( $xml, 'CSV' );
		$wait = (int) $this->value( $xml, 'TiempoEsperaEnvio' );
		$duplicate_status = $this->value( $xml, 'EstadoRegistroDuplicado' );
		$duplicate_request_id = $this->value( $xml, 'IdPeticionRegistroDuplicado' );
		$direct_ok = in_array( $record_status, array( 'Correcto', 'AceptadoConErrores' ), true ) && 'Incorrecto' !== $send_status;
		$duplicate_ok = in_array( $duplicate_status, array( 'Correcta', 'AceptadaConErrores', 'Anulada' ), true );
		$ok = $direct_ok || $duplicate_ok;
		$effective_status = $duplicate_ok ? $duplicate_status : $record_status;

		return array(
			'ok' => $ok,
			'csv' => $csv,
			'send_status' => $send_status,
			'record_status' => $record_status,
			'effective_record_status' => $effective_status,
			'duplicate' => $duplicate_ok,
			'duplicate_status' => $duplicate_status,
			'duplicate_request_id' => $duplicate_request_id,
			'error_code' => $error_code,
			'error' => trim( $error_code . ( '' !== $error_description ? ': ' . $error_description : '' ), ': ' ),
			'wait_seconds' => max( 0, $wait ),
			'retryable' => false,
		);
	}

	/**
	 * Results per record of a multi-record submission, keyed by "operation|number|date".
	 *
	 * @return array{common:array<string,mixed>,lines:array<string,array<string,mixed>>}
	 */
	public function parse_lines( string $xml ): array {
		$common = $this->parse( $xml );
		$lines = array();
		if ( preg_match_all( '~<(?:[A-Za-z0-9_.-]+:)?RespuestaLinea\b[^>]*>(.*?)</(?:[A-Za-z0-9_.-]+:)?RespuestaLinea>~si', $xml, $blocks ) ) {
			foreach ( $blocks[1] as $block ) {
				$number = $this->value( $block, 'NumSerieFactura' );
				$date = $this->value( $block, 'FechaExpedicionFactura' );
				$type = strtolower( $this->value( $block, 'TipoOperacion' ) );
				$operation = 'anulacion' === $type ? 'anulacion' : 'alta';
				$line = $this->parse( '<x>' . $block . '<EstadoEnvio>' . (string) $common['send_status'] . '</EstadoEnvio><CSV>' . (string) $common['csv'] . '</CSV><TiempoEsperaEnvio>' . (int) $common['wait_seconds'] . '</TiempoEsperaEnvio></x>' );
				$lines[ $operation . '|' . $number . '|' . $date ] = $line;
			}
		}
		return array( 'common' => $common, 'lines' => $lines );
	}

	private function value( string $xml, string $local_name ): string {
		$pattern = '~<(?:[A-Za-z0-9_.-]+:)?' . preg_quote( $local_name, '~' ) . '\b[^>]*>(.*?)</(?:[A-Za-z0-9_.-]+:)?' . preg_quote( $local_name, '~' ) . '>~si';
		if ( preg_match( $pattern, $xml, $match ) ) {
			return trim( html_entity_decode( wp_strip_all_tags( (string) $match[1] ), ENT_QUOTES | ENT_XML1, 'UTF-8' ) );
		}
		return '';
	}
}
