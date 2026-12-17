<?php
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/plantilla.php';
require_once __DIR__ . '/inc/avisos.php';

$todos = productos_visibles();
$destacados = array_slice(ordenar(filtrar(['destacado' => 1]), 'nuevo'), 0, 8);
$ofertas = ordenar(filtrar(['oferta' => 1]), 'nuevo');

/* Fotos de la portada: una bolsa, un kit y algo de hombre (de los destacados si hay). */
$elegir = function (array $f) use ($todos): ?array {
    $lista = array_filter(filtrar($f + ['destacado' => 1]), fn($p) => !empty($p['fotos']));
    if (!$lista) $lista = array_filter(filtrar($f), fn($p) => !empty($p['fotos']));
    if (!$lista) return null;
    usort($lista, fn($a, $b) => count($b['fotos']) <=> count($a['fotos']));
    return $lista[0];
};
$portada = array_values(array_filter([
    $elegir(['cat' => 'bolsas', 'depto' => 'mujer']),
    $elegir(['cat' => 'perfumes']),
    $elegir(['depto' => 'hombre', 'cats' => ['playeras', 'sueteres', 'gorras', 'calzado']]),
]));
$usados = array_column($portada, 'id');
foreach ($todos as $p) {
    if (count($portada) >= 3) break;
    if (!empty($p['fotos']) && !in_array($p['id'], $usados, true)) { $portada[] = $p; $usados[] = $p['id']; }
}

/* Hasta arriba: la vitrina con los productos más caros (va pasando sola) y luego los avisos
   de promociones y temporadas que arma la dueña en el panel. */
$vitrina_html = avisos_datos()['vitrina'] ? vitrina_html() : '';
$avisos_html = avisos_carrusel();

/* Todas las secciones: primero las que tienen productos; las vacías salen con su portada y "Muy pronto". */
$conteo = conteo_secciones();
$tiles = [];
foreach ($conteo as $k => $n) $tiles[$k] = ['n' => $n, 'foto' => foto_seccion($k)];
uksort($tiles, fn($a, $b) => ((int) !$conteo[$a] <=> (int) !$conteo[$b]) ?: (array_search($a, array_keys(CATEGORIAS)) <=> array_search($b, array_keys(CATEGORIAS))));

cabecera([
    'activo' => 'inicio',
    'canonica' => '',
    // Para Google: el nombre del sitio (con las otras formas en que la gente lo escribe: junto, separado, con punto com…) y la tienda.
    // Mayúsculas y minúsculas no hace falta ponerlas: los buscadores las toman igual.
    'jsonld' => [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'WebSite',
                'name' => TIENDA_NOMBRE,
                'alternateName' => TIENDA_OTROS_NOMBRES,
                'url' => url_absoluta(''),
                'inLanguage' => 'es-MX',
            ],
            [
                '@type' => 'Store',
                'name' => TIENDA_NOMBRE,
                'alternateName' => TIENDA_OTROS_NOMBRES,
                'description' => TIENDA_LEMA,
                'url' => url_absoluta(''),
                'image' => url_absoluta('assets/img/compartir.jpg?v=' . v_archivo('assets/img/compartir.jpg')),
                'logo' => url_absoluta('assets/img/logo-oscuro-640.webp?v=' . v_archivo('assets/img/logo-oscuro-640.webp')),
                'email' => TIENDA_CORREO,
                'currenciesAccepted' => 'MXN',
                'areaServed' => 'MX',
            ],
        ],
    ],
]);
?>
  <main id="contenido">
    <?= $vitrina_html ?>
    <?= $avisos_html ?>
    <section class="hero<?= $avisos_html !== '' || $vitrina_html !== '' ? ' hero-con-avisos' : '' ?>">
      <div class="container hero-grid">
        <div class="hero-copy">
          <p class="eyebrow">Productos originales · Mujer y hombre</p>
          <h1 class="hero-title">Bolsas, perfumes y ropa <em>originales</em>.</h1>
          <p class="lead"><?= mp_mostrar()
            ? 'Bolsas, kits de perfume, cremas, ropa y calzado. Arma tu carrito y paga por transferencia o con tarjeta' . (mp_meses_anuncio() ? ' (' . mp_meses_nombre() . ')' : '') . '.'
            : 'Bolsas, kits de perfume, cremas, ropa y calzado. Arma tu carrito y paga por transferencia: te mandamos los datos por WhatsApp.' ?></p>
          <div class="hero-ctas">
            <a class="btn btn-primary" href="catalogo.php">Ver toda la tienda</a>
            <?php if ($ofertas): ?>
              <a class="btn btn-ghost" href="catalogo.php?oferta=1"><?= icono('tag') ?> Ofertas</a>
            <?php else: ?>
              <a class="btn btn-ghost" href="#como-comprar">Cómo comprar</a>
            <?php endif; ?>
          </div>
          <ul class="hero-notes">
            <li>Marcas originales</li>
            <li><?= mp_mostrar() ? 'Transferencia o tarjeta' : 'Pago por transferencia' ?></li>
            <li>Te ayudamos a elegir</li>
          </ul>
        </div>
        <?php if ($portada): ?>
        <div class="hero-collage hero-collage-<?= count($portada) ?>">
          <?php foreach ($portada as $i => $p): ?>
            <a class="media" href="<?= h(url_producto($p)) ?>">
              <?php if ($i === 0): ?>
                <img src="<?= h($p['fotos'][0]['lg']) ?>" width="1200" height="1500" alt="<?= h($p['nombre']) ?>" fetchpriority="high" decoding="async">
              <?php else: ?>
                <img src="<?= h($p['fotos'][0]['sm']) ?>" width="480" height="600" alt="<?= h($p['nombre']) ?>" decoding="async">
              <?php endif; ?>
              <span class="hero-collage-tag"><?= dinero($p['precio']) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </section>

    <section class="section" aria-labelledby="secciones-titulo">
      <div class="container">
        <div class="section-head">
          <div>
            <p class="eyebrow">Catálogo</p>
            <h2 id="secciones-titulo">Compra por <em>sección</em></h2>
          </div>
          <a class="link-arrow" href="catalogo.php">Ver toda la tienda →</a>
        </div>
        <div class="secciones-grid">
          <?php foreach ($tiles as $k => $t): ?>
            <a class="seccion-tile<?= $t['n'] ? '' : ' is-pronto' ?>" href="<?= h(url_catalogo(['cat' => $k])) ?>">
              <div class="media">
                <?php if ($t['foto']): ?><img src="<?= h($t['foto']) ?>" width="480" height="600" alt="" decoding="async"><?php endif; ?>
                <?php if (!$t['n']): ?><span class="seccion-pronto">Muy pronto</span><?php endif; ?>
              </div>
              <h3><?= h(nombre_cat($k)) ?></h3>
              <p><?= $t['n'] ? $t['n'] . ' ' . ($t['n'] === 1 ? 'producto' : 'productos') : 'Próximamente' ?></p>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <?php if ($destacados): ?>
    <section class="section section-tight" aria-labelledby="destacados-titulo">
      <div class="container">
        <div class="section-head">
          <div>
            <p class="eyebrow">Selección de la tienda</p>
            <h2 id="destacados-titulo">Destacados</h2>
          </div>
          <a class="link-arrow" href="catalogo.php">Ver todo →</a>
        </div>
        <?= rejilla($destacados) ?>
      </div>
    </section>
    <?php endif; ?>

    <?php if (count($ofertas) >= 2): ?>
    <section class="section section-tight" aria-labelledby="ofertas-titulo">
      <div class="container">
        <div class="section-head">
          <div>
            <p class="eyebrow">Precios especiales</p>
            <h2 id="ofertas-titulo">En <em>oferta</em></h2>
          </div>
          <a class="link-arrow" href="catalogo.php?oferta=1">Ver todas las ofertas →</a>
        </div>
        <?= rejilla(array_slice($ofertas, 0, 4)) ?>
      </div>
    </section>
    <?php endif; ?>

    <section class="section steps-band" id="como-comprar" aria-labelledby="como-titulo">
      <div class="container">
        <div class="section-head">
          <div>
            <p class="eyebrow">Fácil y directo</p>
            <h2 id="como-titulo">Cómo <em>comprar</em></h2>
          </div>
        </div>
        <ol class="steps">
          <li class="step">
            <span class="step-num">01</span>
            <div><h3>Elige tus productos</h3><p>Entra a cada producto, mira todas sus fotos, elige talla si aplica y agrégalo al carrito.</p></div>
          </li>
          <li class="step">
            <span class="step-num">02</span>
            <?php if (mp_mostrar()): ?>
            <div><h3>Elige cómo pagar</h3><p>En el carrito toca “Pagar con transferencia” y te llega tu número de pedido; por WhatsApp te mandamos los datos para transferir. O toca “Pagar con tarjeta” para pagar con crédito o débito en la página segura de Mercado Pago<?= mp_meses_anuncio() ? ' (' . h(mp_meses_nombre()) . ')' : '' ?>.</p></div>
            <?php else: ?>
            <div><h3>Pide y transfiere</h3><p>En el carrito toca “Pagar con transferencia”: te llega tu número de pedido con fotos y por WhatsApp te mandamos los datos para transferir.</p></div>
            <?php endif; ?>
          </li>
          <li class="step">
            <span class="step-num">03</span>
            <div><h3>Acordamos la entrega</h3><p>Por WhatsApp acordamos contigo la entrega de tu pedido.</p></div>
          </li>
        </ol>
      </div>
    </section>
  </main>
<?php pie();
