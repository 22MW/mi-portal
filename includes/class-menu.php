<?php
defined('ABSPATH') || exit;

/**
 * La cuenta del cliente: orden, nombres y pestañas ocultas según los ajustes, las tres plantillas de la caja de la
 * cuenta, los archivos de aspecto (22MW Design Kit, parte front) y las variables de la marca.
 * Solo actúa con sesión iniciada: la pantalla de entrar y la de recuperar la contraseña no se tocan.
 */
class Mi_Portal_Menu
{
    /** Plantillas de WooCommerce que sustituye Mi portal. Ninguna más: el resto sale con su HTML. */
    const PLANTILLAS = [
        'myaccount/my-account.php' => 'templates/my-account.php',
        'myaccount/navigation.php' => 'templates/navigation.php',
        'myaccount/dashboard.php'  => 'templates/dashboard.php',
    ];

    /**
     * Pestañas de WooCommerce cuyo contenido es HTML sin más: con el escritorio, las únicas que se cambian sin
     * recargar. Direcciones, Datos de la cuenta y Métodos de pago no están: en un WooCommerce real traen archivos
     * propios y habría que pedirlas dos veces. La pestaña de otro plugin tampoco (ver endpoints_con_fetch()).
     */
    const CON_FETCH = ['orders', 'downloads'];

    /** Icono (Lucide) de cada pestaña conocida. El resto lleva el neutro. */
    const ICONOS = [
        'dashboard'       => 'house',
        'orders'          => 'package',
        'downloads'       => 'download',
        'edit-address'    => 'mail',
        'payment-methods' => 'credit-card',
        'edit-account'    => 'user-round-check',
        'customer-logout' => 'log-out',
        'subscriptions'   => 'rotate-ccw',
        'mis-licencias'   => 'key-round',
    ];
    const ICONO_NEUTRO = 'file-text';
    const ICONO_MARCA = 'circle-user-round'; // el de la marca del menú, junto al nombre del cliente

    /** true cuando esta página ha cargado el kit y la piel: solo entonces se sustituyen las plantillas. */
    private static $activo = false;

    /** Las clases del body de esta página, tal como las deja WordPress (las lee pagina()). */
    private static $clases = [];

    /** true cuando esta petición ya ha apuntado las pestañas vistas (el menú se pide varias veces por página). */
    private static $recordado = false;

    public static function init()
    {
        add_filter('woocommerce_account_menu_items', [__CLASS__, 'filtrar'], 999);
        add_filter('woocommerce_locate_template', [__CLASS__, 'plantilla'], 10, 2);
        add_action('wp_enqueue_scripts', [__CLASS__, 'archivos']);
    }

    public static function filtrar($items)
    {
        if (Mi_Portal_Ajustes::$sin_filtro || ! is_array($items)) {
            return $items;
        }
        // En la cuenta se apuntan las pestañas que llegan: la pantalla de ajustes no las ve todas (ver recordar()).
        if (! self::$recordado && ! is_admin() && is_user_logged_in()) {
            self::$recordado = true;
            Mi_Portal_Ajustes::recordar($items);
        }
        $nuevos = [];
        foreach (Mi_Portal_Ajustes::combinar($items) as $endpoint => $fila) {
            if ($fila['visible']) {
                $nuevos[$endpoint] = $fila['etiqueta'] === $fila['original'] ? $fila['etiqueta'] : Mi_Portal_Ajustes::traducir($fila['etiqueta'], 'pestana_' . $endpoint);
            }
        }

        return $nuevos;
    }

    public static function plantilla($plantilla, $nombre)
    {
        if (self::$activo && isset(self::PLANTILLAS[$nombre])) {
            return MI_PORTAL_DIR . self::PLANTILLAS[$nombre];
        }

        return $plantilla;
    }

    /** Pestañas visibles repartidas por grupos: [ [titulo, items[endpoint => etiqueta]], … ]. */
    public static function agrupar(array $items)
    {
        $titulos = Mi_Portal_Ajustes::obtener()['grupos'];
        $filas = Mi_Portal_Ajustes::combinar($items);
        $grupos = [];
        foreach ($items as $endpoint => $etiqueta) {
            $g = isset($filas[$endpoint]) ? $filas[$endpoint]['grupo'] : 'g1';
            $grupos[$g]['titulo'] = isset($titulos[$g]) ? Mi_Portal_Ajustes::traducir($titulos[$g], 'grupo_' . $g) : '';
            $grupos[$g]['items'][$endpoint] = $etiqueta;
        }
        uksort($grupos, function ($a, $b) {
            return array_search($a, Mi_Portal_Ajustes::GRUPOS, true) <=> array_search($b, Mi_Portal_Ajustes::GRUPOS, true);
        });

        return array_values($grupos);
    }

    /**
     * Modo de día y noche de la cuenta: claro u oscuro (fijo), icono (empieza en claro y el cliente lo cambia) o sitio
     * (lo lleva la web con su propio botón: Mi portal no pone modo ni icono). «sitio» solo llega por el filtro.
     */
    public static function modo()
    {
        $modo = apply_filters('mi_portal_modo', Mi_Portal_Ajustes::obtener()['modo']);

        return in_array($modo, array_merge(Mi_Portal_Ajustes::MODOS, ['sitio']), true) ? $modo : 'claro';
    }

    public static function archivos()
    {
        if (! function_exists('is_account_page') || ! is_account_page() || ! is_user_logged_in()) {
            return;
        }
        if (! function_exists('mi_portal_kit') || ! mi_portal_kit() || ! VF_Admin_Kit::front()) {
            return; // sin la parte front del kit, la cuenta se queda con las plantillas de WooCommerce
        }
        $modo = self::modo();
        $kit = [];
        if ('sitio' !== $modo) {
            $kit = ['theme' => 'oscuro' === $modo ? 'dark' : 'light', 'switch' => 'icono' === $modo];
        }
        VF_Front_Kit::enqueue($kit);
        self::$activo = true;

        // Lo que el script compara al cambiar de pestaña sin recargar: las hojas de esta página y las clases del body.
        add_filter('body_class', [__CLASS__, 'clases_del_body'], PHP_INT_MAX);
        add_action('wp_footer', [__CLASS__, 'pagina'], PHP_INT_MAX);

        wp_enqueue_style('mi-portal', MI_PORTAL_URL . 'assets/css/mi-portal.css', [VF_Front_Kit::HANDLE], MI_PORTAL_VERSION);
        $marca = Mi_Portal_Ajustes::css_marca();
        if ('' !== $marca) {
            wp_add_inline_style('mi-portal', $marca); // el único bloque generado: solo variables de la marca
        }
        wp_enqueue_script('mi-portal', MI_PORTAL_URL . 'assets/js/mi-portal.js', [VF_Front_Kit::HANDLE], MI_PORTAL_VERSION, true);
        wp_localize_script('mi-portal', 'miPortal', [
            'base'     => wp_parse_url(wc_get_page_permalink('myaccount'), PHP_URL_PATH),
            'conFetch' => self::endpoints_con_fetch(),
            'sinFetch' => self::endpoints_sin_fetch(),
            'cargando' => __('Cargando…', 'mi-portal'),
        ]);
    }

    /** Guarda las clases del body tal como salen, sin cambiarlas. */
    public static function clases_del_body($clases)
    {
        self::$clases = is_array($clases) ? array_values(array_filter(array_map('strval', $clases), 'strlen')) : [];

        return $clases;
    }

    /**
     * Al final de la página, lo que el servidor ha puesto en ella: una huella de sus hojas de estilo (cuáles, en qué
     * orden y con qué estilos añadidos), otra de sus scripts (cuáles, y si llevan datos o código añadido) y las clases
     * del body. Sin la versión de los archivos, que hay plugins que la cambian en cada visita, y sin el contenido de
     * los datos de los scripts, que cambia con cada página. El script de la cuenta compara las de la página abierta con
     * las de la pestaña que llega: si no coinciden la abre con recarga completa, y las clases del body las pone al día.
     */
    public static function pagina()
    {
        $hojas = [];
        $estilos = wp_styles();
        foreach ((array) $estilos->done as $handle) {
            if (! isset($estilos->registered[$handle])) {
                continue;
            }
            $hoja = $estilos->registered[$handle];
            $despues = isset($hoja->extra['after']) ? implode("\n", array_filter((array) $hoja->extra['after'], 'is_string')) : '';
            $hojas[] = [(string) $handle, is_string($hoja->src) ? $hoja->src : '', is_string($hoja->args) ? $hoja->args : '', md5($despues)];
        }
        $codigo = [];
        $scripts = wp_scripts();
        foreach ((array) $scripts->done as $handle) {
            if (! isset($scripts->registered[$handle])) {
                continue;
            }
            $script = $scripts->registered[$handle];
            $codigo[] = [(string) $handle, is_string($script->src) ? $script->src : '', ! empty($script->extra['data']), ! empty($script->extra['before']), ! empty($script->extra['after'])];
        }
        $datos = [
            'estilos' => md5((string) wp_json_encode($hojas)),
            'scripts' => md5((string) wp_json_encode($codigo)),
            'clases'  => self::$clases,
        ];
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON con las etiquetas escapadas (JSON_HEX_TAG).
        echo '<script type="application/json" id="mi-portal-pagina">' . wp_json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . '</script>' . "\n";
    }

    /**
     * Slugs de las pestañas que se pueden cambiar sin recargar: las de WooCommerce de CON_FETCH, con el slug vigente
     * (ajustes e idioma). La pestaña de otro plugin no está: puede necesitar sus propios archivos o que un script la
     * prepare al cargar, y eso solo es seguro con la página entera. El plugin que sepa que la suya se ve igual de las
     * dos formas (tests/pestanas.mjs lo comprueba) la añade:
     * add_filter('mi_portal_endpoints_con_fetch', fn($slugs) => array_merge($slugs, ['mi-endpoint']));
     * Sin enlaces permanentes «bonitos» devuelve null: no se cambia ninguna pestaña sin recargar.
     *
     * @return string[]|null
     */
    private static function endpoints_con_fetch()
    {
        if ('' === (string) get_option('permalink_structure', '')) {
            return null;
        }
        $vars = WC()->query->get_query_vars();
        $slugs = [];
        foreach (self::CON_FETCH as $endpoint) {
            if (! empty($vars[$endpoint])) {
                $slugs[] = $vars[$endpoint];
            }
        }
        $slugs = apply_filters('mi_portal_endpoints_con_fetch', $slugs);

        return array_values(array_filter(array_map('strval', (array) $slugs), 'strlen'));
    }

    /**
     * Slugs de endpoint de Mi cuenta que se abren con recarga completa (su contenido depende de scripts
     * que se encolan en el pie de página y con el cambio por fetch no llegarían). Hoy: «ver pedido».
     * Se lee el slug vigente de WooCommerce, que respeta los ajustes y el idioma activo (WPML).
     * Para añadir otros endpoints: add_filter('mi_portal_endpoints_sin_fetch', fn($slugs) => array_merge($slugs, ['mi-endpoint']));
     * Manda sobre endpoints_con_fetch(). Además, el script recarga cuando a la página abierta le falta algo de la
     * pestaña nueva o sus hojas y scripts no son los mismos (ver pagina() y assets/js/mi-portal.js).
     */
    private static function endpoints_sin_fetch()
    {
        $vars  = WC()->query->get_query_vars();
        $slugs = ! empty($vars['view-order']) ? [$vars['view-order']] : [];
        $slugs = apply_filters('mi_portal_endpoints_sin_fetch', $slugs);

        return array_values(array_filter(array_map('strval', (array) $slugs)));
    }

    /* ---------- Lo que pintan las plantillas ---------- */

    /**
     * Icono de una pestaña: el suyo si es conocida y el neutro si no. Cada web puede cambiarlo con el filtro
     * (los archivos, en assets/icons/ o en la carpeta que la web apunte con VF_Admin_Kit::icons_dir()).
     * Con «marca» en vez de una pestaña, el icono de la marca del menú.
     */
    public static function icono($endpoint)
    {
        $icono = 'marca' === $endpoint ? self::ICONO_MARCA : (isset(self::ICONOS[$endpoint]) ? self::ICONOS[$endpoint] : self::ICONO_NEUTRO);

        return (string) apply_filters('mi_portal_icono', $icono, $endpoint);
    }

    /** ¿Es la pestaña abierta? (wc_is_current_account_menu_item() llegó en WooCommerce 9.3). */
    public static function es_actual($endpoint)
    {
        if (function_exists('wc_is_current_account_menu_item')) {
            return wc_is_current_account_menu_item($endpoint);
        }

        return false !== strpos(' ' . wc_get_account_menu_item_classes($endpoint) . ' ', ' is-active ');
    }

    /**
     * Qué pantalla de la cuenta está abierta.
     *
     * @return array endpoint (el de la pantalla; «dashboard» en el escritorio), menu (la pestaña del menú marcada, o '')
     *               y nombre (el de la pantalla, sin filtrar).
     */
    public static function actual()
    {
        $items = wc_get_account_menu_items();
        $menu = '';
        foreach ($items as $endpoint => $etiqueta) {
            if (self::es_actual($endpoint)) {
                $menu = $endpoint;
                break;
            }
        }
        $endpoint = (string) WC()->query->get_current_endpoint();
        if ('' === $endpoint) {
            $endpoint = '' !== $menu ? $menu : 'dashboard';
        }
        if (isset($items[$endpoint])) {
            $nombre = $items[$endpoint];
        } else {
            // Una pantalla que no está en el menú (ver un pedido, añadir un método de pago, una pestaña oculta…).
            $nombre = (string) WC()->query->get_endpoint_title($endpoint);
            if ('' === $nombre) {
                $originales = Mi_Portal_Ajustes::originales();
                $nombre = isset($originales[$endpoint]) ? $originales[$endpoint] : ('' !== $menu ? $items[$menu] : get_the_title());
            }
        }

        return ['endpoint' => $endpoint, 'menu' => $menu, 'nombre' => wp_strip_all_tags((string) $nombre)];
    }

    /** ¿El contenido de esta pantalla trae sus propios bloques (el escritorio) y no va dentro de la caja blanca? */
    public static function contenido_suelto()
    {
        return 'dashboard' === self::actual()['endpoint'];
    }

    /** Argumentos del menú de la cuenta para VF_Front_Kit::acct_nav(). */
    public static function nav()
    {
        $usuario = wp_get_current_user();
        $grupos = [];
        foreach (self::agrupar(wc_get_account_menu_items()) as $g) {
            $items = [];
            foreach ($g['items'] as $endpoint => $etiqueta) {
                $items[] = [
                    'label'   => $etiqueta,
                    'url'     => wc_get_account_endpoint_url($endpoint),
                    'icon'    => self::icono($endpoint),
                    'current' => self::es_actual($endpoint),
                    'class'   => wc_get_account_menu_item_classes($endpoint),
                ];
            }
            $grupos[] = ['label' => $g['titulo'], 'items' => $items];
        }

        return [
            'label'  => __('Páginas de la cuenta', 'mi-portal'),
            'toggle' => __('Tu cuenta', 'mi-portal'),
            'class'  => 'woocommerce-MyAccount-navigation',
            'theme'  => 'icono' === self::modo() ? __('Modo día o noche', 'mi-portal') : '',
            'brand'  => [
                'name' => $usuario->display_name,
                'mail' => $usuario->user_email,
                'icon' => self::icono('marca'),
            ],
            'groups' => $grupos,
        ];
    }

    /**
     * Argumentos de la cabecera de la pantalla (migas, título y entradilla) para VF_Front_Kit::acct_head().
     * El título es un h2: el h1 lo pone el tema. Cada web cambia el título y pone la entradilla con los filtros.
     */
    public static function cabecera()
    {
        $actual = self::actual();
        $endpoint = $actual['endpoint'];
        $items = wc_get_account_menu_items();
        $escritorio = 'dashboard' === $endpoint;
        $inicio = isset($items['dashboard']) ? $items['dashboard'] : __('Escritorio', 'mi-portal');

        $migas = [['label' => __('Tu cuenta', 'mi-portal'), 'url' => wc_get_account_endpoint_url('dashboard')]];
        if (! $escritorio && '' !== $actual['menu'] && $actual['menu'] !== $endpoint) {
            $migas[] = ['label' => $items[$actual['menu']], 'url' => wc_get_account_endpoint_url($actual['menu'])];
        }
        $migas[] = ['label' => $escritorio ? $inicio : $actual['nombre']];

        $args = [
            'crumbs'       => $migas,
            'crumbs_label' => __('Migas', 'mi-portal'),
            'class'        => 'mp-cabecera',
            'lead'         => (string) apply_filters('mi_portal_entradilla', '', $endpoint),
        ];
        if ($escritorio) {
            $usuario = wp_get_current_user();
            $nombre = '' !== trim((string) $usuario->first_name) ? $usuario->first_name : $usuario->display_name;
            $args['title'] = (string) apply_filters('mi_portal_etiqueta_titulo', __('Hola,', 'mi-portal') . ' ', $endpoint);
            $args['strong'] = $nombre;
        } else {
            $args['title'] = (string) apply_filters('mi_portal_etiqueta_titulo', $actual['nombre'], $endpoint);
        }

        return $args;
    }
}
