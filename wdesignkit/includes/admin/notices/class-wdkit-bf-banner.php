<?php
/**
 * Exit if accessed directly.
 *
 * @link       https://posimyth.com/
 * @since      2.8.2
 *
 * @package    Wdesignkit
 * @subpackage Wdesignkit/Notices
 * */

/**
 * Exit if accessed directly.
 * */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wdkit_Blackfriday_Banner' ) ) {

	/**
	 * This class used for Black Friday banner display
	 *
	 * @since 2.8.2
	 */
	class Wdkit_Blackfriday_Banner {

		/**
		 * Option that remembers the dismiss.
		 *
		 * Campaign-scoped on purpose: the Black Friday 2026 banner used
		 * wdkit_bf2026_notice_dismissed, and reusing it would hide this Cyber Monday
		 * banner from everyone who closed the Black Friday one.
		 *
		 * @since 2.8.2
		 * @var string
		 */
		const DISMISS_OPTION = 'wdkit_cm2026_notice_dismissed';

		/**
		 * Instance
		 *
		 * @since 2.8.2
		 * @var instance of the class.
		 */
		private static $instance = null;

		/**
		 * Instance
		 *
		 * Ensures only one instance of the class is loaded or can be loaded.
		 *
		 * @since 2.8.2
		 * @return instance of the class.
		 */
		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * Constructor
		 *
		 * @since 2.8.2
		 * @access public
		 */
		public function __construct() {

			/** WDKIT Black Friday Banner */
			if ( ! get_option( self::DISMISS_OPTION ) ) {
				add_action( 'admin_notices', array( $this, 'wdkit_bf_sale_banner' ) );
			}

			/** WDKIT Black Friday Banner Close */
			add_action( 'wp_ajax_wdkit_blackfriday_dismiss_notice', array( $this, 'wdkit_blackfriday_dismiss_notice' ) );
		}

		/**
		 * Check if user has pro license or white label plugin_news hidden
		 *
		 * @since 2.8.2
		 * @return bool
		 */
		private function wdkit_has_pro_license() {
			// White label active (a custom plugin name is saved), or its plugin news hidden:
			// a WDesignKit-branded sale banner would undo the white label.
			$white_label = get_option( 'wkit_white_label', false );
			if ( ! empty( $white_label ) && is_array( $white_label ) ) {
				if ( ! empty( $white_label['plugin_name'] ) || ! empty( $white_label['plugin_news'] ) ) {
					return true;
				}
			}

			// Check for WDesignKit Pro license.
			$wdkit_licence = get_option( 'wdkit_licence_data' );
			if ( ! empty( $wdkit_licence ) && is_array( $wdkit_licence ) ) {
				if ( ! empty( $wdkit_licence['license'] ) && 'valid' === $wdkit_licence['license'] ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Black Friday offer Banner
		 *
		 * @since 2.8.2
		 */
		public function wdkit_bf_sale_banner() {
			$nonce  = wp_create_nonce( 'wdkit-blackfriday-banner' );
			$screen = get_current_screen();
			if ( ! $screen ) {
				return;
			}

			// Check if user has pro license - don't show banner to pro users.
			if ( $this->wdkit_has_pro_license() ) {
				return;
			}

			// The block editor hides admin notices, so printing one there only adds hidden markup.
			if ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
				return;
			}

			$allowed_parents = array( 'index', 'elementor', 'themes', 'edit', 'plugins' );

			// WDesignKit's own page (menu slug wdesign-kit), once onboarding is finished.
			if ( get_option( 'wkit_onbording_end' ) ) {
				$allowed_parents[] = 'wdesign-kit';
			}

			$parent_base = ! empty( $screen->parent_base ) && in_array( $screen->parent_base, $allowed_parents, true );

			if ( ! $parent_base ) {
				return;
			}

			// The pricing page carries the per-plan sale coupons in its Buy links.
			$btn_link = 'https://wdesignkit.com/pricing/?utm_source=wpbackend&utm_medium=admin&utm_campaign=pluginpage';
			$btn_text = __( 'Upgrade Now', 'wdesignkit' );

			// Free user (no license data).
			$notice_text = __( 'WDesignKit Cyber Monday Sale is Live - Get Up to 40% OFF on Pro Plans', 'wdesignkit' );
			$desc_text   = __( 'Upgrade now to WDesignKit Pro for AI Templates, AI Widget Builder, MCP Workflows and much more at an unbeatable price.', 'wdesignkit' );
			$bullets     = array(
				__( 'Elementor & Gutenberg Templates', 'wdesignkit' ),
				__( '220+ Widgets Library', 'wdesignkit' ),
				__( 'AI Widget Builder & MCP Workflows', 'wdesignkit' ),
				__( '1-Click Widget Converter', 'wdesignkit' ),
			);

			// License data present (expired or invalid: valid licenses never reach here).
			$license_data = get_option( 'wdkit_licence_data' );
			if ( ! empty( $license_data ) && is_array( $license_data ) ) {
				$notice_text = __( 'Unlimited Websites at 40% OFF this Cyber Monday', 'wdesignkit' );
				$desc_text   = __( 'Your WDesignKit license has expired or is invalid. Upgrade to get unlimited websites, White Label and the full WDesignKit toolkit.', 'wdesignkit' );
				$bullets     = array(
					__( 'Build Unlimited Client Websites', 'wdesignkit' ),
					__( 'White Label Under Your Own Brand', 'wdesignkit' ),
					__( 'AI Widget Builder & MCP Workflows', 'wdesignkit' ),
					__( 'Full Premium Template & Widget Library', 'wdesignkit' ),
				);
			}

			$bullet_html = '';
			foreach ( $bullets as $bullet ) {
				$bullet_html .= '<li>' . esc_html( $bullet ) . '</li>';
			}

			// Styles go out before the markup: printed after it, the browser can paint the
			// banner with the default .notice/ul/.button styles first and then snap to size.
			echo '<style>
				.notice.wdkit-bf-banner{border:1px solid #C3C4C7;border-left:6px solid #4A9FE8;padding:0;}
				.js .notice.wdkit-bf-banner:not(.wdkit-bf-ready){display:none;}
				.notice.wdkit-bf-banner.wdkit-bf-ready{display:block!important;}
				.notice.wdkit-bf-banner .wdkit-bf-inner{display:flex;align-items:center;column-gap:32px;row-gap:16px;padding:20px 48px 20px 32px;}
				.notice.wdkit-bf-banner .wdkit-bf-img{flex-shrink:0;width:134px;height:134px;max-width:134px;border-radius:6px;}
				.notice.wdkit-bf-banner .wdkit-bf-content{display:block;color:#1D2327;}
				.notice.wdkit-bf-banner .wdkit-bf-title{margin:0 0 10px;font-size:16px;font-weight:600;line-height:1.4;color:#1D2327;}
				.notice.wdkit-bf-banner .wdkit-bf-desc{margin:0 0 8px;font-size:13px;line-height:1.5;color:#50575E;}
				.notice.wdkit-bf-banner .wdkit-bf-list{display:flex;flex-wrap:wrap;column-gap:28px;row-gap:4px;margin:0 0 14px;padding:0;list-style:none;}
				.notice.wdkit-bf-banner .wdkit-bf-list li{margin:0;font-size:13px;line-height:1.5;color:#1D2327;}
				.notice.wdkit-bf-banner .wdkit-bf-list li:before{content:"\2022";margin-right:6px;}
				.notice.wdkit-bf-banner .wdkit-bf-btn{display:flex;flex-wrap:wrap;gap:10px;}
				.notice.wdkit-bf-banner a.button.wdkit-deal-btn{display:inline-block;text-decoration:none;min-height:0;line-height:16px;padding:8px 26px;font-size:13px;font-weight:500;color:#1D2327;background:#4FB4F3;border:1px solid #4FB4F3;border-radius:4px;box-shadow:none;}
				.notice.wdkit-bf-banner a.button.wdkit-deal-btn:hover,.notice.wdkit-bf-banner a.button.wdkit-deal-btn:focus{background:#2E9DE6;border-color:#2E9DE6;color:#1D2327;}
				@media (max-width:782px){.notice.wdkit-bf-banner .wdkit-bf-inner{flex-wrap:wrap;padding:16px 40px 16px 16px;}}
			</style>';

			echo '<div class="notice wdkit-notice-show wdkit-bf-banner is-dismissible">
				<div class="wdkit-bf-inner">
					<img class="wdkit-bf-img" width="134" height="134" src="' . esc_url( WDKIT_URL . 'assets/images/cm-banner.png' ) . '" alt="' . esc_attr__( 'Cyber Monday Sale', 'wdesignkit' ) . '" />
					<div class="wdkit-bf-content">
						<div class="wdkit-bf-title">' . esc_html( $notice_text ) . '</div>
						<div class="wdkit-bf-desc">' . esc_html( $desc_text ) . '</div>
						<ul class="wdkit-bf-list">' . wp_kses( $bullet_html, array( 'li' => array() ) ) . '</ul>
						<div class="wdkit-bf-btn">
							<a href="' . esc_url( $btn_link ) . '" class="button wdkit-deal-btn" target="_blank" rel="noopener noreferrer">' . esc_html( $btn_text ) . '</a>
						</div>
					</div>
				</div>
			</div>';
			?>
			<script>
				/*
				 * admin_notices prints above the page title, and common.js later moves every
				 * .notice below it (and wider, as it lands inside .wrap). On a 200px banner
				 * that move reads as the banner loading big and snapping to size. Place it
				 * ourselves on DOMContentLoaded, before the first paint after parsing, mark it
				 * .inline so common.js leaves it there, and only then show it.
				 */
				document.addEventListener('DOMContentLoaded', function() {
					var banner = document.querySelector('.wdkit-bf-banner');
					if (!banner) {
						return;
					}
					var end = document.querySelector('.wp-header-end') || document.querySelector('.wrap h1, .wrap h2');
					if (end && end.parentNode) {
						end.parentNode.insertBefore(banner, end.nextSibling);
					}
					banner.classList.add('inline', 'wdkit-bf-ready');
				});

				jQuery(document).on('click', '.wdkit-bf-banner.wdkit-notice-show .notice-dismiss', function(e) {
					e.preventDefault();

					jQuery.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'wdkit_blackfriday_dismiss_notice',
							security: "<?php echo esc_attr( $nonce ); ?>",
						},
						success: function(response) {
							jQuery('.wdkit-bf-banner').remove();
						}
					});
				});
			</script>
			<?php
		}

		/**
		 * It's is use for Save key in database for the WDesignKit Black Friday Banner
		 *
		 * @since 2.8.2
		 */
		public function wdkit_blackfriday_dismiss_notice() {
			$get_security = ! empty( $_POST['security'] ) ? sanitize_text_field( wp_unslash( $_POST['security'] ) ) : '';

			if ( ! $get_security || ! wp_verify_nonce( $get_security, 'wdkit-blackfriday-banner' ) ) {
				wp_send_json_error( 'Security check failed!' );
			}

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( 'You are not allowed to perform this action', 'wdesignkit' ) );
			}

			update_option( self::DISMISS_OPTION, true );

			wp_send_json_success();
		}
	}

	Wdkit_Blackfriday_Banner::instance();
}
