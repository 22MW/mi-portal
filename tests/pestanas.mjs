#!/usr/bin/env node
/*
 * Mi portal · prueba del cambio de pestaña sin recargar.
 *
 * Abre cada pestaña de Mi cuenta de dos formas, con su dirección y desde el menú, y compara los estilos calculados
 * de la página y una captura: tienen que ser iguales. Después hace una ida y vuelta entre dos pestañas y pulsa atrás.
 * No cambia nada en la web: solo abre páginas y pulsa enlaces del menú (nunca «Salir»).
 *
 * Hace falta Node 22 o superior y Google Chrome. No instala nada.
 *
 *   node tests/pestanas.mjs https://web/mi-cuenta/ [opciones]
 *
 *   --ancho 1440          ancho de la ventana (390 para móvil)
 *   --solo a,b            solo las pestañas cuya dirección contiene alguno de esos textos
 *   --vuelta a,b          las dos pestañas de la ida y vuelta (por defecto, las dos primeras tras el escritorio)
 *   --salida carpeta      dónde dejar las capturas y el resumen (por defecto, una carpeta temporal)
 *   --perfil carpeta      perfil de Chrome que se conserva (para entrar una vez y repetir la prueba)
 *   --ventana             con ventana: si no hay sesión, espera a que entres y pulses Intro
 *
 * La sesión, sin escribir claves en ningún archivo (variables de entorno):
 *   MP_USUARIO y MP_CLAVE   entra con el formulario de Mi cuenta
 *   MP_COOKIE               «nombre=valor; otra=valor» de una sesión ya abierta
 *   MP_AUTH                 «usuario:clave» si la web pide contraseña antes de enseñarse (staging). Solo se da
 *                           a la web probada y cuando la pide: nunca a otro dominio de los que carga la página
 *   CHROME                  ruta de Chrome, si no está en su sitio habitual
 *
 * Sale con 0 si todo es igual y con 1 si alguna pestaña se ve distinta.
 */
import { spawn } from 'node:child_process';
import { readFileSync, writeFileSync, mkdtempSync, mkdirSync, rmSync, existsSync } from 'node:fs';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { createInterface } from 'node:readline';

const args = process.argv.slice(2);
const opcion = (nombre, defecto) => { const i = args.indexOf('--' + nombre); return i > -1 && args[i + 1] ? args[i + 1] : defecto; };
const BASE = args.find((a) => /^https?:\/\//.test(a));
if (!BASE) { console.error('Falta la dirección de Mi cuenta. Uso: node tests/pestanas.mjs https://web/mi-cuenta/'); process.exit(2); }
const ANCHO = parseInt(opcion('ancho', '1440'), 10), ALTO = 900;
const SOLO = opcion('solo', '').split(',').filter(Boolean);
const VUELTA = opcion('vuelta', '').split(',').filter(Boolean);
const VENTANA = args.includes('--ventana');
const SALIDA = opcion('salida', mkdtempSync(join(tmpdir(), 'mi-portal-pestanas-')));
mkdirSync(SALIDA, { recursive: true });

// Ninguna clave sale en un mensaje ni en el resumen: si aparece en un texto, se tacha.
const SECRETOS = [process.env.MP_AUTH, (process.env.MP_AUTH || '').split(':').slice(1).join(':'), process.env.MP_AUTH && Buffer.from(process.env.MP_AUTH).toString('base64'), process.env.MP_CLAVE, process.env.MP_COOKIE, ...(process.env.MP_COOKIE || '').split(';').map((c) => c.slice(c.indexOf('=') + 1).trim())]
  .filter((x) => x && x.length > 2).sort((a, b) => b.length - a.length);
const tachar = (texto) => SECRETOS.reduce((t, x) => t.split(x).join('•••'), String(texto));
for (const salida of ['log', 'error']) { const escribir = console[salida].bind(console); console[salida] = (...a) => escribir(...a.map(tachar)); }
const ORIGEN = new URL(BASE).origin;
const [AUTH_USUARIO, AUTH_CLAVE] = process.env.MP_AUTH ? [process.env.MP_AUTH.split(':')[0], process.env.MP_AUTH.split(':').slice(1).join(':')] : [null, null];

const CHROME = process.env.CHROME || ['/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser'].find(existsSync);
if (!CHROME) { console.error('No encuentro Chrome: pon su ruta en la variable CHROME.'); process.exit(2); }
const perfilFijo = opcion('perfil', '');
const perfil = perfilFijo || mkdtempSync(join(tmpdir(), 'mi-portal-chrome-'));
// En un perfil que se conserva queda el archivo del puerto de la vez anterior: se quita, o se leería un puerto muerto.
rmSync(join(perfil, 'DevToolsActivePort'), { force: true });
const chrome = spawn(CHROME, [...(VENTANA ? [] : ['--headless=new']), '--remote-debugging-port=0', '--user-data-dir=' + perfil, '--no-first-run', '--no-default-browser-check', '--disable-extensions', '--hide-scrollbars', '--window-size=' + ANCHO + ',' + ALTO, 'about:blank'], { stdio: 'ignore' });
const fin = (codigo) => { try { chrome.kill('SIGTERM'); } catch (e) { /* ya cerrado */ } setTimeout(() => { if (!perfilFijo) { try { rmSync(perfil, { recursive: true, force: true }); } catch (e) { /* nada */ } } process.exit(codigo); }, 300); };
setTimeout(() => { console.error('Más de 9 minutos: se para.'); fin(3); }, 540000).unref();
const pausa = (ms) => new Promise((ok) => setTimeout(ok, ms));
let puerto = null;
for (let i = 0; i < 150 && !puerto; i++) { await pausa(100); const f = join(perfil, 'DevToolsActivePort'); if (existsSync(f)) { puerto = readFileSync(f, 'utf8').split('\n')[0]; } }
if (!puerto) { console.error('Chrome no abre.'); fin(2); }

const sinCola = (u) => { try { const x = new URL(u); x.hash = ''; return x.href.replace(/\/$/, ''); } catch (e) { return u; } };

/* ---------- una pestaña del navegador ---------- */
async function abrir() {
  const p = await (await fetch('http://127.0.0.1:' + puerto + '/json/new?about:blank', { method: 'PUT' })).json();
  const ws = new WebSocket(p.webSocketDebuggerUrl);
  await new Promise((ok, ko) => { ws.onopen = ok; ws.onerror = ko; });
  const t = { n: 0, esp: new Map(), errores: [], cargas: 0, pedidas: [], claveDada: new Set() };
  ws.onmessage = (m) => {
    const d = JSON.parse(m.data);
    if (d.id && t.esp.has(d.id)) { const { ok, ko } = t.esp.get(d.id); t.esp.delete(d.id); if (d.error) { ko(new Error(d.error.message)); } else { ok(d.result); } return; }
    if (d.method === 'Runtime.consoleAPICalled' && ['error', 'assert'].includes(d.params.type)) { t.errores.push('consola: ' + d.params.args.map((a) => a.value ?? a.description ?? '').join(' ').slice(0, 300)); }
    if (d.method === 'Runtime.exceptionThrown') { t.errores.push('excepción: ' + (d.params.exceptionDetails.exception?.description || d.params.exceptionDetails.text).slice(0, 300)); }
    if (d.method === 'Network.requestWillBeSent' && ['Document', 'Fetch', 'XHR'].includes(d.params.type)) { t.pedidas.push(sinCola(d.params.request.url)); }
    if (d.method === 'Network.responseReceived' && d.params.response.status >= 400 && ['Document', 'Stylesheet', 'Script', 'Fetch', 'XHR'].includes(d.params.type)) { t.errores.push('red ' + d.params.response.status + ': ' + d.params.response.url); }
    if (d.method === 'Page.frameNavigated' && !d.params.frame.parentId) { t.cargas++; }
    // Con MP_AUTH solo se miran las peticiones a la web probada. La contraseña se da cuando esa web la pide (no un
    // proxy ni otro dominio) y una vez por petición: si no vale, no se insiste.
    if (d.method === 'Fetch.requestPaused') { t.cdp('Fetch.continueRequest', { requestId: d.params.requestId }).catch(() => {}); }
    if (d.method === 'Fetch.authRequired') {
      const reto = d.params.authChallenge, id = d.params.requestId;
      let suya = false;
      try { suya = 'Server' === reto.source && reto.origin === ORIGEN && new URL(d.params.request.url).origin === ORIGEN && !t.claveDada.has(id); } catch (e) { suya = false; }
      t.claveDada.add(id);
      t.cdp('Fetch.continueWithAuth', { requestId: id, authChallengeResponse: suya ? { response: 'ProvideCredentials', username: AUTH_USUARIO, password: AUTH_CLAVE } : { response: 'CancelAuth' } }).catch(() => {});
    }
  };
  t.cdp = (method, params = {}) => new Promise((ok, ko) => { const id = ++t.n; t.esp.set(id, { ok, ko }); ws.send(JSON.stringify({ id, method, params })); });
  t.ev = async (expr) => { const r = await t.cdp('Runtime.evaluate', { expression: expr, returnByValue: true, awaitPromise: true, userGesture: true }); if (r.exceptionDetails) { throw new Error(JSON.stringify(r.exceptionDetails).slice(0, 400)); } return r.result.value; };
  t.cerrar = async () => { ws.close(); await fetch('http://127.0.0.1:' + puerto + '/json/close/' + p.id); };
  await t.cdp('Page.enable'); await t.cdp('Runtime.enable'); await t.cdp('Network.enable');
  await t.cdp('Emulation.setDeviceMetricsOverride', { width: ANCHO, height: ALTO, deviceScaleFactor: 1, mobile: ANCHO < 600 });
  if (AUTH_USUARIO !== null) { await t.cdp('Fetch.enable', { patterns: [{ urlPattern: ORIGEN + '/*' }], handleAuthRequests: true }); }
  // Quieta: en la dirección esperada, cargada, con las letras puestas y sin un cambio de pestaña a medias.
  t.quieta = async (destino) => {
    let seguidas = 0;
    for (let i = 0; i < 200 && seguidas < 4; i++) {
      await pausa(120);
      let bien = false;
      try { bien = await t.ev('document.readyState === "complete" && document.fonts.status === "loaded" && !document.querySelector(".mp-cargando, [aria-busy=true]")' + (destino ? ' && ' + JSON.stringify(sinCola(destino)) + ' === location.href.split("#")[0].replace(/\\/$/, "")' : '')); } catch (e) { bien = false; }
      seguidas = bien ? seguidas + 1 : 0;
    }
    return seguidas >= 4;
  };
  t.ir = async (url) => { await t.cdp('Page.navigate', { url }); return t.quieta(url); };
  return t;
}

/* ---------- lo que se mira de una página ---------- */
// Los estilos calculados de la página, del body, de los títulos del tema y de todo lo que hay en la caja de la cuenta
// (también ::before y ::after). Lo medido se queda en la página (window.__mp) y aquí llega una huella por elemento.
const MEDIR = `(() => {
  const caja = document.querySelector('.mp-cuenta') || document.querySelector('.woocommerce');
  if (!caja) { return null; }
  const fuera = [document.documentElement, document.body];
  for (let e = caja.parentElement; e && e !== document.body; e = e.parentElement) { fuera.push(e); }
  document.querySelectorAll('h1').forEach((h) => { if (!caja.contains(h)) { fuera.push(h); } });
  const els = fuera.concat([caja], [...caja.querySelectorAll('*')].filter((e) => !e.matches('script, style, link, template, .mp-cargando, .mp-cargando *')));
  const nombre = (e) => (e === document.body || e === document.documentElement) ? e.tagName.toLowerCase() : e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + (typeof e.className === 'string' && e.className.trim() ? '.' + e.className.trim().split(/\\s+/).join('.') : '');
  const valores = (e, pseudo) => { const cs = getComputedStyle(e, pseudo || null); if (pseudo && (cs.content === 'none' || cs.content === 'normal')) { return null; } const v = {}; for (let i = 0; i < cs.length; i++) { v[cs[i]] = cs.getPropertyValue(cs[i]); } return v; };
  const huella = (v) => { if (!v) { return '0'; } let h = 5381; const s = Object.keys(v).sort().map((k) => k + ':' + v[k]).join(';'); for (let i = 0; i < s.length; i++) { h = ((h << 5) + h + s.charCodeAt(i)) | 0; } return String(h); };
  const medido = els.map((e) => [valores(e), valores(e, '::before'), valores(e, '::after')]);
  window.__mp = { medido }; // lo medido se queda aquí: si algo no coincide, se pide solo ese elemento
  return { titulo: document.title, clases: document.body.className, h1: [...document.querySelectorAll('h1')].filter((h) => !caja.contains(h)).map((h) => h.textContent.trim()), alto: Math.max(document.documentElement.scrollHeight, document.body.scrollHeight),
    lista: els.map((e, i) => [nombre(e), huella(medido[i][0]), huella(medido[i][1]), huella(medido[i][2]), e.children.length ? '' : e.textContent.trim().slice(0, 80)]) };
})()`;

async function mirar(t) {
  await t.ev('scrollTo(0, 0)');
  const m = await t.ev(MEDIR);
  if (!m) { return null; }
  const foto = await t.cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true, clip: { x: 0, y: 0, width: ANCHO, height: Math.min(m.alto, 8000), scale: 1 } });
  m.foto = foto.data;
  return m;
}

// Qué propiedades cambian en un elemento entre las dos páginas (las dos siguen abiertas, con lo que midieron).
async function propiedades(a, b, i, pseudo) {
  const k = { '': 0, '::before': 1, '::after': 2 }[pseudo];
  const pedir = (t) => t.ev('JSON.stringify(window.__mp.medido[' + i + '][' + k + '] || {})').then(JSON.parse).catch(() => ({}));
  const [va, vb] = [await pedir(a), await pedir(b)];
  return [...new Set([...Object.keys(va), ...Object.keys(vb)])].filter((k) => va[k] !== vb[k]).slice(0, 6).map((k) => k + ': «' + (va[k] ?? '—') + '» con su dirección, «' + (vb[k] ?? '—') + '» desde el menú');
}

const TONO = 12; // diferencia de tono que no cuenta al comparar dos capturas (suavizado de los bordes)
let lienzo = null; // una pestaña en blanco para comparar las capturas punto a punto
async function puntosDistintos(a, b) {
  if (a === b) { return 0; }
  lienzo = lienzo || await abrir();
  return lienzo.ev(`(async () => {
    const leer = async (d) => { const i = new Image(); i.src = 'data:image/png;base64,' + d; await i.decode(); const c = document.createElement('canvas'); c.width = i.width; c.height = i.height; const x = c.getContext('2d'); x.drawImage(i, 0, 0); return x.getImageData(0, 0, i.width, i.height); };
    const [p, q] = [await leer(${JSON.stringify(a)}), await leer(${JSON.stringify(b)})];
    if (p.width !== q.width || p.height !== q.height) { return -1; }
    // Un borde redondeado se suaviza con tonos que varían un poco de una carga a otra: hasta ${TONO} de 255 no cuenta.
    let n = 0; for (let i = 0; i < p.data.length; i += 4) { if (Math.max(Math.abs(p.data[i] - q.data[i]), Math.abs(p.data[i + 1] - q.data[i + 1]), Math.abs(p.data[i + 2] - q.data[i + 2]), Math.abs(p.data[i + 3] - q.data[i + 3])) > ${TONO}) { n++; } }
    return n;
  })()`);
}

// Compara lo visto con su dirección (a) y desde el menú (b). Devuelve la lista de diferencias (vacía: iguales).
async function comparar(nombre, ta, a, tb, b) {
  const dif = [];
  if (!a || !b) { return ['no se encuentra la caja de la cuenta en una de las dos páginas']; }
  if (a.titulo !== b.titulo) { dif.push('título de la página: «' + a.titulo + '» / «' + b.titulo + '»'); }
  if (a.h1.join(' | ') !== b.h1.join(' | ')) { dif.push('título del tema: «' + a.h1.join(' | ') + '» / «' + b.h1.join(' | ') + '»'); }
  if (a.clases.split(/\s+/).sort().join(' ') !== b.clases.split(/\s+/).sort().join(' ')) { dif.push('clases del body: «' + a.clases + '» / «' + b.clases + '»'); }
  if (a.lista.length !== b.lista.length) { dif.push('la página no tiene los mismos elementos: ' + a.lista.length + ' con su dirección y ' + b.lista.length + ' desde el menú'); }
  let distintos = 0;
  for (let i = 0; i < Math.min(a.lista.length, b.lista.length); i++) {
    const [x, y] = [a.lista[i], b.lista[i]];
    if (x[0] !== y[0]) { dif.push('elemento ' + i + ': «' + x[0] + '» / «' + y[0] + '»'); break; }
    if (x[4] !== y[4]) { dif.push('texto de ' + x[0] + ': «' + x[4] + '» / «' + y[4] + '»'); }
    for (const [k, pseudo] of [[1, ''], [2, '::before'], [3, '::after']]) {
      if (x[k] !== y[k] && ++distintos <= 5) { dif.push('estilos de ' + x[0] + pseudo + ' → ' + (await propiedades(ta, tb, i, pseudo)).join('; ')); }
    }
  }
  if (distintos > 5) { dif.push('… y ' + (distintos - 5) + ' elementos más con estilos distintos'); }
  const puntos = await puntosDistintos(a.foto, b.foto);
  if (puntos !== 0) { dif.push(puntos < 0 ? 'las capturas no miden lo mismo' : 'las capturas difieren en ' + puntos + ' puntos'); }
  if (dif.length) {
    const base = join(SALIDA, nombre.replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '').toLowerCase());
    writeFileSync(base + '-con-su-direccion.png', Buffer.from(a.foto, 'base64'));
    writeFileSync(base + '-desde-el-menu.png', Buffer.from(b.foto, 'base64'));
  }
  return dif;
}

/* ---------- la sesión ---------- */
const hayCaja = (t) => t.ev('!!(document.querySelector(".mp-cuenta") || document.querySelector(".woocommerce-MyAccount-navigation"))');
async function entrar(t) {
  if (process.env.MP_COOKIE) {
    const cookies = process.env.MP_COOKIE.split(';').map((c) => c.trim()).filter(Boolean).map((c) => { const i = c.indexOf('='); return { name: c.slice(0, i), value: c.slice(i + 1), url: BASE }; });
    await t.cdp('Network.setCookies', { cookies });
  }
  await t.ir(BASE);
  if (await hayCaja(t)) { return true; }
  if (process.env.MP_USUARIO && process.env.MP_CLAVE) {
    await t.ev('(() => { const u = document.querySelector("#username"), c = document.querySelector("#password"), f = u && u.closest("form"); if (!f || !c) { return false; } u.value = ' + JSON.stringify(process.env.MP_USUARIO) + '; c.value = ' + JSON.stringify(process.env.MP_CLAVE) + '; (f.querySelector("[name=login]") || f.querySelector("[type=submit]")).click(); return true; })()');
    await pausa(1500); await t.quieta();
    await t.ir(BASE);
    if (await hayCaja(t)) { return true; }
  }
  if (VENTANA) {
    await new Promise((ok) => { const rl = createInterface({ input: process.stdin, output: process.stdout }); rl.question('Entra en la cuenta en la ventana de Chrome y pulsa Intro aquí… ', () => { rl.close(); ok(); }); });
    await t.ir(BASE);
    return hayCaja(t);
  }
  return false;
}

// Pulsa en el menú el enlace de una pestaña y espera a que la página se quede quieta.
async function pulsar(t, url) {
  const antes = { cargas: t.cargas, pedidas: t.pedidas.length };
  const ok = await t.ev('(() => { const d = ' + JSON.stringify(sinCola(url)) + '; const a = [...document.querySelectorAll(".woocommerce-MyAccount-navigation a[href]")].find((x) => x.href.split("#")[0].replace(/\\/$/, "") === d); if (!a) { return false; } const caja = a.closest("details"); if (caja && !caja.open) { caja.open = true; } a.click(); return true; })()');
  if (!ok) { return null; }
  await pausa(200);
  const quieta = await t.quieta(url);
  return { quieta, recarga: t.cargas > antes.cargas, peticiones: t.pedidas.slice(antes.pedidas).filter((u) => u === sinCola(url)).length };
}

/* ---------- la prueba ---------- */
let fallos = 0;
const resumen = [];
try {
  const inicio = await abrir();
  if (!(await entrar(inicio))) { console.error('No hay sesión en ' + BASE + ': usa MP_USUARIO y MP_CLAVE, MP_COOKIE o --ventana.'); fin(2); }
  let pestanas = await inicio.ev('(() => { const vistos = {}; return [...document.querySelectorAll(".woocommerce-MyAccount-navigation a[href]")].map((a) => ({ nombre: a.textContent.trim().replace(/\\s+/g, " "), url: a.href })).filter((p) => { if (vistos[p.url] || /customer-logout|_wpnonce/.test(p.url) || new URL(p.url).host !== location.host) { return false; } vistos[p.url] = true; return true; }); })()');
  await inicio.cerrar();
  const escritorio = pestanas.find((p) => sinCola(p.url) === sinCola(BASE)) || { nombre: 'Escritorio', url: BASE };
  const todas = pestanas;
  if (SOLO.length) { pestanas = pestanas.filter((p) => SOLO.some((s) => p.url.includes(s))); }
  console.log('Mi cuenta: ' + BASE + ' · ' + ANCHO + ' px · ' + pestanas.length + ' pestañas\n');

  // 1. Cada pestaña, con su dirección y desde el menú.
  const directas = {};
  for (const p of pestanas) {
    const a = await abrir(); await a.ir(p.url); const va = await mirar(a);
    directas[sinCola(p.url)] = { t: a, m: va };
    const origen = sinCola(p.url) === sinCola(escritorio.url) ? (todas.find((x) => sinCola(x.url) !== sinCola(p.url)) || escritorio) : escritorio;
    const b = await abrir(); await b.ir(origen.url);
    const paso = await pulsar(b, p.url);
    const vb = paso ? await mirar(b) : null;
    const dif = paso ? await comparar(p.nombre, a, va, b, vb) : ['no está en el menú de «' + origen.nombre + '»'];
    const errores = a.errores.concat(b.errores);
    const fila = { pestana: p.nombre, desde: origen.nombre, modo: paso ? (paso.recarga ? 'con recarga' : 'sin recarga') : '—', peticiones: paso ? paso.peticiones : 0, iguales: dif.length === 0, diferencias: dif, errores };
    resumen.push(fila);
    if (dif.length || errores.length) { fallos++; }
    console.log((dif.length ? '✗ ' : '✓ ') + p.nombre + ' (desde ' + origen.nombre + '): ' + fila.modo + ', ' + fila.peticiones + (1 === fila.peticiones ? ' petición' : ' peticiones') + ' de la página' + (dif.length ? '\n    ' + dif.join('\n    ') : ', estilos y captura iguales') + (errores.length ? '\n    errores: ' + errores.join(' | ') : ''));
    await b.cerrar();
  }

  // 2. Ida y vuelta entre dos pestañas y el botón atrás, en una misma ventana.
  const elegir = (texto, i) => (texto ? todas.find((p) => p.url.includes(texto)) : todas.filter((p) => sinCola(p.url) !== sinCola(escritorio.url))[i]);
  const [uno, dos] = [elegir(VUELTA[0], 0), elegir(VUELTA[1], 1)];
  if (uno && dos) {
    console.log('\nIda y vuelta: ' + [escritorio.nombre, uno.nombre, dos.nombre, uno.nombre].join(' → ') + ' → atrás → atrás');
    const directa = async (p) => { const k = sinCola(p.url); if (!directas[k]) { const a = await abrir(); await a.ir(p.url); directas[k] = { t: a, m: await mirar(a) }; } return directas[k]; };
    const v = await abrir(); await v.ir(escritorio.url);
    const pasos = [[uno, 'menú'], [dos, 'menú'], [uno, 'menú'], [dos, 'atrás'], [uno, 'atrás']];
    let n = 0;
    for (const [p, como] of pasos) {
      const antes = v.cargas;
      let quieta = true;
      if ('menú' === como) { const paso = await pulsar(v, p.url); quieta = !!paso && paso.quieta; } else { await v.ev('history.back()'); await pausa(300); quieta = await v.quieta(p.url); }
      const d = await directa(p);
      const dif = quieta ? await comparar('vuelta-' + (++n) + '-' + p.nombre, d.t, d.m, v, await mirar(v)) : ['la página no llega a «' + p.nombre + '»'];
      if (dif.length) { fallos++; }
      resumen.push({ pestana: p.nombre, desde: 'ida y vuelta, ' + como, modo: v.cargas > antes ? 'con recarga' : 'sin recarga', iguales: dif.length === 0, diferencias: dif });
      console.log((dif.length ? '✗ ' : '✓ ') + como + ' → ' + p.nombre + ': ' + (v.cargas > antes ? 'con recarga' : 'sin recarga') + (dif.length ? '\n    ' + dif.join('\n    ') : ', igual que con su dirección'));
    }
    if (v.errores.length) { fallos++; console.log('    errores: ' + v.errores.join(' | ')); }
  }
  writeFileSync(join(SALIDA, 'resumen.json'), tachar(JSON.stringify({ base: BASE, ancho: ANCHO, resumen }, null, 1)));
  console.log('\n' + (fallos ? fallos + ' con diferencias o errores. Capturas y resumen: ' + SALIDA : 'Todo igual. Resumen: ' + join(SALIDA, 'resumen.json')));
  fin(fallos ? 1 : 0);
} catch (e) { console.error('Error: ' + (e && e.stack || e)); fin(1); }
