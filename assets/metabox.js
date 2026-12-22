/* Tidy SEO · caja del editor: vista previa de Google y contador.
 *
 * El contador mide PÍXELES, no caracteres: Google corta por ancho
 * (unos 580 px el título y 920 px la descripción en escritorio), y una
 * «W» ocupa tres veces lo que una «i». Se mide con un canvas con la misma
 * fuente que usa Google.
 */
(function () {
  'use strict';
  var box = document.querySelector('.seos-box');
  if (!box) return;

  var ctx = document.createElement('canvas').getContext('2d');
  function px(text, font) { ctx.font = font; return Math.round(ctx.measureText(text || '').width); }

  var fuentes = { seos_title: '20px Arial', seos_desc: '14px Arial' };

  function actualizar(id) {
    var input = document.getElementById(id);
    var cont  = box.querySelector('[data-seos-count="' + id + '"]');
    if (!input || !cont) return;
    var texto = input.value || input.getAttribute('placeholder') || '';
    var ancho = px(texto, fuentes[id]);
    var max   = parseInt(cont.getAttribute('data-max'), 10);
    cont.textContent = texto.length + ' caracteres · ' + ancho + ' / ' + max + ' px';
    cont.className = 'seos-count' + (ancho > max ? ' is-largo' : (ancho < max * 0.5 ? ' is-corto' : ' is-ok'));

    var prev = box.querySelector(id === 'seos_title' ? '[data-seos-prev-title]' : '[data-seos-prev-desc]');
    if (prev) prev.textContent = texto;
  }

  Object.keys(fuentes).forEach(function (id) {
    var el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('input', function () { actualizar(id); });
    actualizar(id);
  });
})();

/* Palabras clave: avisa mientras se escribe si otra página ya tiene la
 * misma (sin mirar mayúsculas ni tildes). */
(function () {
  'use strict';
  var input = document.getElementById('seos_keyword');
  var caja  = document.querySelector('[data-seos-kw-conflicts]');
  if (!input || !caja || !window.ajaxurl) return;
  var t = null, ultimo = input.value;

  function pintar(lista) {
    caja.textContent = '';
    lista.forEach(function (c) {
      var p = document.createElement('p');
      p.className = 'seos-kw-conflicto';
      p.appendChild(document.createTextNode('⚠ «' + c.kw + '» ya es la palabra clave de '));
      c.posts.forEach(function (o, i) {
        if (i) p.appendChild(document.createTextNode(', '));
        var a = document.createElement('a');
        a.href = o.edit; a.target = '_blank'; a.rel = 'noopener'; a.textContent = o.title;
        p.appendChild(a);
        if (o.status !== 'publish') p.appendChild(document.createTextNode(' (' + o.status + ')'));
      });
      p.appendChild(document.createTextNode('. Dos páginas con la misma compiten entre sí en Google.'));
      caja.appendChild(p);
    });
  }

  input.addEventListener('input', function () {
    clearTimeout(t);
    t = setTimeout(function () {
      if (input.value === ultimo) return;
      ultimo = input.value;
      var body = new FormData();
      body.append('action', 'seos_kw_check');
      body.append('nonce', input.getAttribute('data-seos-kw-nonce'));
      body.append('post_id', input.getAttribute('data-seos-kw-post'));
      body.append('kw', input.value);
      fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
        .then(function (r) { return r.json(); })
        .then(function (res) { if (res && res.success) pintar(res.data); })
        .catch(function () {});
    }, 400);
  });
})();
