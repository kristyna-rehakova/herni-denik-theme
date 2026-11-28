<?php
/**
 * Soukromý itinerář cesty (stránka „Cesta").
 * Vidí ho jen majitel itineráře a účty, které si sám zaškrtne. Ostatním přihlášeným
 * se odkaz v hlavičce neukáže a přímá adresa vrátí „stránka nenalezena".
 * Položky: program po dnech, tipy na výlety, ubytování a rezervace; vše jde dát na mapu.
 */
if (!defined('ABSPATH')) exit;

/* ---------------- typ obsahu + stránka ---------------- */
add_action('init', function () {
    register_post_type('hd_trip', [
        'label'               => 'Itinerář',
        'public'              => false,
        'show_ui'             => false,
        'show_in_rest'        => false,
        'exclude_from_search' => true,
        'supports'            => ['title', 'author'],
    ]);
});

add_action('init', function () {
    $existing = (int) get_option('hd_trip_page_id');
    if ($existing && get_post_status($existing) === 'publish') return;
    $id = wp_insert_post([
        'post_type'    => 'page',
        'post_title'   => 'Cesta',
        'post_name'    => 'cesta',
        'post_status'  => 'publish',
        'post_content' => '',
    ]);
    if ($id && !is_wp_error($id)) {
        update_post_meta($id, '_wp_page_template', 'page-cesta.php');
        update_option('hd_trip_page_id', $id);
    }
});

function hd_trip_url() {
    $id = (int) get_option('hd_trip_page_id');
    return $id ? get_permalink($id) : home_url('/');
}

/* ---------------- přístup ---------------- */
function hd_trip_owner_id() { return (int) get_option('hd_trip_owner'); }

function hd_trip_is_owner() {
    $o = hd_trip_owner_id();
    return $o && is_user_logged_in() && get_current_user_id() === $o;
}

function hd_trip_allowed_ids() {
    $a = get_option('hd_trip_users');
    return is_array($a) ? array_map('intval', $a) : [];
}

/** Smí přihlášený itinerář vidět a upravovat? (majitel + zaškrtnuté účty) */
function hd_trip_can_view() {
    if (!is_user_logged_in()) return false;
    if (hd_trip_is_owner()) return true;
    return hd_trip_owner_id() && in_array(get_current_user_id(), hd_trip_allowed_ids(), true);
}

/** Dokud itinerář nemá majitele, může si ho založit správce. */
function hd_trip_can_claim() { return !hd_trip_owner_id() && hd_can_manage(); }

/** Komukoli jinému se stránka tváří, že neexistuje. */
add_action('template_redirect', function () {
    $pid = (int) get_option('hd_trip_page_id');
    if (!$pid || !is_page($pid)) return;
    nocache_headers();
    if (hd_trip_can_view() || hd_trip_can_claim()) return;
    global $wp_query;
    $wp_query->set_404();
    $wp_query->posts = [];
    $wp_query->post_count = 0;
    $wp_query->post = null;
    status_header(404);
}, 20);

/** Jsme na stránce Cesta a přihlášený ji smí vidět? (přepíná hlavičku a vzhled) */
function hd_trip_is_page() {
    $pid = (int) get_option('hd_trip_page_id');
    return $pid && is_page($pid) && (hd_trip_can_view() || hd_trip_can_claim());
}

add_filter('body_class', function ($classes) {
    if (hd_trip_is_page()) $classes[] = 'is-trip';
    return $classes;
});

/** Titulek záložky prohlížeče: jen název cesty, bez jména herního deníku. */
add_filter('document_title_parts', function ($parts) {
    if (!hd_trip_is_page()) return $parts;
    return ['title' => hd_trip_can_view() ? hd_trip_name() : 'Cesta', 'site' => 'Cestovní deník'];
});

/** Přepínač Deník / Cesta v hlavičce – vidí ho jen ten, kdo smí do itineráře. */
function hd_trip_switcher($trip_mode) {
    if (!hd_trip_can_view() && !hd_trip_can_claim()) return;
    ?>
    <span class="mode-switch" role="group" aria-label="Přepnout mezi deníkem a cestou">
      <a href="<?php echo esc_url(home_url('/')); ?>" class="<?php echo $trip_mode ? '' : 'is-on'; ?>" <?php echo $trip_mode ? '' : 'aria-current="page"'; ?>>🎲 Deník</a>
      <a href="<?php echo esc_url(hd_trip_url()); ?>" class="<?php echo $trip_mode ? 'is-on' : ''; ?>" <?php echo $trip_mode ? 'aria-current="page"' : ''; ?>>✈️ Cesta</a>
    </span>
    <?php
}

/** Stránku „Cesta" nenabízej ve vyhledávání. */
add_action('pre_get_posts', function ($q) {
    if (is_admin() || !$q->is_main_query() || !$q->is_search()) return;
    $pid = (int) get_option('hd_trip_page_id');
    if ($pid) $q->set('post__not_in', array_merge((array) $q->get('post__not_in'), [$pid]));
});

/* ---------------- číselníky ---------------- */
function hd_trip_types() {
    return ['plan' => 'Program', 'tip' => 'Tip na výlet', 'stay' => 'Ubytování / rezervace'];
}

function hd_trip_kinds() {
    return [
        'let'   => ['✈️', 'Let'],
        'vlak'  => ['🚆', 'Vlak / přesun'],
        'hotel' => ['🏨', 'Ubytování'],
        'vstup' => ['🎟️', 'Vstupenka / rezervace'],
        'jidlo' => ['🍜', 'Jídlo'],
        'misto' => ['📍', 'Místo / výlet'],
        'jine'  => ['📝', 'Jiné'],
    ];
}

function hd_trip_statuses() {
    return ['napad' => ['💡', 'Nápad'], 'plan' => ['🗓️', 'Naplánováno'], 'hotovo' => ['✅', 'Hotovo']];
}

function hd_trip_fields() {
    return ['type', 'kind', 'date', 'time', 'date_end', 'time_end', 'place', 'url', 'note', 'code', 'status', 'lat', 'lng'];
}

/* ---------------- nastavení cesty ---------------- */
function hd_trip_name()  { $n = (string) get_option('hd_trip_name');  return $n !== '' ? $n : 'Moje cesta'; }
function hd_trip_start() { $d = (string) get_option('hd_trip_start'); return hd_trip_valid_date($d) ? $d : current_time('Y-m-d'); }
function hd_trip_end() {
    $d = (string) get_option('hd_trip_end');
    return hd_trip_valid_date($d) ? $d : gmdate('Y-m-d', strtotime(hd_trip_start() . ' +13 day UTC'));
}

/* ---------------- pomocné ---------------- */
function hd_trip_valid_date($d) {
    if (!is_string($d) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)) return false;
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

function hd_trip_valid_time($t) {
    return is_string($t) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
}

/** „so 26. 12." */
function hd_trip_fmt_date($d, $with_year = false) {
    if (!hd_trip_valid_date($d)) return '';
    $dt = new DateTime($d, new DateTimeZone('UTC'));
    $days = ['ne', 'po', 'út', 'st', 'čt', 'pá', 'so'];
    return $days[(int) $dt->format('w')] . ' ' . $dt->format('j. n.') . ($with_year ? ' ' . $dt->format('Y') : '');
}

/** „9:35" místo „09:35" */
function hd_trip_fmt_time($t) {
    return hd_trip_valid_time($t) ? ((int) substr($t, 0, 2)) . substr($t, 2) : '';
}

function hd_trip_days_between($a, $b) {
    $da = new DateTime($a, new DateTimeZone('UTC'));
    $db = new DateTime($b, new DateTimeZone('UTC'));
    return (int) round(($db->getTimestamp() - $da->getTimestamp()) / 86400);
}

/**
 * Souřadnice z textu: „50.0875, 14.4213" nebo dlouhý odkaz z Google Map.
 * Vrací [lat, lng] nebo null.
 */
function hd_trip_parse_coords($s) {
    $s = trim((string) $s);
    if ($s === '') return null;
    $pairs = [
        '/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/',
        '/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/',
        '/[?&](?:q|ll|query|destination)=(-?\d+(?:\.\d+)?)(?:,|%2C)(-?\d+(?:\.\d+)?)/i',
        '/^(-?\d+(?:\.\d+)?)\s*[,; ]\s*(-?\d+(?:\.\d+)?)$/',
    ];
    foreach ($pairs as $re) {
        if (preg_match($re, $s, $m)) {
            $lat = (float) $m[1]; $lng = (float) $m[2];
            if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) return [$lat, $lng];
        }
    }
    return null;
}

/** Všechny položky itineráře jako pole. */
function hd_trip_items() {
    static $cache = null;
    if ($cache !== null) return $cache;
    $posts = get_posts(['post_type' => 'hd_trip', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC']);
    $cache = [];
    foreach ($posts as $p) {
        $it = ['id' => $p->ID, 'title' => $p->post_title];
        foreach (hd_trip_fields() as $f) $it[$f] = (string) get_post_meta($p->ID, 'ht_' . $f, true);
        if (!isset(hd_trip_types()[$it['type']])) $it['type'] = 'plan';
        if (!isset(hd_trip_kinds()[$it['kind']])) $it['kind'] = 'jine';
        if (!isset(hd_trip_statuses()[$it['status']])) $it['status'] = 'napad';
        $cache[] = $it;
    }
    return $cache;
}

function hd_trip_icon($it) { return hd_trip_kinds()[$it['kind']][0]; }

/** Řazení podle data a času (položky bez času až na konec dne). */
function hd_trip_sort(&$items) {
    usort($items, function ($a, $b) {
        $ka = ($a['date'] ?: '9999-99-99') . ' ' . ($a['time'] ?: '99:99') . ' ' . str_pad((string) $a['id'], 9, '0', STR_PAD_LEFT);
        $kb = ($b['date'] ?: '9999-99-99') . ' ' . ($b['time'] ?: '99:99') . ' ' . str_pad((string) $b['id'], 9, '0', STR_PAD_LEFT);
        return strcmp($ka, $kb);
    });
}

function hd_trip_action_url($action, $id) {
    return wp_nonce_url(admin_url('admin-post.php?action=' . $action . '&id=' . (int) $id), $action . '_' . (int) $id);
}

function hd_trip_back($flash, $hash = '') {
    wp_safe_redirect(add_query_arg('hd_trip', $flash, hd_trip_url()) . ($hash ? '#' . $hash : ''));
    exit;
}

function hd_trip_tab_for($type) {
    return $type === 'tip' ? 'tipy' : ($type === 'stay' ? 'ubytovani' : 'program');
}

/* ---------------- uložení položky ---------------- */
function hd_trip_write_item($id, $title, $data) {
    $args = ['post_type' => 'hd_trip', 'post_status' => 'publish', 'post_title' => $title];
    if ($id) { $args['ID'] = $id; $pid = wp_update_post($args, true); }
    else     { $args['post_author'] = get_current_user_id(); $pid = wp_insert_post($args, true); }
    if (is_wp_error($pid) || !$pid) return 0;
    foreach (hd_trip_fields() as $f) {
        $v = isset($data[$f]) ? (string) $data[$f] : '';
        if ($v === '') delete_post_meta($pid, 'ht_' . $f);
        else update_post_meta($pid, 'ht_' . $f, $v);
    }
    return (int) $pid;
}

function hd_trip_handle_save() {
    if (!hd_trip_can_view()) wp_die('Nemáš oprávnění.');
    if (empty($_POST['hd_trip_nonce']) || !wp_verify_nonce($_POST['hd_trip_nonce'], 'hd_trip_save')) wp_die('Neplatný požadavek.');

    $id = intval($_POST['id'] ?? 0);
    if ($id && get_post_type($id) !== 'hd_trip') wp_die('Položka neexistuje.');

    $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
    if ($title === '') hd_trip_back('empty', 'pridat');

    $type = sanitize_key($_POST['type'] ?? 'plan');
    if (!isset(hd_trip_types()[$type])) $type = 'plan';
    $kind = sanitize_key($_POST['kind'] ?? 'jine');
    if (!isset(hd_trip_kinds()[$kind])) $kind = 'jine';
    $status = sanitize_key($_POST['status'] ?? 'napad');
    if (!isset(hd_trip_statuses()[$status])) $status = 'napad';

    $d = [
        'type'   => $type,
        'kind'   => $kind,
        'status' => $type === 'tip' ? $status : '',
        'place'  => sanitize_text_field(wp_unslash($_POST['place'] ?? '')),
        'url'    => esc_url_raw(trim(wp_unslash($_POST['url'] ?? '')), ['http', 'https']),
        'note'   => sanitize_textarea_field(wp_unslash($_POST['note'] ?? '')),
        'code'   => sanitize_text_field(wp_unslash($_POST['code'] ?? '')),
    ];
    foreach (['date', 'date_end'] as $k) {
        $v = sanitize_text_field(wp_unslash($_POST[$k] ?? ''));
        $d[$k] = hd_trip_valid_date($v) ? $v : '';
    }
    foreach (['time', 'time_end'] as $k) {
        $v = sanitize_text_field(wp_unslash($_POST[$k] ?? ''));
        $d[$k] = hd_trip_valid_time($v) ? $v : '';
    }
    if ($d['date_end'] && $d['date'] && $d['date_end'] < $d['date']) $d['date_end'] = '';

    $coords_raw = sanitize_text_field(wp_unslash($_POST['coords'] ?? ''));
    $c = hd_trip_parse_coords($coords_raw);
    $d['lat'] = $c ? (string) round($c[0], 6) : '';
    $d['lng'] = $c ? (string) round($c[1], 6) : '';

    $pid = hd_trip_write_item($id, $title, $d);
    if (!$pid) hd_trip_back('err', 'pridat');
    hd_trip_back(($coords_raw !== '' && !$c) ? 'nocoords' : 'ok', hd_trip_tab_for($type));
}
add_action('admin_post_hd_trip_save', 'hd_trip_handle_save');

function hd_trip_handle_delete() {
    $id = intval($_GET['id'] ?? 0);
    if (!$id || !hd_trip_can_view() || get_post_type($id) !== 'hd_trip') wp_die('Nemáš oprávnění.');
    check_admin_referer('hd_trip_delete_' . $id);
    $tab = hd_trip_tab_for((string) get_post_meta($id, 'ht_type', true));
    wp_delete_post($id, true);
    hd_trip_back('del', $tab);
}
add_action('admin_post_hd_trip_delete', 'hd_trip_handle_delete');

/** Tip: nápad → naplánováno → hotovo → nápad. */
function hd_trip_handle_status() {
    $id = intval($_GET['id'] ?? 0);
    if (!$id || !hd_trip_can_view() || get_post_type($id) !== 'hd_trip') wp_die('Nemáš oprávnění.');
    check_admin_referer('hd_trip_status_' . $id);
    $keys = array_keys(hd_trip_statuses());
    $cur = array_search((string) get_post_meta($id, 'ht_status', true), $keys, true);
    $next = $keys[(($cur === false ? 0 : $cur) + 1) % count($keys)];
    update_post_meta($id, 'ht_status', $next);
    hd_trip_back('ok', 'tipy');
}
add_action('admin_post_hd_trip_status', 'hd_trip_handle_status');

/* ---------------- založení + nastavení ---------------- */
function hd_trip_handle_claim() {
    if (!hd_trip_can_claim()) wp_die('Nemáš oprávnění.');
    check_admin_referer('hd_trip_claim');
    update_option('hd_trip_owner', get_current_user_id(), false);
    update_option('hd_trip_users', [], false);
    hd_trip_back('claimed', 'nastaveni');
}
add_action('admin_post_hd_trip_claim', 'hd_trip_handle_claim');

function hd_trip_handle_settings() {
    if (!hd_trip_is_owner()) wp_die('Nemáš oprávnění.');
    if (empty($_POST['hd_trip_nonce']) || !wp_verify_nonce($_POST['hd_trip_nonce'], 'hd_trip_settings')) wp_die('Neplatný požadavek.');
    $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
    if ($name !== '') update_option('hd_trip_name', $name, false);
    $s = sanitize_text_field(wp_unslash($_POST['start'] ?? ''));
    $e = sanitize_text_field(wp_unslash($_POST['end'] ?? ''));
    if (hd_trip_valid_date($s) && hd_trip_valid_date($e) && $e >= $s) {
        update_option('hd_trip_start', $s, false);
        update_option('hd_trip_end', $e, false);
    }
    $ids = [];
    foreach ((array) ($_POST['users'] ?? []) as $uid) {
        $uid = (int) $uid;
        if ($uid && $uid !== hd_trip_owner_id() && get_userdata($uid)) $ids[] = $uid;
    }
    update_option('hd_trip_users', array_values(array_unique($ids)), false);
    hd_trip_back('saved', 'nastaveni');
}
add_action('admin_post_hd_trip_settings', 'hd_trip_handle_settings');

/**
 * Hromadné vložení (jen majitel): jeden řádek = jedna položka,
 *   datum; čas; datum do; čas do; název; místo
 * Datum jako 2030-05-01 nebo 1. 5. 2030. Prázdná pole zůstanou prázdná.
 * Údaje o cestě se tak zadávají až na webu a nejsou v kódu šablony.
 */
function hd_trip_parse_date($s) {
    $s = trim((string) $s);
    if (hd_trip_valid_date($s)) return $s;
    if (preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})$/', $s, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
        return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }
    return '';
}

function hd_trip_parse_time($s) {
    $s = trim((string) $s);
    if (preg_match('/^(\d{1,2}):(\d{2})$/', $s, $m)) {
        $t = sprintf('%02d:%02d', $m[1], $m[2]);
        if (hd_trip_valid_time($t)) return $t;
    }
    return '';
}

function hd_trip_handle_import() {
    if (!hd_trip_is_owner()) wp_die('Nemáš oprávnění.');
    if (empty($_POST['hd_trip_nonce']) || !wp_verify_nonce($_POST['hd_trip_nonce'], 'hd_trip_import')) wp_die('Neplatný požadavek.');
    $type = sanitize_key($_POST['type'] ?? 'plan');
    if (!isset(hd_trip_types()[$type])) $type = 'plan';
    $kind = sanitize_key($_POST['kind'] ?? 'jine');
    if (!isset(hd_trip_kinds()[$kind])) $kind = 'jine';

    $n = 0;
    foreach (preg_split('/\r\n|\r|\n/', (string) wp_unslash($_POST['rows'] ?? '')) as $line) {
        if (trim($line) === '' || $n >= 200) continue;
        $c = array_pad(array_map('trim', explode(';', $line)), 6, '');
        $title = sanitize_text_field($c[4]);
        if ($title === '') continue;
        $d = [
            'type' => $type, 'kind' => $kind, 'status' => $type === 'tip' ? 'napad' : '',
            'date' => hd_trip_parse_date($c[0]), 'time' => hd_trip_parse_time($c[1]),
            'date_end' => hd_trip_parse_date($c[2]), 'time_end' => hd_trip_parse_time($c[3]),
            'place' => sanitize_text_field($c[5]),
        ];
        if ($d['date_end'] && $d['date'] && $d['date_end'] < $d['date']) $d['date_end'] = '';
        if (hd_trip_write_item(0, $title, $d)) $n++;
    }
    hd_trip_back($n ? 'imported' : 'noimport', $n ? hd_trip_tab_for($type) : 'nastaveni');
}
add_action('admin_post_hd_trip_import', 'hd_trip_handle_import');

/* ---------------- skripty a mapa (jen na stránce Cesta) ---------------- */
add_action('wp_enqueue_scripts', function () {
    $pid = (int) get_option('hd_trip_page_id');
    if (!$pid || !is_page($pid) || !hd_trip_can_view()) return;
    wp_enqueue_style('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', [], '1.9.4');
    wp_enqueue_script('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', [], '1.9.4', true);
    wp_enqueue_script('hd-trip', get_template_directory_uri() . '/assets/trip.js', ['leaflet'], HD_VERSION, true);

    $points = [];
    foreach (hd_trip_items() as $it) {
        if ($it['lat'] === '' || $it['lng'] === '') continue;
        $points[] = [
            'lat'   => (float) $it['lat'],
            'lng'   => (float) $it['lng'],
            'title' => $it['title'],
            'icon'  => hd_trip_icon($it),
            'type'  => $it['type'],
            'when'  => trim(hd_trip_fmt_date($it['date']) . ' ' . hd_trip_fmt_time($it['time'])),
            'place' => $it['place'],
            'url'   => $it['url'],
        ];
    }
    wp_add_inline_script('hd-trip', 'window.HD_TRIP_POINTS = ' . wp_json_encode($points) . ';', 'before');
});
