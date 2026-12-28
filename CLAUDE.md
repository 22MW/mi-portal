# Mi portal — normas de trabajo

Plugin de WordPress (capa de `/mi-cuenta/` de WooCommerce). Repositorio propio: https://github.com/22MW/mi-portal (separado del git del proyecto 22mw). Idioma: español.

## Ramas
- **Siempre se trabaja en `devMishaPortal`. `main` es solo para lo limpio y terminado: nunca se edita ni se deja puesto.** Tras pasar algo a `main` (merge y push), volver de inmediato a `devMishaPortal` (`git switch devMishaPortal`) y comprobar con `git branch --show-current` antes de tocar nada.
- `devMishaPortal`: trabajo. `main`: estable. Se trabaja y se commitea en `devMishaPortal`, se sube, y se pasa a `main` solo cuando el usuario lo pide.
- Un único commit por cambio. Mensajes: `tipo(mi-portal): descripción`. Sin secretos en el código ni en los commits.

## Versión nueva (hacerlo todo, sin pedir pasos manuales al usuario)
1. Subir la versión en **los dos sitios** de `mi-portal.php`: cabecera `Version:` y la constante `MI_PORTAL_VERSION`.
2. Commit en `devMishaPortal` y `git push origin devMishaPortal`.
3. Si el usuario pide pasar a main: `git switch main && git merge --ff-only devMishaPortal`.
4. Etiqueta anotada y push: `git tag -a vX.Y.Z -m "..." && git push origin main vX.Y.Z`.
5. `.github/workflows/release.yml` crea solo la release con `mi-portal.zip` (carpeta `mi-portal/`). **Comprobar que la release tiene el adjunto**. Si el flujo falla, adjuntarlo uno mismo con la API (ver «GitHub»).
6. Zip de respaldo en `~/Downloads`: `git archive --format=zip --prefix=mi-portal/ -o ~/Downloads/mi-portal-X.Y.Z.zip vX.Y.Z`.

## La carpeta del zip NO lleva número de versión
WordPress solo reemplaza un plugin cuando la carpeta del zip se llama igual que la instalada. El «Source code (zip)» de GitHub trae `mi-portal-1.2.2` y crea copias nuevas (pasó en staging de Bodegas Vi Rei: 3 copias a la vez). El zip bueno lleva siempre la carpeta `mi-portal/`. Nunca dar al usuario el zip automático de GitHub.

## GitHub
- No hay `gh`. Usar la API con `GITHUB_TOKEN`, que está en `/Users/22mw/Local Sites/plugins/.env`. Leerlo en memoria; **no copiarlo ni mostrarlo ni commitearlo**.
- Subir un adjunto a una release: `POST https://uploads.github.com/repos/22MW/mi-portal/releases/<id>/assets?name=<archivo>.zip`.

## Qué no hacer
- Pasarle al usuario pasos manuales que se pueden ejecutar desde aquí.
- Proponer un método nuevo sin mirar antes cómo lo hace ya en sus otros plugins (`/Users/22mw/Local Sites/plugins/app/public/wp-content/plugins/`, p. ej. `Woo-Broadcast-Mailer/.github/workflows/release.yml`).
- «Borrar» el plugin desde WordPress: ejecuta `uninstall.php`, que borra `mi_portal_ajustes`, `mi_portal_pestanas_vistas` y `mi_portal_solo_admin`. Para quitar copias sobrantes, por FTP.
- Tocar `bvr-event-entries` u otros plugins: los fallos se corrigen aquí.

## 22MW Design Kit (desde la 2.0.0)
- El aspecto es del kit: la copia está en `22mw-admin-kit/` (backend y front) y su versión, en `22mw-admin-kit/KIT-VERSION`. **La copia no se edita.** Se trae con `"/Users/22mw/Local Sites/22mw-design-kit/herramientas/llevar.sh" "<plugin>/22mw-admin-kit" <versión>` (solo versiones con etiqueta) y va en un commit aparte. Si al kit le falta algo, se hace en su repositorio.
- El kit se prepara (`mi_portal_kit()`) y se carga solo en dos sitios: la pantalla Ajustes ▸ Mi portal y la cuenta del cliente con sesión iniciada. En ningún sitio más. Nunca `.vf-kit` en el `body`.
- La caja de la cuenta lleva `.vf-vars` (variables, sin escudo): el contenido de WooCommerce y de otros plugins conserva su HTML. `assets/css/mi-portal.css` es solo la piel de ese HTML, con variables `--vf-*` y selectores `body.woocommerce-account .mp-cuenta …`. Las piezas del kit (caja, menú, cabecera) no se retocan desde el plugin: solo variables.
- Iconos del menú: `assets/icons/` (Lucide, trazo de 1 px), además de los del kit.
- Con varias copias del kit en una web gana la más nueva: al instalar Mi portal, las pantallas de VFWoo y del Bridge usan esta copia. Mirarlo en staging antes de producción.
- `release.yml` mete `22mw-admin-kit/` en el zip y comprueba que está.

## Ajustes (opción `mi_portal_ajustes`)
| Clave | Valores | De fábrica |
|---|---|---|
| `color` | vacío o `#rrggbb` | vacío (el violeta del kit) |
| `modo` | `claro`, `oscuro`, `icono` | `claro` |
| `escritorio` | `tarjetas`, `resumen` | `tarjetas` |
| `grupos`, `items` | como en la 1.2.5 | como en la 1.2.5 |

Lo que falta en la opción guardada se lee con su valor de fábrica (no hay migración). Se guarda solo por `wp_ajax_mi_portal_guardar` (nonce, `manage_options` y `Mi_Portal_Ajustes::limpiar()`, en ese orden). `mi_portal_solo_admin` sigue aparte, sin pantalla.

Filtros: `mi_portal_icono`, `mi_portal_etiqueta_titulo`, `mi_portal_entradilla`, `mi_portal_avisos`, `mi_portal_resumen`, `mi_portal_modo` (`sitio`: la web lleva su propio botón), `mi_portal_endpoints_con_fetch`, `mi_portal_endpoints_sin_fetch`; acción `mi_portal_escritorio_vacio`. Cambios de cada versión: `CHANGELOG.md`.

## Pestañas de otros plugins en los ajustes
- Hay plugins que añaden su pestaña solo en la cuenta y no en el administrador (WooCommerce Subscriptions). Para que salgan en Ajustes ▸ Mi portal, `Mi_Portal_Ajustes::recordar()` apunta en la opción `mi_portal_pestanas_vistas` las pestañas que ve el menú de la cuenta (dirección, nombre y fecha). Vale para cualquier plugin: no hay casos especiales.
- Solo escribe cuando aparece una pestaña nueva o, como mucho, una vez al día. Una pestaña que deja de verse 90 días (`DIAS_VISTA`) se olvida, con su ajuste, en el siguiente guardado.
- `limpiar()` nunca pierde el ajuste de una pestaña conocida que no venía en el formulario: `reponer()` la deja donde estaba.

## Cambio de pestaña sin recargar
- Regla: **ante la duda, recarga entera**. Mejor una recarga que una pestaña mal pintada (en la 1.2.5 se cambiaba solo el contenido y la pestaña de otro plugin llegaba sin sus hojas, sus scripts ni sus clases del `body`).
- Sin recargar solo se cambian el escritorio y las pestañas de WooCommerce de `Mi_Portal_Menu::CON_FETCH`. La pestaña de otro plugin es un enlace normal, salvo que ese plugin la añada con `mi_portal_endpoints_con_fetch`. `mi_portal_endpoints_sin_fetch` manda sobre lo anterior. Subpáginas (una dirección concreta, añadir método de pago, ver pedido) y webs sin enlaces permanentes: siempre con recarga.
- Aun así, antes de cambiar el contenido se compara la página abierta con la que llega: `Mi_Portal_Menu::pagina()` imprime en el pie la huella de las hojas, los scripts y las clases del `body`, y `assets/js/mi-portal.js` mira además que no falte ningún archivo, `<style>` ni script en línea. Si algo no coincide, recarga. La versión de un archivo (`?ver=`) no cuenta: hay plugins que ponen la hora (Support Genix con `WP_DEBUG`).
- Al cambiar se ponen al día las clases del `body`, el título de la pestaña del navegador y el título del tema.
- Prueba: `node tests/pestanas.mjs https://web/mi-cuenta/` (Node 22 o superior y Chrome; no instala nada ni cambia nada en la web). Abre cada pestaña con su dirección y desde el menú, compara estilos calculados y captura, y hace una ida y vuelta con el botón atrás. La sesión va por variables de entorno (`MP_USUARIO` y `MP_CLAVE`, o `MP_COOKIE`; `MP_AUTH` si la web pide contraseña): nunca en un archivo. Opciones, en la cabecera del archivo. Repetirla en staging tras tocar este código o al instalar un plugin que añada pestañas.

## El título de la página
- Con algunos temas se ven dos títulos: el de la página, que pone el tema, y el de la caja de la cuenta. **No se toca**: depende de cada tema, y se resuelve en el tema de cada web (escondiendo su título en Mi cuenta).
- El texto del título de la caja se cambia con el filtro `mi_portal_etiqueta_titulo` (texto y endpoint). No sirve para quitarlo: con un texto vacío queda el título vacío en la página.

## Traducción
Textos con `__()` y dominio `mi-portal`; plantilla en `languages/mi-portal.pot` (originales en español); regenerar con `xgettext` al añadir textos (con `LC_ALL=en_US.UTF-8`, `--from-code=UTF-8` y sin `--omit-header`: si no, pierde los acentos; después se le pone la cabecera de siempre). Los nombres escritos en el panel (pestañas, grupos) se registran en WPML, contexto «Mi portal (ajustes)».

## Verificación
No hay un WordPress de pruebas aquí: la comprobación real (QR de «ver pedido», idiomas, menú móvil, otros plugins con el kit, el tema de cada web) se hace en staging. La 2.0.0 se probó en local con WordPress y WooCommerce simulados y un navegador sin ventana; eso no sustituye a staging. El cambio de pestaña se comprueba con `tests/pestanas.mjs` (ver «Cambio de pestaña sin recargar»). Decir siempre qué se probó y qué no.
