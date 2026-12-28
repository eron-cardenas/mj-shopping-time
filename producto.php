<?php
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/plantilla.php';

$p = buscar_producto(param('id'));
if (!$p) {
    http_response_code(404);
    cabecera(['titulo' => 'Producto no encontrado — ' . TIENDA_NOMBRE]);
    ?>
  <main id="contenido" class="container vacio vacio-pagina">
    <p class="eyebrow">Error 404</p>
    <h1>No encontramos este producto</h1>
    <p>Puede que ya no esté disponible o que el enlace esté incompleto. Mira lo que tenemos ahora:</p>
    <div class="vacio-chips">
      <?php foreach (conteo_secciones() as $k => $n): if (!$n) continue; ?>
        <a class="chip" href="<?= h(url_catalogo(['cat' => $k])) ?>"><?= h(nombre_cat($k)) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="hero-ctas"><a class="btn btn-primary" href="catalogo.php">Ver toda la tienda</a><a class="btn btn-ghost" href="index.php">Ir al inicio</a></div>
  </main>
<?php
    pie();
    exit;
}

$fotos = $p['fotos'] ?? [];
$tallas = $p['tallas'] ?? [];
$marca = trim((string) ($p['marca'] ?? ''));
$es_original = in_array('original', array_map('normaliza', $p['etiquetas'] ?? []), true) || $marca !== '';

/* También te puede gustar: misma sección, luego misma marca, luego lo demás. */
$relacionados = [];
foreach ([['cat' => $p['cat']], ['marca' => $marca], []] as $f) {
    if (isset($f['marca']) && $f['marca'] === '') continue;
    foreach (ordenar(filtrar($f), 'nuevo') as $x) {
        if (count($relacionados) >= 4) break 2;
        if ($x['id'] !== $p['id'] && !isset($relacionados[$x['id']])) $relacionados[$x['id']] = $x;
    }
}

$jsonld = [
    '@context' => 'https://schema.org',
    '@type' => 'Product',
    'name' => $p['nombre'],
    'sku' => $p['id'],
    'description' => (string) $p['descripcion'],
    'image' => array_map(fn($f) => url_absoluta($f['lg']), $fotos),
    'category' => nombre_cat($p['cat']),
    'offers' => [
        '@type' => 'Offer',
        'priceCurrency' => 'MXN',
        'price' => (string) $p['precio'],
        'url' => url_absoluta(url_producto($p)),
        'availability' => 'https://schema.org/InStock', // solo se ven los que tienen piezas
        'seller' => ['@type' => 'Organization', 'name' => TIENDA_NOMBRE],
    ],
];
if ($marca !== '') $jsonld['brand'] = ['@type' => 'Brand', 'name' => $marca];

cabecera([
    'titulo' => $p['nombre'] . ' — ' . TIENDA_NOMBRE,
    'descripcion' => dinero($p['precio']) . ' · ' . mb_substr((string) $p['descripcion'], 0, 140),
    'activo' => $p['cat'],
    'imagen' => $fotos[0]['lg'] ?? 'assets/img/compartir.jpg?v=' . v_archivo('assets/img/compartir.jpg'),
    'tipo' => 'product',
    'canonica' => url_producto($p),
    'jsonld' => $jsonld,
]);
?>
  <main id="contenido" class="container pdp">
    <nav class="migas" aria-label="Estás en">
      <a href="index.php">Inicio</a><span aria-hidden="true">›</span>
      <a href="catalogo.php">Tienda</a><span aria-hidden="true">›</span>
      <a href="<?= h(url_catalogo(['cat' => $p['cat']])) ?>"><?= h(nombre_cat($p['cat'])) ?></a><span aria-hidden="true">›</span>
      <span aria-current="page"><?= h($p['nombre']) ?></span>
    </nav>

    <div class="pdp-grid">
      <section class="pdp-gallery<?= count($fotos) < 2 ? ' pdp-gallery-una' : '' ?>" data-pdp aria-label="Fotos de <?= h($p['nombre']) ?>">
        <?php if (count($fotos) > 1): ?>
        <div class="pdp-thumbs" role="group" aria-label="Elegir foto">
          <?php foreach ($fotos as $i => $f): ?>
            <button type="button" data-thumb="<?= $i ?>" aria-label="Ver foto <?= $i + 1 ?> de <?= count($fotos) ?>"<?= $i === 0 ? ' aria-current="true"' : '' ?>>
              <img src="<?= h($f['sm']) ?>" width="480" height="600" alt="" decoding="async">
            </button>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="pdp-main" data-gallery>
          <?php if (descuento($p)): ?><?= oferta_notita_html('card-badge') ?><?php endif; ?>
          <div class="gal-track" data-track>
            <?php foreach ($fotos as $i => $f): ?>
              <figure class="pdp-slide">
                <img src="<?= h($f['lg']) ?>" width="1200" height="1500" alt="<?= h($p['nombre']) ?><?= $i ? ', foto ' . ($i + 1) : '' ?>"<?= $i === 0 ? ' fetchpriority="high"' : '' ?> decoding="async">
              </figure>
            <?php endforeach; ?>
            <?php if (!$fotos): ?><figure class="pdp-slide card-slide-empty"><span>Foto próximamente</span></figure><?php endif; ?>
          </div>
          <?php if (count($fotos) > 1): ?>
            <button class="gal-arrow gal-prev" type="button" data-prev aria-label="Foto anterior"><?= icono('left') ?></button>
            <button class="gal-arrow gal-next" type="button" data-next aria-label="Foto siguiente"><?= icono('right') ?></button>
            <div class="gal-dots" aria-hidden="true"><?= str_repeat('<span></span>', count($fotos)) ?></div>
          <?php endif; ?>
        </div>
      </section>

      <section class="pdp-info" data-product
        data-id="<?= h($p['id']) ?>" data-name="<?= h($p['nombre']) ?>" data-price="<?= (int) $p['precio'] ?>"
        data-img="<?= h($fotos[0]['sm'] ?? '') ?>" data-stock="<?= piezas($p) ?>" aria-label="Comprar">
        <h1 class="pdp-title"><?= h($p['nombre']) ?></h1>
        <?= bloque_precio($p, 'pdp-price') ?>
        <?php if (descuento($p)): ?><p class="pdp-save">Ahorras <?= dinero($p['precio_antes'] - $p['precio']) ?></p><?php endif; ?>
        <?php if (mp_meses_anuncio() && (float) $p['precio'] > 0):
            $m_pdp = mp_mensualidad((float) $p['precio']); ?>
        <div class="pdp-meses">
          <?= icono('card') ?>
          <p>
            <?php if (mp_alcanza((float) $p['precio'])): ?>
            <span class="pdp-meses-linea"><strong><?= $m_pdp['meses'] ?> meses sin intereses</strong> de <?= h($m_pdp['cuota']) ?></span>
            <span class="pdp-meses-nota">Con tarjeta de crédito, en la página segura de Mercado Pago.</span>
            <?php else: ?>
            <span class="pdp-meses-linea"><strong><?= $m_pdp['meses'] ?> meses sin intereses</strong> en compras desde <?= h(dinero(mp_minimo())) ?></span>
            <span class="pdp-meses-nota">Junta <?= h(dinero(mp_minimo())) ?> en tu carrito y paga a <?= $m_pdp['meses'] ?> meses sin intereses con tarjeta de crédito.</span>
            <?php endif; ?>
          </p>
        </div>
        <?php endif; ?>

        <?php if ($tallas):
          /* Si solo hay una talla ya va elegida: no se le pide a nadie que la toque. */
          $una_talla = count($tallas) === 1;
        ?>
        <fieldset class="tallas" data-sizes>
          <legend><?= h(etiqueta_talla($p)) ?>: <strong data-size-label><?= $una_talla ? h((string) $tallas[0]) . ' (la única disponible)' : 'elige una' ?></strong></legend>
          <div class="tallas-opciones">
            <?php foreach ($tallas as $t): ?>
              <label class="talla"><input type="radio" name="talla" value="<?= h($t) ?>"<?= $una_talla ? ' checked' : '' ?>><span><?= h($t) ?></span></label>
            <?php endforeach; ?>
          </div>
          <p class="tallas-aviso" data-size-warning hidden>Elige tu talla para continuar.</p>
        </fieldset>
        <?php endif; ?>

        <div class="pdp-qty">
          <label for="cantidad">Cantidad</label>
          <select id="cantidad" data-qty-select>
            <?php for ($i = 1; $i <= min(5, piezas($p)); $i++): ?><option value="<?= $i ?>"><?= $i ?></option><?php endfor; ?>
          </select>
        </div>

        <div class="pdp-actions">
          <button class="btn btn-primary btn-block" type="button" data-add><?= icono('bag') ?> Agregar al carrito</button>
          <button class="btn btn-ghost btn-block" type="button" data-buy-now><?= icono('wa', 'ico ico-fill') ?> <span>Pedir ahora por WhatsApp</span></button>
        </div>
        <noscript><p class="pdp-note">Para hacer tu pedido escríbenos por WhatsApp.</p></noscript>
        <button class="pdp-share" type="button" data-share="<?= h($p['nombre']) ?>"><?= icono('share') ?> Compartir este producto</button>

        <ul class="pdp-perks">
          <?php if ($es_original): ?><li><?= icono('check') ?> Producto original</li><?php endif; ?>
          <li><?= icono('check') ?> Resolvemos tus dudas por WhatsApp</li>
          <?php if ($tallas): ?><li><?= icono('check') ?> Te ayudamos a elegir tu talla</li><?php endif; ?>
          <?php if (mp_mostrar()): ?>
          <li><?= icono('check') ?> Paga de contado por transferencia (te mandamos los datos por WhatsApp) o a <?= h(mp_meses_nombre()) ?> con tarjeta de crédito</li>
          <li><?= icono('check') ?> La entrega se acuerda contigo por WhatsApp</li>
          <?php else: ?>
          <li><?= icono('check') ?> Pago y entrega se acuerdan contigo</li>
          <?php endif; ?>
        </ul>
      </section>
    </div>

    <div class="pdp-more">
      <section class="pdp-block">
        <h2>Descripción</h2>
        <p><?= nl2br(h(trim((string) $p['descripcion']) !== '' ? $p['descripcion'] : 'Pregúntanos por WhatsApp cualquier detalle de este producto.')) ?></p>
      </section>
    </div>

    <?php if ($relacionados): ?>
    <section class="section related" aria-labelledby="relacionados-titulo">
      <div class="section-head">
        <h2 id="relacionados-titulo">También te puede <em>gustar</em></h2>
        <a class="link-arrow" href="<?= h(url_catalogo(['cat' => $p['cat']])) ?>">Ver más en <?= h(nombre_cat($p['cat'])) ?> →</a>
      </div>
      <?= rejilla(array_values($relacionados)) ?>
    </section>
    <?php endif; ?>
  </main>
<?php pie();
