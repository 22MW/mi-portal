/*
 * Mi portal · tablas en fichas y cambio de pestaña sin recargar (si algo falla, se carga la página normal).
 * El menú, su desplegable de móvil y el botón de día y noche son del 22MW Design Kit: aquí no se repiten.
 */
(function () {
  'use strict';
  var CAJA = '.mp-cuenta', NAV = CAJA + ' .woocommerce-MyAccount-navigation', CONTENIDO = CAJA + ' .woocommerce-MyAccount-content', CABECERA = CAJA + ' .mp-cabecera';
  var caja = document.querySelector(CAJA), nav = document.querySelector(NAV);
  if (!caja || !nav) { return; }
  var cfg = window.miPortal || {};

  /* ---------- tablas: la celda sin data-title toma el título de su columna (lo leen las fichas) ---------- */
  function tablas() {
    // Las tablas de una zona del kit (las de otro plugin) las lleva el kit, no esta hoja.
    return [].filter.call(document.querySelectorAll(CONTENIDO + ' table'), function (t) { return !t.closest('.vf-kit'); });
  }
  function etiquetarTablas() {
    tablas().forEach(function (t) {
      var ths = [].map.call(t.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
      if (!ths.length) { return; }
      [].forEach.call(t.querySelectorAll('tbody tr'), function (tr) {
        [].forEach.call(tr.children, function (td, i) {
          if (!td.hasAttribute('data-title') && ths[i]) { td.setAttribute('data-title', ths[i]); }
        });
      });
    });
  }
  /* ---------- tablas: si una tabla no cabe en su caja (o queda muy apretada), pasa a fichas (.mp-tarjetas) ---------- */
  var MP_ANCHO_TABLA = 640; // por debajo de este ancho útil (px) las tablas pasan a fichas
  function ajustarTablas() {
    tablas().forEach(function (t) {
      if (t.querySelector('tfoot') || !t.querySelector('thead th')) { return; }
      var marco = t.closest(CONTENIDO), cs = getComputedStyle(marco);
      var ancho = marco.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
      t.classList.remove('mp-tarjetas');
      // Misma regla para todas las tablas (Pedidos, Reservas…), solo según el ancho de la caja, para que se vean igual en cada pantalla.
      // Si una tabla desborda aunque haya sitio, pasa a fichas igualmente para no tener scroll horizontal.
      var desborda = t.offsetWidth > ancho + 1;
      t.classList.toggle('mp-tarjetas', ancho < MP_ANCHO_TABLA || desborda);
    });
  }
  var temporizador;
  addEventListener('resize', function () { clearTimeout(temporizador); temporizador = setTimeout(ajustarTablas, 120); });
  addEventListener('load', ajustarTablas);
  etiquetarTablas();
  ajustarTablas();

  /* ---------- cambio de pestaña sin recargar ---------- */
  var ocupado = false;
  var limpia = function (u) { return u.split('#')[0].split('?')[0].replace(/\/$/, ''); };
  var PROHIBIDOS = ['cancel_order', 'wc-ajax', 'add-to-cart', 'wc_order_attribution', 'pay_for_order', 'order_again', 'download_file', 'subscription_renewal', 'reactivate', 'do_action', 'customer-logout', '_wpnonce'];

  // Endpoints (slugs que llegan desde PHP en cfg.sinFetch) que se abren con recarga completa: ruta tras la base o parámetro de la URL.
  function sinFetch(url) {
    var lista = cfg.sinFetch || [];
    if (!lista.length) { return false; }
    var tramo = url.pathname.slice((cfg.base || '').length).replace(/^\/+/, '').split('/')[0];
    try { tramo = decodeURIComponent(tramo); } catch (e) {}
    for (var i = 0; i < lista.length; i++) { if (tramo === lista[i] || url.searchParams.has(lista[i])) { return true; } }
    return false;
  }

  // Solo se cambian sin recargar el escritorio y las pestañas de WooCommerce que llegan en cfg.conFetch (su contenido
  // es HTML sin más), en su primera pantalla o en una de sus páginas (pedidos/2). La pestaña de otro plugin se abre
  // como cualquier enlace: puede traer sus archivos o necesitar que un script la prepare al cargar.
  function permitida(url) {
    var lista = cfg.conFetch;
    if (!lista || !cfg.base || url.pathname.indexOf(cfg.base) !== 0) { return false; }
    var tramos = url.pathname.slice(cfg.base.length).split('/').filter(Boolean);
    if (!tramos.length) { return true; }
    var slug = tramos[0];
    try { slug = decodeURIComponent(slug); } catch (e) {}
    return lista.indexOf(slug) > -1 && (tramos.length === 1 || (tramos.length === 2 && /^\d+$/.test(tramos[1])));
  }

  function esSegura(a) {
    if (!a || !a.href || a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-vf-modal')) { return false; }
    var url;
    try { url = new URL(a.href); } catch (e) { return false; }
    if (url.host !== location.host || (cfg.base && url.pathname.indexOf(cfg.base) !== 0)) { return false; }
    if (['pdf', 'zip', 'docx', 'xlsx', 'png', 'jpg', 'jpeg'].indexOf(url.pathname.split('.').pop().toLowerCase()) > -1) { return false; }
    for (var i = 0; i < PROHIBIDOS.length; i++) { if (a.href.indexOf(PROHIBIDOS[i]) > -1) { return false; } }
    if (sinFetch(url) || !permitida(url)) { return false; }
    return !a.closest('form');
  }

  function cargando(on) {
    var c = document.querySelector(CONTENIDO);
    if (!c) { return; }
    c.classList.toggle('mp-cambiando', on);
    if (on) { c.setAttribute('aria-busy', 'true'); } else { c.removeAttribute('aria-busy'); }
    var previo = caja.querySelector('.mp-cargando');
    if (!on) { if (previo) { previo.remove(); } return; }
    if (previo) { return; }
    var aviso = document.createElement('div'), texto = document.createElement('span');
    aviso.className = 'mp-cargando';
    aviso.setAttribute('role', 'status');
    aviso.innerHTML = '<span class="mp-puntos" aria-hidden="true"><i></i><i></i><i></i></span>';
    texto.className = 'mp-sr';
    texto.textContent = cfg.cargando || '';
    aviso.appendChild(texto);
    caja.appendChild(aviso); // dentro de la caja: ahí están las variables del kit (día, noche y marca)
  }

  /* ---------- ¿la pestaña que llega se vería igual que abierta con su dirección? ----------
     Solo se cambia el contenido de la caja; el resto de la página (hojas, scripts, clases del body) es el de la pestaña
     que se abrió primero. Si a la página abierta le falta algo de la nueva, o sus hojas o sus scripts no son los
     mismos, la pestaña se abre con recarga completa: mejor una recarga que una pestaña mal pintada. */

  // Lo que el servidor dice de una página: las huellas de sus hojas y de sus scripts y las clases del body
  // (Mi_Portal_Menu::pagina()).
  function pagina(doc) {
    var el = doc.getElementById('mi-portal-pagina');
    try { return el ? JSON.parse(el.textContent) : null; } catch (e) { return null; }
  }
  // La de la página abierta se lee al primer cambio de pestaña: va al final de la página, después de este script.
  var servidor;
  function abierta() {
    if (servidor === undefined) { servidor = pagina(document); }
    return servidor;
  }

  // La dirección de un archivo sin su versión (?ver=): hay plugins que la cambian en cada visita y el archivo es el mismo.
  function sinVersion(valor, base) {
    try { var u = new URL(valor, base); u.searchParams.delete('ver'); u.hash = ''; return u.href; } catch (e) { return ''; }
  }
  var ARCHIVOS = 'link[rel~="stylesheet"][href], script[src]';
  function direccion(el, base) { return sinVersion(el.getAttribute('href') || el.getAttribute('src'), base); }

  // ¿A la página abierta le falta algo que la pestaña nueva trae fuera del contenido? Una hoja o un script con
  // dirección, un bloque <style> (wp_add_inline_style) o un script en línea con nombre (wp_localize_script).
  // Lo que va dentro de un <noscript> no cuenta: con scripts el navegador no lo usa. En la página abierta es texto,
  // pero en la que llega (un documento sin scripts) son elementos: WooCommerce pone así un <style> en todas las
  // páginas, y contarlo hacía recargar siempre.
  function leFalta(doc, base) {
    var archivos = {}, estilos = {};
    [].forEach.call(document.querySelectorAll(ARCHIVOS), function (el) { archivos[direccion(el, location.href)] = true; });
    [].forEach.call(document.querySelectorAll('style'), function (el) { estilos[el.textContent.trim()] = true; });
    var contenido = doc.querySelector(CONTENIDO);
    return [].some.call(doc.querySelectorAll(ARCHIVOS + ', style, script[id]:not([src])'), function (el) {
      if (el.closest('noscript')) { return false; }
      if (el.matches(ARCHIVOS)) { return !archivos[direccion(el, base)]; }
      if (contenido && contenido.contains(el)) { return false; } // llega con el contenido
      if (el.matches('style')) { var texto = el.textContent.trim(); return texto !== '' && !estilos[texto]; }
      return !document.getElementById(el.id);
    });
  }

  // Las clases del body que pone el servidor cambian con la pestaña (woocommerce-orders…): se quitan las de la
  // página anterior y se ponen las de la nueva. Las que añaden los scripts no se tocan.
  function ponerClases(nueva) {
    var antes = servidor.clases || [], ahora = nueva.clases || [];
    antes.forEach(function (c) { if (ahora.indexOf(c) === -1) { try { document.body.classList.remove(c); } catch (e) {} } });
    ahora.forEach(function (c) { if (antes.indexOf(c) === -1) { try { document.body.classList.add(c); } catch (e) {} } });
  }

  // El título que el tema pone fuera de la caja (WooCommerce le da el nombre de la pestaña) se copia de la página nueva.
  function titulosDelTema(doc) {
    var deFuera = function (d) { return [].filter.call(d.querySelectorAll('h1'), function (h) { return !h.closest(CAJA); }); };
    var viejos = deFuera(document), nuevos = deFuera(doc);
    if (viejos.length !== nuevos.length) { return; }
    viejos.forEach(function (h, i) { if (h.innerHTML !== nuevos[i].innerHTML) { h.innerHTML = nuevos[i].innerHTML; } });
  }

  // La pestaña abierta del menú: se copia de la página nueva (así «ver un pedido» deja marcado «Pedidos»).
  function marcarActiva(doc, url) {
    var estado = {}, destino = limpia(url), hay = false;
    if (doc) {
      [].forEach.call(doc.querySelectorAll(NAV + ' a[href]'), function (a) {
        estado[limpia(a.href)] = { clase: a.parentNode.className, actual: a.hasAttribute('aria-current') };
        hay = true;
      });
    }
    [].forEach.call(nav.querySelectorAll('a.vf-acct__link'), function (a) {
      var li = a.parentNode, e = hay ? estado[limpia(a.href)] : null;
      var es = e ? e.actual : limpia(a.href) === destino;
      if (e) { li.className = e.clase; } else { li.classList.toggle('is-active', es); }
      if (es) { a.setAttribute('aria-current', 'page'); } else { a.removeAttribute('aria-current'); }
    });
  }

  function ejecutarScripts(el) {
    [].forEach.call(el.querySelectorAll('script'), function (viejo) {
      var nuevo = document.createElement('script');
      [].forEach.call(viejo.attributes, function (at) { nuevo.setAttribute(at.name, at.value); });
      nuevo.textContent = viejo.textContent;
      viejo.parentNode.replaceChild(nuevo, viejo);
    });
  }

  function cargar(url, empujar) {
    if (ocupado) { return; }
    ocupado = true; cargando(true);
    fetch(url, { credentials: 'same-origin' })
      .then(function (r) {
        if (!r.ok) { throw new Error('estado ' + r.status); }
        return r.text();
      })
      .then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var nuevo = doc.querySelector(CONTENIDO), actual = document.querySelector(CONTENIDO);
        var cabNueva = doc.querySelector(CABECERA), cabActual = document.querySelector(CABECERA);
        var llega = pagina(doc);
        if (!nuevo || !actual || !cabNueva || !cabActual || !llega || llega.estilos !== servidor.estilos || llega.scripts !== servidor.scripts || leFalta(doc, url)) { entera(url, empujar); return; }
        var cabecera = document.importNode(cabNueva, true);
        cabActual.parentNode.replaceChild(cabecera, cabActual);
        actual.className = nuevo.className;
        actual.innerHTML = nuevo.innerHTML;
        ejecutarScripts(actual);
        etiquetarTablas();
        ajustarTablas();
        // Las piezas del kit que llegan (las de otro plugin, el escritorio) arrancan su comportamiento.
        if (window.vfKit && window.vfKit.mount) { window.vfKit.mount(cabecera); window.vfKit.mount(actual); }
        ponerClases(llega);
        servidor = llega;
        titulosDelTema(doc);
        if (doc.title) { document.title = doc.title; }
        if (empujar) { history.pushState({ miPortal: url }, '', url); }
        marcarActiva(doc, url);
        scrollTo(0, 0);
        cargando(false); ocupado = false;
      })
      .catch(function () { ocupado = false; entera(url, empujar); });
  }
  // Recarga completa: al pulsar un enlace se va a su dirección; con el botón atrás la dirección ya es esa.
  function entera(url, empujar) {
    if (empujar) { location.href = url; } else { location.reload(); }
  }
  // Al irse con recarga completa, la página se queda con el aviso de «cargando» y, en el móvil, con el menú abierto.
  // Si el navegador la guarda y vuelve a ella con el botón atrás, llega tal como se fue: se quita el aviso, se
  // pliega el menú y vuelve a atender los enlaces.
  addEventListener('pageshow', function (e) {
    if (e.persisted) { ocupado = false; cargando(false); plegarMenu(); }
  });

  // Cuando el menú es un desplegable, al elegir una pestaña se pliega. Cuándo lo es lo decide el kit: entonces se
  // ve su título («Tu cuenta»); con el menú al lado, el kit lo esconde.
  function plegarMenu() {
    var desplegable = nav.querySelector('.vf-acct__box'), titulo = nav.querySelector('.vf-acct__toggle');
    if (desplegable && titulo && getComputedStyle(titulo).display !== 'none') { desplegable.open = false; }
  }

  function alPulsar(e) {
    if (e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
    var a = e.target.closest('a');
    if (!a || !caja.contains(a)) { return; }
    if (!esSegura(a) || limpia(a.href) === limpia(location.href)) { return; }
    // Desde la pestaña de otro plugin, o sin la huella del servidor con que comparar, el enlace se abre como cualquiera.
    if (!permitida(new URL(location.href)) || !abierta()) { return; }
    e.preventDefault();
    if (nav.contains(a)) { plegarMenu(); }
    cargar(a.href, true);
  }

  if (window.fetch && window.DOMParser && history.pushState) {
    // Un solo oído en la caja: vale para el menú, las migas, el escritorio y el contenido, también el que llega después.
    caja.addEventListener('click', alPulsar);
    history.replaceState({ miPortal: location.href }, '', location.href);
    addEventListener('popstate', function (e) {
      if (!e.state || !e.state.miPortal) { return; }
      var destino;
      try { destino = new URL(e.state.miPortal, location.href); } catch (err) { destino = null; }
      if (!abierta() || !destino || sinFetch(destino) || !permitida(destino)) { location.reload(); return; }
      cargar(e.state.miPortal, false);
    });
  }
})();
