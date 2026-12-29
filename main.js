/* MJ Shopping Time — comportamiento de la tienda.
   Regla de la casa: todo el contenido llega completo desde el servidor.
   Este archivo solo añade: carrito, pedidos (transferencia o tarjeta),
   galerías con flechas (solo se mueven cuando la persona hace clic o desliza),
   la vitrina de destacados de la portada (la única que pasa sola, y se detiene al tocarla),
   el asistente SiriTime y pequeños detalles. Nada más aparece, se abre ni se mueve solo. */
(function () {
  "use strict";

  var doc = document;
  var html = doc.documentElement;
  var KEY = "mjst-carrito-v1";
  var NAV_KEY = "mjst-navegador";          // número al azar de este navegador (para no repetir el mismo pedido)
  var AVISOS_KEY = "mjst-carrito-avisos";  // avisos del carrito que la clienta todavía no ve
  var CHAT_KEY = "mjst-chat-v1";
  var reduced = window.matchMedia && matchMedia("(prefers-reduced-motion: reduce)").matches;

  var $ = function (s, el) { return (el || doc).querySelector(s); };
  var $$ = function (s, el) { return Array.prototype.slice.call((el || doc).querySelectorAll(s)); };
  var escHTML = function (s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  };
  function safe(fn, name) {
    try { fn(); } catch (e) { if (window.console) console.warn("[" + name + "]", e); }
  }
  function money(n) {
    var num = Math.round(Number(n) || 0);
    return "$" + String(num).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
  }
  function waLink(text) {
    var n = String((doc.body && doc.body.getAttribute("data-whatsapp")) || "").replace(/\D/g, "");
    return "https://wa.me/" + n + (text ? "?text=" + encodeURIComponent(text) : "");
  }
  function escribiendoEnCampo(t) {
    return t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName));
  }
  function subir() {
    window.scrollTo({ top: 0, behavior: reduced ? "auto" : "smooth" });
  }

  /* -----------------------------------------------------------------
     Fotos que esperan. Lo que se ve al abrir carga de una vez; lo demás lleva loading="lazy" y el
     navegador lo pide al irse acercando. Aquí se adelantan las que el navegador no puede adivinar:
     las de un menú cerrado, las del carrito y las siguientes de una galería. Cada foto ya tiene su
     lugar apartado, así que nada se mueve cuando llega.
     ----------------------------------------------------------------- */
  function pedirFotos(fotos) {
    fotos.forEach(function (i) { if (i.loading === "lazy") i.loading = "eager"; });
  }
  /** Corre fn una sola vez, cuando la persona pone el dedo, el cursor o el teclado en el elemento. */
  function alAcercarse(el, fn) {
    var ya = false;
    ["pointerenter", "touchstart", "focusin"].forEach(function (ev) {
      el.addEventListener(ev, function () { if (!ya) { ya = true; fn(); } }, { passive: true });
    });
  }
  /** Corre fn cuando la página ya terminó de cargar lo principal. */
  function yaCargada(fn) {
    if (doc.readyState === "complete") setTimeout(fn, 0);
    else window.addEventListener("load", function () { setTimeout(fn, 0); }, { once: true });
  }
  function initFotos() {
    $$("details.menu, details.secciones").forEach(function (m) {
      alAcercarse($("summary", m), function () { pedirFotos($$("img", m)); });
    });
    $$("[data-cart-open]").forEach(function (b) {
      alAcercarse(b, function () { pedirFotos($$("[data-cart-list] img")); });
    });
  }

  /* El logo lleva al inicio; si ya estás en el inicio, te sube hasta arriba. */
  function initLogo() {
    var enInicio = /(^|\/)(index\.php)?$/.test(location.pathname) && !location.search;
    $$("[data-logo]").forEach(function (a) {
      a.addEventListener("click", function (e) {
        if (!enInicio || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        if (location.hash) history.replaceState(null, "", location.pathname);
        subir();
      });
    });
    $$("[data-arriba]").forEach(function (a) {
      a.addEventListener("click", function (e) {
        e.preventDefault();
        subir();
        var marca = $("[data-logo]");
        if (marca) marca.focus({ preventScroll: true });
      });
    });
  }

  /* Enlaces a una parte de la página ("Contacto", "Cómo comprar", "Saltar al contenido"): te llevan ahí,
     pero la marca "#…" no se queda en la dirección. Si se quedara, al recargar en el iPhone (Safari) la
     página vuelve a brincar a esa parte; con "Contacto", hasta abajo. Se quita sin mover la pantalla. */
  function initAnclas() {
    if (!window.history || !history.replaceState) return;
    function limpiar() {
      if (location.hash) history.replaceState(history.state, "", location.pathname + location.search);
    }
    window.addEventListener("hashchange", limpiar);
    if (!location.hash) return;
    // Si llegaste con la marca (por ejemplo "Cómo comprar" desde otra página), primero deja que te lleve ahí.
    if (doc.readyState === "complete") setTimeout(limpiar, 0);
    else window.addEventListener("load", function () { setTimeout(limpiar, 0); }, { once: true });
  }

  /* Tecla "/" para ir directo al buscador, como en las tiendas grandes. */
  function initAtajos() {
    doc.addEventListener("keydown", function (e) {
      if (e.key !== "/" || e.ctrlKey || e.metaKey || e.altKey || escribiendoEnCampo(e.target)) return;
      var s = $("#buscar");
      if (!s) return;
      e.preventDefault();
      s.focus();
      s.select();
    });
  }

  /* Menú del celular y "Todas las secciones": se cierran al elegir, al tocar fuera o con Escape. */
  function initMenus() {
    var menus = $$("details.menu, details.secciones");
    menus.forEach(function (m) {
      $$("a", m).forEach(function (a) { a.addEventListener("click", function () { m.open = false; }); });
      m.addEventListener("toggle", function () {
        if (m.open) menus.forEach(function (o) { if (o !== m) o.open = false; });
      });
    });
    doc.addEventListener("click", function (e) {
      menus.forEach(function (m) { if (m.open && !m.contains(e.target)) m.open = false; });
    });
    doc.addEventListener("keydown", function (e) {
      if (e.key !== "Escape") return;
      menus.forEach(function (m) {
        if (!m.open) return;
        m.open = false;
        var s = $("summary", m);
        if (s && m.contains(doc.activeElement)) s.focus();
      });
    });
  }

  /* Catálogo en celular: los filtros se abren con el botón "Filtrar" (nunca solos). */
  function initFiltros() {
    var btn = $("[data-filtros-btn]");
    var panel = $("#filtros");
    if (!btn || !panel) return;
    btn.addEventListener("click", function () {
      var abrir = !panel.classList.contains("is-open");
      panel.classList.toggle("is-open", abrir);
      btn.setAttribute("aria-expanded", abrir ? "true" : "false");
    });
  }

  function initWaLinks() {
    $$("[data-wa]").forEach(function (a) {
      a.href = waLink(a.getAttribute("data-wa") || "");
      a.target = "_blank";
      a.rel = "noopener";
    });
    /* Pedido recién hecho de contado o por transferencia: WhatsApp se abre solo con el pedido listo,
       una sola vez (si la persona regresa, ya no la vuelve a mandar). */
    var auto = $("[data-wa-auto]");
    if (auto) {
      var marca = "mjst-wa-" + auto.getAttribute("data-wa-auto");
      var ya = false;
      try { ya = sessionStorage.getItem(marca) === "1"; sessionStorage.setItem(marca, "1"); } catch (e) { ya = false; }
      if (!ya) {
        var aviso = $("[data-wa-abriendo]");
        if (aviso) aviso.hidden = false;
        setTimeout(function () { location.href = auto.href; }, 900);
      }
    }
  }

  function initAutosubmit() {
    $$("[data-autosubmit]").forEach(function (sel) {
      sel.addEventListener("change", function () { if (sel.form) sel.form.submit(); });
    });
  }

  /* Compartir producto: menú de compartir del teléfono o copiar el enlace. */
  function initShare() {
    $$("[data-share]").forEach(function (b) {
      b.addEventListener("click", function () {
        var url = location.href.split("#")[0];
        var titulo = b.getAttribute("data-share") || doc.title;
        if (navigator.share) {
          navigator.share({ title: titulo, url: url }).catch(function () { /* la persona canceló */ });
          return;
        }
        var ok = function () { flash(b, "Enlace copiado ✓", "is-added"); announce("Enlace copiado."); };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(url).then(ok, function () { window.prompt("Copia este enlace:", url); });
        } else {
          window.prompt("Copia este enlace:", url);
        }
      });
    });
  }

  /* -----------------------------------------------------------------
     Galerías (tarjetas y ficha): flechas, puntos y miniaturas.
     Al abrir la página solo carga la primera foto. Cuando la galería ya se ve en la pantalla se pide la
     que sigue, y al acercar el dedo o el cursor, todas: así ya están listas al deslizar.
     ----------------------------------------------------------------- */
  function initGalleries() {
    $$("[data-gallery]").forEach(function (g) {
      var track = $("[data-track]", g);
      if (!track) return;
      var n = track.children.length;
      if (n < 2) return;
      var dots = $$(".gal-dots span", g);
      var box = g.closest("[data-pdp]");
      var thumbs = box ? $$("[data-thumb]", box) : [];
      var current = 0;
      var fotos = $$("img", track);

      function pedirSiguiente() { pedirFotos(fotos.slice(0, current + 2)); }
      alAcercarse(box || g, function () { pedirFotos(fotos); });
      yaCargada(function () {
        if (!("IntersectionObserver" in window)) { pedirFotos(fotos); return; }
        var ojo = new IntersectionObserver(function (e) {
          if (!e[e.length - 1].isIntersecting) return;
          ojo.disconnect();
          pedirSiguiente();
        }, { threshold: 0.5 });
        ojo.observe(g);
      });

      function index() { return Math.round(track.scrollLeft / Math.max(1, track.clientWidth)); }
      function mark(i) {
        current = i;
        dots.forEach(function (d, j) { d.classList.toggle("is-on", j === i); });
        thumbs.forEach(function (t, j) {
          if (j === i) t.setAttribute("aria-current", "true"); else t.removeAttribute("aria-current");
        });
      }
      function go(i) {
        i = (i + n) % n;
        pedirFotos(fotos);
        track.scrollTo({ left: i * track.clientWidth, behavior: reduced ? "auto" : "smooth" });
        mark(i);
      }
      var prev = $("[data-prev]", g), next = $("[data-next]", g);
      if (prev) prev.addEventListener("click", function (e) { e.preventDefault(); e.stopPropagation(); go(index() - 1); });
      if (next) next.addEventListener("click", function (e) { e.preventDefault(); e.stopPropagation(); go(index() + 1); });
      thumbs.forEach(function (t, j) { t.addEventListener("click", function () { go(j); }); });

      var raf = 0;
      track.addEventListener("scroll", function () {
        cancelAnimationFrame(raf);
        raf = requestAnimationFrame(function () { if (index() !== current) mark(index()); });
      }, { passive: true });

      if (box) {
        g.tabIndex = 0;
        g.addEventListener("keydown", function (e) {
          if (e.key === "ArrowLeft") { e.preventDefault(); go(index() - 1); }
          if (e.key === "ArrowRight") { e.preventDefault(); go(index() + 1); }
        });
      }
      window.addEventListener("resize", function () { track.scrollLeft = current * track.clientWidth; });
      mark(0);
    });
  }

  /* Vitrina de destacados (portada): pasa sola, un producto a la vez. Se detiene mientras la persona
     pasa el cursor, la toca o usa el teclado, y cuando no se ve (otra pestaña o ya bajaste); tiene botón de pausa.
     Con "reducir movimiento" en el teléfono o la computadora no se desliza: cambia de golpe y más despacio. */
  function initVitrina() {
    $$("[data-vitrina]").forEach(function (marco) {
      var seccion = marco.closest(".vitrina") || marco;
      var track = $("[data-vitrina-track]", marco);
      var items = track ? $$(".vitrina-item", track) : [];
      if (items.length < 2) return;
      var prev = $("[data-vitrina-prev]", marco);
      var next = $("[data-vitrina-next]", marco);
      // Pasa sola una pieza cada 3.2 s. Con "reducir movimiento" en la compu salta sin deslizarse, cada 5 s.
      var CADA = reduced ? 5000 : 3200;
      var encima = false;
      var enPantalla = true;
      var reloj = null;
      var suelta = null;
      var como = reduced ? "auto" : "smooth";
      var fotos = $$("img", track);

      // Las fotos se piden poco antes de que les toque pasar; al acercar el dedo o el cursor, todas.
      function pedirSiguientes() {
        pedirFotos(fotos.slice(0, Math.ceil((track.scrollLeft + track.clientWidth) / Math.max(1, paso())) + 2));
      }
      alAcercarse(marco, function () { pedirFotos(fotos); });
      yaCargada(pedirSiguientes);

      function paso() { return items[1].offsetLeft - items[0].offsetLeft || track.clientWidth; }
      function mover(dir) {
        var max = track.scrollWidth - track.clientWidth;
        if (dir > 0 && track.scrollLeft >= max - 4) track.scrollTo({ left: 0, behavior: como });
        else if (dir < 0 && track.scrollLeft <= 4) track.scrollTo({ left: max, behavior: como });
        else track.scrollBy({ left: dir * paso(), behavior: como });
        pedirSiguientes();
      }
      function programar() {
        clearTimeout(reloj);
        reloj = null;
        if (encima || !enPantalla || doc.hidden) return;
        reloj = setTimeout(function () { mover(1); programar(); }, CADA);
      }
      if (prev) prev.addEventListener("click", function () { mover(-1); programar(); });
      if (next) next.addEventListener("click", function () { mover(1); programar(); });

      // Se detiene mientras la persona pasa el cursor, usa el teclado o la toca.
      marco.addEventListener("mouseenter", function () { encima = true; programar(); });
      marco.addEventListener("mouseleave", function () { encima = false; programar(); });
      seccion.addEventListener("focusin", function () { encima = true; programar(); });
      seccion.addEventListener("focusout", function (e) {
        if (!seccion.contains(e.relatedTarget)) { encima = false; programar(); }
      });
      // Con el dedo: se detiene mientras desliza y sigue unos segundos después de soltar.
      track.addEventListener("touchstart", function () { clearTimeout(suelta); encima = true; programar(); }, { passive: true });
      track.addEventListener("touchend", function () {
        clearTimeout(suelta);
        suelta = setTimeout(function () { encima = false; programar(); }, 5000);
      }, { passive: true });
      doc.addEventListener("visibilitychange", programar);
      if ("IntersectionObserver" in window) {
        new IntersectionObserver(function (e) { enPantalla = e[0].isIntersecting; programar(); }, { threshold: 0.3 }).observe(marco);
      }
      programar();
    });
  }

  /* -----------------------------------------------------------------
     Carrito (vive en el navegador de cada cliente)
     ----------------------------------------------------------------- */
  var cart = [];
  var IMG_RE = /^(fotos|assets\/img)\/[a-z0-9-]+\.webp$/;

  function validItem(i) {
    return i && typeof i.id === "string" && typeof i.name === "string" &&
      isFinite(i.price) && typeof i.size === "string" && i.qty > 0;
  }
  function loadCart() {
    try {
      var v = JSON.parse(localStorage.getItem(KEY) || "[]");
      return Array.isArray(v) ? v.filter(validItem) : [];
    } catch (e) { return []; }
  }
  function saveCart() {
    try { localStorage.setItem(KEY, JSON.stringify(cart)); } catch (e) { /* sin almacenamiento */ }
  }
  function cartCount() { return cart.reduce(function (s, i) { return s + i.qty; }, 0); }
  function cartTotal() { return cart.reduce(function (s, i) { return s + i.qty * i.price; }, 0); }
  function linea(i) {
    return "• " + i.name + (i.size ? " — " + i.size : "") + " — " + i.qty + " × " + money(i.price);
  }

  function itemHTML(item, index) {
    // Con el carrito cerrado sus fotos esperan; ya abierto van directas, para que no parpadeen al cambiar piezas.
    var d = $("#carrito");
    var thumb = IMG_RE.test(item.img || "")
      ? '<img src="' + escHTML(item.img) + '" alt="" width="64" height="80"' + (d && d.open ? "" : ' loading="lazy"') + ' decoding="async">'
      : "";
    var url = "producto.php?id=" + encodeURIComponent(item.id);
    return '' +
      '<li class="cart-item">' +
        '<a class="cart-thumb" href="' + url + '" tabindex="-1" aria-hidden="true">' + thumb + '</a>' +
        '<div class="cart-item-info">' +
          '<a class="cart-item-name" href="' + url + '">' + escHTML(item.name) + '</a>' +
          '<p class="cart-item-meta">' + (item.size ? escHTML(item.size) + ' · ' : '') + money(item.price) + ' c/u</p>' +
          '<div class="qty" role="group" aria-label="Cantidad de ' + escHTML(item.name) + '">' +
            '<button type="button" data-qty="-1" data-index="' + index + '" aria-label="Quitar uno">−</button>' +
            '<span>' + item.qty + '</span>' +
            '<button type="button" data-qty="1" data-index="' + index + '" aria-label="Agregar uno">+</button>' +
          '</div>' +
        '</div>' +
        '<div class="cart-item-side">' +
          '<p class="cart-item-price">' + money(item.price * item.qty) + '</p>' +
          '<button type="button" class="link-btn" data-remove="' + index + '">Quitar</button>' +
        '</div>' +
      '</li>';
  }

  function renderCart() {
    var n = cartCount();
    $$("[data-cart-count]").forEach(function (el) { el.textContent = n; });
    $$(".cart-btn[data-cart-open]").forEach(function (b) {
      b.setAttribute("aria-label", "Abrir carrito, " + n + (n === 1 ? " pieza" : " piezas"));
    });
    var list = $("[data-cart-list]");
    if (!list) return;
    list.innerHTML = cart.map(itemHTML).join("");
    $("[data-cart-empty]").hidden = cart.length > 0;
    $("[data-cart-foot]").hidden = cart.length === 0;
    $("[data-cart-total]").textContent = money(cartTotal());
    msiBarra();
    notaPago();
  }

  /* Meses sin intereses: la barrita se llena en escala real con el total del carrito hasta la compra
     mínima (con $500 de $1,000, a la mitad). Mientras no se llena, el botón de tarjeta no deja pagar:
     la tarjeta es solo para meses sin intereses; de contado se paga por transferencia. */
  function msiDatos() {
    var box = $("[data-msi]");
    if (!box) return null;
    return { box: box, min: Number(box.getAttribute("data-msi-min")) || 0, meses: Number(box.getAttribute("data-msi-meses")) || 3 };
  }
  function msiAlcanza() {
    var m = msiDatos();
    return !m || cartTotal() >= m.min;
  }
  function centavos(n) {
    n = Math.round(n * 100) / 100;
    return n % 1 ? "$" + n.toLocaleString("es-MX", { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : money(n);
  }
  function msiBarra() {
    var m = msiDatos();
    if (!m) return;
    var total = cartTotal();
    var listo = total >= m.min;
    var avance = m.min > 0 ? Math.min(1, total / m.min) : 1;
    m.box.classList.toggle("is-lista", listo);
    $("[data-msi-relleno]", m.box).style.width = (avance * 100).toFixed(2) + "%";
    var barra = $("[data-msi-barra]", m.box);
    barra.setAttribute("aria-valuenow", String(Math.min(total, m.min)));
    barra.setAttribute("aria-valuetext", listo ? "Completa" : "Llevas " + money(total) + " de " + money(m.min));
    $("[data-msi-titulo]", m.box).textContent = listo
      ? "¡Ya puedes pagar a " + m.meses + " meses sin intereses!"
      : "Te faltan " + centavos(m.min - total) + " para pagar a " + m.meses + " meses sin intereses";
    $("[data-msi-nota]", m.box).textContent = listo
      ? m.meses + " pagos de " + centavos(total / m.meses) + " con tarjeta de crédito."
      : "Meses sin intereses con tarjeta de crédito en compras desde " + money(m.min) + ".";
    var btn = $("[data-cart-pay]");
    if (btn && !btn.hasAttribute("aria-busy")) btn.disabled = !listo;
  }

  /** Debajo del botón de tarjeta: regresa la nota normal (la vista previa la cambia). */
  function notaPago() {
    var nota = $("[data-pay-note]");
    if (nota) {
      nota.classList.remove("is-previa");
      nota.textContent = msiAlcanza()
        ? "Con tarjeta de crédito, en la página segura de Mercado Pago."
        : "Llena la barrita para pagar a meses con tarjeta de crédito.";
    }
  }

  function announce(text) {
    var live = $("[data-live]");
    if (!live) return;
    live.textContent = "";
    setTimeout(function () { live.textContent = text; }, 30);
  }

  function flash(btn, text, cls) {
    if (!btn.getAttribute("data-label")) btn.setAttribute("data-label", btn.innerHTML);
    clearTimeout(btn._mjTimer);
    btn.classList.remove("is-added", "is-warn");
    btn.textContent = text;
    btn.classList.add(cls);
    btn._mjTimer = setTimeout(function () {
      btn.innerHTML = btn.getAttribute("data-label");
      btn.classList.remove(cls);
    }, 1600);
  }

  /** Lee talla y cantidad de la ficha. Devuelve null si falta elegir la talla
      (y lo avisa en el mismo botón que tocaron, para que se vea). */
  function readChoice(box, btn) {
    var sizes = $("[data-sizes]", box);
    var size = "";
    if (sizes) {
      var c = $("input[name=talla]:checked", sizes);
      if (!c) {
        var warn = $("[data-size-warning]", box);
        if (warn) warn.hidden = false;
        sizes.classList.add("needs-size");
        if (btn) flash(btn, "Primero elige tu talla ↑", "is-warn");
        var first = $("input[name=talla]", sizes);
        if (first) {
          var r = sizes.getBoundingClientRect();
          if (r.top < 80 || r.bottom > window.innerHeight) sizes.scrollIntoView({ block: "center", behavior: reduced ? "auto" : "smooth" });
          first.focus({ preventScroll: true });
        }
        announce("Elige tu talla para continuar.");
        return null;
      }
      size = "Talla " + c.value;
    }
    var q = $("[data-qty-select]", box);
    return { size: size, qty: Math.max(1, Math.min(20, Number(q && q.value) || 1)) };
  }

  function productFrom(box) {
    return {
      id: box.getAttribute("data-id"),
      name: box.getAttribute("data-name"),
      price: Number(box.getAttribute("data-price")) || 0,
      img: box.getAttribute("data-img") || "",
      stock: Math.max(0, Number(box.getAttribute("data-stock")) || 99)
    };
  }
  /** Piezas de un producto que ya están en el carrito (sumando todas las tallas). */
  function enCarrito(id, sinIndice) {
    return cart.reduce(function (s, i, k) { return s + (i.id === id && k !== sinIndice ? i.qty : 0); }, 0);
  }

  function addToCart(box, btn) {
    var choice = readChoice(box, btn);
    if (!choice) return;
    var p = productFrom(box);
    var libres = p.stock - enCarrito(p.id);
    if (libres <= 0) {
      flash(btn, p.stock === 1 ? "Ya está en tu carrito" : "Ya tienes todas las piezas", "is-warn");
      announce("Ya tienes en tu carrito todas las piezas disponibles de " + p.name + ".");
      openCart();
      return;
    }
    var cuantas = Math.min(choice.qty, libres);
    var found = null;
    cart.forEach(function (i) { if (i.id === p.id && i.size === choice.size) found = i; });
    if (found) { found.qty += cuantas; found.stock = p.stock; }
    else cart.push({ id: p.id, name: p.name, price: p.price, img: p.img, size: choice.size, qty: cuantas, stock: p.stock });
    saveCart();
    renderCart();
    flash(btn, cuantas < choice.qty ? "Solo quedaban " + p.stock : "Agregado ✓", cuantas < choice.qty ? "is-warn" : "is-added");
    announce(p.name + " agregado al carrito.");
    openCart();
  }

  /* Pedir ahora (desde la página del producto): registra un pedido solo con este producto,
     sin tocar el carrito, y lleva a la página del pedido para mandarlo por WhatsApp. */
  function buyNow(box, btn) {
    var choice = readChoice(box, btn);
    if (!choice) return;
    var p = productFrom(box);
    var nameEl = $("[data-cart-name]");
    pedir(btn, [{ id: p.id, talla: choice.size, cantidad: choice.qty }], nameEl ? nameEl.value.trim() : "", false, function (msg, d) {
      announce(msg);
      if (d && /^pedido\.php\?/.test(d.url || "")) {
        if (window.confirm(msg + "\n\n¿Quieres ver ese pedido?")) location.href = d.url;
      } else window.alert(msg);
    });
  }

  function openCart() {
    var d = $("#carrito");
    if (!d) return;
    renderCart();
    try { sessionStorage.removeItem(AVISOS_KEY); } catch (e) { /* sin almacenamiento */ }
    if (typeof d.showModal === "function") { if (!d.open) d.showModal(); }
    else d.setAttribute("open", "");
  }
  function closeCart() {
    var d = $("#carrito");
    if (!d) return;
    if (typeof d.close === "function") d.close();
    else d.removeAttribute("open");
  }

  /* Pagar con transferencia: el servidor revisa el carrito, guarda el pedido con su número y regresa
     la página del pedido (con fotos y el botón para mandarlo por WhatsApp). A la dueña le llega por correo. */
  /* Un número al azar que se queda en este navegador (sin datos personales): con él la tienda
     reconoce si la misma persona ya hizo ese pedido y no lo repite. */
  function navegadorId() {
    try {
      var v = localStorage.getItem(NAV_KEY) || "";
      if (!/^[a-f0-9]{32}$/.test(v) && window.crypto && crypto.getRandomValues) {
        var b = new Uint8Array(16);
        crypto.getRandomValues(b);
        v = Array.prototype.map.call(b, function (x) { return ("0" + x.toString(16)).slice(-2); }).join("");
        localStorage.setItem(NAV_KEY, v);
      }
      return /^[a-f0-9]{32}$/.test(v) ? v : "";
    } catch (e) { return ""; }
  }

  /* El carrito al día: quita lo que ya se vendió, ajusta piezas y usa el precio de hoy
     (pudo cambiar desde que lo agregó). Si algo cambió, se lo dice en el carrito. */
  function carritoAlDia() {
    if (!cart.length || !window.fetch) return;
    var ids = [];
    cart.forEach(function (i) { if (ids.indexOf(i.id) < 0) ids.push(i.id); });
    fetch("carrito-revisar.php?ids=" + encodeURIComponent(ids.join(",")), { credentials: "same-origin", cache: "no-store" })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d || !d.ok || !d.productos) return;
        var avisos = [], usadas = {}, quedan = [], cambio = false;
        cart.forEach(function (i) {
          // Lo que se agregó mientras llegaba la respuesta no se revisó: se queda como está.
          if (ids.indexOf(i.id) < 0) { quedan.push(i); return; }
          var p = d.productos[i.id];
          var libres = p ? p.piezas - (usadas[i.id] || 0) : 0;
          if (!p || libres <= 0) {
            avisos.push("Quitamos “" + i.name + "”" + (i.size ? " (" + i.size + ")" : "") + " de tu carrito porque ya se vendió.");
            return;
          }
          if (i.qty > libres) {
            i.qty = libres;
            avisos.push("De “" + i.name + "” " + (libres === 1 ? "solo queda 1 pieza" : "solo quedan " + libres + " piezas") + "; ajustamos tu carrito.");
          }
          if (Math.abs(Number(p.precio) - i.price) > 0.009) {
            i.price = Number(p.precio);
            avisos.push("El precio de “" + i.name + "” cambió: ahora es " + money(i.price) + ".");
          }
          usadas[i.id] = (usadas[i.id] || 0) + i.qty;
          if (i.stock !== p.piezas) { i.stock = p.piezas; cambio = true; }
          quedan.push(i);
        });
        if (!avisos.length && !cambio) return;  // todo igual: no se toca nada (ni las otras pestañas)
        cart = quedan;
        saveCart();
        renderCart();
        if (avisos.length) avisoCarrito(avisos, true);
      })
      .catch(function () { /* sin internet: la tienda revisa todo otra vez al pedir */ });
  }
  /** Enseña los avisos arriba del carrito; se guardan hasta que la clienta abre su carrito. */
  function avisoCarrito(avisos, nuevos) {
    var el = $("[data-cart-aviso]");
    if (!el || !avisos.length) return;
    el.textContent = "";
    avisos.forEach(function (t) { var p = doc.createElement("p"); p.textContent = t; el.appendChild(p); });
    el.hidden = false;
    if (nuevos) {
      var err = $("[data-cart-error]");
      if (err) err.hidden = true;  // lo que decía el error ya se arregló en el carrito
      try { sessionStorage.setItem(AVISOS_KEY, JSON.stringify(avisos)); } catch (e) { /* sin almacenamiento */ }
      announce(avisos.join(" "));
      var d = $("#carrito");
      if (d && d.open) { try { sessionStorage.removeItem(AVISOS_KEY); } catch (e) { /* nada */ } }
    }
  }

  /* El espacio escondido del carrito (trampa para programas automáticos): una persona lo deja vacío. */
  function trampa() {
    var t = $("[data-cart-trampa]");
    return t ? t.value : "";
  }
  function pedir(btn, carrito, nombre, vaciar, onError) {
    if (!btn || btn.disabled) return;
    var label = $("span", btn);
    var antes = label ? label.textContent : "";
    btn.disabled = true;
    btn.setAttribute("aria-busy", "true");
    if (label) label.textContent = "Registrando tu pedido…";
    announce("Registrando tu pedido.");
    var listo = function () {
      btn.disabled = false;
      btn.removeAttribute("aria-busy");
      if (label) label.textContent = antes;
    };
    fetch("pedir.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      credentials: "same-origin",
      body: JSON.stringify({ nombre: nombre, carrito: carrito, sitio: trampa(), navegador: navegadorId() })
    })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
      .then(function (d) {
        if (d && d.ok && /^pedido\.php\?/.test(d.url || "")) {
          if (vaciar) { cart = []; saveCart(); renderCart(); }
          listo();
          location.href = d.url;
          return;
        }
        throw d || {};
      })
      .catch(function (d) {
        listo();
        onError(d && typeof d.error === "string" ? d.error : "No se pudo registrar tu pedido. Revisa tu internet e intenta de nuevo, o escríbenos por WhatsApp.", d);
        if (d && typeof d.error === "string" && vaciar) carritoAlDia();  // si algo ya se vendió o cambió, el carrito se arregla solo
      });
  }
  function sendOrder(btn) {
    if (!cart.length) return;
    var nameEl = $("[data-cart-name]");
    var err = $("[data-cart-error]");
    if (err) err.hidden = true;
    pedir(btn, cart.map(function (i) { return { id: i.id, talla: i.size, cantidad: i.qty }; }), nameEl ? nameEl.value.trim() : "", true, function (msg, d) {
      cartError(msg, d && d.campo === "nombre" ? nameEl : null, d && d.url);
    });
  }

  /* Pago con tarjeta: el servidor revisa precios y piezas, guarda el pedido y regresa la página
     segura de Mercado Pago. La tienda nunca ve datos de tarjetas. */
  var PAGO_KEY = "mjst-pago";
  function cartError(msg, campo, url) {
    var err = $("[data-cart-error]");
    if (err) {
      err.textContent = msg;
      if (/^pedido\.php\?/.test(url || "")) {
        var a = doc.createElement("a");
        a.href = url;
        a.textContent = "Ver mi pedido";
        err.appendChild(doc.createTextNode(" "));
        err.appendChild(a);
      }
      err.hidden = false;
    }
    if (campo) { campo.setAttribute("aria-invalid", "true"); campo.focus(); }
    announce(msg);
  }
  function resetPay() {
    var btn = $("[data-cart-pay]");
    if (!btn || !btn.disabled) return;
    btn.removeAttribute("aria-busy");
    btn.disabled = !msiAlcanza();
    var label = $("span", btn);
    if (label && btn.getAttribute("data-label-pay")) label.textContent = btn.getAttribute("data-label-pay");
  }
  function payCard(btn) {
    if (!cart.length || btn.disabled || !msiAlcanza()) return;
    if (btn.hasAttribute("data-vista-previa")) {
      // Pago con tarjeta todavía apagado: no abre Mercado Pago, solo explica (en la Mac, a la dueña; en internet, a la clienta).
      var nota = $("[data-pay-note]");
      var aviso = btn.getAttribute("data-vista-previa") === "casa"
        ? "Vista previa: este botón cobra de verdad cuando pegues la clave de Mercado Pago en el panel (Ajustes → Pagos con tarjeta)."
        : "El pago a meses con tarjeta llega muy pronto. Por ahora toca “De contado o transferencia por WhatsApp” y te mandamos los datos.";
      if (nota) { nota.textContent = aviso; nota.classList.add("is-previa"); }
      announce(aviso);
      return;
    }
    var nameEl = $("[data-cart-name]");
    var err = $("[data-cart-error]");
    var nombre = nameEl ? nameEl.value.trim() : "";
    if (err) err.hidden = true;

    var label = $("span", btn);
    if (label && !btn.getAttribute("data-label-pay")) btn.setAttribute("data-label-pay", label.textContent);
    btn.disabled = true;
    btn.setAttribute("aria-busy", "true");
    if (label) label.textContent = "Abriendo Mercado Pago…";
    announce("Abriendo la página de pago de Mercado Pago.");
    fetch("pagar.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      credentials: "same-origin",
      body: JSON.stringify({
        nombre: nombre,
        carrito: cart.map(function (i) { return { id: i.id, talla: i.size, cantidad: i.qty }; }),
        sitio: trampa()
      })
    })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
      .then(function (d) {
        if (d && d.ok && /^https:\/\//.test(d.url || "")) {
          try { localStorage.setItem(PAGO_KEY, String(d.pedido || "")); } catch (e) { /* sin almacenamiento */ }
          location.href = d.url;
          return;
        }
        throw d || {};
      })
      .catch(function (d) {
        resetPay();
        var campo = d && d.campo === "nombre" ? nameEl : null;
        cartError(d && typeof d.error === "string" ? d.error : "No se pudo conectar. Revisa tu internet e intenta de nuevo.", campo);
      });
  }

  /* Mi cuenta: botón para ver la contraseña y confirmación antes de borrar la cuenta. */
  function initCuenta() {
    $$("[data-ver-clave]").forEach(function (b) {
      var input = document.getElementById(b.getAttribute("aria-controls"));
      if (!input) return;
      b.hidden = false;
      b.addEventListener("click", function () {
        var ver = input.type === "password";
        input.type = ver ? "text" : "password";
        b.textContent = ver ? "Ocultar" : "Mostrar";
        b.setAttribute("aria-pressed", ver ? "true" : "false");
      });
    });
    $$("form[data-confirmar]").forEach(function (f) {
      f.addEventListener("submit", function (e) {
        if (!window.confirm(f.getAttribute("data-confirmar"))) e.preventDefault();
      });
    });
  }

  function initCart() {
    cart = loadCart();
    // Regresó de Mercado Pago con el pago aprobado: ese carrito ya se pagó.
    var pagado = $("[data-pedido-pagado]");
    if (pagado) {
      try {
        if (localStorage.getItem(PAGO_KEY) === pagado.getAttribute("data-pedido-pagado")) {
          cart = [];
          saveCart();
          localStorage.removeItem(PAGO_KEY);
        }
      } catch (e) { /* sin almacenamiento */ }
    }
    renderCart();
    try { avisoCarrito(JSON.parse(sessionStorage.getItem(AVISOS_KEY) || "[]"), false); } catch (e) { /* nada */ }
    carritoAlDia();

    doc.addEventListener("click", function (e) {
      var t = e.target.closest("[data-add],[data-buy-now],[data-cart-open],[data-cart-close],[data-qty],[data-remove],[data-cart-send],[data-cart-pay],[data-cart-clear]");
      if (!t) return;
      var box = t.closest("[data-product]");
      if (t.hasAttribute("data-add")) { if (box) addToCart(box, t); }
      else if (t.hasAttribute("data-buy-now")) { if (box) buyNow(box, t); }
      else if (t.hasAttribute("data-cart-open")) openCart();
      else if (t.hasAttribute("data-cart-close")) closeCart();
      else if (t.hasAttribute("data-qty")) {
        var i = Number(t.getAttribute("data-index"));
        if (cart[i]) {
          var tope = Math.max(0, (Number(cart[i].stock) || 99) - enCarrito(cart[i].id, i));
          var nueva = Math.min(tope, 99, cart[i].qty + Number(t.getAttribute("data-qty")));
          if (Number(t.getAttribute("data-qty")) > 0 && nueva === cart[i].qty) announce("No hay más piezas de " + cart[i].name + ".");
          cart[i].qty = nueva;
          if (cart[i].qty <= 0) cart.splice(i, 1);
          saveCart(); renderCart();
        }
      } else if (t.hasAttribute("data-remove")) {
        cart.splice(Number(t.getAttribute("data-remove")), 1);
        saveCart(); renderCart();
        announce("Producto quitado del carrito.");
      } else if (t.hasAttribute("data-cart-clear")) {
        cart = []; saveCart(); renderCart();
        announce("Carrito vacío.");
      } else if (t.hasAttribute("data-cart-send")) sendOrder(t);
      else if (t.hasAttribute("data-cart-pay")) payCard(t);
    });

    doc.addEventListener("input", function (e) {
      var c = e.target;
      if (c && c.hasAttribute("data-cart-name") && c.getAttribute("aria-invalid")) {
        c.removeAttribute("aria-invalid");
        var err = $("[data-cart-error]");
        if (err) err.hidden = true;
      }
    });

    doc.addEventListener("change", function (e) {
      var r = e.target;
      if (r && r.name === "talla") {
        var box = r.closest("[data-product]");
        var label = box && $("[data-size-label]", box);
        if (label) label.textContent = r.value;
        var sizes = box && $("[data-sizes]", box);
        if (sizes) sizes.classList.remove("needs-size");
        var warn = box && $("[data-size-warning]", box);
        if (warn) warn.hidden = true;
      }
    });

    var d = $("#carrito");
    if (d) d.addEventListener("click", function (e) { if (e.target === d) closeCart(); });

    window.addEventListener("storage", function (e) {
      if (e.key === KEY) { cart = loadCart(); renderCart(); }
    });
    window.addEventListener("pageshow", function (e) {
      if (e.persisted) {
        cart = loadCart(); renderCart(); resetPay(); carritoAlDia();
        $$("[data-cart-send][aria-busy],[data-buy-now][aria-busy]").forEach(function (b) { b.disabled = false; b.removeAttribute("aria-busy"); });
      }
    });
  }

  /* -----------------------------------------------------------------
     SiriTime, la asistente con IA. Solo se abre cuando la persona toca el botón.
     El texto de SiriTime se pinta con textContent; solo las rutas exactas
     producto.php?id=… se vuelven enlaces.
     ----------------------------------------------------------------- */
  var RUTA = "producto.php?id=";
  var RUTA_RE = /producto\.php\?id=[a-z0-9-]+/g;

  function initChat() {
    var panel = $("#chat");
    var fab = $("[data-chat-open]");
    if (!panel || !fab) return;
    var log = $("[data-chat-log]", panel);
    var form = $("[data-chat-form]", panel);
    var input = $("[data-chat-input]", panel);
    var boton = $("[data-chat-send]", panel);
    var typing = $("[data-chat-typing]", panel);
    var sugerencias = $("[data-chat-sugerencias]", panel);
    var historial = cargar();
    var esperando = false;

    function valido(m) {
      return m && (m.rol === "usuario" || m.rol === "mimi") && typeof m.texto === "string" && m.texto.length > 0;
    }
    function cargar() {
      try {
        var v = JSON.parse(sessionStorage.getItem(CHAT_KEY) || "[]");
        return Array.isArray(v) ? v.filter(valido).slice(-30) : [];
      } catch (e) { return []; }
    }
    function guardar() {
      try { sessionStorage.setItem(CHAT_KEY, JSON.stringify(historial.slice(-30))); } catch (e) { /* sin almacenamiento */ }
    }

    function burbuja(m) {
      var el = doc.createElement("div");
      el.className = "chat-msg " + (m.error ? "chat-error" : m.rol === "usuario" ? "chat-user" : "chat-bot");
      if (m.rol !== "mimi" || m.error) { el.textContent = m.texto; return el; }
      var t = m.texto, desde = 0, r;
      RUTA_RE.lastIndex = 0;
      while ((r = RUTA_RE.exec(t))) {
        if (r.index > desde) el.appendChild(doc.createTextNode(t.slice(desde, r.index)));
        var a = doc.createElement("a");
        var id = r[0].slice(RUTA.length);
        a.href = r[0];
        a.textContent = "Ver producto";
        var nombre = m.enlaces && typeof m.enlaces[id] === "string" ? m.enlaces[id] : "";
        if (nombre) a.setAttribute("aria-label", "Ver producto: " + nombre);
        el.appendChild(a);
        desde = r.index + r[0].length;
      }
      if (desde < t.length) el.appendChild(doc.createTextNode(t.slice(desde)));
      return el;
    }
    function abajo() { log.scrollTop = log.scrollHeight; }
    function pintar() {
      $$(".chat-msg:not(.chat-bienvenida)", log).forEach(function (n) { n.remove(); });
      historial.forEach(function (m) { log.appendChild(burbuja(m)); });
      if (sugerencias) sugerencias.hidden = historial.length > 0;
      abajo();
    }
    function ocupado(si) {
      esperando = si;
      boton.disabled = si;
      typing.hidden = !si;
      panel.setAttribute("aria-busy", si ? "true" : "false");
    }
    var aviso = $("[data-chat-aviso]");
    function sinAviso() {
      html.classList.add("sin-aviso-chat");
      try { sessionStorage.setItem("mjst-aviso-chat", "0"); } catch (e) { /* sin almacenamiento */ }
    }
    if (aviso) {
      $("[data-chat-aviso-abrir]", aviso).addEventListener("click", function () { abrir(); });
      $("[data-chat-aviso-cerrar]", aviso).addEventListener("click", function () { sinAviso(); fab.focus(); });
    }
    function abrir() {
      sinAviso();
      panel.hidden = false;
      fab.setAttribute("aria-expanded", "true");
      html.classList.add("chat-abierto");
      pintar();
      input.focus();
    }
    function cerrar() {
      panel.hidden = true;
      fab.setAttribute("aria-expanded", "false");
      html.classList.remove("chat-abierto");
      fab.focus();
    }
    function avisoError(texto) {
      log.appendChild(burbuja({
        rol: "mimi", error: true,
        texto: texto || "No pude responder en este momento. Intenta de nuevo en un ratito o escríbenos por WhatsApp."
      }));
    }

    function enviar(texto) {
      texto = String(texto || "").replace(/\s+/g, " ").trim().slice(0, 500);
      if (!texto || esperando) return;
      var m = { rol: "usuario", texto: texto };
      historial.push(m);
      guardar();
      log.appendChild(burbuja(m));
      if (sugerencias) sugerencias.hidden = true;
      input.value = "";
      ocupado(true);
      abajo();

      var ctrl = window.AbortController ? new AbortController() : null;
      var reloj = setTimeout(function () { if (ctrl) ctrl.abort(); }, 35000);
      var mensajes = historial.slice(-10).map(function (x) { return { rol: x.rol, texto: x.texto }; });

      fetch("chat.php", {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json", "Accept": "application/json" },
        body: JSON.stringify({ mensajes: mensajes }),
        signal: ctrl ? ctrl.signal : undefined
      })
        .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
        .then(function (d) {
          if (d && d.ok && typeof d.respuesta === "string" && d.respuesta) {
            var resp = {
              rol: "mimi",
              texto: d.respuesta.slice(0, 4000),
              enlaces: d.enlaces && typeof d.enlaces === "object" && !Array.isArray(d.enlaces) ? d.enlaces : {}
            };
            historial.push(resp);
            guardar();
            log.appendChild(burbuja(resp));
          } else {
            avisoError(d && typeof d.error === "string" ? d.error : "");
          }
        }, function () { avisoError(""); })
        .then(function () {
          clearTimeout(reloj);
          ocupado(false);
          abajo();
        });
    }

    fab.addEventListener("click", function () { if (panel.hidden) abrir(); else cerrar(); });
    $("[data-chat-close]", panel).addEventListener("click", cerrar);
    $("[data-chat-reset]", panel).addEventListener("click", function () {
      if (esperando) return;
      historial = [];
      guardar();
      pintar();
      input.focus();
    });
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      enviar(input.value);
    });
    $$("[data-chat-sugerencia]", panel).forEach(function (b) {
      b.addEventListener("click", function () { enviar(b.textContent); });
    });
    doc.addEventListener("keydown", function (e) {
      if (e.key !== "Escape" || panel.hidden) return;
      var carrito = $("#carrito");
      if (carrito && carrito.open) return;
      cerrar();
    });
  }

  function boot() {
    safe(initFotos, "fotos");
    safe(initLogo, "logo");
    safe(initAnclas, "anclas");
    safe(initAtajos, "atajos");
    safe(initMenus, "menus");
    safe(initFiltros, "filtros");
    safe(initWaLinks, "whatsapp");
    safe(initAutosubmit, "autosubmit");
    safe(initShare, "compartir");
    safe(initGalleries, "galleries");
    safe(initVitrina, "vitrina");
    safe(initCuenta, "cuenta");
    safe(initCart, "cart");
    safe(initChat, "chat");
    html.classList.add("is-ready");
  }

  if (doc.readyState === "loading") doc.addEventListener("DOMContentLoaded", boot);
  else boot();
})();
