<?php
defined('ABSPATH') || exit;

/**
 * Escritorio de la cuenta, con las piezas del 22MW Design Kit (parte front). Dos formas, que se eligen en los ajustes:
 * «tarjetas» (una por pestaña) o «resumen» (avisos y bloques con líneas). Mi portal solo pone lo suyo: lo de otros
 * plugins (licencias, emisores, módulos) llega por los filtros mi_portal_avisos y mi_portal_resumen.
 */
class Mi_Portal_Escritorio
{
    const TONOS = ['success', 'warning', 'danger'];
    const TONOS_INSIGNIA = ['primary', 'success', 'warning', 'danger', 'soft', 'attention'];

    /** Escribe el escritorio. Cada bloque de piezas es su propia zona del kit (el hueco entre zonas lo pone la piel). */
    public static function pintar()
    {
        if ('resumen' === Mi_Portal_Ajustes::obtener()['escritorio']) {
            self::resumen();
        } else {
            self::tarjetas();
        }
    }

    /** Pestañas visibles, sin el propio escritorio ni «salir»: endpoint => etiqueta. */
    private static function pestanas()
    {
        $pestanas = [];
        foreach (Mi_Portal_Menu::agrupar(wc_get_account_menu_items()) as $g) {
            foreach ($g['items'] as $endpoint => $etiqueta) {
                if (! in_array($endpoint, ['dashboard', 'customer-logout'], true)) {
                    $pestanas[$endpoint] = $etiqueta;
                }
            }
        }

        return $pestanas;
    }

    /** Una tarjeta por pestaña. */
    private static function tarjetas()
    {
        $pestanas = self::pestanas();
        if (! $pestanas) {
            return;
        }
        VF_Admin_Kit::embed_start();
        VF_Admin_Kit::cols_start(['auto' => true]);
        foreach ($pestanas as $endpoint => $etiqueta) {
            VF_Front_Kit::tile_start();
            VF_Front_Kit::links([[
                'label' => $etiqueta,
                'url'   => wc_get_account_endpoint_url($endpoint),
                'icon'  => Mi_Portal_Menu::icono($endpoint),
            ]]);
            VF_Front_Kit::tile_end();
        }
        VF_Admin_Kit::cols_end();
        VF_Admin_Kit::embed_end();
    }

    /**
     * Avisos y bloques del resumen.
     *
     * mi_portal_avisos: lista de [ 'texto' => …, 'tono' => '' | 'success' | 'warning' | 'danger',
     *                              'boton' => [ 'texto' => …, 'url' => …, 'principal' => bool ] ].
     * mi_portal_resumen: lista de bloques [ 'titulo' => …, 'lineas' => [ [ 'icono' => …, 'texto' => …, 'url' => …,
     *                    'dato' => …, 'insignia' => 'texto' o [ 'texto' => …, 'tono' => … ] ] ] ].
     * Sin nada que enseñar: la acción mi_portal_escritorio_vacio, que escribe dentro de una zona del kit.
     */
    private static function resumen()
    {
        $avisos = self::lista(apply_filters('mi_portal_avisos', []));
        $bloques = [];
        foreach (self::lista(apply_filters('mi_portal_resumen', self::bloques_de_serie())) as $bloque) {
            $lineas = self::lineas(isset($bloque['lineas']) ? $bloque['lineas'] : []);
            if ($lineas) {
                $bloques[] = ['titulo' => isset($bloque['titulo']) ? (string) $bloque['titulo'] : '', 'lineas' => $lineas];
            }
        }
        $notas = [];
        foreach ($avisos as $aviso) {
            $texto = isset($aviso['texto']) ? (string) $aviso['texto'] : '';
            if ('' === trim($texto)) {
                continue;
            }
            $boton = isset($aviso['boton']) && is_array($aviso['boton']) ? $aviso['boton'] : [];
            $args = [];
            if (! empty($boton['texto']) && ! empty($boton['url'])) {
                $args['button'] = ['label' => (string) $boton['texto'], 'url' => (string) $boton['url'], 'primary' => ! empty($boton['principal'])];
            }
            $notas[] = [$texto, isset($aviso['tono']) && in_array($aviso['tono'], self::TONOS, true) ? $aviso['tono'] : '', $args];
        }

        if ($notas) {
            VF_Admin_Kit::embed_start();
            foreach ($notas as $nota) {
                VF_Front_Kit::note_action($nota[0], $nota[1], $nota[2]);
            }
            VF_Admin_Kit::embed_end();
        }
        if ($bloques) {
            VF_Admin_Kit::embed_start();
            if (count($bloques) > 1) {
                VF_Admin_Kit::cols_start(2);
            }
            foreach ($bloques as $bloque) {
                VF_Front_Kit::tile_start(['title' => $bloque['titulo']]);
                VF_Front_Kit::links($bloque['lineas']);
                VF_Front_Kit::tile_end();
            }
            if (count($bloques) > 1) {
                VF_Admin_Kit::cols_end();
            }
            VF_Admin_Kit::embed_end();
        }
        if (! $notas && ! $bloques && has_action('mi_portal_escritorio_vacio')) {
            VF_Admin_Kit::embed_start();
            do_action('mi_portal_escritorio_vacio');
            VF_Admin_Kit::embed_end();
        }
    }

    /** El bloque que pone Mi portal: una línea por pestaña visible, con el número de pedidos y de descargas. */
    private static function bloques_de_serie()
    {
        $lineas = [];
        foreach (self::pestanas() as $endpoint => $etiqueta) {
            $linea = ['icono' => Mi_Portal_Menu::icono($endpoint), 'texto' => $etiqueta, 'url' => wc_get_account_endpoint_url($endpoint)];
            if ('orders' === $endpoint) {
                $n = (int) wc_get_customer_order_count(get_current_user_id());
                /* translators: %d: número de pedidos */
                $linea['dato'] = sprintf(_n('%d pedido', '%d pedidos', $n, 'mi-portal'), $n);
            } elseif ('downloads' === $endpoint) {
                $n = count((array) wc_get_customer_available_downloads(get_current_user_id()));
                /* translators: %d: número de descargas */
                $linea['dato'] = sprintf(_n('%d descarga', '%d descargas', $n, 'mi-portal'), $n);
            }
            $lineas[] = $linea;
        }

        return $lineas ? [['titulo' => __('Resumen', 'mi-portal'), 'lineas' => $lineas]] : [];
    }

    /** Líneas de un bloque, pasadas al formato de VF_Front_Kit::links(). Las que no tienen texto o dirección no salen. */
    private static function lineas($lineas)
    {
        $filas = [];
        foreach (self::lista($lineas) as $linea) {
            if (empty($linea['texto']) || empty($linea['url'])) {
                continue;
            }
            $fila = [
                'label' => (string) $linea['texto'],
                'url'   => (string) $linea['url'],
                'icon'  => isset($linea['icono']) ? (string) $linea['icono'] : '',
                'count' => isset($linea['dato']) ? (string) $linea['dato'] : '',
            ];
            if (! empty($linea['insignia'])) {
                $insignia = is_array($linea['insignia']) ? $linea['insignia'] : ['texto' => $linea['insignia']];
                $tono = isset($insignia['tono']) && in_array($insignia['tono'], self::TONOS_INSIGNIA, true) ? $insignia['tono'] : 'soft';
                $fila['badge'] = ['label' => isset($insignia['texto']) ? (string) $insignia['texto'] : '', 'variant' => $tono];
            }
            $filas[] = $fila;
        }

        return $filas;
    }

    /** Lo que devuelve un filtro, como lista de arrays (lo demás se descarta). */
    private static function lista($valor)
    {
        return array_values(array_filter(is_array($valor) ? $valor : [], 'is_array'));
    }
}
