/* Mimi — panel de la dueña: detalles que hacen más cómodo el uso. */
(function () {
  'use strict';

  // Cambiar el filtro "Mostrar" actualiza la lista sin tener que apretar Buscar.
  document.querySelectorAll('select[data-autosubmit]').forEach(function (s) {
    s.addEventListener('change', function () { s.form && s.form.submit(); });
  });

  // Marca "Otra…": aparece el cuadro para escribirla.
  document.querySelectorAll('select[data-marca]').forEach(function (sel) {
    var caja = sel.form && sel.form.querySelector('[data-marca-otra]');
    if (!caja) return;
    var campo = caja.querySelector('input');
    function pintar() {
      var otra = sel.value === '__otra';
      caja.hidden = !otra;
      campo.required = otra;
      if (otra && document.activeElement === sel) campo.focus();
    }
    sel.addEventListener('change', pintar);
    pintar();
  });

  // Temporada de la vitrina: al tocar otro diseño, la vista previa de arriba enseña cómo se va a ver
  // (todavía sin guardar) y la página sube a enseñarla si quedó fuera de la pantalla.
  var vistaT = document.querySelector('[data-temporada-vista]');
  if (vistaT) {
    var radiosT = Array.prototype.slice.call(document.querySelectorAll('input[name="temporada"]'));
    var tituloT = vistaT.querySelector('[data-vista-titulo]');
    var actualT = vistaT.getAttribute('data-actual');
    var quietoT = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var pintarT = function (mover) {
      var marcado = radiosT.filter(function (r) { return r.checked; })[0];
      var valor = marcado ? marcado.value : actualT;
      var caja = vistaT.querySelector('[data-vista="' + valor + '"]');
      if (!caja) return;
      vistaT.querySelectorAll('[data-vista]').forEach(function (d) { d.hidden = d !== caja; });
      tituloT.textContent = valor === actualT
        ? 'Así se ve ahora en la página de inicio:'
        : 'Así se va a ver ' + caja.getAttribute('data-frase') + '. Todavía no está guardado:';
      if (!mover) return;
      var arriba = vistaT.getBoundingClientRect().top;
      if (arriba < 0 || arriba > window.innerHeight * 0.4) vistaT.scrollIntoView({ behavior: quietoT ? 'auto' : 'smooth', block: 'start' });
    };
    radiosT.forEach(function (r) { r.addEventListener('change', function () { pintarT(true); }); });
    window.addEventListener('pageshow', function () { pintarT(false); });
    pintarT(false);
  }

  // Pedir confirmación antes de borrar.
  // Enlace para cambiar contraseña: al tocarlo se selecciona completo para copiarlo.
  document.querySelectorAll('input[data-seleccionar]').forEach(function (el) {
    el.addEventListener('focus', function () { el.select(); });
  });

  document.querySelectorAll('form[data-confirmar]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      if (!window.confirm(f.getAttribute('data-confirmar'))) e.preventDefault();
    });
  });

  // Elegir un producto o una foto marca solo su opción ("La foto de un producto", "Subir una foto").
  document.querySelectorAll('[data-activa]').forEach(function (el) {
    el.addEventListener('change', function () {
      var r = document.getElementById(el.getAttribute('data-activa'));
      if (r && (el.value || (el.files && el.files.length))) r.checked = true;
    });
  });

  // Evitar doble envío: el botón dice "Guardando…" mientras sube.
  document.querySelectorAll('form[data-enviando]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      if (f.dataset.ocupado === 'fotos') { e.preventDefault(); return; }
      var b = f.querySelector('button[type="submit"]:not([name])');
      if (!b) return;
      if (f.dataset.enviado) { e.preventDefault(); return; }
      f.dataset.enviado = '1';
      b.dataset.texto = b.textContent;
      b.textContent = 'Guardando…';
      setTimeout(function () { b.disabled = true; }, 0);
    });
  });
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) return;
    document.querySelectorAll('form[data-enviado]').forEach(function (f) {
      delete f.dataset.enviado;
      var b = f.querySelector('button[disabled]');
      if (b) { b.disabled = false; b.textContent = b.dataset.texto || b.textContent; }
    });
  });

  // Fotos nuevas: vista previa y reducción de tamaño antes de subir
  // (las fotos del celular pesan mucho; así suben rápido aunque sea con datos).
  var input = document.querySelector('input[data-fotos]');
  var previas = document.querySelector('[data-previas]');
  if (!input || !previas) return;
  var form = input.form;
  var guardar = form.querySelector('[data-guardar]');
  var LADO = 2400;
  var urls = [];

  function vistaPrevia(files) {
    urls.forEach(URL.revokeObjectURL);
    urls = [];
    previas.textContent = '';
    files.forEach(function (f) {
      var li = document.createElement('li');
      li.className = 'pfoto';
      var img = document.createElement('img');
      var u = URL.createObjectURL(f);
      urls.push(u);
      img.src = u; img.alt = ''; img.width = 480; img.height = 600;
      var t = document.createElement('span');
      t.textContent = 'Nueva';
      li.appendChild(img); li.appendChild(t);
      previas.appendChild(li);
    });
    previas.hidden = files.length === 0;
  }

  function cargar(f) {
    return new Promise(function (ok, mal) {
      var u = URL.createObjectURL(f);
      var img = new Image();
      img.onload = function () { ok({ img: img, url: u }); };
      img.onerror = function () { URL.revokeObjectURL(u); mal(); };
      img.src = u;
    });
  }

  function reducir(f) {
    var heic = /hei[cf]$/i.test(f.type) || /\.hei[cf]$/i.test(f.name);
    if (!heic && f.size < 1500000) return Promise.resolve(f);
    return cargar(f).then(function (r) {
      var w = r.img.naturalWidth, h = r.img.naturalHeight;
      var s = Math.min(1, LADO / Math.max(w, h));
      var c = document.createElement('canvas');
      c.width = Math.round(w * s); c.height = Math.round(h * s);
      c.getContext('2d').drawImage(r.img, 0, 0, c.width, c.height);
      URL.revokeObjectURL(r.url);
      return new Promise(function (ok) {
        c.toBlob(function (b) {
          if (!b || (!heic && b.size >= f.size)) return ok(f);
          ok(new File([b], f.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
        }, 'image/jpeg', 0.9);
      });
    }).catch(function () { return f; });
  }

  input.addEventListener('change', function () {
    var files = Array.prototype.slice.call(input.files || []);
    vistaPrevia(files);
    if (!files.length || typeof DataTransfer === 'undefined') return;
    form.dataset.ocupado = 'fotos';
    var texto = guardar ? guardar.textContent : '';
    if (guardar) { guardar.textContent = 'Preparando fotos…'; guardar.disabled = true; }
    Promise.all(files.map(reducir)).then(function (listas) {
      try {
        var dt = new DataTransfer();
        listas.forEach(function (f) { dt.items.add(f); });
        input.files = dt.files;
      } catch (e) { /* si el navegador no deja, se suben como estaban */ }
    }).finally(function () {
      delete form.dataset.ocupado;
      if (guardar) { guardar.textContent = texto; guardar.disabled = false; }
    });
  });
})();
