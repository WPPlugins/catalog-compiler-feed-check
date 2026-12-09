<?php
defined("WP_UNINSTALL_PLUGIN") || exit();
function ccfc_remove_site_data()
{
	global $wpdb;
	wp_clear_scheduled_hook("ccfc_daily");
	wp_clear_scheduled_hook("ccfc_batch");
	foreach (["ccfc_settings", "ccfc_run", "ccfc_once_run", "ccfc_job_lock"] as $name) {
		delete_option($name);
	}
	$like = $wpdb->esc_like("ccfc_usage_") . "%";
	foreach (
		$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like))
		as $meter
	) {
		delete_option($meter);
	}
}
if (is_multisite()) {
	$ccfc_offset = 0;
	do {
		$ccfc_sites = get_sites([
			"fields" => "ids",
			"number" => 100,
			"offset" => $ccfc_offset,
			"orderby" => "id",
			"order" => "ASC",
		]);
		foreach ($ccfc_sites as $ccfc_site) {
			switch_to_blog($ccfc_site);
			ccfc_remove_site_data();
			restore_current_blog();
		}
		$ccfc_offset += count($ccfc_sites);
	} while (count($ccfc_sites) === 100);
} else {
	ccfc_remove_site_data();
}
