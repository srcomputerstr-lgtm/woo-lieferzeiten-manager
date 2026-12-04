<?php
/**
 * Opt-in attribute defaults: admin UI and a batched, parent-product catalog.
 *
 * @package WooLieferzeitenManager
 */
if (!defined('ABSPATH')) {
    exit;
}

class WLM_Attribute_Lead_Time_Admin {
    public function __construct() {
        add_action('wp_ajax_wlm_attribute_lead_time_catalog', array($this, 'ajax_catalog'));
    }

    /** Called by WLM_Admin; deliberately independent of the shared admin JS. */
    public static function enqueue() {
        wp_enqueue_script(
            'wlm-attribute-lead-time',
            WLM_PLUGIN_URL . 'admin/js/attribute-lead-time.js',
            array('jquery'),
            WLM_VERSION,
            true
        );
        wp_localize_script('wlm-attribute-lead-time', 'wlmAttributeLeadTimeAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wlm-admin-nonce'),
        ));
    }

    /** No catalog/product queries during page rendering. */
    public static function render() {
        $config = WLM_Attribute_Lead_Time::settings();
        ?>
        <tr>
            <th scope="row"><?php esc_html_e('Attributabhängige Standard-Lieferzeit', 'woo-lieferzeiten-manager'); ?></th>
            <td>
                <div id="wlm-attribute-lead-time" data-config="<?php echo esc_attr(wp_json_encode($config)); ?>">
                    <label for="wlm-attribute-lead-time-enabled">
                        <input type="checkbox" id="wlm-attribute-lead-time-enabled" <?php checked(!empty($config['enabled'])); ?>>
                        <?php esc_html_e('Attributabhängige Standard-Lieferzeit aktivieren (optional)', 'woo-lieferzeiten-manager'); ?>
                    </label>
                    <p class="description"><?php esc_html_e('Deaktiviert bleibt die bisherige Lieferzeitberechnung unverändert. Die Attributauswahl und Zuordnungen bleiben beim Deaktivieren erhalten.', 'woo-lieferzeiten-manager'); ?></p>
                    <p>
                        <label for="wlm-attribute-lead-time-attribute"><?php esc_html_e('Produktattribut', 'woo-lieferzeiten-manager'); ?></label><br>
                        <select id="wlm-attribute-lead-time-attribute" disabled aria-describedby="wlm-attribute-lead-time-definition">
                            <option value=""><?php esc_html_e('Attribut auswählen', 'woo-lieferzeiten-manager'); ?></option>
                        </select>
                        <button type="button" class="button" id="wlm-attribute-lead-time-retry" hidden><?php esc_html_e('Erneut laden', 'woo-lieferzeiten-manager'); ?></button>
                    </p>
                    <p id="wlm-attribute-lead-time-status" role="status" aria-live="polite"><?php esc_html_e('Attributkatalog wird geladen …', 'woo-lieferzeiten-manager'); ?></p>
                    <p id="wlm-attribute-lead-time-warning" class="description" hidden></p>
                    <table class="widefat striped" id="wlm-attribute-lead-time-values">
                        <thead><tr>
                            <th scope="col"><?php esc_html_e('Wert', 'woo-lieferzeiten-manager'); ?></th>
                            <th scope="col"><?php esc_html_e('Anzahl Produkte', 'woo-lieferzeiten-manager'); ?></th>
                            <th scope="col"><?php esc_html_e('Standard-Lieferzeit (Werktage)', 'woo-lieferzeiten-manager'); ?></th>
                        </tr></thead>
                        <tbody></tbody>
                    </table>
                    <p id="wlm-attribute-lead-time-counts" class="description"></p>
                    <p id="wlm-attribute-lead-time-definition" class="description"><?php esc_html_e('Gezählt werden ausschließlich veröffentlichte Hauptprodukte, je Wert höchstens einmal. Veröffentlichte Varianten ergänzen die Werte ihres Hauptprodukts, werden aber nicht als zusätzliche Produkte gezählt. Ein Hauptprodukt mit mehreren Werten kann in mehreren Zeilen erscheinen. Ohne Attribut/Attributwert bedeutet: weder Hauptprodukt noch veröffentlichte Varianten besitzen einen Wert des ausgewählten Attributs. Unbenutzte globale Attributwerte erscheinen mit Anzahl 0.', 'woo-lieferzeiten-manager'); ?></p>
                    <p class="description"><?php esc_html_e('Eine positive produktspezifische Lieferzeit hat Vorrang. Leer verwendet die oben eingestellte globale Standard-Lieferzeit; 0 ist eine ausdrückliche Zuordnung von 0 Werktagen und nicht leer. Bei mehreren passenden Attributwerten gilt die längste Zuordnung. Globale und lokale Attribute mit gleichem logischem Namen werden zusammengeführt.', 'woo-lieferzeiten-manager'); ?></p>
                    <p class="description"><?php esc_html_e('Beim Wechsel des Attributs werden noch nicht gespeicherte Eingaben je Attribut vorübergehend erhalten. Gespeichert wird ausschließlich das aktuell ausgewählte Attribut; dessen Zuordnungen werden nicht auf ein anderes Attribut übertragen.', 'woo-lieferzeiten-manager'); ?></p>
                </div>
            </td>
        </tr>
        <?php
    }

    /** Validate BEFORE any option writes; only merge maps of the same attribute. */
    public static function prepare_settings($raw) {
        if (!is_array($raw) || !array_key_exists('enabled', $raw)
            || !isset($raw['attribute']) || !is_string($raw['attribute'])
            || !isset($raw['values']) || !is_array($raw['values'])) {
            return new WP_Error('wlm_attribute_lead_time_payload', __('Ungültige Attribut-Lieferzeiten. Bisherige Einstellungen bleiben erhalten.', 'woo-lieferzeiten-manager'));
        }
        $normalized = WLM_Attribute_Lead_Time::normalize_settings($raw);
        if (is_wp_error($normalized)) {
            return $normalized;
        }
        $existing = WLM_Attribute_Lead_Time::settings();
        if ($normalized['attribute'] === $existing['attribute']) {
            // Omitted old keys survive; an explicit blank replaces that exact key.
            $normalized['values'] = array_merge($existing['values'], $normalized['values']);
        }
        return WLM_Attribute_Lead_Time::normalize_settings($normalized);
    }

    public function ajax_catalog() {
        check_ajax_referer('wlm-admin-nonce', 'nonce');
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(__('Keine Berechtigung.', 'woo-lieferzeiten-manager'), 403);
            return;
        }
        if (isset($_POST['attribute']) && !is_string($_POST['attribute'])) {
            wp_send_json_error(__('Ungültiges Attribut.', 'woo-lieferzeiten-manager'), 400);
            return;
        }
        $selected = isset($_POST['attribute'])
            ? WLM_Attribute_Lead_Time::attribute_key(wp_unslash($_POST['attribute']))
            : WLM_Attribute_Lead_Time::settings()['attribute'];
        $catalog = $this->catalog($selected);
        if (is_wp_error($catalog)) {
            wp_send_json_error($catalog->get_error_message(), 500);
            return;
        }
        wp_send_json_success($catalog);
    }

    private static function labels($raw) {
        if (!is_string($raw) && !is_numeric($raw)) {
            return array();
        }
        // WC_Product_Attribute::get_options() uses this native parser. Preserve a
        // comma inside a native option label, exactly like product_values().
        $labels = function_exists('wc_get_text_attributes')
            ? wc_get_text_attributes((string) $raw)
            : preg_split('/\s*\|\s*/u', (string) $raw);
        if (!is_array($labels)) {
            return array();
        }
        return array_values(array_filter(array_map('trim', $labels), function($label) {
            return $label !== '';
        }));
    }

    private static function add_attribute(&$attributes, $name, $label, $origin) {
        $key = WLM_Attribute_Lead_Time::attribute_key($name);
        if ($key === '') {
            return;
        }
        if (!isset($attributes[$key])) {
            $attributes[$key] = array('slug' => $key, 'label' => (string) $label, 'origins' => array());
        }
        if (!in_array($origin, $attributes[$key]['origins'], true)) {
            $attributes[$key]['origins'][] = $origin;
        }
    }

    private static function add_value(&$rows, &$products_with_value, $label, $parent_id = 0) {
        if (trim((string) $label) === '') {
            return;
        }
        $key = WLM_Attribute_Lead_Time::value_key($label);
        if (!isset($rows[$key])) {
            $rows[$key] = array('key' => $key, 'label' => (string) $label, 'products' => array());
        }
        if ($parent_id > 0) {
            $rows[$key]['products'][(int) $parent_id] = true;
            $products_with_value[(int) $parent_id] = true;
        }
    }

    /**
     * Fixed number of batched SQL queries, never wc_get_product()/term.count per cell.
     * Parent IDs are sets, so global/local/variation collisions cannot double count.
     */
    public function catalog($selected) {
        global $wpdb;
        $selected = WLM_Attribute_Lead_Time::attribute_key($selected);
        $saved = WLM_Attribute_Lead_Time::settings();
        $attributes = array();
        $taxonomies = array();
        foreach (wc_get_attribute_taxonomies() as $attribute) {
            $taxonomy = wc_attribute_taxonomy_name($attribute->attribute_name);
            $key = WLM_Attribute_Lead_Time::attribute_key($taxonomy);
            self::add_attribute($attributes, $taxonomy, $attribute->attribute_label ?: $attribute->attribute_name, 'global');
            if (taxonomy_exists($taxonomy)) {
                $taxonomies[$taxonomy] = $key;
            }
        }

        $parent_rows = $wpdb->get_results(
            "SELECT p.ID AS parent_id, pm.meta_value FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_product_attributes'
             WHERE p.post_type = 'product' AND p.post_status = 'publish'", ARRAY_A
        );
        if ($wpdb->last_error) {
            return new WP_Error('wlm_attribute_catalog_sql', __('Der Produktattributkatalog konnte nicht geladen werden.', 'woo-lieferzeiten-manager'));
        }
        $parent_ids = array();
        $parent_attributes = array();
        foreach ($parent_rows as $record) {
            $parent_id = (int) $record['parent_id'];
            $parent_ids[$parent_id] = true;
            $meta = maybe_unserialize($record['meta_value']);
            if (!is_array($meta)) {
                continue;
            }
            foreach ($meta as $meta_key => $attribute) {
                if (!is_array($attribute)) {
                    continue;
                }
                $name = isset($attribute['name']) && is_string($attribute['name']) ? $attribute['name'] : (string) $meta_key;
                $logical = WLM_Attribute_Lead_Time::attribute_key($name);
                if (empty($attribute['is_taxonomy'])) {
                    self::add_attribute($attributes, $name, $name, 'local');
                    if ($logical === $selected) {
                        $parent_attributes[] = array($parent_id, isset($attribute['value']) ? $attribute['value'] : '');
                    }
                }
            }
        }

        $unknown = $selected !== '' && !isset($attributes[$selected]);
        if ($unknown) {
            self::add_attribute($attributes, $selected, $selected, 'saved');
        }
        // A missing saved attribute remains selectable even after browsing another one.
        if ($saved['attribute'] !== '' && !isset($attributes[$saved['attribute']])) {
            self::add_attribute($attributes, $saved['attribute'], $saved['attribute'], 'saved');
        }
        uasort($attributes, function($a, $b) {
            return strnatcasecmp($a['label'], $b['label']);
        });
        $rows = array();
        $products_with_value = array();
        $term_labels = array();
        $selected_taxonomies = array_keys(array_filter($taxonomies, function($logical) use ($selected) {
            return $logical === $selected;
        }));
        if (!empty($selected_taxonomies)) {
            $terms = get_terms(array('taxonomy' => $selected_taxonomies, 'hide_empty' => false));
            if (is_wp_error($terms)) {
                return $terms;
            }
            foreach ($terms as $term) {
                $term_labels[$term->taxonomy][$term->slug] = $term->name;
                self::add_value($rows, $products_with_value, $term->name);
            }
            $placeholders = implode(', ', array_fill(0, count($selected_taxonomies), '%s'));
            $global_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT DISTINCT p.ID AS parent_id, t.name FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
                 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                 INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
                 WHERE p.post_type = 'product' AND p.post_status = 'publish' AND tt.taxonomy IN ($placeholders)",
                $selected_taxonomies
            ), ARRAY_A);
            if ($wpdb->last_error) {
                return new WP_Error('wlm_attribute_catalog_sql', __('Globale Attributwerte konnten nicht geladen werden.', 'woo-lieferzeiten-manager'));
            }
            foreach ($global_rows as $record) {
                self::add_value($rows, $products_with_value, $record['name'], (int) $record['parent_id']);
            }
        }
        foreach ($parent_attributes as $attribute) {
            foreach (self::labels($attribute[1]) as $label) {
                self::add_value($rows, $products_with_value, $label, $attribute[0]);
            }
        }

        if ($selected !== '') {
            // WC_Product_Variation reads native attribute_* selections only.
            $variant_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT p.ID AS parent_id, pm.meta_key, pm.meta_value FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->posts} v ON v.post_parent = p.ID AND v.post_type = 'product_variation' AND v.post_status = 'publish'
                 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = v.ID
                 WHERE p.post_type = 'product' AND p.post_status = 'publish'
                   AND pm.meta_key LIKE %s",
                $wpdb->esc_like('attribute_') . '%'
            ), ARRAY_A);
            if ($wpdb->last_error) {
                return new WP_Error('wlm_attribute_catalog_sql', __('Variantenwerte konnten nicht geladen werden.', 'woo-lieferzeiten-manager'));
            }
            foreach ($variant_rows as $record) {
                $values = array();
                $name = substr($record['meta_key'], strlen('attribute_'));
                if (WLM_Attribute_Lead_Time::attribute_key($name) !== $selected || trim($record['meta_value']) === '') {
                    continue;
                }
                if (isset($taxonomies[$name])) {
                    $slug = sanitize_title($record['meta_value']);
                    // Resolver ignores an unresolved taxonomy slug, not a human label.
                    if (isset($term_labels[$name][$slug])) {
                        $values[] = $term_labels[$name][$slug];
                    }
                } elseif (strpos($name, 'pa_') === 0) {
                    continue;
                } else {
                    // A native variation selection is ONE label, not an option list.
                    $values[] = trim($record['meta_value']);
                }
                foreach ($values as $label) {
                    self::add_value($rows, $products_with_value, $label, (int) $record['parent_id']);
                }
            }
        }

        $saved_values = $selected === $saved['attribute'] ? $saved['values'] : array();
        foreach ($saved_values as $key => $days) {
            if (!isset($rows[$key])) {
                $rows[$key] = array('key' => $key, 'label' => sprintf(__('Gespeicherter Wert (nicht mehr im Katalog): %s', 'woo-lieferzeiten-manager'), $key), 'products' => array(), 'orphaned' => true);
            }
        }
        uasort($rows, function($a, $b) {
            return strnatcasecmp($a['label'], $b['label']);
        });
        $result_rows = array();
        foreach ($rows as $key => $row) {
            $result_rows[] = array(
                'key' => $key,
                'label' => $row['label'],
                'count' => count($row['products']),
                'days' => array_key_exists($key, $saved_values) ? $saved_values[$key] : '',
                'orphaned' => !empty($row['orphaned']),
            );
        }
        return array(
            'attributes' => array_values($attributes),
            'selected_attribute' => $selected,
            'rows' => $result_rows,
            'missing_count' => count($parent_ids) - count($products_with_value),
            'total_count' => count($parent_ids),
            'unknown_attribute' => $unknown,
            'warning' => $unknown ? __('Das ausgewählte Attribut ist im aktuellen Produktkatalog nicht bekannt. Die Auswahl und gespeicherten Zuordnungen bleiben erhalten.', 'woo-lieferzeiten-manager') : '',
        );
    }
}
