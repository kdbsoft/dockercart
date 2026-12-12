<?php
class ModelCatalogProduct extends Model
{
    /**
     * Resolves the Advanced Description payload of a save: the mode flag,
     * the shared section structure JSON and the per-language section texts
     * JSON (Dockcart\Description\Sections::resolveSave() owns the rules -
     * stored-halves fallback and the first-enable conversion included).
     *
     * @param array $data the posted form data
     * @param string $stored_structure_json the stored advanced_description
     * @param array $stored_descriptions language_id => stored description row
     * @return array{0: int, 1: string, 2: array<int, string>} flag, structure JSON, per-language content JSON
     */
    private function advancedDescriptionData(array $data, string $stored_structure_json = "", array $stored_descriptions = [], int $stored_use = 0)
    {
        return \Dockercart\Description\Sections::resolveSave($data, "product_description", $stored_structure_json, $stored_descriptions, $stored_use);
    }

    public function addProduct($data)
    {
        // For configurable products the head price is derived from variants (readonly range in form) — ignore posted price
        if (!empty($data['product_configurable']['is_configurable'])) {
            $data['price'] = 0;
            // Weight/dimensions are readonly ranges from variants in the form —
            // never persist the range text into the head row.
            $data['weight'] = 0;
            $data['length'] = 0;
            $data['width'] = 0;
            $data['height'] = 0;
            unset($data['product_customer_group_price']);
        }

        // Advanced Description: resolve the mode flag, the shared section
        // structure and the per-language section texts before the row write
        // (advancedDescriptionData also seeds the first-enable conversion).
        [$advanced_flag, $advanced_json, $advanced_content] = $this->advancedDescriptionData($data);

        $this->db->query(
            "INSERT INTO " .
                DB_PREFIX .
                "product SET model = '" .
                $this->db->escape($data["model"]) .
                "', main_category_id = '" .
                (int) ($data["main_category_id"] ?? 0) .
                "', sku = '" .
                $this->db->escape($data["sku"]) .
                "', upc = '" .
                $this->db->escape($data["upc"]) .
                "', ean = '" .
                $this->db->escape($data["ean"]) .
                "', jan = '" .
                $this->db->escape($data["jan"]) .
                "', isbn = '" .
                $this->db->escape($data["isbn"]) .
                "', mpn = '" .
                $this->db->escape($data["mpn"]) .
                "', quantity = '" .
                (float) $data["quantity"] .
                "', minimum = '" .
                (float) $data["minimum"] .
                "', quantity_step = '" .
                (float) $data["quantity_step"] .
                "', subtract = '" .
                (int) $data["subtract"] .
                "', preorder = '" .
                (int) ($data["preorder"] ?? 0) .
                "', discontinued = '" .
                (int) ($data["discontinued"] ?? 0) .
                "', digital = '" .
                (int) ($data["digital"] ?? 0) .
                "', no_online_payment = '" .
                (int) ($data["no_online_payment"] ?? 0) .
                "', date_available = '" .
                $this->db->escape($data["date_available"]) .
                "', manufacturer_id = '" .
                (int) $data["manufacturer_id"] .
                "', price = '" .
                (float) $data["price"] .
                "', call_for_price = '" .
                (int) ($data["call_for_price"] ?? 0) .
                "', points = '" .
                (int) $data["points"] .
                "', currency_id = '" .
                (int) ($data["currency_id"] ?? 0) .
                "', weight = '" .
                (float) $data["weight"] .
                "', weight_class_id = '" .
                (int) $data["weight_class_id"] .
                "', length = '" .
                (float) $data["length"] .
                "', width = '" .
                (float) $data["width"] .
                "', height = '" .
                (float) $data["height"] .
                "', length_class_id = '" .
                (int) $data["length_class_id"] .
                "', status = '" .
                (int) $data["status"] .
                "', tax_class_id = '" .
                (int) ($data["tax_class_id"] ?? 0) .
                "', sort_order = '" .
                (int) $data["sort_order"] .
                "', use_advanced_description = '" .
                $advanced_flag .
                "', advanced_description = '" .
                $this->db->escape($advanced_json) .
                "', date_added = NOW(), date_modified = NOW()",
        );

        $product_id = $this->db->getLastId();

        if (isset($data["image"])) {
            $this->db->query(
                "UPDATE " .
                    DB_PREFIX .
                    "product SET image = '" .
                    $this->db->escape($data["image"]) .
                    "' WHERE product_id = '" .
                    (int) $product_id .
                    "'",
            );
        }

        if (isset($data["model_3d"])) {
            $this->db->query(
                "UPDATE " .
                    DB_PREFIX .
                    "product SET model_3d = '" .
                    $this->db->escape($data["model_3d"]) .
                    "' WHERE product_id = '" .
                    (int) $product_id .
                    "'",
            );
        }

        if (isset($data["image_360"])) {
            $this->db->query(
                "UPDATE " .
                    DB_PREFIX .
                    "product SET image_360 = '" .
                    $this->db->escape($data["image_360"]) .
                    "' WHERE product_id = '" .
                    (int) $product_id .
                    "'",
            );
        }

        foreach ($data["product_description"] as $language_id => $value) {
            $this->db->query(
                "INSERT INTO " .
                    DB_PREFIX .
                    "product_description SET product_id = '" .
                    (int) $product_id .
                    "', language_id = '" .
                    (int) $language_id .
                    "', name = '" .
                    $this->db->escape($value["name"]) .
                    "', description = '" .
                    $this->db->escape($value["description"]) .
                    "', tag = '" .
                    $this->db->escape($value["tag"]) .
                    "', meta_title = '" .
                    $this->db->escape($value["meta_title"]) .
                    "', meta_description = '" .
                    $this->db->escape($value["meta_description"]) .
                    "', meta_keyword = '" .
                    $this->db->escape($value["meta_keyword"]) .
                    "', advanced_content = '" .
                    $this->db->escape($advanced_content[(int) $language_id] ?? "") .
                    "'",
            );
        }

        if (isset($data["product_store"])) {
            foreach ($data["product_store"] as $store_id) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_to_store SET product_id = '" .
                        (int) $product_id .
                        "', store_id = '" .
                        (int) $store_id .
                        "'",
                );
            }
        }

        if (isset($data["product_attribute"])) {
            foreach ($data["product_attribute"] as $product_attribute) {
                if ($product_attribute["attribute_id"]) {
                    // Removes duplicates
                    $this->db->query(
                        "DELETE FROM " .
                            DB_PREFIX .
                            "product_attribute WHERE product_id = '" .
                            (int) $product_id .
                            "' AND attribute_id = '" .
                            (int) $product_attribute["attribute_id"] .
                            "'",
                    );

                    foreach (
                        $product_attribute["product_attribute_description"]
                        as $language_id => $product_attribute_description
                    ) {
                        $this->db->query(
                            "DELETE FROM " .
                                DB_PREFIX .
                                "product_attribute WHERE product_id = '" .
                                (int) $product_id .
                                "' AND attribute_id = '" .
                                (int) $product_attribute["attribute_id"] .
                                "' AND language_id = '" .
                                (int) $language_id .
                                "'",
                        );

                        $this->db->query(
                            "INSERT INTO " .
                                DB_PREFIX .
                                "product_attribute SET product_id = '" .
                                (int) $product_id .
                                "', attribute_id = '" .
                                (int) $product_attribute["attribute_id"] .
                                "', language_id = '" .
                                (int) $language_id .
                                "', text = '" .
                                $this->db->escape(
                                    $this->normalizeAttributeText($product_attribute_description["text"] ?? ""),
                                ) .
                                "'",
                        );
                    }
                }
            }
        }

        $axis_option_ids = $this->getAxisOptionIdsForGuard($data, 0);

        if (isset($data["product_option"])) {
            foreach ($data["product_option"] as $product_option) {
                if (
                    $product_option["type"] == "select" ||
                    $product_option["type"] == "radio" ||
                    $product_option["type"] == "checkbox" ||
                    $product_option["type"] == "image" ||
                    $product_option["type"] == "color"
                ) {
                    if (isset($product_option["product_option_value"])) {
                        $this->db->query(
                            "INSERT INTO " .
                                DB_PREFIX .
                                "product_option SET product_id = '" .
                                (int) $product_id .
                                "', option_id = '" .
                                (int) $product_option["option_id"] .
                                "', required = '" .
                                (int) ($product_option["required"] ?? 0) .
                                "'",
                        );

                        $product_option_id = $this->db->getLastId();

                        $is_axis = in_array((int)$product_option["option_id"], $axis_option_ids, true);

                        foreach (
                            $product_option["product_option_value"]
                            as $product_option_value
                        ) {
                            $pov_price = $is_axis ? 0 : (float) $product_option_value["price"];
                            $pov_points = $is_axis ? 0 : (int) $product_option_value["points"];
                            $pov_weight = $is_axis ? 0 : (float) $product_option_value["weight"];

                            $this->db->query(
                                "INSERT INTO " .
                                    DB_PREFIX .
                                    "product_option_value SET product_option_id = '" .
                                    (int) $product_option_id .
                                    "', product_id = '" .
                                    (int) $product_id .
                                    "', option_id = '" .
                                    (int) $product_option["option_id"] .
                                    "', option_value_id = '" .
                                    (int) ($product_option_value[
                                        "option_value_id"
                                    ] ?? 0) .
                                    "', price = '" .
                                    $pov_price .
                                    "', price_prefix = '" .
                                    $this->db->escape(
                                        $product_option_value["price_prefix"] ?? '+',
                                    ) .
                                    "', points = '" .
                                    $pov_points .
                                    "', points_prefix = '" .
                                    $this->db->escape(
                                        $product_option_value["points_prefix"] ?? '+',
                                    ) .
                                    "', weight = '" .
                                    $pov_weight .
                                    "', weight_prefix = '" .
                                    $this->db->escape(
                                        $product_option_value["weight_prefix"] ?? '+',
                                    ) .
                                    "', is_hit = '" .
                                    (int) ($product_option_value["is_hit"] ?? 0) .
                                    "', sort_order = '" . (int) ($product_option_value["sort_order"] ?? 0) . "'",
                            );

                            $product_option_value_id = $this->db->getLastId();

                            if (
                                isset(
                                    $product_option_value[
                                        "customer_group_prices"
                                    ],
                                )
                            ) {
                                foreach (
                                    $product_option_value[
                                        "customer_group_prices"
                                    ]
                                    as $cg_price
                                ) {
                                    $this->db->query(
                                        "INSERT INTO " .
                                            DB_PREFIX .
                                            "dockercart_product_option_value_customer_group_price SET product_option_value_id = '" .
                                            (int) $product_option_value_id .
                                            "', customer_group_id = '" .
                                            (int) $cg_price[
                                                "customer_group_id"
                                            ] .
                                            "', price = '" .
                                            (float) $cg_price["price"] .
                                            "', price_prefix = '" .
                                            $this->db->escape(
                                                $cg_price["price_prefix"],
                                            ) .
                                            "'",
                                    );
                                }
                            }
                        }
                    }
                } else {
                    $this->db->query(
                        "INSERT INTO " .
                            DB_PREFIX .
                            "product_option SET product_id = '" .
                            (int) $product_id .
                            "', option_id = '" .
                            (int) $product_option["option_id"] .
                            "', value = '" .
                            $this->db->escape($product_option["value"]) .
                            "', required = '" .
                            (int) $product_option["required"] .
                            "'",
                    );
                }
            }
        }

        // Promotions: rows bound to a variant go to the variant promo tables,
        // the rest stay product-level (see saveProductPromotions()).
        $this->saveProductPromotions($product_id, $data);

        if (isset($data["product_gift"])) {
            foreach ($data["product_gift"] as $product_gift) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_gift SET product_id = '" .
                        (int) $product_id .
                        "', gift_product_id = '" .
                        (int) $product_gift["gift_product_id"] .
                        "', minimum_quantity = '" .
                        (int) $product_gift["minimum_quantity"] .
                        "', date_start = '" .
                        $this->db->escape($product_gift["date_start"]) .
                        "', date_end = '" .
                        $this->db->escape($product_gift["date_end"]) .
                        "', auto_renew = '" .
                        (int) (!empty($product_gift["auto_renew"])) .
                        "', date_added = '" .
						$this->db->escape(!empty($product_gift['date_added']) ? $product_gift['date_added'] : date('Y-m-d H:i:s')) .
						"'",
                );
            }
        }

        if (isset($data["product_bxgy"])) {
            foreach ($data["product_bxgy"] as $product_bxgy) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_bxgy SET product_id = '" .
                        (int) $product_id .
                        "', reward_product_id = '" .
                        (int) $product_bxgy["reward_product_id"] .
                        "', trigger_quantity = '" .
                        (int) $product_bxgy["trigger_quantity"] .
                        "', discount_type = '" .
                        "percentage" .
                        "', discount_value = '" .
                        (float) $product_bxgy["discount_value"] .
                        "', date_start = '" .
                        $this->db->escape($product_bxgy["date_start"]) .
                        "', date_end = '" .
                        $this->db->escape($product_bxgy["date_end"]) .
                        "', auto_renew = '" .
                        (int) (!empty($product_bxgy["auto_renew"])) .
                        "', date_added = '" .
						$this->db->escape(!empty($product_bxgy['date_added']) ? $product_bxgy['date_added'] : date('Y-m-d H:i:s')) .
						"'",
                );
            }
        }

        if (isset($data["product_customer_group_price"])) {
            foreach (
                $data["product_customer_group_price"]
                as $product_customer_group_price
            ) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "dockercart_product_customer_group_price SET product_id = '" .
                        (int) $product_id .
                        "', customer_group_id = '" .
                        (int) $product_customer_group_price[
                            "customer_group_id"
                        ] .
                        "', price = '" .
                        (float) $product_customer_group_price["price"] .
                        "'",
                );
            }
        }

        if (isset($data["product_image"])) {
            foreach ($data["product_image"] as $product_image) {
                $language_id = !empty($product_image["language_id"]) ? (int) $product_image["language_id"] : "NULL";
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_image SET product_id = '" .
                        (int) $product_id .
                        "', language_id = " .
                        $language_id .
                        ", image = '" .
                        $this->db->escape($product_image["image"]) .
                        "', sort_order = '" .
                        (int) $product_image["sort_order"] .
                        "'",
                );
            }
        }

        if (isset($data["product_video"])) {
            foreach ($data["product_video"] as $product_video) {
                $language_id = !empty($product_video["language_id"]) ? (int) $product_video["language_id"] : "NULL";
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_video SET product_id = '" .
                        (int) $product_id .
                        "', language_id = " .
                        $language_id .
                        ", video_type = '" .
                        $this->db->escape($product_video["video_type"]) .
                        "', video = '" .
                        $this->db->escape($product_video["video"]) .
                        "', sort_order = '" .
                        (int) $product_video["sort_order"] .
                        "'",
                );
            }
        }

        if (isset($data["product_download"])) {
            foreach ($data["product_download"] as $download_id) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_to_download SET product_id = '" .
                        (int) $product_id .
                        "', download_id = '" .
                        (int) $download_id .
                        "'",
                );
            }
        }

        if (isset($data["product_category"])) {
            foreach ($data["product_category"] as $category_id) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_to_category SET product_id = '" .
                        (int) $product_id .
                        "', category_id = '" .
                        (int) $category_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_attribute WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (!empty($data["product_attribute"])) {
            foreach ($data["product_attribute"] as $product_attribute) {
                if ($product_attribute["attribute_id"]) {
                    // Removes duplicates
                    $this->db->query(
                        "DELETE FROM " .
                            DB_PREFIX .
                            "product_attribute WHERE product_id = '" .
                            (int) $product_id .
                            "' AND attribute_id = '" .
                            (int) $product_attribute["attribute_id"] .
                            "'",
                    );

                    foreach (
                        $product_attribute["product_attribute_description"]
                        as $language_id => $product_attribute_description
                    ) {
                        $this->db->query(
                            "DELETE FROM " .
                                DB_PREFIX .
                                "product_attribute WHERE product_id = '" .
                                (int) $product_id .
                                "' AND attribute_id = '" .
                                (int) $product_attribute["attribute_id"] .
                                "' AND language_id = '" .
                                (int) $language_id .
                                "'",
                        );

                        $this->db->query(
                            "INSERT INTO " .
                                DB_PREFIX .
                                "product_attribute SET product_id = '" .
                                (int) $product_id .
                                "', attribute_id = '" .
                                (int) $product_attribute["attribute_id"] .
                                "', language_id = '" .
                                (int) $language_id .
                                "', text = '" .
                                $this->db->escape(
                                    $this->normalizeAttributeText($product_attribute_description["text"] ?? ""),
                                ) .
                                "'",
                        );
                    }
                }
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "dockercart_product_option_value_customer_group_price WHERE product_option_value_id IN (SELECT product_option_value_id FROM " .
                DB_PREFIX .
                "product_option_value WHERE product_id = '" .
                (int) $product_id .
                "')",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_option_value WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_option WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_option"])) {
            foreach ($data["product_option"] as $product_option) {
                if (
                    $product_option["type"] == "select" ||
                    $product_option["type"] == "radio" ||
                    $product_option["type"] == "checkbox" ||
                    $product_option["type"] == "image" ||
                    $product_option["type"] == "color"
                ) {
                    if (isset($product_option["product_option_value"])) {
                        $this->db->query(
                            "INSERT INTO " .
                                DB_PREFIX .
                                "product_option SET product_option_id = '" .
                                (int) $product_option["product_option_id"] .
                                "', product_id = '" .
                                (int) $product_id .
                                "', option_id = '" .
                                (int) $product_option["option_id"] .
                                "', required = '" .
                                (int) ($product_option["required"] ?? 0) .
                                "'",
                        );

                        $product_option_id = $this->db->getLastId();

                        $is_axis = in_array((int)$product_option["option_id"], $axis_option_ids, true);

                        foreach (
                            $product_option["product_option_value"]
                            as $product_option_value
                        ) {
                            $pov_price = $is_axis ? 0 : (float) $product_option_value["price"];
                            $pov_points = $is_axis ? 0 : (int) $product_option_value["points"];
                            $pov_weight = $is_axis ? 0 : (float) $product_option_value["weight"];

                            $this->db->query(
                                "INSERT INTO " .
                                    DB_PREFIX .
                                    "product_option_value SET product_option_id = '" .
                                    (int) $product_option_id .
                                    "', product_id = '" .
                                    (int) $product_id .
                                    "', option_id = '" .
                                    (int) $product_option["option_id"] .
                                    "', option_value_id = '" .
                                    (int) ($product_option_value[
                                        "option_value_id"
                                    ] ?? 0) .
                                    "', price = '" .
                                    $pov_price .
                                    "', price_prefix = '" .
                                    $this->db->escape(
                                        $product_option_value["price_prefix"] ?? '+',
                                    ) .
                                    "', points = '" .
                                    $pov_points .
                                    "', points_prefix = '" .
                                    $this->db->escape(
                                        $product_option_value["points_prefix"] ?? '+',
                                    ) .
                                    "', weight = '" .
                                    $pov_weight .
                                    "', weight_prefix = '" .
                                    $this->db->escape(
                                        $product_option_value["weight_prefix"] ?? '+',
                                    ) .
                                    "', is_hit = '" .
                                    (int) ($product_option_value["is_hit"] ?? 0) .
                                    "', sort_order = '" . (int) ($product_option_value["sort_order"] ?? 0) . "'",
                            );

                            $product_option_value_id = $this->db->getLastId();

                            if (
                                isset(
                                    $product_option_value[
                                        "customer_group_prices"
                                    ],
                                )
                            ) {
                                foreach (
                                    $product_option_value[
                                        "customer_group_prices"
                                    ]
                                    as $cg_price
                                ) {
                                    $this->db->query(
                                        "INSERT INTO " .
                                            DB_PREFIX .
                                            "dockercart_product_option_value_customer_group_price SET product_option_value_id = '" .
                                            (int) $product_option_value_id .
                                            "', customer_group_id = '" .
                                            (int) $cg_price[
                                                "customer_group_id"
                                            ] .
                                            "', price = '" .
                                            (float) $cg_price["price"] .
                                            "', price_prefix = '" .
                                            $this->db->escape(
                                                $cg_price["price_prefix"],
                                            ) .
                                            "'",
                                    );
                                }
                            }
                        }
                    }
                } else {
                    $this->db->query(
                        "INSERT INTO " .
                            DB_PREFIX .
                            "product_option SET product_id = '" .
                            (int) $product_id .
                            "', option_id = '" .
                            (int) $product_option["option_id"] .
                            "', value = '" .
                            $this->db->escape($product_option["value"]) .
                            "', required = '" .
                            (int) $product_option["required"] .
                            "'",
                    );
                }
            }
        }

        if (isset($data["product_gift"])) {
            foreach ($data["product_gift"] as $product_gift) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_gift SET product_id = '" .
                        (int) $product_id .
                        "', gift_product_id = '" .
                        (int) $product_gift["gift_product_id"] .
                        "', minimum_quantity = '" .
                        (int) $product_gift["minimum_quantity"] .
                        "', date_start = '" .
                        $this->db->escape($product_gift["date_start"]) .
                        "', date_end = '" .
                        $this->db->escape($product_gift["date_end"]) .
                        "', auto_renew = '" .
                        (int) (!empty($product_gift["auto_renew"])) .
                        "', date_added = '" .
						$this->db->escape(!empty($product_gift['date_added']) ? $product_gift['date_added'] : date('Y-m-d H:i:s')) .
						"'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_bxgy WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_bxgy"])) {
            foreach ($data["product_bxgy"] as $product_bxgy) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_bxgy SET product_id = '" .
                        (int) $product_id .
                        "', reward_product_id = '" .
                        (int) $product_bxgy["reward_product_id"] .
                        "', trigger_quantity = '" .
                        (int) $product_bxgy["trigger_quantity"] .
                        "', discount_type = '" .
                        "percentage" .
                        "', discount_value = '" .
                        (float) $product_bxgy["discount_value"] .
                        "', date_start = '" .
                        $this->db->escape($product_bxgy["date_start"]) .
                        "', date_end = '" .
                        $this->db->escape($product_bxgy["date_end"]) .
                        "', auto_renew = '" .
                        (int) (!empty($product_bxgy["auto_renew"])) .
                        "', date_added = '" .
						$this->db->escape(!empty($product_bxgy['date_added']) ? $product_bxgy['date_added'] : date('Y-m-d H:i:s')) .
						"'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "dockercart_product_customer_group_price WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_customer_group_price"])) {
            foreach (
                $data["product_customer_group_price"]
                as $product_customer_group_price
            ) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "dockercart_product_customer_group_price SET product_id = '" .
                        (int) $product_id .
                        "', customer_group_id = '" .
                        (int) $product_customer_group_price[
                            "customer_group_id"
                        ] .
                        "', price = '" .
                        (float) $product_customer_group_price["price"] .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_image WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_image"])) {
            foreach ($data["product_image"] as $product_image) {
                $language_id = !empty($product_image["language_id"]) ? (int) $product_image["language_id"] : "NULL";
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_image SET product_id = '" .
                        (int) $product_id .
                        "', language_id = " .
                        $language_id .
                        ", image = '" .
                        $this->db->escape($product_image["image"]) .
                        "', sort_order = '" .
                        (int) $product_image["sort_order"] .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_to_download WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_download"])) {
            foreach ($data["product_download"] as $download_id) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_to_download SET product_id = '" .
                        (int) $product_id .
                        "', download_id = '" .
                        (int) $download_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_to_category WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_category"])) {
            foreach ($data["product_category"] as $category_id) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_to_category SET product_id = '" .
                        (int) $product_id .
                        "', category_id = '" .
                        (int) $category_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_related WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_related"])) {
            foreach ($data["product_related"] as $related_id) {
                $this->db->query(
                    "DELETE FROM " .
                        DB_PREFIX .
                        "product_related WHERE product_id = '" .
                        (int) $product_id .
                        "' AND related_id = '" .
                        (int) $related_id .
                        "'",
                );
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_related SET product_id = '" .
                        (int) $product_id .
                        "', related_id = '" .
                        (int) $related_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_related_category WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        $related_category_ids = array_unique(array_map("intval", (array) ($data["product_related_category"] ?? [])));
        foreach ($related_category_ids as $related_category_id) {
            if ($related_category_id > 0) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_related_category SET product_id = '" .
                        (int) $product_id .
                        "', category_id = '" .
                        $related_category_id .
                        "'",
                );
            }
        }


        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_upsell WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_upsell"])) {
            foreach ($data["product_upsell"] as $upsell_id) {
                $this->db->query(
                    "DELETE FROM " .
                        DB_PREFIX .
                        "product_upsell WHERE product_id = '" .
                        (int) $product_id .
                        "' AND upsell_id = '" .
                        (int) $upsell_id .
                        "'",
                );
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_upsell SET product_id = '" .
                        (int) $product_id .
                        "', upsell_id = '" .
                        (int) $upsell_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_accessory WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_accessory"])) {
            foreach ($data["product_accessory"] as $accessory_id) {
                $this->db->query(
                    "DELETE FROM " .
                        DB_PREFIX .
                        "product_accessory WHERE product_id = '" .
                        (int) $product_id .
                        "' AND accessory_id = '" .
                        (int) $accessory_id .
                        "'",
                );
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_accessory SET product_id = '" .
                        (int) $product_id .
                        "', accessory_id = '" .
                        (int) $accessory_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_fbt WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        $fbt_ids = array_unique(array_map("intval", (array) ($data["product_fbt"] ?? [])));
        foreach ($fbt_ids as $fbt_id) {
            if ($fbt_id > 0 && $fbt_id !== (int) $product_id) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_fbt SET product_id = '" .
                        (int) $product_id .
                        "', fbt_id = '" .
                        $fbt_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_reward WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_reward"])) {
            foreach ($data["product_reward"] as $customer_group_id => $value) {
                if ((int) $value["points"] > 0) {
                    $this->db->query(
                        "INSERT INTO " .
                            DB_PREFIX .
                            "product_reward SET product_id = '" .
                            (int) $product_id .
                            "', customer_group_id = '" .
                            (int) $customer_group_id .
                            "', points = '" .
                            (int) $value["points"] .
                            "'",
                    );
                }
            }
        }

        // SEO URL
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "seo_url WHERE query = 'product_id=" .
                (int) $product_id .
                "'",
        );
        $seo_url_updated = true;

        if (isset($data["product_seo_url"])) {
            foreach ($data["product_seo_url"] as $store_id => $language) {
                foreach ($language as $language_id => $keyword) {
                    if (!empty($keyword)) {
                        $this->db->query(
                            "INSERT INTO " .
                                DB_PREFIX .
                                "seo_url SET store_id = '" .
                                (int) $store_id .
                                "', language_id = '" .
                                (int) $language_id .
                                "', query = 'product_id=" .
                                (int) $product_id .
                                "', keyword = '" .
                                $this->db->escape($keyword) .
                                "'",
                        );
                    }
                }
            }
        }

        if ($seo_url_updated) {
            $this->load->model("design/seo_url");
            $this->model_design_seo_url->invalidateSeoUrlCache();
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_to_layout WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_layout"])) {
            foreach ($data["product_layout"] as $store_id => $layout_id) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_to_layout SET product_id = '" .
                        (int) $product_id .
                        "', store_id = '" .
                        (int) $store_id .
                        "', layout_id = '" .
                        (int) $layout_id .
                        "'",
                );
            }
        }

        if (isset($data['product_configurable'])) {
            $pc = new ProductConfigurable($this->registry);

            if (!empty($data['product_configurable']['is_configurable'])) {
                $pc->setConfigurable($product_id, 1);
                $option_ids = isset($data['product_configurable']['configurable_options']) ? $data['product_configurable']['configurable_options'] : array();
                $pc->setConfigurableOptions($product_id, $option_ids);
                $pc->rebuildVariantHashes($product_id);
            }
        }

        // Route the quantity from the form through the warehouse layer: it lands
        // as an adjustment delta on the default warehouse (journal + cache
        // recompute), so the cache can never diverge from the source of truth.
        // For configurable products the head row is skipped (their variants
        // own the stock) and setTotalQuantity() is a no-op.
        $warehouse = new DockercartWarehouse($this->registry);
        $warehouse->setTotalQuantity((int) $product_id, (float) $data["quantity"], 0, array("reference" => "product-form"));

        if (isset($data['product_file'])) {
            $this->load->model('catalog/product_file');
            $this->model_catalog_product_file->saveFiles($product_id, (array) $data['product_file']);
        }

        $this->cache->delete("product");

        return $product_id;
    }

    public function editProduct($product_id, $data)
    {
        // For configurable products the head price / CG prices are readonly (range from variants) — keep existing value
        $is_configurable_guard = false;

        if (!empty($data['product_configurable']['is_configurable'])) {
            $is_configurable_guard = true;
        } else {
            $cg_check = $this->db->query("SELECT is_configurable FROM " . DB_PREFIX . "product_configurable WHERE product_id = '" . (int)$product_id . "' AND is_configurable = '1'");

            if ($cg_check->num_rows) {
                $is_configurable_guard = true;
            }
        }

        if ($is_configurable_guard) {
            $existing = $this->db->query("SELECT price, weight, length, width, height FROM " . DB_PREFIX . "product WHERE product_id = '" . (int)$product_id . "'");

            if ($existing->num_rows) {
                $data['price'] = $existing->row['price'];
                // Weight/dimensions are readonly ranges from variants in the form —
                // keep the existing head values instead of persisting range text.
                $data['weight'] = $existing->row['weight'];
                $data['length'] = $existing->row['length'];
                $data['width'] = $existing->row['width'];
                $data['height'] = $existing->row['height'];
            } else {
                $data['price'] = 0;
                $data['weight'] = 0;
                $data['length'] = 0;
                $data['width'] = 0;
                $data['height'] = 0;
            }

            unset($data['product_customer_group_price']);
        }

        // Advanced Description: read the stored halves first - a classic-mode
        // save must keep them (they act as the fallback), a first switch-on
        // with nothing composed converts the classic copy of this save.
        $stored_row = $this->db->query(
            "SELECT use_advanced_description, advanced_description FROM " .
                DB_PREFIX .
                "product WHERE product_id = '" .
                (int) $product_id . "'",
        );
        $stored_descriptions = $this->getProductDescriptions($product_id);

        [$advanced_flag, $advanced_json, $advanced_content] = $this->advancedDescriptionData(
            $data,
            (string) ($stored_row->row["advanced_description"] ?? ""),
            $stored_descriptions,
            (int) ($stored_row->row["use_advanced_description"] ?? 0),
        );

        $this->db->query(
            "UPDATE " .
                DB_PREFIX .
                "product SET model = '" .
                $this->db->escape($data["model"]) .
                "', main_category_id = '" .
                (int) ($data["main_category_id"] ?? 0) .
                "', sku = '" .
                $this->db->escape($data["sku"]) .
                "', upc = '" .
                $this->db->escape($data["upc"]) .
                "', ean = '" .
                $this->db->escape($data["ean"]) .
                "', jan = '" .
                $this->db->escape($data["jan"]) .
                "', isbn = '" .
                $this->db->escape($data["isbn"]) .
                "', mpn = '" .
                $this->db->escape($data["mpn"]) .
                // quantity is owned by the warehouse layer below — the cache is
                // a SUM rewritten by recomputeTotals(), so writing it here
                // directly would be overwritten, or (configurable products)
                // drift as a phantom value until the next recompute.
                "', minimum = '" .
                (float) $data["minimum"] .
                "', quantity_step = '" .
                (float) $data["quantity_step"] .
                "', subtract = '" .
                (int) $data["subtract"] .
                "', preorder = '" .
                (int) ($data["preorder"] ?? 0) .
                "', discontinued = '" .
                (int) ($data["discontinued"] ?? 0) .
                "', digital = '" .
                (int) ($data["digital"] ?? 0) .
                "', no_online_payment = '" .
                (int) ($data["no_online_payment"] ?? 0) .
                "', date_available = '" .
                $this->db->escape($data["date_available"]) .
                "', manufacturer_id = '" .
                (int) $data["manufacturer_id"] .
                "', price = '" .
                (float) $data["price"] .
                "', call_for_price = '" .
                (int) ($data["call_for_price"] ?? 0) .
                "', points = '" .
                (int) $data["points"] .
                "', currency_id = '" .
                (int) ($data["currency_id"] ?? 0) .
                "', weight = '" .
                (float) $data["weight"] .
                "', weight_class_id = '" .
                (int) $data["weight_class_id"] .
                "', length = '" .
                (float) $data["length"] .
                "', width = '" .
                (float) $data["width"] .
                "', height = '" .
                (float) $data["height"] .
                "', length_class_id = '" .
                (int) $data["length_class_id"] .
                "', status = '" .
                (int) $data["status"] .
                "', tax_class_id = '" .
                (int) ($data["tax_class_id"] ?? 0) .
                "', sort_order = '" .
                (int) $data["sort_order"] .
                "', use_advanced_description = '" .
                $advanced_flag .
                "', advanced_description = '" .
                $this->db->escape($advanced_json) .
                "', date_modified = NOW() WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["image"])) {
            $this->db->query(
                "UPDATE " .
                    DB_PREFIX .
                    "product SET image = '" .
                    $this->db->escape($data["image"]) .
                    "' WHERE product_id = '" .
                    (int) $product_id .
                    "'",
            );
        }

        if (isset($data["model_3d"])) {
            $this->db->query(
                "UPDATE " .
                    DB_PREFIX .
                    "product SET model_3d = '" .
                    $this->db->escape($data["model_3d"]) .
                    "' WHERE product_id = '" .
                    (int) $product_id .
                    "'",
            );
        }

        if (isset($data["image_360"])) {
            $this->db->query(
                "UPDATE " .
                    DB_PREFIX .
                    "product SET image_360 = '" .
                    $this->db->escape($data["image_360"]) .
                    "' WHERE product_id = '" .
                    (int) $product_id .
                    "'",
            );
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_description WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        foreach ($data["product_description"] as $language_id => $value) {
            $this->db->query(
                "INSERT INTO " .
                    DB_PREFIX .
                    "product_description SET product_id = '" .
                    (int) $product_id .
                    "', language_id = '" .
                    (int) $language_id .
                    "', name = '" .
                    $this->db->escape($value["name"]) .
                    "', description = '" .
                    $this->db->escape($value["description"]) .
                    "', tag = '" .
                    $this->db->escape($value["tag"]) .
                    "', meta_title = '" .
                    $this->db->escape($value["meta_title"]) .
                    "', meta_description = '" .
                    $this->db->escape($value["meta_description"]) .
                    "', meta_keyword = '" .
                    $this->db->escape($value["meta_keyword"]) .
                    "', advanced_content = '" .
                    $this->db->escape($advanced_content[(int) $language_id] ?? "") .
                    "'",
            );
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_to_store WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_store"])) {
            foreach ($data["product_store"] as $store_id) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_to_store SET product_id = '" .
                        (int) $product_id .
                        "', store_id = '" .
                        (int) $store_id .
                        "'",
                );
            }
        }

		$this->db->query(
			"DELETE FROM " .
				DB_PREFIX .
				"product_attribute WHERE product_id = '" .
				(int) $product_id .
				"'",
		);

		if (!empty($data["product_attribute"])) {
			foreach ($data["product_attribute"] as $product_attribute) {
				if ($product_attribute["attribute_id"]) {
					$this->db->query(
						"DELETE FROM " .
							DB_PREFIX .
							"product_attribute WHERE product_id = '" .
							(int) $product_id .
							"' AND attribute_id = '" .
							(int) $product_attribute["attribute_id"] .
							"'",
					);

					foreach (
						$product_attribute["product_attribute_description"]
						as $language_id => $product_attribute_description
					) {
						$this->db->query(
							"INSERT INTO " .
								DB_PREFIX .
								"product_attribute SET product_id = '" .
								(int) $product_id .
								"', attribute_id = '" .
								(int) $product_attribute["attribute_id"] .
								"', language_id = '" .
								(int) $language_id .
								"', text = '" .
								$this->db->escape(
									$this->normalizeAttributeText($product_attribute_description["text"] ?? ""),
								) .
								"'",
						);
					}
				}
			}
		}

		$axis_option_ids = array();
		$axis_query = $this->db->query("SELECT option_id FROM " . DB_PREFIX . "product_configurable_option WHERE product_id = '" . (int)$product_id . "'");

		foreach ($axis_query->rows as $row) {
			$axis_option_ids[] = (int)$row['option_id'];
		}

		$axis_exclude_sql = '';

		if (!empty($axis_option_ids)) {
			$axis_exclude_sql = " AND option_id NOT IN (" . implode(',', $axis_option_ids) . ")";
		}

		$this->db->query(
			"DELETE FROM " .
				DB_PREFIX .
				"dockercart_product_option_value_customer_group_price WHERE product_option_value_id IN (SELECT product_option_value_id FROM " .
				DB_PREFIX .
				"product_option_value WHERE product_id = '" .
				(int) $product_id .
				"'" . $axis_exclude_sql . ")",
		);
		$this->db->query(
			"DELETE FROM " .
				DB_PREFIX .
				"product_option_value WHERE product_id = '" .
				(int) $product_id .
				"'" . $axis_exclude_sql,
		);
		$this->db->query(
			"DELETE FROM " .
				DB_PREFIX .
				"product_option WHERE product_id = '" .
				(int) $product_id .
				"'" . $axis_exclude_sql,
		);

		if (isset($data["product_option"])) {
			foreach ($data["product_option"] as $product_option) {
				if (!empty($axis_option_ids) && in_array((int)$product_option['option_id'], $axis_option_ids)) {
					continue;
				}

				if (
					$product_option["type"] == "select" ||
                    $product_option["type"] == "radio" ||
                    $product_option["type"] == "checkbox" ||
                    $product_option["type"] == "image" ||
                    $product_option["type"] == "color"
                ) {
                    if (isset($product_option["product_option_value"])) {
                        $this->db->query(
                            "INSERT INTO " .
                                DB_PREFIX .
                                "product_option SET product_option_id = '" .
                                (int) $product_option["product_option_id"] .
                                "', product_id = '" .
                                (int) $product_id .
                                "', option_id = '" .
                                (int) $product_option["option_id"] .
                                "', required = '" .
                                (int) ($product_option["required"] ?? 0) .
                                "'",
                        );

                        $product_option_id = $this->db->getLastId();

                        foreach (
                            $product_option["product_option_value"]
                            as $product_option_value
                        ) {
                            $this->db->query(
                                "INSERT INTO " .
                                    DB_PREFIX .
                                    "product_option_value SET product_option_value_id = '" .
                                    (int) $product_option_value[
                                        "product_option_value_id"
                                    ] .
                                    "', product_option_id = '" .
                                    (int) $product_option_id .
                                    "', product_id = '" .
                                    (int) $product_id .
                                    "', option_id = '" .
                                    (int) $product_option["option_id"] .
                                    "', option_value_id = '" .
                                    (int) ($product_option_value[
                                        "option_value_id"
                                    ] ?? 0) .
                                    "', price = '" .
                                    (float) $product_option_value["price"] .
                                    "', price_prefix = '" .
                                    $this->db->escape(
                                        $product_option_value["price_prefix"] ?? '+',
                                    ) .
                                    "', points = '" .
                                    (int) $product_option_value["points"] .
                                    "', points_prefix = '" .
                                    $this->db->escape(
                                        $product_option_value["points_prefix"] ?? '+',
                                    ) .
                                    "', weight = '" .
                                    (float) $product_option_value["weight"] .
                                    "', weight_prefix = '" .
                                    $this->db->escape(
                                        $product_option_value["weight_prefix"] ?? '+',
                                    ) .
                                    "', is_hit = '" .
                                    (int) ($product_option_value["is_hit"] ?? 0) .
                                    "', sort_order = '" . (int) ($product_option_value["sort_order"] ?? 0) . "'",
                            );

                            if (
                                isset(
                                    $product_option_value[
                                        "customer_group_prices"
                                    ],
                                )
                            ) {
                                foreach (
                                    $product_option_value[
                                        "customer_group_prices"
                                    ]
                                    as $cg_price
                                ) {
                                    $this->db->query(
                                        "INSERT INTO " .
                                            DB_PREFIX .
                                            "dockercart_product_option_value_customer_group_price SET product_option_value_id = '" .
                                            (int) $product_option_value[
                                                "product_option_value_id"
                                            ] .
                                            "', customer_group_id = '" .
                                            (int) $cg_price[
                                                "customer_group_id"
                                            ] .
                                            "', price = '" .
                                            (float) $cg_price["price"] .
                                            "', price_prefix = '" .
                                            $this->db->escape(
                                                $cg_price["price_prefix"],
                                            ) .
                                            "'",
                                    );
                                }
                            }
                        }
                    }
                } else {
                    $this->db->query(
                        "INSERT INTO " .
                            DB_PREFIX .
                            "product_option SET product_option_id = '" .
                            (int) $product_option["product_option_id"] .
                            "', product_id = '" .
                            (int) $product_id .
                            "', option_id = '" .
                            (int) $product_option["option_id"] .
                            "', value = '" .
                            $this->db->escape($product_option["value"]) .
                            "', required = '" .
                            (int) $product_option["required"] .
                            "'",
                    );
                }
            }
        }

		// Promotions: rows bound to a variant go to the variant promo tables,
		// the rest stay product-level (see saveProductPromotions()).
		$this->saveProductPromotions($product_id, $data);

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_gift WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_gift"])) {
            foreach ($data["product_gift"] as $product_gift) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_gift SET product_id = '" .
                        (int) $product_id .
                        "', gift_product_id = '" .
                        (int) $product_gift["gift_product_id"] .
                        "', minimum_quantity = '" .
                        (int) $product_gift["minimum_quantity"] .
                        "', date_start = '" .
                        $this->db->escape($product_gift["date_start"]) .
                        "', date_end = '" .
                        $this->db->escape($product_gift["date_end"]) .
                        "', auto_renew = '" .
                        (int) (!empty($product_gift["auto_renew"])) .
                        "', date_added = '" .
						$this->db->escape(!empty($product_gift['date_added']) ? $product_gift['date_added'] : date('Y-m-d H:i:s')) .
						"'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_bxgy WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_bxgy"])) {
            foreach ($data["product_bxgy"] as $product_bxgy) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_bxgy SET product_id = '" .
                        (int) $product_id .
                        "', reward_product_id = '" .
                        (int) $product_bxgy["reward_product_id"] .
                        "', trigger_quantity = '" .
                        (int) $product_bxgy["trigger_quantity"] .
                        "', discount_type = '" .
                        "percentage" .
                        "', discount_value = '" .
                        (float) $product_bxgy["discount_value"] .
                        "', date_start = '" .
                        $this->db->escape($product_bxgy["date_start"]) .
                        "', date_end = '" .
                        $this->db->escape($product_bxgy["date_end"]) .
                        "', auto_renew = '" .
                        (int) (!empty($product_bxgy["auto_renew"])) .
                        "', date_added = '" .
						$this->db->escape(!empty($product_bxgy['date_added']) ? $product_bxgy['date_added'] : date('Y-m-d H:i:s')) .
						"'",
                );
            }
        }

        if (empty($is_configurable_guard)) {


        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "dockercart_product_customer_group_price WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_customer_group_price"])) {
            foreach (
                $data["product_customer_group_price"]
                as $product_customer_group_price
            ) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "dockercart_product_customer_group_price SET product_id = '" .
                        (int) $product_id .
                        "', customer_group_id = '" .
                        (int) $product_customer_group_price[
                            "customer_group_id"
                        ] .
                        "', price = '" .
                        (float) $product_customer_group_price["price"] .
                        "'",
                );
            }
        }


        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_image WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_image"])) {
            foreach ($data["product_image"] as $product_image) {
                $language_id = !empty($product_image["language_id"]) ? (int) $product_image["language_id"] : "NULL";
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_image SET product_id = '" .
                        (int) $product_id .
                        "', language_id = " .
                        $language_id .
                        ", image = '" .
                        $this->db->escape($product_image["image"]) .
                        "', sort_order = '" .
                        (int) $product_image["sort_order"] .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_video WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_video"])) {
            foreach ($data["product_video"] as $product_video) {
                $language_id = !empty($product_video["language_id"]) ? (int) $product_video["language_id"] : "NULL";
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_video SET product_id = '" .
                        (int) $product_id .
                        "', language_id = " .
                        $language_id .
                        ", video_type = '" .
                        $this->db->escape($product_video["video_type"]) .
                        "', video = '" .
                        $this->db->escape($product_video["video"]) .
                        "', sort_order = '" .
                        (int) $product_video["sort_order"] .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_to_download WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_download"])) {
            foreach ($data["product_download"] as $download_id) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_to_download SET product_id = '" .
                        (int) $product_id .
                        "', download_id = '" .
                        (int) $download_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_to_category WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_category"])) {
            foreach ($data["product_category"] as $category_id) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_to_category SET product_id = '" .
                        (int) $product_id .
                        "', category_id = '" .
                        (int) $category_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_related WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_related"])) {
            foreach ($data["product_related"] as $related_id) {
                $this->db->query(
                    "DELETE FROM " .
                        DB_PREFIX .
                        "product_related WHERE product_id = '" .
                        (int) $product_id .
                        "' AND related_id = '" .
                        (int) $related_id .
                        "'",
                );
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_related SET product_id = '" .
                        (int) $product_id .
                        "', related_id = '" .
                        (int) $related_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_related_category WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        $related_category_ids = array_unique(array_map("intval", (array) ($data["product_related_category"] ?? [])));
        foreach ($related_category_ids as $related_category_id) {
            if ($related_category_id > 0) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_related_category SET product_id = '" .
                        (int) $product_id .
                        "', category_id = '" .
                        $related_category_id .
                        "'",
                );
            }
        }


        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_upsell WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_upsell"])) {
            foreach ($data["product_upsell"] as $upsell_id) {
                $this->db->query(
                    "DELETE FROM " .
                        DB_PREFIX .
                        "product_upsell WHERE product_id = '" .
                        (int) $product_id .
                        "' AND upsell_id = '" .
                        (int) $upsell_id .
                        "'",
                );
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_upsell SET product_id = '" .
                        (int) $product_id .
                        "', upsell_id = '" .
                        (int) $upsell_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_accessory WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_accessory"])) {
            foreach ($data["product_accessory"] as $accessory_id) {
                $this->db->query(
                    "DELETE FROM " .
                        DB_PREFIX .
                        "product_accessory WHERE product_id = '" .
                        (int) $product_id .
                        "' AND accessory_id = '" .
                        (int) $accessory_id .
                        "'",
                );
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_accessory SET product_id = '" .
                        (int) $product_id .
                        "', accessory_id = '" .
                        (int) $accessory_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_fbt WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        $fbt_ids = array_unique(array_map("intval", (array) ($data["product_fbt"] ?? [])));
        foreach ($fbt_ids as $fbt_id) {
            if ($fbt_id > 0 && $fbt_id !== (int) $product_id) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_fbt SET product_id = '" .
                        (int) $product_id .
                        "', fbt_id = '" .
                        $fbt_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_related_category WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        $related_category_ids = array_unique(array_map("intval", (array) ($data["product_related_category"] ?? [])));
        foreach ($related_category_ids as $related_category_id) {
            if ($related_category_id > 0) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_related_category SET product_id = '" .
                        (int) $product_id .
                        "', category_id = '" .
                        $related_category_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_reward WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_reward"])) {
            foreach ($data["product_reward"] as $customer_group_id => $value) {
                if ((int) $value["points"] > 0) {
                    $this->db->query(
                        "INSERT INTO " .
                            DB_PREFIX .
                            "product_reward SET product_id = '" .
                            (int) $product_id .
                            "', customer_group_id = '" .
                            (int) $customer_group_id .
                            "', points = '" .
                            (int) $value["points"] .
                            "'",
                    );
                }
            }
        }

        // SEO URL
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "seo_url WHERE query = 'product_id=" .
                (int) $product_id .
                "'",
        );
        $seo_url_updated = true;

        if (isset($data["product_seo_url"])) {
            foreach ($data["product_seo_url"] as $store_id => $language) {
                foreach ($language as $language_id => $keyword) {
                    if (!empty($keyword)) {
                        $this->db->query(
                            "INSERT INTO " .
                                DB_PREFIX .
                                "seo_url SET store_id = '" .
                                (int) $store_id .
                                "', language_id = '" .
                                (int) $language_id .
                                "', query = 'product_id=" .
                                (int) $product_id .
                                "', keyword = '" .
                                $this->db->escape($keyword) .
                                "'",
                        );
                    }
                }
            }
        }

        if ($seo_url_updated) {
            $this->load->model("design/seo_url");
            $this->model_design_seo_url->invalidateSeoUrlCache();
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_to_layout WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        if (isset($data["product_layout"])) {
            foreach ($data["product_layout"] as $store_id => $layout_id) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_to_layout SET product_id = '" .
                        (int) $product_id .
                        "', store_id = '" .
                        (int) $store_id .
                        "', layout_id = '" .
                        (int) $layout_id .
                        "'",
                );
            }
        }

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_similar WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        $similar_ids = array_unique(array_map("intval", (array) ($data["product_similar"] ?? [])));
        foreach ($similar_ids as $similar_id) {
            if ($similar_id > 0 && $similar_id !== (int) $product_id) {
                $this->db->query(
                    "INSERT INTO " .
                        DB_PREFIX .
                        "product_similar SET product_id = '" .
                        (int) $product_id .
                        "', similar_id = '" .
                        $similar_id .
                        "'",
                );
            }
        }

        if (isset($data['product_configurable'])) {
            $pc = new ProductConfigurable($this->registry);

            if (!empty($data['product_configurable']['is_configurable'])) {
                $pc->setConfigurable($product_id, 1);
                $option_ids = isset($data['product_configurable']['configurable_options']) ? $data['product_configurable']['configurable_options'] : array();
                $pc->setConfigurableOptions($product_id, $option_ids);
                $pc->rebuildVariantHashes($product_id);
            } else {
                $pc->setConfigurable($product_id, 0);
            }
        }

        // Route the form quantity through the warehouse layer (see addProduct):
// it lands as an adjustment delta and the cache recomputes, so the
// source of truth and the displayed quantity can never diverge.
        $warehouse = new DockercartWarehouse($this->registry);
        $warehouse->setTotalQuantity((int) $product_id, (float) $data["quantity"], 0, array("reference" => "product-form"));

        if (isset($data['product_file'])) {
            $this->load->model('catalog/product_file');
            $this->model_catalog_product_file->saveFiles($product_id, (array) $data['product_file']);
        }

        $this->cache->delete("product");
        $this->cache->delete('category.product_related.' . (int)$product_id);
    }

    public function copyProduct($product_id)
    {
        $query = $this->db->query(
            "SELECT DISTINCT * FROM " .
                DB_PREFIX .
                "product p WHERE p.product_id = '" .
                (int) $product_id .
                "'",
        );

        if ($query->num_rows) {
            $data = $query->row;

            $data["sku"] = "";
            $data["upc"] = "";
            $data["viewed"] = "0";
            $data["keyword"] = "";
            $data["status"] = "0";

            // Make model unique
            $data["model"] = $this->getUniqueCopyName(
                $data["model"],
                DB_PREFIX . "product",
                "model",
            );

            $data["product_attribute"] = $this->getProductAttributes(
                $product_id,
            );
            $data["product_description"] = $this->getProductDescriptions(
                $product_id,
            );
            $data["product_discount"] = $this->getProductDiscounts($product_id);
            $data["product_image"] = $this->getProductImages($product_id);
            $data["product_video"] = $this->getProductVideos($product_id);
            $data["product_option"] = $this->getProductOptions($product_id);

            array_walk($data["product_option"], function (&$option) {
                $option["product_option_id"] = 0;
                if (isset($option["product_option_value"])) {
                    array_walk($option["product_option_value"], function (&$value) {
                        $value["product_option_value_id"] = 0;
                    });
                }
            });
            $data["product_related"] = $this->getProductRelated($product_id);
            $data["product_upsell"] = $this->getProductUpsell($product_id);
            $data["product_accessory"] = $this->getProductAccessory($product_id);
            $data["product_fbt"] = $this->getProductFbt($product_id);
            $data["product_related_category"] = $this->getProductRelatedCategories($product_id);
            $data["product_similar"] = $this->getProductSimilar($product_id);
            $data["product_reward"] = $this->getProductRewards($product_id);
            $data["product_special"] = $this->getProductSpecials($product_id);
            $data["product_gift"] = $this->getProductGifts($product_id);
            $data["product_bxgy"] = $this->getProductBxgy($product_id);
            $data["product_category"] = $this->getProductCategories(
                $product_id,
            );
            $data["product_download"] = $this->getProductDownloads($product_id);
            $data["product_layout"] = $this->getProductLayouts($product_id);
            $data["product_store"] = $this->getProductStores($product_id);
            $data["product_customer_group_price"] = $this->getProductCustomerGroupPrices(
                $product_id,
            );

            // Make SEO URL keywords unique
            $seo_urls = $this->getProductSeoUrls($product_id);

            foreach ($seo_urls as $store_id => &$languages) {
                foreach ($languages as $language_id => &$keyword) {
                    $keyword = $this->getUniqueCopyName(
                        $keyword,
                        DB_PREFIX . "seo_url",
                        "keyword",
                    );
                }
            }
            unset($languages, $keyword);

            $data["product_seo_url"] = $seo_urls;

            $new_product_id = $this->addProduct($data);

            if ($new_product_id) {
                $this->load->model('catalog/product_file');
                $this->model_catalog_product_file->copyFiles($product_id, $new_product_id);

                $pc = new ProductConfigurable($this->registry);

                if ($pc->isConfigurable($product_id)) {
                    $source_axes = $pc->getConfigurableOptions($product_id);
                    $source_variants = $pc->getVariants($product_id);

                    if (!empty($source_axes)) {
                        $option_ids = array_column($source_axes, 'option_id');
                        $pc->setConfigurableOptions($new_product_id, $option_ids);
                    }

                    $variant_id_map = array();

                    foreach ($source_variants as $variant) {
                        $variant_data = array(
                            'model'           => isset($variant['model']) ? $variant['model'] : '',
                            'sku'             => $variant['sku'],
                            'upc'             => $variant['upc'],
                            'ean'             => $variant['ean'],
                            'mpn'             => $variant['mpn'],
                            'price'           => $variant['price'],
                            'quantity'        => $variant['quantity'],
                            'subtract'        => $variant['subtract'],
                            'weight'          => $variant['weight'],
                            'weight_class_id' => $variant['weight_class_id'],
                            'image'           => $variant['image'],
                            'sort_order'      => $variant['sort_order'],
                            'status'          => $variant['status'],
                            'values'          => array(),
                        );

                        if (!empty($variant['values'])) {
                            foreach ($variant['values'] as $val) {
                                $variant_data['values'][] = array(
                                    'option_id'       => $val['option_id'],
                                    'option_value_id' => $val['option_value_id'],
                                );
                            }
                        }

                        $variant_id_map[(int)$variant['variant_id']] = (int)$pc->addVariant($new_product_id, $variant_data);
                    }

                    // Copy variant-scoped pricing/promotions onto the new variants.
                    $old_specials = $pc->getVariantsSpecials($product_id);
                    $old_discounts = $pc->getVariantsDiscounts($product_id);
                    $old_cg_prices = $pc->getVariantCustomerGroupPrices($product_id);

                    foreach ($variant_id_map as $old_variant_id => $new_variant_id) {
                        if (!$new_variant_id) {
                            continue;
                        }

                        if (!empty($old_specials[$old_variant_id])) {
                            // Holiday-sale rows belong to the campaign, not to
                            // the product: a copy starts without them.
                            $manual_specials = array_values(array_filter($old_specials[$old_variant_id], static function ($row) {
                                return empty($row['campaign_id']);
                            }));

                            if ($manual_specials) {
                                $pc->setVariantSpecials($new_variant_id, $manual_specials);
                            }
                        }

                        if (!empty($old_discounts[$old_variant_id])) {
                            $pc->setVariantDiscounts($new_variant_id, $old_discounts[$old_variant_id]);
                        }

                        foreach (isset($old_cg_prices[$old_variant_id]) ? $old_cg_prices[$old_variant_id] : array() as $cg_price) {
                            $pc->setVariantCustomerGroupPrice($new_variant_id, (int)$cg_price['customer_group_id'], $cg_price['price']);
                        }
                    }
                }
            }
        }
    }

	/**
	 * Persist product promotions from a form submission.
	 *
	 * Specials/discounts bound to a specific variant (variant_id set) go to
	 * the variant promo tables via ProductConfigurable::applyVariantPromotions(),
	 * the remaining rows are stored in oc_product_special / oc_product_discount
	 * with the classic delete-all-then-reinsert contract.
	 */
	private function saveProductPromotions($product_id, array $data) {
		list($special_parent, $special_variant) = isset($data['product_special']) ? $this->splitVariantPromotions((array)$data['product_special']) : array(array(), array());
		list($discount_parent, $discount_variant) = isset($data['product_discount']) ? $this->splitVariantPromotions((array)$data['product_discount']) : array(array(), array());

		$this->db->query("DELETE FROM " . DB_PREFIX . "product_discount WHERE product_id = '" . (int)$product_id . "'");

		foreach ($discount_parent as $discount) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "product_discount SET product_id = '" . (int)$product_id . "', customer_group_id = '" . (int)$discount['customer_group_id'] . "', quantity = '" . (int)$discount['quantity'] . "', priority = '" . (int)$discount['priority'] . "', price = '" . (float)$discount['price'] . "', date_start = '" . $this->db->escape($discount['date_start']) . "', date_end = '" . $this->db->escape($discount['date_end']) . "', auto_renew = '" . (int)(!empty($discount['auto_renew'])) . "', date_added = '" . $this->db->escape(!empty($discount['date_added']) ? $discount['date_added'] : date('Y-m-d H:i:s')) . "'");
		}

		// Campaign rows (holiday sales) are managed from Marketing and must
		// survive a plain product-form save untouched.
		$this->db->query("DELETE FROM " . DB_PREFIX . "product_special WHERE product_id = '" . (int)$product_id . "' AND campaign_id IS NULL");

		foreach ($special_parent as $special) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "product_special SET product_id = '" . (int)$product_id . "', customer_group_id = '" . (int)$special['customer_group_id'] . "', priority = '" . (int)$special['priority'] . "', price = '" . (float)$special['price'] . "', date_start = '" . $this->db->escape($special['date_start']) . "', date_end = '" . $this->db->escape($special['date_end']) . "', auto_renew = '" . (int)(!empty($special['auto_renew'])) . "', date_added = '" . $this->db->escape(!empty($special['date_added']) ? $special['date_added'] : date('Y-m-d H:i:s')) . "'");
		}

		if ($special_variant || $discount_variant) {
			$pc = new ProductConfigurable($this->registry);
			$pc->applyVariantPromotions((int)$product_id, $special_variant, $discount_variant);
		}
	}

	private function splitVariantPromotions(array $rows) {
		$parent = array();
		$variant = array();

		foreach ($rows as $row) {
			if (!empty($row['variant_id'])) {
				$variant[] = $row;
			} else {
				$parent[] = $row;
			}
		}

		return array($parent, $variant);
	}

    private function getUniqueCopyName($original, $table, $column)
    {
        $base = $original;

        if (preg_match('/^(.+)-copy(\d*)$/', $original, $matches)) {
            $base = $matches[1];
        }

        $counter = 0;

        do {
            $counter++;
            $suffix = $counter > 1 ? (string) $counter : "";
            $candidate = $base . "-copy" . $suffix;

            $query = $this->db->query(
                "SELECT COUNT(*) AS total FROM " .
                    $table .
                    " WHERE " .
                    $column .
                    " = '" .
                    $this->db->escape($candidate) .
                    "'",
            );
        } while ($query->row["total"] > 0);

        return $candidate;
    }

    public function deleteProduct($product_id)
    {
        // Variants first: the product row is guarded by fk_pv_product CASCADE
        // (migration 20260721), so deleting it drops oc_product_variant before
        // ProductConfigurable::deleteAllVariants() could enumerate the ids - and
        // with the ids gone the variant-level child rows (promo prices, stock,
        // holds, configurable axes) would be left behind as ghosts.
        $pc = new ProductConfigurable($this->registry);
        $pc->deleteAllVariants($product_id);

        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_attribute WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_description WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_discount WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_image WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_option WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "dockercart_product_option_value_customer_group_price WHERE product_option_value_id IN (SELECT product_option_value_id FROM " .
                DB_PREFIX .
                "product_option_value WHERE product_id = '" .
                (int) $product_id .
                "')",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_option_value WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_related WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_related_category WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_upsell WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_accessory WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_fbt WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_similar WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_reward WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_special WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_gift WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_bxgy WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "dockercart_product_customer_group_price WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_to_category WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_to_download WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_to_layout WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "product_to_store WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "review WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "seo_url WHERE query = 'product_id=" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "coupon_product WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        $this->load->model("catalog/product_file");
        $this->model_catalog_product_file->deleteFilesByProduct($product_id);

        $this->load->model("design/seo_url");
        $this->model_design_seo_url->invalidateSeoUrlCache();

        // deleteAllVariants ran at the top (it must see the variant ids while the
        // product still exists); the FK fk_ws_product / fk_sr_product
        // (migration 20261207_warehouse_stock_product_fk.sql) is the second-level
        // guard for direct SQL deletes. The movement journal is deliberately left
        // alone: it is history, like oc_order_product.
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "warehouse_stock WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
        $this->db->query(
            "DELETE FROM " .
                DB_PREFIX .
                "stock_reservation WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        $this->cache->delete("product");
        $this->cache->delete('category.product_related.' . (int)$product_id);
    }

    public function getProduct($product_id)
    {
        $query = $this->db->query(
            "SELECT DISTINCT * FROM " .
                DB_PREFIX .
                "product p LEFT JOIN " .
                DB_PREFIX .
                "product_description pd ON (p.product_id = pd.product_id) WHERE p.product_id = '" .
                (int) $product_id .
                "' AND pd.language_id = '" .
                (int) $this->config->get("config_language_id") .
                "'",
        );

        return $query->row;
    }

	/**
	 * Bulk products by IDs (N+1 killer for admin forms)
	 * Returns [product_id => row]
	 */
	public function getProductsByIds(array $product_ids)
	{
		if (empty($product_ids)) {
			return array();
		}

		$ids = array_values(array_unique(array_map('intval', $product_ids)));
		$ids = array_filter($ids, function($id) { return $id > 0; });

		if (empty($ids)) {
			return array();
		}

		$query = $this->db->query("SELECT DISTINCT p.*, pd.name FROM " . DB_PREFIX . "product p LEFT JOIN " . DB_PREFIX . "product_description pd ON (p.product_id = pd.product_id) WHERE p.product_id IN (" . implode(',', $ids) . ") AND pd.language_id = '" . (int)$this->config->get("config_language_id") . "'");

		$result = array();
		foreach ($query->rows as $row) {
			$result[(int)$row['product_id']] = $row;
		}

		return $result;
	}

    public function getProducts($data = [])
    {
        $sql =
            "SELECT p.*, pd.*, m.name AS manufacturer_name FROM " .
            DB_PREFIX .
            "product p LEFT JOIN " .
            DB_PREFIX .
            "product_description pd ON (p.product_id = pd.product_id) LEFT JOIN " .
            DB_PREFIX .
            "manufacturer m ON (p.manufacturer_id = m.manufacturer_id)";

        $joins = "";
        $where =
            " WHERE pd.language_id = '" .
            (int) $this->config->get("config_language_id") .
            "'";

        if (!empty($data["filter_search"])) {
            $search_like = "%" . $this->db->escape($data["filter_search"]) . "%";
            $joins .=
                " LEFT JOIN " .
                DB_PREFIX .
                "product_variant pvs ON (pvs.product_id = p.product_id)";
            $where .=
                " AND (pd.name LIKE '" .
                $search_like .
                "' OR p.model LIKE '" .
                $search_like .
                "' OR p.sku LIKE '" .
                $search_like .
                "' OR p.upc LIKE '" .
                $search_like .
                "' OR p.ean LIKE '" .
                $search_like .
                "' OR p.jan LIKE '" .
                $search_like .
                "' OR p.isbn LIKE '" .
                $search_like .
                "' OR p.mpn LIKE '" .
                $search_like .
                "' OR pvs.sku LIKE '" .
                $search_like .
                "' OR pvs.model LIKE '" .
                $search_like .
                "' OR pvs.upc LIKE '" .
                $search_like .
                "' OR pvs.ean LIKE '" .
                $search_like .
                "' OR pvs.jan LIKE '" .
                $search_like .
                "' OR pvs.isbn LIKE '" .
                $search_like .
                "' OR pvs.mpn LIKE '" .
                $search_like .
                "')";
        }

        if (!empty($data["filter_name"])) {
            $where .=
                " AND pd.name LIKE '%" .
                $this->db->escape($data["filter_name"]) .
                "%'";
        }

        if (!empty($data["filter_model"])) {
            $where .=
                " AND p.model LIKE '%" .
                $this->db->escape($data["filter_model"]) .
                "%'";
        }

        if (
            isset($data["filter_quantity_min"]) &&
            $data["filter_quantity_min"] !== ""
        ) {
            $where .=
                " AND p.quantity >= '" . (float) $data["filter_quantity_min"] . "'";
        }

        if (
            isset($data["filter_quantity_max"]) &&
            $data["filter_quantity_max"] !== ""
        ) {
            $where .=
                " AND p.quantity <= '" . (float) $data["filter_quantity_max"] . "'";
        }

        if (isset($data["filter_status"]) && $data["filter_status"] !== "") {
            $where .= " AND p.status = '" . (int) $data["filter_status"] . "'";
        }

        if (!empty($data["filter_sku"])) {
            $where .=
                " AND (p.sku LIKE '%" .
                $this->db->escape($data["filter_sku"]) .
                "%' OR p.upc LIKE '%" .
                $this->db->escape($data["filter_sku"]) .
                "%' OR p.ean LIKE '%" .
                $this->db->escape($data["filter_sku"]) .
                "%' OR p.jan LIKE '%" .
                $this->db->escape($data["filter_sku"]) .
                "%' OR p.isbn LIKE '%" .
                $this->db->escape($data["filter_sku"]) .
                "%' OR p.mpn LIKE '%" .
                $this->db->escape($data["filter_sku"]) .
                "%')";
        }

        if (!empty($data["filter_product_ids"])) {
            $product_ids = array_map("intval", (array) $data["filter_product_ids"]);

            if ($product_ids) {
                $where .=
                    " AND p.product_id IN (" . implode(",", $product_ids) . ")";
            }
        }

        if (!empty($data["filter_manufacturer"])) {
            $where .=
                " AND m.name LIKE '%" .
                $this->db->escape($data["filter_manufacturer"]) .
                "%'";
        }

        if (!empty($data["filter_category_id"])) {
            $joins .=
                " LEFT JOIN " .
                DB_PREFIX .
                "product_to_category p2c ON (p.product_id = p2c.product_id) LEFT JOIN " .
                DB_PREFIX .
                "category_path cp ON (p2c.category_id = cp.category_id)";
            $where .=
                " AND cp.path_id = '" . (int) $data["filter_category_id"] . "'";
        } elseif (!empty($data["filter_category"])) {
            $category_name = trim(preg_replace('/[>\x{00A0}]+/u', ' ', $data["filter_category"]));

            $joins .=
                " LEFT JOIN " .
                DB_PREFIX .
                "product_to_category p2c ON (p.product_id = p2c.product_id) LEFT JOIN " .
                DB_PREFIX .
                "category_path cp ON (p2c.category_id = cp.category_id) LEFT JOIN " .
                DB_PREFIX .
                "category_description cd ON (cp.path_id = cd.category_id AND cd.language_id = '" .
                (int) $this->config->get("config_language_id") .
                "')";
            $where .=
                " AND cd.name LIKE '%" .
                $this->db->escape($category_name) .
                "%'";
        }

        $sql .= $joins . $where . " GROUP BY p.product_id";

        $sort_data = [
            "pd.name",
            "p.model",
            "m.name",
            "p.quantity",
            "p.status",
            "p.sort_order",
        ];

        if (isset($data["sort"]) && in_array($data["sort"], $sort_data)) {
            $sql .= " ORDER BY " . $data["sort"];
        } else {
            $sql .= " ORDER BY pd.name";
        }

        if (isset($data["order"]) && $data["order"] == "DESC") {
            $sql .= " DESC";
        } else {
            $sql .= " ASC";
        }

        if (isset($data["start"]) || isset($data["limit"])) {
            if ($data["start"] < 0) {
                $data["start"] = 0;
            }

            if ($data["limit"] < 1) {
                $data["limit"] = 20;
            }

            $sql .=
                " LIMIT " . (int) $data["start"] . "," . (int) $data["limit"];
        }

        $query = $this->db->query($sql);

        return $query->rows;
    }

    public function getProductsByCategoryId($category_id)
    {
        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product p LEFT JOIN " .
                DB_PREFIX .
                "product_description pd ON (p.product_id = pd.product_id) LEFT JOIN " .
                DB_PREFIX .
                "product_to_category p2c ON (p.product_id = p2c.product_id) WHERE pd.language_id = '" .
                (int) $this->config->get("config_language_id") .
                "' AND p2c.category_id = '" .
                (int) $category_id .
                "' ORDER BY pd.name ASC",
        );

        return $query->rows;
    }

    public function getProductDescriptions($product_id)
    {
        $product_description_data = [];

        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_description WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        foreach ($query->rows as $result) {
            $product_description_data[$result["language_id"]] = [
                "name" => $result["name"],
                "description" => $result["description"],
                "meta_title" => $result["meta_title"],
                "meta_description" => $result["meta_description"],
                "meta_keyword" => $result["meta_keyword"],
                "tag" => $result["tag"],
                "advanced_content" => (string) ($result["advanced_content"] ?? ""),
            ];
        }

        return $product_description_data;
    }

    public function getProductCategories($product_id)
    {
        $product_category_data = [];

        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_to_category WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        foreach ($query->rows as $result) {
            $product_category_data[] = $result["category_id"];
        }

        return $product_category_data;
    }

    public function getProductAttributes($product_id)
    {
        $product_attribute_data = [];

        $product_attribute_query = $this->db->query(
            "SELECT attribute_id FROM " .
                DB_PREFIX .
                "product_attribute WHERE product_id = '" .
                (int) $product_id .
                "' GROUP BY attribute_id",
        );

        foreach ($product_attribute_query->rows as $product_attribute) {
            $product_attribute_description_data = [];

            $product_attribute_description_query = $this->db->query(
                "SELECT * FROM " .
                    DB_PREFIX .
                    "product_attribute WHERE product_id = '" .
                    (int) $product_id .
                    "' AND attribute_id = '" .
                    (int) $product_attribute["attribute_id"] .
                    "'",
            );

            foreach (
                $product_attribute_description_query->rows
                as $product_attribute_description
            ) {
                $product_attribute_description_data[
                    $product_attribute_description["language_id"]
                ] = ["text" => $product_attribute_description["text"]];
            }

            $product_attribute_data[] = [
                "attribute_id" => $product_attribute["attribute_id"],
                "product_attribute_description" => $product_attribute_description_data,
            ];
        }

        return $product_attribute_data;
    }

    public function getProductOptions($product_id)
    {
        $product_option_data = [];

        $product_option_query = $this->db->query(
            "SELECT * FROM `" .
                DB_PREFIX .
                "product_option` po LEFT JOIN `" .
                DB_PREFIX .
                "option` o ON (po.option_id = o.option_id) LEFT JOIN `" .
                DB_PREFIX .
                "option_description` od ON (o.option_id = od.option_id) WHERE po.product_id = '" .
                (int) $product_id .
                "' AND od.language_id = '" .
                (int) $this->config->get("config_language_id") .
                "' ORDER BY o.sort_order ASC",
        );

        foreach ($product_option_query->rows as $product_option) {
            $product_option_value_data = [];

            $product_option_value_query = $this->db->query(
                "SELECT pov.product_option_value_id, pov.product_option_id, pov.product_id, pov.option_id, pov.option_value_id, pov.price, pov.price_prefix, pov.points, pov.points_prefix, pov.weight, pov.weight_prefix, pov.is_hit, ovd.name, ov.color_code FROM " .
                    DB_PREFIX .
                    "product_option_value pov LEFT JOIN " .
                    DB_PREFIX .
                    "option_value ov ON(pov.option_value_id = ov.option_value_id) LEFT JOIN " .
                    DB_PREFIX .
                    "option_value_description ovd ON(ov.option_value_id = ovd.option_value_id) WHERE pov.product_option_id = '" .
                    (int) $product_option["product_option_id"] .
                    "' AND ovd.language_id = '" .
                    (int) $this->config->get("config_language_id") .
                    "' ORDER BY pov.sort_order ASC, pov.product_option_value_id ASC",
            );

            foreach (
                $product_option_value_query->rows
                as $product_option_value
            ) {
                $cg_price_query = $this->db->query(
                    "SELECT * FROM " .
                        DB_PREFIX .
                        "dockercart_product_option_value_customer_group_price WHERE product_option_value_id = '" .
                        (int) $product_option_value[
                            "product_option_value_id"
                        ] .
                        "'",
                );

                $customer_group_prices = [];

                foreach ($cg_price_query->rows as $cg_price) {
                    $customer_group_prices[] = [
                        "customer_group_id" =>
                            $cg_price["customer_group_id"],
                        "price" => $cg_price["price"],
                        "price_prefix" => $cg_price["price_prefix"],
                    ];
                }

                $product_option_value_data[] = [
                    "product_option_value_id" =>
                        $product_option_value["product_option_value_id"],
                    "option_value_id" =>
                        $product_option_value["option_value_id"],
                    "price" => $product_option_value["price"],
                    "price_prefix" => $product_option_value["price_prefix"],
                    "points" => $product_option_value["points"],
                    "points_prefix" => $product_option_value["points_prefix"],
                    "weight" => $product_option_value["weight"],
                    "weight_prefix" => $product_option_value["weight_prefix"],
                    "is_hit" => $product_option_value["is_hit"],
                    "customer_group_prices" => $customer_group_prices,
                ];
            }

            $product_option_data[] = [
                "product_option_id" => $product_option["product_option_id"],
                "product_option_value" => $product_option_value_data,
                "option_id" => $product_option["option_id"],
                "name" => $product_option["name"],
                "type" => $product_option["type"],
                "value" => $product_option["value"],
                "required" => $product_option["required"],
            ];
        }

        return $product_option_data;
    }

    public function getProductOptionValue($product_id, $product_option_value_id)
    {
        $query = $this->db->query(
            "SELECT pov.option_value_id, ovd.name, COALESCE(cgp.price, pov.price) AS price, COALESCE(cgp.price_prefix, pov.price_prefix) AS price_prefix, pov.points, pov.points_prefix, pov.weight, pov.weight_prefix FROM " .
                DB_PREFIX .
                "product_option_value pov LEFT JOIN " .
                DB_PREFIX .
                "option_value ov ON (pov.option_value_id = ov.option_value_id) LEFT JOIN " .
                DB_PREFIX .
                "option_value_description ovd ON (ov.option_value_id = ovd.option_value_id) LEFT JOIN " .
                DB_PREFIX .
                "dockercart_product_option_value_customer_group_price cgp ON (cgp.product_option_value_id = pov.product_option_value_id AND cgp.customer_group_id = '" .
                (int) $this->config->get("config_customer_group_id") .
                "') WHERE pov.product_id = '" .
                (int) $product_id .
                "' AND pov.product_option_value_id = '" .
                (int) $product_option_value_id .
                "' AND ovd.language_id = '" .
                (int) $this->config->get("config_language_id") .
                "'",
        );

        return $query->row;
    }

    public function getProductImages($product_id)
    {
        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_image WHERE product_id = '" .
                (int) $product_id .
                "' ORDER BY sort_order ASC",
        );

        return $query->rows;
    }

    public function getProductVideos($product_id)
    {
        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_video WHERE product_id = '" .
                (int) $product_id .
                "' ORDER BY sort_order ASC",
        );

        return $query->rows;
    }

    public function getProductDiscounts($product_id)
    {
        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_discount WHERE product_id = '" .
                (int) $product_id .
                "' ORDER BY date_added",
        );

        return $query->rows;
    }

    public function getProductSpecials($product_id)
    {
        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_special WHERE product_id = '" .
                (int) $product_id .
                "' AND campaign_id IS NULL ORDER BY date_added",
        );

        return $query->rows;
    }

    /**
     * Effective active special for a customer group — the same row the
     * storefront picks (priority, then lowest price, then lowest id).
     */
    public function getActiveProductSpecial($product_id, $customer_group_id)
    {
        $customer_group_id = (int) $customer_group_id;

        if (!$customer_group_id) {
            return null;
        }

        $query = $this->db->query(
            "SELECT product_special_id, price, priority, date_start, date_end FROM " .
                DB_PREFIX .
                "product_special WHERE product_id = '" .
                (int) $product_id .
                "' AND customer_group_id = '" .
                $customer_group_id .
                "' AND campaign_id IS NULL AND ((date_start = '0000-00-00' OR date_start < NOW()) AND (date_end = '0000-00-00' OR date_end > NOW())) ORDER BY priority ASC, price ASC, product_special_id ASC LIMIT 1",
        );

        return $query->num_rows ? $query->row : null;
    }

    public function updateProductSpecialPrice($product_special_id, $price)
    {
        $this->db->query(
            "UPDATE " .
                DB_PREFIX .
                "product_special SET price = '" .
                (float) $price .
                "' WHERE product_special_id = '" .
                (int) $product_special_id .
                "' AND campaign_id IS NULL",
        );
    }

    public function getProductGifts($product_id)
    {
        $query = $this->db->query(
            "SELECT g.*, pd.name AS gift_product_name FROM " .
                DB_PREFIX .
                "product_gift g LEFT JOIN " .
                DB_PREFIX .
                "product_description pd ON (g.gift_product_id = pd.product_id AND pd.language_id = '" .
                (int) $this->config->get('config_language_id') .
                "') WHERE g.product_id = '" .
                (int) $product_id .
                "' ORDER BY g.date_added",
        );

        return $query->rows;
    }

    public function getProductBxgy($product_id)
    {
        $query = $this->db->query(
            "SELECT bx.*, pd.name AS reward_product_name FROM " .
                DB_PREFIX .
                "product_bxgy bx LEFT JOIN " .
                DB_PREFIX .
                "product_description pd ON (bx.reward_product_id = pd.product_id AND pd.language_id = '" .
                (int) $this->config->get('config_language_id') .
                "') WHERE bx.product_id = '" .
                (int) $product_id .
                "' ORDER BY bx.date_added",
        );

        return $query->rows;
    }

    public function getProductCustomerGroupPrices($product_id)
    {
        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "dockercart_product_customer_group_price WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        return $query->rows;
    }

    public function getProductRewards($product_id)
    {
        $product_reward_data = [];

        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_reward WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        foreach ($query->rows as $result) {
            $product_reward_data[$result["customer_group_id"]] = [
                "points" => $result["points"],
            ];
        }

        return $product_reward_data;
    }

    public function getProductDownloads($product_id)
    {
        $product_download_data = [];

        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_to_download WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        foreach ($query->rows as $result) {
            $product_download_data[] = $result["download_id"];
        }

        return $product_download_data;
    }

    public function getProductStores($product_id)
    {
        $product_store_data = [];

        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_to_store WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        foreach ($query->rows as $result) {
            $product_store_data[] = $result["store_id"];
        }

        return $product_store_data;
    }

    public function getProductSeoUrls($product_id)
    {
        $product_seo_url_data = [];

        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "seo_url WHERE query = 'product_id=" .
                (int) $product_id .
                "'",
        );

        foreach ($query->rows as $result) {
            $product_seo_url_data[$result["store_id"]][$result["language_id"]] =
                $result["keyword"];
        }

        return $product_seo_url_data;
    }

    public function getProductLayouts($product_id)
    {
        $product_layout_data = [];

        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_to_layout WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        foreach ($query->rows as $result) {
            $product_layout_data[$result["store_id"]] = $result["layout_id"];
        }

        return $product_layout_data;
    }

    public function getProductRelated($product_id)
    {
        $product_related_data = [];

        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_related WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        foreach ($query->rows as $result) {
            $product_related_data[] = $result["related_id"];
        }

        return $product_related_data;
    }

    public function getProductUpsell($product_id)
    {
        $product_upsell_data = [];

        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_upsell WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        foreach ($query->rows as $result) {
            $product_upsell_data[] = $result["upsell_id"];
        }

        return $product_upsell_data;
    }

    public function getProductAccessory($product_id)
    {
        $product_accessory_data = [];

        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_accessory WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        foreach ($query->rows as $result) {
            $product_accessory_data[] = $result["accessory_id"];
        }

        return $product_accessory_data;
    }

    public function getProductFbt($product_id)
    {
        $product_fbt_data = [];

        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_fbt WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        foreach ($query->rows as $result) {
            $product_fbt_data[] = (int) $result["fbt_id"];
        }

        return $product_fbt_data;
    }

    public function getProductSimilar($product_id)
    {
        $product_similar_data = [];

        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_similar WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        foreach ($query->rows as $result) {
            $product_similar_data[] = (int) $result["similar_id"];
        }

        return $product_similar_data;
    }

    public function getProductRelatedCategories($product_id)
    {
        $product_related_category_data = [];

        $query = $this->db->query(
            "SELECT * FROM " .
                DB_PREFIX .
                "product_related_category WHERE product_id = '" .
                (int) $product_id .
                "'",
        );

        foreach ($query->rows as $result) {
            $product_related_category_data[] = (int) $result["category_id"];
        }

        return $product_related_category_data;
    }

    public function getTotalProducts($data = [])
    {
        $sql =
            "SELECT COUNT(DISTINCT p.product_id) AS total FROM " .
            DB_PREFIX .
            "product p LEFT JOIN " .
            DB_PREFIX .
            "product_description pd ON (p.product_id = pd.product_id) LEFT JOIN " .
            DB_PREFIX .
            "manufacturer m ON (p.manufacturer_id = m.manufacturer_id)";

        $joins = "";
        $where =
            " WHERE pd.language_id = '" .
            (int) $this->config->get("config_language_id") .
            "'";

        if (!empty($data["filter_search"])) {
            $search_like = "%" . $this->db->escape($data["filter_search"]) . "%";
            $joins .=
                " LEFT JOIN " .
                DB_PREFIX .
                "product_variant pvs ON (pvs.product_id = p.product_id)";
            $where .=
                " AND (pd.name LIKE '" .
                $search_like .
                "' OR p.model LIKE '" .
                $search_like .
                "' OR p.sku LIKE '" .
                $search_like .
                "' OR p.upc LIKE '" .
                $search_like .
                "' OR p.ean LIKE '" .
                $search_like .
                "' OR p.jan LIKE '" .
                $search_like .
                "' OR p.isbn LIKE '" .
                $search_like .
                "' OR p.mpn LIKE '" .
                $search_like .
                "' OR pvs.sku LIKE '" .
                $search_like .
                "' OR pvs.model LIKE '" .
                $search_like .
                "' OR pvs.upc LIKE '" .
                $search_like .
                "' OR pvs.ean LIKE '" .
                $search_like .
                "' OR pvs.jan LIKE '" .
                $search_like .
                "' OR pvs.isbn LIKE '" .
                $search_like .
                "' OR pvs.mpn LIKE '" .
                $search_like .
                "')";
        }

        if (!empty($data["filter_name"])) {
            $where .=
                " AND pd.name LIKE '%" .
                $this->db->escape($data["filter_name"]) .
                "%'";
        }

        if (!empty($data["filter_model"])) {
            $where .=
                " AND p.model LIKE '%" .
                $this->db->escape($data["filter_model"]) .
                "%'";
        }

        if (
            isset($data["filter_quantity_min"]) &&
            $data["filter_quantity_min"] !== ""
        ) {
            $where .=
                " AND p.quantity >= '" . (float) $data["filter_quantity_min"] . "'";
        }

        if (
            isset($data["filter_quantity_max"]) &&
            $data["filter_quantity_max"] !== ""
        ) {
            $where .=
                " AND p.quantity <= '" . (float) $data["filter_quantity_max"] . "'";
        }

        if (isset($data["filter_status"]) && $data["filter_status"] !== "") {
            $where .= " AND p.status = '" . (int) $data["filter_status"] . "'";
        }

        if (!empty($data["filter_sku"])) {
            $where .=
                " AND (p.sku LIKE '%" .
                $this->db->escape($data["filter_sku"]) .
                "%' OR p.upc LIKE '%" .
                $this->db->escape($data["filter_sku"]) .
                "%' OR p.ean LIKE '%" .
                $this->db->escape($data["filter_sku"]) .
                "%' OR p.jan LIKE '%" .
                $this->db->escape($data["filter_sku"]) .
                "%' OR p.isbn LIKE '%" .
                $this->db->escape($data["filter_sku"]) .
                "%' OR p.mpn LIKE '%" .
                $this->db->escape($data["filter_sku"]) .
                "%')";
        }

        if (!empty($data["filter_manufacturer"])) {
            $where .=
                " AND m.name LIKE '%" .
                $this->db->escape($data["filter_manufacturer"]) .
                "%'";
        }

        if (!empty($data["filter_category_id"])) {
            $joins .=
                " LEFT JOIN " .
                DB_PREFIX .
                "product_to_category p2c ON (p.product_id = p2c.product_id) LEFT JOIN " .
                DB_PREFIX .
                "category_path cp ON (p2c.category_id = cp.category_id)";
            $where .=
                " AND cp.path_id = '" . (int) $data["filter_category_id"] . "'";
        } elseif (!empty($data["filter_category"])) {
            $category_name = trim(preg_replace('/[>\x{00A0}]+/u', ' ', $data["filter_category"]));

            $joins .=
                " LEFT JOIN " .
                DB_PREFIX .
                "product_to_category p2c ON (p.product_id = p2c.product_id) LEFT JOIN " .
                DB_PREFIX .
                "category_path cp ON (p2c.category_id = cp.category_id) LEFT JOIN " .
                DB_PREFIX .
                "category_description cd ON (cp.path_id = cd.category_id AND cd.language_id = '" .
                (int) $this->config->get("config_language_id") .
                "')";
            $where .=
                " AND cd.name LIKE '%" .
                $this->db->escape($category_name) .
                "%'";
        }

        $sql .= $joins . $where;

        $query = $this->db->query($sql);

        return $query->row["total"];
    }

    public function getTotalProductsByTaxClassId($tax_class_id)
    {
        $query = $this->db->query(
            "SELECT COUNT(*) AS total FROM " .
                DB_PREFIX .
                "product WHERE tax_class_id = '" .
                (int) $tax_class_id .
                "'",
        );

        return $query->row["total"];
    }

    public function getTotalProductsByWeightClassId($weight_class_id)
    {
        $query = $this->db->query(
            "SELECT COUNT(*) AS total FROM " .
                DB_PREFIX .
                "product WHERE weight_class_id = '" .
                (int) $weight_class_id .
                "'",
        );

        return $query->row["total"];
    }

    public function getTotalProductsByLengthClassId($length_class_id)
    {
        $query = $this->db->query(
            "SELECT COUNT(*) AS total FROM " .
                DB_PREFIX .
                "product WHERE length_class_id = '" .
                (int) $length_class_id .
                "'",
        );

        return $query->row["total"];
    }

    public function getTotalProductsByDownloadId($download_id)
    {
        $query = $this->db->query(
            "SELECT COUNT(*) AS total FROM " .
                DB_PREFIX .
                "product_to_download WHERE download_id = '" .
                (int) $download_id .
                "'",
        );

        return $query->row["total"];
    }

    public function getTotalProductsByManufacturerId($manufacturer_id)
    {
        $query = $this->db->query(
            "SELECT COUNT(*) AS total FROM " .
                DB_PREFIX .
                "product WHERE manufacturer_id = '" .
                (int) $manufacturer_id .
                "'",
        );

        return $query->row["total"];
    }

    public function getTotalProductsByAttributeId($attribute_id)
    {
        $query = $this->db->query(
            "SELECT COUNT(*) AS total FROM " .
                DB_PREFIX .
                "product_attribute WHERE attribute_id = '" .
                (int) $attribute_id .
                "'",
        );

        return $query->row["total"];
    }

    public function getTotalProductsByOptionId($option_id)
    {
        $query = $this->db->query(
            "SELECT COUNT(*) AS total FROM " .
                DB_PREFIX .
                "product_option WHERE option_id = '" .
                (int) $option_id .
                "'",
        );

        return $query->row["total"];
    }

    public function updateProductImage($product_id, $image)
    {
        $this->db->query(
            "UPDATE " .
                DB_PREFIX .
                "product SET image = '" .
                $this->db->escape($image) .
                "' WHERE product_id = '" .
                (int) $product_id .
                "'",
        );
    }

    public function updateProductField($product_id, $data)
    {
        // The quantity is owned by the warehouse layer: the inline-edited
        // value becomes an adjustment delta and the cache recomputes.
        if (isset($data["quantity"])) {
            $warehouse = new DockercartWarehouse($this->registry);
            $warehouse->setTotalQuantity((int) $product_id, (float) $data["quantity"], 0, array("reference" => "product-inline"));

            unset($data["quantity"]);
        }

        $float_fields = array('price', 'quantity');
        $int_fields = array('status');
        $string_fields = array('model');

        $sets = array();
        foreach ($float_fields as $field) {
            if (isset($data[$field])) {
                $sets[] = "`" . $field . "` = '" . (float)$data[$field] . "'";
            }
        }
        foreach ($int_fields as $field) {
            if (isset($data[$field])) {
                $sets[] = "`" . $field . "` = '" . (int)$data[$field] . "'";
            }
        }
        foreach ($string_fields as $field) {
            if (isset($data[$field])) {
                $sets[] = "`" . $field . "` = '" . $this->db->escape($data[$field]) . "'";
            }
        }

        if (!empty($sets)) {
            $this->db->query(
                "UPDATE " . DB_PREFIX . "product SET " . implode(', ', $sets) . ", date_modified = NOW() WHERE product_id = '" . (int)$product_id . "'"
            );
        }
    }

    public function updateProductNames($product_id, $names)
    {
        foreach ($names as $language_id => $name) {
            $name = trim((string)$name);

            $this->db->query(
                "UPDATE " . DB_PREFIX . "product_description SET name = '" . $this->db->escape($name) . "' WHERE product_id = '" . (int)$product_id . "' AND language_id = '" . (int)$language_id . "'"
            );
        }
    }

    public function updateProductManufacturer($product_id, $manufacturer_id)
    {
        $this->db->query(
            "UPDATE " . DB_PREFIX . "product SET manufacturer_id = '" . (int)$manufacturer_id . "', date_modified = NOW() WHERE product_id = '" . (int)$product_id . "'"
        );
    }

    public function getProductStoreCounts(array $product_ids)
    {
        if (!$product_ids) {
            return array();
        }

        $product_ids = array_map('intval', $product_ids);

        $query = $this->db->query(
            "SELECT product_id, COUNT(*) AS store_count FROM " .
                DB_PREFIX .
                "product_to_store WHERE product_id IN (" .
                implode(',', $product_ids) .
                ") GROUP BY product_id"
        );

        $store_counts = array();

        foreach ($query->rows as $row) {
            $store_counts[(int)$row['product_id']] = (int)$row['store_count'];
        }

        return $store_counts;
    }

    public function updateProductCategories($product_id, $category_ids)
    {
        $this->db->query("DELETE FROM " . DB_PREFIX . "product_to_category WHERE product_id = '" . (int)$product_id . "'");

        if (!empty($category_ids)) {
            foreach ($category_ids as $category_id) {
                $this->db->query("INSERT INTO " . DB_PREFIX . "product_to_category SET product_id = '" . (int)$product_id . "', category_id = '" . (int)$category_id . "'");
            }
        }
    }

    public function getTotalProductsByLayoutId($layout_id)
    {
        $query = $this->db->query(
            "SELECT COUNT(*) AS total FROM " .
                DB_PREFIX .
                "product_to_layout WHERE layout_id = '" .
                (int) $layout_id .
                "'",
        );

        return $query->row["total"];
    }

    /**
     * Returns option_ids that are configured as variant axes for this product.
     * Combines axes from the submitted $data payload (new save) with any axes
     * already persisted in oc_product_configurable_option (existing edit).
     * Used to server-side guard axis POV price/points/weight against manual
     * tampering via curl or disabled JS.
     */
    private function getAxisOptionIdsForGuard($data, $product_id = 0) {
        $axis_option_ids = array();

        if (!empty($data['product_configurable']['configurable_options']) && is_array($data['product_configurable']['configurable_options'])) {
            foreach ($data['product_configurable']['configurable_options'] as $option_id) {
                $axis_option_ids[] = (int)$option_id;
            }
        }

        if ($product_id) {
            $existing_query = $this->db->query("SELECT option_id FROM " . DB_PREFIX . "product_configurable_option WHERE product_id = '" . (int)$product_id . "'");

            foreach ($existing_query->rows as $row) {
                $axis_option_ids[] = (int)$row['option_id'];
            }
        }

        return array_unique($axis_option_ids);
    }

    /**
     * Normalize attribute text before DB write: decode (possibly
     * multiply-encoded) HTML entities to raw text (e.g. 6.1&quot; -> 6.1").
     * Catalog output is auto-escaped by Twig, so storing raw prevents
     * 6.1&amp;quot; artifacts on the product page.
     */
    private function normalizeAttributeText($value) {
        if (!is_string($value) || $value === '' || strpos($value, '&') === false) {
            return is_string($value) ? $value : '';
        }

        $decoded = $value;

        for ($i = 0; $i < 10; $i++) {
            $next = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if ($next === $decoded) {
                break;
            }

            $decoded = $next;
        }

        return $decoded;
    }

}