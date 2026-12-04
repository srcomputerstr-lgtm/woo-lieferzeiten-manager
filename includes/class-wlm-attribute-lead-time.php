<?php
/**
 * Attribute-based standard lead times and feature-owned calculated-date caches.
 *
 * Loading this class registers no hooks and changes no options or product data.
 * Stock and valid manual-date priority must be checked by callers before refresh.
 *
 * @package WooLieferzeitenManager
 */

if (!defined('ABSPATH')) {
    exit;
}

class WLM_Attribute_Lead_Time {
    const OPTION_KEY = 'wlm_attribute_lead_time';
    const SOURCE_META_KEY = '_wlm_attribute_lead_time_source';

    /** Read settings defensively. Invalid persisted configuration is disabled. */
    public static function settings() {
        $settings = self::normalize_settings(get_option(self::OPTION_KEY, array()));
        return is_wp_error($settings) ? self::empty_settings() : $settings;
    }

    /**
     * Validate settings for saving; never coerce malformed day counts to zero.
     *
     * @param mixed $raw Submitted settings; value keys are value_key() hashes.
     * @return array|WP_Error
     */
    public static function normalize_settings($raw) {
        if (!is_array($raw)) {
            return self::settings_error('settings', 'Settings must be an array.');
        }
        $settings = self::empty_settings();
        if (array_key_exists('enabled', $raw)) {
            $flag = $raw['enabled'];
            if (is_string($flag)) {
                $flag = strtolower(trim($flag));
            }
            if (in_array($flag, array(true, 1, 1.0, '1', 'yes', 'true', 'on'), true)) {
                $settings['enabled'] = true;
            } elseif (!in_array($flag, array(false, 0, 0.0, '0', '', 'no', 'false', 'off'), true)) {
                return self::settings_error('enabled', 'Enabled must be a boolean flag.');
            }
        }
        if (array_key_exists('attribute', $raw)) {
            if (!is_string($raw['attribute'])) {
                return self::settings_error('attribute', 'Attribute must be a name or slug.');
            }
            $settings['attribute'] = self::attribute_key($raw['attribute']);
        }
        if ($settings['enabled'] && $settings['attribute'] === '') {
            return self::settings_error('attribute', 'An enabled rule requires an attribute.');
        }
        if (array_key_exists('values', $raw)) {
            if (!is_array($raw['values'])) {
                return self::settings_error('values', 'Values must be a keyed array.');
            }
            foreach ($raw['values'] as $key => $days) {
                if (!is_string($key) || !preg_match('/^v_[a-f0-9]{40}$/D', $key)) {
                    return self::settings_error('values', 'Invalid attribute value key.');
                }
                if (is_string($days)) {
                    $days = trim($days);
                    if ($days === '') {
                        $settings['values'][$key] = '';
                        continue;
                    }
                    if (!preg_match('/^[0-9]+$/D', $days)) {
                        return self::settings_error('values', 'Days must be whole numbers from 0 to 365 or blank.');
                    }
                    // Compare before casting, including platforms with 32-bit integers.
                    $digits = ltrim($days, '0');
                    if (strlen($digits) > 3 || (strlen($digits) === 3 && strcmp($digits, '365') > 0)) {
                        return self::settings_error('values', 'Days must not exceed 365.');
                    }
                    $days = (int) $days;
                }
                if (!is_int($days) || $days < 0 || $days > 365) {
                    return self::settings_error('values', 'Days must be whole numbers from 0 to 365 or blank.');
                }
                $settings['values'][$key] = $days;
            }
        }
        return $settings;
    }

    /** Global pa_foo and local foo share one logical attribute name. */
    public static function attribute_key($name) {
        if (!is_scalar($name)) {
            return '';
        }
        $name = self::lower(trim((string) $name));
        $name = sanitize_title($name);
        return strpos($name, 'pa_') === 0 ? substr($name, 3) : $name;
    }

    /** Keys are based on human labels, not on taxonomy term slugs. */
    public static function value_key($label) {
        return 'v_' . sha1(self::lower(trim(is_scalar($label) ? (string) $label : '')));
    }

    /**
     * Resolve unique human labels from native global and local attributes.
     * A nonempty variation selection excludes all unselected parent options.
     *
     * @param WC_Product|int $product Product or product ID.
     * @param string         $attribute Logical slug, pa_ slug or name.
     * @return array
     */
    public static function product_values($product, $attribute) {
        $product = self::product($product);
        $attribute = self::attribute_key($attribute);
        if (!$product || $attribute === '') {
            return array();
        }
        if ($product->is_type('variation')) {
            $own = array();
            $has_selection = false;
            foreach ((array) $product->get_attributes() as $name => $value) {
                if (self::attribute_key($name) !== $attribute || !is_scalar($value) || trim((string) $value) === '') {
                    continue;
                }
                $has_selection = true;
                $taxonomy = sanitize_title((string) $name);
                if (strpos($taxonomy, 'pa_') === 0 || taxonomy_exists($taxonomy)) {
                    $term = taxonomy_exists($taxonomy) ? get_term_by('slug', (string) $value, $taxonomy) : false;
                    // An unresolved slug is not a human label and must not match.
                    if ($term && !is_wp_error($term)) {
                        $own[] = $term->name;
                    }
                } else {
                    // A native variation stores one selected label, including any comma in it.
                    $own[] = trim((string) $value);
                }
            }
            if ($has_selection) {
                return self::unique_values($own);
            }
            $product = self::product($product->get_parent_id());
            if (!$product) {
                return array();
            }
        }

        $values = array();
        $taxonomies = array();
        foreach ((array) $product->get_attributes() as $name => $value) {
            $actual_name = is_object($value) && method_exists($value, 'get_name') ? $value->get_name() : $name;
            if (self::attribute_key($actual_name) !== $attribute) {
                continue;
            }
            $taxonomy = sanitize_title((string) $actual_name);
            $is_taxonomy = is_object($value) && method_exists($value, 'is_taxonomy')
                ? $value->is_taxonomy() : taxonomy_exists($taxonomy);
            if ($is_taxonomy) {
                $taxonomies[$taxonomy] = true;
            } elseif (is_object($value) && method_exists($value, 'get_options')) {
                // Individual native options are labels; commas within labels stay intact.
                $values = array_merge($values, (array) $value->get_options());
            } else {
                $values = array_merge($values, self::raw_values($value));
            }
        }
        $global_taxonomy = 'pa_' . $attribute;
        if (taxonomy_exists($global_taxonomy)) {
            $taxonomies[$global_taxonomy] = true;
        }
        foreach (array_keys($taxonomies) as $taxonomy) {
            if (!taxonomy_exists($taxonomy)) {
                continue;
            }
            // Do not call WC_Product_Attribute::get_terms(): it may INSERT terms.
            $terms = function_exists('wc_get_product_terms')
                ? wc_get_product_terms($product->get_id(), $taxonomy, array('fields' => 'names'))
                : wp_get_post_terms($product->get_id(), $taxonomy, array('fields' => 'names'));
            if (is_array($terms)) {
                $values = array_merge($values, $terms);
            }
        }
        return self::unique_values($values);
    }

    /**
     * Resolve the standard only. Blank/unmapped selections do not participate in MAX.
     * $settings is the existing global wlm_settings array; mapping is read separately.
     */
    public static function standard_details($product, $settings = null) {
        $mapping = self::settings();
        $details = array(
            'days' => self::global_days($settings),
            'matched' => false,
            'attribute' => $mapping['attribute'],
            'values' => array(),
        );
        if (!$mapping['enabled'] || $mapping['attribute'] === '') {
            return $details;
        }
        $values = self::product_values($product, $mapping['attribute']);
        $details['values'] = $values;
        foreach ($values as $label) {
            $key = self::value_key($label);
            if (!array_key_exists($key, $mapping['values']) || $mapping['values'][$key] === '') {
                continue;
            }
            $days = $mapping['values'][$key];
            $details['days'] = $details['matched'] ? max($details['days'], $days) : $days;
            $details['matched'] = true;
        }
        return $details;
    }

    public static function default_days($product, $settings = null) {
        $details = self::standard_details($product, $settings);
        return $details['days'];
    }

    /** Only positive numeric metadata on this exact product overrides standards. */
    public static function effective_days($product, $settings = null) {
        $product = self::product($product);
        $own = self::own_days($product);
        return $own !== null ? $own : self::default_days($product, $settings);
    }

    /** Read-only explanation; called only by the administrator diagnostic endpoint. */
    public static function diagnostic_details($product) {
        $product = self::product($product);
        if (!$product) {
            return array();
        }
        $mapping = self::settings();
        $details = self::standard_details($product);
        $attribute = $mapping['attribute'];
        $origin = $product;
        $source = 'product';
        $variation_attributes = array();
        $parent_values = array();
        if ($product->is_type('variation')) {
            $variation_attributes = (array) $product->get_attributes();
            $selected = false;
            foreach ($variation_attributes as $name => $value) {
                if (self::attribute_key($name) === $attribute && is_scalar($value) && trim((string) $value) !== '') {
                    $selected = true;
                    break;
                }
            }
            $parent = self::product($product->get_parent_id());
            $parent_values = $parent ? self::product_values($parent, $attribute) : array();
            $source = $selected ? 'variation' : 'parent';
            if (!$selected) {
                $origin = $parent;
            }
        }
        if ($attribute === '' || !$origin) {
            $source = 'none';
        }
        $matches = array();
        foreach ($details['values'] as $label) {
            $key = self::value_key($label);
            $configured = array_key_exists($key, $mapping['values']) && $mapping['values'][$key] !== '';
            $matches[] = array('value' => $label, 'configured' => $configured, 'days' => $configured ? $mapping['values'][$key] : null);
        }
        $own = self::own_days($product);
        return array(
            'enabled' => $mapping['enabled'],
            'attribute' => $attribute,
            'attribute_value_source' => $source,
            'attribute_value_product_id' => $source !== 'none' ? $origin->get_id() : null,
            'native_variation_attributes' => $variation_attributes,
            'parent_values' => $parent_values,
            // Observed values remain visible when the mapping is disabled; they are not then applied.
            'observed_values' => self::product_values($product, $attribute),
            'resolved_values' => $details['values'],
            'mapping_matches' => $matches,
            'matched' => $details['matched'],
            'standard_source' => $details['matched'] ? 'attribute' : 'global',
            'standard_days' => $details['days'],
            'global_default_days' => self::global_days(),
            'effective_lead_time_source' => $own !== null ? 'product' : ($details['matched'] ? 'attribute' : 'global'),
            'effective_lead_time_days' => $own !== null ? $own : $details['days'],
            // This describes CURRENT configuration, not the unproven history of an old cache.
            'current_cache_source' => self::calculated_source($product),
        );
    }

    /**
     * Refresh only an active mapped-standard cache or a previously owned cache.
     * Unmarked legacy caches, including specific-product caches, stay untouched.
     *
     * @param WC_Product|int $product Product or ID.
     * @param object|null    $calculator Object exposing calculate_available_from_date().
     * @return string Existing date or successfully refreshed Y-m-d date.
     */
    public static function refresh_calculated_date($product, $calculator = null) {
        $product = self::product($product);
        if (!$product || $product->get_id() <= 0) {
            return '';
        }
        $id = $product->get_id();
        $existing = get_post_meta($id, '_wlm_calculated_available_date', true);
        $existing = is_scalar($existing) ? (string) $existing : '';
        $source = self::calculated_source($product);
        if (!$source['eligible']) {
            return $existing;
        }
        $marker = get_post_meta($id, self::SOURCE_META_KEY, true);
        if ($marker === $source['signature'] && self::valid_date($existing)) {
            return $existing;
        }
        if ($source['days'] === 0) {
            $date = current_time('Y-m-d');
        } else {
            if ($calculator === null && class_exists('WLM_Calculator', false)) {
                $calculator = new WLM_Calculator();
            }
            if (!is_object($calculator) || !is_callable(array($calculator, 'calculate_available_from_date'))) {
                return $existing;
            }
            $date = $calculator->calculate_available_from_date($source['days']);
        }
        if (!self::valid_date($date)) {
            return $existing;
        }
        // No save(), no manual-date/lead metadata writes, no hooks registered here.
        $written = update_post_meta($id, '_wlm_calculated_available_date', $date);
        if ($written !== false || get_post_meta($id, '_wlm_calculated_available_date', true) === $date) {
            update_post_meta($id, self::SOURCE_META_KEY, $source['signature']);
        }
        return $written !== false ? $date : (string) get_post_meta($id, '_wlm_calculated_available_date', true);
    }

    /** Stamp after Cron writes a date; never adopt unmarked legacy global caches. */
    public static function mark_calculated_source($product) {
        $id = is_object($product) && is_a($product, 'WC_Product') ? $product->get_id() : (is_scalar($product) ? (int) $product : 0);
        $mapping = self::settings();
        $owned = $id > 0 && (function_exists('metadata_exists')
            ? metadata_exists('post', $id, self::SOURCE_META_KEY)
            : get_post_meta($id, self::SOURCE_META_KEY, true) !== '');
        // Disabled legacy Cron used IDs only; do not load Woo product objects just to reject marking.
        if (!$owned && (!$mapping['enabled'] || $mapping['attribute'] === '')) {
            return false;
        }
        $product = self::product($product);
        if (!$product || $product->get_id() <= 0) {
            return false;
        }
        $source = self::calculated_source($product);
        if (!$source['eligible']) {
            return false;
        }
        return update_post_meta($product->get_id(), self::SOURCE_META_KEY, $source['signature']);
    }

    private static function empty_settings() {
        return array('enabled' => false, 'attribute' => '', 'values' => array());
    }

    private static function settings_error($field, $message) {
        return new WP_Error('wlm_attribute_lead_time_invalid', $message, array('field' => $field));
    }

    private static function lower($text) {
        return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    }

    private static function product($product) {
        if (is_int($product) || (is_string($product) && preg_match('/^[0-9]+$/D', $product))) {
            $product = (int) $product > 0 && function_exists('wc_get_product') ? wc_get_product((int) $product) : false;
        }
        return is_object($product) && is_a($product, 'WC_Product') ? $product : false;
    }

    private static function raw_values($value) {
        if (is_array($value)) {
            return $value;
        }
        return is_scalar($value) ? preg_split('/\s*[,|]\s*/u', (string) $value, -1, PREG_SPLIT_NO_EMPTY) ?: array() : array();
    }

    private static function unique_values($values) {
        $unique = array();
        foreach ($values as $value) {
            if (!is_scalar($value)) {
                continue;
            }
            $value = trim((string) $value);
            if ($value !== '') {
                $key = self::value_key($value);
                if (!isset($unique[$key])) {
                    $unique[$key] = $value;
                }
            }
        }
        return array_values($unique);
    }

    private static function global_days($settings = null) {
        // Read the existing option directly: do not instantiate Core or register hooks.
        if ($settings === null) {
            $settings = get_option('wlm_settings', array());
        }
        $days = is_array($settings) && isset($settings['default_lead_time']) ? $settings['default_lead_time'] : 0;
        return is_scalar($days) ? max(0, (int) $days) : 0;
    }

    private static function own_days($product) {
        if (!$product || $product->get_id() <= 0) {
            return null;
        }
        $days = get_post_meta($product->get_id(), '_wlm_lead_time_days', true);
        return is_scalar($days) && is_numeric($days) && $days > 0 ? (int) $days : null;
    }

    private static function calculated_source($product) {
        $settings = self::settings();
        $details = self::standard_details($product);
        $own = self::own_days($product);
        $owned = function_exists('metadata_exists')
            ? metadata_exists('post', $product->get_id(), self::SOURCE_META_KEY)
            : get_post_meta($product->get_id(), self::SOURCE_META_KEY, true) !== '';
        $days = $own !== null ? $own : $details['days'];
        $type = $own !== null ? 'product' : ($details['matched'] ? 'attribute' : 'global');
        $value_keys = array_map(array(__CLASS__, 'value_key'), $details['values']);
        sort($value_keys, SORT_STRING);
        $matches = array();
        $source_details = array($type, $days);
        if ($type === 'attribute') {
            foreach ($value_keys as $key) {
                if (isset($settings['values'][$key]) && $settings['values'][$key] !== '') {
                    $matches[$key] = $settings['values'][$key];
                }
            }
            $source_details[] = $details['attribute'];
            $source_details[] = $value_keys;
            $source_details[] = $matches;
        }
        // No timestamp: an unchanged source never moves a valid date on each request.
        $signature = 'wlm-alt-v1:' . sha1(serialize($source_details));
        return array(
            'eligible' => ($details['matched'] && $own === null) || $owned,
            'days' => $days,
            'signature' => $signature,
        );
    }

    private static function valid_date($date) {
        if (!is_string($date) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $matches)) {
            return false;
        }
        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])
            && strcmp($date, current_time('Y-m-d')) >= 0;
    }
}
