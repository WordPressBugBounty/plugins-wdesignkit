<?php
/**
 * The file that defines the core plugin class
 *
 * @link       https://posimyth.com/
 * @since      1.1.1
 *
 * @package    Wdesignkit
 * @subpackage Wdesignkit/includes
 */

/**
 * Exit if accessed directly.
 * */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use wdkit\Wdkit_Wdesignkit;
use wdkit\wdkit_datahooks\Wdkit_Data_Hooks;



if ( ! class_exists( 'Wdkit_Import_temp_Ajax' ) ) {

	/**
	 * It is wdesignkit Main Class
	 *
	 * @since 2.0
	 */
	class Wdkit_Import_temp_Ajax {

		/**
		 * Member Variable
		 *
		 * @var instance
		 */
		private static $instance;

		/**
		 * Member Variable
		 *
		 * @var staring $wdkit_api
		 */
		public $wdkit_api = WDKIT_SERVER_API_URL . 'api/wp/';
		public $wdkit_front_api = WDKIT_SERVER_SITE_URL . 'next/api/v2/';

		/**
		 *  Initiator
		 */
		public static function get_instance() {
			if ( ! isset( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * Define the core functionality of the plugin.
		 */
		public function __construct() {
			add_filter( 'wdkit_import_temp_ajax', array( $this, 'wdkit_import_temp_ajax_call' ) );
		}

		/**
		 * Get Wdkit Api Call Ajax.
		 *
		 * @since 1.1.1
		 */
		public function wdkit_import_temp_ajax_call( $type ) {

			check_ajax_referer( 'wdkit_nonce', 'kit_nonce' );

			if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'content' => __( 'Insufficient permissions.', 'wdesignkit' ) ) );
			}

			if ( ! $type ) {
				$this->wdkit_error_msg( 'Something went wrong.' );
			}

			switch ( $type ) {
				case 'select_team_img':
					$response = $this->wdkit_select_team_img();
					break;
				case 'wkit_ai_desc_keyword':
					$response = $this->wkit_ai_desc_keyword();
					break;
				case 'wkit_ai_credit_update':
					$response = $this->wkit_ai_credit_update();
					break;
				case 'wkit_generate_post_data':
					$response = $this->wkit_generate_post_data();
					break;
				case 'wkit_cteate_product':
					$response = $this->wkit_cteate_product();
					break;
				case 'wkit_generate_product_data':
					$response = $this->wkit_generate_product_data();
					break;
				case 'wkit_remove_dummy_post':
					$response = $this->wkit_remove_dummy_post();
					break;
				case 'wkit_create_widget':
					$response = $this->wkit_create_widget();
					break;
				case 'generate_ai_content':
					$response = $this->wkit_generate_ai_content();
					break;
				case 'generate_ai_content_batch':
					$response = $this->wkit_generate_ai_content_batch();
					break;
				case 'reset_site':
					$response = $this->wkit_reset_site();
					break;
				case 'wdkit_remove_header_footer':
					$response = $this->wdkit_remove_header_footer();
					break;
				case 'check_post_count':
					$response = $this->wkit_check_post_count();
					break;
				case 'wkit_check_product_count':
					$response = $this->wkit_check_product_count();
					break;
			}

			wp_send_json( $response );
			wp_die();
		}

		/**
		 * Cloud token for this request: the one the browser sent, else the site's own login.
		 *
		 * The browser's login can end before the site's (logged in again without "Remember me",
		 * or a second browser). An import authenticates with the site's login, so its AI and
		 * credit calls have to as well.
		 *
		 * @since 2.9.0
		 *
		 * @return string
		 */
		private function request_token() {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in wdkit_import_temp_ajax_call().
			$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';

			if ( '' === $token && function_exists( 'wdkit_kit_import_resolve_token' ) ) {
				$token = wdkit_kit_import_resolve_token();
			}

			return $token;
		}

		/**
		 *
		 * select team image for import kit 
		 *
		 * @since 2.0.0
		 */
		public function wdkit_select_team_img() {
			$result = $this->wdkit_team_images_data(
				isset($_POST['folder_id']) ? sanitize_text_field( wp_unslash( $_POST['folder_id'] ) ) : '',
				isset($_POST['img_type']) ? sanitize_key( wp_unslash( $_POST['img_type'] ) ) : 'default',
				isset($_POST['image_count']) ? absint( $_POST['image_count'] ) : 5,
				$this->request_token()
			);

			if ( empty( $result['success'] ) ) {
				/* Emit exactly the three keys this action has always emitted on failure — the
				 * service's `data` key is internal and must not reach the AJAX response. */
				wp_send_json(
					array(
						'success'     => false,
						'message'     => $result['message'],
						'description' => $result['description'],
					)
				);
				wp_die();
			}

			return $result['data'];
		}

		/**
		 * Fetch team-library images for one collection.
		 *
		 * Extracted from wdkit_select_team_img() so the PHP import runner can source team
		 * photos without `$_POST`. The cloud call, endpoint and payload shape are unchanged.
		 *
		 * Returns a wrapper rather than the bare payload because the AJAX adapter has to be
		 * able to tell "no images" from "images", and the failure response it emits must stay
		 * byte-for-byte what it was.
		 *
		 * @since 2.6.5
		 *
		 * @param string $folder_id Team collection id.
		 * @param string $img_type  Collection variant.
		 * @param int    $count     How many images are needed.
		 * @param string $token     Cloud auth token.
		 * @return array{success:bool,data:array,message?:string,description?:string}
		 */
		public function wdkit_team_images_data( $folder_id, $img_type = 'default', $count = 5, $token = '' ) {
			$array_data = array(
				'id'    => sanitize_text_field( (string) $folder_id ),
				'count' => (int) $count,
				'type'  => '' !== $img_type ? sanitize_text_field( (string) $img_type ) : 'default',
				'token' => sanitize_text_field( (string) $token ),
			);

			$response = $this->wkit_api_call( $array_data, 'ai/team/image' );
			$success  = ! empty( $response['success'] ) ? $response['success'] : false;

			if ( empty( $success ) ) {
				return array(
					'success'      => false,
					'message'      => esc_html__( 'Data Not Found', 'wdesignkit' ),
					'description'  => esc_html__( 'Images not found', 'wdesignkit' ),
					'data'         => array(),
				);
			}

			return array(
				'success' => true,
				'data'    => json_decode( wp_json_encode( $response['data'] ), true ),
			);
		}

		/**
		 *
		 * generate ai descrioption and image keyword from kit  
		 *
		 * @since 2.0.0
		 */
		protected function wkit_ai_desc_keyword (){
            $array_data = array(
				'site_name' => isset($_POST['site_type']) ? sanitize_text_field( wp_unslash( $_POST['site_type'] ) ) : '',
				// intval() on a prose paragraph. The site description is what the classifier is
				// meant to categorise from, and intval( 'Indulge in a cheesy pizza...' ) is 0 -
				// so it has never received one, and every category pick has been made from the
				// site name alone. sanitize_textarea_field() keeps the newlines the prompt reads.
				'description' => isset($_POST['site_desc']) ? sanitize_textarea_field(wp_unslash($_POST['site_desc'])) : '',
				'type' => isset($_POST['api_type']) ? sanitize_key( wp_unslash( $_POST['api_type'] ) ) : 'description',
				'token' => $this->request_token(),
			);

			$response = $this->wkit_api_call( $array_data, 'ai/metadata' );
			$success  = ! empty( $response['success'] ) ? $response['success'] : false;

			if ( empty( $success ) ) {
				$response = array(
					'success'      => false,
					'message'      => esc_html__( 'Data Not Found', 'wdesignkit' ),
					'description'  => esc_html__( 'Images not found', 'wdesignkit' ),
				);

				wp_send_json( $response );
				wp_die();
			}

			$response = json_decode( wp_json_encode( $response['data'] ), true );

			return $response;
		}

		/**
		 *
		 * update user credit as per page import  
		 *
		 * @since 2.1.7
		 */
		protected function wkit_ai_credit_update (){
            $array_data = array(
				'kit_id' => isset($_POST['kit_id']) ? sanitize_text_field( wp_unslash( $_POST['kit_id'] ) ) : '',
				'site_url' => isset($_POST['site_url']) ? esc_url_raw( wp_unslash( $_POST['site_url'] ) ) : '',
				'ids_failed' => isset($_POST['ids_failed']) ? sanitize_text_field( wp_unslash( $_POST['ids_failed'] ) ) : '',
				'ids_success' => isset($_POST['ids_success']) ? sanitize_text_field( wp_unslash( $_POST['ids_success'] ) ) : '',
				'token' => $this->request_token(),
			);

			$response = $this->wkit_api_call( $array_data, 'ai/history/set' );
			$success  = ! empty( $response['success'] ) ? $response['success'] : false;

			if ( empty( $success ) ) {
				$response = array(
					'success'      => false,
					'message'      => esc_html__( 'Something Wrong', 'wdesignkit' ),
					'description'  => esc_html__( 'Something Wrong', 'wdesignkit' ),
				);

				wp_send_json( $response );
				wp_die();
			}

			$response = json_decode( wp_json_encode( $response['data'] ), true );

			return $response;
		}

		/**
		 * Insert Remove Hello World post
		 *
		 * @since 2.2.7
		 */
		protected function wkit_remove_dummy_post (){
			$response = $this->wdkit_remove_dummy_post_data();

			wp_send_json( $response );
			wp_die();
		}

		/**
		 * Remove WordPress's default "Hello world!" post.
		 *
		 * Extracted from wkit_remove_dummy_post() so the PHP import runner can reach it without
		 * `$_POST`. Selection is unchanged and deliberately narrow: post_type `post`, exact
		 * title `Hello world!`, in the `uncategorized` category, one result. Capability check
		 * (`delete_posts`) is unchanged, and the delete still skips the trash.
		 *
		 * ⚠ The post it removes was created by WordPress, not by the importer, so ownership
		 * *by this plugin* cannot be proven — a site could in principle have a real post with
		 * that exact title in Uncategorized. The browser deletes it unconditionally during an
		 * import; the PHP runner requires an explicit opt-in instead. See Wdkit_Import_Cleanup.
		 *
		 * @since 2.6.5
		 *
		 * @return array Response array, exactly as the AJAX action used to emit.
		 */
		public function wdkit_remove_dummy_post_data() {
			// Security check (recommended)
			if ( ! current_user_can( 'delete_posts' ) ) {
				return [
					'success'     => false,
					'message'     => __( 'Permission denied', 'wdesignkit' ),
					'description' => 'Permission denied',
				];
			}

			$args = array(
				'post_type'      => 'post',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'title'          => 'Hello world!',
				'tax_query'      => array(
					array(
						'taxonomy' => 'category',
						'field'    => 'slug',
						'terms'    => 'uncategorized',
					),
				),
			);

			$query = new WP_Query( $args );

			if ( $query->have_posts() ) {
				while ( $query->have_posts() ) {
					$query->the_post();

					$post_id = get_the_ID();

					// Force delete (skip trash)
					wp_delete_post( $post_id, true );
				}

				wp_reset_postdata();

				return [
					'success'     => true,
					'message'     => __( 'Post Removed Successfully !', 'wdesignkit' ),
					'description' => 'Dummy post successfully removed',
				];
			}

			return [
				'success'     => false,
				'message'     => __( 'No matching post found', 'wdesignkit' ),
				'description' => 'Dummy post not found',
			];
		}

		/**
		 * Insert dummy product data if not available
		 *
		 * @since 2.0.0
		 */
		protected function wkit_generate_product_data (){
			
			$array_data = array(
				'site_type' => isset( $_POST['site_type'] ) ? sanitize_text_field( wp_unslash( $_POST['site_type'] ) ) : '',
				'site_desc' => isset( $_POST['site_desc'] ) ? sanitize_text_field( wp_unslash( $_POST['site_desc'] ) ) : '',
				'site_title' => isset( $_POST['site_title'] ) ? sanitize_text_field( wp_unslash( $_POST['site_title'] ) ) : '',
				'token' => $this->request_token(),
			);

			$response = $this->wkit_api_call( $array_data, 'ai/template/product/generate' );
			$data = !empty( $response['data'] ) ? $response['data'] : [];

			$success  = ! empty( $data->success ) ? $data->success : false;

			if ( empty($success) ) {
				wp_send_json([
					'success'     => false,
					'message'     => !empty( $data->message ) ? $data->message : 'API connection failed',
					'description' => !empty( $data->description ) ? $data->description : 'API connection failed',
				]);
				wp_die();
			}

			wp_send_json([
				'success'     => true,
				'message'     => !empty( $data->message ) ? $data->message : 'Product Data Generated Successfully',
				'description' => !empty( $data->description ) ? $data->description : 'Product Data Generated Successfully',
				'response'    => $data->data,
			]);
			wp_die();
		}

		/**
		 * Insert Products if not available
		 *
		 * @since 2.0.0
		 */
		protected function wkit_cteate_product() {
			$response = $this->wdkit_create_product_data(
				array(
					'product_title'    => isset($_POST['product_title']) ? sanitize_text_field( wp_unslash( $_POST['product_title'] ) ) : '',
					'product_image'    => isset($_POST['product_image']) ? esc_url_raw( wp_unslash( $_POST['product_image'] ) ) : '',
					// Placeholder attachment the browser sideloaded once for the whole batch.
					'product_image_id' => isset($_POST['product_image_id']) ? absint( $_POST['product_image_id'] ) : 0,
					'product_desc'     => isset($_POST['product_desc']) ? sanitize_textarea_field( wp_unslash( $_POST['product_desc'] ) ) : '',
					'product_price'    => isset($_POST['product_price']) ? (float) sanitize_text_field( wp_unslash( $_POST['product_price'] ) ) : 0,
					'product_type'     => isset($_POST['product_type']) ? sanitize_key( wp_unslash( $_POST['product_type'] ) ) : '',
					'product_category' => isset($_POST['product_category']) ? (array) wdkit_decode_json( sanitize_text_field( wp_unslash( $_POST['product_category'] ) ), 'sanitize_text_field', true, array() ) : [],
				)
			);

			wp_send_json( $response );
			wp_die();
		}

		/**
		 * Create one WooCommerce product.
		 *
		 * Extracted from wkit_cteate_product() so the PHP import runner can create products
		 * without `$_POST`. Every WooCommerce call, the hardcoded Red/Green/Blue variation set
		 * and the price offsets are unchanged — this is the same code, reachable twice.
		 *
		 * Note what it does NOT do: there is no duplicate check. Calling it twice with the same
		 * title creates two products, because the browser has no notion of a product source id.
		 * That behaviour is preserved here. Wdkit_Import_Products adds the idempotency on top
		 * by recording a source marker and skipping products it has already created.
		 *
		 * @since 2.6.5
		 *
		 * @param array $args {product_title, product_image, product_desc, product_price,
		 *                     product_type, product_category}.
		 * @return array Response array, exactly as the AJAX action used to emit.
		 */
		public function wdkit_create_product_data( $args ) {

			try {
				$args = is_array( $args ) ? $args : array();

				$product_title    = isset( $args['product_title'] ) ? sanitize_text_field( (string) $args['product_title'] ) : '';
				$product_image    = isset( $args['product_image'] ) ? esc_url_raw( (string) $args['product_image'] ) : '';
				// The dummy-product placeholder is the same file for every product in the batch;
				// the caller sideloads it once and passes the resulting attachment back here so
				// each of the 6 products reuses it instead of re-downloading/re-resizing it.
				$product_image_id = isset( $args['product_image_id'] ) ? absint( $args['product_image_id'] ) : 0;
				$product_desc     = isset( $args['product_desc'] ) ? sanitize_textarea_field( (string) $args['product_desc'] ) : '';
				$product_price    = isset( $args['product_price'] ) ? floatval( $args['product_price'] ) : 0;
				$product_type     = isset( $args['product_type'] ) ? sanitize_text_field( (string) $args['product_type'] ) : '';
				$product_category = isset( $args['product_category'] ) && is_array( $args['product_category'] ) ? $args['product_category'] : [];

				if ( ! class_exists( 'WC_Product_Simple' ) ) {
					throw new Exception( 'WooCommerce is not available' );
				}

				if (empty($product_title)) {
					throw new Exception('Product title is required');
				}

				if ($product_price <= 0) {
					throw new Exception('Invalid product price');
				}

				$category_ids = [];

				if (!empty($product_category)) {
					foreach ($product_category as $category) {

						$term = term_exists($category, 'product_cat');

						if (!$term) {
							$term = wp_insert_term($category, 'product_cat');
						}

						if (is_wp_error($term)) {
							throw new Exception('Category error: ' . $term->get_error_message());
						}

						$category_ids[] = is_array($term) ? $term['term_id'] : $term;
					}
				}

				if ($product_type == 'variation') {

					// Ensure attribute exists
					if (!taxonomy_exists('pa_color')) {
						register_taxonomy(
							'pa_color',
							'product',
							[
								'label' => 'Color',
								'hierarchical' => false,
								'show_ui' => false,
							]
						);
					}

					$product = new WC_Product_Variable();
					$product->set_name($product_title);
					$product->set_status('publish');

					if (!empty($category_ids)) {
						$product->set_category_ids($category_ids);
					}

					/* Attribute */
					$attribute = new WC_Product_Attribute();
					$attribute->set_name('pa_color');
					$attribute->set_options(['Red', 'Green', 'Blue']);
					$attribute->set_visible(true);
					$attribute->set_variation(true);

					$product->set_attributes([$attribute]);

					if ( $product_image_id ) {
						$product->set_image_id( $product_image_id );
					} elseif( !empty( $product_image )){
						$image_id = $this->upload_image_from_url($product_image);

						if ($image_id) {
							$product->set_image_id($image_id); // main product image
						}
					}

					$parent_id = $product->save();

					if (!$parent_id) {
						throw new Exception('Failed to create variable product');
					}

					/* Variations */
					$variations = [
						['color' => 'Red',   'price' => $product_price - 1,  'stock' => 'instock'],
						['color' => 'Green', 'price' => $product_price + 1, 'stock' => 'instock'],
						['color' => 'Blue',  'price' => $product_price,      'stock' => 'outofstock'],
					];

					foreach ($variations as $var) {
						$variation = new WC_Product_Variation();
						$variation->set_parent_id($parent_id);
						$variation->set_attributes(['pa_color' => $var['color']]);
						$variation->set_regular_price($var['price']);
						$variation->set_stock_status($var['stock']);

						$variation_id = $variation->save();

						if (!$variation_id) {
							throw new Exception('Failed to create variation: ' . $var['color']);
						}
					}

					$product_id = $parent_id;

				} else {
					$product = new WC_Product_Simple();

					$product->set_name($product_title);
					$product->set_status('publish');
					$product->set_description($product_desc);
					$product->set_regular_price($product_price);

					if (!empty($category_ids)) {
						$product->set_category_ids($category_ids);
					}

					if ($product_type == 'discount') {
						$sale_price = $product_price * 0.85;
						$product->set_sale_price($sale_price);
					}

					if ($product_type == 'out_of_stock') {
						$product->set_stock_status('outofstock');
					}

					if ( $product_image_id ) {
						$product->set_image_id( $product_image_id );
					} elseif( !empty( $product_image )){
						$image_id = $this->upload_image_from_url($product_image);

						if ($image_id) {
							$product->set_image_id($image_id); // main product image
						}
					}

					$product_id = $product->save();

					if (!$product_id) {
						throw new Exception('Failed to create product');
					}
				}

				return [
					'success'    => true,
					'product_id' => $product_id,
					'message'    => __( 'Product created successfully', 'wdesignkit' ),
				];

			} catch (Exception $e) {
				return [
					'success' => false,
					'message' => $e->getMessage(),
				];
			}
		}

		/**
		 * Insert dummy post type if not available
		 *
		 * @since 2.0.0
		 */
		protected function wkit_generate_post_data (){			

			$array_data = array(
				'site_type' => isset( $_POST['site_type'] ) ? sanitize_text_field( wp_unslash( $_POST['site_type'] ) ) : '',
				'site_desc' => isset( $_POST['site_desc'] ) ? sanitize_text_field( wp_unslash( $_POST['site_desc'] ) ) : '',
				'site_title' => isset( $_POST['site_title'] ) ? sanitize_text_field( wp_unslash( $_POST['site_title'] ) ) : '',
				'builder' => isset( $_POST['builder'] ) ? sanitize_key( wp_unslash( $_POST['builder'] ) ) : 'elementor',
				'token' => $this->request_token(),
			);

			$t_ai_call = microtime( true );
			$response  = $this->wkit_api_call( $array_data, 'ai/post/generate' );

			// WP_DEBUG_LOG as well as WP_DEBUG: with WP_DEBUG alone this lands in the PHP
			// error log, which on some shared hosts is served over HTTP.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( '[WDKIT] AI content timing: ' . wp_json_encode( array( 'route' => 'post/generate', 'ms' => (int) round( ( microtime( true ) - $t_ai_call ) * 1000 ) ) ) );
			}

			$data = !empty( $response['data'] ) ? $response['data'] : [];

			$success  = ! empty( $data->success ) ? $data->success : false;

			if ( empty($success) ) {
				wp_send_json([
					'success'     => false,
					'message'     => !empty( $data->message ) ? $data->message : 'API connection failed',
					'description' => !empty( $data->description ) ? $data->description : 'API connection failed',
				]);
				wp_die();
			}

			wp_send_json([
				'success'     => true,
				'message'     => !empty( $data->message ) ? $data->message : 'Text content converted successfully',
				'description' => !empty( $data->description ) ? $data->description : 'Text content converted successfully',
				'response'    => $data->response,
			]);
			wp_die();
		}

		/**
		 *
		 * generate ai text   
		 *
		 * @since 2.0.0
		 */
		protected function wkit_generate_ai_content (){
			$result = $this->wdkit_generate_ai_content_data(
				array(
					// Page copy the AI rewrites; may carry inline markup, so each string goes through wp_kses_post.
					'text_array'  => isset( $_POST['text_array'] ) ? wdkit_decode_json( wp_unslash( $_POST['text_array'] ), 'wp_kses_post', true, '' ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every leaf is sanitized by wdkit_decode_json() with wp_kses_post.
					'type'        => isset( $_POST['site_type'] ) ? sanitize_text_field( wp_unslash( $_POST['site_type'] ) ) : '',
					'title'       => isset( $_POST['site_title'] ) ? sanitize_text_field( wp_unslash( $_POST['site_title'] ) ) : '',
					'language'    => isset( $_POST['site_lang'] ) ? sanitize_text_field( wp_unslash( $_POST['site_lang'] ) ) : 'english',
					'agency'      => isset( $_POST['site_agency'] ) ? sanitize_text_field( wp_unslash( $_POST['site_agency'] ) ) : '',
					'description' => isset( $_POST['site_desc'] ) ? sanitize_text_field( wp_unslash( $_POST['site_desc'] ) ) : '',
					'builder'     => isset( $_POST['site_builder'] ) ? sanitize_key( wp_unslash( $_POST['site_builder'] ) ) : '',
					'token'       => $this->request_token(),
				)
			);

			/* Emitted here so this action's output is byte-for-byte what it was: on failure the
			 * three-key error array and wp_die(), on success the decoded payload returned to
			 * the router exactly as before. The AI call itself - and its timing log - now live
			 * in wdkit_generate_ai_content_data(), so both callers are measured. */
			if ( empty( $result['success'] ) && isset( $result['__ai_failed'] ) ) {
				unset( $result['__ai_failed'] );

				wp_send_json( $result );
				wp_die();
			}

			return $result;
		}

		/**
		 * Ask the cloud to generate AI copy for one template's instruction set.
		 *
		 * Extracted from wkit_generate_ai_content() so the PHP import runner can generate
		 * without `$_POST`. Same endpoint (`ai/template_import`), same token, therefore the
		 * same credit accounting — this is not a second generator, it is the same one reachable
		 * twice.
		 *
		 * Returns the decoded payload on success. On failure it returns the identical
		 * three-key error array the action emits, plus a private `__ai_failed` marker so the
		 * adapter above knows to emit-and-die rather than return; the marker is removed before
		 * anything is sent.
		 *
		 * @since 2.6.5
		 *
		 * @param array $args {text_array, type, title, language, agency, description, builder, token}.
		 * @return array
		 */
		public function wdkit_generate_ai_content_data( $args ) {
			$args = is_array( $args ) ? $args : array();

			$array_data = array(
				'text_array'  => isset( $args['text_array'] ) ? $args['text_array'] : '',
				'type'        => isset( $args['type'] ) ? sanitize_text_field( (string) $args['type'] ) : '',
				'title'       => isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : '',
				'language'    => isset( $args['language'] ) ? sanitize_text_field( (string) $args['language'] ) : 'english',
				'agency'      => isset( $args['agency'] ) ? sanitize_text_field( (string) $args['agency'] ) : '',
				'description' => isset( $args['description'] ) ? sanitize_text_field( (string) $args['description'] ) : '',
				'builder'     => isset( $args['builder'] ) ? sanitize_text_field( (string) $args['builder'] ) : '',
				'token'       => isset( $args['token'] ) ? sanitize_text_field( (string) $args['token'] ) : '',
			);

			/* A sandbox site has no account token - see wdkit_kit_import_with_site_identity()'s
			 * own note. Carried alongside token rather than instead of it, so a signed-in site's
			 * request is unchanged; the cloud route this hits does not yet read these two, that
			 * is the other half of this fix. */
			if ( function_exists( 'wdkit_kit_import_with_site_identity' ) ) {
				$identity = wdkit_kit_import_with_site_identity( array() );

				if ( ! empty( $identity['poll_token'] ) ) {
					$array_data['poll_token'] = (string) $identity['poll_token'];
				}

				if ( ! empty( $identity['site_url'] ) ) {
					$array_data['site_url'] = (string) $identity['site_url'];
				}
			}

			$t_ai_call = microtime( true );
			$response  = $this->wkit_api_call( wp_json_encode( $array_data ), 'ai/template_import', 'frontside' );

			// WP_DEBUG_LOG as well as WP_DEBUG: with WP_DEBUG alone this lands in the PHP
			// error log, which on some shared hosts is served over HTTP.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( '[WDKIT] AI content timing: ' . wp_json_encode( array( 'route' => 'template_import', 'ms' => (int) round( ( microtime( true ) - $t_ai_call ) * 1000 ) ) ) );
			}

			/* A transport failure — a timeout, DNS, a refused connection — comes back from
			 * wkit_api_call() as a WP_Error, not an array. Indexing it on the next line is a
			 * fatal ("Cannot use object of type WP_Error as array"), and under the runner that
			 * fatal is not confined to one template: it aborts the whole content stage, so a
			 * single slow cloud response leaves the import stopped with four pages in. Observed
			 * exactly that on a 15-template run.
			 *
			 * Reported through the same `__ai_failed` shape the failure branch below already
			 * uses, so callers need no new case: the page keeps its template copy, the run
			 * carries on, and generate_payload() logs `cloud_call_failed` with the reason. */
			if ( is_wp_error( $response ) ) {
				return array(
					'success'     => false,
					'message'     => $response->get_error_message(),
					'description' => esc_html__( 'Ai data not found', 'wdesignkit' ),
					'__ai_failed' => true,
				);
			}

			if ( ! is_array( $response ) ) {
				return array(
					'success'     => false,
					'message'     => esc_html__( 'Unexpected response from the AI service.', 'wdesignkit' ),
					'description' => esc_html__( 'Ai data not found', 'wdesignkit' ),
					'__ai_failed' => true,
				);
			}

			$success = ! empty( $response['success'] ) ? $response['success'] : false;

			if ( empty( $success ) ) {
				return array(
					'success'     => false,
					'message'     => ! empty( $response['massage'] ) ? $response['massage'] : esc_html__( 'Data Not Found', 'wdesignkit' ),
					'description' => esc_html__( 'Ai data not found', 'wdesignkit' ),
					'__ai_failed' => true,
				);
			}

			return json_decode( wp_json_encode( $response['data'] ), true );
		}

		/**
		 * Generate AI text for an entire kit in a single request.
		 *
		 * Mirrors wkit_generate_ai_content() but accepts a `pages` array (one entry per
		 * template needing an AI rewrite) and forwards it to the batched frontend endpoint,
		 * which fans the per-page OpenAI calls out concurrently on the Node server. Collapses
		 * 12-13 browser round trips into one. The per-page contract is unchanged, so the caller
		 * can fall back to per-template generate_ai_content when this route is unavailable.
		 *
		 * @since 2.6.2
		 */
		protected function wkit_generate_ai_content_batch() {
			// Same per-page copy as text_array above: each string goes through wp_kses_post.
			$pages = isset( $_POST['pages'] ) ? wdkit_decode_json( wp_unslash( $_POST['pages'] ), 'wp_kses_post', true, array() ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every leaf is sanitized by wdkit_decode_json() with wp_kses_post.

			return $this->wdkit_generate_ai_content_batch_data(
				array(
					'pages'       => $pages,
					'type'        => isset( $_POST['site_type'] ) ? sanitize_text_field( wp_unslash( $_POST['site_type'] ) ) : '',
					'title'       => isset( $_POST['site_title'] ) ? sanitize_text_field( wp_unslash( $_POST['site_title'] ) ) : '',
					'language'    => isset( $_POST['site_lang'] ) ? sanitize_text_field( wp_unslash( $_POST['site_lang'] ) ) : 'english',
					'agency'      => isset( $_POST['site_agency'] ) ? sanitize_text_field( wp_unslash( $_POST['site_agency'] ) ) : '',
					'description' => isset( $_POST['site_desc'] ) ? sanitize_text_field( wp_unslash( $_POST['site_desc'] ) ) : '',
					'builder'     => isset( $_POST['site_builder'] ) ? sanitize_key( wp_unslash( $_POST['site_builder'] ) ) : '',
					'token'       => $this->request_token(),
				)
			);
		}

		/**
		 * Ask the cloud to generate AI copy for several templates in one request.
		 *
		 * Extracted from wkit_generate_ai_content_batch() so the PHP import runner can generate
		 * without `$_POST`, exactly as wdkit_generate_ai_content_data() was extracted from
		 * wkit_generate_ai_content(). Same batched endpoint (`ai/template_import_batch`), which
		 * fans the per-page OpenAI calls out concurrently server-side, so the caller pays one
		 * network round trip (bounded by the slowest page) instead of N sequential ones.
		 *
		 * @since 2.7.3
		 *
		 * @param array $args {pages, type, title, language, agency, description, builder, token}.
		 *                    `pages` is a list of {id, text_array}.
		 * @return array {success, results[], message?} — `results` items carry {id, success,
		 *                response|message, used_credits, real_credit}, keyed by the page's own
		 *                `id` (not by array index).
		 */
		public function wdkit_generate_ai_content_batch_data( $args ) {
			$args  = is_array( $args ) ? $args : array();
			$pages = isset( $args['pages'] ) && is_array( $args['pages'] ) ? $args['pages'] : array();

			if ( empty( $pages ) ) {
				return array(
					'success' => false,
					'message' => esc_html__( 'No pages supplied for batch AI generation', 'wdesignkit' ),
					'results' => array(),
				);
			}

			$array_data = array(
				'pages'       => $pages,
				'type'        => isset( $args['type'] ) ? sanitize_text_field( (string) $args['type'] ) : '',
				'title'       => isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : '',
				'language'    => isset( $args['language'] ) ? sanitize_text_field( (string) $args['language'] ) : 'english',
				'agency'      => isset( $args['agency'] ) ? sanitize_text_field( (string) $args['agency'] ) : '',
				'description' => isset( $args['description'] ) ? sanitize_text_field( (string) $args['description'] ) : '',
				'builder'     => isset( $args['builder'] ) ? sanitize_text_field( (string) $args['builder'] ) : '',
				'token'       => isset( $args['token'] ) ? sanitize_text_field( (string) $args['token'] ) : '',
			);

			/* Same site-identity carry as wdkit_generate_ai_content_data() - see that one's
			 * comment. */
			if ( function_exists( 'wdkit_kit_import_with_site_identity' ) ) {
				$identity = wdkit_kit_import_with_site_identity( array() );

				if ( ! empty( $identity['poll_token'] ) ) {
					$array_data['poll_token'] = (string) $identity['poll_token'];
				}

				if ( ! empty( $identity['site_url'] ) ) {
					$array_data['site_url'] = (string) $identity['site_url'];
				}
			}

			$t_ai_call = microtime( true );
			$response  = $this->wkit_api_call( wp_json_encode( $array_data ), 'ai/template_import_batch', 'frontside' );

			// WP_DEBUG_LOG as well as WP_DEBUG: with WP_DEBUG alone this lands in the PHP
			// error log, which on some shared hosts is served over HTTP.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( '[WDKIT] AI content timing: ' . wp_json_encode( array( 'route' => 'template_import_batch', 'page_count' => count( $pages ), 'ms' => (int) round( ( microtime( true ) - $t_ai_call ) * 1000 ) ) ) );
			}

			if ( is_wp_error( $response ) ) {
				return array(
					'success' => false,
					'message' => $response->get_error_message(),
					'results' => array(),
				);
			}

			$success = ! empty( $response['success'] ) ? $response['success'] : false;

			if ( empty( $success ) ) {
				return array(
					'success' => false,
					'message' => ! empty( $response['massage'] ) ? $response['massage'] : esc_html__( 'Batch AI data not found', 'wdesignkit' ),
					'results' => array(),
				);
			}

			return json_decode( wp_json_encode( $response['data'] ), true );
		}

		/**
		 *
		 * darft all theme builder page and normal page
		 *
		 * @since 2.0.0
		 */
		protected function wkit_reset_site(){
			/* A queue (remote) import is writing pages right now: drafting every page here
			 * would wreck it (0n3). The wizard's own call carries no session id, so only the
			 * remote job is checked; the wizard's own import still resets as before. */
			$wdkit_job = class_exists( 'Wdkit_Import_Remote' ) ? Wdkit_Import_Remote::active_job() : null;
			/* Only a job still working: not one just waiting to deliver its final report, nor a
			 * dead one whose heartbeat lapsed but poll() has not reaped yet. */
			if ( null !== $wdkit_job && empty( $wdkit_job['pending_report'] )
				&& ( time() - (int) ( isset( $wdkit_job['heartbeat'] ) ? $wdkit_job['heartbeat'] : 0 ) ) < Wdkit_Import_Remote::HELD_TIMEOUT ) {
				wp_send_json(
					array(
						'message'     => esc_html__( 'Another import is running on this site. Please try again after it finishes.', 'wdesignkit' ),
						'description' => esc_html__( 'Another import is running on this site. Please try again after it finishes.', 'wdesignkit' ),
						'success'     => false,
					)
				);
				wp_die();
			}

			/* 0n3: a wizard (session) import holds the site lock. The wizard's own reset sends
			 * its session id, so only ANOTHER live import blocks it. */
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by the get_wdesignkit dispatcher.
			$wdkit_own_session = isset( $_POST['session_id'] ) ? sanitize_text_field( wp_unslash( $_POST['session_id'] ) ) : '';
			if ( class_exists( 'Wdkit_Import_Session' ) && '' !== Wdkit_Import_Session::other_active_import( $wdkit_own_session ) ) {
				wp_send_json(
					array(
						'message'     => esc_html__( 'Another import is running on this site. Please try again after it finishes.', 'wdesignkit' ),
						'description' => esc_html__( 'Another import is running on this site. Please try again after it finishes.', 'wdesignkit' ),
						'success'     => false,
					)
				);
				wp_die();
			}

			do_action( 'nxt_update_builder_status', 'all' );

			if ( current_user_can('manage_options') ) {
				$pages = get_posts([
					'post_type'   => 'page',
					'post_status' => 'publish',
					'numberposts' => -1
				]);
				foreach ($pages as $page) {
					wp_update_post([
						'ID'          => $page->ID,
						'post_status' => 'draft'
					]);
				}
			}

			$response = array(
				'message'     => esc_html__( 'site Setting updated', 'wdesignkit' ),
				'description' => esc_html__( 'site Setting updated', 'wdesignkit' ),
				'success'     => true,
			);

			wp_send_json( $response );
			wp_die();
		}

		/**
		 *
		 * remove old header and footer 
		 *
		 * @since 2.0.7
		 */
		protected function wdkit_remove_header_footer() {
			$post_id = isset( $_POST['post_id'] ) ? wdkit_decode_json( sanitize_text_field( wp_unslash( $_POST['post_id'] ) ), 'absint', true, array() ) : array();
			$post_id = array_values( array_filter( array_map( 'absint', (array) $post_id ) ) );

			$response = $this->wdkit_delete_posts_data( $post_id );

			wp_send_json( $response );
			wp_die();
		}

		/**
		 * Force-delete a list of post ids.
		 *
		 * Extracted from wdkit_remove_header_footer() so the PHP import runner can reach it
		 * without `$_POST`. The behaviour is unchanged and the response is unchanged.
		 *
		 * ⚠ READ THIS BEFORE CALLING. Despite the handler's name, this deletes whatever ids it
		 * is given — any post type, published or not — with wp_delete_post( $id, true ), which
		 * skips the trash and is unrecoverable. It performs NO ownership check of its own.
		 *
		 * The browser is safe because of its caller, not because of this method: the wizard
		 * only ever passes `current_section.current`, which holds nothing but `inserted_id`
		 * values from posts the same import run just created (import_loader.js — pushed at the
		 * template-insert site, cleared straight after the retry pass). Ownership is the
		 * caller's responsibility.
		 *
		 * Wdkit_Import_Cleanup is the only PHP caller and it passes only ids recorded in the
		 * import session, behind an explicit opt-in. Do not call this with ids from anywhere
		 * else, and never with ids from a remote payload.
		 *
		 * @since 2.6.5
		 *
		 * @param array $post_id Post ids to delete.
		 * @return array Response array, exactly as the AJAX action used to emit.
		 */
		public function wdkit_delete_posts_data( $post_id ) {
			$post_id = is_array( $post_id ) ? $post_id : (array) $post_id;

			if (empty($post_id)) {
				$response = array(
					'message'     => esc_html__( 'Post id not found', 'wdesignkit' ),
					'description' => esc_html__( 'Post id not found', 'wdesignkit' ),
					'success'     => true,
				);

				return $response;
			}

			foreach ($post_id as $post_id) {
				$post_id = intval($post_id);
				if ($post_id > 0) {
					$deleted = wp_delete_post($post_id, true);

					if ($deleted) {
						$response = array(
							'message'     => esc_html__( 'Post Deleted Successfully', 'wdesignkit' ),
							'description' => esc_html__( 'Post Deleted Successfully', 'wdesignkit' ),
							'success'     => true,
						);
					} else {
						$response = array(
							'message'     => esc_html__( 'Post can not deleted', 'wdesignkit' ),
							'description' => esc_html__( 'Post can not deleted', 'wdesignkit' ),
							'success'     => true,
						);
					}
				}
			}

			return $response;
		}

		/**
		 *
		 * check how much product are in site    
		 *
		 * @since 2.0.0
		 */
		protected function wkit_check_product_count() {
			$args = [
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids', // Only fetch IDs for performance
			];

			$product = get_posts($args);

			$response = [
				'count'        => count($product),
				'message'     => esc_html__( 'Product count retrieved successfully', 'wdesignkit' ),
				'description' => esc_html__( 'Product count retrieved successfully', 'wdesignkit' ),
				'success'     => true,
			];

			wp_send_json($response);
			wp_die();
		}

		/**
		 *
		 * darft all theme builder page and normal page    
		 *
		 * @since 2.0.0
		 */
		protected function wkit_check_post_count() {
			$builder = isset($_POST['builder']) ? sanitize_key( wp_unslash( $_POST['builder'] ) ) : '';

			$args = [
				'post_type'      => 'any',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'all', // Full post objects so post_content comes back in this query — avoids a get_post_field() round-trip per post.
			];

			$posts = get_posts($args);

			// Primes the meta cache for every post in one query, so the get_post_meta()
			// calls below hit the cache instead of issuing a query each — turns 1+2N
			// queries into 2 total, regardless of site size.
			update_meta_cache('post', wp_list_pluck($posts, 'ID'));

			$elementor = 0;
			$gutenberg = 0;
			$classic   = 0;

			foreach ($posts as $post) {
				$is_elementor = get_post_meta($post->ID, '_elementor_edit_mode', true);

				if ($is_elementor === 'builder') {
					$elementor++;
				} else {
					if (strpos($post->post_content, '<!-- wp:') !== false) {
						$gutenberg++;
					} else {
						$classic++;
					}
				}
			}

			// Return only requested builder count if parameter is passed
			if ($builder === 'elementor') {
				$post_data = [ 'count' => $elementor ];
			} elseif ($builder === 'gutenberg') {
				$post_data = [ 'count' => $gutenberg ];
			} elseif ($builder === 'classic') {
				$post_data = [ 'count' => $classic ];
			} else {
				// Default → return all
				$post_data = [
					'elementor' => $elementor,
					'gutenberg' => $gutenberg,
					'classic'   => $classic,
				];
			}

			$response = [
				'data'        => $post_data,
				'message'     => esc_html__( 'Post count retrieved successfully', 'wdesignkit' ),
				'description' => esc_html__( 'Post count retrieved successfully', 'wdesignkit' ),
				'success'     => true,
			];

			wp_send_json($response);
			wp_die();
		}

		/**
		 *
		 * This Function is used for upload image in media folder
		 *
		 * @since 2.2.10
		 *
		 * @param array $data give array.
		 * @param array $name store data.
		 */
		function upload_image_from_url($image_url) {
			// SSRF guard (CWE-918, ClickUp 86d41zav4). media_sideload_image() -> download_url() ->
			// wp_safe_remote_get() does apply core's wp_http_validate_url(), which on current WP
			// resolves the hostname and blocks 169.254.0.0/16 among others — so this is defence in
			// depth, not an open hole. What core does NOT cover, and this wrapper does:
			//   - core resolves with gethostbyname(), i.e. the FIRST A record only; a host with one
			//     public and one internal A record can pass. This wrapper uses gethostbynamel() and
			//     rejects if ANY resolved address is private/reserved.
			//   - core's range check is IPv4-only; this wrapper also resolves AAAA and applies the
			//     same rules to IPv6 (::1, fc00::/7, fe80::/10).
			//   - core skips validation entirely when the URL host matches the site's own host, and
			//     its decision is overridable via the http_request_host_is_external filter.
			// Fails closed: if the helper is unavailable the image is skipped rather than fetched
			// unvalidated (it is loaded well before this hook, so that path is not expected).
			require_once(ABSPATH . 'wp-admin/includes/file.php');
			require_once(ABSPATH . 'wp-admin/includes/media.php');
			require_once(ABSPATH . 'wp-admin/includes/image.php');

			if ( ! class_exists( 'Wdkit_Image_Guard' ) ) {
				require_once WDKIT_INCLUDES . 'admin/class-wdkit-image-guard.php';
			}

			// Rewrite BEFORE validating, so the string that gets fetched is the string that was
			// checked. The other order validated the caller's URL and then fetched a different
			// one; harmless while the rewriter only edits the query, but it makes the guard
			// depend on that staying true, which is not a property worth relying on.
			$image_url = Wdkit_Image_Guard::cap_pexels_source( $image_url );

			if ( ! function_exists( 'wdesignkit_validate_external_url' ) || ! wdesignkit_validate_external_url( $image_url ) ) {
				return false;
			}

			if ( ! class_exists( 'Wdkit_Import_Images' ) ) { require_once WDKIT_INCLUDES . 'admin/class-wdkit-import-images.php'; }
			$attachment_id = Wdkit_Import_Images::with_download_cap(
				$image_url,
				static function () use ( $image_url ) {
					return media_sideload_image( $image_url, 0, null, 'id' );
				}
			);

			if (is_wp_error($attachment_id)) {
				return false;
			}

			return $attachment_id;
		}


		/**
		 *
		 * This Function is used for API call
		 *
		 * @since 2.0.0
		 *
		 * @param array $data give array.
		 * @param array $name store data.
		 */
		public function wkit_api_call( $data, $name, $type = '' ) {
			$u_r_l = $this->wdkit_api;

			if ( !empty($type) && $type == 'frontside' ){
				$u_r_l = $this->wdkit_front_api;
			}

			if ( empty( $u_r_l ) ) {
				return array(
					'massage' => esc_html__( 'API Not Found', 'wdesignkit' ),
					'success' => false,
				);
			}

			$args     = array(
				'method'  => 'POST',
				'body'    => $data,
				'timeout' => 200,
			);
			$response = wp_remote_post( $u_r_l . $name, $args );

			if ( is_wp_error( $response ) ) {
				$error_message = $response->get_error_message();

				/* Translators: %s is a placeholder for the error message */
				$error_message =  esc_html__( 'API request error: ', 'wdesignkit' ). esc_html( $error_message );

				return array(
					'massage' => $error_message,
					'success' => false,
				);
			}

			$status_code = wp_remote_retrieve_response_code( $response );
			if ( 200 === $status_code ) {

				return array(
					'data'    => json_decode( wp_remote_retrieve_body( $response ) ),
					'massage' => esc_html__( 'Success', 'wdesignkit' ),
					'status'  => $status_code,
					'success' => true,
				);
			}

			$body_data = json_decode( wp_remote_retrieve_body( $response ), true );

			// isset(), because not every error body carries `details`. A bare
			// { "message": "Token not provided" } made this read an offset on null and emit two
			// PHP warnings per failed API call before falling through anyway.
			if ( isset( $body_data['details']['message'] ) ) {
				return array(
					'massage' => $body_data['details']['message'],
					'status'  => $status_code,
					'success' => false,
				);
			}

			$error_message = 'Server error: '. esc_html( $status_code );

			if ( isset( $error_data->message ) ) {
				$error_message .= ' (' . $error_data->message . ')';
			}

			return array(
				'massage' => $error_message,
				'status'  => $status_code,
				'success' => false,
			);
		}
	}

	Wdkit_Import_temp_Ajax::get_instance();
}