<?php
/**
 * Shared Documents admin components.
 *
 * @package Digitalizat360\POSToolkit\UI
 */

namespace Digitalizat360\UI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small server-rendered component library used by Documents screens.
 */
final class ToolkitComponents {

	public static function page_open( string $modifier = '' ): void {
		$classes = trim( 'd360-page-container ' . sanitize_html_class( $modifier ) );
		printf( '<div class="wrap %s">', esc_attr( $classes ) );
	}

	public static function page_close(): void {
		echo '</div>';
	}

	public static function module_header(
		string $eyebrow,
		string $title,
		string $description,
		string $badge = ''
	): void {
		$edition_class = '';
		if ( in_array( strtoupper( $badge ), array( 'LITE', 'PRO' ), true ) ) {
			$edition_class = ' d360-badge--edition-' . strtolower( $badge );
		}
		?>
		<header class="d360-module-header">
			<div class="d360-module-header__content">
				<p class="d360-module-header__eyebrow"><?php echo esc_html( $eyebrow ); ?></p>
				<div class="d360-module-header__title-row">
					<h1 class="d360-module-header__title"><?php echo esc_html( $title ); ?></h1>
					<?php if ( '' !== $badge ) : ?>
						<span class="d360-badge d360-badge--brand<?php echo esc_attr( $edition_class ); ?>"><?php echo esc_html( $badge ); ?></span>
					<?php endif; ?>
				</div>
				<p class="d360-module-header__description"><?php echo esc_html( $description ); ?></p>
			</div>
		</header>
		<?php
	}

	/**
	 * @param array<int,array<string,string>> $metrics Metric definitions.
	 */
	public static function metric_grid( array $metrics ): void {
		echo '<section class="d360-responsive-grid d360-responsive-grid--metrics" aria-label="' . esc_attr__( 'Summary', 'd360-pos-documents' ) . '">';
		foreach ( $metrics as $metric ) {
			self::metric_card(
				(string) ( $metric['id'] ?? '' ),
				(string) ( $metric['label'] ?? '' ),
				(string) ( $metric['value'] ?? '—' ),
				(string) ( $metric['help'] ?? '' )
			);
		}
		echo '</section>';
	}

	public static function metric_card( string $id, string $label, string $value, string $help = '' ): void {
		?>
		<article class="d360-card d360-metric-card">
			<span class="d360-metric-card__label"><?php echo esc_html( $label ); ?></span>
			<strong id="<?php echo esc_attr( $id ); ?>" class="d360-metric-card__value"><?php echo esc_html( $value ); ?></strong>
			<?php if ( '' !== $help ) : ?>
				<span class="d360-metric-card__help"><?php echo esc_html( $help ); ?></span>
			<?php endif; ?>
		</article>
		<?php
	}

	public static function section_header( string $title, string $description = '' ): void {
		?>
		<div class="d360-section-header">
			<div>
				<h2 class="d360-section-header__title"><?php echo esc_html( $title ); ?></h2>
				<?php if ( '' !== $description ) : ?>
					<p class="d360-section-header__description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	public static function status_card(
		string $label,
		string $status,
		string $value,
		string $description
	): void {
		$status = in_array( $status, array( 'good', 'warning', 'error', 'info' ), true ) ? $status : 'info';
		$labels = array(
			'good'    => __( 'OK', 'd360-pos-documents' ),
			'warning' => __( 'Warning', 'd360-pos-documents' ),
			'error'   => __( 'Error', 'd360-pos-documents' ),
			'info'    => __( 'Info', 'd360-pos-documents' ),
		);
		$badge_class = array(
			'good'    => 'success',
			'warning' => 'warning',
			'error'   => 'danger',
			'info'    => 'neutral',
		)[ $status ];
		?>
		<article class="d360-card d360-status-card d360-status-card--<?php echo esc_attr( $status ); ?>">
			<div class="d360-status-card__header">
				<strong class="d360-status-card__label"><?php echo esc_html( $label ); ?></strong>
				<span class="d360-badge d360-badge--<?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( $labels[ $status ] ); ?></span>
			</div>
			<span class="d360-status-card__value"><?php echo esc_html( $value ); ?></span>
			<p class="d360-status-card__description"><?php echo esc_html( $description ); ?></p>
		</article>
		<?php
	}

	public static function quick_action_card(
		string $title,
		string $description,
		string $url,
		string $action_label
	): void {
		?>
		<article class="d360-card d360-quick-action-card">
			<div>
				<strong class="d360-quick-action-card__title"><?php echo esc_html( $title ); ?></strong>
				<p class="d360-quick-action-card__description"><?php echo esc_html( $description ); ?></p>
			</div>
			<a class="button d360-button d360-button--secondary" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $action_label ); ?></a>
		</article>
		<?php
	}

	public static function help_panel( string $title, string $message ): void {
		?>
		<aside class="d360-card d360-help-panel">
			<strong class="d360-help-panel__title"><?php echo esc_html( $title ); ?></strong>
			<p class="d360-help-panel__message"><?php echo esc_html( $message ); ?></p>
		</aside>
		<?php
	}

	public static function notification_banner( string $status, string $message ): void {
		$status = in_array( $status, array( 'warning', 'error', 'success' ), true ) ? $status : 'warning';
		?>
		<div class="d360-notification d360-notification--<?php echo esc_attr( $status ); ?> d360-notification--wide" role="status">
			<?php echo esc_html( $message ); ?>
		</div>
		<?php
	}

	public static function info_banner( string $title, string $message ): void {
		?>
		<aside class="d360-info-banner" role="note">
			<span class="d360-info-banner__icon" aria-hidden="true">i</span>
			<div>
				<strong class="d360-info-banner__title"><?php echo esc_html( $title ); ?></strong>
				<p class="d360-info-banner__message"><?php echo esc_html( $message ); ?></p>
			</div>
		</aside>
		<?php
	}

	public static function settings_card_open( string $title, string $description = '' ): void {
		?>
		<article class="d360-card d360-settings-card">
			<header class="d360-settings-card__header">
				<strong class="d360-settings-card__title"><?php echo esc_html( $title ); ?></strong>
				<?php if ( '' !== $description ) : ?>
					<p class="d360-settings-card__description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</header>
			<div class="d360-settings-card__body">
		<?php
	}

	public static function settings_card_close(): void {
		echo '</div></article>';
	}

	public static function action_toolbar( string $primary_label ): void {
		?>
		<div class="d360-action-toolbar d360-action-toolbar--footer">
			<button type="submit" class="button button-primary d360-button d360-button--primary"><?php echo esc_html( $primary_label ); ?></button>
		</div>
		<?php
	}

	public static function empty_state( string $id, string $title, string $message ): void {
		?>
		<div id="<?php echo esc_attr( $id ); ?>" class="d360-empty-state" hidden>
			<span class="d360-empty-state__icon" aria-hidden="true">📄</span>
			<h2 class="d360-empty-state__title"><?php echo esc_html( $title ); ?></h2>
			<p class="d360-empty-state__message"><?php echo esc_html( $message ); ?></p>
		</div>
		<?php
	}
}
