<?php
/* MJ Shopping Time — piezas de página compartidas (cabecera, pie, tarjeta de producto, asistente). */
declare(strict_types=1);
require_once __DIR__ . '/mercadopago.php';
require_once __DIR__ . '/clientes.php';
require_once __DIR__ . '/avisos.php';

/** El único código escrito dentro de la página (corre antes de pintar). El navegador lo reconoce por su huella: ver politica_contenido(). */
const CODIGO_INICIO = '(function(d){d.classList.add("js");try{localStorage.removeItem("mjst-modo");if(sessionStorage.getItem("mjst-aviso-chat")==="0")d.classList.add("sin-aviso-chat")}catch(e){}})(document.documentElement);';

/** Letras de lo primero que se ve: se piden junto con los estilos para que el texto no cambie de letra a la vista.
 *  Las demás las pide el navegador cuando le tocan. Son las mismas rutas que al principio de styles.css. */
const LETRAS_ARRIBA = ['assets/fonts/inter-v21.woff2', 'assets/fonts/cormorant-v21.woff2'];

function sprite(): string
{
    return <<<SVG
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
  <symbol id="i-bag" viewBox="0 0 24 24"><path d="M5 8h14l-1.2 12H6.2zM9 8V6.5a3 3 0 0 1 6 0V8"/></symbol>
  <symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/></symbol>
  <symbol id="i-left" viewBox="0 0 24 24"><path d="M14.5 5.5 8 12l6.5 6.5"/></symbol>
  <symbol id="i-right" viewBox="0 0 24 24"><path d="M9.5 5.5 16 12l-6.5 6.5"/></symbol>
  <symbol id="i-down" viewBox="0 0 24 24"><path d="m6 9.5 6 6 6-6"/></symbol>
  <symbol id="i-up" viewBox="0 0 24 24"><path d="M12 19V5M6 11l6-6 6 6"/></symbol>
  <symbol id="i-check" viewBox="0 0 24 24"><path d="m5 12.5 4.2 4.2L19 7"/></symbol>
  <symbol id="i-close" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></symbol>
  <symbol id="i-menu" viewBox="0 0 24 24"><path d="M4 8h16M4 16h16"/></symbol>
  <symbol id="i-share" viewBox="0 0 24 24"><path d="M12 15V3.5M7.5 8 12 3.5 16.5 8M5 12.5V19a1.5 1.5 0 0 0 1.5 1.5h11A1.5 1.5 0 0 0 19 19v-6.5"/></symbol>
  <symbol id="i-tag" viewBox="0 0 24 24"><path d="M3.5 12.2V4.5a1 1 0 0 1 1-1h7.7l8.3 8.3a1.4 1.4 0 0 1 0 2l-6.2 6.2a1.4 1.4 0 0 1-2 0z"/><circle cx="8" cy="8" r="1.3"/></symbol>
  <symbol id="i-compras" viewBox="0 0 24 24"><path d="M6 3.5h12v17l-2.4-1.5-2.4 1.5L12 19.7l-1.2.8-2.4-1.5L6 20.5z"/><path d="M9 8.5h6M9 12h6M9 15.5h3.5"/></symbol>
  <symbol id="i-user" viewBox="0 0 24 24"><circle cx="12" cy="8.5" r="3.8"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0"/></symbol>
  <symbol id="i-card" viewBox="0 0 24 24"><rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="M3 10h18M7 14.5h4"/></symbol>
  <symbol id="i-chat" viewBox="0 0 24 24"><path d="M4.5 18.5V6.5a2 2 0 0 1 2-2h11a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H8.5z"/><path d="M8.5 9.5h7M8.5 12.5h4.5"/></symbol>
  <symbol id="i-send" viewBox="0 0 24 24"><path d="M4 12 20 4l-4.5 16-3.5-6.5z"/><path d="M12 13.5 20 4"/></symbol>
  <symbol id="i-reset" viewBox="0 0 24 24"><path d="M4.5 12a7.5 7.5 0 1 0 2.2-5.3L4.5 9"/><path d="M4.5 4.5V9H9"/></symbol>
  <symbol id="i-wa" viewBox="0 0 24 24"><path d="M12 2.2a9.7 9.7 0 0 0-8.4 14.6L2.3 21.7l5-1.3A9.7 9.7 0 1 0 12 2.2zm0 17.7c-1.5 0-2.9-.4-4.2-1.1l-.3-.2-3 .8.8-2.9-.2-.3A8 8 0 1 1 12 19.9zm4.4-6c-.2-.1-1.4-.7-1.7-.8-.2-.1-.4-.1-.5.1l-.8.9c-.1.2-.3.2-.5.1a6.6 6.6 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.5-.4h-.5a.9.9 0 0 0-.6.3 2.7 2.7 0 0 0-.8 2c0 1.2.9 2.3 1 2.5.1.2 1.7 2.7 4.2 3.7 1.6.7 2.2.7 3 .6.5-.1 1.4-.6 1.6-1.1.2-.6.2-1 .1-1.1l-.6-.4z"/></symbol>
</svg>
SVG;
}

function icono(string $id, string $clase = 'ico'): string
{
    return '<svg class="' . h($clase) . '" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-' . h($id) . '"></use></svg>';
}

/** Logo de la tienda (la tienda es solo en modo oscuro: logo negro con dorado). */
function logo(int $tam, string $clase = ''): string
{
    $src = $tam > 160 ? 640 : 160;
    $c = trim('logo ' . $clase);
    $ruta = 'assets/img/logo-oscuro-' . $src . '.webp';
    // Con versión: si el logo cambia, los celulares que ya lo tenían guardado bajan el nuevo en seguida.
    return '<img class="' . h($c) . '" src="' . h($ruta . '?v=' . v_archivo($ruta)) . '" width="' . $tam . '" height="' . $tam . '" alt="" decoding="async">';
}

/** Lista de secciones como enlaces (con cuántos productos tiene cada una o "Pronto"). */
function enlaces_secciones(string $activa = ''): string
{
    $out = '';
    foreach (conteo_secciones() as $k => $n) {
        $foto = mini_foto(foto_seccion($k));
        $out .= '<a href="' . h(url_catalogo(['cat' => $k])) . '"' . ($k === $activa ? ' aria-current="page"' : '')
            . ($n ? '' : ' class="is-pronto"') . '>'
            . ($foto ? '<img src="' . h($foto) . '" width="96" height="120" alt="" loading="lazy" decoding="async">' : '<i aria-hidden="true"></i>')
            . '<span>' . h(nombre_cat($k)) . '<small>' . ($n ? $n . ' ' . ($n === 1 ? 'producto' : 'productos') : 'Muy pronto') . '</small></span></a>';
    }
    return $out;
}

/**
 * Abre la página.
 * $o: titulo, descripcion, activo ('inicio'|'todo'|'mujer'|'hombre'|'ofertas'|cat), q (búsqueda),
 *     imagen (ruta relativa para compartir), tipo ('website'|'product'), jsonld (array)
 */
function cabecera(array $o): void
{
    $titulo = $o['titulo'] ?? TIENDA_NOMBRE . ' — ' . TIENDA_LEMA;
    $desc = $o['descripcion'] ?? 'MJ Shopping Time (mjshoppingtime.com): tienda en línea de bolsos, ropa, calzado, perfumes y cremas originales. Arma tu carrito y haz tu pedido; te atendemos por WhatsApp.';
    $activo = $o['activo'] ?? '';
    $q = $o['q'] ?? '';
    $img = url_absoluta($o['imagen'] ?? 'assets/img/compartir.jpg?v=' . v_archivo('assets/img/compartir.jpg'));
    // Medidas de la imagen para compartir: con ellas WhatsApp y Facebook la enseñan en grande desde la primera vez.
    $img_tam = $o['imagen_tam'] ?? (isset($o['imagen']) ? null : [1200, 630]);
    $admin = admin_visitante(); // antes de escribir nada: lee la sesión del panel si existe
    $yo = cliente_actual();
    $cuenta_txt = $yo ? explode(' ', (string) $yo['nombre'])[0] : 'Entrar';
    $conteo = conteo_secciones();
    arsort($conteo);
    $top = array_slice(array_keys(array_filter($conteo)), 0, 3);
    $principales = [
        ['catalogo.php', 'Toda la tienda', 'todo'],
        ['catalogo.php?depto=mujer', 'Mujer', 'mujer'],
        ['catalogo.php?depto=hombre', 'Hombre', 'hombre'],
    ];
    $cortos = ['playeras' => 'Playeras', 'perfumes' => 'Perfumes', 'cuidado' => 'Cremas', 'calzado' => 'Tenis', 'bolsas' => 'Bolsas', 'sueteres' => 'Suéteres'];
    foreach ($top as $c) $principales[] = [url_catalogo(['cat' => $c]), $cortos[$c] ?? explode(' y ', nombre_cat($c))[0], $c];
    $principales[] = ['catalogo.php?oferta=1', 'Ofertas', 'ofertas'];
    $nav = function () use ($principales, $activo): string {
        $out = '';
        foreach ($principales as [$href, $txt, $key]) {
            $out .= '<a href="' . h($href) . '"' . ($key === $activo ? ' aria-current="page"' : '') . '>' . h($txt) . '</a>';
        }
        return $out;
    };
    // Mi cuenta no se deja meter dentro de otra página; las demás, solo dentro de la propia tienda.
    if (!headers_sent()) header('Content-Security-Policy: ' . politica_contenido($activo === 'cuenta' ? "'none'" : "'self'", CODIGO_INICIO));
    ?>
<!doctype html>
<html lang="es-MX" data-modo="oscuro">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?= h($titulo) ?></title>
  <meta name="description" content="<?= h($desc) ?>">
  <?php if (($o['activo'] ?? '') === 'inicio'): ?><meta name="google-site-verification" content="<?= h(GOOGLE_VERIFICACION) ?>">
  <meta name="msvalidate.01" content="<?= h(BING_VERIFICACION) ?>"><?php endif; ?>
  <?php if (isset($o['canonica'])): ?>
  <link rel="canonical" href="<?= h(url_absoluta($o['canonica'])) ?>">
  <meta property="og:url" content="<?= h(url_absoluta($o['canonica'])) ?>">
  <?php endif; ?>
  <meta name="theme-color" content="#141012">
  <meta name="color-scheme" content="dark">
  <meta property="og:site_name" content="<?= h(TIENDA_NOMBRE) ?>">
  <meta property="og:type" content="<?= h($o['tipo'] ?? 'website') ?>">
  <meta property="og:title" content="<?= h($titulo) ?>">
  <meta property="og:description" content="<?= h($desc) ?>">
  <meta property="og:image" content="<?= h($img) ?>">
<?php if ($img_tam): ?>
  <meta property="og:image:type" content="image/jpeg">
  <meta property="og:image:width" content="<?= (int) $img_tam[0] ?>">
  <meta property="og:image:height" content="<?= (int) $img_tam[1] ?>">
<?php endif; ?>
  <meta property="og:locale" content="es_MX">
  <meta name="twitter:card" content="summary_large_image">
  <link rel="icon" href="assets/favicon-64.png?v=<?= v_archivo('assets/favicon-64.png') ?>" type="image/png">
  <link rel="apple-touch-icon" href="assets/apple-touch-icon.png?v=<?= v_archivo('assets/apple-touch-icon.png') ?>">
  <script><?= CODIGO_INICIO ?></script>
<?php foreach (LETRAS_ARRIBA as $letra): ?>
  <link rel="preload" href="<?= h($letra) ?>" as="font" type="font/woff2" crossorigin>
<?php endforeach; ?>
  <link rel="stylesheet" href="styles.css?v=<?= v_archivo('styles.css') ?>">
  <script defer src="main.js?v=<?= v_archivo('main.js') ?>"></script>
  <?php if (!empty($o['jsonld'])): ?>
  <script type="application/ld+json"><?= json_encode($o['jsonld'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <?php endif; ?>
</head>
<body data-whatsapp="<?= h(whatsapp_numero()) ?>">
  <a class="skip-link" href="#contenido">Saltar al contenido</a>
  <?= sprite() ?>
  <?= temporada_franja_html() ?>

  <header class="site-header" id="arriba">
    <div class="container header-inner">
      <a class="brand" href="index.php" data-logo aria-label="<?= h(TIENDA_NOMBRE) ?>, ir al inicio">
        <?= logo(52, 'brand-logo') ?>
        <span class="brand-text">
          <span class="brand-name">MJ <em>Shopping Time</em></span>
          <span class="brand-tag"><?= h(TIENDA_LEMA) ?></span>
        </span>
      </a>
      <form class="search" action="catalogo.php" method="get" role="search">
        <label class="sr-only" for="buscar">Buscar en la tienda</label>
        <input id="buscar" type="search" name="q" value="<?= h($q) ?>" autocomplete="off" enterkeyhint="search" maxlength="80" placeholder="Busca “bolsa negra” o “perfume”">
        <button type="submit" aria-label="Buscar"><?= icono('search') ?></button>
      </form>
      <div class="header-actions">
        <details class="menu">
          <summary aria-label="Abrir menú"><?= icono('menu') ?><span>Menú</span></summary>
          <nav class="menu-panel" aria-label="Menú">
            <div class="menu-main"><?= $nav() ?></div>
            <p class="menu-title">Secciones</p>
            <div class="menu-secciones"><?= enlaces_secciones($activo) ?></div>
            <div class="menu-extra">
              <a href="compras.php">Mis compras</a>
              <a href="cuenta.php"><?= $yo ? 'Mi cuenta' : 'Entrar o crear cuenta' ?></a>
              <a href="index.php#como-comprar">Cómo comprar</a>
              <a href="#contacto">Contacto</a>
              <?php if ($admin): ?><a class="menu-panel-link" href="admin/">Panel de la tienda</a><?php endif; ?>
            </div>
          </nav>
        </details>
        <a class="compras-btn" href="compras.php" aria-label="Mis compras" title="Mis compras"<?= ($o['activo'] ?? '') === 'compras' ? ' aria-current="page"' : '' ?>>
          <?= icono('compras') ?><span class="compras-btn-label">Mis compras</span>
        </a>
        <a class="cuenta-btn" href="cuenta.php" aria-label="<?= $yo ? 'Mi cuenta' : 'Entrar o crear cuenta' ?>" title="<?= $yo ? 'Mi cuenta' : 'Entrar o crear cuenta' ?>"<?= ($o['activo'] ?? '') === 'cuenta' ? ' aria-current="page"' : '' ?>>
          <?= icono('user') ?><span class="cuenta-btn-label"><?= h($cuenta_txt) ?></span>
        </a>
        <button class="cart-btn" type="button" data-cart-open aria-haspopup="dialog" aria-controls="carrito" aria-label="Abrir carrito, 0 piezas">
          <?= icono('bag') ?>
          <span class="cart-btn-label">Carrito</span>
          <span class="cart-count" data-cart-count>0</span>
        </button>
      </div>
    </div>
    <nav class="container nav-links" aria-label="Principal">
      <?= $nav() ?>
      <details class="secciones">
        <summary>Todas las secciones <?= icono('down') ?></summary>
        <div class="secciones-panel"><?= enlaces_secciones($activo) ?></div>
      </details>
      <a class="nav-como" href="index.php#como-comprar">Cómo comprar</a>
      <?php if ($admin): ?><a class="nav-panel" href="admin/">Panel</a><?php endif; ?>
    </nav>
  </header>
<?php
}

/** Preguntas rápidas del asistente, según lo que hay en la tienda. */
function sugerencias_chat(): array
{
    $s = [];
    $ofertas = array_filter(productos_visibles(), 'descuento');
    if ($ofertas) $s[] = '¿Qué tienen en oferta?';
    $conteo = conteo_secciones();
    $marcas = $conteo['bolsas'] ? marcas(filtrar(['cat' => 'bolsas'])) : [];
    arsort($marcas);
    $m = array_key_first($marcas);
    if ($m) $s[] = '¿Qué bolsas ' . $m . ' tienen?';
    elseif ($conteo['bolsas']) $s[] = '¿Qué bolsas tienen?';
    elseif ($conteo['perfumes']) $s[] = '¿Qué perfumes y kits tienen?';
    $s[] = '¿Cómo hago mi pedido?';
    return array_slice($s, 0, 3);
}

function pie(): void
{
    $conteo = conteo_secciones();
    $tarjeta = mp_mostrar();
    $yo_c = cliente_actual();
    $yo_nombre = $yo_c ? (string) $yo_c['nombre'] : '';
    ?>
  <footer class="site-footer" id="contacto">
    <div class="container contact">
      <div>
        <p class="eyebrow eyebrow-light">Contacto</p>
        <h2>¿Dudas con un producto <em>o tu talla?</em></h2>
        <p>Escríbenos por WhatsApp y te ayudamos a elegir. Ahí mismo acordamos el pago y la entrega de tu pedido. También nos encuentras en <a class="footer-correo" href="mailto:<?= h(TIENDA_CORREO) ?>"><?= h(TIENDA_CORREO) ?></a>.</p>
      </div>
      <a class="btn btn-gold" href="https://wa.me/" data-wa="Hola, tengo una pregunta sobre la tienda.">
        <?= icono('wa', 'ico ico-fill') ?>
        Escribir por WhatsApp
      </a>
    </div>
    <div class="container footer-grid">
      <div class="footer-brand">
        <img src="assets/img/logo-oscuro-160.webp?v=<?= v_archivo('assets/img/logo-oscuro-160.webp') ?>" width="72" height="72" alt="" decoding="async">
        <p><strong>MJ Shopping Time</strong><br><?= h(TIENDA_LEMA) ?>.</p>
      </div>
      <nav class="footer-col" aria-label="Secciones">
        <p class="footer-title">Secciones</p>
        <?php foreach ($conteo as $k => $n): if (!$n) continue; ?>
          <a href="<?= h(url_catalogo(['cat' => $k])) ?>"><?= h(nombre_cat($k)) ?></a>
        <?php endforeach; ?>
      </nav>
      <nav class="footer-col" aria-label="Tienda">
        <p class="footer-title">Tienda</p>
        <a href="catalogo.php">Toda la tienda</a>
        <a href="catalogo.php?depto=mujer">Mujer</a>
        <a href="catalogo.php?depto=hombre">Hombre</a>
        <a href="catalogo.php?oferta=1">Ofertas</a>
      </nav>
      <nav class="footer-col" aria-label="Ayuda">
        <p class="footer-title">Ayuda</p>
        <a href="https://wa.me/" data-wa="Hola, tengo una pregunta sobre la tienda.">WhatsApp</a>
        <a href="mailto:<?= h(TIENDA_CORREO) ?>">Correo</a>
        <a href="index.php#como-comprar">Cómo comprar</a>
        <a href="cuenta.php">Mi cuenta</a>
        <a href="privacidad.php">Aviso de privacidad</a>
        <?php if (admin_visitante()): ?><a href="admin/">Panel de la tienda</a><?php endif; ?>
      </nav>
    </div>
    <div class="container footer-bottom">
      <p>© <?= date('Y') ?> MJ Shopping Time · mjshoppingtime.com · Productos originales</p>
      <a class="arriba" href="#arriba" data-arriba><?= icono('up') ?> Volver arriba</a>
    </div>
  </footer>

  <dialog class="cart" id="carrito" aria-labelledby="cart-title">
    <div class="cart-inner">
      <div class="cart-head">
        <h2 id="cart-title">Tu carrito</h2>
        <button class="icon-btn" type="button" data-cart-close aria-label="Cerrar carrito"><?= icono('close') ?></button>
      </div>
      <div class="cart-body">
        <div class="cart-aviso" data-cart-aviso role="status" hidden></div>
        <div class="cart-empty" data-cart-empty>
          <p>Tu carrito está vacío.</p>
          <a class="btn btn-ghost btn-sm" href="catalogo.php">Ver toda la tienda</a>
        </div>
        <ul class="cart-list" data-cart-list></ul>
      </div>
      <div class="cart-foot" data-cart-foot hidden>
        <div class="cart-total"><span>Total</span><strong data-cart-total>$0</strong></div>
        <?php if ($tarjeta):
            /* Barrita de meses sin intereses: se llena en escala real con el total del carrito hasta la compra mínima.
               Mientras no se llena, el botón de tarjeta no deja pagar (la tarjeta es solo para meses sin intereses). */ ?>
        <div class="msi" data-msi data-msi-min="<?= (int) mp_minimo() ?>" data-msi-meses="<?= mp_meses() ?>">
          <p class="msi-titulo" data-msi-titulo><?= mp_meses() ?> meses sin intereses en compras desde <?= dinero(mp_minimo()) ?></p>
          <div class="msi-barra" data-msi-barra role="progressbar" aria-label="Lo que llevas para pagar a meses sin intereses" aria-valuemin="0" aria-valuemax="<?= (int) mp_minimo() ?>" aria-valuenow="0"><span data-msi-relleno></span></div>
          <p class="msi-nota" data-msi-nota>Con tarjeta de crédito, en la página segura de Mercado Pago.</p>
        </div>
        <?php endif; ?>
        <label class="field">Tu nombre
          <input type="text" data-cart-name autocomplete="name" maxlength="60" placeholder="Para tu pedido" value="<?= h($yo_nombre) ?>">
        </label>
        <?php /* Trampa para programas automáticos: nadie la ve; si llega llena, el pedido no se guarda. */ ?>
        <label class="cart-trampa" aria-hidden="true">No escribas aquí
          <input type="text" name="sitio_web" data-cart-trampa tabindex="-1" autocomplete="off">
        </label>
        <button class="btn btn-primary btn-block" type="button" data-cart-send>
          <?= icono('wa', 'ico ico-fill') ?>
          <span>De contado o transferencia por WhatsApp</span>
        </button>
        <p class="cart-pay-note">Te llega tu número de pedido y se abre WhatsApp con tu pedido listo para mandarlo; ahí te pasamos los datos para pagar.</p>
        <?php if ($tarjeta): ?>
        <button class="btn btn-ghost btn-block" type="button" data-cart-pay<?= mp_vista_previa() ? ' data-vista-previa="' . (vista_local() ? 'casa' : 'pronto') . '"' : '' ?>>
          <?= icono('card') ?>
          <span>Pagar a <?= mp_meses() ?> meses sin intereses</span>
        </button>
        <p class="cart-pay-note" data-pay-note>Llena la barrita para pagar a meses con tarjeta de crédito.</p>
        <?php endif; ?>
        <p class="cart-error" data-cart-error role="alert" hidden></p>
        <div class="cart-foot-row">
          <p class="cart-note">La entrega se acuerda contigo por WhatsApp.</p>
          <button class="link-btn" type="button" data-cart-clear>Vaciar</button>
        </div>
      </div>
    </div>
  </dialog>

  <?php if (chat_activo()): ?>
  <div class="chat-aviso" data-chat-aviso>
    <button class="chat-aviso-abrir" type="button" data-chat-aviso-abrir><strong>¿Necesitas ayuda?</strong><span>Pregúntale a SiriTime</span></button>
    <button class="chat-aviso-cerrar" type="button" data-chat-aviso-cerrar aria-label="Ocultar este mensaje"><?= icono('close') ?></button>
  </div>
  <button class="chat-fab" type="button" data-chat-open aria-controls="chat" aria-expanded="false" aria-label="Abrir el chat con SiriTime" title="Pregúntale a SiriTime">
    <?= icono('chat') ?>
  </button>
  <section class="chat" id="chat" role="dialog" aria-modal="false" aria-labelledby="chat-titulo" aria-describedby="chat-desc" hidden>
    <header class="chat-head">
      <img src="assets/img/logo-oscuro-160.webp?v=<?= v_archivo('assets/img/logo-oscuro-160.webp') ?>" width="40" height="40" alt="" class="chat-avatar">
      <div class="chat-head-text">
        <h2 id="chat-titulo">SiriTime</h2>
        <p id="chat-desc">Asistente de MJ Shopping Time</p>
      </div>
      <button class="icon-btn" type="button" data-chat-reset aria-label="Empezar una conversación nueva" title="Conversación nueva"><?= icono('reset') ?></button>
      <button class="icon-btn" type="button" data-chat-close aria-label="Cerrar el chat"><?= icono('close') ?></button>
    </header>
    <div class="chat-body" data-chat-log role="log" aria-live="polite" aria-label="Conversación con SiriTime">
      <div class="chat-msg chat-bot chat-bienvenida">¡Hola! Soy SiriTime, la asistente de MJ Shopping Time. Te ayudo a encontrar bolsas, perfumes, ropa y más, y te explico cómo hacer tu pedido. ¿Qué buscas hoy?</div>
      <div class="chat-sugerencias" data-chat-sugerencias>
        <?php foreach (sugerencias_chat() as $s): ?>
          <button type="button" data-chat-sugerencia><?= h($s) ?></button>
        <?php endforeach; ?>
      </div>
    </div>
    <p class="chat-escribiendo" data-chat-typing hidden><span class="chat-puntos" aria-hidden="true"><i></i><i></i><i></i></span> SiriTime está escribiendo…</p>
    <form class="chat-form" data-chat-form>
      <label class="sr-only" for="chat-texto">Escribe tu pregunta para SiriTime</label>
      <input id="chat-texto" type="text" maxlength="500" autocomplete="off" enterkeyhint="send" placeholder="Escribe tu pregunta…" data-chat-input>
      <button class="chat-enviar" type="submit" aria-label="Enviar pregunta" data-chat-send><?= icono('send') ?></button>
    </form>
    <p class="chat-nota"><?= chat_con_ia() ? 'SiriTime usa inteligencia artificial y puede equivocarse. ' : '' ?>No escribas datos personales. El precio que vale es el de cada producto.</p>
  </section>
  <?php endif; ?>
  <p class="sr-only" aria-live="polite" data-live></p>
</body>
</html>
<?php
}

/** Precio con descuento: el de antes tachado y el de ahora (sin porcentajes; la pieza lleva su notita de Oferta). */
function bloque_precio(array $p, string $clase = 'price'): string
{
    $off = descuento($p);
    $html = '<p class="' . h($clase) . '">';
    if ($off) $html .= '<s class="price-before"><span class="sr-only">Antes </span>' . dinero($p['precio_antes']) . '</s> ';
    $html .= '<span class="price-now">' . dinero($p['precio']) . '</span>';
    return $html . '</p>';
}

/** Tarjeta del catálogo: fotos navegables con flechas (al pasar el cursor) y enlace a la ficha.
 *  $foto: atributos de su primera foto; las demás de la galería siempre esperan a que alguien se acerque (main.js). */
function tarjeta(array $p, string $foto = ' loading="lazy"'): string
{
    $url = h(url_producto($p));
    $fotos = $p['fotos'] ?? [];
    $nombre = h($p['nombre']);
    $slides = '';
    foreach ($fotos as $i => $f) {
        $slides .= '<a class="card-slide" href="' . $url . '" tabindex="-1"' . ($i ? ' aria-hidden="true"' : '') . '>'
            . '<img src="' . h($f['sm']) . '" width="480" height="600" alt="' . ($i ? '' : $nombre) . '"' . ($i ? ' loading="lazy"' : $foto) . ' decoding="async"></a>';
    }
    if (!$fotos) {
        $slides = '<a class="card-slide card-slide-empty" href="' . $url . '" tabindex="-1"><span>Foto próximamente</span></a>';
    }
    $n = count($fotos);
    $controles = '';
    if ($n > 1) {
        $dots = str_repeat('<span></span>', $n);
        $controles = '<button class="gal-arrow gal-prev" type="button" data-prev aria-label="Foto anterior de ' . $nombre . '">' . icono('left') . '</button>'
            . '<button class="gal-arrow gal-next" type="button" data-next aria-label="Foto siguiente de ' . $nombre . '">' . icono('right') . '</button>'
            . '<div class="gal-dots" aria-hidden="true">' . $dots . '</div>';
    }
    $off = descuento($p);
    $badge = $off ? oferta_notita_html('card-badge') : '';
    return '<article class="card">'
        . '<div class="card-gallery" data-gallery>' . $badge . '<div class="gal-track" data-track>' . $slides . '</div>' . $controles . '</div>'
        . '<a class="card-body" href="' . $url . '">'
        . '<h3 class="card-name">' . $nombre . '</h3>'
        . bloque_precio($p)
        . mp_mensualidad_html((float) $p['precio'], 'card-meses')
        . '<p class="card-meta">' . h(nombre_cat($p['cat'])) . '</p>'
        . '</a></article>';
}

/** $arriba: cuántas tarjetas se ven al abrir la página en un celular. Sus fotos cargan normal (la primera, antes que todo);
 *  las demás, al irse acercando. */
function rejilla(array $lista, int $arriba = 0): string
{
    $h = '';
    foreach (array_values($lista) as $i => $p) $h .= $i < $arriba ? tarjeta($p, $i === 0 ? ' fetchpriority="high"' : '') : tarjeta($p);
    return '<div class="product-grid">' . $h . '</div>';
}
