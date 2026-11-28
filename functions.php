<?php
/**
 * Herní deník – theme setup
 */
if (!defined('ABSPATH')) exit;

define('HD_VERSION', '0.32.0');

function hd_setup() {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails'); // obálky her = "featured image"
    add_theme_support('html5', ['search-form','comment-form','comment-list','gallery','caption','style','script']);
    register_nav_menus(['primary' => __('Hlavní menu', 'herni-denik')]);
}
add_action('after_setup_theme', 'hd_setup');

function hd_assets() {
    wp_enqueue_style('hd-fonts', 'https://fonts.googleapis.com/css2?family=Baloo+2:wght@500;600;700&display=swap', [], null);
    wp_enqueue_style('herni-denik', get_stylesheet_uri(), ['hd-fonts'], HD_VERSION);
}
add_action('wp_enqueue_scripts', 'hd_assets');

/**
 * Favicon = kostička 🎲 (místo výchozího „W" WordPressu) – web, přihlášení i admin.
 */
function hd_favicon_tag() {
    // na stránce Cesta kompas místo kostičky
    $emoji = (function_exists('hd_trip_is_page') && !is_admin() && did_action('wp') && hd_trip_is_page()) ? '🧭' : '🎲';
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
         . '<text x="50%" y="52%" dominant-baseline="central" text-anchor="middle" font-size="56">' . $emoji . '</text></svg>';
    echo '<link rel="icon" href="data:image/svg+xml,' . rawurlencode($svg) . '">' . "\n";
}
add_action('wp_head', 'hd_favicon_tag');
add_action('login_head', 'hd_favicon_tag');
add_action('admin_head', 'hd_favicon_tag');

require get_template_directory() . '/inc/opcache.php';
require get_template_directory() . '/inc/helpers.php';
require get_template_directory() . '/inc/roles.php';
require get_template_directory() . '/inc/profile.php';
require get_template_directory() . '/inc/account.php';
require get_template_directory() . '/inc/todo.php';
require get_template_directory() . '/inc/trip.php';
require get_template_directory() . '/inc/diag.php';
require get_template_directory() . '/inc/login.php';
require get_template_directory() . '/inc/backend-lock.php';
require get_template_directory() . '/inc/cpt.php';
require get_template_directory() . '/inc/meta.php';
require get_template_directory() . '/inc/frontend.php';
require get_template_directory() . '/inc/stats.php';
require get_template_directory() . '/inc/import-paste.php';
require get_template_directory() . '/inc/gameform.php';
require get_template_directory() . '/inc/players.php';
require get_template_directory() . '/inc/detail-edit.php';
require get_template_directory() . '/inc/detail-media.php';
require get_template_directory() . '/inc/expansions.php';
if (is_admin()) require get_template_directory() . '/inc/import.php';

/**
 * Přesměruj nepřihlášené na login (skupinový deník = jen pro členy).
 * Vypni konstantou define('HD_PUBLIC', true) ve wp-config.php, pokud chceš web veřejný.
 */
function hd_require_login() {
    if (is_admin() || (defined('HD_PUBLIC') && HD_PUBLIC)) return;
    if (is_user_logged_in()) return;
    // povol přihlašovací a registrační stránky
    global $pagenow;
    if (in_array($pagenow, ['wp-login.php','wp-register.php'], true)) return;
    auth_redirect();
}
add_action('template_redirect', 'hd_require_login');
