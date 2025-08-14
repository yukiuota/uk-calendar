<?php
/**
 * Plugin Name: UK Calendar
 * Description: 投稿・カスタム投稿の編集画面に、複数日程のカレンダーと時間帯入力メタボックスを追加します。
 * Version: 1.0.0
 * Author: Y.U
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI: false
 * Text Domain: uk-calendar
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

class UK_Calendar_Plugin {
    const META_KEY = 'uk_calendar_schedule';
    const NONCE_ACTION = 'uk_calendar_meta_box';
    const NONCE_NAME = 'uk_calendar_nonce';

    public function __construct() {
        // i18n
        add_action('plugins_loaded', [$this, 'load_textdomain']);

        add_action('add_meta_boxes', [$this, 'add_meta_box']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('save_post', [$this, 'save_post_meta']);
    // Frontend
    add_action('init', [$this, 'register_shortcode']);
    add_action('wp_enqueue_scripts', [$this, 'maybe_enqueue_front_assets']);
    }

    /**
     * テキストドメインを読み込み
     */
    public function load_textdomain() {
        load_plugin_textdomain('uk-calendar', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }

    private function get_supported_post_types() {
        $types = get_post_types([
            'show_ui' => true,
        ], 'names');
        // 除外: メディアなど編集画面が特殊なもの
        $exclude = ['attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block'];
        foreach ($exclude as $ex) {
            unset($types[$ex]);
        }
        return array_values($types);
    }

    public function add_meta_box() {
        foreach ($this->get_supported_post_types() as $post_type) {
            add_meta_box(
                'uk_calendar_metabox',
                __('スケジュールカレンダー', 'uk-calendar'),
                [$this, 'render_meta_box'],
                $post_type,
                'normal', // メインカラムに設置
                'high'    // 上部に表示されやすく
            );
        }
    }

    public function render_meta_box($post) {
        wp_nonce_field(self::NONCE_ACTION, self::NONCE_NAME);
        $raw = get_post_meta($post->ID, self::META_KEY, true);
        $value = is_string($raw) && !empty($raw) ? $raw : '';
        echo '<div id="uk-calendar-root"></div>';
        echo '<input type="hidden" name="' . esc_attr(self::META_KEY) . '" id="uk-calendar-data" value="' . esc_attr($value) . '" />';
        echo '<p class="description">' . esc_html__('カレンダーで日付を選択し、「時間帯を追加」で開始・終了時刻を設定します。', 'uk-calendar') . '</p>';
    }

    public function enqueue_admin_assets($hook_suffix) {
        // 投稿・固定ページ・カスタム投稿の新規/編集画面のみ
        if (!in_array($hook_suffix, ['post.php', 'post-new.php'], true)) {
            return;
        }
        $screen = get_current_screen();
        if (!$screen || !in_array($screen->post_type, $this->get_supported_post_types(), true)) {
            return;
        }

        // Flatpickr（CDN）
        wp_enqueue_style(
            'flatpickr',
            'https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css',
            [],
            '4.6.13'
        );
        wp_enqueue_script(
            'flatpickr',
            'https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js',
            [],
            '4.6.13',
            true
        );
        wp_enqueue_script(
            'flatpickr-ja',
            'https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/l10n/ja.js',
            ['flatpickr'],
            '4.6.13',
            true
        );

    // プラグインのCSS/JS
    $base_url  = plugin_dir_url(__FILE__);
    $base_path = plugin_dir_path(__FILE__);
    $admin_css_ver = @filemtime($base_path . 'assets/admin.css');
    $admin_js_ver  = @filemtime($base_path . 'assets/admin.js');
        wp_enqueue_style(
            'uk-calendar-admin',
            $base_url . 'assets/admin.css',
            ['flatpickr'],
            $admin_css_ver ? (string) $admin_css_ver : '1.0.0'
        );
        wp_enqueue_script(
            'uk-calendar-admin',
            $base_url . 'assets/admin.js',
            ['flatpickr', 'flatpickr-ja'],
            $admin_js_ver ? (string) $admin_js_ver : '1.0.0',
            true
        );

        // 既存値をJSへ（編集画面での post_id 取得を堅牢に）
        $post_id = 0;
        if ('post' === $screen->base) {
            global $post;
            if ($post && isset($post->ID)) {
                $post_id = (int) $post->ID;
            } elseif (isset($_GET['post'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $post_id = (int) $_GET['post']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            }
        }

        $saved = $post_id ? get_post_meta($post_id, self::META_KEY, true) : '';
        $decoded = [];
        if (is_string($saved) && !empty($saved)) {
            $try = json_decode($saved, true);
            if (is_array($try)) {
                $decoded = $try;
            }
        }
        wp_localize_script('uk-calendar-admin', 'UKC_DATA', [
            'saved' => $decoded,
            'i18n' => [
                'addSlot' => __('時間帯を追加', 'uk-calendar'),
                'remove' => __('削除', 'uk-calendar'),
                'start' => __('開始', 'uk-calendar'),
                'end' => __('終了', 'uk-calendar'),
            ],
        ]);
    }

    public function save_post_meta($post_id) {
        // 自動保存、権限、nonce
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) return;
    // Nonceはサニタイズせずに検証（値が変化すると失敗するため）
    if (!isset($_POST[self::NONCE_NAME]) || !wp_verify_nonce(wp_unslash($_POST[self::NONCE_NAME]), self::NONCE_ACTION)) return;

        $post_type = get_post_type($post_id);
        if (!current_user_can('edit_post', $post_id)) return;
        if (!in_array($post_type, $this->get_supported_post_types(), true)) return;

        if (!isset($_POST[self::META_KEY])) {
            delete_post_meta($post_id, self::META_KEY);
            return;
        }

        $raw = wp_unslash($_POST[self::META_KEY]);
        if (!is_string($raw) || $raw === '') {
            delete_post_meta($post_id, self::META_KEY);
            return;
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return; // 不正なJSONは無視
        }

        $clean = [];
        foreach ($data as $entry) {
            if (!is_array($entry) || empty($entry['date'])) continue;
            $date = sanitize_text_field($entry['date']);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;

            $slots_in = isset($entry['slots']) && is_array($entry['slots']) ? $entry['slots'] : [];
            $slots_out = [];
            foreach ($slots_in as $slot) {
                if (!is_array($slot)) continue;
                $start = isset($slot['start']) ? sanitize_text_field($slot['start']) : '';
                $end = isset($slot['end']) ? sanitize_text_field($slot['end']) : '';
                if (!preg_match('/^\d{2}:\d{2}$/', $start)) continue;
                if (!preg_match('/^\d{2}:\d{2}$/', $end)) continue;
                $slots_out[] = [
                    'start' => $start,
                    'end' => $end,
                ];
            }
            $clean[] = [
                'date' => $date,
                'slots' => $slots_out,
            ];
        }

        if (empty($clean)) {
            delete_post_meta($post_id, self::META_KEY);
        } else {
            update_post_meta($post_id, self::META_KEY, wp_json_encode($clean));
        }
    }

    /* ===== Frontend 出力 ===== */
    public function register_shortcode() {
        add_shortcode('uk_calendar', [$this, 'shortcode_render']);
    }

    public function shortcode_render($atts = []) {
        $atts = shortcode_atts([
            'post_id' => 0,
        ], $atts, 'uk_calendar');

        $post_id = absint($atts['post_id']);
        if ($post_id <= 0) {
            $post_id = get_the_ID();
        }
        if (!$post_id) return '';

        return self::render_for_post($post_id);
    }

    public function maybe_enqueue_front_assets() {
        if (is_admin()) return;
        if (!is_singular()) return;
        $post_id = get_the_ID();
        if (!$post_id) return;
        $has = get_post_meta($post_id, self::META_KEY, true);
        if (!$has) return;

        $base_url  = plugin_dir_url(__FILE__);
        $base_path = plugin_dir_path(__FILE__);
        $front_css_ver = @filemtime($base_path . 'assets/frontend.css');
        wp_enqueue_style(
            'uk-calendar-frontend',
            $base_url . 'assets/frontend.css',
            [],
            $front_css_ver ? (string) $front_css_ver : '1.0.0'
        );
    }

    public static function render_for_post($post_id) {
        $saved = get_post_meta($post_id, self::META_KEY, true);
        if (!is_string($saved) || $saved === '') return '';
        $data = json_decode($saved, true);
        if (!is_array($data) || empty($data)) return '';

        $wday_ja = ['日','月','火','水','木','金','土'];

        ob_start();
        echo '<div class="uk-calendar">';
        echo '<ul class="uk-calendar__list">';
        foreach ($data as $row) {
            if (empty($row['date'])) continue;
            $date = sanitize_text_field($row['date']);
            $ts = strtotime($date);
            if ($ts === false) continue;
            $dow = (int) date('w', $ts);
            $wlabel = $wday_ja[$dow] ?? '';
            $cls = ($dow === 0) ? 'uk-calendar__sun' : (($dow === 6) ? 'uk-calendar__sat' : '');

            echo '<li class="uk-calendar__item">';
            echo '<div class="uk-calendar__date ' . esc_attr($cls) . '">'
                . esc_html(date_i18n('Y年n月j日', $ts))
                . '（' . esc_html($wlabel) . '）'
                . '</div>';
            echo '<div class="uk-calendar__slots">';
            $slots = isset($row['slots']) && is_array($row['slots']) ? $row['slots'] : [];
            if (empty($slots)) {
                echo '<span class="uk-calendar__slot-empty">' . esc_html__('時間帯なし', 'uk-calendar') . '</span>';
            } else {
                echo '<ul class="uk-calendar__slots-list">';
                foreach ($slots as $slot) {
                    $s = isset($slot['start']) ? sanitize_text_field($slot['start']) : '';
                    $e = isset($slot['end']) ? sanitize_text_field($slot['end']) : '';
                    if ($s === '' && $e === '') continue;
                    echo '<li class="uk-calendar__slot">' . esc_html($s) . ' - ' . esc_html($e) . '</li>';
                }
                echo '</ul>';
            }
            echo '</div>';
            echo '</li>';
        }
        echo '</ul>';
        echo '</div>';

        return (string) ob_get_clean();
    }
}

new UK_Calendar_Plugin();

// テンプレートタグ: テーマから echo uk_calendar_render(); で利用
if (!function_exists('uk_calendar_render')) {
    function uk_calendar_render($post_id = 0) {
        if ($post_id <= 0) {
            $post_id = get_the_ID();
        }
        return UK_Calendar_Plugin::render_for_post((int) $post_id);
    }
}
