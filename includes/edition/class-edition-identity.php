<?php
/** Immutable Documents edition identity. */
namespace Digitalizat360\Edition;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use LogicException;

final class EditionIdentity {
	public const LITE = 'lite';
	public const PRO = 'pro';

	private string $id;

	public function __construct() {
		$id = defined( 'D360_POS_TOOLKIT_EDITION' ) ? strtolower( (string) D360_POS_TOOLKIT_EDITION ) : '';
		if ( ! in_array( $id, array( self::LITE, self::PRO ), true ) ) {
			throw new LogicException( 'D360 POS Documents requires an immutable Lite or Pro edition identity.' );
		}
		$this->id = $id;
	}

	public function id(): string { return $this->id; }
	public function label(): string { return self::PRO === $this->id ? 'Pro' : 'Lite'; }
	public function is_pro(): bool { return self::PRO === $this->id; }
}
