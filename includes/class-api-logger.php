<?php
/**
 * API Logger Class
 *
 * Comprehensive API logging for fulfillment service using WordPress transients.
 * Stores logs with URL, request body, response body with 1-month retention.
 *
 * @package AgenWebsite_Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class AWShipping_API_Logger
{
    /**
     * Transient prefix for logs
     */
    const TRANSIENT_PREFIX = 'aw_api_log_';

    /**
     * Index transient for log listing
     */
    const INDEX_TRANSIENT = 'aw_api_log_index';

    /**
     * Maximum logs per transient chunk
     */
    const LOGS_PER_CHUNK = 50;

    /**
     * Retention period (30 days in seconds)
     */
    const RETENTION_PERIOD = 2592000;

    /**
     * Maximum log entry size per field (1.5KB)
     */
    const MAX_FIELD_SIZE = 1536;

    /**
     * Singleton instance
     */
    private static $instance = null;

    /**
     * Sensitive keys to mask
     */
    private $sensitive_keys = array(
        'license',
        'license_code',
        'api_key',
        'secret',
        'password',
        'token',
        'auth',
        'authorization',
        'key'
    );

    /**
     * Keys that should NOT be masked (whitelist)
     * These keys are safe to log even if they contain sensitive terms
     */
    private $safe_keys = array(
        'signed_key',
        'rate_code'
    );

    /**
     * Keys to completely remove from request body
     */
    private $excluded_keys = array(
        'license',
        'product'
    );

    /**
     * Endpoint to human-readable label mapping
     */
    private $endpoint_labels = array(
        // Payment endpoints
        '/payment/balance' => 'Get Balance',
        '/payment/topup' => 'Create Top Up',
        '/payment/topup/history' => 'Top Up History',
        '/payment/topup/status' => 'Check Top Up Status',
        '/payment/kyc/status' => 'Get KYC Status',
        '/payment/deduction/history' => 'Deduction History',

        // Shipment endpoints
        '/shipment/eligibility' => 'Check Eligibility',
        '/shipment/rates' => 'Get Shipping Rates',
        '/shipment/pickup-times' => 'Get Pickup Times',
        '/shipment/create-order' => 'Create Shipment',
        '/shipment/request-pickup' => 'Request Pickup',
        '/shipment/cod/status' => 'Get COD Status',
        '/shipment/cancel' => 'Cancel Shipment',
        '/shipment/track' => 'Track Shipment',

        // Analysis endpoints
        '/analysis/smart' => 'Smart Analysis',
        '/analysis/status' => 'Analysis Status',
    );

    /**
     * Get singleton instance
     *
     * @return AWShipping_API_Logger
     */
    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct()
    {
        // Schedule daily cleanup if not already scheduled
        if (!wp_next_scheduled('aw_api_log_cleanup')) {
            wp_schedule_event(time(), 'daily', 'aw_api_log_cleanup');
        }
        add_action('aw_api_log_cleanup', array($this, 'cleanup_old_logs'));
    }

    /**
     * Log API request (before making the call)
     *
     * @param string $endpoint API endpoint
     * @param array $body Request body
     * @param string $method HTTP method
     * @return string Log ID for tracking
     */
    public function log_request($endpoint, $body = array(), $method = 'POST')
    {
        $log_id = uniqid('log_', true);
        $timestamp = current_time('mysql');

        // Get human-readable endpoint label
        $endpoint_label = $this->get_endpoint_label($endpoint);

        // Remove excluded keys and mask sensitive data
        $sanitized_body = $this->remove_excluded_keys($body);
        $safe_body = $this->mask_sensitive_data($sanitized_body);

        // Convert to JSON and truncate if needed
        $body_json = wp_json_encode($safe_body);
        if (strlen($body_json) > self::MAX_FIELD_SIZE) {
            $body_json = $this->truncate_json($body_json, self::MAX_FIELD_SIZE);
        }

        $log_entry = array(
            'id' => $log_id,
            'timestamp' => $timestamp,
            'endpoint' => $endpoint_label,
            'method' => $method,
            'request_body' => $body_json,
            'response_body' => null,
            'http_status' => null,
            'duration_ms' => null,
            'start_time' => microtime(true)
        );

        // Store temporarily for completion (5 minute TTL)
        set_transient('aw_pending_log_' . $log_id, $log_entry, 300);

        return $log_id;
    }

    /**
     * Log API response (after receiving response)
     *
     * @param string $log_id Log ID from log_request()
     * @param mixed $response WP response or WP_Error
     * @param int $http_code HTTP status code
     * @return bool Success status
     */
    public function log_response($log_id, $response, $http_code)
    {
        $pending = get_transient('aw_pending_log_' . $log_id);
        if (!$pending) {
            return false;
        }

        // Calculate duration
        $duration_ms = round((microtime(true) - $pending['start_time']) * 1000, 2);

        // Get response body
        if (is_wp_error($response)) {
            $response_data = array(
                'error' => true,
                'message' => $response->get_error_message()
            );
        } else {
            $response_body = wp_remote_retrieve_body($response);
            $response_data = json_decode($response_body, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $response_data = array('raw' => substr($response_body, 0, 500));
            }
        }

        // Mask and truncate response
        $safe_response = $this->mask_sensitive_data($response_data);
        $response_json = wp_json_encode($safe_response);
        if (strlen($response_json) > self::MAX_FIELD_SIZE) {
            $response_json = $this->truncate_json($response_json, self::MAX_FIELD_SIZE);
        }

        // Complete the log entry
        $pending['response_body'] = $response_json;
        $pending['http_status'] = $http_code;
        $pending['duration_ms'] = $duration_ms;
        unset($pending['start_time']);

        // Store in chunk
        $this->store_log_entry($pending);

        // Clean up pending
        delete_transient('aw_pending_log_' . $log_id);

        return true;
    }

    /**
     * Get paginated logs with optional filters
     *
     * @param int $page Page number (1-indexed)
     * @param int $per_page Logs per page
     * @param array $filters Optional filters (status, endpoint, date)
     * @return array Logs data with pagination info
     */
    public function get_logs($page = 1, $per_page = 20, $filters = array())
    {
        // Check if cleanup is needed
        $this->maybe_cleanup();

        $index = get_transient(self::INDEX_TRANSIENT);
        if (!$index || empty($index['chunks'])) {
            return array(
                'logs' => array(),
                'total' => 0,
                'page' => $page,
                'per_page' => $per_page,
                'total_pages' => 0
            );
        }

        // Collect all logs from chunks
        $all_logs = array();
        foreach ($index['chunks'] as $chunk_key) {
            $chunk = get_transient(self::TRANSIENT_PREFIX . 'chunk_' . $chunk_key);
            if ($chunk && is_array($chunk)) {
                $all_logs = array_merge($all_logs, $chunk);
            }
        }

        // Sort by timestamp descending (newest first)
        usort($all_logs, function ($a, $b) {
            return strtotime($b['timestamp']) - strtotime($a['timestamp']);
        });

        // Apply filters
        if (!empty($filters)) {
            $all_logs = $this->apply_filters($all_logs, $filters);
        }

        $total = count($all_logs);
        $total_pages = ceil($total / $per_page);
        $offset = ($page - 1) * $per_page;

        // Slice for pagination
        $logs = array_slice($all_logs, $offset, $per_page);

        return array(
            'logs' => $logs,
            'total' => $total,
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => $total_pages
        );
    }

    /**
     * Get single log by ID
     *
     * @param string $log_id Log ID
     * @return array|null Log entry or null if not found
     */
    public function get_log_by_id($log_id)
    {
        $index = get_transient(self::INDEX_TRANSIENT);
        if (!$index || empty($index['chunks'])) {
            return null;
        }

        foreach ($index['chunks'] as $chunk_key) {
            $chunk = get_transient(self::TRANSIENT_PREFIX . 'chunk_' . $chunk_key);
            if ($chunk && is_array($chunk)) {
                foreach ($chunk as $log) {
                    if ($log['id'] === $log_id) {
                        return $log;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Clean up logs older than retention period
     *
     * @return int Number of chunks deleted
     */
    public function cleanup_old_logs()
    {
        $index = get_transient(self::INDEX_TRANSIENT);
        if (!$index || empty($index['chunks'])) {
            return 0;
        }

        $cutoff_date = date('Ym', strtotime('-1 month'));
        $chunks_to_keep = array();
        $deleted_count = 0;

        foreach ($index['chunks'] as $chunk_key) {
            if ($chunk_key >= $cutoff_date) {
                $chunks_to_keep[] = $chunk_key;
            } else {
                // Delete old chunk
                delete_transient(self::TRANSIENT_PREFIX . 'chunk_' . $chunk_key);
                $deleted_count++;
            }
        }

        // Update index
        $index['chunks'] = $chunks_to_keep;
        $index['last_cleanup'] = current_time('mysql');

        // Recalculate total
        $total = 0;
        foreach ($chunks_to_keep as $chunk_key) {
            $chunk = get_transient(self::TRANSIENT_PREFIX . 'chunk_' . $chunk_key);
            if ($chunk) {
                $total += count($chunk);
            }
        }
        $index['total_logs'] = $total;

        set_transient(self::INDEX_TRANSIENT, $index, self::RETENTION_PERIOD + (5 * DAY_IN_SECONDS));

        return $deleted_count;
    }

    /**
     * Clear all logs
     *
     * @return bool Success status
     */
    public function clear_all_logs()
    {
        $index = get_transient(self::INDEX_TRANSIENT);
        if ($index && !empty($index['chunks'])) {
            foreach ($index['chunks'] as $chunk_key) {
                delete_transient(self::TRANSIENT_PREFIX . 'chunk_' . $chunk_key);
            }
        }

        // Reset index
        $new_index = array(
            'total_logs' => 0,
            'chunks' => array(),
            'last_cleanup' => current_time('mysql')
        );
        set_transient(self::INDEX_TRANSIENT, $new_index, self::RETENTION_PERIOD + (5 * DAY_IN_SECONDS));

        return true;
    }

    /**
     * Store log entry in appropriate chunk
     *
     * @param array $entry Log entry
     */
    private function store_log_entry($entry)
    {
        $chunk_key = $this->get_current_chunk_key();
        $chunk_transient = self::TRANSIENT_PREFIX . 'chunk_' . $chunk_key;

        // Get existing chunk or create new
        $chunk = get_transient($chunk_transient);
        if (!$chunk || !is_array($chunk)) {
            $chunk = array();
        }

        // Add entry to beginning (newest first)
        array_unshift($chunk, $entry);

        // Limit chunk size
        if (count($chunk) > self::LOGS_PER_CHUNK) {
            $chunk = array_slice($chunk, 0, self::LOGS_PER_CHUNK);
        }

        // Store with 35-day expiration (buffer for cleanup)
        set_transient($chunk_transient, $chunk, self::RETENTION_PERIOD + (5 * DAY_IN_SECONDS));

        // Update index
        $this->update_index($chunk_key);
    }

    /**
     * Get current chunk key based on month
     *
     * @return string Chunk key (YYYYMM format)
     */
    private function get_current_chunk_key()
    {
        return date('Ym');
    }

    /**
     * Update index with chunk reference
     *
     * @param string $chunk_key Chunk key
     */
    private function update_index($chunk_key)
    {
        $index = get_transient(self::INDEX_TRANSIENT);
        if (!$index) {
            $index = array(
                'total_logs' => 0,
                'chunks' => array(),
                'last_cleanup' => null
            );
        }

        if (!in_array($chunk_key, $index['chunks'])) {
            array_unshift($index['chunks'], $chunk_key);
        }

        $index['total_logs']++;

        set_transient(self::INDEX_TRANSIENT, $index, self::RETENTION_PERIOD + (5 * DAY_IN_SECONDS));
    }

    /**
     * Check and perform cleanup if needed
     */
    private function maybe_cleanup()
    {
        $index = get_transient(self::INDEX_TRANSIENT);
        if (!$index || !isset($index['last_cleanup'])) {
            return;
        }

        $last_cleanup = strtotime($index['last_cleanup']);
        if ((time() - $last_cleanup) > DAY_IN_SECONDS) {
            $this->cleanup_old_logs();
        }
    }

    /**
     * Apply filters to logs array
     *
     * @param array $logs Logs array
     * @param array $filters Filters to apply
     * @return array Filtered logs
     */
    private function apply_filters($logs, $filters)
    {
        return array_filter($logs, function ($log) use ($filters) {
            // Status filter
            if (!empty($filters['status'])) {
                $is_success = $log['http_status'] >= 200 && $log['http_status'] < 300;
                if ($filters['status'] === 'success' && !$is_success) {
                    return false;
                }
                if ($filters['status'] === 'error' && $is_success) {
                    return false;
                }
            }

            // Endpoint filter
            if (!empty($filters['endpoint'])) {
                if (strpos($log['endpoint'], $filters['endpoint']) === false) {
                    return false;
                }
            }

            // Date filter
            if (!empty($filters['date'])) {
                $log_date = date('Y-m-d', strtotime($log['timestamp']));
                if ($log_date !== $filters['date']) {
                    return false;
                }
            }

            return true;
        });
    }

    /**
     * Mask sensitive data in array
     *
     * @param mixed $data Data to mask
     * @return mixed Masked data
     */
    private function mask_sensitive_data($data)
    {
        if (!is_array($data)) {
            return $data;
        }

        foreach ($data as $key => $value) {
            $key_lower = strtolower($key);

            // Skip masking if key is in the safe list (whitelist)
            $is_safe = false;
            foreach ($this->safe_keys as $safe_key) {
                if ($key_lower === strtolower($safe_key)) {
                    $is_safe = true;
                    break;
                }
            }

            // Check if key contains sensitive terms (only if not in safe list)
            if (!$is_safe) {
                foreach ($this->sensitive_keys as $sensitive) {
                    if (strpos($key_lower, $sensitive) !== false) {
                        if (is_string($value) && strlen($value) > 8) {
                            $data[$key] = substr($value, 0, 4) . '****' . substr($value, -4);
                        } elseif (is_string($value)) {
                            $data[$key] = '****';
                        }
                        break;
                    }
                }
            }

            // Recursively mask nested arrays
            if (is_array($value)) {
                $data[$key] = $this->mask_sensitive_data($value);
            }
        }

        return $data;
    }

    /**
     * Truncate JSON string with truncation indicator
     *
     * @param string $json JSON string
     * @param int $max_length Maximum length
     * @return string Truncated JSON
     */
    private function truncate_json($json, $max_length)
    {
        if (strlen($json) <= $max_length) {
            return $json;
        }

        $truncated = substr($json, 0, $max_length - 50);
        return $truncated . '... [TRUNCATED - ' . strlen($json) . ' bytes total]';
    }

    /**
     * Get human-readable label for API endpoint
     *
     * @param string $endpoint API endpoint path
     * @return string Human-readable label
     */
    private function get_endpoint_label($endpoint)
    {
        // Check exact match first
        if (isset($this->endpoint_labels[$endpoint])) {
            return $this->endpoint_labels[$endpoint];
        }

        // Try to find partial match for dynamic endpoints
        foreach ($this->endpoint_labels as $pattern => $label) {
            if (strpos($endpoint, $pattern) === 0) {
                return $label;
            }
        }

        // Generate label from endpoint path if no match found
        // e.g., '/payment/new-feature' -> 'Payment New Feature'
        $path = trim($endpoint, '/');
        $parts = explode('/', $path);
        $label = array_map(function ($part) {
            return ucwords(str_replace(array('-', '_'), ' ', $part));
        }, $parts);

        return implode(' - ', $label);
    }

    /**
     * Remove excluded keys from request body
     *
     * @param mixed $data Data to clean
     * @return mixed Cleaned data
     */
    private function remove_excluded_keys($data)
    {
        if (!is_array($data)) {
            return $data;
        }

        foreach ($this->excluded_keys as $key) {
            unset($data[$key]);
        }

        // Recursively clean nested arrays
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->remove_excluded_keys($value);
            }
        }

        return $data;
    }

    /**
     * Unschedule cron on deactivation
     */
    public static function deactivate()
    {
        $timestamp = wp_next_scheduled('aw_api_log_cleanup');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'aw_api_log_cleanup');
        }
    }
}
