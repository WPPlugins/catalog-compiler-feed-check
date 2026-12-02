<?php
defined("ABSPATH") || exit();

function ccfc_product_ids($after, $through, $limit)
{
	global $wpdb;
	// Use stable IDs so deleted records and variable parents cannot shift later batches.
	return array_map(
		"intval",
		$wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation') AND post_status='publish' AND ID > %d AND ID <= %d ORDER BY ID LIMIT %d",
				$after,
				$through,
				$limit,
			),
		),
	);
}

function ccfc_product_row($id)
{
	$p = wc_get_product($id);
	if (!$p || !$p->is_type(["simple", "variation", "external"])) {
		return null;
	}
	$parent = $p->get_parent_id() ? wc_get_product($p->get_parent_id()) : null;
	if ($p->is_type("variation") && (!$parent || "publish" !== $parent->get_status())) {
		return null;
	}
	$image_id = $p->get_image_id();
	$price = $p->get_regular_price();
	$row = [
		"id" => (string) $p->get_sku("edit"),
		"title" => $p->get_name(),
		"description" => wp_strip_all_tags(
			$p->get_description() ?: ($parent ? $parent->get_description() : $p->get_short_description()),
		),
		"link" => $p->get_permalink(),
		"image_link" => $image_id ? wp_get_attachment_url($image_id) : "",
		"price" => (string) $price,
		"currency" => get_woocommerce_currency(),
		"availability" => $p->is_on_backorder(1) ? "backorder" : ($p->is_in_stock() ? "in stock" : "out of stock"),
	];
	if ("" !== $p->get_sale_price() && $p->is_on_sale()) {
		$row["sale_price"] = (string) $p->get_sale_price();
	}
	if (method_exists($p, "get_global_unique_id") && $p->get_global_unique_id()) {
		$row["gtin"] = $p->get_global_unique_id();
	}
	$brands = wp_get_post_terms($parent ? $parent->get_id() : $id, "product_brand", ["fields" => "names"]);
	if (!is_wp_error($brands) && $brands) {
		$row["brand"] = implode(", ", $brands);
	}
	if ($parent) {
		$row["item_group_id"] = $parent->get_sku() ?: (string) $parent->get_id();
		foreach (["color", "size", "material", "pattern"] as $attribute) {
			$value = $p->get_attribute("pa_" . $attribute) ?: $p->get_attribute($attribute);
			if ($value) {
				$row[$attribute] = $value;
			}
		}
	}
	return $row;
}

function ccfc_local_findings($row)
{
	$issues = [];
	if ("" === trim($row["id"])) {
		$issues[] = "Supply a unique SKU.";
	}
	if ("" === trim($row["title"])) {
		$issues[] = "Add the product title.";
	}
	$image = wp_parse_url((string) $row["image_link"]);
	if (
		empty($image["host"]) ||
		!in_array($image["scheme"] ?? "", ["http", "https"], true) ||
		isset($image["user"]) ||
		isset($image["pass"])
	) {
		$issues[] = "Set a primary product image with a public HTTP or HTTPS URL.";
	}
	if (!is_numeric($row["price"]) || (float) $row["price"] <= 0) {
		$issues[] = "Set a positive regular price.";
	}
	return $issues;
}

function ccfc_edit_link($id)
{
	if (!$id) {
		return "";
	}
	$parent = wp_get_post_parent_id($id);
	$url = get_edit_post_link($parent ?: $id, "raw");
	return $url ? $url . ($parent ? "#variable_product_options" : "") : "";
}
