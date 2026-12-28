<?php
/**
 * Plugin Name: Mi portal
 * Description: Pone una capa cuidada a la página Mi cuenta de WooCommerce: menú agrupado con iconos, escritorio con tarjetas o con resumen, modo claro y oscuro, color de marca y cambio de pestaña sin recargar. No añade pestañas ni funciones; solo cambia el aspecto y permite ordenar, ocultar y renombrar las que ya existen.
 * Version: 2.0.0
 * Author: 22MW
 * Text Domain: mi-portal
 * Domain Path: /languages
 * Requires Plugins: woocommerce
 * License: GPL-2.0-or-later
 */

defined('ABSPATH') || exit;

define('MI_PORTAL_VERSION', '2.0.0');
define('MI_PORTAL_FILE', __FILE__);
define('MI_PORTAL_DIR', plugin_dir_path(__FILE__));
define('MI_PORTAL_URL', plugin_dir_url(__FILE__));

// 22MW Design Kit: aquí solo se apunta la copia (con varias en la misma web gana la de versión más alta).
// La clase se usa después, en mi_portal_kit(): en la pantalla de ajustes y en la cuenta del cliente, y en ningún sitio más.
if (is_readable(MI_PORTAL_DIR . '22mw-admin-kit/admin-kit.php')) {
    require_once MI_PORTAL_DIR . '22mw-admin-kit/admin-kit.php';
}

// Textos del plugin: los .mo/.po van en languages/ (Loco Translate, WPML String Translation o cualquier otro gestor).
add_action('init', function () {
    load_plugin_textdomain('mi-portal', false, dirname(plugin_basename(__FILE__)) . '/languages');
});

/**
 * Prepara el kit (una sola vez) y dice si se puede usar. Se llama después de «init», cuando los textos ya están cargados.
 */
function mi_portal_kit()
{
    static $listo = null;
    if (null !== $listo) {
        return $listo;
    }
    $listo = class_exists('VF_Admin_Kit');
    if (! $listo) {
        return false;
    }
    VF_Admin_Kit::setup([
        'base_url' => plugins_url('22mw-admin-kit/', MI_PORTAL_FILE),
        'pages'    => ['mi-portal'],
        'labels'   => [
            'menu'       => __('Menú', 'mi-portal'),
            'help'       => __('Ayuda', 'mi-portal'),
            'close'      => __('Cerrar', 'mi-portal'),
            'ok'         => __('Aceptar', 'mi-portal'),
            'cancel'     => __('Cancelar', 'mi-portal'),
            'copied'     => __('Copiado.', 'mi-portal'),
            'show'       => __('Mostrar', 'mi-portal'),
            'hide'       => __('Ocultar', 'mi-portal'),
            'remove'     => __('Quitar', 'mi-portal'),
            'error'      => __('Algo ha fallado. Vuelve a intentarlo.', 'mi-portal'),
            'theme'      => __('Modo día o noche', 'mi-portal'),
            'select_all' => __('Seleccionar todo', 'mi-portal'),
            'select'     => __('Seleccionar', 'mi-portal'),
            'bulk'       => __('Acciones en lote', 'mi-portal'),
            'apply'      => __('Aplicar', 'mi-portal'),
            'loading'    => __('Cargando…', 'mi-portal'),
            'details'    => __('Detalles', 'mi-portal'),
            'previous'   => __('Anterior', 'mi-portal'),
            'next'       => __('Siguiente', 'mi-portal'),
        ],
    ]);
    VF_Admin_Kit::icons_dir(MI_PORTAL_DIR . 'assets/icons');

    return true;
}

add_action('plugins_loaded', function () {
    if (! class_exists('WooCommerce')) {
        return;
    }
    require_once MI_PORTAL_DIR . 'includes/class-ajustes.php';
    require_once MI_PORTAL_DIR . 'includes/class-menu.php';
    require_once MI_PORTAL_DIR . 'includes/class-escritorio.php';
    require_once MI_PORTAL_DIR . 'includes/class-admin.php';

    if (is_admin()) {
        Mi_Portal_Admin::init();
    }
    // Mientras la opción «mi_portal_solo_admin» vale 1, la capa solo la ven los administradores (para probarla en la web real).
    if (get_option('mi_portal_solo_admin') && ! current_user_can('manage_options')) {
        return;
    }
    Mi_Portal_Menu::init();
});
