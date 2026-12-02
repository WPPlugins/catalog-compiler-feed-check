<?php
defined("ABSPATH") || exit();
function ccfc_menu()
{
	add_submenu_page(
		"woocommerce",
		"Catalog Feed Check",
		"Catalog Feed Check",
		"manage_woocommerce",
		"catalog-compiler-feed-check",
		"ccfc_page",
	);
}
function ccfc_admin_url()
{
	return admin_url("admin.php?page=catalog-compiler-feed-check");
}
function ccfc_billing_access()
{
	if (!current_user_can("manage_options") || !current_user_can("manage_woocommerce")) {
		wp_die(esc_html__("Administrator access required.", "catalog-compiler-feed-check"), "", [
			"response" => 403,
		]);
	}
}
function ccfc_save_settings()
{
	ccfc_billing_access();
	check_admin_referer("ccfc_save");
	$cap = isset($_POST["cap"]) ? sanitize_text_field(wp_unslash($_POST["cap"])) : "";
	if (!ctype_digit($cap) || (int) $cap > 100000) {
		wp_die("Enter a monthly cap from 0 to 100,000 requests.");
	}
	$lock = ccfc_lock();
	if (!$lock) {
		wp_die("A check is running. Try saving again shortly.");
	}
	try {
		$s = ccfc_settings();
		$key = isset($_POST["key"]) ? trim(sanitize_text_field(wp_unslash($_POST["key"]))) : "";
		if (!empty($_POST["clear_key"])) {
			$s["key"] = "";
		} elseif ("" !== $key) {
			$s["key"] = $key;
		}
		$s["cap"] = (int) $cap;
		$country = isset($_POST["country"]) ? sanitize_key(wp_unslash($_POST["country"])) : "us";
		$s["country"] = in_array($country, ["us", "gb", "fr", "de"], true) ? strtoupper($country) : "US";
		$condition = isset($_POST["condition"]) ? sanitize_key(wp_unslash($_POST["condition"])) : "new";
		$s["condition"] = in_array($condition, ["new", "used", "refurbished"], true) ? $condition : "new";
		$s["enabled"] = !empty($_POST["enabled"]) && $s["cap"] > 0 && "" !== ccfc_key($s);
		update_option("ccfc_settings", $s, false);
		if ($s["enabled"]) {
			if (!wp_next_scheduled("ccfc_daily")) {
				wp_schedule_event(time() + 60, "daily", "ccfc_daily");
			}
		} else {
			wp_clear_scheduled_hook("ccfc_daily");
			wp_clear_scheduled_hook("ccfc_batch");
			$run = get_option("ccfc_run", []);
			if (in_array($run["status"] ?? "", ["queued", "sending"], true)) {
				$run["status"] = "stopped";
				$run["message"] = "Scheduling disabled.";
				update_option("ccfc_run", $run, false);
			}
		}
	} finally {
		ccfc_unlock($lock);
	}
	wp_safe_redirect(ccfc_admin_url());
	exit();
}
function ccfc_run_now()
{
	ccfc_billing_access();
	check_admin_referer("ccfc_run");
	ccfc_start();
	wp_safe_redirect(ccfc_admin_url());
	exit();
}
function ccfc_product_anchor($id, $label)
{
	$url = ccfc_edit_link($id);
	if ($url) {
		echo '<a href="' . esc_url($url) . '">' . esc_html($label) . "</a>";
	} else {
		echo esc_html($label);
	}
}
function ccfc_page()
{
	if (!current_user_can("manage_woocommerce")) {
		return;
	}
	echo '<div class="wrap"><h1>Catalog Feed Check</h1>';
	if (!function_exists("wc_get_product")) {
		echo "<p>Activate WooCommerce to check your products.</p></div>";
		return;
	}
	// The cursor is read-only pagination. Saving settings and queuing runs use separate nonce-protected POST actions.
	$after = isset($_GET["ccfc_after"]) ? absint(wp_unslash($_GET["ccfc_after"])) : 0;
	$ids = ccfc_product_ids($after, PHP_INT_MAX, 51);
	$more = count($ids) > 50;
	$shown = array_slice($ids, 0, 50);
	echo "<h2>Local product checks</h2><p>Review published products and variations for missing or duplicate SKUs, titles, images and prices. These checks run on your store.</p>";
	echo '<table class="widefat striped"><thead><tr><th>Product or variation</th><th>SKU</th><th>What to fix</th></tr></thead><tbody>';
	$count = 0;
	foreach ($shown as $id) {
		$row = ccfc_product_row($id);
		if (!$row) {
			continue;
		}
		$issues = ccfc_local_findings($row);
		if ($row["id"] && !wc_product_has_unique_sku($id, $row["id"])) {
			$issues[] = "Give the duplicated SKU a unique value.";
		}
		echo "<tr><td>";
		ccfc_product_anchor($id, $row["title"] . " (#" . $id . ")");
		echo "</td><td>" .
			esc_html($row["id"]) .
			"</td><td>" .
			esc_html($issues ? implode(" ", $issues) : "Passed local checks") .
			"</td></tr>";
		$count++;
	}
	if (!$count) {
		echo '<tr><td colspan="3">No eligible products on this page.</td></tr>';
	}
	echo "</tbody></table><p>";
	if ($after) {
		echo '<a href="' . esc_url(ccfc_admin_url()) . '">First page</a> ';
	}
	if ($more) {
		echo '<a href="' .
			esc_url(add_query_arg("ccfc_after", end($shown), ccfc_admin_url())) .
			'">Next products →</a>';
	}
	echo "</p>";
	$run = get_option("ccfc_run", []);
	if ($run) {
		echo "<h2>Last scheduled check</h2><p>" .
			esc_html(
				$run["day"] .
					" UTC · " .
					$run["status"] .
					" · " .
					$run["checked"] .
					" products checked · " .
					$run["calls"] .
					" request(s) reserved · " .
					$run["issues"] .
					" channel findings. " .
					$run["message"],
			) .
			"</p>";
		if ($run["details"]) {
			echo '<table class="widefat striped"><caption>First 200 channel findings</caption><thead><tr><th>Product</th><th>Channel</th><th>Field</th><th>Finding</th></tr></thead><tbody>';
			foreach ($run["details"] as $item) {
				echo "<tr><td>";
				ccfc_product_anchor($item["id"], $item["sku"] ?: "#" . $item["id"]);
				echo "</td><td>" .
					esc_html($item["channel"]) .
					"</td><td>" .
					esc_html($item["field"]) .
					"</td><td>" .
					esc_html($item["text"]) .
					"</td></tr>";
			}
			echo "</tbody></table>";
		}
	}
	if (current_user_can("manage_options")) {
		$s = ccfc_settings(); ?>
		<h2>Scheduled Google and Meta checks</h2>
		<p>Each request sends up to 250 product records to Catalog Compiler through RapidAPI at US $0.01 per request. This monthly cap covers requests sent by this installation, including unsuccessful attempts. RapidAPI bandwidth and other applications are billed separately.</p>
		<p><?php echo esc_html(ccfc_reserved() . " of " . $s["cap"] . " requests reserved this UTC month."); ?></p>
		<form method="post" action="<?php echo esc_url(admin_url("admin-post.php")); ?>">
			<input type="hidden" name="action" value="ccfc_save"><?php wp_nonce_field("ccfc_save"); ?>
			<p><label>RapidAPI key <input type="password" name="key" autocomplete="new-password" placeholder="<?php echo esc_attr(
   	ccfc_key($s) ? "Key configured" : "Your RapidAPI key",
   ); ?>"></label>
			<label><input type="checkbox" name="clear_key" value="1"> Clear saved key</label></p>
			<p>A saved key is held in the WordPress database. Administrators can instead define <code>CATALOG_COMPILER_RAPIDAPI_KEY</code> in wp-config.php.</p>
			<p><label>Monthly request cap <input type="number" required name="cap" min="0" max="100000" value="<?php echo esc_attr(
   	$s["cap"],
   ); ?>"></label> (100 requests = US $1.00 in API fees)</p>
			<p><label>Market <select name="country"><?php foreach (["US", "GB", "FR", "DE"] as $value) {
   	echo "<option " . selected($s["country"], $value, false) . ">" . esc_html($value) . "</option>";
   } ?></select></label>
			<label>Default condition <select name="condition"><?php foreach (["new", "used", "refurbished"] as $value) {
   	echo "<option " . selected($s["condition"], $value, false) . ">" . esc_html($value) . "</option>";
   } ?></select></label></p>
			<p><label><input type="checkbox" name="enabled" value="1" <?php checked(
   	$s["enabled"],
   ); ?>> Enable daily paid checks and send product data using my RapidAPI key</label></p>
			<?php submit_button("Save settings"); ?>
		</form>
		<?php if ($s["enabled"]) { ?>
		<form method="post" action="<?php echo esc_url(admin_url("admin-post.php")); ?>">
			<input type="hidden" name="action" value="ccfc_run"><?php
   wp_nonce_field("ccfc_run");
   submit_button("Queue today’s check", "secondary");
   ?>
		</form>
		<?php } ?>
		<p><a href="https://feeds.newbsscraping.com/go/wordpress-pricing">RapidAPI pricing</a> · <a href="https://feeds.newbsscraping.com/privacy">Service privacy policy</a></p>
		<?php
	}
	echo "</div>";
}
