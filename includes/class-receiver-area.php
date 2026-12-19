<?php
/**
 * Kecamatan / kelurahan of a Generate Resi receiver whose city field does not
 * carry the combined "City, District, Subdistrict" format.
 *
 * Free-text address_2 is never taken as the kecamatan on its own: it only counts
 * when it names a kecamatan or kelurahan of the receiver's postcode. Otherwise
 * the area comes from the postcode itself (AgenWebsite master data, the same
 * table api-core resolves Everpro zipcodes from) when the postcode belongs to a
 * single kecamatan. When it spans several, or the postcode is unknown, the
 * kecamatan stays empty and the merchant picks it in the Generate Resi modal.
 *
 * amapolalabel.com #21403: the buyer typed "Perumahan" in address 2, the resi
 * went out with district "Perumahan" and Everpro answered "destination is not
 * found".
 *
 * @package AgenWebsite Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Receiver_Area')):

    class AWShipping_Receiver_Area
    {
        /** Public area search (no license needed); matches the zipcode field too. */
        const SEARCH_URL = 'https://api-public.agenwebsite.com/v1/shipping/search';

        /** Lookups already made in this request, keyed by postcode. */
        private static $memo = array();

        /**
         * Resolve the area of a receiver.
         *
         * @param string $city      City as stored on the order (no district part).
         * @param string $address_2 Free-text address line 2.
         * @param string $postcode
         * @return array {
         *     @type string $district       Kecamatan, '' when unknown.
         *     @type string $subdistrict    Kelurahan; the kecamatan when unknown, '' with no kecamatan.
         *     @type string $source         'address_2', 'postcode' or '' (unresolved).
         *     @type bool   $address_2_used address_2 named the area (so it is not street text).
         *     @type array  $candidates     Areas of the postcode: list of {district, subdistrict}.
         * }
         */
        public static function resolve($city, $address_2, $postcode)
        {
            return self::match(self::lookup_postcode($postcode), $city, $address_2);
        }

        /**
         * Pure matching step of resolve(), on the postcode's area rows.
         *
         * @param array  $rows      List of {province, city, district, subdistrict}.
         * @param string $city
         * @param string $address_2
         * @return array See resolve().
         */
        public static function match($rows, $city, $address_2)
        {
            $result = array(
                'district' => '',
                'subdistrict' => '',
                'source' => '',
                'address_2_used' => false,
                'candidates' => array(),
            );

            if (empty($rows) || !is_array($rows)) {
                return $result;
            }

            $rows = self::narrow_by_city($rows, $city);
            $result['candidates'] = self::candidates($rows);

            // address_2 counts only when one of its comma parts is a kecamatan or a
            // kelurahan of this postcode
            $parts = array();
            foreach (explode(',', (string) $address_2) as $part) {
                $normalized = self::normalize($part);
                if ($normalized !== '') {
                    $parts[] = $normalized;
                }
            }

            if (!empty($parts)) {
                $district = '';
                foreach ($parts as $part) {
                    foreach ($rows as $row) {
                        if (self::normalize($row['district']) === $part) {
                            $district = $row['district'];
                            break 2;
                        }
                    }
                }

                $subdistrict = '';
                foreach ($parts as $part) {
                    foreach ($rows as $row) {
                        if ($row['subdistrict'] === '' || self::normalize($row['subdistrict']) !== $part) {
                            continue;
                        }
                        if ($district !== '' && $row['district'] !== $district) {
                            continue;
                        }
                        $subdistrict = $row['subdistrict'];
                        if ($district === '') {
                            $district = $row['district'];
                        }
                        break 2;
                    }
                }

                if ($district !== '') {
                    $result['district'] = $district;
                    $result['subdistrict'] = $subdistrict !== '' ? $subdistrict : $district;
                    $result['source'] = 'address_2';
                    $result['address_2_used'] = true;

                    return $result;
                }
            }

            // One kecamatan for the postcode: that is the area
            $districts = array();
            foreach ($rows as $row) {
                $districts[$row['district']] = true;
            }

            if (count($districts) === 1) {
                $district = (string) key($districts);
                $subdistricts = array();
                foreach ($rows as $row) {
                    if ($row['subdistrict'] !== '') {
                        $subdistricts[$row['subdistrict']] = true;
                    }
                }

                $result['district'] = $district;
                // Several kelurahan: leave it to the merchant (the kecamatan stands in,
                // like get_receiver_data() does for a city without a kelurahan part)
                $result['subdistrict'] = count($subdistricts) === 1 ? (string) key($subdistricts) : $district;
                $result['source'] = 'postcode';
            }

            return $result;
        }

        /**
         * Areas of a 5-digit postcode from the AgenWebsite master data.
         *
         * Cached per postcode: a week when found, an hour when the postcode is
         * unknown, 5 minutes after a failed request (so Pengiriman Massal does not
         * hammer the API while it is down).
         *
         * @param string $postcode
         * @return array List of {province, city, district, subdistrict}.
         */
        public static function lookup_postcode($postcode)
        {
            $postcode = preg_replace('/\D/', '', (string) $postcode);
            if (strlen($postcode) !== 5) {
                return array();
            }

            if (isset(self::$memo[$postcode])) {
                return self::$memo[$postcode];
            }

            $cache_key = 'aw_shipping_area_' . $postcode;
            $cached = get_transient($cache_key);
            if (is_array($cached) && isset($cached['rows']) && is_array($cached['rows'])) {
                return self::$memo[$postcode] = $cached['rows'];
            }

            $response = wp_remote_post(apply_filters('aw_shipping_area_search_url', self::SEARCH_URL), array(
                'timeout' => 8,
                'headers' => array('Content-Type' => 'application/json'),
                'body' => wp_json_encode(array('keyword' => $postcode)),
            ));

            if (is_wp_error($response)) {
                set_transient($cache_key, array('rows' => array(), 'error' => true), 5 * MINUTE_IN_SECONDS);
                return self::$memo[$postcode] = array();
            }

            $code = (int) wp_remote_retrieve_response_code($response);
            $body = json_decode(wp_remote_retrieve_body($response), true);

            if ($code === 200 && is_array($body) && isset($body['data']) && is_array($body['data'])) {
                $rows = self::clean_rows($body['data'], $postcode);
                set_transient($cache_key, array('rows' => $rows), !empty($rows) ? WEEK_IN_SECONDS : HOUR_IN_SECONDS);
                return self::$memo[$postcode] = $rows;
            }

            // 400 "No data found" is a real answer; anything else is an outage
            $ttl = $code === 400 ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS;
            set_transient($cache_key, array('rows' => array(), 'error' => $code !== 400), $ttl);

            return self::$memo[$postcode] = array();
        }

        /**
         * Keep the rows of exactly this postcode with a kecamatan, deduplicated.
         *
         * @param array  $data
         * @param string $postcode
         * @return array
         */
        public static function clean_rows($data, $postcode)
        {
            $rows = array();

            foreach ((array) $data as $row) {
                if (!is_array($row) || !isset($row['zipcode']) || trim((string) $row['zipcode']) !== $postcode) {
                    continue;
                }

                $clean = array(
                    'province' => isset($row['province']) ? trim((string) $row['province']) : '',
                    'city' => isset($row['city']) ? trim((string) $row['city']) : '',
                    'district' => isset($row['district']) ? trim((string) $row['district']) : '',
                    'subdistrict' => isset($row['subdistrict']) ? trim((string) $row['subdistrict']) : '',
                );
                if ($clean['district'] === '') {
                    continue;
                }

                $rows[implode('|', $clean)] = $clean;
            }

            return array_values($rows);
        }

        /**
         * A postcode shared by several cities (rare) keeps the order's own city
         * when it is one of them.
         *
         * @param array  $rows
         * @param string $city
         * @return array
         */
        private static function narrow_by_city($rows, $city)
        {
            $city = self::normalize_city($city);
            if ($city === '') {
                return $rows;
            }

            $cities = array();
            foreach ($rows as $row) {
                $cities[$row['city']] = true;
            }
            if (count($cities) < 2) {
                return $rows;
            }

            $kept = array();
            foreach ($rows as $row) {
                if (self::normalize_city($row['city']) === $city) {
                    $kept[] = $row;
                }
            }

            return !empty($kept) ? $kept : $rows;
        }

        /**
         * Kecamatan/kelurahan pairs the merchant can pick from, sorted.
         *
         * @param array $rows
         * @return array
         */
        private static function candidates($rows)
        {
            $pairs = array();
            foreach ($rows as $row) {
                $pairs[$row['district'] . '|' . $row['subdistrict']] = array(
                    'district' => $row['district'],
                    'subdistrict' => $row['subdistrict'],
                );
            }
            ksort($pairs, SORT_NATURAL | SORT_FLAG_CASE);

            return array_values($pairs);
        }

        /**
         * Area name for comparison: lowercase, no "Kec." / "Kel." / "Desa" prefix,
         * punctuation and repeated spaces collapsed.
         *
         * @param string $name
         * @return string
         */
        public static function normalize($name)
        {
            $name = strtolower(trim(html_entity_decode((string) $name, ENT_QUOTES, 'UTF-8')));
            $name = preg_replace('/^(kecamatan|kelurahan|kec|kel|desa|ds)\b\.?\s*/', '', $name);
            $name = preg_replace('/[^a-z0-9]+/', ' ', $name);

            return trim(preg_replace('/\s+/', ' ', $name));
        }

        /**
         * City name for comparison, without "Kota" / "Kabupaten" / "Kab." prefix.
         *
         * @param string $city
         * @return string
         */
        private static function normalize_city($city)
        {
            $city = self::normalize($city);

            return trim(preg_replace('/^(kota administrasi|kabupaten administrasi|kota adm|kab adm|kabupaten|kota|kab)\s+/', '', $city));
        }
    }

endif;
