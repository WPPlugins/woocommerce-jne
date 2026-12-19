<?php
/**
 * What an order physically ships, for Generate Resi.
 *
 * The single source for the weight and the item list of the order preview, the
 * rate request, the create-order payload and the packing slip, so the resi is
 * quoted on the same weight WooCommerce shipped at checkout:
 *
 * - Only items that need shipping carry weight. Virtual products, and child items
 *   of a bundle that are packed inside their container, stay in the list (packing
 *   description, declared value) with weight 0. At checkout WooCommerce never put
 *   them in the shipping package.
 * - A bundle container uses the per-unit weight its plugin stored at order time
 *   (`_bundle_weight`, `_composite_weight`), which includes any child weight the
 *   bundle aggregates.
 * - A shippable product without a weight gets the store's Berat Default, per
 *   unit, exactly like aw_shipping_calculate_weight() at checkout. Never a silent
 *   1 kg.
 * - The total is never below MIN_WEIGHT (1 kg), the checkout and courier minimum.
 *
 * Bundle plugins covered:
 * - WooCommerce Product Bundles: `_bundled_by`, `_bundled_item_needs_shipping`, `_bundle_weight`.
 * - Composite Products: `_composite_parent`, `_component_needs_shipping`, `_composite_weight`.
 * - Mix and Match Products: `_mnm_container` (+ the container's per-item shipping setting).
 * - WPC Product Bundles (woosb): `_woosb_parent_id` / `_woosb_ids` + the bundle's
 *   `woosb_shipping_fee` (`whole` packs the children, `each` ships them instead
 *   of the bundle), mirroring WPC's own cart_shipping_packages / cart_contents_weight.
 * A child with no "needs shipping" flag is packed when its container ships itself.
 *
 * @package AgenWebsite Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Fulfillment_Package')):

    class AWShipping_Fulfillment_Package
    {
        /**
         * Minimum shipment weight in kg: checkout sends 1 kg for an empty package
         * (aw_shipping_calculate_weight()), api-core falls back to 1 kg, and the
         * couriers charge at least 1 kg.
         */
        const MIN_WEIGHT = 1.0;

        /** Item ships itself and carries its own weight. */
        const SHIPS = 'ships';

        /** Child of a bundle, packed inside its container (weight is the container's). */
        const PACKED = 'packed';

        /** Product does not need shipping (virtual). */
        const VIRTUAL = 'virtual';

        /** Bundle container whose contents ship instead of the container itself. */
        const CONTAINER = 'container';

        /**
         * Build the shipment package of an order.
         *
         * @param WC_Order $order
         * @return array {
         *     @type array $items          One row per order line item (see build_row()).
         *     @type float $items_weight   Sum of the shipped weight, kg.
         *     @type float $total_weight   items_weight, at least MIN_WEIGHT.
         *     @type float $min_weight     MIN_WEIGHT.
         *     @type float $default_weight Berat Default used for products without weight, kg.
         *     @type bool  $uses_default   Some shipped item had no weight of its own.
         * }
         */
        public static function build($order)
        {
            $line_items = $order->get_items();
            $containers = self::index_containers($line_items);
            $default_weight = self::default_weight();

            $rows = array();
            $items_weight = 0.0;
            $uses_default = false;

            foreach ($line_items as $item_id => $item) {
                if (!is_object($item) || !method_exists($item, 'get_product')) {
                    continue;
                }

                $row = self::build_row($item_id, $item, $order, $containers, $default_weight);
                $items_weight += $row['weight_total'];
                if ($row['uses_default']) {
                    $uses_default = true;
                }
                $rows[] = $row;
            }

            $items_weight = round($items_weight, 3);

            $package = array(
                'items' => $rows,
                'items_weight' => $items_weight,
                'total_weight' => max($items_weight, self::MIN_WEIGHT),
                'min_weight' => self::MIN_WEIGHT,
                'default_weight' => $default_weight,
                'uses_default' => $uses_default,
            );

            /**
             * The shipment package of an order (Generate Resi weight and items).
             *
             * @param array    $package
             * @param WC_Order $order
             */
            return apply_filters('aw_shipping_fulfillment_package', $package, $order);
        }

        /**
         * One order line item as Generate Resi sees it.
         *
         * @param int                   $item_id
         * @param WC_Order_Item_Product $item
         * @param WC_Order              $order
         * @param array                 $containers See index_containers().
         * @param float                 $default_weight
         * @return array
         */
        private static function build_row($item_id, $item, $order, $containers, $default_weight)
        {
            $product = $item->get_product();
            $qty = (int) $item->get_quantity();
            $line_total = (float) $item->get_total();
            $unit_price = $qty > 0 ? $line_total / $qty : 0;

            $status = self::shipping_status($item, $product, $order, $containers);

            /**
             * How Generate Resi treats an order item: 'ships' (own weight), 'packed'
             * (inside its bundle container), 'virtual' or 'container' (bundle whose
             * contents ship instead). Anything but 'ships' weighs 0.
             *
             * @param string                $status
             * @param WC_Order_Item_Product $item
             * @param WC_Product|false|null $product
             * @param WC_Order              $order
             */
            $status = apply_filters('aw_shipping_fulfillment_item_shipping', $status, $item, $product, $order);

            $ships = ($status === self::SHIPS);
            $unit_weight = 0.0;
            $uses_default = false;

            if ($ships) {
                $unit_weight = self::to_kg(self::raw_weight($item, $product));
                if ($unit_weight <= 0) {
                    $unit_weight = $default_weight;
                    $uses_default = true;
                }
            }

            if ($product) {
                $sku = $product->get_sku() ? $product->get_sku() : 'ITEM-' . $product->get_id();
                $product_name = $product->get_name();
            } else {
                $sku = 'ITEM-' . $item->get_id();
                $product_name = $item->get_name();
            }

            // Packed and virtual items take no room of their own
            $length = $width = $height = 0.0;
            if ($ships) {
                $length = ($product && $product->get_length()) ? floatval($product->get_length()) : 10.0;
                $width = ($product && $product->get_width()) ? floatval($product->get_width()) : 10.0;
                $height = ($product && $product->get_height()) ? floatval($product->get_height()) : 5.0;
            }

            return array(
                'item_id' => $item_id,
                'product' => $product,
                'sku' => (string) $sku,
                'name' => (string) $item->get_name(),
                'product_name' => (string) $product_name,
                'quantity' => $qty,
                'line_total' => $line_total,
                'unit_price' => $unit_price,
                'status' => $status,
                'ships' => $ships,
                'unit_weight' => $unit_weight,
                'weight_total' => $unit_weight * $qty,
                'uses_default' => $uses_default,
                'length' => $length,
                'width' => $width,
                'height' => $height,
                'note' => self::note($status, $uses_default, (bool) $product, $default_weight),
            );
        }

        /**
         * Whether an order item ships, is packed in a bundle, or is virtual.
         *
         * @param WC_Order_Item_Product $item
         * @param WC_Product|false|null $product
         * @param WC_Order              $order
         * @param array                 $containers
         * @return string One of the status constants.
         */
        private static function shipping_status($item, $product, $order, $containers)
        {
            $child = self::child_link($item);

            if ($child) {
                if ($child['needs_shipping'] === 'no') {
                    return self::PACKED;
                }
                if ($child['needs_shipping'] !== 'yes') {
                    $container = self::find_container($child, $item, $order, $containers);
                    if ($container && self::container_packs_child($container, $child, $item)) {
                        return self::PACKED;
                    }
                }
                // Shipped individually: weighed like any other product below
            } elseif (self::container_ships_contents($item, $product)) {
                return self::CONTAINER;
            }

            // Deleted product: nothing tells us it was virtual, count it like checkout
            // counted a product without weight
            if (!$product) {
                return self::SHIPS;
            }

            if ($product->needs_shipping()) {
                return self::SHIPS;
            }

            // An unassembled bundle (virtual container) ships its contents instead
            return (!$child && self::is_container($item)) ? self::CONTAINER : self::VIRTUAL;
        }

        /**
         * Whether an order item is a bundle container of one of the covered plugins.
         *
         * @param WC_Order_Item_Product $item
         * @return bool
         */
        private static function is_container($item)
        {
            foreach (array('_bundled_items', '_composite_children', '_mnm_config', '_woosb_ids') as $key) {
                $value = $item->get_meta($key, true);
                if (!empty($value)) {
                    return true;
                }
            }

            return false;
        }

        /**
         * Bundle-child linkage of an order item.
         *
         * @param WC_Order_Item_Product $item
         * @return array|null type (pb|cp|mnm|woosb), key (container cart key or product id), needs_shipping (yes|no|'')
         */
        private static function child_link($item)
        {
            // WooCommerce Product Bundles
            $bundled_by = (string) $item->get_meta('_bundled_by', true);
            if ($bundled_by !== '') {
                return array(
                    'type' => 'pb',
                    'key' => $bundled_by,
                    'needs_shipping' => self::yes_no($item->get_meta('_bundled_item_needs_shipping', true)),
                );
            }

            // Composite Products
            $composite_parent = (string) $item->get_meta('_composite_parent', true);
            if ($composite_parent !== '') {
                return array(
                    'type' => 'cp',
                    'key' => $composite_parent,
                    'needs_shipping' => self::yes_no($item->get_meta('_component_needs_shipping', true)),
                );
            }

            // Mix and Match Products
            $mnm_container = (string) $item->get_meta('_mnm_container', true);
            if ($mnm_container !== '') {
                return array(
                    'type' => 'mnm',
                    'key' => $mnm_container,
                    'needs_shipping' => '',
                );
            }

            // WPC Product Bundles: "Shipping fee: whole bundle" takes the children out
            // of the shipping package (WPC_Bundle::cart_shipping_packages)
            $woosb_parent = absint($item->get_meta('_woosb_parent_id', true));
            if ($woosb_parent > 0) {
                $parent = function_exists('wc_get_product') ? wc_get_product($woosb_parent) : null;
                $fee = $parent ? (string) $parent->get_meta('woosb_shipping_fee', true) : '';

                return array(
                    'type' => 'woosb',
                    'key' => (string) $woosb_parent,
                    'needs_shipping' => $fee === 'whole' ? 'no' : 'yes',
                );
            }

            return null;
        }

        /**
         * A bundle container whose own line does not ship (its contents do).
         *
         * Product Bundles / Composite "unassembled" containers are virtual products
         * and need no check here.
         *
         * @param WC_Order_Item_Product $item
         * @param WC_Product|false|null $product
         * @return bool
         */
        private static function container_ships_contents($item, $product)
        {
            if (!$product) {
                return false;
            }

            // WPC Product Bundles, "Shipping fee: each bundled product"
            $woosb_ids = $item->get_meta('_woosb_ids', true);
            if (!empty($woosb_ids) && (string) $product->get_meta('woosb_shipping_fee', true) === 'each') {
                return true;
            }

            // Mix and Match with Per-Item Shipping
            $mnm_config = $item->get_meta('_mnm_config', true);
            if (!empty($mnm_config) && method_exists($product, 'is_shipped_per_product')) {
                return (bool) $product->is_shipped_per_product();
            }

            return false;
        }

        /**
         * Whether a container packs a child that carries no "needs shipping" flag.
         *
         * @param WC_Order_Item_Product $container
         * @param array                 $child See child_link().
         * @param WC_Order_Item_Product $item  The child.
         * @return bool
         */
        private static function container_packs_child($container, $child, $item)
        {
            $product = $container->get_product();
            if (!$product) {
                return false;
            }

            if ($child['type'] === 'mnm' && method_exists($product, 'is_shipped_per_product')) {
                return !$product->is_shipped_per_product();
            }

            if ($child['type'] === 'pb' && method_exists($product, 'get_bundled_item')) {
                $bundled_item = $product->get_bundled_item(absint($item->get_meta('_bundled_item_id', true)));
                if ($bundled_item && method_exists($bundled_item, 'is_shipped_individually')) {
                    return !$bundled_item->is_shipped_individually();
                }
            }

            // Generic: a container that ships itself carries its contents
            return $product->needs_shipping();
        }

        /**
         * Container order item of a bundle child.
         *
         * @param array                 $child
         * @param WC_Order_Item_Product $item
         * @param WC_Order              $order
         * @param array                 $containers
         * @return WC_Order_Item_Product|null
         */
        private static function find_container($child, $item, $order, $containers)
        {
            if ($child['type'] === 'pb' && function_exists('wc_pb_get_bundled_order_item_container')) {
                $container = wc_pb_get_bundled_order_item_container($item, $order);
                if ($container && is_object($container) && method_exists($container, 'get_product')) {
                    return $container;
                }
            }

            $index = $child['type'] . ':' . $child['key'];

            return isset($containers[$index]) ? $containers[$index] : null;
        }

        /**
         * Order items by the cart key their bundle plugin stored, so a child can
         * find its container. WPC links by the bundle's product id.
         *
         * @param array $line_items
         * @return array "type:key" => WC_Order_Item_Product
         */
        private static function index_containers($line_items)
        {
            $index = array();

            foreach ($line_items as $item) {
                if (!is_object($item) || !method_exists($item, 'get_meta')) {
                    continue;
                }

                $keys = array(
                    'pb' => (string) $item->get_meta('_bundle_cart_key', true),
                    'cp' => (string) $item->get_meta('_composite_cart_key', true),
                    'mnm' => (string) $item->get_meta('_mnm_cart_key', true),
                );
                foreach ($keys as $type => $key) {
                    if ($key !== '') {
                        $index[$type . ':' . $key] = $item;
                    }
                }

                if (!empty($item->get_meta('_woosb_ids', true)) && method_exists($item, 'get_product_id')) {
                    $index['woosb:' . $item->get_product_id()] = $item;
                }
            }

            return $index;
        }

        /**
         * Per-unit weight in the store unit: the order-time container weight when
         * the bundle plugin stored one, otherwise the product's own.
         *
         * @param WC_Order_Item_Product $item
         * @param WC_Product|false|null $product
         * @return mixed
         */
        private static function raw_weight($item, $product)
        {
            foreach (array('_bundle_weight', '_composite_weight') as $key) {
                $value = $item->get_meta($key, true);
                if (is_numeric($value) && (float) $value > 0) {
                    return $value;
                }
            }

            return $product ? $product->get_weight() : '';
        }

        /**
         * Berat Default (kg) of the Pengaturan tab, the weight checkout gives a
         * product without one (aw_shipping_calculate_weight()).
         *
         * @return float
         */
        public static function default_weight()
        {
            $settings = function_exists('aw_shipping_options') ? aw_shipping_options() : array();
            $default = isset($settings['default_weight']) ? $settings['default_weight'] : 1;
            $default = is_numeric($default) ? (float) $default : 0.0;

            return $default > 0 ? $default : 0.0;
        }

        /**
         * Weight in the store unit to kg.
         *
         * @param mixed $weight
         * @return float
         */
        public static function to_kg($weight)
        {
            if (!is_numeric($weight) || (float) $weight <= 0) {
                return 0.0;
            }

            $weight = (float) $weight;

            switch (get_option('woocommerce_weight_unit', 'kg')) {
                case 'g':
                    return $weight / 1000;
                case 'lbs':
                    return $weight * 0.453592;
                case 'oz':
                    return $weight * 0.0283495;
                case 'kg':
                default:
                    return $weight;
            }
        }

        /**
         * Merchant-facing note for the Generate Resi item table.
         *
         * @param string $status
         * @param bool   $uses_default
         * @param bool   $has_product
         * @param float  $default_weight
         * @return string
         */
        private static function note($status, $uses_default, $has_product, $default_weight)
        {
            switch ($status) {
                case self::PACKED:
                    return __('Isi paket bundel, beratnya sudah termasuk di produk bundel', 'agenwebsite-shipping');
                case self::VIRTUAL:
                    return __('Produk virtual, tidak dikirim', 'agenwebsite-shipping');
                case self::CONTAINER:
                    return __('Paket bundel, berat dihitung dari isinya', 'agenwebsite-shipping');
            }

            if ($uses_default) {
                $weight = self::format_kg($default_weight);

                return $has_product
                    /* translators: %s: default weight in kg */
                    ? sprintf(__('Berat produk kosong, memakai Berat Default %s kg', 'agenwebsite-shipping'), $weight)
                    /* translators: %s: default weight in kg */
                    : sprintf(__('Produk sudah dihapus, memakai Berat Default %s kg', 'agenwebsite-shipping'), $weight);
            }

            return '';
        }

        /**
         * 1.5 -> "1,5", 2 -> "2"
         *
         * @param float $kg
         * @return string
         */
        public static function format_kg($kg)
        {
            $text = rtrim(rtrim(number_format((float) $kg, 2, ',', ''), '0'), ',');

            return $text === '' ? '0' : $text;
        }

        /**
         * @param mixed $value
         * @return string 'yes', 'no' or '' when unknown
         */
        private static function yes_no($value)
        {
            if ($value === true || $value === 'yes' || $value === '1' || $value === 1) {
                return 'yes';
            }
            if ($value === false || $value === 'no' || $value === '0' || $value === 0) {
                return 'no';
            }

            return '';
        }
    }

endif;
