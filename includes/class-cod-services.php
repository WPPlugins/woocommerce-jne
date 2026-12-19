<?php

/**
 * "Layanan yang boleh COD": which courier services the buyer may pick when they
 * pay with a COD gateway.
 *
 * - Setting: the "Layanan yang Boleh COD" table in Pengaturan COD (tab=cod_fee),
 *   stored as aw_shipping_settings[cod_fee][allowed_services][<service_id>] = '1' / '0'
 *   (with backward-compatible fallback to legacy services[i][cod]). A service
 *   without a saved choice uses default_allowed().
 * - Default: strict whitelist from live Everpro production probes of 2026-11-16
 *   (Everpro leaves the services that can't do COD out of a COD quote). Rate
 *   codes are mapped to checkout service ids through
 *   AWShipping_Rate_Matcher::get_service_code_map(). Only services confirmed in
 *   baseline()['allow'] (and merchant custom_* tariffs) are allowed by default;
 *   all TIKI, Pos Indonesia, Paxel, Sentral Cargo, instant couriers and
 *   unconfirmed express/cargo services default to not COD.
 * - Checkout: when the buyer's payment method is COD (aw_shipping_checkout_is_cod())
 *   every package carries aw_shipping_is_cod, so WooCommerce's package hash
 *   changes with the payment method, and AWShipping_Main::calculate_shipping()
 *   leaves out the services that are not allowed and quotes the rest with is_cod.
 *   Nothing is filtered for any other payment method. api-core is not involved.
 *
 * @package AgenWebsite Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_COD_Services')):

    class AWShipping_COD_Services
    {
        /** Store API cart-update namespace (Checkout Blocks payment-method sync). */
        const BLOCKS_NAMESPACE = 'agenwebsite-shipping-cod';

        /** Did the COD state flip in this request? See keep_chosen_rate(). */
        private static $cod_state_changed = false;

        public static function init()
        {
            // Late enough to see other plugins' packages, before the no-cache token (9999).
            add_filter('woocommerce_cart_shipping_packages', array(__CLASS__, 'flag_packages'), 50);
            add_filter('woocommerce_shipping_chosen_method', array(__CLASS__, 'keep_chosen_rate'), 20, 3);

            // Safety net: a COD order must not leave with a service that can't do COD.
            add_action('woocommerce_after_checkout_validation', array(__CLASS__, 'validate_classic_checkout'), 20, 2);
            add_action('woocommerce_store_api_checkout_update_order_from_request', array(__CLASS__, 'validate_store_api_order'), 20, 2);

            if (did_action('woocommerce_blocks_loaded')) {
                self::register_blocks_update_callback();
            } else {
                add_action('woocommerce_blocks_loaded', array(__CLASS__, 'register_blocks_update_callback'));
            }
        }

        /**
         * Everpro COD baseline (probed 2026-11-16, vault note
         * knowledge/agenwebsite/research/2026-11-16-everpro-cod-services.md).
         *
         * @return array{allow: string[], deny: string[]} Everpro rate codes.
         */
        public static function baseline()
        {
            return apply_filters('aw_shipping_cod_baseline', array(
                'allow' => array(
                    'REGAJA',            // AnterAja Regular
                    'iDSTD', 'iDtruck',  // ID Express Standard, Cargo
                    'EZ',                // J&T Express Regular
                    'REG23', 'JTR23',    // JNE Regular, Trucking
                    'REGPACK',           // Lion Parcel REGPACK
                    'UDRREG', 'UDRONS',  // SAP Logistic Regular, ODS
                    'REG',               // SiCepat Regular
                    'SPXSTD', 'SPXEco',  // SPX Express Standard, Hemat
                    'FT',                // J&T Cargo Fast Track (route-dependent)
                ),
                'deny' => array(
                    'YES23', 'CTCYES23',     // JNE YES
                    'BOSSPACK', 'JAGOPACK',  // Lion Parcel
                    '905302',                // Pos Indonesia Kiriman Paket Pos Reguler
                    'PAXELSDAPI',            // Paxel via Everpro (all Paxel is denied below)
                ),
            ));
        }

        /**
         * Courier slug of a checkout service id when the rate carries none.
         *
         * @param string $service_id
         * @return string
         */
        private static function courier_of($service_id)
        {
            $parts = explode('_', (string) $service_id, 2);

            return isset($parts[1]) ? $parts[0] : '';
        }

        /**
         * Default for a service the merchant never set.
         *
         * @param string $service_id Checkout service id, e.g. 'jne_reg'.
         * @param string $courier    Courier slug, e.g. 'jne'.
         * @return bool
         */
        public static function default_allowed($service_id, $courier = '')
        {
            $service_id = strtolower(trim((string) $service_id));
            $courier = strtolower(trim((string) $courier));
            if ($courier === '') {
                $courier = self::courier_of($service_id);
            }

            $allowed = false;

            if (strpos($service_id, 'custom_') === 0) {
                // Merchant-defined custom tariffs (not brokered by Everpro) stay allowed on COD.
                $allowed = true;
            } elseif ($courier === 'paxel' || strpos($service_id, 'paxel') === 0) {
                // No Paxel service does COD (Paxel Official has no COD; Everpro drops PAXELSDAPI).
                $allowed = false;
            } elseif ($courier === 'sentral' || strpos($service_id, 'sentral') === 0) {
                // Sentral Cargo Darat-Elektronik / Darat-Non Elektronik.
                $allowed = false;
            } elseif (class_exists('AWShipping_Rate_Matcher') && AWShipping_Rate_Matcher::is_instant_service($service_id, $courier)) {
                // GoSend / Grab / Lalamove.
                $allowed = false;
            } elseif (class_exists('AWShipping_Rate_Matcher')) {
                $map = AWShipping_Rate_Matcher::get_service_code_map();
                if (!empty($map[$service_id])) {
                    $baseline = self::baseline();
                    $allow = array_map(array('AWShipping_Rate_Matcher', 'normalize_token'), (array) $baseline['allow']);
                    foreach ((array) $map[$service_id] as $code) {
                        if (in_array(AWShipping_Rate_Matcher::normalize_token($code), $allow, true)) {
                            $allowed = true;
                            break;
                        }
                    }
                }
            }

            /**
             * @param bool   $allowed
             * @param string $service_id
             * @param string $courier
             */
            return (bool) apply_filters('aw_shipping_cod_service_default', $allowed, $service_id, $courier);
        }

        /**
         * Where a service's default comes from, for the settings screen and reports.
         *
         * @param string $service_id
         * @return string 'allow' (Everpro COD), 'deny' (Everpro non-COD or rule), 'outside' (not probed)
         */
        public static function baseline_source($service_id)
        {
            $service_id = strtolower(trim((string) $service_id));
            $courier = self::courier_of($service_id);

            if ($courier === 'paxel' || strpos($service_id, 'paxel') === 0
                || $courier === 'sentral' || strpos($service_id, 'sentral') === 0
                || (class_exists('AWShipping_Rate_Matcher') && AWShipping_Rate_Matcher::is_instant_service($service_id, $courier))) {
                return 'deny';
            }

            $map = class_exists('AWShipping_Rate_Matcher') ? AWShipping_Rate_Matcher::get_service_code_map() : array();
            if (!empty($map[$service_id])) {
                $baseline = self::baseline();
                $allow = array_map(array('AWShipping_Rate_Matcher', 'normalize_token'), (array) $baseline['allow']);
                $deny = array_map(array('AWShipping_Rate_Matcher', 'normalize_token'), (array) $baseline['deny']);
                foreach ((array) $map[$service_id] as $code) {
                    $norm = AWShipping_Rate_Matcher::normalize_token($code);
                    if (in_array($norm, $allow, true)) {
                        return 'allow';
                    }
                    if (in_array($norm, $deny, true)) {
                        return 'deny';
                    }
                }
            }

            return 'outside';
        }

        /**
         * Merchant's saved choices: service id => bool, only for rows saved with the column.
         *
         * @param array|null $options
         * @return array<string, bool>
         */
        public static function saved_choices($options = null)
        {
            if ($options === null) {
                $options = aw_shipping_options();
            }

            // Domestic services only: instant couriers keep their default (no COD), and
            // with Biaya COD active the COD gateway is already hidden for them
            // (AWShipping_WooFrontend::filter_cod_gateway_by_courier()).
            $choices = array();

            // Legacy storage (services[i][cod]) for backward compatibility.
            $rows = (isset($options['services']) && is_array($options['services'])) ? $options['services'] : array();
            foreach ($rows as $row) {
                if (!is_array($row) || empty($row['courier_id']) || !array_key_exists('cod', $row)) {
                    continue;
                }
                $choices[strtolower(trim((string) $row['courier_id']))] = ((string) $row['cod'] === '1');
            }

            // Current storage: Pengaturan COD (cod_fee[allowed_services][service_id]).
            $allowed = (isset($options['cod_fee']['allowed_services']) && is_array($options['cod_fee']['allowed_services']))
                ? $options['cod_fee']['allowed_services']
                : array();
            foreach ($allowed as $service_id => $val) {
                $id = strtolower(trim((string) $service_id));
                if ($id === '') {
                    continue;
                }
                $choices[$id] = ((string) $val === '1');
            }

            return $choices;
        }

        /**
         * May the buyer pick this service when paying COD?
         *
         * @param string     $service_id
         * @param string     $courier
         * @param array|null $options
         * @return bool
         */
        public static function is_allowed($service_id, $courier = '', $options = null)
        {
            $service_id = strtolower(trim((string) $service_id));
            if ($service_id === '') {
                return true;
            }

            $choices = self::saved_choices($options);
            $allowed = array_key_exists($service_id, $choices)
                ? $choices[$service_id]
                : self::default_allowed($service_id, $courier);

            /**
             * @param bool   $allowed
             * @param string $service_id
             * @param string $courier
             */
            return (bool) apply_filters('aw_shipping_cod_service_allowed', $allowed, $service_id, $courier);
        }

        /**
         * Put the COD state into every shipping package. It survives into WooCommerce's
         * package hash, so switching payment method recalculates the rates even with
         * the rate cache on (aw_shipping_force_disable_wc_cache = false).
         *
         * @param array $packages
         * @return array
         */
        public static function flag_packages($packages)
        {
            if (!is_array($packages)) {
                return $packages;
            }

            $is_cod = aw_shipping_checkout_is_cod();

            if (function_exists('WC') && WC()->session) {
                $previous = WC()->session->get('aw_shipping_cod_state');
                $current = $is_cod ? 'yes' : 'no';
                if ($previous !== null && $previous !== $current) {
                    self::$cod_state_changed = true;
                }
                if ($previous !== $current) {
                    WC()->session->set('aw_shipping_cod_state', $current);
                }
            }

            foreach ($packages as $key => $package) {
                if (is_array($package)) {
                    $packages[$key]['aw_shipping_is_cod'] = $is_cod;
                }
            }

            return $packages;
        }

        /**
         * WooCommerce re-picks the default (first) rate whenever the set of rates changes.
         * When that change only comes from the buyer switching to or from COD, keep the
         * rate they picked if it is still on offer. A rate that was filtered out still
         * falls back to the default, as WooCommerce does.
         *
         * @param string $default
         * @param array  $rates
         * @param string $chosen_method
         * @return string
         */
        public static function keep_chosen_rate($default, $rates, $chosen_method)
        {
            if (self::$cod_state_changed && is_string($chosen_method) && $chosen_method !== '' && is_array($rates) && isset($rates[$chosen_method])) {
                return $chosen_method;
            }

            return $default;
        }

        /**
         * Service id of an agenwebsite_shipping rate id.
         *
         * @param string $rate_id e.g. agenwebsite_shipping_jne_reg
         * @return string
         */
        private static function service_id_from_rate_id($rate_id)
        {
            $rate_id = (string) $rate_id;
            $prefix = 'agenwebsite_shipping_';

            return strpos($rate_id, $prefix) === 0 ? substr($rate_id, strlen($prefix)) : '';
        }

        /**
         * Buyer-facing refusal.
         *
         * @param string $label
         * @return string
         */
        private static function refusal_message($label)
        {
            $label = trim(wp_strip_all_tags((string) $label));

            return $label !== ''
                ? sprintf('Layanan pengiriman %s tidak bisa COD. Silakan pilih layanan pengiriman lain atau metode pembayaran lain.', $label)
                : 'Layanan pengiriman yang dipilih tidak bisa COD. Silakan pilih layanan pengiriman lain atau metode pembayaran lain.';
        }

        /**
         * Classic checkout: refuse a COD order whose posted shipping rate can't do COD
         * (a stale form that missed the update_checkout refresh).
         *
         * @param array    $data
         * @param WP_Error $errors
         */
        public static function validate_classic_checkout($data, $errors)
        {
            if (!is_array($data) || !$errors instanceof WP_Error || empty($data['payment_method']) || !aw_shipping_is_cod_gateway($data['payment_method'])) {
                return;
            }

            $methods = isset($data['shipping_method']) ? (array) $data['shipping_method'] : array();
            foreach ($methods as $rate_id) {
                $service_id = self::service_id_from_rate_id(is_scalar($rate_id) ? $rate_id : '');
                if ($service_id === '' || self::is_allowed($service_id)) {
                    continue;
                }
                $errors->add('aw_shipping_cod_service', self::refusal_message(self::rate_label($rate_id)));
                return;
            }
        }

        /**
         * Label of a rate in the current cart's packages, for the refusal message.
         *
         * @param string $rate_id
         * @return string
         */
        private static function rate_label($rate_id)
        {
            if (!function_exists('WC') || !WC()->shipping()) {
                return '';
            }
            foreach ((array) WC()->shipping()->get_packages() as $package) {
                if (!empty($package['rates'][$rate_id]) && is_object($package['rates'][$rate_id])) {
                    return $package['rates'][$rate_id]->get_label();
                }
            }

            return '';
        }

        /**
         * Checkout Blocks (Store API) place order: same safety net, on the order's
         * shipping items.
         *
         * @param WC_Order        $order
         * @param WP_REST_Request $request
         * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException
         */
        public static function validate_store_api_order($order, $request)
        {
            if (!$order instanceof WC_Order) {
                return;
            }
            // Place order only; the PUT form-interaction updates must not error.
            if (is_object($request) && method_exists($request, 'get_method') && strtoupper((string) $request->get_method()) !== 'POST') {
                return;
            }

            $gateway_id = '';
            if (is_object($request) && method_exists($request, 'get_param')) {
                $gateway_id = (string) $request->get_param('payment_method');
            }
            if ($gateway_id === '') {
                $gateway_id = (string) $order->get_payment_method();
            }
            if (!aw_shipping_is_cod_gateway($gateway_id)) {
                return;
            }

            foreach ($order->get_items('shipping') as $item) {
                if ($item->get_method_id() !== 'agenwebsite_shipping') {
                    continue;
                }
                $service_id = (string) $item->get_meta('service_id', true);
                $courier = (string) $item->get_meta('courier', true);
                if ($service_id === '' || self::is_allowed($service_id, $courier)) {
                    continue;
                }

                $message = self::refusal_message($item->get_name());
                if (class_exists('\Automattic\WooCommerce\StoreApi\Exceptions\RouteException')) {
                    throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException('aw_shipping_cod_service', $message, 400);
                }
                throw new Exception($message);
            }
        }

        /**
         * Checkout Blocks: the block keeps the chosen payment method client-side, so
         * agenwebsite-shipping.js reports each change through
         * wc.blocksCheckout.extensionCartUpdate(). The Store API then recalculates the
         * cart (shipping included) and returns the new rates.
         */
        public static function register_blocks_update_callback()
        {
            if (!function_exists('woocommerce_store_api_register_update_callback')) {
                return;
            }

            woocommerce_store_api_register_update_callback(array(
                'namespace' => self::BLOCKS_NAMESPACE,
                'callback' => array(__CLASS__, 'blocks_update_payment_method'),
            ));
        }

        /**
         * @param array $data {payment_method: string}
         */
        public static function blocks_update_payment_method($data)
        {
            if (!function_exists('WC') || !WC()->session) {
                return;
            }

            $gateway_id = isset($data['payment_method']) && is_scalar($data['payment_method'])
                ? wc_clean(wp_unslash((string) $data['payment_method']))
                : '';

            // Only a registered gateway id is stored (availability is WooCommerce's call).
            if ($gateway_id !== '' && WC()->payment_gateways()) {
                $registered = WC()->payment_gateways()->payment_gateways();
                if (!isset($registered[$gateway_id])) {
                    return;
                }
            }

            WC()->session->set('chosen_payment_method', $gateway_id);
        }
    }

    AWShipping_COD_Services::init();

endif;
