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

  function esSegura(a) {
    if (!a || !a.href || a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-vf-modal')) { return false; }
    var url;
    try { url = new URL(a.href); } catch (e) { return false; }
    if (url.host !== location.host || (cfg.base && url.pathname.indexOf(cfg.base) !== 0)) { return false; }
    if (['pdf', 'zip', 'docx', 'xlsx', 'png', 'jpg', 'jpeg'].indexOf(url.pathname.split('.').pop().toLowerCase()) > -1) { return false; }
    for (var i = 0; i < PROHIBIDOS.length; i++) { if (a.href.indexOf(PROHIBIDOS[i]) > -1) { return false; } }
    if (sinFetch(url)) { return false; }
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

  // Hojas de estilo y scripts con dirección que trae un documento.
  function archivos(doc) {
    var lista = [];
    [].forEach.call(doc.querySelectorAll('link[rel~="stylesheet"][href], script[src]'), function (el) {
      var valor = el.getAttribute('href') || el.getAttribute('src');
      try { lista.push(new URL(valor, location.href).href); } catch (e) {}
    });
    return lista;
  }
  // ¿La pestaña nueva trae una hoja o un script que esta página no ha cargado? Entonces se abre con recarga completa:
  // así la pestaña de otro plugin llega con sus archivos, sin tener que apuntarla en ningún sitio.
  function traeArchivosNuevos(doc) {
    var cargados = archivos(document);
    return archivos(doc).some(function (u) { return cargados.indexOf(u) === -1; });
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
        if (!nuevo || !actual || !cabNueva || !cabActual || traeArchivosNuevos(doc)) { location.href = url; return; }
        var cabecera = document.importNode(cabNueva, true);
        cabActual.parentNode.replaceChild(cabecera, cabActual);
        actual.className = nuevo.className;
        actual.innerHTML = nuevo.innerHTML;
        ejecutarScripts(actual);
        etiquetarTablas();
        ajustarTablas();
        // Las piezas del kit que llegan (las de otro plugin, el escritorio) arrancan su comportamiento.
        if (window.vfKit && window.vfKit.mount) { window.vfKit.mount(cabecera); window.vfKit.mount(actual); }
        if (doc.title) { document.title = doc.title; }
        if (empujar) { history.pushState({ miPortal: url }, '', url); }
        marcarActiva(doc, url);
        scrollTo(0, 0);
        cargando(false); ocupado = false;
      })
      .catch(function () { ocupado = false; location.href = url; });
  }

  // En pantallas estrechas el menú es un desplegable del kit: al elegir una pestaña se pliega.
  function plegarMenu() {
    var desplegable = nav.querySelector('.vf-acct__box');
    if (desplegable && window.matchMedia && !window.matchMedia('(min-width: 1100px)').matches) { desplegable.open = false; }
  }

  function alPulsar(e) {
    if (e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
    var a = e.target.closest('a');
    if (!a || !caja.contains(a)) { return; }
    if (!esSegura(a) || limpia(a.href) === limpia(location.href)) { return; }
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
      if (destino && sinFetch(destino)) { location.reload(); return; }
      cargar(e.state.miPortal, false);
    });
  }
})();
