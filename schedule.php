<?php
defined("ABSPATH") || exit();

function ccfc_settings()
{
	return wp_parse_args(get_option("ccfc_settings", []), [
		"enabled" => false,
		"cap" => 0,
		"key" => "",
		"condition" => "new",
		"country" => "US",
	]);
}
function ccfc_key($s)
{
	return defined("CATALOG_COMPILER_RAPIDAPI_KEY") ? trim(CATALOG_COMPILER_RAPIDAPI_KEY) : $s["key"];
}
function ccfc_meter_name()
{
	return "ccfc_usage_" . gmdate("Ym");
}
function ccfc_reserved()
{
	global $wpdb;
	return (int) $wpdb->get_var(
		$wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", ccfc_meter_name()),
	);
}
// Conditional SQL makes budget reservations atomic across concurrent cron workers.
function ccfc_reserve($limit)
{
	global $wpdb;
	$name = ccfc_meter_name();
	$wpdb->query(
		$wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,'0','no')",
			$name,
		),
	);
	return 1 ===
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value=CAST(option_value AS UNSIGNED)+1 WHERE option_name=%s AND CAST(option_value AS UNSIGNED)<%d",
				$name,
				$limit,
			),
		);
}
function ccfc_lock()
{
	global $wpdb;
	$token = time() . ":" . wp_generate_uuid4();
	$new = $wpdb->query(
		$wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES ('ccfc_job_lock',%s,'no')",
			$token,
		),
	);
	if (1 === $new) {
		return $token;
	}
	$old = $wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name='ccfc_job_lock'");
	if (
		$old &&
		(int) $old < time() - 300 &&
		1 ===
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value=%s WHERE option_name='ccfc_job_lock' AND option_value=%s",
					$token,
					$old,
				),
			)
	) {
		return $token;
	}
	return false;
}
function ccfc_unlock($token)
{
	global $wpdb;
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name='ccfc_job_lock' AND option_value=%s",
			$token,
		),
	);
}
function ccfc_deactivate()
{
	wp_clear_scheduled_hook("ccfc_daily");
	wp_clear_scheduled_hook("ccfc_batch");
	$s = ccfc_settings();
	$s["enabled"] = false;
	update_option("ccfc_settings", $s, false);
}
function ccfc_queue()
{
	if (!wp_next_scheduled("ccfc_batch")) {
		wp_schedule_single_event(time() + 65, "ccfc_batch");
	}
}
function ccfc_new_run($after = 0)
{
	global $wpdb;
	return [
		"day" => gmdate("Y-m-d"),
		"status" => "queued",
		"cursor" => $after,
		"through" => (int) $wpdb->get_var(
			"SELECT MAX(ID) FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation') AND post_status='publish'",
		),
		"checked" => 0,
		"calls" => 0,
		"issues" => 0,
		"details" => [],
		"message" => "",
		"next" => 0,
	];
}
function ccfc_start()
{
	$s = ccfc_settings();
	if (!function_exists("wc_get_product") || !$s["enabled"] || !ccfc_key($s)) {
		return;
	}
	$lock = ccfc_lock();
	if (!$lock) {
		return;
	}
	try {
		$prev = get_option("ccfc_run", []);
		if (isset($prev["status"]) && in_array($prev["status"], ["queued", "sending"], true)) {
			ccfc_queue();
			return;
		}
		if (isset($prev["day"]) && gmdate("Y-m-d") === $prev["day"]) {
			return;
		}
		update_option("ccfc_run", ccfc_new_run(), false);
		ccfc_queue();
	} finally {
		ccfc_unlock($lock);
	}
}
function ccfc_tick()
{
	if (!function_exists("wc_get_product")) {
		return;
	}
	$lock = ccfc_lock();
	if (!$lock) {
		ccfc_queue();
		return;
	}
	try {
		$s = ccfc_settings();
		$run = get_option("ccfc_run", []);
		if (!$s["enabled"] || !ccfc_key($s) || empty($run["status"])) {
			return;
		}
		if ("sending" === $run["status"]) {
			$run["status"] = "stopped";
			$run["message"] =
				"The previous request was interrupted. Check RapidAPI usage. It will not be retried.";
			update_option("ccfc_run", $run, false);
			return;
		}
		if ("queued" !== $run["status"]) {
			return;
		}
		if (time() < $run["next"]) {
			ccfc_queue();
			return;
		}
		ccfc_process($run, $s);
	} finally {
		ccfc_unlock($lock);
	}
}
function ccfc_process($run, $s, $once = false)
{
	$option = $once ? "ccfc_once_run" : "ccfc_run";
	$ids = ccfc_product_ids($run["cursor"], $run["through"], 250);
	$items = [];
	$post_ids = [];
	$bytes = 2;
	foreach ($ids as $id) {
		$row = ccfc_product_row($id);
		if ($row) {
			$encoded = wp_json_encode($row);
			if (false === $encoded || strlen($encoded) + 2 > 1000000) {
				$run["status"] = "stopped";
				$run["message"] = "Product " . $id . " exceeds the request limit or could not be encoded.";
				update_option($option, $run, false);
				return;
			}
			if ($bytes + strlen($encoded) + ($items ? 1 : 0) > 1000000) {
				break;
			}
			$bytes += strlen($encoded) + ($items ? 1 : 0);
			$items[] = $row;
			$post_ids[] = $id;
		}
		$run["cursor"] = $id;
	}
	if ($items) {
		if (!ccfc_reserve($s["cap"])) {
			$run["status"] = "stopped";
			$run["message"] = "Monthly request allowance exhausted or reservation unavailable.";
			update_option($option, $run, false);
			return;
		}
		$run["calls"]++;
		$run["status"] = "sending";
		$run["next"] = time() + 65;
		if (!update_option($option, $run, false)) {
			return;
		}
		$lang = in_array($s["country"], ["DE", "FR"], true) ? strtolower($s["country"]) : "en";
		$targets = [];
		foreach (["google" => "tsv", "meta" => "csv"] as $channel => $format) {
			$targets[] = [
				"channel" => $channel,
				"country" => $s["country"],
				"language" => $lang,
				"format" => $format,
			];
		}
		$body = [
			"source" => [
				"format" => "json",
				"products" => $items,
				"defaultCurrency" => get_woocommerce_currency(),
				"defaultCondition" => $s["condition"],
			],
			"targets" => $targets,
			"includeFeed" => false,
		];
		$response = wp_remote_post("https://catalog-compiler.p.rapidapi.com/v1/catalog/compile", [
			"timeout" => 25,
			"redirection" => 0,
			"headers" => [
				"Content-Type" => "application/json",
				"X-RapidAPI-Host" => "catalog-compiler.p.rapidapi.com",
				"X-RapidAPI-Key" => ccfc_key($s),
			],
			"body" => wp_json_encode($body),
		]);
		$data = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
		$ok =
			!is_wp_error($response) &&
			200 === wp_remote_retrieve_response_code($response) &&
			isset($data["totalProducts"], $data["results"]) &&
			$data["totalProducts"] === count($items) &&
			is_array($data["results"]) &&
			count($data["results"]) === 2;
		$seen = [];
		foreach ($ok ? $data["results"] : [] as $result) {
			$channel = $result["target"]["channel"] ?? "";
			if (
				!in_array($channel, ["google", "meta"], true) ||
				isset($seen[$channel]) ||
				!isset($result["issues"], $result["valid"], $result["invalid"]) ||
				!is_array($result["issues"]) ||
				!is_int($result["valid"]) ||
				!is_int($result["invalid"]) ||
				$result["valid"] < 0 ||
				$result["invalid"] < 0 ||
				$result["valid"] + $result["invalid"] !== count($items)
			) {
				$ok = false;
				break;
			}
			$seen[$channel] = true;
		}
		if (!$ok) {
			$run["status"] = "stopped";
			$run["message"] =
				"RapidAPI did not return a complete report. Check billing and credentials before the next run.";
			update_option($option, $run, false);
			return;
		}
		$run["checked"] += count($items);
		foreach ($data["results"] as $result) {
			$channel = $result["target"]["channel"];
			$run["valid"][$channel] = ($run["valid"][$channel] ?? 0) + $result["valid"];
			$run["invalid"][$channel] = ($run["invalid"][$channel] ?? 0) + $result["invalid"];
			foreach ($result["issues"] as $issue) {
				if (!in_array($issue["severity"] ?? "", ["error", "warning"], true)) {
					continue;
				}
				$run["issues"]++;
				if (count($run["details"]) < 200) {
					$run["details"][] = [
						"id" => $post_ids[$issue["productIndex"] ?? -1] ?? 0,
						"sku" => $issue["productId"] ?? "",
						"field" => $issue["field"] ?? "",
						"text" => $issue["message"] ?? "",
						"channel" => $result["target"]["channel"],
					];
				}
			}
		}
	}
	$run["status"] =
		!$ids || $run["cursor"] >= $run["through"] || (count($ids) < 250 && end($ids) === $run["cursor"])
			? "complete"
			: "queued";
	if ($once) {
		$more = "queued" === $run["status"];
		$run["status"] = "complete";
		$run["message"] = $items ? "" : "No eligible products in this batch. No request was sent.";
		if ($more) {
			$run["message"] = trim($run["message"] . " More catalog entries remain outside this check.");
		}
	}
	update_option($option, $run, false);
	if ("queued" === $run["status"]) {
		ccfc_queue();
	}
}
