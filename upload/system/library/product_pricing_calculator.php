<?php
/** @property \DB $db
 * @property \Config $config
 * @property \Cart $cart
 * @property \Currency $currency
 * @property \Tax $tax
 * @property \Session $session
 * @property \Language $language */
/**
 * ProductPricingCalculator — единый источник формулы «цены товара для
 * покупателя». Раньше эта формула была продублирована в трёх местах:
 * каталог (ModelCatalogProduct), корзина (Cart::getProducts) и админка
 * заказов (ModelSaleOrder) — и уже разошлась в деталях (например, в
 * админке количественные скидки считались по количеству добавляемой
 * строки, а не по накопленному). Теперь все три места используют этот
 * класс.
 *
 * Два режима работы:
 *  - calculate()           — одиночный расчёт (страница товара, админка);
 *  - calculateForLines()   — bulk-расчёт по строкам (корзина): ~8-10
 *    запросов на всю корзину независимо от размера, как и раньше.
 *
 * BXGY и подарки — промо-слой ПОВЕРХ базовой цены: считаются после
 * базового расчёта через существующие Bxgy / catalog model и возвращаются
 * в секции 'promo'. Сама базовая цена — без опций (option_price отдельно),
 * чтобы вызывающие могли корректно пересчитывать BXGY.
 */
class ProductPricingCalculator
{
    private $registry;
    private $config;
    private $db;
    private $customer_group_id;
    private $cg_multiplier;
    private $cg_multiplier_loaded = false;

    /**
     * Request-scoped memo for the reads that do not depend on the line
     * (customer-group multiplier, product-level special / group price /
     * discount, reward points, default variant).
     *
     * One storefront request builds the calculator many times — once per
     * product card, once per variant loop, once per related block — and each
     * instance used to re-read the same rows. Nothing writes these tables
     * during a request; `ProductConfigurable::flushRequestMemo()` (called by
     * every mutator) clears this map as well, so an admin read after a write
     * still sees fresh data.
     *
     * @var array<string,mixed>
     */
    private static $request_memo = array();

    public static function flushRequestMemo()
    {
        self::$request_memo = array();
    }

    public function __construct($registry, array $config = [])
    {
        $this->registry = $registry;
        $this->db = $registry->get('db');
        $this->config = $registry->get('config');
        $this->customer_group_id = isset($config['customer_group_id'])
            ? (int) $config['customer_group_id']
            : (int) $this->config->get('config_customer_group_id');

        $discount = isset($config['customer_group_discount']) ? (float) $config['customer_group_discount'] : null;
        $markup = isset($config['customer_group_markup']) ? (float) $config['customer_group_markup'] : null;

        if ($discount !== null && $markup !== null) {
            $this->cg_multiplier = $this->buildMultiplier($discount, $markup);
            $this->cg_multiplier_loaded = true;
        }
    }

    public function __get($key)
    {
        return $this->registry->get($key);
    }

    /**
     * Одиночный расчёт цены единицы товара/варианта (без опций).
     *
     * @param int   $product_id
     * @param int   $variant_id
     * @param float $quantity    накопленное количество (для количественных скидок)
     * @param array $options     список product_option_value_id (не-axis)
     * @return array{price: float, base_price: float, special: ?float, special_date_end: int,
     *               option_price: float, reward: int, variant_id: int, variant_sku: string,
     *               model: string, is_configurable: bool, tax_class_id: int, quantity: float}
     */
    public function calculate($product_id, $variant_id = 0, $quantity = 1, array $options = [])
    {
        $product_id = (int) $product_id;
        $variant_id = (int) $variant_id;
        $quantity = max(1.0, (float) $quantity);

        $pc = new \ProductConfigurable($this->registry);
        $is_configurable = $variant_id > 0 ? true : $pc->isConfigurable($product_id);

        $variant = null;
        $variant_sku = '';
        $model = '';
        $tax_class_id = 0;

        if ($variant_id > 0) {
            $variant = $this->getVariantRow($variant_id);

            if ($variant === null) {
                // Вариант не найден/отключён — считаем как обычный товар.
                $variant_id = 0;
                $is_configurable = true;
            } else {
                $price = (float) $variant['price'];
                $variant_sku = isset($variant['sku']) ? (string) $variant['sku'] : '';
                $model = !empty($variant['model']) ? $variant['model'] : (!empty($variant['sku']) ? $variant['sku'] : '');
            }
        }

        if ($variant_id <= 0) {
            $row = $this->getProductRow($product_id);

            if ($row === null) {
                return $this->emptyResult($product_id, 0, '', 0, 0, 0.0, $quantity);
            }
            $price = (float) $row['price'];
            $tax_class_id = (int) $row['tax_class_id'];
            $model = $row['model'];
            $variant_sku = '';
        }

        $product_special = $this->getProductSpecial($product_id);
        $product_special_date_end = 0;

        if ($product_special !== null && !empty($product_special['date_end'])) {
            $date_end = (string) $product_special['date_end'];

            if ($date_end !== '' && $date_end !== '0000-00-00' && $date_end !== '0000-00-00 00:00:00') {
                $product_special_date_end = (int) strtotime($date_end);
            }
        }

        $product_cg_price = $this->getProductCustomerGroupPrice($product_id);
        $has_product_cg_price = $product_cg_price !== null && $product_cg_price > 0;

        $variant_cg_price = null;
        $variant_special = null;

        if ($variant_id > 0) {
            $variant_cg_price = $this->getVariantCustomerGroupPrice($variant_id);

            if ($variant_cg_price !== null && $variant_cg_price > 0) {
                $price = $variant_cg_price;
            }
        } elseif ($has_product_cg_price) {
            $price = $product_cg_price;
        }

        $cg_multiplier = $this->getMultiplier();
        $applied_product_special = false;

        // Количественная скидка по накопленному количеству.
        if ($variant_id > 0) {
            $discount = $this->getVariantDiscount($variant_id, $quantity);

            if ($discount !== null && $discount < $price) {
                $price = $discount;
            }
        } else {
            $discount = $this->getProductDiscount($product_id, $quantity);

            if ($discount !== null && $discount < $price) {
                $price = $discount;
            }
        }

        $base_price = $price;

        // Спеццена.
        $applied_variant_special = false;

        if ($variant_id > 0) {
            $variant_special = $this->getVariantSpecialPrice($variant_id);

            if ($variant_special !== null) {
                // Глобальный % применяется к спеццене варианта только при
                // отсутствии групповой цены варианта (зеркалит корзину).
                if ($variant_cg_price === null || $variant_cg_price <= 0) {
                    $variant_special = $variant_special * $cg_multiplier;
                }

                if ($variant_special < $price) {
                    $price = $variant_special;
                    $applied_variant_special = true;
                }
            } elseif (
                $product_special !== null
                && $this->isDefaultVariant($product_id, $variant_id)
            ) {
                // Спеццена товара применяется только к дефолтному варианту
                // (зеркалит корзину и страницу товара).
                $special_price = $this->applyProductSpecialMultiplier($product_special['price'], $has_product_cg_price);

                if ($special_price < $price) {
                    $price = $special_price;
                    $applied_product_special = true;
                }
            }

            if ($variant_cg_price === null || $variant_cg_price <= 0) {
                if (!$applied_product_special && !$applied_variant_special) {
                    $price = $price * $cg_multiplier;
                }
            }
        } else {
            if ($product_special !== null) {
                $special_price = $this->applyProductSpecialMultiplier($product_special['price'], $has_product_cg_price);

                if ($special_price < $price) {
                    $price = $special_price;
                    $applied_product_special = true;
                }
            }

            if (!$has_product_cg_price && !$applied_product_special) {
                $price = $price * $cg_multiplier;
            }
        }

        // Спеццена отбрасывается, если >= цены.
        $special = null;
        $special_date_end = 0;

        if ($variant_id > 0) {
            if ($applied_variant_special) {
                $special = $price;

                // Спеццена варианта: дата окончания той же активной спеццены
                // (тот же ORDER BY, что и getVariantSpecialPrice).
                $pc = new \ProductConfigurable($this->registry);
                $variant_end = $pc->getVariantSpecialEndDate($variant_id, $this->customer_group_id);

                if ($variant_end !== null && $variant_end > 0) {
                    $special_date_end = (int) $variant_end;
                }
            } elseif ($applied_product_special && $price > 0) {
                // Спеццена товара применяется к дефолтному варианту — неси её
                // метаданные (таймер акции на странице товара).
                $special = $price;
                $special_date_end = $product_special_date_end;
            }
        } elseif ($applied_product_special && $price > 0) {
            $special = $price;
            $special_date_end = $product_special_date_end;
        }

        $option_price = $this->calculateOptionPrice($product_id, $options);

        $reward = $this->getReward((int) $product_id);

        return array(
            'price'             => round((float) $price, 4),
            'base_price'        => round((float) $base_price, 4),
            'special'           => $special !== null ? round((float) $special, 4) : null,
            'special_date_end'  => $special_date_end,
            'option_price'      => round((float) $option_price, 4),
            'reward'            => $reward,
            'variant_id'        => $variant_id,
            'variant_sku'       => $variant_sku,
            'model'             => $model,
            'is_configurable'   => $is_configurable,
            'tax_class_id'      => $tax_class_id,
            'quantity'          => $quantity,
        );
    }

    /**
     * Bulk-расчёт по строкам (корзина, заказ). Ключи — "product_id:variant_id".
     *
     * @param array $lines [['product_id'=>, 'variant_id'=>, 'quantity'=>, 'options'=>[]], ...]
     * @param array $preloaded optional raw rows/reward map, passed to calculateLines()
     * @return array{pricing: array, promo: array}
     */
    public function calculateForLines(array $lines, array $preloaded = array())
    {
        if (empty($lines)) {
            return array('pricing' => array(), 'promo' => array('bxgy' => array(), 'gifts' => array()));
        }

        $pricing = $this->calculateLines($lines, $preloaded);

        // Промо-слой поверх базовых цен: BXGY + подарки.
        $promo_lines = array();

        foreach ($lines as $line) {
            $key = (int) $line['product_id'] . ':' . (int) ($line['variant_id'] ?? 0);

            if (!isset($pricing[$key])) {
                continue;
            }

            $promo_lines[] = array(
                'product_id'   => (int) $line['product_id'],
                'variant_id'   => (int) ($line['variant_id'] ?? 0),
                'quantity'     => max(0.0, (float) ($line['quantity'] ?? 0)),
                'price'        => (float) $pricing[$key]['price'] + (float) $pricing[$key]['option_price'],
                'tax_class_id' => (int) $pricing[$key]['tax_class_id'],
            );
        }

        $bxgy = array();

        if (!empty($promo_lines)) {
            $bxgy_lib = new \Bxgy($this->registry);
            $bxgy = $bxgy_lib->getPerProductDiscountsFor($promo_lines);
        }

        return array(
            'pricing' => $pricing,
            'promo'   => array(
                'bxgy'  => $bxgy,
                'gifts' => array(),
            ),
        );
    }

    /**
     * Base prices for many lines — calculateForLines() without the promo layer.
     *
     * Use it where BXGY/gift rows are irrelevant (read-only price display):
     * the promo step is an extra query pair a bundle or cross-sell block does
     * not need.
     *
     * @param array $lines [['product_id'=>, 'variant_id'=>, 'quantity'=>], ...]
     * @param array $preloaded optional already-loaded data:
     *   'product_rows' => [product_id => raw product row],
     *   'variant_rows' => [variant_id => active raw variant row],
     *   'rewards' => ['customer_group_id' => int, 'points' => [product_id => int]]
     * @return array "product_id:variant_id" => pricing (same shape as calculate())
     */
    public function calculateLines(array $lines, array $preloaded = array())
    {
        if (empty($lines)) {
            return array();
        }

        $pricing = array();

        // Накопленное количество по паре product_id:variant_id.
        $accum = array();

        foreach ($lines as $line) {
            $key = (int) $line['product_id'] . ':' . (int) ($line['variant_id'] ?? 0);
            $accum[$key] = ($accum[$key] ?? 0) + max(0.0, (float) ($line['quantity'] ?? 0));
        }

        $product_ids = array();
        $variant_ids = array();

        foreach ($accum as $key => $qty) {
            [$pid, $vid] = array_map('intval', explode(':', $key));
            $product_ids[$pid] = true;

            if ($vid > 0) {
                $variant_ids[$vid] = true;
            }
        }

        $product_ids = array_keys($product_ids);
        $variant_ids = array_keys($variant_ids);

        // Seed already-loaded data into the same memo keys the single-row
        // getters use, then bulk-load only what is still missing.
        $this->seedPreloaded($preloaded);
        $this->preloadProductRows($product_ids);

        if (!empty($variant_ids)) {
            $this->preloadVariantRows($variant_ids);
        }

        $this->preloadRewards($product_ids);

        // Bulk-карты (по образцу Cart::getProducts()).
        $product_cg_price_map = $this->bulkProductCustomerGroupPrices($product_ids);
        $product_discount_map = $this->bulkProductDiscounts($product_ids);
        $product_special_map = $this->bulkProductSpecials($product_ids);

        $pc = new \ProductConfigurable($this->registry);
        $variant_pricing = $pc->getVariantPricingByProductIds($product_ids, $this->customer_group_id);
        $configurable_data = $pc->getConfigurableDataByProductIds($product_ids);
        $default_variants = $pc->getDefaultVariantsByProductIds($product_ids);

        $cg_multiplier = $this->getMultiplier();

        $pricing = array();

        foreach ($accum as $key => $quantity) {
            [$pid, $vid] = array_map('intval', explode(':', $key));
            $pricing[$key] = $this->priceForLine(
                $pid,
                $vid,
                $quantity,
                $product_cg_price_map,
                $product_discount_map,
                $product_special_map,
                $variant_pricing,
                $default_variants,
                $cg_multiplier,
                isset($configurable_data['configurable'][$pid])
            );
        }


        return $pricing;
    }

    /**
     * Цена/спеццена всех вариантов ОДНОГО товара — страница товара, где нужны
     * цены каждого варианта для селектора.
     *
     * Цикл `calculate()` стоил ~8 запросов на вариант (спеццена, группа, тир,
     * спеццена варианта, дата окончания, reward, сам вариант). Здесь те же
     * данные читаются картами на весь товар, а строки вариантов приходят от
     * вызывающего (`ProductConfigurable::getVariants()`, который к тому же
     * кэширует их на время запроса). Формула не дублируется: обе ветки идут
     * через priceForLine(), поэтому страница, корзина и админка по-прежнему
     * считают одинаково.
     *
     * @param int   $product_id
     * @param array $variant_rows строки из ProductConfigurable::getVariants()
     * @param float $quantity     накопленное количество (1 на странице товара)
     * @return array variant_id => pricing (тот же формат, что у calculate())
     */
    public function calculateVariants($product_id, array $variant_rows, $quantity = 1)
    {
        $product_id = (int) $product_id;
        $quantity = max(1.0, (float) $quantity);
        $result = array();

        if ($product_id <= 0 || empty($variant_rows)) {
            return $result;
        }

        $product_ids = array($product_id);

        $product_cg_price_map = $this->bulkProductCustomerGroupPrices($product_ids);
        $product_discount_map = $this->bulkProductDiscounts($product_ids);
        $product_special_map = $this->bulkProductSpecials($product_ids);

        $pc = new \ProductConfigurable($this->registry);
        $variant_pricing = $pc->getVariantPricingByProductIds($product_ids, $this->customer_group_id);
        $configurable_data = $pc->getConfigurableDataByProductIds($product_ids);
        $default_variants = $pc->getDefaultVariantsByProductIds($product_ids);

        $cg_multiplier = $this->getMultiplier();
        $is_configurable = isset($configurable_data['configurable'][$product_id]);

        foreach ($variant_rows as $variant_row) {
            $variant_id = (int) ($variant_row['variant_id'] ?? 0);

            // Disabled variants are hidden by getVariants() already; keep the
            // guard so a hand-built row cannot be priced as if it were active.
            if ($variant_id <= 0 || empty($variant_row['status'])) {
                continue;
            }

            $result[$variant_id] = $this->priceForLine(
                $product_id,
                $variant_id,
                $quantity,
                $product_cg_price_map,
                $product_discount_map,
                $product_special_map,
                $variant_pricing,
                $default_variants,
                $cg_multiplier,
                $is_configurable,
                $variant_row
            );
        }

        return $result;
    }

    /* ────────────────────────── внутренняя лестница ────────────────────────── */

    /**
     * @param array|null $variant_row A variant row already loaded by the caller
     *                                (`ProductConfigurable::getVariants()`), so a
     *                                bulk call does not re-read it per line.
     * @param array|null $product_row The product row, once loaded by the caller.
     */
    private function priceForLine($product_id, $variant_id, $quantity, array $product_cg_price_map, array $product_discount_map, array $product_special_map, array $variant_pricing, array $default_variants, $cg_multiplier, $is_configurable, $variant_row = null, $product_row = null)
    {
        $quantity = max(1.0, (float) $quantity);

        $tax_class_id = 0;
        $variant_sku = '';
        $model = '';

        // Базовая цена: вариант или товар.
        if ($variant_id > 0) {
            if ($variant_row === null) {
                // Memoized: the same variant is priced by several blocks in one
                // request (buy box, bundle, compare, CFP).
                $variant_row = $this->getVariantRow($variant_id);
            }

            if ($variant_row === null) {
                $variant_id = 0;
                $is_configurable = true;
            } else {
                $row = $variant_row;
                $price = (float) $row['price'];
                $model = !empty($row['model']) ? $row['model'] : (!empty($row['sku']) ? $row['sku'] : '');
                $variant_sku = (string) ($row['sku'] ?? '');
            }
        }

        if ($variant_id <= 0) {
            if ($product_row === null) {
                $product_row = $this->getProductRow($product_id);
            }

            if ($product_row === null) {
                return $this->emptyResult($product_id, 0, '', 0, 0, 0.0, $quantity);
            }

            $row = $product_row;
            $price = (float) $row['price'];
            $tax_class_id = (int) $row['tax_class_id'];
            $model = $row['model'];
            $variant_sku = '';
        }

        $product_special = isset($product_special_map[$product_id][0]) ? $product_special_map[$product_id][0] : null;
        $product_cg_price = isset($product_cg_price_map[$product_id]) ? $product_cg_price_map[$product_id] : null;
        $has_product_cg_price = $product_cg_price !== null && $product_cg_price > 0;
        $product_special_date_end = 0;

        if ($product_special !== null && !empty($product_special['date_end'])) {
            $date_end = (string) $product_special['date_end'];

            if ($date_end !== '' && $date_end !== '0000-00-00' && $date_end !== '0000-00-00 00:00:00') {
                $product_special_date_end = (int) strtotime($date_end);
            }
        }

        $variant_cg_price = null;
        $variant_special = null;

        if ($variant_id > 0) {
            $variant_cg_price = isset($variant_pricing['cg_prices'][$product_id][$variant_id])
                ? $variant_pricing['cg_prices'][$product_id][$variant_id]
                : null;

            if ($variant_cg_price !== null && $variant_cg_price > 0) {
                $price = $variant_cg_price;
            }
        } elseif ($has_product_cg_price) {
            $price = $product_cg_price;
        }

        $applied_product_special = false;

        // Количественная скидка по накопленному количеству.
        if ($variant_id > 0) {
            $discount = $this->pickVariantDiscount($variant_pricing, $variant_id, $quantity);

            if ($discount !== null && $discount < $price) {
                $price = $discount;
            }
        } else {
            $discount = $this->pickProductDiscount($product_discount_map, $product_id, $quantity);

            if ($discount !== null && $discount < $price) {
                $price = $discount;
            }
        }

        $base_price = $price;

        // Спеццена.
        $applied_variant_special = false;

        if ($variant_id > 0) {
            $variant_special = $this->pickVariantSpecial($variant_pricing, $variant_id);

            if ($variant_special !== null) {
                if ($variant_cg_price === null || $variant_cg_price <= 0) {
                    $variant_special = $variant_special * $cg_multiplier;
                }

                if ($variant_special < $price) {
                    $price = $variant_special;
                    $applied_variant_special = true;
                }
            } elseif (
                $product_special !== null
                && isset($default_variants[$product_id])
                && (int) $default_variants[$product_id]['variant_id'] === $variant_id
            ) {
                $special_price = $this->applyProductSpecialMultiplier($product_special['price'], $has_product_cg_price);

                if ($special_price < $price) {
                    $price = $special_price;
                    $applied_product_special = true;
                }
            }

            if ($variant_cg_price === null || $variant_cg_price <= 0) {
                if (!$applied_product_special && !$applied_variant_special) {
                    $price = $price * $cg_multiplier;
                }
            }
        } else {
            if ($product_special !== null) {
                $special_price = $this->applyProductSpecialMultiplier($product_special['price'], $has_product_cg_price);

                if ($special_price < $price) {
                    $price = $special_price;
                    $applied_product_special = true;
                }
            }

            if (!$has_product_cg_price && !$applied_product_special) {
                $price = $price * $cg_multiplier;
            }
        }

        $special = null;
        $special_date_end = 0;

        if ($variant_id > 0) {
            if ($applied_variant_special) {
                $special = $price;

                // Спеццена варианта: дата окончания той же активной спеццены.
                $variant_end = $this->pickVariantSpecialEnd($variant_pricing, $variant_id);

                if ($variant_end !== null && $variant_end > 0) {
                    $special_date_end = (int) $variant_end;
                }
            } elseif ($applied_product_special && $price > 0) {
                // Спеццена товара применяется к дефолтному варианту — неси её
                // метаданные (единая формула со страницей товара).
                $special = $price;
                $special_date_end = $product_special_date_end;
            }
        } elseif ($applied_product_special && $price > 0) {
            $special = $price;
            $special_date_end = $product_special_date_end;
        }

        $reward = $this->getReward((int) $product_id);

        return array(
            'price'             => round((float) $price, 4),
            'base_price'        => round((float) $base_price, 4),
            'special'           => $special !== null ? round((float) $special, 4) : null,
            'special_date_end'  => $special_date_end,
            'option_price'      => 0.0,
            'reward'            => $reward,
            'variant_id'        => $variant_id,
            'variant_sku'       => $variant_sku,
            'model'             => $model,
            'is_configurable'   => $is_configurable,
            'tax_class_id'      => $tax_class_id,
            'quantity'          => $quantity,
        );
    }

    /* ────────────────────────── данные (одиночные) ────────────────────────── */

    private function getProductSpecial($product_id)
    {
        if (!$this->customer_group_id) {
            return null;
        }

        $memo_key = 'product_special.' . (int) $product_id . '.' . $this->customer_group_id;

        if (!array_key_exists($memo_key, self::$request_memo)) {
            $query = $this->db->query("SELECT price, date_end FROM `" . DB_PREFIX . "product_special` WHERE product_id = '" . (int) $product_id . "' AND customer_group_id = '" . $this->customer_group_id . "' AND ((date_start = '0000-00-00' OR date_start < NOW()) AND (date_end = '0000-00-00' OR date_end > NOW())) ORDER BY priority ASC, price ASC, product_special_id ASC LIMIT 1");

            self::$request_memo[$memo_key] = $query->num_rows ? $query->row : null;
        }

        return self::$request_memo[$memo_key];
    }

    private function getProductCustomerGroupPrice($product_id)
    {
        if (!$this->customer_group_id) {
            return null;
        }

        $memo_key = 'product_cg_price.' . (int) $product_id . '.' . $this->customer_group_id;

        if (!array_key_exists($memo_key, self::$request_memo)) {
            $query = $this->db->query("SELECT price FROM `" . DB_PREFIX . "dockercart_product_customer_group_price` WHERE product_id = '" . (int) $product_id . "' AND customer_group_id = '" . $this->customer_group_id . "'");

            self::$request_memo[$memo_key] = $query->num_rows ? (float) $query->row['price'] : null;
        }

        return self::$request_memo[$memo_key];
    }

    private function getProductDiscount($product_id, $quantity)
    {
        if (!$this->customer_group_id) {
            return null;
        }

        $quantity = max(1.0, (float) $quantity);
        $memo_key = 'product_discount.' . (int) $product_id . '.' . $this->customer_group_id . '.' . rtrim(rtrim(number_format($quantity, 4, '.', ''), '0'), '.');

        if (!array_key_exists($memo_key, self::$request_memo)) {
            $query = $this->db->query("SELECT price FROM `" . DB_PREFIX . "product_discount` WHERE product_id = '" . (int) $product_id . "' AND customer_group_id = '" . $this->customer_group_id . "' AND quantity <= '" . (float) $quantity . "' AND ((date_start = '0000-00-00' OR date_start < NOW()) AND (date_end = '0000-00-00' OR date_end > NOW())) ORDER BY quantity DESC, priority ASC, price ASC LIMIT 1");

            self::$request_memo[$memo_key] = $query->num_rows ? (float) $query->row['price'] : null;
        }

        return self::$request_memo[$memo_key];
    }

    private function getVariantCustomerGroupPrice($variant_id)
    {
        if (!$this->customer_group_id) {
            return null;
        }

        $pc = new \ProductConfigurable($this->registry);

        return $pc->getVariantCustomerGroupPrice((int) $variant_id, $this->customer_group_id);
    }

    private function getVariantSpecialPrice($variant_id)
    {
        if (!$this->customer_group_id) {
            return null;
        }

        $pc = new \ProductConfigurable($this->registry);

        return $pc->getVariantSpecialPrice((int) $variant_id, $this->customer_group_id);
    }

    private function getVariantDiscount($variant_id, $quantity)
    {
        if (!$this->customer_group_id) {
            return null;
        }

        $pc = new \ProductConfigurable($this->registry);

        return $pc->getVariantDiscountPrice((int) $variant_id, $this->customer_group_id, $quantity);
    }

    /**
     * `SELECT price, model, sku FROM product_variant … status = '1'` memoized
     * for the request: the product page prices its default variant from several
     * blocks (buy box, compare, bundle, CFP) and used to re-read the same row.
     */
    private function getVariantRow($variant_id)
    {
        $memo_key = 'calc_variant_row.' . (int) $variant_id;

        if (!array_key_exists($memo_key, self::$request_memo)) {
            $query = $this->db->query("SELECT price, model, sku FROM `" . DB_PREFIX . "product_variant` WHERE variant_id = '" . (int) $variant_id . "' AND status = '1'");

            self::$request_memo[$memo_key] = $query->num_rows ? $query->row : null;
        }

        return self::$request_memo[$memo_key];
    }

    /**
     * `SELECT price, tax_class_id, model, sku FROM product` memoized for the
     * request (same reason as getVariantRow()).
     */
    private function getProductRow($product_id)
    {
        $memo_key = 'calc_product_row.' . (int) $product_id;

        if (!array_key_exists($memo_key, self::$request_memo)) {
            $query = $this->db->query("SELECT price, tax_class_id, model, sku FROM `" . DB_PREFIX . "product` WHERE product_id = '" . (int) $product_id . "'");

            self::$request_memo[$memo_key] = $query->num_rows ? $query->row : null;
        }

        return self::$request_memo[$memo_key];
    }

    /**
     * Reward points for a product in the active customer group (0 = none).
     * Memoized: a product page asks for it once per variant and a listing once
     * per card, but the answer only depends on (product, group).
     */
    private function getReward($product_id)
    {
        if (!$this->customer_group_id) {
            return 0;
        }

        $memo_key = 'reward.' . (int) $product_id . '.' . $this->customer_group_id;

        if (!array_key_exists($memo_key, self::$request_memo)) {
            $query = $this->db->query("SELECT points FROM `" . DB_PREFIX . "product_reward` WHERE product_id = '" . (int) $product_id . "' AND customer_group_id = '" . $this->customer_group_id . "'");

            self::$request_memo[$memo_key] = $query->num_rows ? (int) $query->row['points'] : 0;
        }

        return self::$request_memo[$memo_key];
    }

    /**
     * Seed rows/maps already loaded by the caller into the request memo. Only
     * raw product-currency rows are accepted; active variant rows only, so a
     * disabled row cannot be priced as if getVariantRow() had found it.
     */
    private function seedPreloaded(array $preloaded)
    {
        if (!empty($preloaded['product_rows']) && is_array($preloaded['product_rows'])) {
            foreach ($preloaded['product_rows'] as $product_id => $row) {
                if (!is_array($row)) {
                    continue;
                }

                $memo_key = 'calc_product_row.' . (int) $product_id;

                if (!array_key_exists($memo_key, self::$request_memo)) {
                    self::$request_memo[$memo_key] = $row;
                }
            }
        }

        if (!empty($preloaded['variant_rows']) && is_array($preloaded['variant_rows'])) {
            foreach ($preloaded['variant_rows'] as $variant_id => $row) {
                if (!is_array($row) || empty($row['status'])) {
                    continue;
                }

                $memo_key = 'calc_variant_row.' . (int) $variant_id;

                if (!array_key_exists($memo_key, self::$request_memo)) {
                    self::$request_memo[$memo_key] = $row;
                }
            }
        }

        $rewards = isset($preloaded['rewards']) && is_array($preloaded['rewards']) ? $preloaded['rewards'] : null;

        if (
            $rewards !== null
            && $this->customer_group_id > 0
            && (int) ($rewards['customer_group_id'] ?? 0) === $this->customer_group_id
            && isset($rewards['points'])
            && is_array($rewards['points'])
        ) {
            foreach ($rewards['points'] as $product_id => $points) {
                $memo_key = 'reward.' . (int) $product_id . '.' . $this->customer_group_id;

                if (!array_key_exists($memo_key, self::$request_memo)) {
                    self::$request_memo[$memo_key] = (int) $points;
                }
            }
        }
    }

    /**
     * Bulk-prefill the memo keys getProductRow() reads, one SELECT per batch.
     * Missing products are memoized as null so a later getter cannot re-query
     * them one by one.
     *
     * @param array<int,int> $product_ids
     */
    private function preloadProductRows(array $product_ids)
    {
        $missing = array();

        foreach ($product_ids as $product_id) {
            $product_id = (int) $product_id;

            if ($product_id <= 0) {
                continue;
            }

            $memo_key = 'calc_product_row.' . $product_id;

            if (!array_key_exists($memo_key, self::$request_memo)) {
                $missing[$product_id] = $memo_key;
            }
        }

        if (empty($missing)) {
            return;
        }

        foreach ($missing as $memo_key) {
            self::$request_memo[$memo_key] = null;
        }

        $query = $this->db->query("SELECT product_id, price, tax_class_id, model, sku FROM `" . DB_PREFIX . "product` WHERE product_id IN (" . implode(',', array_keys($missing)) . ")");

        foreach ($query->rows as $row) {
            $product_id = (int) $row['product_id'];

            if (isset($missing[$product_id])) {
                self::$request_memo[$missing[$product_id]] = $row;
            }
        }
    }

    /**
     * Bulk-prefill the memo keys getVariantRow() reads. Only active variants
     * exist in the map; disabled/missing ids are memoized as null.
     *
     * @param array<int,int> $variant_ids
     */
    private function preloadVariantRows(array $variant_ids)
    {
        $missing = array();

        foreach ($variant_ids as $variant_id) {
            $variant_id = (int) $variant_id;

            if ($variant_id <= 0) {
                continue;
            }

            $memo_key = 'calc_variant_row.' . $variant_id;

            if (!array_key_exists($memo_key, self::$request_memo)) {
                $missing[$variant_id] = $memo_key;
            }
        }

        if (empty($missing)) {
            return;
        }

        foreach ($missing as $memo_key) {
            self::$request_memo[$memo_key] = null;
        }

        $query = $this->db->query("SELECT variant_id, price, model, sku FROM `" . DB_PREFIX . "product_variant` WHERE variant_id IN (" . implode(',', array_keys($missing)) . ") AND status = '1'");

        foreach ($query->rows as $row) {
            $variant_id = (int) $row['variant_id'];

            if (isset($missing[$variant_id])) {
                self::$request_memo[$missing[$variant_id]] = $row;
            }
        }
    }

    /**
     * Bulk-prefill the memo keys getReward() reads for the active group.
     * Products without a reward row are memoized as 0.
     *
     * @param array<int,int> $product_ids
     */
    private function preloadRewards(array $product_ids)
    {
        if (!$this->customer_group_id) {
            return;
        }

        $missing = array();

        foreach ($product_ids as $product_id) {
            $product_id = (int) $product_id;

            if ($product_id <= 0) {
                continue;
            }

            $memo_key = 'reward.' . $product_id . '.' . $this->customer_group_id;

            if (!array_key_exists($memo_key, self::$request_memo)) {
                $missing[$product_id] = $memo_key;
            }
        }

        if (empty($missing)) {
            return;
        }

        foreach ($missing as $memo_key) {
            self::$request_memo[$memo_key] = 0;
        }

        $query = $this->db->query("SELECT product_id, points FROM `" . DB_PREFIX . "product_reward` WHERE product_id IN (" . implode(',', array_keys($missing)) . ") AND customer_group_id = '" . $this->customer_group_id . "'");

        foreach ($query->rows as $row) {
            $product_id = (int) $row['product_id'];

            if (isset($missing[$product_id])) {
                self::$request_memo[$missing[$product_id]] = (int) $row['points'];
            }
        }
    }

    private function isDefaultVariant($product_id, $variant_id)
    {
        $memo_key = 'default_variant.' . (int) $product_id;

        if (!array_key_exists($memo_key, self::$request_memo)) {
            $query = $this->db->query("SELECT default_variant_id FROM `" . DB_PREFIX . "product_configurable` WHERE product_id = '" . (int) $product_id . "' AND default_variant_id IS NOT NULL AND default_variant_id > 0");

            self::$request_memo[$memo_key] = ($query->num_rows) ? (int) $query->row['default_variant_id'] : 0;
        }

        return self::$request_memo[$memo_key] > 0 && self::$request_memo[$memo_key] === (int) $variant_id;
    }

    /* ────────────────────────── данные (bulk) ────────────────────────── */

    private function bulkProductCustomerGroupPrices(array $product_ids)
    {
        $map = array();

        if (empty($product_ids) || !$this->customer_group_id) {
            return $map;
        }

        $key_ids = array_values(array_unique(array_map('intval', $product_ids)));
        sort($key_ids);
        $memo_key = 'bulk_cg_prices.' . $this->customer_group_id . '.' . implode(',', $key_ids);

        if (array_key_exists($memo_key, self::$request_memo)) {
            return self::$request_memo[$memo_key];
        }

        $query = $this->db->query("SELECT product_id, price FROM `" . DB_PREFIX . "dockercart_product_customer_group_price` WHERE product_id IN (" . implode(',', $product_ids) . ") AND customer_group_id = '" . $this->customer_group_id . "'");

        foreach ($query->rows as $row) {
            $map[(int) $row['product_id']] = (float) $row['price'];
        }

        self::$request_memo[$memo_key] = $map;

        return $map;
    }

    private function bulkProductDiscounts(array $product_ids)
    {
        $map = array();

        if (empty($product_ids) || !$this->customer_group_id) {
            return $map;
        }

        $key_ids = array_values(array_unique(array_map('intval', $product_ids)));
        sort($key_ids);
        $memo_key = 'bulk_discounts.' . $this->customer_group_id . '.' . implode(',', $key_ids);

        if (array_key_exists($memo_key, self::$request_memo)) {
            return self::$request_memo[$memo_key];
        }

        $query = $this->db->query("SELECT product_id, price, quantity, priority FROM `" . DB_PREFIX . "product_discount` WHERE product_id IN (" . implode(',', $product_ids) . ") AND customer_group_id = '" . $this->customer_group_id . "' AND ((date_start = '0000-00-00' OR date_start < NOW()) AND (date_end = '0000-00-00' OR date_end > NOW())) ORDER BY quantity DESC, priority ASC, price ASC");

        foreach ($query->rows as $row) {
            $map[(int) $row['product_id']][] = $row;
        }

        self::$request_memo[$memo_key] = $map;

        return $map;
    }

    private function bulkProductSpecials(array $product_ids)
    {
        $map = array();

        if (empty($product_ids) || !$this->customer_group_id) {
            return $map;
        }

        $key_ids = array_values(array_unique(array_map('intval', $product_ids)));
        sort($key_ids);
        $memo_key = 'bulk_specials.' . $this->customer_group_id . '.' . implode(',', $key_ids);

        if (array_key_exists($memo_key, self::$request_memo)) {
            return self::$request_memo[$memo_key];
        }

        $query = $this->db->query("SELECT product_id, price, priority, date_end FROM `" . DB_PREFIX . "product_special` WHERE product_id IN (" . implode(',', $product_ids) . ") AND customer_group_id = '" . $this->customer_group_id . "' AND ((date_start = '0000-00-00' OR date_start < NOW()) AND (date_end = '0000-00-00' OR date_end > NOW())) ORDER BY priority ASC, price ASC, product_special_id ASC");

        foreach ($query->rows as $row) {
            $map[(int) $row['product_id']][] = $row;
        }

        self::$request_memo[$memo_key] = $map;

        return $map;
    }

    private function pickProductDiscount(array $map, $product_id, $quantity)
    {
        if (!isset($map[$product_id])) {
            return null;
        }

        foreach ($map[$product_id] as $row) {
            if ((float) $row['quantity'] <= $quantity) {
                return (float) $row['price'];
            }
        }

        return null;
    }

    private function pickVariantDiscount(array $variant_pricing, $variant_id, $quantity)
    {
        if (empty($variant_pricing['discounts'][(int) $variant_id])) {
            return null;
        }

        // Глубочайший подходящий тир, а не первая попавшаяся строка: порядок
        // строк в bulk-карте — деталь реализации (quantity DESC), а цена
        // корзины обязана совпадать с getVariantDiscountPrice()
        // (ORDER BY quantity DESC ... LIMIT 1) и с тем, что показывает
        // страница товара. Иначе тир «5+» молча заменялся тиром «2+».
        $now = date('Y-m-d H:i:s');
        $best = null;

        foreach ($variant_pricing['discounts'][(int) $variant_id] as $row) {
            if ((int) $row['customer_group_id'] !== $this->customer_group_id) {
                continue;
            }

            if (!(($row['date_start'] === '0000-00-00' || $row['date_start'] < $now) && ($row['date_end'] === '0000-00-00' || $row['date_end'] > $now))) {
                continue;
            }

            if ((float) $row['quantity'] > $quantity) {
                continue;
            }

            if ($best !== null) {
                // Тот же порядок, что в SQL: quantity DESC, priority ASC, price ASC.
                if ((float) $row['quantity'] < (float) $best['quantity']) {
                    continue;
                }

                if ((float) $row['quantity'] === (float) $best['quantity']) {
                    if ((int) $row['priority'] > (int) $best['priority']) {
                        continue;
                    }

                    if ((int) $row['priority'] === (int) $best['priority'] && (float) $row['price'] >= (float) $best['price']) {
                        continue;
                    }
                }
            }

            $best = $row;
        }

        return $best !== null ? (float) $best['price'] : null;
    }

    private function pickVariantSpecial(array $variant_pricing, $variant_id)
    {
        foreach ($variant_pricing['specials'] as $vid => $rows) {
            if ((int) $vid !== (int) $variant_id) {
                continue;
            }

            // Низшая активная спеццена для текущей группы (как в корзине).
            $best = null;

            foreach ($rows as $row) {
                if ((int) $row['customer_group_id'] !== $this->customer_group_id) {
                    continue;
                }

                if (!(($row['date_start'] === '0000-00-00' || $row['date_start'] < date('Y-m-d H:i:s')) && ($row['date_end'] === '0000-00-00' || $row['date_end'] > date('Y-m-d H:i:s')))) {
                    continue;
                }

                if ($best === null || (float) $row['price'] < (float) $best) {
                    $best = (float) $row['price'];
                }
            }

            if ($best !== null) {
                return $best;
            }
        }

        return null;
    }

    /**
     * Дата окончания активной спеццены варианта (та же строка, что выбирает
     * pickVariantSpecial: низшая активная цена для текущей группы).
     */
    private function pickVariantSpecialEnd(array $variant_pricing, $variant_id)
    {
        foreach ($variant_pricing['specials'] as $vid => $rows) {
            if ((int) $vid !== (int) $variant_id) {
                continue;
            }

            $best = null;
            $best_end = null;

            foreach ($rows as $row) {
                if ((int) $row['customer_group_id'] !== $this->customer_group_id) {
                    continue;
                }

                if (!(($row['date_start'] === '0000-00-00' || $row['date_start'] < date('Y-m-d H:i:s')) && ($row['date_end'] === '0000-00-00' || $row['date_end'] > date('Y-m-d H:i:s')))) {
                    continue;
                }

                if ($best === null || (float) $row['price'] < (float) $best) {
                    $best = (float) $row['price'];
                    $best_end = $row['date_end'];
                }
            }

            if ($best !== null && $best_end !== null) {
                $date_end = (string) $best_end;

                if ($date_end !== '' && $date_end !== '0000-00-00' && $date_end !== '0000-00-00 00:00:00') {
                    return (int) strtotime($date_end);
                }
            }
        }

        return null;
    }

    /* ────────────────────────── опции и группа ────────────────────────── */

    /**
     * Сумма опционных цен (не-axis) для списка product_option_value_id.
     */
    public function calculateOptionPrice($product_id, array $option_value_ids)
    {
        $option_price = 0.0;

        if (empty($option_value_ids)) {
            return $option_price;
        }

        $ids = array_values(array_unique(array_map('intval', $option_value_ids)));
        $ids = array_filter($ids, function ($id) {
            return $id > 0;
        });

        if (empty($ids)) {
            return $option_price;
        }

        $query = $this->db->query("SELECT pov.product_option_value_id, pov.option_id, COALESCE(cgp.price, pov.price) AS price, COALESCE(cgp.price_prefix, pov.price_prefix) AS price_prefix FROM `" . DB_PREFIX . "product_option_value` pov LEFT JOIN `" . DB_PREFIX . "dockercart_product_option_value_customer_group_price` cgp ON (cgp.product_option_value_id = pov.product_option_value_id AND cgp.customer_group_id = '" . $this->customer_group_id . "') WHERE pov.product_option_value_id IN (" . implode(',', $ids) . ") AND pov.product_id = '" . (int) $product_id . "'");

        // Axis-опции (варианты) в цену не входят.
        $axis_ids = array();
        $axis_query = $this->db->query("SELECT option_id FROM `" . DB_PREFIX . "product_configurable_option` WHERE product_id = '" . (int) $product_id . "'");

        foreach ($axis_query->rows as $row) {
            $axis_ids[(int) $row['option_id']] = true;
        }

        foreach ($query->rows as $row) {
            if (isset($axis_ids[(int) $row['option_id']])) {
                continue;
            }

            if ($row['price_prefix'] === '+') {
                $option_price += (float) $row['price'];
            } elseif ($row['price_prefix'] === '-') {
                $option_price -= (float) $row['price'];
            }
        }

        return $option_price;
    }

    /**
     * Глобальный % группы применяется к спеццене товара только при
     * отсутствии групповой цены товара (зеркалит корзину).
     */
    private function applyProductSpecialMultiplier($special_price, $has_product_cg_price)
    {
        $multiplier = $this->getMultiplier();

        if ($multiplier == 1.0) {
            return (float) $special_price;
        }

        if ($has_product_cg_price) {
            return (float) $special_price;
        }

        return (float) $special_price * $multiplier;
    }

    private function getMultiplier()
    {
        if (!$this->cg_multiplier_loaded) {
            $this->cg_multiplier = $this->loadGroupMultiplier();
            $this->cg_multiplier_loaded = true;
        }

        return $this->cg_multiplier;
    }

    private function loadGroupMultiplier()
    {
        if (!$this->customer_group_id) {
            return 1.0;
        }

        $memo_key = 'group_multiplier.' . $this->customer_group_id;

        if (!array_key_exists($memo_key, self::$request_memo)) {
            $query = $this->db->query("SELECT discount_percent, markup_percent FROM `" . DB_PREFIX . "customer_group` WHERE customer_group_id = '" . $this->customer_group_id . "'");

            if (!$query->num_rows) {
                self::$request_memo[$memo_key] = 1.0;
            } else {
                self::$request_memo[$memo_key] = $this->buildMultiplier((float) $query->row['discount_percent'], (float) $query->row['markup_percent']);
            }
        }

        return self::$request_memo[$memo_key];
    }

    private function buildMultiplier($discount, $markup)
    {
        if ($discount < 0) {
            $discount = 0;
        } elseif ($discount > 100) {
            $discount = 100;
        }

        if ($markup < 0) {
            $markup = 0;
        } elseif ($markup > 100) {
            $markup = 100;
        }

        if ($discount > 0 && $markup > 0) {
            $markup = 0;
        }

        if ($discount > 0) {
            return (100 - $discount) / 100;
        }

        if ($markup > 0) {
            return (100 + $markup) / 100;
        }

        return 1.0;
    }

    private function emptyResult($product_id, $variant_id, $variant_sku, $tax_class_id, $reward, $option_price, $quantity)
    {
        return array(
            'price'             => 0.0,
            'base_price'        => 0.0,
            'special'           => null,
            'special_date_end'  => 0,
            'option_price'      => round((float) $option_price, 4),
            'reward'            => $reward,
            'variant_id'        => $variant_id,
            'variant_sku'       => $variant_sku,
            'model'             => '',
            'is_configurable'   => false,
            'tax_class_id'      => $tax_class_id,
            'quantity'          => $quantity,
        );
    }
}
