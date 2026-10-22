<?php
/**
 * CookieFort welcome page (no Property ID yet).
 *
 * @package CookieFort
 *
 * @var array<string, mixed> $settings Plugin settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap cookiefort-admin cookiefort-admin--welcome">
	<?php // Anchor for WP core notice relocation (wp-admin/js/common.js). ?>
	<hr class="wp-header-end" />
	<header class="cookiefort-welcome__hero">
		<img
			class="cookiefort-admin__logo"
			src="<?php echo esc_url( COOKIEFORT_PLUGIN_URL . 'assets/images/logo.svg' ); ?>"
			alt="<?php esc_attr_e( 'CookieFort', 'cookiefort-consent-manager' ); ?>"
			width="180"
			height="41"
		/>
		<p class="cookiefort-admin__eyebrow"><?php esc_html_e( 'WordPress plugin', 'cookiefort-consent-manager' ); ?></p>
		<h1 class="cookiefort-welcome__title"><?php esc_html_e( 'Get started with CookieFort', 'cookiefort-consent-manager' ); ?></h1>
		<p class="cookiefort-welcome__lead">
			<?php esc_html_e( 'CookieFort is the simple CMP for marketing teams who want to stay compliant without sacrificing conversions.', 'cookiefort-consent-manager' ); ?>
		</p>
		<p class="cookiefort-welcome__copy">
			<?php esc_html_e( 'Configure your banner, GTM or GA4, and ad pixels on cookiefort.com — then paste your Property ID here. The plugin injects the consent widget automatically. No snippet to copy by hand.', 'cookiefort-consent-manager' ); ?>
		</p>
		<div class="cookiefort-welcome__cta-group">
			<a
				class="cookiefort-btn cookiefort-btn--primary"
				href="https://cookiefort.com/pricing"
				target="_blank"
				rel="noopener noreferrer"
			>
				<?php esc_html_e( 'View plans & start free trial', 'cookiefort-consent-manager' ); ?>
			</a>
			<a
				class="cookiefort-btn cookiefort-btn--outline"
				href="https://cookiefort.com"
				target="_blank"
				rel="noopener noreferrer"
			>
				<?php esc_html_e( 'Open dashboard', 'cookiefort-consent-manager' ); ?>
			</a>
		</div>
		<p class="cookiefort-welcome__trial-note">
			<?php esc_html_e( '7-day free trial on all plans. One subscription = one site.', 'cookiefort-consent-manager' ); ?>
		</p>
	</header>

	<section class="cookiefort-card cookiefort-welcome__connect">
		<h2 class="cookiefort-card__title"><?php esc_html_e( 'Already have a Property ID?', 'cookiefort-consent-manager' ); ?></h2>
		<p class="cookiefort-card__subtitle">
			<?php esc_html_e( 'Paste it below to connect this WordPress site to your CookieFort configuration.', 'cookiefort-consent-manager' ); ?>
		</p>

		<form method="post" action="options.php" class="cookiefort-welcome__form">
			<?php settings_fields( 'cookiefort_settings_group' ); ?>
			<input
				type="hidden"
				name="<?php echo esc_attr( CookieFort_Config::OPTION_KEY ); ?>[enabled]"
				value="1"
			/>

			<label class="screen-reader-text" for="cookiefort_property_id">
				<?php esc_html_e( 'Property ID', 'cookiefort-consent-manager' ); ?>
			</label>
			<input
				type="text"
				id="cookiefort_property_id"
				name="<?php echo esc_attr( CookieFort_Config::OPTION_KEY ); ?>[property_id]"
				value=""
				class="regular-text"
				placeholder="clxyz123abc456"
				autocomplete="off"
			/>
			<p class="description">
				<?php esc_html_e( 'Available in the CookieFort dashboard under “Install on website”.', 'cookiefort-consent-manager' ); ?>
			</p>

			<?php submit_button( __( 'Connect site', 'cookiefort-consent-manager' ), 'primary cookiefort-btn--primary', 'submit', false ); ?>
		</form>
	</section>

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
