<?php
/**
 * AEAT VERI*FACTU SOAP XML builder.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use InvalidArgumentException;

/**
 * Serializes immutable records to the official document/literal request shape.
 */
final class VerifactuXmlBuilder {

	public const NS_SOAP = 'http://schemas.xmlsoap.org/soap/envelope/';
	public const NS_LR = 'https://www2.agenciatributaria.gob.es/static_files/common/internet/dep/aplicaciones/es/aeat/tike/cont/ws/SuministroLR.xsd';
	public const NS_INFO = 'https://www2.agenciatributaria.gob.es/static_files/common/internet/dep/aplicaciones/es/aeat/tike/cont/ws/SuministroInformacion.xsd';

	/**
	 * @param array<string,mixed> $record Fiscal record.
	 */
	public function envelope( array $record, bool $incidence = false ): string {
		return $this->envelope_batch( array( $record ), $incidence );
	}

	/**
	 * One submission with up to 1000 records (in chain order), as the AEAT recommends.
	 *
	 * @param array<int,array<string,mixed>> $records Fiscal records.
	 */
	public function envelope_batch( array $records, bool $incidence = false ): string {
		if ( empty( $records ) || count( $records ) > 1000 ) {
			throw new InvalidArgumentException( 'Número de registros no válido para un envío.' );
		}
		$record = reset( $records );
		$record_xml = '';
		foreach ( $records as $item ) {
			$operation = (string) ( $item['operation'] ?? '' );
			if ( ! in_array( $operation, array( 'alta', 'anulacion' ), true ) ) {
				throw new InvalidArgumentException( 'Operación fiscal no soportada.' );
			}
			$record_xml .= '<sfLR:RegistroFactura>' . ( 'alta' === $operation ? $this->alta( $item ) : $this->anulacion( $item ) ) . '</sfLR:RegistroFactura>';
		}

		return '<?xml version="1.0" encoding="UTF-8"?>'
			. '<soapenv:Envelope xmlns:soapenv="' . self::NS_SOAP . '" xmlns:sfLR="' . self::NS_LR . '" xmlns:sf="' . self::NS_INFO . '">'
			. '<soapenv:Header/><soapenv:Body><sfLR:RegFactuSistemaFacturacion>'
			. '<sfLR:Cabecera><sf:ObligadoEmision><sf:NombreRazon>' . $this->x( $this->required( $record, 'issuer_name' ) ) . '</sf:NombreRazon><sf:NIF>' . $this->x( $this->required( $record, 'issuer_nif' ) ) . '</sf:NIF></sf:ObligadoEmision>'
			. ( $incidence ? '<sf:RemisionVoluntaria><sf:Incidencia>S</sf:Incidencia></sf:RemisionVoluntaria>' : '' )
			. '</sfLR:Cabecera>'
			. $record_xml
			. '</sfLR:RegFactuSistemaFacturacion></soapenv:Body></soapenv:Envelope>';
	}

	/**
	 * @param array<string,mixed> $r Record.
	 */
	private function alta( array $r ): string {
		$xml = '<sf:RegistroAlta>'
			. '<sf:IDVersion>1.0</sf:IDVersion>'
			. '<sf:IDFactura><sf:IDEmisorFactura>' . $this->x( $this->required( $r, 'issuer_nif' ) ) . '</sf:IDEmisorFactura><sf:NumSerieFactura>' . $this->x( $this->required( $r, 'invoice_number' ) ) . '</sf:NumSerieFactura><sf:FechaExpedicionFactura>' . $this->x( $this->required( $r, 'invoice_date' ) ) . '</sf:FechaExpedicionFactura></sf:IDFactura>'
			. '<sf:NombreRazonEmisor>' . $this->x( $this->required( $r, 'issuer_name' ) ) . '</sf:NombreRazonEmisor>'
			. ( 'S' === (string) ( $r['subsanacion'] ?? '' ) ? '<sf:Subsanacion>S</sf:Subsanacion>' : '' )
			. ( 'X' === (string) ( $r['rechazo_previo'] ?? '' ) ? '<sf:RechazoPrevio>X</sf:RechazoPrevio>' : '' )
			. '<sf:TipoFactura>' . $this->x( $this->required( $r, 'invoice_type' ) ) . '</sf:TipoFactura>'
			. $this->rectification( $r )
			. '<sf:DescripcionOperacion>' . $this->x( $this->required( $r, 'description' ) ) . '</sf:DescripcionOperacion>';

		if ( ! empty( $r['recipient_nif'] ) && ! empty( $r['recipient_name'] ) ) {
			$xml .= '<sf:Destinatarios><sf:IDDestinatario><sf:NombreRazon>' . $this->x( (string) $r['recipient_name'] ) . '</sf:NombreRazon><sf:NIF>' . $this->x( (string) $r['recipient_nif'] ) . '</sf:NIF></sf:IDDestinatario></sf:Destinatarios>';
		}

		$xml .= '<sf:Desglose>';
		foreach ( is_array( $r['tax_details'] ?? null ) ? $r['tax_details'] : array() as $detail ) {
			$xml .= '<sf:DetalleDesglose>'
				. '<sf:Impuesto>' . $this->x( (string) ( $detail['impuesto'] ?? '01' ) ) . '</sf:Impuesto>'
				. '<sf:ClaveRegimen>' . $this->x( (string) ( $detail['clave_regimen'] ?? '01' ) ) . '</sf:ClaveRegimen>'
				. '<sf:CalificacionOperacion>' . $this->x( (string) ( $detail['calificacion'] ?? 'S1' ) ) . '</sf:CalificacionOperacion>'
				. '<sf:TipoImpositivo>' . $this->x( (string) ( $detail['tipo_impositivo'] ?? '' ) ) . '</sf:TipoImpositivo>'
				. '<sf:BaseImponibleOimporteNoSujeto>' . $this->x( (string) ( $detail['base'] ?? '' ) ) . '</sf:BaseImponibleOimporteNoSujeto>'
				. '<sf:CuotaRepercutida>' . $this->x( (string) ( $detail['cuota'] ?? '' ) ) . '</sf:CuotaRepercutida>'
				. '</sf:DetalleDesglose>';
		}
		$xml .= '</sf:Desglose>'
			. '<sf:CuotaTotal>' . $this->x( $this->required( $r, 'tax_total' ) ) . '</sf:CuotaTotal>'
			. '<sf:ImporteTotal>' . $this->x( $this->required( $r, 'total' ) ) . '</sf:ImporteTotal>'
			. $this->chain( $r )
			. $this->system( $r )
			. '<sf:FechaHoraHusoGenRegistro>' . $this->x( $this->required( $r, 'generated_at' ) ) . '</sf:FechaHoraHusoGenRegistro>'
			. '<sf:TipoHuella>01</sf:TipoHuella><sf:Huella>' . $this->x( $this->required( $r, 'hash' ) ) . '</sf:Huella>'
			. '</sf:RegistroAlta>';
		return $xml;
	}

	/**
	 * Credit notes: type of correction and the invoice being corrected.
	 *
	 * @param array<string,mixed> $r Record.
	 */
	private function rectification( array $r ): string {
		if ( ! in_array( (string) ( $r['invoice_type'] ?? '' ), array( 'R1', 'R2', 'R3', 'R4', 'R5' ), true ) ) {
			return '';
		}
		$o = is_array( $r['rectified'] ?? null ) ? $r['rectified'] : array();
		return '<sf:TipoRectificativa>' . $this->x( (string) ( $r['rect_type'] ?? 'I' ) ) . '</sf:TipoRectificativa>'
			. '<sf:FacturasRectificadas><sf:IDFacturaRectificada>'
			. '<sf:IDEmisorFactura>' . $this->x( (string) ( $o['issuer_nif'] ?? '' ) ) . '</sf:IDEmisorFactura>'
			. '<sf:NumSerieFactura>' . $this->x( (string) ( $o['number'] ?? '' ) ) . '</sf:NumSerieFactura>'
			. '<sf:FechaExpedicionFactura>' . $this->x( (string) ( $o['date'] ?? '' ) ) . '</sf:FechaExpedicionFactura>'
			. '</sf:IDFacturaRectificada></sf:FacturasRectificadas>';
	}

	/**
	 * @param array<string,mixed> $r Record.
	 */
	private function anulacion( array $r ): string {
		return '<sf:RegistroAnulacion>'
			. '<sf:IDVersion>1.0</sf:IDVersion>'
			. '<sf:IDFactura><sf:IDEmisorFacturaAnulada>' . $this->x( $this->required( $r, 'issuer_nif' ) ) . '</sf:IDEmisorFacturaAnulada><sf:NumSerieFacturaAnulada>' . $this->x( $this->required( $r, 'invoice_number' ) ) . '</sf:NumSerieFacturaAnulada><sf:FechaExpedicionFacturaAnulada>' . $this->x( $this->required( $r, 'invoice_date' ) ) . '</sf:FechaExpedicionFacturaAnulada></sf:IDFactura>'
			. $this->chain( $r )
			. $this->system( $r )
			. '<sf:FechaHoraHusoGenRegistro>' . $this->x( $this->required( $r, 'generated_at' ) ) . '</sf:FechaHoraHusoGenRegistro>'
			. '<sf:TipoHuella>01</sf:TipoHuella><sf:Huella>' . $this->x( $this->required( $r, 'hash' ) ) . '</sf:Huella>'
			. '</sf:RegistroAnulacion>';
	}

	/**
	 * @param array<string,mixed> $r Record.
	 */
	private function chain( array $r ): string {
		$previous = is_array( $r['previous'] ?? null ) ? $r['previous'] : array();
		if ( empty( $previous['hash'] ) ) {
			return '<sf:Encadenamiento><sf:PrimerRegistro>S</sf:PrimerRegistro></sf:Encadenamiento>';
		}
		return '<sf:Encadenamiento><sf:RegistroAnterior>'
			. '<sf:IDEmisorFactura>' . $this->x( (string) ( $previous['issuer_nif'] ?? '' ) ) . '</sf:IDEmisorFactura>'
			. '<sf:NumSerieFactura>' . $this->x( (string) ( $previous['invoice_number'] ?? '' ) ) . '</sf:NumSerieFactura>'
			. '<sf:FechaExpedicionFactura>' . $this->x( (string) ( $previous['invoice_date'] ?? '' ) ) . '</sf:FechaExpedicionFactura>'
			. '<sf:Huella>' . $this->x( (string) $previous['hash'] ) . '</sf:Huella>'
			. '</sf:RegistroAnterior></sf:Encadenamiento>';
	}

	/**
	 * @param array<string,mixed> $r Record.
	 */
	private function system( array $r ): string {
		return '<sf:SistemaInformatico>'
			. '<sf:NombreRazon>' . $this->x( $this->required( $r, 'producer_name' ) ) . '</sf:NombreRazon>'
			. '<sf:NIF>' . $this->x( $this->required( $r, 'producer_nif' ) ) . '</sf:NIF>'
			. '<sf:NombreSistemaInformatico>' . $this->x( $this->required( $r, 'system_name' ) ) . '</sf:NombreSistemaInformatico>'
			. '<sf:IdSistemaInformatico>' . $this->x( $this->required( $r, 'system_id' ) ) . '</sf:IdSistemaInformatico>'
			. '<sf:Version>' . $this->x( $this->required( $r, 'system_version' ) ) . '</sf:Version>'
			. '<sf:NumeroInstalacion>' . $this->x( $this->required( $r, 'installation' ) ) . '</sf:NumeroInstalacion>'
			. '<sf:TipoUsoPosibleSoloVerifactu>S</sf:TipoUsoPosibleSoloVerifactu>'
			. '<sf:TipoUsoPosibleMultiOT>N</sf:TipoUsoPosibleMultiOT>'
			. '<sf:IndicadorMultiplesOT>N</sf:IndicadorMultiplesOT>'
			. '</sf:SistemaInformatico>';
	}

	/**
	 * @param array<string,mixed> $r Record.
	 */
	private function required( array $r, string $key ): string {
		$value = trim( (string) ( $r[ $key ] ?? '' ) );
		if ( '' === $value ) {
			throw new InvalidArgumentException( esc_html( 'Missing VERI*FACTU XML field: ' . $key ) );
		}
		return $value;
	}

	private function x( string $value ): string {
		return htmlspecialchars( $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}
}
