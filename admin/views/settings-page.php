<?php
/**
 * CookieFort settings page template.
 *
 * @package CookieFort
 *
 * @var array<string, mixed> $settings Plugin settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cookiefort_tracking_mode_label = '';

if ( 'ga4' === ( $settings['tracking_mode'] ?? '' ) ) {
	$cookiefort_tracking_mode_label = 'GA4';
} elseif ( 'gtm' === ( $settings['tracking_mode'] ?? '' ) ) {
	$cookiefort_tracking_mode_label = 'GTM';
}

$cookiefort_last_fetch_label = '';

if ( ! empty( $settings['last_fetch'] ) ) {
	$cookiefort_last_fetch_label = wp_date(
		get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
		(int) $settings['last_fetch']
	);
}

$cookiefort_is_configured = ! empty( $settings['property_id'] ) && ! empty( $settings['tracking_mode'] ) && empty( $settings['last_error'] );
$cookiefort_has_error     = ! empty( $settings['last_error'] );
?>
<div class="wrap cookiefort-admin">
	<?php // Anchor for WP core notice relocation (wp-admin/js/common.js). ?>
	<hr class="wp-header-end" />
	<header class="cookiefort-admin__header">
		<div class="cookiefort-admin__brand">
			<img
				class="cookiefort-admin__logo"
				src="<?php echo esc_url( COOKIEFORT_PLUGIN_URL . 'assets/images/logo.svg' ); ?>"
				alt="<?php esc_attr_e( 'CookieFort', 'cookiefort-consent-manager' ); ?>"
				width="180"
				height="41"
			/>
			<div class="cookiefort-admin__title-wrap">
				<p class="cookiefort-admin__eyebrow"><?php esc_html_e( 'WordPress plugin', 'cookiefort-consent-manager' ); ?></p>
				<h1 class="cookiefort-admin__title"><?php esc_html_e( 'Connect your site', 'cookiefort-consent-manager' ); ?></h1>
			</div>
		</div>
		<div class="cookiefort-admin__header-actions">
			<a
				class="cookiefort-btn cookiefort-btn--outline"
				href="https://cookiefort.com"
				target="_blank"
				rel="noopener noreferrer"
			>
				<?php esc_html_e( 'Open dashboard', 'cookiefort-consent-manager' ); ?>
			</a>
		</div>
		<p class="cookiefort-admin__intro">
			<?php
			echo wp_kses_post(
				sprintf(
					/* translators: %s: CookieFort marketing site URL */
					__( 'Enter your Property ID from <a href="%s" target="_blank" rel="noopener noreferrer">cookiefort.com</a> to install the consent widget and tracking snippets on your WordPress site.', 'cookiefort-consent-manager' ),
					'https://cookiefort.com'
				)
			);
			?>
		</p>
	</header>

	<div class="cookiefort-admin__grid">
		<section class="cookiefort-card">
			<h2 class="cookiefort-card__title"><?php esc_html_e( 'Configuration', 'cookiefort-consent-manager' ); ?></h2>
			<p class="cookiefort-card__subtitle">
				<?php esc_html_e( 'Your Property ID links this site to your CookieFort banner and tracking settings.', 'cookiefort-consent-manager' ); ?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'cookiefort_settings_group' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="cookiefort_property_id"><?php esc_html_e( 'Property ID', 'cookiefort-consent-manager' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								id="cookiefort_property_id"
								name="<?php echo esc_attr( CookieFort_Config::OPTION_KEY ); ?>[property_id]"
								value="<?php echo esc_attr( $settings['property_id'] ?? '' ); ?>"
								class="regular-text"
								placeholder="clxyz123abc456"
								autocomplete="off"
							/>
							<p class="description">
								<?php esc_html_e( 'Available in the CookieFort dashboard under “Install on website”.', 'cookiefort-consent-manager' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Widget', 'cookiefort-consent-manager' ); ?></th>
						<td>
							<label class="cookiefort-toggle" for="cookiefort_enabled">
								<input
									type="checkbox"
									id="cookiefort_enabled"
									name="<?php echo esc_attr( CookieFort_Config::OPTION_KEY ); ?>[enabled]"
									value="1"
									<?php checked( ! empty( $settings['enabled'] ) ); ?>
								/>
								<span class="cookiefort-toggle__label">
									<?php esc_html_e( 'Inject the CookieFort consent widget on the front-end', 'cookiefort-consent-manager' ); ?>
								</span>
							</label>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save changes', 'cookiefort-consent-manager' ), 'primary cookiefort-btn--primary', 'submit', false ); ?>
			</form>
		</section>

		<section class="cookiefort-card">
			<h2 class="cookiefort-card__title"><?php esc_html_e( 'Status', 'cookiefort-consent-manager' ); ?></h2>
			<p class="cookiefort-card__subtitle">
				<?php esc_html_e( 'Live configuration fetched from the CookieFort API.', 'cookiefort-consent-manager' ); ?>
			</p>

			<ul class="cookiefort-status-list">
				<li class="cookiefort-status-list__item">
					<span class="cookiefort-status-list__label"><?php esc_html_e( 'Property name', 'cookiefort-consent-manager' ); ?></span>
					<span class="cookiefort-status-list__value" id="cookiefort-status-property-name">
						<?php echo esc_html( $settings['property_name'] ?: '—' ); ?>
					</span>
				</li>
				<li class="cookiefort-status-list__item">
					<span class="cookiefort-status-list__label"><?php esc_html_e( 'Tracking mode', 'cookiefort-consent-manager' ); ?></span>
					<span class="cookiefort-status-list__value" id="cookiefort-status-tracking-mode">
						<?php if ( $cookiefort_tracking_mode_label ) : ?>
							<span class="cookiefort-badge cookiefort-badge--mode"><?php echo esc_html( $cookiefort_tracking_mode_label ); ?></span>
						<?php else : ?>
							—
						<?php endif; ?>
					</span>
				</li>
				<li class="cookiefort-status-list__item">
					<span class="cookiefort-status-list__label"><?php esc_html_e( 'Tracking ID', 'cookiefort-consent-manager' ); ?></span>
					<span class="cookiefort-status-list__value" id="cookiefort-status-tracking-id">
						<?php echo esc_html( $settings['tracking_id'] ?: '—' ); ?>
					</span>
				</li>
				<li class="cookiefort-status-list__item">
					<span class="cookiefort-status-list__label"><?php esc_html_e( 'Last verified', 'cookiefort-consent-manager' ); ?></span>
					<span class="cookiefort-status-list__value" id="cookiefort-status-last-fetch">
						<?php echo esc_html( $cookiefort_last_fetch_label ?: '—' ); ?>
					</span>
				</li>
				<li class="cookiefort-status-list__item">
					<span class="cookiefort-status-list__label"><?php esc_html_e( 'Connection', 'cookiefort-consent-manager' ); ?></span>
					<span class="cookiefort-status-list__value" id="cookiefort-status-message">
						<?php if ( $cookiefort_has_error ) : ?>
							<span class="cookiefort-badge cookiefort-badge--error">
								<?php echo esc_html( $settings['last_error'] ); ?>
							</span>
						<?php elseif ( $cookiefort_is_configured ) : ?>
							<span class="cookiefort-badge cookiefort-badge--ok">
								<?php esc_html_e( 'Configuration loaded', 'cookiefort-consent-manager' ); ?>
							</span>
						<?php else : ?>
							<span class="cookiefort-badge cookiefort-badge--neutral">
								<?php esc_html_e( 'Not configured yet', 'cookiefort-consent-manager' ); ?>
							</span>
						<?php endif; ?>
					</span>
				</li>
			</ul>

			<div class="cookiefort-card__actions">
				<button type="button" class="button button-secondary cookiefort-btn--secondary" id="cookiefort-verify-button">
					<?php esc_html_e( 'Verify configuration', 'cookiefort-consent-manager' ); ?>
				</button>
				<span class="cookiefort-verify-feedback" id="cookiefort-verify-feedback" aria-live="polite"></span>
			</div>
		</section>
	</div>

	<footer class="cookiefort-admin__footer">
		<?php
		echo wp_kses_post(
			sprintf(
				/* translators: %s: CookieFort website URL */
				__( 'CMP RGPD made in France — <a href="%s" target="_blank" rel="noopener noreferrer">cookiefort.com</a>', 'cookiefort-consent-manager' ),
				'https://cookiefort.com'
			)
		);
		?>
	</footer>
</div>
