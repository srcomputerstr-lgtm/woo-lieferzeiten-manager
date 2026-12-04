<?php
/**
 * Opt-in administrator console diagnostics. No public routes or persistent debug flag.
 *
 * @package WooLieferzeitenManager
 */
if (!defined('ABSPATH')) {
    exit;
}

class WLM_Diagnostics {
    const NONCE_ACTION = 'wlm-product-diagnostics';

    public function __construct() {
        add_action('wp_ajax_wlm_diagnose_product_window', array($this, 'ajax_product_window'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_console_helper'));
    }

    public function enqueue_console_helper() {
        if (!current_user_can('manage_options') || !is_product()) {
            return;
        }
        wp_enqueue_script('wlm-diagnostics', WLM_PLUGIN_URL . 'assets/js/diagnostics.js', array(), WLM_VERSION, true);
        wp_localize_script('wlm-diagnostics', 'wlm_diagnostic_params', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(self::NONCE_ACTION),
            'version' => WLM_VERSION,
        ));
    }

    private function request_integer($key, $default, $minimum) {
        $value = isset($_POST[$key]) ? wp_unslash($_POST[$key]) : $default;
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[0-9]+$/D', (string) $value)) {
            return false;
        }
        return filter_var($value, FILTER_VALIDATE_INT, array('options' => array('min_range' => $minimum)));
    }

    public function ajax_product_window() {
        nocache_headers();
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'WLM-Diagnose ist nur für Administratoren verfügbar.'), 403);
            return;
        }
        if (!check_ajax_referer(self::NONCE_ACTION, 'nonce', false)) {
            wp_send_json_error(array('message' => 'Diagnose-Nonce ungültig oder abgelaufen. Produktseite neu laden.'), 403);
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_send_json_error(array('message' => 'Die Diagnose benötigt eine POST-Anfrage.'), 405);
            return;
        }
        $product_id = $this->request_integer('product_id', 0, 1);
        $variation_id = $this->request_integer('variation_id', 0, 0);
        $quantity = $this->request_integer('quantity', 1, 1);
        if ($product_id === false || $variation_id === false || $quantity === false) {
            wp_send_json_error(array('message' => 'Ungültige Produkt-/Varianten-ID oder Menge. Erwartet werden ganze Zahlen; Menge mindestens 1.'), 400);
            return;
        }
        $parent = wc_get_product($product_id);
        if (!$parent || $parent->is_type('variation')) {
            wp_send_json_error(array('message' => 'Hauptprodukt nicht gefunden oder als Varianten-ID übergeben.'), 404);
            return;
        }
        if ($variation_id > 0) {
            $variation = wc_get_product($variation_id);
            if (!$variation || !$variation->is_type('variation') || $variation->get_parent_id() !== $product_id) {
                wp_send_json_error(array('message' => 'Die Variante gehört nicht zum angefragten Hauptprodukt.'), 400);
                return;
            }
        }
        wp_send_json_success($this->build_report($product_id, $variation_id, $quantity));
    }

    private function metadata_snapshot($id) {
        return array(
            'lead_time_days' => get_post_meta($id, '_wlm_lead_time_days', true),
            'available_from' => get_post_meta($id, '_wlm_available_from', true),
            'calculated_available_date' => get_post_meta($id, '_wlm_calculated_available_date', true),
            'attribute_cache_marker' => get_post_meta($id, WLM_Attribute_Lead_Time::SOURCE_META_KEY, true),
        );
    }

    /** Observe possibly imported variant data without treating it as native Woo attributes. */
    private function raw_variant_attribute_data($product, $attribute) {
        $data = array('attribute_meta' => array(), 'individual_attribute_meta' => array(), 'direct_global_terms' => array());
        if (!$product->is_type('variation') || $attribute === '') {
            return $data;
        }
        foreach ((array) get_post_meta($product->get_id()) as $key => $values) {
            if (strpos($key, 'attribute_') === 0 && WLM_Attribute_Lead_Time::attribute_key(substr($key, 10)) === $attribute) {
                $data['attribute_meta'][$key] = $values;
            }
        }
        foreach ((array) get_post_meta($product->get_id(), '_product_attributes', true) as $key => $value) {
            $name = is_array($value) && isset($value['name']) ? $value['name'] : $key;
            if (WLM_Attribute_Lead_Time::attribute_key($name) === $attribute) {
                $data['individual_attribute_meta'][$key] = $value;
            }
        }
        $taxonomy = 'pa_' . $attribute;
        if (taxonomy_exists($taxonomy)) {
            $terms = wc_get_product_terms($product->get_id(), $taxonomy, array('fields' => 'names'));
            $data['direct_global_terms'] = is_wp_error($terms) ? array() : $terms;
        }
        return $data;
    }

    /** Fresh calculator: the trace cannot be hidden by a previous memoized window. */
    public function build_report($product_id, $variation_id, $quantity) {
        $product = wc_get_product($variation_id > 0 ? $variation_id : $product_id);
        $before = $this->metadata_snapshot($product->get_id());
        $attribute = WLM_Attribute_Lead_Time::diagnostic_details($product);
        $calculator = new WLM_Calculator();
        $calculator->start_availability_diagnostics();
        $window = $calculator->calculate_product_window($product_id, $variation_id, $quantity);
        $after = $this->metadata_snapshot($product->get_id());
        $signature = $attribute['current_cache_source']['signature'];
        return array(
            'version' => WLM_VERSION,
            'server_time' => current_time('mysql'),
            'timezone' => wp_timezone_string(),
            'request' => array('product_id' => $product_id, 'variation_id' => $variation_id, 'quantity' => $quantity),
            'product' => array(
                'id' => $product->get_id(),
                'parent_id' => $product->get_parent_id(),
                'sku' => $product->get_sku(),
                'stock_status' => $product->get_stock_status(),
                'stock_quantity' => $product->get_stock_quantity(),
                'manage_stock' => $product->get_manage_stock(),
                'backorders' => $product->get_backorders(),
            ),
            'attribute' => $attribute,
            'raw_variant_attribute_data' => $this->raw_variant_attribute_data($product, $attribute['attribute']),
            'metadata_before' => $before,
            'metadata_after' => $after,
            'cache_marker_matches_current_source_before' => $before['attribute_cache_marker'] === $signature,
            'cache_marker_matches_current_source_after' => $after['attribute_cache_marker'] === $signature,
            'availability_decisions' => $calculator->get_availability_diagnostics(),
            'source_labels' => array(
                'sufficient_stock' => 'Ausreichender Lagerbestand für die angefragte Menge',
                'manual_date' => 'Gültiges manuelles Verfügbarkeitsdatum',
                'calculated_date' => 'Gespeichertes berechnetes Verfügbarkeitsdatum nach normaler Cacheprüfung',
                'product_lead_time' => 'Eigene positive Lieferzeit am Produkt/der Variante',
                'standard_lead_time' => 'Aktuell aufgelöste Standard-Lieferzeit (siehe attribute.standard_source)',
                'immediate_fallback' => 'Sofort-Fallback ohne positive Lieferzeit',
            ),
            'notes' => array(
                'Attributwerte und effective_lead_time_days erklären die aktuelle Konfiguration; sie beweisen nicht die historische Entstehung eines alten berechneten Datums.',
                'lead_time_days_used ist bei einem direkt verwendeten gespeicherten Datum null; keine Tage werden aus dem Datum zurückgerechnet.',
                'Rohdaten an Varianten sind Beobachtungen und nicht automatisch vom bestehenden Resolver verwendete native WooCommerce-Attribute.',
                'Keine Diagnose-Setter: Die normale Berechnung kann wie bisher veraltete manuelle Daten bereinigen oder eigene berechnete Caches aktualisieren. Vorher-/Nachherwerte stehen im Bericht.',
            ),
            'delivery_window' => $window,
        );
    }
}
