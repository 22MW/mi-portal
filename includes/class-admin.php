<?php
defined('ABSPATH') || exit;

/**
 * Pantalla Ajustes > Mi portal, hecha con el 22MW Design Kit: el aspecto de la cuenta (color de marca, modo y
 * escritorio) y el menú (grupos y pestañas: ordenar, ocultar y renombrar). Se guarda sin recargar.
 * El kit solo se prepara y se carga en esta pantalla: el resto del admin no cambia.
 */
class Mi_Portal_Admin
{
    const PAGINA = 'mi-portal';
    const ACCION = 'mi_portal_guardar';
    const COLOR_DEL_KIT = '#7f8bec'; // el violeta del kit: lo que enseña el selector cuando no hay color de marca

    public static function init()
    {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'preparar']);
        add_action('wp_ajax_' . self::ACCION, [__CLASS__, 'guardar']); // solo con sesión: no hay wp_ajax_nopriv_
        add_action('admin_post_mi_portal_restaurar', [__CLASS__, 'restaurar']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'archivos']);
    }

    public static function menu()
    {
        add_options_page(__('Mi portal', 'mi-portal'), __('Mi portal', 'mi-portal'), 'manage_options', self::PAGINA, [__CLASS__, 'pantalla']);
    }

    /** ¿Se está abriendo la pantalla de ajustes de Mi portal? */
    private static function es_la_pantalla()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo se lee qué pantalla es; no se guarda nada.
        return isset($_GET['page']) && self::PAGINA === sanitize_key(wp_unslash($_GET['page']));
    }

    /** El kit se prepara solo al abrir esta pantalla (él mismo carga su hoja y su script solo en ella). */
    public static function preparar()
    {
        if (self::es_la_pantalla()) {
            mi_portal_kit();
        }
    }

    public static function archivos($hook)
    {
        if ('settings_page_' . self::PAGINA !== $hook) {
            return;
        }
        wp_enqueue_script('mi-portal-admin', MI_PORTAL_URL . 'assets/js/mi-portal-admin.js', ['jquery', 'jquery-ui-sortable'], MI_PORTAL_VERSION, true);
    }

    /* ---------- Guardar y restaurar ---------- */

    /** Guarda los ajustes sin recargar. Orden: nonce, permiso y saneado. */
    public static function guardar()
    {
        check_ajax_referer(self::ACCION);
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('No tienes permiso para cambiar estos ajustes.', 'mi-portal')], 403);
        }
        $opcion = Mi_Portal_Ajustes::OPCION;
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Lo sanea Mi_Portal_Ajustes::limpiar(), campo a campo.
        $entrada = isset($_POST[$opcion]) && is_array($_POST[$opcion]) ? wp_unslash($_POST[$opcion]) : [];
        // El interruptor «usar un color propio» no se guarda: apagado, el color queda vacío (el violeta del kit).
        if (isset($_POST['mi_portal_color_propio'])) {
            if ('yes' !== sanitize_key(wp_unslash($_POST['mi_portal_color_propio']))) {
                $entrada['color'] = '';
            }
        } else {
            unset($entrada['color']); // sin el interruptor no se toca el color guardado
        }

        $errores = [];
        $limpio = Mi_Portal_Ajustes::limpiar($entrada, $errores);
        if ($errores) {
            // Nada se guarda a medias: se explica qué no vale y la pantalla sigue con los cambios sin guardar.
            wp_send_json_error(['message' => implode(' ', $errores)]);
        }
        update_option($opcion, $limpio);
        Mi_Portal_Ajustes::registrar_cadenas($limpio);

        wp_send_json_success([
            'message' => __('Ajustes guardados.', 'mi-portal'),
            'aviso'   => Mi_Portal_Ajustes::aviso_color($limpio['color']),
        ]);
    }

    public static function restaurar()
    {
        check_admin_referer('mi_portal_restaurar');
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permiso para cambiar estos ajustes.', 'mi-portal'), '', ['response' => 403]);
        }
        delete_option(Mi_Portal_Ajustes::OPCION);
        wp_safe_redirect(add_query_arg(['page' => self::PAGINA, 'restaurado' => 1], admin_url('options-general.php')));
        exit;
    }

    /* ---------- Pantalla ---------- */

    private static function nombre_grupo($i)
    {
        /* translators: %d: número de grupo */
        return sprintf(__('Grupo %d', 'mi-portal'), $i + 1);
    }

    public static function pantalla()
    {
        if (! current_user_can('manage_options')) {
            return;
        }
        if (! mi_portal_kit()) {
            echo '<div class="wrap"><h1>' . esc_html__('Mi portal', 'mi-portal') . '</h1><div class="notice notice-error"><p>' . esc_html__('Falta la carpeta 22mw-admin-kit del plugin: vuelve a instalar Mi portal.', 'mi-portal') . '</p></div></div>';

            return;
        }
        $ajustes = Mi_Portal_Ajustes::obtener();
        Mi_Portal_Ajustes::registrar_cadenas($ajustes); // los nombres ya guardados antes de la 1.2.2 pasan a WPML

        VF_Admin_Kit::page_start([
            'title'     => __('Ajustes de Mi portal', 'mi-portal'),
            'brand'     => __('Mi portal', 'mi-portal'),
            'version'   => MI_PORTAL_VERSION,
            'nav_style' => 'header',
        ]);
        VF_Admin_Kit::panel_start(__('La cuenta del cliente', 'mi-portal'), [
            'wide'  => true,
            'intro' => __('El aspecto de la página Mi cuenta de WooCommerce y el orden de su menú. Mi portal no añade pestañas: ordena, oculta y renombra las que ya existen.', 'mi-portal'),
            'tabs'  => [
                ['label' => __('Aspecto', 'mi-portal'), 'panel' => 'mp-aspecto', 'active' => true],
                ['label' => __('Menú', 'mi-portal'), 'panel' => 'mp-menu'],
            ],
        ]);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo decide si se enseña un aviso.
        if (isset($_GET['restaurado'])) {
            VF_Admin_Kit::note(esc_html__('Ajustes restaurados: la cuenta vuelve a los valores de fábrica.', 'mi-portal'), 'success');
        }

        VF_Admin_Kit::ajax_form_start(self::ACCION, self::ACCION, ['id' => 'mp-ajustes']);

        VF_Admin_Kit::group_start(['id' => 'mp-aspecto']);
        self::aspecto($ajustes);
        VF_Admin_Kit::group_end();

        VF_Admin_Kit::group_start(['id' => 'mp-menu', 'attrs' => ['hidden' => 'hidden']]);
        self::menu_de_la_cuenta($ajustes);
        VF_Admin_Kit::group_end();

        VF_Admin_Kit::savebar(__('Hay cambios sin guardar.', 'mi-portal'), __('Guardar cambios', 'mi-portal'));
        VF_Admin_Kit::ajax_form_end();

        VF_Admin_Kit::actions_start(true);
        VF_Admin_Kit::post_button(__('Restaurar valores de fábrica', 'mi-portal'), [
            'url'            => admin_url('admin-post.php'),
            'fields'         => ['action' => 'mi_portal_restaurar'],
            'nonce'          => 'mi_portal_restaurar',
            'variant'        => 'outline',
            'confirm_title'  => __('Restaurar valores de fábrica', 'mi-portal'),
            'confirm'        => __('Se borran el color, el modo, el escritorio, los nombres y el orden que has puesto, y la cuenta vuelve a como viene de fábrica. No se puede deshacer.', 'mi-portal'),
            'confirm_ok'     => __('Restaurar', 'mi-portal'),
            'confirm_danger' => true,
        ]);
        VF_Admin_Kit::actions_end();

        VF_Admin_Kit::panel_end();
        VF_Admin_Kit::page_end();
    }

    /** Pestaña «Aspecto»: color de marca, modo de día y noche y escritorio. */
    private static function aspecto(array $ajustes)
    {
        $nombre = Mi_Portal_Ajustes::OPCION;
        $aviso = Mi_Portal_Ajustes::aviso_color($ajustes['color']);

        VF_Admin_Kit::card_start(
            __('Color de marca', 'mi-portal'),
            __('Cambia el color de acento de la cuenta: la pestaña abierta, los avisos, el foco y los interruptores. El azul marino de botones y títulos no cambia.', 'mi-portal')
        );
        VF_Admin_Kit::row_start('mp-color-propio', __('Usar un color propio', 'mi-portal'));
        VF_Admin_Kit::toggle([
            'id'      => 'mp-color-propio',
            'name'    => 'mi_portal_color_propio',
            'value'   => 'yes',
            'off'     => 'no',
            'checked' => '' !== $ajustes['color'],
            'hint'    => __('Sin color propio, la cuenta usa el violeta del kit.', 'mi-portal'),
        ]);
        VF_Admin_Kit::row_end();
        VF_Admin_Kit::row_start('mp-color', __('Color', 'mi-portal'), [
            'show_if' => 'mp-color-propio',
            'hidden'  => '' === $ajustes['color'],
            'help'    => __('Un color muy claro, que no se distinga sobre blanco, no se guarda: el foco y los interruptores no se verían. El texto que va encima (oscuro o blanco) se elige solo, y de noche el color se aclara si hace falta.', 'mi-portal'),
        ]);
        VF_Admin_Kit::color([
            'id'    => 'mp-color',
            'name'  => $nombre . '[color]',
            'value' => '' !== $ajustes['color'] ? $ajustes['color'] : self::COLOR_DEL_KIT,
        ]);
        VF_Admin_Kit::row_end();
        // El aviso de contraste: lo escribe el servidor y, al guardar, lo pone al día la respuesta.
        VF_Admin_Kit::note(esc_html($aviso), 'warning', ['id' => 'mp-aviso-color', 'hidden' => '' === $aviso]);
        VF_Admin_Kit::card_end();

        VF_Admin_Kit::card_start(
            __('Día y noche', 'mi-portal'),
            __('Solo cambia la caja de la cuenta y lo que hay dentro, no el resto de la página.', 'mi-portal')
        );
        if ('sitio' === Mi_Portal_Menu::modo()) {
            VF_Admin_Kit::note(esc_html__('En esta web el modo de día y noche lo lleva la propia web, con su botón: Mi portal no pone modo ni botón, y lo elegido aquí no se usa.', 'mi-portal'));
        }
        VF_Admin_Kit::options([
            'name'    => $nombre . '[modo]',
            'value'   => $ajustes['modo'],
            'options' => [
                'claro'  => ['label' => __('Claro', 'mi-portal'), 'text' => __('Siempre de día.', 'mi-portal')],
                'oscuro' => ['label' => __('Oscuro', 'mi-portal'), 'text' => __('Siempre de noche.', 'mi-portal')],
                'icono'  => ['label' => __('Lo elige el cliente', 'mi-portal'), 'text' => __('Empieza en claro y el cliente lo cambia con un botón del menú. Su navegador lo recuerda.', 'mi-portal')],
            ],
        ]);
        VF_Admin_Kit::card_end();

        VF_Admin_Kit::card_start(
            __('Escritorio', 'mi-portal'),
            __('La primera pantalla de la cuenta. En las dos saluda al cliente por su nombre.', 'mi-portal')
        );
        VF_Admin_Kit::options([
            'name'    => $nombre . '[escritorio]',
            'value'   => $ajustes['escritorio'],
            'options' => [
                'tarjetas' => ['label' => __('Tarjetas', 'mi-portal'), 'text' => __('Una tarjeta por cada pestaña del menú.', 'mi-portal')],
                'resumen'  => ['label' => __('Resumen', 'mi-portal'), 'text' => __('Avisos y un resumen con sus pedidos y descargas. Otros plugins pueden añadir sus avisos y bloques.', 'mi-portal')],
            ],
        ]);
        VF_Admin_Kit::card_end();
    }

    /** Pestaña «Menú»: los títulos de los grupos y las pestañas (orden, visible, nombre y grupo). */
    private static function menu_de_la_cuenta(array $ajustes)
    {
        $nombre = Mi_Portal_Ajustes::OPCION;
        // Con las vistas en la cuenta: hay plugins que solo añaden su pestaña fuera del admin.
        $filas = Mi_Portal_Ajustes::combinar((array) Mi_Portal_Ajustes::conocidas());
        $grupos = [];
        foreach (Mi_Portal_Ajustes::GRUPOS as $i => $g) {
            $grupos[$g] = '' !== $ajustes['grupos'][$g] ? $ajustes['grupos'][$g] : self::nombre_grupo($i);
        }

        VF_Admin_Kit::card_start(
            __('Grupos del menú', 'mi-portal'),
            __('Cada grupo lleva un título sobre sus pestañas. Un grupo sin título se muestra sin encabezado y uno sin pestañas no se muestra.', 'mi-portal')
        );
        foreach (Mi_Portal_Ajustes::GRUPOS as $i => $g) {
            VF_Admin_Kit::row_start('mp-g-' . $g, self::nombre_grupo($i));
            VF_Admin_Kit::input([
                'id'    => 'mp-g-' . $g,
                'name'  => $nombre . '[grupos][' . $g . ']',
                'value' => $ajustes['grupos'][$g],
                'attrs' => ['data-mp-grupo' => $g, 'data-mp-sin-titulo' => self::nombre_grupo($i)],
            ]);
            VF_Admin_Kit::row_end();
        }
        VF_Admin_Kit::card_end();

        VF_Admin_Kit::card_start(
            __('Pestañas', 'mi-portal'),
            __('Arrastra las filas por su asa para cambiar el orden (con el teclado: el foco en el asa y las flechas arriba y abajo). Ocultar una pestaña solo la quita del menú: quien conozca su dirección todavía puede abrirla. La pestaña que otro plugin solo añade en la cuenta sale aquí después de abrir la cuenta una vez.', 'mi-portal')
        );
        // Sin columna 'grow': así el kit da al campo del nombre su ancho mínimo (unas 18 letras) y, si la tabla no
        // cabe, la pasa a fichas.
        $columnas = [
            'asa'     => __('Orden', 'mi-portal'),
            'visible' => __('Visible', 'mi-portal'),
            'pestana' => __('Pestaña', 'mi-portal'),
            'nombre'  => __('Nombre en el menú', 'mi-portal'),
            'grupo'   => __('Grupo', 'mi-portal'),
        ];
        VF_Admin_Kit::table_start($columnas, ['id' => 'mp-pestanas']);
        foreach ($filas as $endpoint => $f) {
            $campo = $nombre . '[items][' . $endpoint . ']';
            $original = (string) $f['original'];
            VF_Admin_Kit::table_row($columnas, [
                'asa'     => static function () use ($original) {
                    /* translators: %s: nombre de la pestaña */
                    $texto = sprintf(__('Mover «%s»: arrastra, o flechas arriba y abajo', 'mi-portal'), $original);
                    VF_Admin_Kit::button('', ['small' => true, 'icon' => 'grip-vertical', 'attrs' => ['data-mp-asa' => '1', 'aria-label' => $texto, 'title' => $texto]]);
                },
                'visible' => static function () use ($campo, $f, $original) {
                    /* translators: %s: nombre de la pestaña */
                    VF_Admin_Kit::toggle(['name' => $campo . '[visible]', 'value' => '1', 'checked' => ! empty($f['visible']), 'attrs' => ['aria-label' => sprintf(__('Mostrar «%s» en el menú', 'mi-portal'), $original)]]);
                },
                'pestana' => '<strong>' . esc_html($original) . '</strong> <code>' . esc_html($endpoint) . '</code>',
                'nombre'  => static function () use ($campo, $f, $original) {
                    VF_Admin_Kit::input([
                        'name'        => $campo . '[etiqueta]',
                        'value'       => $f['etiqueta'] === $f['original'] ? '' : $f['etiqueta'],
                        'placeholder' => $original,
                        /* translators: %s: nombre de la pestaña */
                        'attrs'       => ['aria-label' => sprintf(__('Nombre de «%s» en el menú', 'mi-portal'), $original)],
                    ]);
                },
                'grupo'   => static function () use ($campo, $f, $grupos, $original) {
                    VF_Admin_Kit::select([
                        'name'    => $campo . '[grupo]',
                        'options' => $grupos,
                        'value'   => $f['grupo'],
                        /* translators: %s: nombre de la pestaña */
                        'attrs'   => ['data-mp-grupos' => '1', 'aria-label' => sprintf(__('Grupo de «%s»', 'mi-portal'), $original)],
                    ]);
                },
            ]);
        }
        VF_Admin_Kit::table_end();
        VF_Admin_Kit::card_end();
    }
}
