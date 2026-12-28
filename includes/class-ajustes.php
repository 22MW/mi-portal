<?php
defined('ABSPATH') || exit;

/**
 * Ajustes guardados (una sola opción), su saneado, el cálculo del color de marca y la lista de pestañas de Mi cuenta
 * ya combinada con ellos. Las claves de la 1.2.5 (grupos, items) no cambian; las de la 2.0.0 (color, modo, escritorio)
 * entran con su valor de fábrica si la opción guardada no las trae.
 */
class Mi_Portal_Ajustes
{
    const OPCION = 'mi_portal_ajustes';
    /** Pestañas vistas en la cuenta del cliente: endpoint => [n => nombre, t => última vez (hora Unix)]. */
    const OPCION_VISTAS = 'mi_portal_pestanas_vistas';
    const DIAS_VISTA = 90;  // una pestaña que no se ve en la cuenta en estos días deja de recordarse
    const MAX_VISTAS = 60;  // tope de pestañas recordadas
    const GRUPOS = ['g1', 'g2', 'g3', 'g4'];
    const MODOS = ['claro', 'oscuro', 'icono'];
    const ESCRITORIOS = ['tarjetas', 'resumen'];

    /** Colores del kit contra los que se mide el color de marca. */
    const BLANCO = '#ffffff';
    const TINTA = '#1a1a1a';        // texto oscuro del kit, de día
    const TINTA_NOCHE = '#16171f';  // texto oscuro sobre el acento, de noche (y fondo de la página de noche)
    const PANEL_NOCHE = '#262833';  // bloques de noche
    const PARTE_SUAVE = 0.36;       // el acento suave es el color al 36 % sobre el fondo

    /** Evita que nuestro propio filtro actúe cuando pedimos las pestañas originales. */
    public static $sin_filtro = false;

    /** Contexto de WPML (String Translation) para los nombres que se escriben en el panel. */
    const CONTEXTO_WPML = 'Mi portal (ajustes)';

    /**
     * Traduce con WPML un nombre guardado en los ajustes (pestaña renombrada o título de grupo).
     * Sin WPML no hay filtro y devuelve el mismo texto.
     */
    public static function traducir($texto, $nombre)
    {
        return '' === $texto ? $texto : apply_filters('wpml_translate_single_string', $texto, self::CONTEXTO_WPML, $nombre);
    }

    /** Da de alta en WPML los nombres escritos en el panel para que se puedan traducir. Sin WPML no hace nada. */
    public static function registrar_cadenas(array $ajustes)
    {
        foreach ((array) ($ajustes['grupos'] ?? []) as $g => $titulo) {
            if ('' !== $titulo) {
                do_action('wpml_register_single_string', self::CONTEXTO_WPML, 'grupo_' . $g, $titulo);
            }
        }
        foreach ((array) ($ajustes['items'] ?? []) as $endpoint => $a) {
            if (! empty($a['etiqueta'])) {
                do_action('wpml_register_single_string', self::CONTEXTO_WPML, 'pestana_' . $endpoint, $a['etiqueta']);
            }
        }
    }

    public static function por_defecto()
    {
        return [
            'color'      => '',         // vacío: el violeta del kit
            'modo'       => 'claro',    // claro | oscuro | icono (el cliente elige con un botón)
            'escritorio' => 'tarjetas', // tarjetas | resumen
            'grupos'     => ['g1' => __('Mi cuenta', 'mi-portal'), 'g2' => __('Sesión', 'mi-portal'), 'g3' => '', 'g4' => ''],
            'items'      => [],
        ];
    }

    /**
     * Los ajustes guardados, completos y válidos: lo que falta toma su valor de fábrica y lo que no vale (un modo que no
     * existe, un color que no es un color o que no se distingue sobre blanco) se lee como de fábrica. No escribe nada.
     */
    public static function obtener()
    {
        $guardado = get_option(self::OPCION, []);
        $defecto = self::por_defecto();
        $a = wp_parse_args(is_array($guardado) ? $guardado : [], $defecto);

        $color = self::hex($a['color']);
        $a['color'] = '' !== $color && self::contraste($color, self::BLANCO) >= 3 ? $color : '';
        $a['modo'] = in_array($a['modo'], self::MODOS, true) ? $a['modo'] : $defecto['modo'];
        $a['escritorio'] = in_array($a['escritorio'], self::ESCRITORIOS, true) ? $a['escritorio'] : $defecto['escritorio'];
        $a['grupos'] = is_array($a['grupos']) ? $a['grupos'] : $defecto['grupos'];
        $a['items'] = is_array($a['items']) ? $a['items'] : [];
        foreach (self::GRUPOS as $g) {
            $a['grupos'][$g] = isset($a['grupos'][$g]) ? (string) $a['grupos'][$g] : '';
        }

        return $a;
    }

    /**
     * Sanea lo que llega de la pantalla de ajustes (ya sin las barras de $_POST). El orden de las filas es el orden en que llegan: no hace falta un
     * campo de orden. Lo que no se puede guardar se explica en $errores y conserva su valor anterior.
     *
     * @param mixed    $entrada Lo enviado.
     * @param string[] $errores Mensajes para el administrador (por referencia).
     */
    public static function limpiar($entrada, &$errores = [])
    {
        $errores = is_array($errores) ? $errores : [];
        $previo = self::obtener();
        $limpio = self::por_defecto();
        $entrada = is_array($entrada) ? $entrada : [];

        $escrito = isset($entrada['color']) && is_scalar($entrada['color']) ? trim((string) $entrada['color']) : '';
        $color = self::hex($escrito);
        if (! array_key_exists('color', $entrada)) {
            $limpio['color'] = $previo['color']; // no llega: se queda el guardado, como el modo y el escritorio
        } elseif ('' !== $escrito && '' === $color) {
            $errores[] = __('El color de marca no es un color válido. Escríbelo así: #7f8bec.', 'mi-portal');
            $limpio['color'] = $previo['color'];
        } elseif ('' !== $color && self::contraste($color, self::BLANCO) < 3) {
            /* translators: %s: código del color, p. ej. #ffe14d */
            $errores[] = sprintf(__('El color %s es demasiado claro: sobre blanco no se distinguiría (ni el foco ni los interruptores). Elige uno más oscuro.', 'mi-portal'), $color);
            $limpio['color'] = $previo['color'];
        } else {
            $limpio['color'] = $color;
        }

        $limpio['modo'] = self::de_lista($entrada, 'modo', self::MODOS, $previo['modo'], $limpio['modo']);
        $limpio['escritorio'] = self::de_lista($entrada, 'escritorio', self::ESCRITORIOS, $previo['escritorio'], $limpio['escritorio']);

        foreach (self::GRUPOS as $g) {
            $limpio['grupos'][$g] = isset($entrada['grupos'][$g]) && is_scalar($entrada['grupos'][$g]) ? sanitize_text_field((string) $entrada['grupos'][$g]) : '';
        }
        $items = isset($entrada['items']) && is_array($entrada['items']) ? $entrada['items'] : [];
        foreach ($items as $endpoint => $a) {
            $endpoint = preg_replace('/[^a-z0-9_-]/i', '', (string) $endpoint);
            if ('' === $endpoint || ! is_array($a)) {
                continue;
            }
            $grupo = isset($a['grupo']) && in_array($a['grupo'], self::GRUPOS, true) ? $a['grupo'] : self::grupo_por_defecto($endpoint);
            $limpio['items'][$endpoint] = [
                'visible'  => empty($a['visible']) ? 0 : 1,
                'etiqueta' => isset($a['etiqueta']) && is_scalar($a['etiqueta']) ? sanitize_text_field((string) $a['etiqueta']) : '',
                'grupo'    => $grupo,
            ];
        }
        $limpio['items'] = self::reponer($limpio['items'], $previo['items']);

        return $limpio;
    }

    /**
     * Guardar nunca pierde el ajuste de una pestaña que no estaba en la pantalla (la que otro plugin solo añade en la
     * cuenta, o la que aparece mientras la pantalla está abierta): vuelve a su sitio, detrás de la que tenía delante.
     * Solo se suelta la que ya no existe: ni está en el menú ni se ha visto en la cuenta en los últimos días.
     */
    private static function reponer(array $nuevos, array $previos)
    {
        $faltan = array_diff_key($previos, $nuevos);
        $conocidas = $faltan ? self::conocidas() : [];
        if (null !== $conocidas) {
            $faltan = array_intersect_key($faltan, $conocidas);
        }
        if (! $faltan) {
            return $nuevos;
        }
        $orden = array_map('strval', array_keys($nuevos));
        $antes = array_map('strval', array_keys($previos));
        foreach ($faltan as $endpoint => $a) {
            $sitio = 0;
            for ($i = (int) array_search((string) $endpoint, $antes, true) - 1; $i >= 0; $i--) {
                $j = array_search($antes[$i], $orden, true);
                if (false !== $j) {
                    $sitio = $j + 1;
                    break;
                }
            }
            array_splice($orden, $sitio, 0, [(string) $endpoint]);
            $a = is_array($a) ? $a : [];
            $nuevos[$endpoint] = [
                'visible'  => isset($a['visible']) && ! $a['visible'] ? 0 : 1,
                'etiqueta' => isset($a['etiqueta']) && is_scalar($a['etiqueta']) ? sanitize_text_field((string) $a['etiqueta']) : '',
                'grupo'    => isset($a['grupo']) && in_array($a['grupo'], self::GRUPOS, true) ? $a['grupo'] : self::grupo_por_defecto($endpoint),
            ];
        }
        $ordenados = [];
        foreach ($orden as $endpoint) {
            $ordenados[$endpoint] = $nuevos[$endpoint];
        }

        return $ordenados;
    }

    /** Un valor de una lista cerrada: si no llega, el guardado; si llega y no está en la lista, el de fábrica. */
    private static function de_lista(array $entrada, $clave, array $lista, $previo, $defecto)
    {
        if (! isset($entrada[$clave])) {
            return $previo;
        }

        return in_array($entrada[$clave], $lista, true) ? $entrada[$clave] : $defecto;
    }

    /* ---------- Color de marca ---------- */

    /** Un color como #rrggbb en minúsculas, o '' si no lo es (admite #rgb). */
    public static function hex($valor)
    {
        $color = is_scalar($valor) ? sanitize_hex_color(trim((string) $valor)) : '';
        if (! $color) {
            return '';
        }
        $color = strtolower($color);
        if (4 === strlen($color)) {
            $color = '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3];
        }

        return $color;
    }

    /** @return int[] rojo, verde y azul (0 a 255) de un #rrggbb. */
    private static function rgb($hex)
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    /** Luminancia relativa (WCAG 2) de un #rrggbb. */
    private static function luminancia($hex)
    {
        $pesos = [0.2126, 0.7152, 0.0722];
        $l = 0.0;
        foreach (self::rgb($hex) as $i => $canal) {
            $c = $canal / 255;
            $l += $pesos[$i] * ($c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4));
        }

        return $l;
    }

    /** Contraste (WCAG 2) entre dos #rrggbb: de 1 a 21. */
    public static function contraste($a, $b)
    {
        $la = self::luminancia($a);
        $lb = self::luminancia($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** El color puesto sobre un fondo con esa parte de opacidad (0 a 1), ya como color entero. */
    private static function mezcla($color, $fondo, $parte)
    {
        $c = self::rgb($color);
        $f = self::rgb($fondo);
        $hex = '#';
        foreach ([0, 1, 2] as $i) {
            $hex .= str_pad(dechex((int) round($f[$i] + ($c[$i] - $f[$i]) * $parte)), 2, '0', STR_PAD_LEFT);
        }

        return $hex;
    }

    /**
     * El texto que va sobre un color: el oscuro si llega a 4,5 de contraste; si no, el blanco; y si ninguno llega,
     * el que mejor se lee de los dos (y $justo queda en true, para avisar).
     */
    private static function texto_sobre($color, $oscuro, &$justo)
    {
        $con_oscuro = self::contraste($color, $oscuro);
        $con_blanco = self::contraste($color, self::BLANCO);
        if ($con_oscuro >= 4.5) {
            return $oscuro;
        }
        if ($con_blanco >= 4.5) {
            return self::BLANCO;
        }
        $justo = true;

        return $con_oscuro >= $con_blanco ? $oscuro : self::BLANCO;
    }

    /**
     * Los colores que salen del color de marca, de día y de noche. Cambia el acento (y su versión suave y el texto que
     * va encima); el azul marino de botones y títulos no cambia.
     *
     * @return array|null null sin color de marca (se usa el violeta del kit). Si no:
     *                    dia y noche => [acento, suave, texto], y justo => true si el texto de encima no llega a 4,5.
     */
    public static function marca($color = null)
    {
        $color = null === $color ? self::obtener()['color'] : self::hex($color);
        if ('' === $color) {
            return null;
        }
        $justo = false;
        $dia = [
            'acento' => $color,
            'suave'  => self::mezcla($color, self::BLANCO, self::PARTE_SUAVE),
            'texto'  => self::texto_sobre($color, self::TINTA, $justo),
        ];
        // De noche el acento tiene que verse sobre los bloques oscuros: si no llega a 3, se aclara con blanco de 10 en 10.
        $acento = $color;
        for ($i = 1; $i <= 10 && self::contraste($acento, self::PANEL_NOCHE) < 3; $i++) {
            $acento = self::mezcla(self::BLANCO, $color, $i / 10);
        }
        $noche = [
            'acento' => $acento,
            'suave'  => self::mezcla($acento, self::TINTA_NOCHE, self::PARTE_SUAVE),
            'texto'  => self::texto_sobre($acento, self::TINTA_NOCHE, $justo),
        ];

        return ['dia' => $dia, 'noche' => $noche, 'justo' => $justo];
    }

    /** Aviso para la pantalla de ajustes cuando el texto sobre el color de marca no llega al contraste recomendado; '' si no hace falta. */
    public static function aviso_color($color = null)
    {
        $marca = self::marca($color);

        return $marca && $marca['justo'] ? __('Con este color, el texto que va encima no llega al contraste recomendado (4,5). Se usa el que mejor se lee, pero conviene un color algo más oscuro o más claro.', 'mi-portal') : '';
    }

    /**
     * Bloque de variables de la marca para la cuenta del cliente (va después de las hojas del kit). Solo variables, sobre
     * las zonas del kit y sobre la caja de la cuenta, con las copias de día que el kit lee de noche. '' sin color de marca.
     */
    public static function css_marca()
    {
        $marca = self::marca();
        if (! $marca) {
            return '';
        }
        $d = $marca['dia'];
        $n = $marca['noche'];
        $zona = 'body.woocommerce-account .vf-kit,body.woocommerce-account .vf-vars';
        $zona_noche = 'html[data-vf-theme="dark"] body.woocommerce-account .vf-kit,html[data-vf-theme="dark"] body.woocommerce-account .vf-vars';

        return $zona . '{--vf-accent:' . $d['acento'] . ';--vf-day-accent:' . $d['acento'] . ';--vf-accent-soft:' . $d['suave'] . ';--vf-day-accent-soft:' . $d['suave'] . ';--vf-on-accent:' . $d['texto'] . ';--vf-day-on-accent:' . $d['texto'] . ';}'
            . $zona_noche . '{--vf-accent:' . $n['acento'] . ';--vf-accent-soft:' . $n['suave'] . ';--vf-on-accent:' . $n['texto'] . ';}';
    }

    /* ---------- Pestañas ---------- */

    public static function grupo_por_defecto($endpoint)
    {
        return 'customer-logout' === $endpoint ? 'g2' : 'g1';
    }

    /** Pestañas tal como las deja WooCommerce y los demás plugins, sin tocar. */
    public static function originales()
    {
        self::$sin_filtro = true;
        $items = wc_get_account_menu_items();
        self::$sin_filtro = false;

        return $items;
    }

    /* ---------- Pestañas vistas en la cuenta ---------- */

    /**
     * Las pestañas vistas en la cuenta que siguen vigentes: endpoint => nombre. Hay plugins que solo añaden su pestaña
     * fuera del admin (Subscriptions, por ejemplo): así la pantalla de ajustes también las conoce.
     */
    public static function vistas()
    {
        $guardadas = get_option(self::OPCION_VISTAS, []);
        $limite = time() - self::DIAS_VISTA * DAY_IN_SECONDS;
        $vistas = [];
        foreach (is_array($guardadas) ? $guardadas : [] as $endpoint => $v) {
            if (is_array($v) && isset($v['t'], $v['n']) && (int) $v['t'] >= $limite) {
                $vistas[$endpoint] = (string) $v['n'];
            }
        }

        return $vistas;
    }

    /**
     * Apunta las pestañas que acaba de enseñar la cuenta. Solo escribe cuando aparece una pestaña nueva o cuando la
     * última vez apuntada tiene más de un día: como mucho una escritura al día, no una por visita. Al escribir, suelta
     * las que no se ven desde hace DIAS_VISTA días (la de un plugin desactivado no se queda para siempre).
     */
    public static function recordar(array $items)
    {
        $guardadas = get_option(self::OPCION_VISTAS, []);
        $guardadas = is_array($guardadas) ? $guardadas : [];
        $ahora = time();
        $cambia = false;
        foreach ($items as $endpoint => $nombre) {
            if (! isset($guardadas[$endpoint]['t']) || $ahora - (int) $guardadas[$endpoint]['t'] > DAY_IN_SECONDS) {
                $cambia = true;
                break;
            }
        }
        if (! $cambia) {
            return;
        }
        foreach ($items as $endpoint => $nombre) {
            $guardadas[$endpoint] = ['n' => wp_strip_all_tags((string) $nombre), 't' => $ahora];
        }
        $limite = $ahora - self::DIAS_VISTA * DAY_IN_SECONDS;
        $guardadas = array_filter($guardadas, function ($v) use ($limite) {
            return is_array($v) && isset($v['t'], $v['n']) && (int) $v['t'] >= $limite;
        });
        if (count($guardadas) > self::MAX_VISTAS) {
            uasort($guardadas, function ($a, $b) {
                return (int) $b['t'] <=> (int) $a['t'];
            });
            $guardadas = array_slice($guardadas, 0, self::MAX_VISTAS, true);
        }
        update_option(self::OPCION_VISTAS, $guardadas, true); // se lee en cada visita a la cuenta: va con las opciones que WordPress ya trae cargadas
    }

    /**
     * Todas las pestañas que se conocen: las del menú tal como llega aquí y, detrás, las vistas en la cuenta que aquí
     * no llegan. null si WooCommerce no está cargado (no se puede saber).
     */
    public static function conocidas()
    {
        if (! function_exists('wc_get_account_menu_items')) {
            return null;
        }

        return self::originales() + self::vistas();
    }

    /**
     * Pestañas con su ajuste: endpoint => [etiqueta, original, visible, grupo]. Van ordenadas por grupo y, dentro de cada grupo,
     * por el orden guardado. Las pestañas nuevas (de otros plugins) se añaden visibles al final del primer grupo.
     */
    public static function combinar(array $originales)
    {
        $ajustes = self::obtener();
        $guardados = is_array($ajustes['items']) ? $ajustes['items'] : [];
        $filas = [];
        $n = 0;
        foreach ($guardados as $endpoint => $a) {
            if (isset($originales[$endpoint])) {
                $filas[$endpoint] = self::fila($endpoint, $originales[$endpoint], $a, $n++);
            }
        }
        foreach ($originales as $endpoint => $etiqueta) {
            if (! isset($filas[$endpoint])) {
                $filas[$endpoint] = self::fila($endpoint, $etiqueta, [], $n++);
            }
        }
        uasort($filas, function ($a, $b) {
            return [array_search($a['grupo'], self::GRUPOS, true), $a['orden']] <=> [array_search($b['grupo'], self::GRUPOS, true), $b['orden']];
        });

        return $filas;
    }

    private static function fila($endpoint, $original, $a, $orden)
    {
        $grupo = isset($a['grupo']) && in_array($a['grupo'], self::GRUPOS, true) ? $a['grupo'] : self::grupo_por_defecto($endpoint);

        return [
            'original' => $original,
            'etiqueta' => isset($a['etiqueta']) && '' !== $a['etiqueta'] ? $a['etiqueta'] : $original,
            'visible'  => ! isset($a['visible']) || (bool) $a['visible'],
            'grupo'    => $grupo,
            'orden'    => $orden,
        ];
    }
}
