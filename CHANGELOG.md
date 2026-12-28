# Cambios de Mi portal

## 2.0.0 — 2026-12-28

Aspecto nuevo de la cuenta del cliente, hecho con el 22MW Design Kit 2.6.0-rc.1. Los ajustes guardados con la 1.2.5 se conservan.

**Nuevo**
- La cuenta lleva la caja del kit: menú a un lado con iconos y, al otro, migas, título y contenido. Por debajo de 1100 px el menú es un desplegable («Tu cuenta»).
- Color de marca: cambia el acento (no el azul marino de botones y títulos). Un color que no se distingue sobre blanco no se guarda, y la pantalla lo explica.
- Modo de día y noche: claro, oscuro o un botón para que elija el cliente (su navegador lo recuerda). De fábrica, claro y sin botón.
- Escritorio con tarjetas (de fábrica) o con resumen: avisos y bloques, con el número de pedidos y de descargas.
- Pantalla de ajustes nueva (Ajustes ▸ Mi portal), con dos pestañas, Aspecto y Menú. Se guarda sin recargar y las filas también se ordenan con el teclado.
- Filtros para otros plugins y para cada web: `mi_portal_icono`, `mi_portal_etiqueta_titulo`, `mi_portal_entradilla`, `mi_portal_avisos`, `mi_portal_resumen`, `mi_portal_modo` y la acción `mi_portal_escritorio_vacio`.

**Cambia**
- El aspecto de la 1.2.5 no se conserva: todas las webs pasan al nuevo. Los ajustes sí: grupos, nombres, orden y pestañas ocultas siguen igual.
- El cambio de pestaña sin recargar abre con recarga completa la pestaña que trae una hoja de estilos o un script que la página aún no tiene. Así las pestañas de otros plugins llegan con sus archivos.
- Las tablas pasan a fichas cuando su caja mide menos de 640 px (antes 900: el menú ahora va al lado) o cuando no caben.
- Mi portal ya no pinta el fondo de la página: de noche solo se oscurece la caja de la cuenta.
- Los ajustes se guardan solo desde su pantalla (ya no por `options.php`).

**Se quita**
- La hoja `assets/css/mi-portal-admin.css` y todas las variables `--mp-*`.

**Para instalar**
- El zip lleva la carpeta `22mw-admin-kit/` (el kit) y `assets/icons/`. Si en la web hay otros plugins con el kit (VFWoo, el Bridge), sus pantallas de administración pasan a usar esta copia, que es la más nueva.

## 1.2.5 y anteriores

Ver el historial de git.
