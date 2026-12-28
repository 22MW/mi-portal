/*
 * Mi portal · pantalla de ajustes. Las piezas y el guardado son del 22MW Design Kit; aquí va solo lo propio:
 * ordenar las filas de las pestañas (arrastrando o con el teclado), esconder el aviso de contraste que ya no vale
 * y poner al día la pantalla después de guardar.
 */
jQuery(function ($) {
  var $cuerpo = $('#mp-pestanas').children('tbody');
  var form = document.getElementById('mp-ajustes');
  if (!$cuerpo.length || !form) { return; }

  // La barra de «hay cambios sin guardar» del kit sale con un cambio en el formulario: mover una fila también lo es.
  function cambiado() { form.dispatchEvent(new Event('change', { bubbles: true })); }

  /* ---------- ordenar arrastrando ---------- */
  $cuerpo.sortable({
    handle: '[data-mp-asa]',
    items: '> tr',
    axis: 'y',
    cancel: 'input, textarea, select, option, label', // sin «button»: el asa es un botón
    helper: function (e, tr) {
      var anchos = tr.children();
      var copia = tr.clone();
      copia.children().each(function (i) { $(this).width(anchos.eq(i).width()); });
      return copia;
    },
    update: cambiado
  });

  /* ---------- ordenar con el teclado: flechas arriba y abajo con el foco en el asa ---------- */
  $cuerpo.on('keydown', '[data-mp-asa]', function (e) {
    if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') { return; }
    var $fila = $(this).closest('tr');
    var $otra = e.key === 'ArrowUp' ? $fila.prev('tr') : $fila.next('tr');
    e.preventDefault();
    if (!$otra.length) { return; }
    if (e.key === 'ArrowUp') { $fila.insertBefore($otra); } else { $fila.insertAfter($otra); }
    this.focus();
    cambiado();
  });

  /* ---------- el aviso de contraste habla del color guardado: al tocar el color deja de valer y se esconde ---------- */
  var nota = document.getElementById('mp-aviso-color');
  ['input', 'change'].forEach(function (tipo) {
    form.addEventListener(tipo, function (e) {
      if (nota && e.target && (e.target.id === 'mp-color' || e.target.id === 'mp-color-propio')) { nota.hidden = true; }
    });
  });

  /* ---------- después de guardar ---------- */
  form.addEventListener('vf:ajax:done', function (e) {
    var datos = (e.detail && e.detail.data) || {};
    // El aviso de contraste del color de marca: lo calcula el servidor.
    if (nota) {
      var aviso = typeof datos.aviso === 'string' ? datos.aviso : '';
      var texto = nota.querySelector('div') || nota;
      texto.textContent = aviso;
      nota.hidden = aviso === '';
    }
    // Los desplegables de grupo enseñan el título recién guardado.
    $(form).find('[data-mp-grupo]').each(function () {
      var titulo = $.trim(this.value) || this.getAttribute('data-mp-sin-titulo') || '';
      $(form).find('select[data-mp-grupos] option[value="' + this.getAttribute('data-mp-grupo') + '"]').text(titulo);
    });
  });
});
