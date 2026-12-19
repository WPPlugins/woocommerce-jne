<?php

/**
 * Matches a fulfillment rate against the shipping service the customer picked at checkout.
 *
 * Ported from agenwebsite-everpro-integration (AWEverproIntegration_Ajax: the
 * service map, courier aliases and match score) - there is no shared PHP package
 * between AgenWebsite plugins, so the logic is duplicated on purpose. Differences:
 * the service map allows several rate codes per checkout service (JNE answers
 * in-city shipments with CTC23 instead of REG23), and it is filterable.
 *
 * Stamped on every rates response by AWShipping_Fulfillment_Ajax::ajax_get_rates():
 * the Generate Resi modal pre-selects on it, and Pengiriman Massal
 * (AWShipping_Fulfillment_Bulk) uses it to decide which rate
 * each order gets and whether the merchant has to confirm it.
 *
 * @package AgenWebsite Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Rate_Matcher')):

    class AWShipping_Rate_Matcher
    {
        /**
         * Shipping service the customer picked at checkout.
         *
         * calculate_shipping() writes the whole rate line into the shipping item's meta,
         * so `courier`, `service_id`, `price`, `discounted_price` and `original_price`
         * sit side by side. The line total is what the customer finally paid, after any
         * merchant subsidy (Gratis Ongkir).
         *
         * @param WC_Order $order
         * @return array{courier: string, service_id: string, label: string, paid_price: float, reference_price: float, has_subsidy: bool}
         */
        public static function get_customer_selection($order)
        {
            $selection = array(
                'courier' => '',
                'service_id' => '',
                'label' => '',
                'paid_price' => 0.0,
                'reference_price' => 0.0,
                'has_subsidy' => false,
            );

            $shipping_items = $order->get_items('shipping');
            if (empty($shipping_items)) {
                return $selection;
            }

            $shipping_item = reset($shipping_items);
            $selection['label'] = $shipping_item->get_method_title();
            $selection['paid_price'] = (float) $shipping_item->get_total();

            $meta = array();
            foreach ($shipping_item->get_meta_data() as $meta_row) {
                $meta[$meta_row->key] = $meta_row->value;
            }

            if (isset($meta['service_id']) && is_scalar($meta['service_id'])) {
                $selection['service_id'] = strtolower(trim((string) $meta['service_id']));
            }
            foreach (array('courier', '_aw_courier', 'aw_courier') as $key) {
                if (isset($meta[$key]) && is_scalar($meta[$key]) && trim((string) $meta[$key]) !== '') {
                    $selection['courier'] = strtolower(trim((string) $meta[$key]));
                    break;
                }
            }

            // Orders placed before the courier meta existed, or from another shipping plugin.
            if ($selection['courier'] === '' && strpos($selection['service_id'], '_') !== false) {
                $parts = explode('_', $selection['service_id'], 2);
                $selection['courier'] = $parts[0];
            }

            if (!empty($meta['label']) && is_scalar($meta['label'])) {
                $selection['label'] = (string) $meta['label'];
            }

            // The rate the customer was quoted, before the merchant's own subsidy: the
            // AgenWebsite discount is part of both the checkout and the fulfillment
            // price, the subsidy is a choice the merchant already made.
            $reference = 0.0;
            foreach (array('discounted_price', 'original_price', 'price') as $key) {
                if (isset($meta[$key]) && is_numeric($meta[$key]) && (float) $meta[$key] > 0) {
                    $reference = (float) $meta[$key];
                    break;
                }
            }
            $selection['reference_price'] = $reference > 0 ? $reference : $selection['paid_price'];
            $selection['has_subsidy'] = (!empty($meta['discount_amount']) && (float) $meta['discount_amount'] > 0)
                || !empty($meta['subsidy_is_free']);

            return $selection;
        }

        /**
         * Normalise a courier or service string for comparison.
         * "J&T Express" => "jtexpress", "SiCepat Ekspres" => "sicepatekspres", "REG23" => "reg23"
         *
         * @param string $value
         * @return string
         */
        public static function normalize_token($value)
        {
            $value = strtolower((string) $value);
            $value = str_replace('&', '', $value);
            return preg_replace('/[^a-z0-9]/', '', $value);
        }

        /**
         * Courier slug => substrings to look for inside a normalised logistic_name.
         *
         * The rate payload carries no courier code, only the display name
         * logistic_name, so courier identification has to be fuzzy.
         *
         * @return array<string, string[]>
         */
        public static function get_courier_aliases()
        {
            return array(
                'jne'       => array('jne'),
                'everpro'   => array('jne'), // legacy everpro_* ids are JNE services
                'pos'       => array('posindonesia', 'poslogistik', 'pos'),
                'tiki'      => array('tiki'),
                'sicepat'   => array('sicepat'),
                'jnt'       => array('jntexpress', 'jtexpress', 'jnt', 'jt'),
                'jnt_cargo' => array('jntcargo', 'jtcargo'),
                'anteraja'  => array('anteraja'),
                'paxel'     => array('paxel'),
                'spx'       => array('spxexpress', 'shopeeexpress', 'spx'),
                'lion'      => array('lionparcel', 'lion'),
                'id'        => array('idexpress', 'idexpres', 'idx'), // never probe a bare "id"
                'sap'       => array('sapexpress', 'sap'),
                'gosend'    => array('gosend', 'gojek'),
                'grab'      => array('grab', 'grabexpress'),
                'lalamove'  => array('lalamove'),
                'ninja'     => array('ninja'),
                'wahana'    => array('wahana'),
                'rpx'       => array('rpx'),
                'indah'     => array('indahcargo', 'indah'),
                'sentral'   => array('sentralcargo', 'sentral'),
            );
        }

        /**
         * Checkout service_id => fulfillment rate codes (first = canonical).
         *
         * Codes checked against live agenwebsite-integrator shipments. JNE returns the
         * in-city variants (CTC23 / CTCYES23) for same-city routes, which is why a
         * service maps to a list.
         *
         * @return array<string, string[]>
         */
        public static function get_service_code_map()
        {
            $map = array(
                // JNE
                'jne_oke' => array('OKE23'),
                'jne_reg' => array('REG23', 'CTC23'),
                'jne_yes' => array('YES23', 'CTCYES23'),
                'jne_sps' => array('SPS23'),
                'jne_jtr' => array('JTR23'),
                'everpro_oke' => array('OKE23'),
                'everpro_reg' => array('REG23', 'CTC23'),
                'everpro_yes' => array('YES23', 'CTCYES23'),
                'everpro_jtr' => array('JTR23'),

                // POS Indonesia
                'pos_reguler' => array('905302'),
                'pos_nextday' => array('905303'),
                'pos_dangerous_goods' => array('905304'),
                'pos_kargo_barang' => array('905305'),
                'pos_valuable_goods' => array('905306'),

                // TIKI
                'tiki_sds' => array('SDS'),
                'tiki_ons' => array('ONS'),
                'tiki_reg' => array('TIKIREG'),
                'tiki_eco' => array('ECO'),
                'tiki_trc' => array('TRC'),

                // SiCepat
                'sicepat_bbm' => array('BBM'),
                'sicepat_gokil' => array('GOKIL'),
                'sicepat_reg' => array('REG'),
                'sicepat_siunt' => array('SIUNT'),

                // J&T Express / J&T Cargo
                'jnt_ez' => array('EZ'),
                'jnt_jnd' => array('JND'),
                'jnt_cargo_ft' => array('FT'),
                'jtc_ft' => array('FT'), // live services list id (courier "jtc")

                // AnterAja
                'anteraja_reg' => array('REGAJA'),
                'anteraja_nd' => array('ND'),
                'anteraja_sd' => array('SD'),
                'anteraja_eco' => array('ECO'),
                'anteraja_big' => array('BIG'),
                'anteraja_ice' => array('ICE'),
                'anteraja_dok' => array('DOK'),
                'anteraja_mic' => array('MIC'),

                // Paxel
                'paxel_sameday' => array('PAXEL_SD', 'PAXELSDAPI'),
                'paxel_nextday' => array('PAXEL_ND'),
                'paxel_regular' => array('PAXEL_REG'),
                'paxel_instant_gosend' => array('PAXEL_INSTANT'),
                'paxel_big' => array('PAXEL_BIG'),

                // GoSend / Grab (instant - Pengiriman Massal skips these)
                'gosend_instantgojek' => array('INSTANTGOJEK'),
                'gosend_instant2w' => array('INSTANTGOJEK'),
                'gosend_instantcarca' => array('INSTANTGOJEK'),
                'gosend_samedaygojek' => array('SAMEDAYGOJEK'),
                'gosend_sameday' => array('SAMEDAYGOJEK'),
                'grab_instant' => array('INSGRAB'),
                'grab_sameday' => array('SDSGRAB'),
                'grab_samedaybike' => array('SDSGRAB'),

                // SPX Express
                'spx_std' => array('SPXSTD'),
                'spx_standard' => array('SPXSTD'),
                'spx_spxstd' => array('SPXSTD'), // live services list id
                'spx_eco' => array('SPXEco'),
                'spx_spxeco' => array('SPXEco'), // live services list id

                // Lion Parcel
                'lion_jagopack' => array('JAGOPACK'),
                'lion_regpack' => array('REGPACK'),
                'lion_bosspack' => array('BOSSPACK'),

                // ID Express
                'id_standard' => array('iDSTD'),
                'id_cargo' => array('iDtruck'),

                // SAP Logistic
                'sap_regular' => array('UDRREG'),
                'sap_ods' => array('UDRONS'),
            );

            /**
             * Checkout service_id => fulfillment rate codes used to match
             * Pengiriman Massal rates to the customer's choice.
             *
             * @param array<string, string[]> $map
             */
            return apply_filters('aw_shipping_service_rate_code_map', $map);
        }

        /**
         * Does the customer's courier slug identify this rate's logistic_name?
         *
         * @param string $courier_token e.g. "jne", "sicepat", "jnt_cargo"
         * @param string $logistic_name e.g. "JNE", "J&T Express"
         * @return bool
         */
        public static function courier_matches_name($courier_token, $logistic_name)
        {
            $name = self::normalize_token($logistic_name);
            $token = strtolower(trim((string) $courier_token));

            if ($name === '' || $token === '') {
                return false;
            }

            $aliases = self::get_courier_aliases();
            if (isset($aliases[$token])) {
                $probes = $aliases[$token];
            } else {
                // Unknown slug: probe with itself, never with 1-2 characters
                $probe = self::normalize_token($token);
                $probes = (strlen($probe) >= 3) ? array($probe) : array();
            }

            foreach ($probes as $probe) {
                if ($probe !== '' && strpos($name, $probe) !== false) {
                    return true;
                }
            }

            return false;
        }

        /**
         * Is this logistic_name one we can identify at all?
         * Keeps an exact service-code hit from claiming a rate that demonstrably
         * belongs to a different courier (anteraja_eco vs TIKI's "ECO").
         *
         * @param string $logistic_name
         * @return bool
         */
        public static function is_known_courier_name($logistic_name)
        {
            $name = self::normalize_token($logistic_name);
            if ($name === '') {
                return false;
            }

            foreach (self::get_courier_aliases() as $probes) {
                foreach ($probes as $probe) {
                    if ($probe !== '' && strpos($name, $probe) !== false) {
                        return true;
                    }
                }
            }

            return false;
        }

        /**
         * Score a rate against the customer's checkout choice.
         *
         * 3 = courier and service both match         (JNE / REG23 vs jne_reg)
         * 2 = service matches, rate's courier unknown ( ??? / REG23 vs jne_reg)
         * 1 = courier matches only                   (JNE / YES23 vs jne_reg)
         * 0 = no match
         *
         * @param array  $rate
         * @param string $customer_courier
         * @param string $service_id
         * @return int
         */
        public static function score($rate, $customer_courier, $service_id)
        {
            $rate_code = self::normalize_token(isset($rate['rate_code']) ? $rate['rate_code'] : '');
            $service_id = strtolower(trim((string) $service_id));

            if ($rate_code === '' || ($customer_courier === '' && $service_id === '')) {
                return 0;
            }

            $logistic_name = isset($rate['logistic_name']) ? $rate['logistic_name'] : '';
            $courier_match = self::courier_matches_name($customer_courier, $logistic_name);

            // The map is authoritative: it knows jne_reg=REG23, sicepat_reg=REG. Matching
            // on the bare "reg" token instead would let sicepat_reg claim JNE's REG23.
            $map = self::get_service_code_map();
            $mapped = array();
            if (isset($map[$service_id])) {
                foreach ((array) $map[$service_id] as $code) {
                    $mapped[] = self::normalize_token($code);
                }
            }

            $service_token = '';
            if (strpos($service_id, '_') !== false) {
                $parts = explode('_', $service_id, 2);
                $service_token = self::normalize_token($parts[1]);
            }

            $service_match = (!empty($mapped) && in_array($rate_code, $mapped, true))
                || (empty($mapped) && $service_token !== '' && $service_token === $rate_code);

            // Unmapped service ids only: substring matching is safe inside the right
            // courier, never across couriers.
            if (!$service_match && $courier_match && empty($mapped) && strlen($service_token) >= 3) {
                $service_match = strpos($rate_code, $service_token) !== false
                    || strpos($service_token, $rate_code) !== false;
            }

            if ($courier_match && $service_match) {
                return 3;
            }
            if ($service_match && !self::is_known_courier_name($logistic_name)) {
                return 2;
            }
            if ($courier_match) {
                return 1;
            }

            return 0;
        }

        /**
         * Instant / same-day couriers (motorbike or car booked for a time window).
         * Pengiriman Massal leaves these to the single-order modal, like Shopee's
         * bulk pickup which excludes instant.
         *
         * @param string $service_id Checkout service_id
         * @param string $courier    Checkout courier slug
         * @return bool
         */
        public static function is_instant_service($service_id, $courier = '')
        {
            $service_id = strtolower((string) $service_id);
            $courier = strtolower((string) $courier);

            if (in_array($courier, array('gosend', 'grab', 'lalamove'), true)) {
                return true;
            }

            foreach (array('gosend_', 'grab_', 'lalamove', 'paxel_instant') as $prefix) {
                if (strpos($service_id, $prefix) === 0) {
                    return true;
                }
            }

            return false;
        }

        /**
         * Is this fulfillment rate an instant courier? Used to keep instant rates out
         * of the fallback choice for a regular order.
         *
         * @param array $rate
         * @return bool
         */
        public static function is_instant_rate($rate)
        {
            $code = strtoupper(isset($rate['rate_code']) ? (string) $rate['rate_code'] : '');
            if (in_array($code, array('INSTANTGOJEK', 'SAMEDAYGOJEK', 'INSGRAB', 'SDSGRAB', 'PAXEL_INSTANT'), true)) {
                return true;
            }

            $name = self::normalize_token(isset($rate['logistic_name']) ? $rate['logistic_name'] : '');
            foreach (array('gosend', 'gojek', 'grab', 'lalamove') as $probe) {
                if ($name !== '' && strpos($name, $probe) !== false) {
                    return true;
                }
            }

            return false;
        }
    }

endif;
