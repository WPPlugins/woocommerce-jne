<?php

/**
 * "Pindah dari plugin lain": import Woongkir's shipping settings.
 *
 * Many stores come from Woongkir (RajaOngkir based; closed on wordpress.org, source on its
 * author's GitHub) and re-type their setup by hand. This tool reads Woongkir's saved settings
 * from wp_options, shows a dry-run table of what maps and what does not, and writes
 * AgenWebsite Shipping's own settings only when the merchant confirms. Woongkir's options are
 * only read: never changed, never deleted.
 *
 * Woongkir 1.3.12 schema (checked by AW QA in a real WordPress + WooCommerce install, 7 Dec 2026):
 *  - One option per shipping-zone instance of the `woongkir` method:
 *    `woocommerce_woongkir_{instance_id}_settings`. There is no global
 *    `woocommerce_woongkir_settings`. Instances are never merged: with several, the merchant
 *    picks the one to import.
 *  - Keys: origin_location_state, origin_location_city (a city NAME, "Kota Jakarta Selatan"),
 *    origin_location_address_2, sort_shipping, show_eta, base_weight (grams), api_key,
 *    account_type, selected_couriers, volumetric_calculator, volumetric_divider, tax_status.
 *    No postcode field.
 *  - selected_couriers = {domestic: {courier code: [RajaOngkir service codes]}, international: {...}}.
 *
 * Mapping targets in aw_shipping_settings: `origin` (one of our Kota Asal hubs),
 * `default_weight` (kg), `courier` (Free/Lite: 1 courier) and `services` (enable flags of the
 * imported couriers' rows; rows of other couriers are left alone). Service codes match our ids
 * as `{courier}_{code}` (jne + REG → jne_reg). Couriers and services without an equivalent get a
 * "Tidak dipindahkan" row each; every other known key gets a row with its status and reason
 * (KNOWN_KEYS); keys outside the schema are listed by name only. The RajaOngkir API key is
 * never displayed or copied.
 *
 * Before writing, the previous values of the changed keys are saved in
 * aw_shipping_import_backup so "Batalkan impor" can put exactly those back.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Importer')) :

    class AWShipping_Importer
    {
        const NONCE_IMPORT     = 'aw_shipping_import';
        const NONCE_UNDO       = 'aw_shipping_import_undo';
        const BACKUP_OPTION    = 'aw_shipping_import_backup';
        const RESULT_TRANSIENT = 'aw_shipping_import_result_';
        const SOURCES_TRANSIENT = 'aw_shipping_import_sources';

        /** Woongkir zone instances: woocommerce_woongkir_{instance_id}_settings. */
        const OPTION_PREFIX = 'woocommerce_woongkir_';
        const METHOD_ID     = 'woongkir';

        /**
         * Woongkir keys that are not imported: [label, status, reason]. A row is shown when the
         * key has a value; api_key's value never is.
         */
        const KNOWN_KEYS = array(
            'origin_location_state'     => array('Provinsi asal', 'skip', 'Tidak perlu: ongkir dihitung dari kota asal.'),
            'origin_location_address_2' => array('Alamat asal (baris 2)', 'manual', 'Tidak dipakai untuk hitung ongkir. Untuk Generate Resi, isi lokasi pengirim lengkap (sampai kecamatan) di Fulfillment → Informasi Pengirim.'),
            'api_key'                   => array('API key RajaOngkir', 'skip', 'Tidak perlu: AgenWebsite Shipping tidak memakai API key RajaOngkir. Key-nya tidak ditampilkan dan tidak disalin.'),
            'account_type'              => array('Tipe akun RajaOngkir', 'skip', 'Tidak perlu: AgenWebsite Shipping tidak memakai akun RajaOngkir.'),
            'volumetric_calculator'     => array('Hitung berat volume', 'skip', 'Tidak perlu: panjang, lebar dan tinggi produk otomatis ikut dikirim saat hitung ongkir.'),
            'volumetric_divider'        => array('Pembagi volume', 'skip', 'Tidak perlu: panjang, lebar dan tinggi produk otomatis ikut dikirim saat hitung ongkir.'),
            'tax_status'                => array('Status pajak', 'skip', 'Tidak dipindahkan: pajak ongkir mengikuti pengaturan pajak WooCommerce.'),
            'sort_shipping'             => array('Urutan ongkir', 'skip', 'Tidak dipindahkan: atur di Customize Checkout → Mode Tampilan Ongkir (urut harga khusus PRO).'),
            'show_eta'                  => array('Tampilkan estimasi', 'skip', 'Tidak dipindahkan: estimasi pengiriman selalu tampil di checkout kalau kurirnya menyediakan.'),
        );

        /** Keys an import may replace, and their names in the undo texts. */
        const UNDO_LABELS = array(
            'origin'         => 'kota asal',
            'zipcode'        => 'kode pos',
            'default_weight' => 'berat default',
            'courier'        => 'kurir',
            'services'       => 'layanan kurir',
        );

        /**
         * Kota Asal hubs the Free license cannot pick (the is_premium cities of the origin
         * picker, views/fields/field-origin-city.php). The picker locks them in the browser
         * only, so the importer must not write them on Free either.
         */
        const PREMIUM_ORIGINS = array('yogyakarta', 'bogor', 'denpasar', 'malang', 'solo');

        private static $instance = null;

        /** Per-request memo of find_sources(). */
        private $sources = null;

        public static function instance()
        {
            if (self::$instance === null) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct()
        {
            add_action('admin_post_aw_shipping_import_settings', array($this, 'handle_import'));
            add_action('admin_post_aw_shipping_import_undo', array($this, 'handle_undo'));
            add_filter('aw_shipping_activation_steps', array($this, 'activation_hint'), 10, 1);
        }

        public static function can_use()
        {
            $settings_cap = function_exists('aw_shipping_settings_cap') ? aw_shipping_settings_cap() : 'manage_options';
            return current_user_can('manage_woocommerce') && current_user_can($settings_cap);
        }

        public static function page_url($args = array())
        {
            return add_query_arg(array_merge(array('page' => 'agenwebsite_shipping', 'tab' => 'import'), $args), admin_url('admin.php'));
        }

        // ── sources (read-only) ──────────────────────────────────────────────────────

        /**
         * @return array[] option_name => {option, instance_id, zone, enabled, orphan, where,
         *                 label, settings}
         */
        public function find_sources()
        {
            if ($this->sources !== null) {
                return $this->sources;
            }
            global $wpdb;
            $this->sources = array();

            $names = $wpdb->get_col($wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id ASC LIMIT 20",
                $wpdb->esc_like(self::OPTION_PREFIX) . '%' . $wpdb->esc_like('_settings')
            ));

            $found = array();
            foreach ((array) $names as $name) {
                $name = (string) $name;
                // Zone instances only: Woongkir keeps no global settings option.
                if (!preg_match('/^' . preg_quote(self::OPTION_PREFIX, '/') . '(\d+)_settings$/', $name, $m)) {
                    continue;
                }
                $settings = get_option($name);
                if (!is_array($settings) || empty($settings)) {
                    continue;
                }
                $found[$name] = array(
                    'option'      => $name,
                    'instance_id' => (int) $m[1],
                    'zone'        => '',
                    'enabled'     => null,
                    'orphan'      => true,
                    'settings'    => $settings,
                );
            }
            if (empty($found)) {
                set_transient(self::SOURCES_TRANSIENT, 'no', 12 * HOUR_IN_SECONDS);
                return $this->sources;
            }

            // Which WooCommerce zone each instance belongs to (labels and ordering only).
            $ids = array();
            foreach ($found as $source) {
                $ids[] = absint($source['instance_id']);
            }
            $zones = array();
            $rows  = $wpdb->get_results(
                "SELECT m.instance_id, m.method_id, m.is_enabled, z.zone_name
                 FROM {$wpdb->prefix}woocommerce_shipping_zone_methods m
                 LEFT JOIN {$wpdb->prefix}woocommerce_shipping_zones z ON z.zone_id = m.zone_id
                 WHERE m.instance_id IN (" . implode(',', $ids) . ')'
            );
            foreach ((array) $rows as $row) {
                $zones[(int) $row->instance_id] = $row;
            }

            foreach ($found as $name => $source) {
                $zone = $zones[$source['instance_id']] ?? null;
                if ($zone && (string) $zone->method_id === self::METHOD_ID) {
                    $found[$name]['zone']    = $zone->zone_name !== null && $zone->zone_name !== '' ? (string) $zone->zone_name : 'Lokasi lainnya';
                    $found[$name]['enabled'] = (int) $zone->is_enabled === 1;
                    $found[$name]['orphan']  = false;
                }
                $found[$name]['where'] = self::source_where($found[$name]);
                $found[$name]['label'] = self::source_label($found[$name]);
            }

            // Enabled zone instances first, then disabled ones, then orphans; by instance id.
            uasort($found, function ($a, $b) {
                $rank = function ($s) {
                    return $s['enabled'] === true ? 0 : ($s['orphan'] ? 2 : 1);
                };
                return array($rank($a), $a['instance_id']) <=> array($rank($b), $b['instance_id']);
            });

            $this->sources = $found;
            set_transient(self::SOURCES_TRANSIENT, 'yes', 12 * HOUR_IN_SECONDS);
            return $this->sources;
        }

        /**
         * For the sidebar item and the checklist hint: cached 12 h so those don't query
         * wp_options on every page view. The import tab itself always looks again.
         */
        public function has_sources()
        {
            if ($this->sources === null) {
                $cached = get_transient(self::SOURCES_TRANSIENT);
                if ($cached === 'yes' || $cached === 'no') {
                    return $cached === 'yes';
                }
            }
            return !empty($this->find_sources());
        }

        /** 'zona "Jawa" (instance #3, aktif)', used in the picker, the result and the undo line. */
        private static function source_where($source)
        {
            if ($source['orphan']) {
                return sprintf('instance #%d (sudah tidak ada di zona pengiriman)', $source['instance_id']);
            }
            return sprintf('zona "%s" (instance #%d, %s)', $source['zone'], $source['instance_id'], $source['enabled'] ? 'aktif' : 'nonaktif');
        }

        /** Picker label: where, plus origin and couriers so zones with different settings stand apart. */
        private static function source_label($source)
        {
            $parts = array('Woongkir', $source['where']);
            $city  = $source['settings']['origin_location_city'] ?? '';
            if (is_scalar($city) && trim((string) $city) !== '') {
                $parts[] = 'asal ' . sanitize_text_field((string) $city);
            }
            $selected = self::selected_couriers($source['settings']);
            $couriers = array_keys(array_filter(self::parse_couriers(is_array($selected) ? ($selected['domestic'] ?? array()) : array())));
            $parts[]  = empty($couriers) ? 'tanpa kurir' : implode(', ', array_map('strtoupper', $couriers));
            return implode(' · ', $parts);
        }

        /**
         * True when the importable parts (origin city, base weight, domestic couriers and
         * services) are not the same in every instance.
         */
        public static function sources_differ($sources)
        {
            $seen = array();
            foreach ((array) $sources as $source) {
                $settings = (array) ($source['settings'] ?? array());
                $selected = self::selected_couriers($settings);
                $seen[]   = md5(serialize(array(
                    is_scalar($settings['origin_location_city'] ?? null) ? strtolower(trim((string) $settings['origin_location_city'])) : '',
                    is_numeric($settings['base_weight'] ?? null) ? (float) $settings['base_weight'] : '',
                    self::parse_couriers(is_array($selected) ? ($selected['domestic'] ?? array()) : array()),
                )));
            }
            return count(array_unique($seen)) > 1;
        }

        // ── mapping (pure) ───────────────────────────────────────────────────────────

        /**
         * Our Kota Asal hub for a city name ("Kota Bandung" → bandung), or ''.
         */
        public static function match_origin_hub($city_name, $hubs)
        {
            // "Kota Surakarta (Solo)": try the name and the part in brackets.
            $raw = strtolower(trim((string) $city_name));
            if (preg_match('/^(.*?)\s*\(([^)]*)\)\s*$/', $raw, $m)) {
                foreach (array($m[1], $m[2]) as $candidate) {
                    $hub = self::match_origin_hub($candidate, $hubs);
                    if ($hub !== '') {
                        return $hub;
                    }
                }
                return '';
            }
            $name = preg_replace('/^(kota administrasi|kota adm\.?|kota|kabupaten|kab\.?|city of)\s+/', '', $raw);
            $name = preg_replace('/\s+(city|regency)$/', '', $name);
            $name = trim(preg_replace('/\s+/', ' ', $name));
            $aliases = array(
                'jakarta pusat' => 'jakarta', 'jakarta barat' => 'jakarta', 'jakarta selatan' => 'jakarta',
                'jakarta timur' => 'jakarta', 'jakarta utara' => 'jakarta', 'kepulauan seribu' => 'jakarta',
                'dki jakarta' => 'jakarta', 'surakarta' => 'solo', 'jogja' => 'yogyakarta', 'jogjakarta' => 'yogyakarta',
                'bandar lampung' => 'lampung', 'banda aceh' => 'aceh', 'pangkal pinang' => 'pangkalpinang',
                'tangerang selatan' => 'tangerang',
            );
            if (isset($aliases[$name])) {
                $name = $aliases[$name];
            }
            $compact = str_replace(' ', '', $name);
            foreach ((array) $hubs as $hub) {
                $hub = strtolower(trim((string) $hub));
                if ($hub !== '' && ($hub === $name || str_replace(' ', '', $hub) === $compact)) {
                    return $hub;
                }
            }
            return '';
        }

        /** selected_couriers as an array (a JSON string is decoded), or null when missing. */
        public static function selected_couriers($src)
        {
            $value = is_array($src) ? ($src['selected_couriers'] ?? null) : null;
            if (is_string($value) && $value !== '') {
                $value = json_decode($value, true);
            }
            return (is_array($value) && !empty($value)) ? $value : null;
        }

        /**
         * selected_couriers.domestic (or .international) as courier code => service codes, in
         * Woongkir's order. A courier with no service ticked stays in with an empty list, so it
         * can be reported instead of vanishing.
         */
        public static function parse_couriers($value)
        {
            $out = array();
            if (!is_array($value)) {
                return $out;
            }
            foreach ($value as $key => $services) {
                if (is_int($key)) { // a bare courier code: no services listed
                    $code = is_scalar($services) ? sanitize_key((string) $services) : '';
                    if ($code !== '' && !isset($out[$code])) {
                        $out[$code] = array();
                    }
                    continue;
                }
                $code = sanitize_key((string) $key);
                if ($code === '') {
                    continue;
                }
                $list = array();
                foreach ((array) $services as $service) {
                    if (is_scalar($service) && trim((string) $service) !== '') {
                        $list[] = trim((string) $service);
                    }
                }
                $out[$code] = array_values(array_unique($list));
            }
            return $out;
        }

        /**
         * Our courier code for a source code ('' = not supported), checked against the
         * courier catalog codes.
         */
        public static function map_courier_code($code, $catalog_codes)
        {
            $plain   = preg_replace('/[^a-z0-9]/', '', strtolower((string) $code));
            $aliases = array('jt' => 'jnt', 'jtexpress' => 'jnt', 'jntexpress' => 'jnt', 'jtcargo' => 'jtc',
                'ninjaxpress' => 'ninja', 'ninjaexpress' => 'ninja', 'idexpress' => 'ide', 'shopee' => 'spx', 'shopeeexpress' => 'spx');
            foreach (array($plain, $aliases[$plain] ?? '') as $candidate) {
                if ($candidate !== '' && in_array($candidate, $catalog_codes, true)) {
                    return $candidate;
                }
            }
            return '';
        }

        /**
         * Id suffixes to try for one service code: "REG" → reg, "Pos Reguler" (courier pos) →
         * posreguler, pos_reguler, reguler.
         */
        private static function service_slugs($service, $code)
        {
            $lower = strtolower(trim((string) $service));
            $slugs = array(
                preg_replace('/[^a-z0-9]/', '', $lower),
                trim(preg_replace('/[^a-z0-9]+/', '_', $lower), '_'),
            );
            if ($code !== '' && strpos($slugs[1], $code . '_') === 0) {
                $rest    = substr($slugs[1], strlen($code) + 1);
                $slugs[] = $rest;
                $slugs[] = str_replace('_', '', $rest);
            }
            return array_values(array_unique(array_filter($slugs, 'strlen')));
        }

        /** Service rows of one of our couriers: the catalog's plus saved rows it lacks (id => row). */
        private static function courier_rows($code, $saved, $catalog)
        {
            $rows = array();
            foreach (array((array) $catalog, (array) $saved) as $list) {
                foreach ($list as $row) {
                    if (!is_array($row) || empty($row['courier_id']) || strtolower((string) ($row['courier'] ?? '')) !== $code) {
                        continue;
                    }
                    $id = strtolower(trim((string) $row['courier_id']));
                    if (!isset($rows[$id])) {
                        $rows[$id] = $row;
                    }
                }
            }
            return $rows;
        }

        /**
         * Woongkir (RajaOngkir) service codes → our service ids of one courier, as
         * `{courier}_{code}`: jne + REG → jne_reg, tiki + ECO → tiki_eco, jnt + EZ → jnt_ez.
         *
         * @param string $code     Our courier code.
         * @param array  $services Woongkir service codes.
         * @param array  $rows     courier_rows() of that courier.
         * @return array {ids: Woongkir code => our id, miss: Woongkir codes with no equivalent}
         */
        public static function match_services($code, $services, $rows)
        {
            $ids  = array();
            $miss = array();
            foreach ((array) $services as $service) {
                $hit = '';
                foreach (self::service_slugs($service, $code) as $slug) {
                    if (isset($rows[$code . '_' . $slug])) {
                        $hit = $code . '_' . $slug;
                        break;
                    }
                }
                if ($hit !== '') {
                    $ids[(string) $service] = $hit;
                } else {
                    $miss[] = (string) $service;
                }
            }
            return array('ids' => $ids, 'miss' => $miss);
        }

        /**
         * Enable the imported couriers' service rows in our saved list: the given ids on, the
         * courier's other rows off, missing catalog rows added. Rows of other couriers and the
         * saved fields of existing rows (name, Tambahan Biaya, Boleh COD) are kept.
         *
         * @param array $current Saved `services` rows.
         * @param array $enable  Our courier code => our service ids to enable.
         * @param array $catalog Our domestic services catalog rows.
         * @return array {services, enabled: code => ids}
         */
        public static function merge_services($current, $enable, $catalog)
        {
            $result = array();
            foreach ((array) $current as $row) {
                if (is_array($row) && !empty($row['courier_id'])) {
                    $result[] = $row;
                }
            }
            $index = array();
            foreach ($result as $i => $row) {
                $index[strtolower(trim((string) $row['courier_id']))] = $i;
            }

            $enabled = array();
            foreach ($enable as $code => $ids) {
                foreach (self::courier_rows($code, $result, $catalog) as $id => $row) {
                    $on = in_array($id, (array) $ids, true);
                    if (isset($index[$id])) {
                        $result[$index[$id]]['enable'] = $on ? '1' : '0';
                    } else {
                        $result[] = array(
                            'courier_id' => $id,
                            'courier'    => $code,
                            'name'       => sanitize_text_field((string) ($row['name'] ?? strtoupper($id))),
                            'extra_cost' => 0,
                            'enable'     => $on ? '1' : '0',
                            'is_premium' => (int) ($row['is_premium'] ?? 0),
                        );
                        $index[$id] = count($result) - 1;
                    }
                    if ($on) {
                        $enabled[$code][] = $id;
                    }
                }
            }
            return array('services' => $result, 'enabled' => $enabled);
        }

        private static function num($value)
        {
            $text = rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
            return $text === '' ? '0' : $text;
        }

        private static function display($value)
        {
            if (is_array($value)) {
                $flat = array();
                array_walk_recursive($value, function ($v, $k) use (&$flat) {
                    $flat[] = is_int($k) ? (string) $v : $k . ': ' . (is_bool($v) ? ($v ? 'yes' : 'no') : (string) $v);
                });
                $value = implode(', ', $flat);
            }
            $value = sanitize_text_field(is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value);
            return strlen($value) > 80 ? substr($value, 0, 77) . '...' : $value;
        }

        private static function row($key, $label, $from, $now, $after, $status, $note = '')
        {
            return compact('key', 'label', 'from', 'now', 'after', 'status', 'note');
        }

        /** Rows for KNOWN_KEYS that have a value. */
        private static function known_rows(array $src, array $keys, array $ctx)
        {
            $rows = array();
            foreach ($keys as $key) {
                if (!array_key_exists($key, self::KNOWN_KEYS) || !array_key_exists($key, $src)
                    || $src[$key] === '' || $src[$key] === null || $src[$key] === array()) {
                    continue;
                }
                list($label, $status, $note) = self::KNOWN_KEYS[$key];
                if ($key === 'api_key') {
                    $from = 'tersimpan (tidak ditampilkan)';
                } elseif ($key === 'origin_location_state' && is_scalar($src[$key]) && !empty($ctx['states'][(string) $src[$key]])) {
                    $from = sprintf('%s (%s)', sanitize_text_field((string) $ctx['states'][(string) $src[$key]]), self::display($src[$key]));
                } else {
                    $from = self::display($src[$key]);
                }
                $rows[] = self::row($key, $label, $from, '-', '-', $status, $note);
            }
            return $rows;
        }

        /**
         * Dry run: what would change in aw_shipping_settings. No writes.
         *
         * @param array $src One Woongkir instance's settings.
         * @param array $ctx {options, hubs, couriers: code => title, services: catalog rows,
         *                   courier_limit: bool, origin_locked: bool, premium_origins: string[],
         *                   international_allowed: bool, states: WooCommerce ID states}
         * @return array {rows: [...], changes: key => value, unknown: [keys]}
         */
        public static function build_plan(array $src, array $ctx)
        {
            $current = (isset($ctx['options']) && is_array($ctx['options'])) ? $ctx['options'] : array();
            $titles  = (isset($ctx['couriers']) && is_array($ctx['couriers'])) ? $ctx['couriers'] : array();
            $rows    = array();
            $changes = array();

            $title_of = function ($code) use ($titles) {
                return $titles[$code] ?? strtoupper((string) $code);
            };
            $names_of = function ($codes) use ($title_of) {
                $names = array_map($title_of, array_values((array) $codes));
                return empty($names) ? '-' : implode(', ', $names);
            };

            // ── origin city: a name ("Kota Jakarta Selatan") ────────────────────────
            $city_raw = $src['origin_location_city'] ?? null;
            $city_now = !empty($current['origin']) ? ucwords((string) $current['origin']) : '-';
            if (!is_scalar($city_raw) || trim((string) $city_raw) === '') {
                $rows[] = self::row('origin', 'Kota asal', '-', $city_now, $city_now, 'manual',
                    'Kota asal kosong di pengaturan Woongkir. Pilih di Pengaturan Umum ya, kak.');
            } else {
                $from = sanitize_text_field((string) $city_raw);
                $hub  = self::match_origin_hub($from, $ctx['hubs'] ?? array());
                if ($hub !== '' && !empty($ctx['origin_locked']) && in_array($hub, (array) ($ctx['premium_origins'] ?? array()), true)) {
                    $rows[] = self::row('origin', 'Kota asal', $from, $city_now, $city_now, 'manual',
                        sprintf('Kota asal %s khusus PRO. Pilih kota non-PRO terdekat di Pengaturan Umum, atau coba PRO 14 hari gratis.', ucwords($hub)));
                } elseif ($hub === '') {
                    $rows[] = self::row('origin', 'Kota asal', $from, $city_now, $city_now, 'manual',
                        'Kota ini belum ada di daftar Kota Asal. Pilih kota terdekat di Pengaturan Umum.');
                } elseif (strtolower((string) ($current['origin'] ?? '')) === $hub) {
                    $rows[] = self::row('origin', 'Kota asal', $from, $city_now, $city_now, 'same');
                } else {
                    $changes['origin'] = $hub;
                    $rows[] = self::row('origin', 'Kota asal', $from, $city_now, ucwords($hub), 'map');
                }
            }
            $rows = array_merge($rows, self::known_rows($src, array('origin_location_state', 'origin_location_address_2'), $ctx));

            // ── origin postcode: Woongkir has none ──────────────────────────────────
            $zip_now = !empty($current['zipcode']) ? (string) $current['zipcode'] : '-';
            $rows[]  = self::row('zipcode', 'Kode pos asal', '-', $zip_now, $zip_now, 'manual', $zip_now === '-'
                ? 'Woongkir tidak menyimpan kode pos asal. Isi kode pos gudang di Pengaturan Umum ya, kak.'
                : sprintf('Woongkir tidak menyimpan kode pos asal, jadi tidak diubah. Pastikan %s memang kode pos gudang ya, kak.', $zip_now));

            // ── default weight: base_weight in grams ────────────────────────────────
            if (array_key_exists('base_weight', $src)) {
                $weight_now = isset($current['default_weight']) && $current['default_weight'] !== '' ? self::num($current['default_weight']) . ' kg' : '-';
                $grams      = is_numeric($src['base_weight']) ? (float) $src['base_weight'] : 0.0;
                $kg         = round($grams / 1000, 3);
                if ($kg > 0) {
                    $from = self::num($grams) . ' gram';
                    $note = 'Dipakai untuk produk yang belum punya berat.';
                    if (isset($current['default_weight']) && abs((float) $current['default_weight'] - $kg) < 0.0005) {
                        $rows[] = self::row('default_weight', 'Berat default', $from, $weight_now, $weight_now, 'same', $note);
                    } else {
                        $changes['default_weight'] = self::num_raw($kg);
                        $rows[] = self::row('default_weight', 'Berat default', $from, $weight_now, self::num($kg) . ' kg', 'map', $note);
                    }
                } else {
                    $rows[] = self::row('default_weight', 'Berat default', self::display($src['base_weight']), $weight_now, $weight_now, 'skip', 'Kosong atau bukan angka di Woongkir.');
                }
            }

            // ── couriers + services: selected_couriers.domestic ─────────────────────
            $current_couriers = array();
            foreach ((array) ($current['courier'] ?? array()) as $code) {
                if (is_string($code) && $code !== '') {
                    $current_couriers[] = strtolower($code);
                }
            }
            $selected       = self::selected_couriers($src);
            $parsed         = self::parse_couriers(is_array($selected) ? ($selected['domestic'] ?? array()) : array());
            $catalog_codes  = array_keys($titles);
            $source_name_of = function ($code) use ($catalog_codes, $title_of) {
                $ours = self::map_courier_code($code, $catalog_codes);
                return $ours !== '' ? $title_of($ours) : strtoupper($code);
            };

            // Our code => {wanted: Woongkir service codes, ids: our ids, miss: codes without equivalent}.
            $candidates = array();
            $skip_rows  = array();
            foreach ($parsed as $code => $services) {
                $ours  = self::map_courier_code($code, $catalog_codes);
                $label = $source_name_of($code);
                $from  = $label . ': ' . (empty($services) ? '-' : implode(', ', $services));
                if (empty($services)) {
                    $skip_rows[] = self::row('courier_' . $code, 'Kurir ' . $label, $from, '-', '-', 'skip',
                        'Tidak ada layanan yang dicentang di Woongkir, jadi kurir ini tidak diaktifkan.');
                    continue;
                }
                if ($ours === '') {
                    $skip_rows[] = self::row('courier_' . $code, 'Kurir ' . $label, $from, '-', '-', 'skip',
                        'Kurir ini belum ada di AgenWebsite Shipping.');
                    continue;
                }
                $match = self::match_services($ours, $services, self::courier_rows($ours, $current['services'] ?? array(), $ctx['services'] ?? array()));
                if (empty($match['ids'])) {
                    $skip_rows[] = self::row('courier_' . $code, 'Kurir ' . $label, $from, '-', '-', 'skip',
                        'Layanannya tidak ada padanannya di AgenWebsite Shipping, jadi kurir ini tidak diaktifkan. Aktifkan manual di Pengaturan Umum kalau perlu.');
                    continue;
                }
                if (!isset($candidates[$ours])) {
                    $candidates[$ours] = array('wanted' => array(), 'ids' => array(), 'miss' => array());
                }
                $candidates[$ours]['wanted'] = array_values(array_unique(array_merge($candidates[$ours]['wanted'], $services)));
                $candidates[$ours]['ids']    = array_values(array_unique(array_merge($candidates[$ours]['ids'], array_values($match['ids']))));
                $candidates[$ours]['miss']   = array_values(array_unique(array_merge($candidates[$ours]['miss'], $match['miss'])));
            }

            // Free/Lite: one courier. Keep the one already active here, else Woongkir's first.
            $limit_rows = array();
            $keep_note  = '';
            if (!empty($ctx['courier_limit']) && count($candidates) > 1) {
                $keep = '';
                $why  = 'kurir pertama di pengaturan Woongkir';
                foreach (array_keys($candidates) as $code) {
                    if (in_array($code, $current_couriers, true)) {
                        $keep = $code;
                        $why  = 'sudah aktif di AgenWebsite Shipping';
                        break;
                    }
                }
                $keep = $keep !== '' ? $keep : (string) array_key_first($candidates);
                foreach ($candidates as $code => $candidate) {
                    if ($code !== $keep) {
                        $limit_rows[] = self::row('courier_' . $code, 'Kurir ' . $title_of($code), $title_of($code) . ': ' . implode(', ', $candidate['wanted']), '-', '-', 'skip',
                            sprintf('Lisensi Free/Lite cuma bisa 1 kurir, jadi yang dipindahkan %s (%s). Coba PRO 14 hari gratis buat semua kurir.', $title_of($keep), $why));
                    }
                }
                $candidates = array($keep => $candidates[$keep]);
                $keep_note  = sprintf('Lisensi Free/Lite cuma bisa 1 kurir: %s dipilih karena %s.', $title_of($keep), $why);
            }

            $now_couriers = $names_of($current_couriers);
            $miss_rows    = array();
            if ($selected === null) {
                $rows[] = self::row('courier', 'Kurir', '-', $now_couriers, $now_couriers, 'manual',
                    'Woongkir belum menyimpan pilihan kurir di zona ini. Pilih kurir di Pengaturan Umum ya, kak.');
            } elseif (empty($parsed)) {
                $rows[] = self::row('courier', 'Kurir', '-', $now_couriers, $now_couriers, 'manual',
                    'Tidak ada kurir domestik yang dicentang di Woongkir. Pilih kurir di Pengaturan Umum ya, kak.');
            } elseif (empty($candidates)) {
                $rows[] = self::row('courier', 'Kurir', implode(', ', array_map($source_name_of, array_keys($parsed))), $now_couriers, $now_couriers, 'manual',
                    'Tidak ada kurir yang bisa dipindahkan (alasannya di baris bawah). Pilih kurir di Pengaturan Umum ya, kak.');
            } else {
                $codes = array_keys($candidates);
                $from  = implode(', ', array_map($source_name_of, array_keys($parsed)));
                $note  = trim($keep_note . ((empty($skip_rows) && empty($limit_rows)) ? '' : ' Kurir yang tidak dipindahkan ada di baris bawah.'));
                if ($codes === $current_couriers) {
                    $rows[] = self::row('courier', 'Kurir', $from, $now_couriers, $now_couriers, 'same', $note);
                } else {
                    $changes['courier'] = $codes;
                    $rows[] = self::row('courier', 'Kurir', $from, $now_couriers, $names_of($codes), 'map', $note);
                }

                // Services of the imported couriers.
                $enable = array();
                foreach ($candidates as $code => $candidate) {
                    $enable[$code] = $candidate['ids'];
                }
                $merge      = self::merge_services($current['services'] ?? array(), $enable, $ctx['services'] ?? array());
                $from_parts = array();
                foreach ($candidates as $code => $candidate) {
                    $from_parts[] = $title_of($code) . ': ' . implode(', ', $candidate['wanted']);
                    if (!empty($candidate['miss'])) {
                        $miss_rows[] = self::row('services_' . $code, 'Layanan ' . $title_of($code), implode(', ', $candidate['miss']), '-', '-', 'skip',
                            'Tidak ada padanannya di AgenWebsite Shipping, jadi layanan ini tidak diaktifkan.');
                    }
                }
                $after_parts = array();
                foreach ($merge['enabled'] as $code => $ids) {
                    $after_parts[] = $title_of($code) . ': ' . implode(', ', array_map(function ($id) use ($code) {
                        return strtoupper(substr($id, strlen($code) + 1));
                    }, $ids));
                }
                $count_on = 0;
                foreach ((array) ($current['services'] ?? array()) as $row) {
                    if (is_array($row) && !empty($row['enable']) && in_array((string) ($row['courier'] ?? ''), $codes, true)) {
                        $count_on++;
                    }
                }
                $now_svc  = sprintf('%d layanan aktif', $count_on);
                $svc_note = empty($miss_rows) ? '' : 'Layanan yang tidak ada padanannya ada di baris bawah.';
                if ($merge['services'] != array_values((array) ($current['services'] ?? array()))) {
                    $changes['services'] = $merge['services'];
                    $rows[] = self::row('services', 'Layanan kurir', implode('; ', $from_parts), $now_svc, implode('; ', $after_parts), 'map', $svc_note);
                } else {
                    $rows[] = self::row('services', 'Layanan kurir', implode('; ', $from_parts), $now_svc, $now_svc, 'same', $svc_note);
                }
            }
            $rows = array_merge($rows, $miss_rows, $skip_rows, $limit_rows);

            // ── international: selected_couriers.international ──────────────────────
            $intl = array_filter(self::parse_couriers(is_array($selected) ? ($selected['international'] ?? array()) : array()));
            if (!empty($intl)) {
                $parts = array();
                foreach ($intl as $code => $services) {
                    $parts[] = strtoupper($code) . ': ' . implode(', ', $services);
                }
                $rows[] = self::row('international', 'Kurir internasional', implode('; ', $parts), '-', '-', 'skip',
                    empty($ctx['international_allowed'])
                        ? 'Tidak dipindahkan otomatis: kurir internasional diatur di tab International (PRO).'
                        : 'Tidak dipindahkan otomatis: kurir internasional diatur terpisah di tab International.');
            }

            // ── the other known keys ────────────────────────────────────────────────
            $rows = array_merge($rows, self::known_rows($src, array_diff(array_keys(self::KNOWN_KEYS), array('origin_location_state', 'origin_location_address_2')), $ctx));

            // Anything outside the schema: names only, never values.
            $handled = array_merge(array('origin_location_city', 'base_weight', 'selected_couriers'), array_keys(self::KNOWN_KEYS));
            $unknown = array();
            foreach (array_keys($src) as $key) {
                if (!in_array((string) $key, $handled, true)) {
                    $unknown[] = sanitize_key((string) $key);
                }
            }
            foreach (array_keys((array) $selected) as $key) {
                if (!in_array((string) $key, array('domestic', 'international'), true)) {
                    $unknown[] = 'selected_couriers.' . sanitize_key((string) $key);
                }
            }

            return array('rows' => $rows, 'changes' => $changes, 'unknown' => array_values(array_unique(array_filter($unknown))));
        }

        /** Number for storage: dot decimal, no trailing zeros ("1", "0.5"). */
        private static function num_raw($value)
        {
            $text = rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
            return $text === '' ? '0' : $text;
        }

        // ── context + plan for a stored source ───────────────────────────────────────

        public function context()
        {
            $couriers = array();
            foreach ((array) aw_shipping_data('couriers') as $row) {
                if (is_array($row) && !empty($row['id'])) {
                    $couriers[strtolower((string) $row['id'])] = (string) ($row['title'] ?? strtoupper((string) $row['id']));
                }
            }
            $states = (function_exists('WC') && WC()->countries) ? WC()->countries->get_states('ID') : array();
            return array(
                'options'               => (array) aw_shipping_options(),
                'hubs'                  => (array) aw_shipping_data('origins'),
                'couriers'              => $couriers,
                'services'              => (array) aw_shipping_data('services'),
                'courier_limit'         => function_exists('aw_shipping_has_courier_limit') && aw_shipping_has_courier_limit(),
                // Same rule as the origin picker on Pengaturan Umum (settings-general.php): Free only.
                'origin_locked'         => function_exists('aw_shipping_get_license_type') && aw_shipping_get_license_type() === 'free',
                'premium_origins'       => (array) apply_filters('aw_shipping_import_premium_origins', self::PREMIUM_ORIGINS),
                'international_allowed' => function_exists('aw_shipping_is_tab_restricted') && !aw_shipping_is_tab_restricted('international'),
                'states'                => is_array($states) ? $states : array(),
            );
        }

        public function plan_for($option_name)
        {
            $sources = $this->find_sources();
            if (!isset($sources[$option_name])) {
                return null;
            }
            return self::build_plan($sources[$option_name]['settings'], $this->context());
        }

        // ── checklist hint ───────────────────────────────────────────────────────────

        /**
         * "Resi pertama": point a store whose origin or courier step is open at this tool when
         * another plugin's settings are on file.
         */
        public function activation_hint($steps)
        {
            if (!is_array($steps) || !self::can_use()) {
                return $steps;
            }
            $open = array();
            foreach (array('origin', 'courier') as $key) {
                if (isset($steps[$key]['status']) && $steps[$key]['status'] === 'todo') {
                    $open[] = $key;
                }
            }
            if (empty($open) || !$this->has_sources()) {
                return $steps;
            }
            foreach ($open as $key) {
                $steps[$key]['extra'][] = array(
                    'text'  => 'Pindahan dari Woongkir?',
                    'url'   => self::page_url(),
                    'label' => 'Impor pengaturannya',
                );
            }
            return $steps;
        }

        // ── import / undo (admin-post) ───────────────────────────────────────────────

        private static function flash($type, $message)
        {
            set_transient(self::RESULT_TRANSIENT . get_current_user_id(), array('type' => $type, 'message' => $message), 5 * MINUTE_IN_SECONDS);
        }

        private static function back($args = array())
        {
            wp_safe_redirect(self::page_url($args));
            exit;
        }

        public function handle_import()
        {
            if (!self::can_use()) {
                wp_die(esc_html__('Anda tidak memiliki izin untuk mengubah pengaturan ini.', 'agenwebsite-shipping'), '', array('response' => 403));
            }
            check_admin_referer(self::NONCE_IMPORT, '_aw_import_nonce');

            $option = isset($_POST['source']) ? sanitize_text_field(wp_unslash($_POST['source'])) : '';
            $result = $this->import_source($option);
            self::flash($result['type'], $result['message']);
            self::back($result['type'] === 'error' ? array() : array('source' => $option));
        }

        /**
         * Apply the dry-run plan of one Woongkir instance to aw_shipping_settings. The plan is
         * rebuilt here from the stored options; nothing posted by the browser is trusted.
         *
         * @return array {type: success|info|error, message}
         */
        public function import_source($option)
        {
            $option  = (string) $option;
            $sources = $this->find_sources();
            if (!isset($sources[$option])) {
                return array('type' => 'error', 'message' => 'Pengaturan plugin lama tidak ketemu lagi. Muat ulang halaman ini ya, kak.');
            }
            $source = $sources[$option];
            $plan   = self::build_plan($source['settings'], $this->context());
            if (empty($plan['changes'])) {
                return array('type' => 'info', 'message' => 'Tidak ada yang perlu diubah: pengaturan sudah sama atau perlu diisi manual.');
            }

            $current  = (array) aw_shipping_options();
            $previous = array();
            foreach (array_keys($plan['changes']) as $key) {
                $previous[$key] = array_key_exists($key, $current) ? array('set' => true, 'value' => $current[$key]) : array('set' => false);
            }
            update_option(self::BACKUP_OPTION, array(
                'at'       => time(),
                'user_id'  => get_current_user_id(),
                'source'   => $option,
                'where'    => $source['where'],
                'previous' => $previous,
            ), false);

            update_option('aw_shipping_settings', array_merge($current, $plan['changes']));

            $labels = array();
            foreach ($plan['rows'] as $row) {
                if ($row['status'] === 'map' && isset($plan['changes'][$row['key']])) {
                    $labels[] = $row['label'];
                }
            }
            return array('type' => 'success', 'message' => sprintf('Pengaturan Woongkir %s berhasil diimpor: %s. Pengaturan Woongkir tidak diubah.', $source['where'], implode(', ', $labels)));
        }

        public function handle_undo()
        {
            if (!self::can_use()) {
                wp_die(esc_html__('Anda tidak memiliki izin untuk mengubah pengaturan ini.', 'agenwebsite-shipping'), '', array('response' => 403));
            }
            check_admin_referer(self::NONCE_UNDO, '_aw_import_nonce');

            $result = $this->undo_last();
            self::flash($result['type'], $result['message']);
            self::back();
        }

        /** "kota asal, kurir dan layanan kurir" for the undo texts. */
        private static function undo_labels($keys)
        {
            $names = array();
            foreach ((array) $keys as $key) {
                if (array_key_exists($key, self::UNDO_LABELS)) {
                    $names[] = self::UNDO_LABELS[$key];
                }
            }
            if (empty($names)) {
                return 'pengaturan';
            }
            $last = array_pop($names);
            return empty($names) ? $last : implode(', ', $names) . ' dan ' . $last;
        }

        /**
         * Put back the values the last import replaced (only those keys).
         *
         * @return array {type, message}
         */
        public function undo_last()
        {
            $backup = get_option(self::BACKUP_OPTION, array());
            if (!is_array($backup) || empty($backup['previous']) || !is_array($backup['previous'])) {
                return array('type' => 'error', 'message' => 'Tidak ada impor yang bisa dibatalkan.');
            }
            $settings = (array) aw_shipping_options();
            $restored = array();
            foreach ($backup['previous'] as $key => $prev) {
                if (!array_key_exists($key, self::UNDO_LABELS)) {
                    continue;
                }
                if (!empty($prev['set'])) {
                    $settings[$key] = $prev['value'];
                } else {
                    unset($settings[$key]);
                }
                $restored[] = $key;
            }
            update_option('aw_shipping_settings', $settings);
            delete_option(self::BACKUP_OPTION);
            return array('type' => 'success', 'message' => sprintf('Impor dibatalkan. %s kembali seperti sebelum impor.', ucfirst(self::undo_labels($restored))));
        }

        // ── page ─────────────────────────────────────────────────────────────────────

        private static function status_label($status)
        {
            $labels = array(
                'map'    => array('Dipindahkan', '#166534', '#dcfce7'),
                'same'   => array('Sudah sama', '#475569', '#f1f5f9'),
                'manual' => array('Isi manual', '#92400e', '#fef3c7'),
                'skip'   => array('Tidak dipindahkan', '#475569', '#f1f5f9'),
            );
            return $labels[$status] ?? $labels['skip'];
        }

        /**
         * The "Pindah Plugin" tab (views/settings/settings-import.php). Reads only.
         */
        public function render_page()
        {
            if (!self::can_use()) {
                echo '<p>' . esc_html('Halaman ini hanya untuk admin toko.') . '</p>';
                return;
            }
            $user_id = get_current_user_id();
            $flash   = get_transient(self::RESULT_TRANSIENT . $user_id);
            if ($flash) {
                delete_transient(self::RESULT_TRANSIENT . $user_id);
            }
            $sources  = $this->find_sources();
            $selected = isset($_GET['source']) ? sanitize_text_field(wp_unslash($_GET['source'])) : '';
            if (!isset($sources[$selected])) {
                $selected = (string) key($sources);
            }
            $backup = get_option(self::BACKUP_OPTION, array());
            ?>
            <div class="aw-import">
                <h2><?php echo esc_html('Pindah dari Plugin Lain'); ?></h2>
                <p><?php echo esc_html('Sebelumnya pakai Woongkir, kak? Pengaturan lamanya bisa dipindahkan ke sini. Cek dulu pratinjaunya, baru impor. Pengaturan plugin lama tidak diubah sama sekali.'); ?></p>

                <?php if (is_array($flash) && !empty($flash['message'])) : ?>
                    <div class="notice notice-<?php echo esc_attr($flash['type'] === 'error' ? 'error' : ($flash['type'] === 'info' ? 'info' : 'success')); ?> inline"><p><?php echo esc_html($flash['message']); ?></p></div>
                <?php endif; ?>

                <?php if (is_array($backup) && !empty($backup['previous'])) : ?>
                    <?php $undo_what = self::undo_labels(array_keys($backup['previous'])); ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="aw-import-undo" style="margin:12px 0;padding:10px 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;">
                        <input type="hidden" name="action" value="aw_shipping_import_undo">
                        <?php wp_nonce_field(self::NONCE_UNDO, '_aw_import_nonce'); ?>
                        <?php echo esc_html(sprintf('Impor terakhir: %s%s.', date_i18n('j M Y H:i', (int) $backup['at']), !empty($backup['where']) ? ', dari Woongkir ' . $backup['where'] : '')); ?>
                        <button type="submit" class="button" onclick="return confirm(<?php echo esc_attr(wp_json_encode(sprintf('Kembalikan %s ke nilai sebelum impor?', $undo_what))); ?>);"><?php echo esc_html('Batalkan impor'); ?></button>
                    </form>
                <?php endif; ?>

                <?php if (empty($sources)) : ?>
                    <p><strong><?php echo esc_html('Belum ketemu pengaturan Woongkir di toko ini.'); ?></strong>
                        <?php echo esc_html('Kalau plugin lama sudah dihapus beserta datanya, atur kurir langsung di Pengaturan Umum ya.'); ?></p>
                    <?php
                    return;
                endif;

                if (count($sources) > 1) :
                    ?>
                    <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" style="margin:12px 0 4px;">
                        <input type="hidden" name="page" value="agenwebsite_shipping">
                        <input type="hidden" name="tab" value="import">
                        <label for="aw-import-source"><strong><?php echo esc_html('Ambil dari:'); ?></strong></label>
                        <select name="source" id="aw-import-source" onchange="this.form.submit()">
                            <?php foreach ($sources as $name => $source) : ?>
                                <option value="<?php echo esc_attr($name); ?>" <?php selected($name, $selected); ?>><?php echo esc_html($source['label']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="button"><?php echo esc_html('Lihat pratinjau'); ?></button>
                    </form>
                    <p style="margin:4px 0 12px;font-size:12px;color:#64748b;">
                        <?php
                        echo esc_html(sprintf('Ada %d pengaturan Woongkir, satu per zona pengiriman. Yang diimpor hanya zona yang dipilih, pengaturannya tidak digabung. ', count($sources)) . (self::sources_differ($sources)
                            ? 'Isinya beda antar zona, jadi pilih zona yang paling mewakili toko kak.'
                            : 'Isinya sama di semua zona.'));
                        ?>
                    </p>
                <?php endif; ?>
                <p><strong><?php echo esc_html('Yang diimpor:'); ?></strong> <?php echo esc_html($sources[$selected]['label']); ?></p>

                <?php $plan = $this->plan_for($selected); ?>
                <table class="widefat striped aw-import-table" style="margin-top:8px;">
                    <thead>
                        <tr>
                            <th><?php echo esc_html('Pengaturan'); ?></th>
                            <th><?php echo esc_html('Di plugin lama'); ?></th>
                            <th><?php echo esc_html('Sekarang'); ?></th>
                            <th><?php echo esc_html('Setelah impor'); ?></th>
                            <th><?php echo esc_html('Status'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($plan['rows'] as $row) : ?>
                            <?php $label = self::status_label($row['status']); ?>
                            <tr>
                                <td><strong><?php echo esc_html($row['label']); ?></strong></td>
                                <td><?php echo esc_html($row['from']); ?></td>
                                <td><?php echo esc_html($row['now']); ?></td>
                                <td><?php echo esc_html($row['after']); ?></td>
                                <td>
                                    <span style="display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;font-weight:600;color:<?php echo esc_attr($label[1]); ?>;background:<?php echo esc_attr($label[2]); ?>;"><?php echo esc_html($label[0]); ?></span>
                                    <?php if ($row['note'] !== '') : ?>
                                        <div style="margin-top:4px;font-size:12px;color:#64748b;"><?php echo esc_html($row['note']); ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php if (!empty($plan['unknown'])) : ?>
                    <p style="font-size:12px;color:#64748b;"><?php echo esc_html(sprintf('Pengaturan lain yang tidak dikenali (tidak dipindahkan): %s.', implode(', ', $plan['unknown']))); ?></p>
                <?php endif; ?>

                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:16px;">
                    <input type="hidden" name="action" value="aw_shipping_import_settings">
                    <input type="hidden" name="source" value="<?php echo esc_attr($selected); ?>">
                    <?php wp_nonce_field(self::NONCE_IMPORT, '_aw_import_nonce'); ?>
                    <?php if (empty($plan['changes'])) : ?>
                        <button type="submit" class="button button-primary" disabled><?php echo esc_html('Impor sekarang'); ?></button>
                        <span style="margin-left:8px;color:#64748b;"><?php echo esc_html('Tidak ada yang bisa diimpor otomatis.'); ?></span>
                    <?php else : ?>
                        <button type="submit" class="button button-primary" onclick="return confirm(<?php echo esc_attr(wp_json_encode(sprintf('Baris berstatus Dipindahkan akan diganti dengan pengaturan Woongkir %s. Lanjut, kak?', $sources[$selected]['where']))); ?>);"><?php echo esc_html('Impor sekarang'); ?></button>
                        <span style="margin-left:8px;color:#64748b;"><?php echo esc_html('Hanya baris "Dipindahkan" yang diubah. Bisa dibatalkan setelahnya.'); ?></span>
                    <?php endif; ?>
                </form>
            </div>
            <?php
        }
    }

endif;
