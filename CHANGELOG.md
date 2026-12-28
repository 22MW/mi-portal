# Cambios de Mi portal

## 2.0.0 — 2026-12-28

Aspecto nuevo de la cuenta del cliente, hecho con el 22MW Design Kit 2.6.0-rc.3. Los ajustes guardados con la 1.2.5 se conservan.

**Nuevo**
- La cuenta lleva la caja del kit: menú a un lado con iconos y, al otro, migas, título y contenido. Cuando la caja mide menos de 960 px por dentro (un móvil, o un tema con barra lateral), el menú es un desplegable («Tu cuenta»).
- Color de marca: cambia el acento (no el azul marino de botones y títulos). Un color que no se distingue sobre blanco no se guarda, y la pantalla lo explica.
- Modo de día y noche: claro, oscuro o un botón para que elija el cliente (su navegador lo recuerda). De fábrica, claro y sin botón.
- Escritorio con tarjetas (de fábrica) o con resumen: avisos y bloques, con el número de pedidos y de descargas.
- Pantalla de ajustes nueva (Ajustes ▸ Mi portal), con dos pestañas, Aspecto y Menú. Se guarda sin recargar y las filas también se ordenan con el teclado.
- Las pestañas que otro plugin añade solo en la cuenta (WooCommerce Subscriptions) salen en los ajustes después de abrir la cuenta una vez, y guardar ya no borra su ajuste.
- Prueba del cambio de pestaña: `tests/pestanas.mjs` compara cada pestaña abierta con su dirección y desde el menú.
- Filtros para otros plugins y para cada web: `mi_portal_icono`, `mi_portal_etiqueta_titulo`, `mi_portal_entradilla`, `mi_portal_avisos`, `mi_portal_resumen`, `mi_portal_modo` y la acción `mi_portal_escritorio_vacio`.

**Cambia**
- El aspecto de la 1.2.5 no se conserva: todas las webs pasan al nuevo. Los ajustes sí: grupos, nombres, orden y pestañas ocultas siguen igual.
- El cambio de pestaña sin recargar ya no deja ninguna pestaña mal pintada. Sin recargar se cambian solo el escritorio, los pedidos y las descargas; las demás pestañas de WooCommerce y las de otros plugins se abren con la página entera, con sus hojas, sus scripts y sus clases. Ante cualquier diferencia entre la página abierta y la nueva, recarga. Un plugin puede pedir que su pestaña se cambie sin recargar con el filtro `mi_portal_endpoints_con_fetch`.
- La versión de un archivo no cuenta como archivo nuevo: un plugin que pone la hora en la versión ya no obliga a recargar ni a pedir cada página dos veces.
- Las tablas pasan a fichas cuando su caja mide menos de 640 px (antes 900: el menú ahora va al lado) o cuando no caben.
- Mi portal ya no pinta el fondo de la página: de noche solo se oscurece la caja de la cuenta.
- Los ajustes se guardan solo desde su pantalla (ya no por `options.php`).

**Se quita**
- La hoja `assets/css/mi-portal-admin.css` y todas las variables `--mp-*`.

**Para instalar**
- El zip lleva la carpeta `22mw-admin-kit/` (el kit) y `assets/icons/`. Si en la web hay otros plugins con el kit (VFWoo, el Bridge), sus pantallas de administración pasan a usar esta copia, que es la más nueva.

## 1.2.5 y anteriores

Ver el historial de git.
