<?php
/**
 * Markup > Settings: the colors of comment mode on the page.
 *
 * Accent: the hover and selected outlines, the active Comment button, quote bars and focus rings.
 * Button: the Comment button's background. Button text: its text. Applied as CSS custom properties
 * (--em-accent, --em-button, --em-button-text) on the page script's stylesheet.
 *
 * @package EasyMarkup
 */

defined( 'ABSPATH' ) || exit;

const EASY_MARKUP_COLOR_DEFAULTS = array(
	'accent'      => '#2271b1',
	'button'      => '#1d2327',
	'button_text' => '#ffffff',
);

/**
 * The colors in use: saved ones, with the defaults for any not set.
 *
 * @return array accent, button, button_text (hex).
 */
function easy_markup_colors(): array {
	$saved = get_option( 'easy_markup_colors', array() );
	$out   = EASY_MARKUP_COLOR_DEFAULTS;
	foreach ( $out as $key => $default ) {
		$value = is_array( $saved ) && isset( $saved[ $key ] ) ? sanitize_hex_color( $saved[ $key ] ) : '';
		if ( $value ) {
			$out[ $key ] = $value;
		}
	}
	return $out;
}

/**
 * The CSS that sets the colors.
 *
 * @return string
 */
function easy_markup_colors_css(): string {
	$c = easy_markup_colors();
	return sprintf( ':root{--em-accent:%s;--em-button:%s;--em-button-text:%s}', $c['accent'], $c['button'], $c['button_text'] );
}

/**
 * Keep only valid hex colors; an empty field goes back to the default.
 *
 * @param mixed $input The submitted colors.
 * @return array
 */
function easy_markup_sanitize_colors( $input ): array {
	$out = array();
	foreach ( array_keys( EASY_MARKUP_COLOR_DEFAULTS ) as $key ) {
		$value = is_array( $input ) && isset( $input[ $key ] ) ? sanitize_hex_color( trim( (string) $input[ $key ] ) ) : '';
		if ( $value ) {
			$out[ $key ] = $value;
		}
	}
	return $out;
}

add_action(
	'admin_init',
	function () {
		register_setting(
			'easy_markup',
			'easy_markup_colors',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'easy_markup_sanitize_colors',
				'default'           => array(),
			)
		);
		register_setting(
			'easy_markup',
			'easy_markup_snapshots',
			array(
				'type'              => 'string',
				'sanitize_callback' => fn( $v ) => '1' === (string) $v ? '1' : '0',
				'default'           => '1',
			)
		);
		register_setting(
			'easy_markup',
			'easy_markup_notify',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'easy_markup_sanitize_notify',
				'default'           => array(),
			)
		);
	}
);

// Settings sit under the Markup menu (inc/admin.php), after Comments. Admins only.
add_action(
	'admin_menu',
	function () {
		$hook = add_submenu_page(
			'easy-markup',
			__( 'Easy Markup settings', 'easy-markup' ),
			__( 'Settings', 'easy-markup' ),
			'manage_options',
			'easy-markup-settings',
			'easy_markup_settings_page'
		);
		if ( $hook ) {
			add_action(
				'admin_enqueue_scripts',
				function ( $current ) use ( $hook ) {
					if ( $hook !== $current ) {
						return;
					}
					wp_enqueue_style( 'wp-color-picker' );
					wp_enqueue_script( 'wp-color-picker' );
					wp_add_inline_script( 'wp-color-picker', 'jQuery(function($){$(".easy-markup-color").wpColorPicker();});' );
				}
			);
		}
	},
	20
);

// The page used to be under Settings; send old links and bookmarks to the new place.
add_action(
	'admin_init',
	function () {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which page was asked for.
		if ( 'options-general.php' === $pagenow && isset( $_GET['page'] ) && 'easy-markup-settings' === $_GET['page'] ) {
			wp_safe_redirect( easy_markup_settings_url() );
			exit;
		}
	}
);

/**
 * The settings page address.
 *
 * @return string
 */
function easy_markup_settings_url(): string {
	return admin_url( 'admin.php?page=easy-markup-settings' );
}

add_filter(
	'plugin_action_links_' . plugin_basename( EASY_MARKUP_FILE ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( easy_markup_settings_url() ) . '">' . esc_html__( 'Settings', 'easy-markup' ) . '</a>' );
		return $links;
	}
);

/**
 * The settings page.
 *
 * @return void
 */
function easy_markup_settings_page(): void {
	$colors = easy_markup_colors();
	$fields = array(
		'accent'      => array( __( 'Accent', 'easy-markup' ), __( 'Outlines on the block under the pointer and the chosen block, the Comment button while comment mode is on, quote bars and focus rings.', 'easy-markup' ) ),
		'button'      => array( __( 'Button', 'easy-markup' ), __( 'The Comment button and the Send button.', 'easy-markup' ) ),
		'button_text' => array( __( 'Button text', 'easy-markup' ), __( 'Text on those buttons. Keep it readable against both colors above.', 'easy-markup' ) ),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Easy Markup settings', 'easy-markup' ); ?></h1>
		<?php settings_errors(); // WordPress prints these itself only on screens under Settings. ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'easy_markup' ); ?>
			<h2><?php esc_html_e( 'Colors', 'easy-markup' ); ?></h2>
			<p><?php esc_html_e( 'Colors of comment mode on your pages. Clear a color to go back to the default.', 'easy-markup' ); ?></p>
			<table class="form-table" role="presentation">
				<?php foreach ( $fields as $key => $field ) : ?>
					<tr>
						<th scope="row"><label for="easy-markup-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] ); ?></label></th>
						<td>
							<input type="text" class="easy-markup-color" id="easy-markup-<?php echo esc_attr( $key ); ?>" name="easy_markup_colors[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $colors[ $key ] ); ?>" data-default-color="<?php echo esc_attr( EASY_MARKUP_COLOR_DEFAULTS[ $key ] ); ?>">
							<p class="description"><?php echo esc_html( $field[1] ); ?></p>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<h2><?php esc_html_e( 'Snapshots', 'easy-markup' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Page snapshots', 'easy-markup' ); ?></th>
					<td>
						<input type="hidden" name="easy_markup_snapshots" value="0">
						<label for="easy-markup-snapshots">
							<input type="checkbox" id="easy-markup-snapshots" name="easy_markup_snapshots" value="1" <?php checked( easy_markup_snapshots_on() ); ?>>
							<?php esc_html_e( 'Save a picture of the page with each comment left on it', 'easy-markup' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Shows the whole page as it looked when the comment was written, with the block outlined, even after the page changes. Only editors and admins can see snapshots. Comments added in the editor sidebar have none.', 'easy-markup' ); ?></p>
					</td>
				</tr>
			</table>
			<?php $notify = easy_markup_notify_settings(); ?>
			<h2><?php esc_html_e( 'Emails', 'easy-markup' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Email on mentions', 'easy-markup' ); ?></th>
					<td>
						<input type="hidden" name="easy_markup_notify[mentions]" value="0">
						<label for="easy-markup-notify-mentions">
							<input type="checkbox" id="easy-markup-notify-mentions" name="easy_markup_notify[mentions]" value="1" <?php checked( $notify['mentions'] ); ?>>
							<?php esc_html_e( 'Email people when a comment mentions them', 'easy-markup' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Editors and admins can mention each other by handle (an at sign and the part of the person\'s email address before the at sign). When this is off, the comment box offers no one to mention and nobody gets an email.', 'easy-markup' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Email on guest comments', 'easy-markup' ); ?></th>
					<td>
						<label for="easy-markup-notify-guests">
							<input type="checkbox" id="easy-markup-notify-guests" name="easy_markup_notify[guests]" value="1" <?php checked( $notify['guests'] ); ?>>
							<?php esc_html_e( 'Send an email when a guest comments', 'easy-markup' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Each time someone comments through a review link, to the addresses below. Comments from editors and admins don\'t send these.', 'easy-markup' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="easy-markup-notify-emails"><?php esc_html_e( 'Send to', 'easy-markup' ); ?></label></th>
					<td>
						<textarea id="easy-markup-notify-emails" name="easy_markup_notify[emails]" rows="3" class="large-text code" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>"><?php echo esc_textarea( implode( "\n", $notify['emails'] ) ); ?></textarea>
						<p class="description">
							<?php
							/* translators: %d: the most addresses. */
							echo esc_html( sprintf( __( 'One address per line, or separated by commas. Up to %d.', 'easy-markup' ), EASY_MARKUP_NOTIFY_MAX ) );
							?>
						</p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
