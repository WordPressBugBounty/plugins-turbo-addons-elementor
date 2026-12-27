<?php

namespace Elementor\TemplateLibrary;

if (!defined('ABSPATH')) {
	exit;
}

if (did_action('elementor/loaded')) {
	class TRAD_Turbo_Template_Import_Library extends Source_Base
	{
		public function __construct()
		{
			parent::__construct();
			add_action('wp_ajax_trad_turbo_addon_import_template', array($this, 'xl_tab_import_data'));
		}

		public function get_id() {}

		public function get_title() {}

		public function register_data() {}

		public function get_items($args = []) {}

		public function get_item($template_id) {}

		public function get_data(array $args) {}

		public function delete_template($template_id) {}

		public function save_item($template_data) {}

		public function update_item($new_data) {}

		public function export_template($template_id) {}

		/**
		 * Walk the original and the imported content side by side. Where the import replaced an
		 * image with Elementor's placeholder, put back the original (remote) image URL.
		 */
		private function keep_remote_images($original, $imported)
		{
			if (!is_array($original) || !is_array($imported)) {
				return $imported;
			}
			$placeholder = \Elementor\Utils::get_placeholder_image_src();
			if (
				isset($imported['url'], $original['url']) &&
				$imported['url'] === $placeholder &&
				is_string($original['url']) && $original['url'] !== $placeholder &&
				wp_http_validate_url($original['url'])
			) {
				$imported['url'] = esc_url_raw($original['url']);
				$imported['id']  = '';
				return $imported;
			}
			foreach ($imported as $key => $value) {
				if (isset($original[$key])) {
					$imported[$key] = $this->keep_remote_images($original[$key], $value);
				}
			}
			return $imported;
		}

		public function xl_tab_import_data()
		{
			// error handle
			// if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'trad_turbo_lib_nonce')) {
			// 	wp_send_json_error(array('error' => __('Invalid nonce. You are not allowed to perform this action.', 'turbo-addons-elementor')), 403);
			// 	wp_die();
			// }
			// ✅ Sanitize nonce after unslash
			$nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';

			if (!wp_verify_nonce($nonce, 'trad_turbo_lib_nonce')) {
				wp_send_json_error(array('error' => __('Invalid nonce. You are not allowed to perform this action.', 'turbo-addons-elementor')), 403);
				wp_die();
			}
			if (!current_user_can('edit_posts')) {
				wp_send_json_error(array('error' => __('You are not allowed to import templates.', 'turbo-addons-elementor')), 403);
				wp_die();
			}
			//end error handle
			//.................................need tochange with live url.............................................
			//error handle
			// $id = isset($_POST['id']) ? sanitize_text_field($_POST['id']) : '';
			$id = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';

			// Server-side gate (the button alone is not enough): Pro templates need
			// Turbo Addons Pro with an active license. Unknown IDs are refused too
			// unless Pro is licensed, so a stale/forged ID cannot bypass the check.
			if (!\TRAD_Turbo_Template_Library::has_pro_access()) {
				$is_pro = \TRAD_Turbo_Template_Library::is_pro_template($id);
				if (false !== $is_pro) {
					$msg = (null === $is_pro)
						? __('This template is not in the library list. Please refresh the library and try again.', 'turbo-addons-elementor')
						: __('This is a Pro template. An active Turbo Addons Pro license is required to insert it.', 'turbo-addons-elementor');
					wp_send_json_error(array('error' => $msg), 403);
					wp_die();
				}
			}
			//end error handle
			$remote = isset($_POST['parent_site']) ? 'https://mt.turbo-addons.com/' : '';
			$end_point = \TRAD_Turbo_Template_Library::$plugin_data["trad_turbo_import_data"];

			$url = esc_url_raw($remote . 'api/ta/v1/' . $end_point . '/?id=' . urlencode($id));
			$response = wp_safe_remote_get($url, ['timeout' => 120]);

			if (is_wp_error($response)) {
				wp_send_json_error(array('message' => __('Failed to fetch data', 'turbo-addons-elementor')));
				wp_die();
			}

			$data = \TRAD_Turbo_Template_Library::json_decode_remote(wp_remote_retrieve_body($response));

			if (!isset($data['content'])) {
				wp_send_json_error(array('message' => __('Invalid data received', 'turbo-addons-elementor')));
				wp_die();
			}

			$content = $data['content'];
			$original = $content;
			$content = $this->process_export_import_content($content, 'on_import');
			// Images WordPress refuses to sideload (e.g. SVG when SVG uploads are off) come back as
			// Elementor's grey placeholder; keep the template's original image instead.
			$content = $this->keep_remote_images($original, $content);
			$content = $this->replace_elements_ids($content);

			echo wp_json_encode($content);
			wp_die();
		}
	}

	new TRAD_Turbo_Template_Import_Library();
}
