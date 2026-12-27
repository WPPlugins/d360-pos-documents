<?php
/**
 * Local QR Code Model 2 SVG generator for VERI*FACTU invoice URLs.
 *
 * @package Digitalizat360\Integrations\Verifactu
 */

namespace Digitalizat360\Integrations\Verifactu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use InvalidArgumentException;
use RuntimeException;

/**
 * Generates standards-based byte-mode QR codes with error correction M.
 *
 * The implementation is intentionally local: invoice data is never sent to a
 * third-party QR service.
 */
final class VerifactuQrSvgGenerator {

	/** @var array<int,array<int,array{0:int,1:int,2:int}>> */
	private const RS_BLOCKS_M = array(
		1 => array( array( 1, 26, 16 ) ),
		2 => array( array( 1, 44, 28 ) ),
		3 => array( array( 1, 70, 44 ) ),
		4 => array( array( 2, 50, 32 ) ),
		5 => array( array( 2, 67, 43 ) ),
		6 => array( array( 4, 43, 27 ) ),
		7 => array( array( 4, 49, 31 ) ),
		8 => array( array( 2, 60, 38 ), array( 2, 61, 39 ) ),
		9 => array( array( 3, 58, 36 ), array( 2, 59, 37 ) ),
		10 => array( array( 4, 69, 43 ), array( 1, 70, 44 ) ),
		11 => array( array( 1, 80, 50 ), array( 4, 81, 51 ) ),
		12 => array( array( 6, 58, 36 ), array( 2, 59, 37 ) ),
		13 => array( array( 8, 59, 37 ), array( 1, 60, 38 ) ),
		14 => array( array( 4, 64, 40 ), array( 5, 65, 41 ) ),
		15 => array( array( 5, 65, 41 ), array( 5, 66, 42 ) ),
		16 => array( array( 7, 73, 45 ), array( 3, 74, 46 ) ),
		17 => array( array( 10, 74, 46 ), array( 1, 75, 47 ) ),
		18 => array( array( 9, 69, 43 ), array( 4, 70, 44 ) ),
		19 => array( array( 3, 70, 44 ), array( 11, 71, 45 ) ),
		20 => array( array( 3, 67, 41 ), array( 13, 68, 42 ) ),
	);

	/** @var array<int,list<int>> */
	private const ALIGNMENT = array(
		1 => array(),
		2 => array( 6, 18 ),
		3 => array( 6, 22 ),
		4 => array( 6, 26 ),
		5 => array( 6, 30 ),
		6 => array( 6, 34 ),
		7 => array( 6, 22, 38 ),
		8 => array( 6, 24, 42 ),
		9 => array( 6, 26, 46 ),
		10 => array( 6, 28, 50 ),
		11 => array( 6, 30, 54 ),
		12 => array( 6, 32, 58 ),
		13 => array( 6, 34, 62 ),
		14 => array( 6, 26, 46, 66 ),
		15 => array( 6, 26, 48, 70 ),
		16 => array( 6, 26, 50, 74 ),
		17 => array( 6, 30, 54, 78 ),
		18 => array( 6, 30, 56, 82 ),
		19 => array( 6, 30, 58, 86 ),
		20 => array( 6, 34, 62, 90 ),
	);

	/**
	 * Returns an SVG with a 4-module quiet zone.
	 */
	public function svg( string $text, int $millimetres = 34 ): string {
		$matrix = $this->matrix( $text );
		$size = count( $matrix );
		$border = 4;
		$view = $size + ( 2 * $border );
		$path = '';

		for ( $y = 0; $y < $size; $y++ ) {
			for ( $x = 0; $x < $size; $x++ ) {
				if ( $matrix[ $y ][ $x ] ) {
					$path .= 'M' . ( $x + $border ) . ',' . ( $y + $border ) . 'h1v1h-1z';
				}
			}
		}

		$mm = max( 30, min( 40, $millimetres ) );
		return sprintf(
			'<svg xmlns="http://www.w3.org/2000/svg" width="%1$dmm" height="%1$dmm" viewBox="0 0 %2$d %2$d" role="img" aria-label="QR tributario"><rect width="100%%" height="100%%" fill="#fff"/><path d="%3$s" fill="#000" shape-rendering="crispEdges"/></svg>',
			$mm,
			$view,
			$path
		);
	}

	/**
	 * @return array<int,array<int,bool>>
	 */
	public function matrix( string $text ): array {
		$bytes = array_values( unpack( 'C*', $text ) ?: array() );
		if ( empty( $bytes ) ) {
			throw new InvalidArgumentException( 'El contenido del QR no puede estar vacío.' );
		}

		$version = $this->select_version( count( $bytes ) );
		$data = $this->make_data_codewords( $bytes, $version );
		$codewords = $this->add_ecc_and_interleave( $data, $version );
		$size = 17 + 4 * $version;

		$best_matrix = array();
		$best_penalty = PHP_INT_MAX;
		for ( $mask = 0; $mask < 8; $mask++ ) {
			$modules = array_fill( 0, $size, array_fill( 0, $size, false ) );
			$function = array_fill( 0, $size, array_fill( 0, $size, false ) );
			$this->draw_function_patterns( $modules, $function, $version );
			$this->draw_format_bits( $modules, $function, $mask );
			$this->draw_codewords( $modules, $function, $codewords, $mask );
			$penalty = $this->penalty( $modules );
			if ( $penalty < $best_penalty ) {
				$best_penalty = $penalty;
				$best_matrix = $modules;
			}
		}

		return $best_matrix;
	}

	private function select_version( int $byte_count ): int {
		for ( $version = 1; $version <= 20; $version++ ) {
			$count_bits = $version <= 9 ? 8 : 16;
			$required_bits = 4 + $count_bits + ( 8 * $byte_count );
			if ( $required_bits <= $this->data_capacity( $version ) * 8 ) {
				return $version;
			}
		}
		throw new InvalidArgumentException( 'La URL VERI*FACTU es demasiado larga para el generador QR.' );
	}

	private function data_capacity( int $version ): int {
		$total = 0;
		foreach ( self::RS_BLOCKS_M[ $version ] as $group ) {
			$total += $group[0] * $group[2];
		}
		return $total;
	}

	/**
	 * @param list<int> $bytes Input bytes.
	 * @return list<int>
	 */
	private function make_data_codewords( array $bytes, int $version ): array {
		$capacity = $this->data_capacity( $version ) * 8;
		$bits = array();
		$this->append_bits( $bits, 0x4, 4 );
		$this->append_bits( $bits, count( $bytes ), $version <= 9 ? 8 : 16 );
		foreach ( $bytes as $byte ) {
			$this->append_bits( $bits, $byte, 8 );
		}

		$terminator = min( 4, $capacity - count( $bits ) );
		$this->append_bits( $bits, 0, $terminator );
		while ( 0 !== count( $bits ) % 8 ) {
			$bits[] = 0;
		}

		$codewords = array();
		for ( $i = 0; $i < count( $bits ); $i += 8 ) {
			$value = 0;
			for ( $j = 0; $j < 8; $j++ ) {
				$value = ( $value << 1 ) | $bits[ $i + $j ];
			}
			$codewords[] = $value;
		}

		$pad = 0;
		while ( count( $codewords ) < $this->data_capacity( $version ) ) {
			$codewords[] = 0 === $pad % 2 ? 0xEC : 0x11;
			$pad++;
		}
		return $codewords;
	}

	/**
	 * @param list<int> $bits Bit buffer.
	 */
	private function append_bits( array &$bits, int $value, int $length ): void {
		for ( $i = $length - 1; $i >= 0; $i-- ) {
			$bits[] = ( $value >> $i ) & 1;
		}
	}

	/**
	 * @param list<int> $data Data codewords.
	 * @return list<int>
	 */
	private function add_ecc_and_interleave( array $data, int $version ): array {
		$blocks = array();
		$ecc_blocks = array();
		$offset = 0;
		foreach ( self::RS_BLOCKS_M[ $version ] as $group ) {
			for ( $n = 0; $n < $group[0]; $n++ ) {
				$total_count = $group[1];
				$data_count = $group[2];
				$block = array_slice( $data, $offset, $data_count );
				$offset += $data_count;
				$ecc_count = $total_count - $data_count;
				$blocks[] = $block;
				$ecc_blocks[] = $this->reed_solomon_remainder( $block, $ecc_count );
			}
		}

		$result = array();
		$max_data = max( array_map( 'count', $blocks ) );
		for ( $i = 0; $i < $max_data; $i++ ) {
			foreach ( $blocks as $block ) {
				if ( isset( $block[ $i ] ) ) {
					$result[] = $block[ $i ];
				}
			}
		}
		$max_ecc = max( array_map( 'count', $ecc_blocks ) );
		for ( $i = 0; $i < $max_ecc; $i++ ) {
			foreach ( $ecc_blocks as $block ) {
				if ( isset( $block[ $i ] ) ) {
					$result[] = $block[ $i ];
				}
			}
		}
		return $result;
	}

	/**
	 * @param list<int> $data Data block.
	 * @return list<int>
	 */
	private function reed_solomon_remainder( array $data, int $degree ): array {
		$divisor = array_fill( 0, $degree, 0 );
		$divisor[ $degree - 1 ] = 1;
		$root = 1;
		for ( $i = 0; $i < $degree; $i++ ) {
			for ( $j = 0; $j < $degree; $j++ ) {
				$divisor[ $j ] = $this->gf_multiply( $divisor[ $j ], $root );
				if ( $j + 1 < $degree ) {
					$divisor[ $j ] ^= $divisor[ $j + 1 ];
				}
			}
			$root = $this->gf_multiply( $root, 0x02 );
		}

		$result = array_fill( 0, $degree, 0 );
		foreach ( $data as $byte ) {
			$factor = $byte ^ $result[0];
			array_shift( $result );
			$result[] = 0;
			for ( $i = 0; $i < $degree; $i++ ) {
				$result[ $i ] ^= $this->gf_multiply( $divisor[ $i ], $factor );
			}
		}
		return $result;
	}

	private function gf_multiply( int $x, int $y ): int {
		$z = 0;
		for ( $i = 7; $i >= 0; $i-- ) {
			$z = ( $z << 1 ) ^ ( ( ( $z >> 7 ) & 1 ) * 0x11D );
			$z ^= ( ( $y >> $i ) & 1 ) * $x;
		}
		return $z & 0xFF;
	}

	/**
	 * @param array<int,array<int,bool>> $modules Matrix.
	 * @param array<int,array<int,bool>> $function Function mask.
	 */
	private function draw_function_patterns( array &$modules, array &$function, int $version ): void {
		$size = count( $modules );

		$this->draw_finder( $modules, $function, 3, 3 );
		$this->draw_finder( $modules, $function, $size - 4, 3 );
		$this->draw_finder( $modules, $function, 3, $size - 4 );

		$positions = self::ALIGNMENT[ $version ];
		foreach ( $positions as $x ) {
			foreach ( $positions as $y ) {
				if ( $function[ $y ][ $x ] ) {
					continue;
				}
				$this->draw_alignment( $modules, $function, $x, $y );
			}
		}

		for ( $i = 8; $i < $size - 8; $i++ ) {
			if ( ! $function[ $i ][6] ) {
				$this->set_function( $modules, $function, 6, $i, 0 === $i % 2 );
			}
			if ( ! $function[6][ $i ] ) {
				$this->set_function( $modules, $function, $i, 6, 0 === $i % 2 );
			}
		}

		if ( $version >= 7 ) {
			$this->draw_version( $modules, $function, $version );
		}
	}

	/**
	 * @param array<int,array<int,bool>> $modules Matrix.
	 * @param array<int,array<int,bool>> $function Function mask.
	 */
	private function draw_finder( array &$modules, array &$function, int $cx, int $cy ): void {
		$size = count( $modules );
		for ( $dy = -4; $dy <= 4; $dy++ ) {
			for ( $dx = -4; $dx <= 4; $dx++ ) {
				$x = $cx + $dx;
				$y = $cy + $dy;
				if ( $x < 0 || $x >= $size || $y < 0 || $y >= $size ) {
					continue;
				}
				$dist = max( abs( $dx ), abs( $dy ) );
				$this->set_function( $modules, $function, $x, $y, 2 !== $dist && 4 !== $dist );
			}
		}
	}

	/**
	 * @param array<int,array<int,bool>> $modules Matrix.
	 * @param array<int,array<int,bool>> $function Function mask.
	 */
	private function draw_alignment( array &$modules, array &$function, int $cx, int $cy ): void {
		for ( $dy = -2; $dy <= 2; $dy++ ) {
			for ( $dx = -2; $dx <= 2; $dx++ ) {
				$this->set_function( $modules, $function, $cx + $dx, $cy + $dy, 1 !== max( abs( $dx ), abs( $dy ) ) );
			}
		}
	}

	/**
	 * @param array<int,array<int,bool>> $modules Matrix.
	 * @param array<int,array<int,bool>> $function Function mask.
	 */
	private function draw_version( array &$modules, array &$function, int $version ): void {
		$rem = $version;
		for ( $i = 0; $i < 12; $i++ ) {
			$rem = ( $rem << 1 ) ^ ( ( ( $rem >> 11 ) & 1 ) * 0x1F25 );
		}
		$bits = ( $version << 12 ) | $rem;
		$size = count( $modules );
		for ( $i = 0; $i < 18; $i++ ) {
			$bit = 0 !== ( ( $bits >> $i ) & 1 );
			$a = $size - 11 + ( $i % 3 );
			$b = intdiv( $i, 3 );
			$this->set_function( $modules, $function, $a, $b, $bit );
			$this->set_function( $modules, $function, $b, $a, $bit );
		}
	}

	/**
	 * @param array<int,array<int,bool>> $modules Matrix.
	 * @param array<int,array<int,bool>> $function Function mask.
	 */
	private function draw_format_bits( array &$modules, array &$function, int $mask ): void {
		$data = $mask; // Error correction level M has format bits 00.
		$rem = $data;
		for ( $i = 0; $i < 10; $i++ ) {
			$rem = ( $rem << 1 ) ^ ( ( ( $rem >> 9 ) & 1 ) * 0x537 );
		}
		$bits = ( ( $data << 10 ) | $rem ) ^ 0x5412;
		$size = count( $modules );

		for ( $i = 0; $i <= 5; $i++ ) {
			$this->set_function( $modules, $function, 8, $i, $this->bit( $bits, $i ) );
		}
		$this->set_function( $modules, $function, 8, 7, $this->bit( $bits, 6 ) );
		$this->set_function( $modules, $function, 8, 8, $this->bit( $bits, 7 ) );
		$this->set_function( $modules, $function, 7, 8, $this->bit( $bits, 8 ) );
		for ( $i = 9; $i < 15; $i++ ) {
			$this->set_function( $modules, $function, 14 - $i, 8, $this->bit( $bits, $i ) );
		}

		for ( $i = 0; $i < 8; $i++ ) {
			$this->set_function( $modules, $function, $size - 1 - $i, 8, $this->bit( $bits, $i ) );
		}
		for ( $i = 8; $i < 15; $i++ ) {
			$this->set_function( $modules, $function, 8, $size - 15 + $i, $this->bit( $bits, $i ) );
		}
		$this->set_function( $modules, $function, 8, $size - 8, true );
	}

	private function bit( int $value, int $index ): bool {
		return 0 !== ( ( $value >> $index ) & 1 );
	}

	/**
	 * @param array<int,array<int,bool>> $modules Matrix.
	 * @param array<int,array<int,bool>> $function Function mask.
	 * @param list<int>                  $codewords Codewords.
	 */
	private function draw_codewords( array &$modules, array $function, array $codewords, int $mask ): void {
		$bits = array();
		foreach ( $codewords as $byte ) {
			$this->append_bits( $bits, $byte, 8 );
		}
		$size = count( $modules );
		$bit_index = 0;
		$upward = true;

		for ( $right = $size - 1; $right >= 1; $right -= 2 ) {
			if ( 6 === $right ) {
				$right = 5;
			}
			for ( $vert = 0; $vert < $size; $vert++ ) {
				$y = $upward ? $size - 1 - $vert : $vert;
				for ( $j = 0; $j < 2; $j++ ) {
					$x = $right - $j;
					if ( $function[ $y ][ $x ] ) {
						continue;
					}
					$bit = $bit_index < count( $bits ) ? (bool) $bits[ $bit_index ] : false;
					$bit_index++;
					if ( $this->mask( $mask, $x, $y ) ) {
						$bit = ! $bit;
					}
					$modules[ $y ][ $x ] = $bit;
				}
			}
			$upward = ! $upward;
		}
	}

	private function mask( int $mask, int $x, int $y ): bool {
		return match ( $mask ) {
			0 => 0 === ( $x + $y ) % 2,
			1 => 0 === $y % 2,
			2 => 0 === $x % 3,
			3 => 0 === ( $x + $y ) % 3,
			4 => 0 === ( intdiv( $y, 2 ) + intdiv( $x, 3 ) ) % 2,
			5 => 0 === ( $x * $y ) % 2 + ( $x * $y ) % 3,
			6 => 0 === ( ( $x * $y ) % 2 + ( $x * $y ) % 3 ) % 2,
			7 => 0 === ( ( $x + $y ) % 2 + ( $x * $y ) % 3 ) % 2,
			default => throw new RuntimeException( 'Máscara QR no válida.' ),
		};
	}

	/**
	 * @param array<int,array<int,bool>> $modules Matrix.
	 * @param array<int,array<int,bool>> $function Function mask.
	 */
	private function set_function( array &$modules, array &$function, int $x, int $y, bool $dark ): void {
		$modules[ $y ][ $x ] = $dark;
		$function[ $y ][ $x ] = true;
	}

	/**
	 * ISO penalty scoring used to choose the most legible mask.
	 *
	 * @param array<int,array<int,bool>> $m Matrix.
	 */
	private function penalty( array $m ): int {
		$size = count( $m );
		$score = 0;
		for ( $y = 0; $y < $size; $y++ ) {
			$run_color = $m[ $y ][0];
			$run = 1;
			for ( $x = 1; $x < $size; $x++ ) {
				if ( $m[ $y ][ $x ] === $run_color ) {
					$run++;
					if ( 5 === $run ) {
						$score += 3;
					} elseif ( $run > 5 ) {
						$score++;
					}
				} else {
					$run_color = $m[ $y ][ $x ];
					$run = 1;
				}
			}
		}
		for ( $x = 0; $x < $size; $x++ ) {
			$run_color = $m[0][ $x ];
			$run = 1;
			for ( $y = 1; $y < $size; $y++ ) {
				if ( $m[ $y ][ $x ] === $run_color ) {
					$run++;
					if ( 5 === $run ) {
						$score += 3;
					} elseif ( $run > 5 ) {
						$score++;
					}
				} else {
					$run_color = $m[ $y ][ $x ];
					$run = 1;
				}
			}
		}

		for ( $y = 0; $y < $size - 1; $y++ ) {
			for ( $x = 0; $x < $size - 1; $x++ ) {
				$c = $m[ $y ][ $x ];
				if ( $m[ $y ][ $x + 1 ] === $c && $m[ $y + 1 ][ $x ] === $c && $m[ $y + 1 ][ $x + 1 ] === $c ) {
					$score += 3;
				}
			}
		}

		$pattern = array( true, false, true, true, true, false, true );
		for ( $y = 0; $y < $size; $y++ ) {
			for ( $x = 0; $x <= $size - 7; $x++ ) {
				if ( $this->matches_pattern( array_slice( $m[ $y ], $x, 7 ), $pattern ) ) {
					$left_white = $x >= 4 && ! array_filter( array_slice( $m[ $y ], $x - 4, 4 ) );
					$right_white = $x + 11 <= $size && ! array_filter( array_slice( $m[ $y ], $x + 7, 4 ) );
					if ( $left_white || $right_white ) {
						$score += 40;
					}
				}
			}
		}
		for ( $x = 0; $x < $size; $x++ ) {
			$column = array_column( $m, $x );
			for ( $y = 0; $y <= $size - 7; $y++ ) {
				if ( $this->matches_pattern( array_slice( $column, $y, 7 ), $pattern ) ) {
					$top_white = $y >= 4 && ! array_filter( array_slice( $column, $y - 4, 4 ) );
					$bottom_white = $y + 11 <= $size && ! array_filter( array_slice( $column, $y + 7, 4 ) );
					if ( $top_white || $bottom_white ) {
						$score += 40;
					}
				}
			}
		}

		$dark = 0;
		foreach ( $m as $row ) {
			foreach ( $row as $cell ) {
				$dark += $cell ? 1 : 0;
			}
		}
		$total = $size * $size;
		$score += intdiv( abs( $dark * 20 - $total * 10 ), $total ) * 10;
		return $score;
	}

	/**
	 * @param list<bool> $value Value.
	 * @param list<bool> $pattern Pattern.
	 */
	private function matches_pattern( array $value, array $pattern ): bool {
		return 0 === count( array_diff_assoc( $value, $pattern ) );
	}
}
