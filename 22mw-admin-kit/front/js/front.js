/*
 * 22MW Design Kit 2.6.0-rc.2 — comportamiento de la parte front.
 * Guía: ../../README.md (punto 5 c). Va después de js/admin-kit.js (usa vfKit.modal). Sin dependencias.
 *
 *   data-vf-acct                 en nav.vf-acct__nav: su desplegable (details.vf-acct__box) queda abierto desde
 *                                1100 px y plegado por debajo. Sin script, abierto.
 *   data-vf-modal="id"           en un botón o un enlace: abre en la ventana del kit el contenido de la pieza con
 *                                ese id (un <template>, o cualquier pieza que sin script se ve en la página).
 *                                En la pieza: data-vf-modal-title (título de la ventana) y data-vf-modal-wide (ancha).
 *   data-vf-modal-close          en un botón de dentro: cierra la ventana.
 *   Pasos (vf-stepper)           un enlace a algo que está dentro de un paso plegado abre antes ese paso.
 */
(function () {
  'use strict';

  /* ---------- Menú de la cuenta: abierto desde 1100 px, plegado por debajo ---------- */
  var wide = window.matchMedia ? window.matchMedia('(min-width: 1100px)') : null;
  function acct(root) {
    (root || document).querySelectorAll('[data-vf-acct]').forEach(function (nav) {
      var box = nav.matches('details') ? nav : nav.querySelector('.vf-acct__box');
      if (!box || box.vfAcct || !wide) { return; }
      box.vfAcct = true;
      var fit = function () { box.open = wide.matches; };
      fit();
      if (wide.addEventListener) { wide.addEventListener('change', fit); }
    });
  }

  /* ---------- Ventana declarativa: data-vf-modal="id" abre esa pieza en vfKit.modal ---------- */
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-vf-modal], [data-vf-modal-close]') : null;
    if (!b || !window.vfKit || !window.vfKit.modal) { return; }
    if (b.hasAttribute('data-vf-modal-close')) { e.preventDefault(); window.vfKit.modal.close(); return; }
    var t = document.getElementById(b.getAttribute('data-vf-modal'));
    if (!t) { return; }
    e.preventDefault();
    var inside = t.content ? t.content.cloneNode(true) : document.createDocumentFragment();
    if (!t.content) { Array.prototype.forEach.call(t.childNodes, function (n) { inside.appendChild(n.cloneNode(true)); }); }
    var body = window.vfKit.modal.open({ title: t.getAttribute('data-vf-modal-title') || '', content: inside, buttons: false, wide: t.hasAttribute('data-vf-modal-wide') });
    if (body && window.vfKit.mount) { window.vfKit.mount(body); }
  });

  /* ---------- Pasos: un enlace a algo de dentro de un paso plegado lo abre antes ---------- */
  function openStep() {
    var id = window.location.hash.slice(1), to = null;
    try { to = id ? document.getElementById(decodeURIComponent(id)) : null; } catch (err) { to = null; }
    var box = to && to.closest('.vf-stepper__box');
    if (box && !box.open) { box.open = true; to.scrollIntoView(); }
  }

  function start() { acct(document); openStep(); }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
  window.addEventListener('hashchange', openStep);
  // Para lo que llega después (una respuesta del servidor que trae otro menú).
  if (window.vfKit) { window.vfKit.front = { acct: acct }; }
})();
