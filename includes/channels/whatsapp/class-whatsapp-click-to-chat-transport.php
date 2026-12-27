<?php
/**
 * WhatsApp Click to Chat transport.
 *
 * @package Digitalizat360\Channels\WhatsApp
 */

namespace Digitalizat360\Channels\WhatsApp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Digitalizat360\Infrastructure\Communication\PhoneNormalizer;
use Digitalizat360\Platform\Documents\DocumentActionRequest;
use Digitalizat360\Platform\Documents\DocumentAsset;
use WP_Error;

/**
 * Prepares an official wa.me handoff without automating WhatsApp.
 */
final class WhatsAppClickToChatTransport implements WhatsAppTransportInterface {

	public const TRANSPORT = 'click_to_chat';

	private PhoneNormalizer $phone_normalizer;

	public function __construct( PhoneNormalizer $phone_normalizer ) {
		$this->phone_normalizer = $phone_normalizer;
	}

	public function get_id(): string {
		return self::TRANSPORT;
	}

	public function get_mode(): string {
		return 'handoff';
	}

	/**
	 * @return array<string,mixed>|WP_Error
	 */
	public function deliver(
		DocumentAsset $asset,
		DocumentActionRequest $request,
		string $destination,
		string $message
	) {
		$digits = $this->phone_normalizer->to_digits( $destination );
		$message = trim( $message );

		if ( '' === $digits || '' === $message ) {
			return new WP_Error(
				'd360_whatsapp_handoff_invalid',
				__( 'The WhatsApp conversation could not be prepared.', 'd360-pos-documents' ),
				array( 'status' => 500 )
			);
		}

		$url = 'https://wa.me/' . $digits . '?text=' . rawurlencode( $message );
		$url = esc_url_raw( $url, array( 'https' ) );

		if ( '' === $url ) {
			return new WP_Error(
				'd360_whatsapp_url_invalid',
				__( 'The official WhatsApp link could not be created.', 'd360-pos-documents' ),
				array( 'status' => 500 )
			);
		}

		return array(
			'status' => 'handoff_ready',
			'reference_id' => '',
			'requires_user_action' => true,
			'transport' => self::TRANSPORT,
			'channel_url' => $url,
		);
	}
}
