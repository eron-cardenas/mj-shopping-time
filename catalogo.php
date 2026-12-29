<?php
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/plantilla.php';
require __DIR__ . '/inc/busqueda-ia.php';

/* ---------- Lo que pide la persona (filtros de la dirección + lo que entendimos del buscador) ---------- */
$q = trim(mb_substr(param('q'), 0, 80));
$entendido = $q !== '' ? interpretar_busqueda($q) : null;

$depto = in_array(param('depto'), ['mujer', 'hombre'], true) ? param('depto') : ($entendido['depto'] ?? '');
$cats = array_values(array_intersect(explode(',', param('cat')), array_keys(CATEGORIAS)));
if (!$cats && $entendido) $cats = $entendido['cats'];
$marca = '';
$pedida = param('marca') !== '' ? param('marca') : ($entendido['marca'] ?? '');
foreach (array_keys(marcas()) as $m) if ($pedida !== '' && normaliza($m) === normaliza($pedida)) $marca = $m;
$etiqueta = mb_substr(param('etiqueta'), 0, 40);
$oferta = param('oferta') !== '' || !empty($entendido['oferta']);
$max = max(0, min(100000, (int) param('max'))) ?: (int) ($entendido['max'] ?? 0);
$min = max(0, min(100000, (int) param('min'))) ?: (int) ($entendido['min'] ?? 0);
$palabras = $entendido['palabras'] ?? [];

/* Con la clave de Google, la IA lee la búsqueda completa y elige los productos.
   Entonces solo cuentan los filtros que la persona eligió a mano (los de la izquierda). */
$ia = $q !== '' ? busqueda_ia($q) : null;
if ($ia !== null) {
    $depto = in_array(param('depto'), ['mujer', 'hombre'], true) ? param('depto') : '';
    $cats = array_values(array_intersect(explode(',', param('cat')), array_keys(CATEGORIAS)));
    $marca = '';
    foreach (array_keys(marcas()) as $m) if (param('marca') !== '' && normaliza($m) === normaliza(param('marca'))) $marca = $m;
    $oferta = param('oferta') !== '';
    $max = max(0, min(100000, (int) param('max')));
    $min = max(0, min(100000, (int) param('min')));
    $palabras = [];
}

$orden = param('orden');
if (!in_array($orden, ['nuevo', 'precio-asc', 'precio-desc', 'relevancia'], true)) {
    $orden = $ia !== null ? 'relevancia' : (!empty($entendido['barato']) ? 'precio-asc' : ($palabras ? 'relevancia' : 'nuevo'));
}

/** Estado actual como filtros para filtrar(). */
$estado = ['depto' => $depto, 'cats' => $cats, 'marca' => $marca, 'etiqueta' => $etiqueta, 'oferta' => $oferta,
    'max' => $max, 'min' => $min, 'palabras' => $palabras];
if ($ia !== null) $estado += ['ids' => $ia['ids'], 'q' => $q];

/** Dirección del catálogo con el estado actual, cambiando algunas cosas. */
$url = function (array $cambios = []) use ($estado, $orden): string {
    $e = array_merge($estado, $cambios);
    return url_catalogo([
        'q' => array_key_exists('q', $e) ? $e['q'] : implode(' ', $e['palabras']),
        'depto' => $e['depto'],
        'cat' => implode(',', $e['cats']),
        'marca' => $e['marca'],
        'etiqueta' => $e['etiqueta'],
        'oferta' => $e['oferta'] ? 1 : '',
        'min' => $e['min'],
        'max' => $e['max'],
        'orden' => array_key_exists('orden', $cambios) ? $cambios['orden'] : ($orden === 'relevancia' && !$e['palabras'] && empty($e['q']) ? '' : $orden),
    ]);
};
/** Cuántos productos habría con el estado actual cambiando algo. */
$contar = fn(array $cambios) => count(filtrar(array_merge($estado, $cambios)));

$parcial = false;
$lista = ordenar(filtrar($estado, $parcial), $orden);
$total = count($lista);
$paginas = max(1, (int) ceil($total / MIMI_POR_PAGINA));
$pagina = min($paginas, max(1, (int) param('pagina')));
$inicio = ($pagina - 1) * MIMI_POR_PAGINA;
$visibles = array_slice($lista, $inicio, MIMI_POR_PAGINA);

/* ---------- Títulos ---------- */
$nombres_cats = implode(' y ', array_map('nombre_cat', $cats));
if ($q !== '') {
    $titulo = 'Resultados para “' . $q . '”';
} else {
    $partes = [];
    if ($cats) $partes[] = $nombres_cats;
    if ($marca) $partes[] = $marca;
    if ($etiqueta) $partes[] = mb_strtoupper(mb_substr($etiqueta, 0, 1)) . mb_substr($etiqueta, 1);
    if ($oferta) $partes[] = $partes ? 'en oferta' : 'Ofertas';
    if ($depto) $partes[] = $partes ? 'para ' . nombre_depto($depto) : nombre_depto($depto);
    $titulo = $partes ? implode(' ', $partes) : 'Toda la tienda';
}
if ($q === '' && !$cats && !$marca && !$etiqueta && !$min && !$max) {
    $activo = $oferta && !$depto ? 'ofertas' : ($depto ?: ($oferta ? '' : 'todo'));
} else {
    $activo = (count($cats) === 1 && $q === '' && !$depto && !$marca) ? $cats[0] : '';
}

/* Lo que entendimos, como etiquetas que se pueden quitar. */
$chips = [];
if ($depto) $chips[] = [nombre_depto($depto), $url(['depto' => ''])];
foreach ($cats as $c) $chips[] = [nombre_cat($c), $url(['cats' => array_values(array_diff($cats, [$c]))])];
if ($marca) $chips[] = [$marca, $url(['marca' => ''])];
if ($etiqueta) $chips[] = ['#' . $etiqueta, $url(['etiqueta' => ''])];
if ($oferta) $chips[] = ['En oferta', $url(['oferta' => false])];
if ($min) $chips[] = ['Desde ' . dinero($min), $url(['min' => 0])];
if ($max) $chips[] = ['Hasta ' . dinero($max), $url(['max' => 0])];
foreach ($palabras as $w) $chips[] = ['“' . $w . '”', $url(['palabras' => array_values(array_diff($palabras, [$w]))])];
if ($ia !== null) array_unshift($chips, ['“' . $q . '”', $url(['q' => '', 'ids' => null])]);

$conteo = conteo_secciones();
$seccion_vacia = count($cats) === 1 && !$conteo[$cats[0]];
$rangos = [['Hasta $500', 0, 500], ['$500 a $1,000', 500, 1000], ['Más de $1,000', 1000, 0]];

$desc = $q !== ''
    ? 'Resultados de búsqueda en ' . TIENDA_NOMBRE . '.'
    : $titulo . ' en ' . TIENDA_NOMBRE . ': productos originales. Arma tu carrito y haz tu pedido; te atendemos por WhatsApp.';
cabecera([
    'titulo' => $titulo . ' — ' . TIENDA_NOMBRE,
    'descripcion' => $desc,
    'activo' => $activo,
    'q' => $q,
]);
?>
  <main id="contenido" class="container catalogo">
    <nav class="migas" aria-label="Estás en">
      <a href="index.php">Inicio</a><span aria-hidden="true">›</span>
      <?php if ($q !== '' || $depto || $cats || $marca || $etiqueta || $oferta || $min || $max): ?>
        <a href="catalogo.php">Tienda</a><span aria-hidden="true">›</span>
        <span aria-current="page"><?= h($q !== '' ? 'Búsqueda' : $titulo) ?></span>
      <?php else: ?>
        <span aria-current="page">Tienda</span>
      <?php endif; ?>
    </nav>

    <header class="cat-head">
      <h1><?= h($titulo) ?></h1>
      <p class="cat-total"><?= $total ?> <?= $total === 1 ? 'producto' : 'productos' ?></p>
    </header>

    <?php if ($chips): ?>
      <div class="entendi">
        <span><?= $q !== '' ? 'Entendimos:' : 'Filtros:' ?></span>
        <?php foreach ($chips as [$txt, $href]): ?>
          <a class="chip chip-on" href="<?= h($href) ?>" aria-label="Quitar filtro <?= h($txt) ?>"><?= h($txt) ?> <?= icono('close') ?></a>
        <?php endforeach; ?>
        <?php if (count($chips) > 1): ?><a class="link-btn" href="catalogo.php">Quitar todo</a><?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if ($parcial): ?>
      <p class="aviso-busqueda">No encontramos productos con todas esas palabras; te mostramos los más parecidos.</p>
    <?php endif; ?>
    <?php if ($ia !== null && $ia['nota'] !== ''): ?>
      <p class="aviso-busqueda aviso-ia"><?= icono('chat') ?> Buscamos con IA: <?= h($ia['nota']) ?></p>
    <?php endif; ?>

    <?php $n_activos = ($depto ? 1 : 0) + count($cats) + ($marca ? 1 : 0) + ($oferta ? 1 : 0) + (($min || $max) ? 1 : 0); ?>
    <div class="cat-layout">
      <div class="filtrar">
        <button class="filtrar-btn" type="button" data-filtros-btn aria-expanded="false" aria-controls="filtros">
          Filtrar<?= $n_activos ? ' <b>' . $n_activos . '</b>' : '' ?> <?= icono('down') ?>
        </button>
      </div>
      <aside class="filtros" id="filtros" aria-label="Filtros">
        <div class="filtro">
          <h2>Para</h2>
          <ul>
            <li><a href="<?= h($url(['depto' => ''])) ?>"<?= $depto === '' ? ' aria-current="true"' : '' ?>>Todos <span><?= $contar(['depto' => '']) ?></span></a></li>
            <?php foreach (['mujer', 'hombre'] as $d): ?>
              <li><a href="<?= h($url(['depto' => $d])) ?>"<?= $d === $depto ? ' aria-current="true"' : '' ?>><?= h(nombre_depto($d)) ?> <span><?= $contar(['depto' => $d]) ?></span></a></li>
            <?php endforeach; ?>
          </ul>
        </div>
        <div class="filtro">
          <h2>Sección</h2>
          <ul>
            <li><a href="<?= h($url(['cats' => []])) ?>"<?= !$cats ? ' aria-current="true"' : '' ?>>Todas <span><?= $contar(['cats' => []]) ?></span></a></li>
            <?php foreach (CATEGORIAS as $k => $nombre):
                $actual = $cats === [$k];
                if (!$conteo[$k] && !$actual) continue; // las secciones vacías solo se ven en el menú
                $n = $contar(['cats' => [$k]]); ?>
              <li><a href="<?= h($url(['cats' => [$k]])) ?>"<?= $actual ? ' aria-current="true"' : '' ?><?= !$conteo[$k] ? ' class="is-pronto"' : '' ?>><?= h($nombre) ?> <span><?= $conteo[$k] ? $n : 'Pronto' ?></span></a></li>
            <?php endforeach; ?>
          </ul>
        </div>
        <?php $mis_marcas = array_filter(array_map(fn($m) => $contar(['marca' => $m]), array_combine(array_keys(marcas()), array_keys(marcas())))); ?>
        <?php if ($mis_marcas || $marca): ?>
        <div class="filtro">
          <h2>Marca</h2>
          <ul>
            <li><a href="<?= h($url(['marca' => ''])) ?>"<?= $marca === '' ? ' aria-current="true"' : '' ?>>Todas <span><?= $contar(['marca' => '']) ?></span></a></li>
            <?php foreach ($mis_marcas as $m => $n): ?>
              <li><a href="<?= h($url(['marca' => $m])) ?>"<?= $m === $marca ? ' aria-current="true"' : '' ?>><?= h($m) ?> <span><?= $n ?></span></a></li>
            <?php endforeach; ?>
          </ul>
        </div>
        <?php endif; ?>
        <div class="filtro">
          <h2>Precio</h2>
          <ul>
            <li><a href="<?= h($url(['min' => 0, 'max' => 0])) ?>"<?= !$min && !$max ? ' aria-current="true"' : '' ?>>Cualquier precio</a></li>
            <?php foreach ($rangos as [$txt, $rmin, $rmax]): ?>
              <li><a href="<?= h($url(['min' => $rmin, 'max' => $rmax])) ?>"<?= $min === $rmin && $max === $rmax ? ' aria-current="true"' : '' ?>><?= h($txt) ?> <span><?= $contar(['min' => $rmin, 'max' => $rmax]) ?></span></a></li>
            <?php endforeach; ?>
          </ul>
        </div>
        <?php $n_ofertas = $contar(['oferta' => true]); if ($n_ofertas || $oferta): ?>
        <div class="filtro">
          <h2>Ofertas</h2>
          <ul>
            <li><a href="<?= h($url(['oferta' => !$oferta])) ?>"<?= $oferta ? ' aria-current="true"' : '' ?>>Solo ofertas <span><?= $n_ofertas ?></span></a></li>
          </ul>
        </div>
        <?php endif; ?>
      </aside>

      <section class="resultados" aria-label="Productos">
        <?php if ($total): ?>
        <div class="cat-toolbar">
          <p>Mostrando <?= ($inicio + 1) . '–' . ($inicio + count($visibles)) . ' de ' . $total ?></p>
          <?php if ($total > 1): ?>
          <form method="get" action="catalogo.php" class="orden">
            <?php
            parse_str((string) parse_url($url(['orden' => '']), PHP_URL_QUERY), $ocultos);
            foreach ($ocultos as $k => $v): ?>
              <input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>">
            <?php endforeach; ?>
            <label for="orden">Ordenar por</label>
            <select id="orden" name="orden" data-autosubmit>
              <?php if ($palabras): ?><option value="relevancia"<?= $orden === 'relevancia' ? ' selected' : '' ?>>Más parecidos</option><?php endif; ?>
              <option value="nuevo"<?= $orden === 'nuevo' ? ' selected' : '' ?>>Más nuevos</option>
              <option value="precio-asc"<?= $orden === 'precio-asc' ? ' selected' : '' ?>>Menor precio</option>
              <option value="precio-desc"<?= $orden === 'precio-desc' ? ' selected' : '' ?>>Mayor precio</option>
            </select>
            <noscript><button class="btn btn-ghost btn-sm" type="submit">Aplicar</button></noscript>
          </form>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($visibles): ?>
          <?= rejilla($visibles, 2) ?>
        <?php else: ?>
          <div class="vacio">
            <?php if ($seccion_vacia): ?>
              <h2>Muy pronto: <?= h(nombre_cat($cats[0])) ?></h2>
              <p>Estamos preparando esta sección. Si buscas algo en especial, pregúntanos por WhatsApp y te decimos qué podemos conseguir.</p>
            <?php else: ?>
              <h2>No encontramos productos<?= $q !== '' ? ' para “' . h($q) . '”' : ' con esos filtros' ?></h2>
              <p>Prueba con otras palabras o mira lo que ya tenemos:</p>
            <?php endif; ?>
            <div class="vacio-chips">
              <?php foreach ($conteo as $k => $n): if (!$n) continue; ?>
                <a class="chip" href="<?= h(url_catalogo(['cat' => $k])) ?>"><?= h(nombre_cat($k)) ?></a>
              <?php endforeach; ?>
            </div>
            <div class="hero-ctas">
              <a class="btn btn-primary" href="catalogo.php">Ver toda la tienda</a>
              <a class="btn btn-ghost" href="https://wa.me/" data-wa="Hola, ¿tienen <?= h($q !== '' ? $q : ($cats ? mb_strtolower($nombres_cats) : 'algo que busco')) ?>?"><?= icono('wa', 'ico ico-fill') ?> Preguntar por WhatsApp</a>
            </div>
          </div>
        <?php endif; ?>

        <?php if ($paginas > 1): ?>
        <nav class="pager" aria-label="Páginas">
          <?php
          $pag = function (int $n) use ($url): string {
              $u = $url();
              return $n > 1 ? $u . (strpos($u, '?') === false ? '?' : '&') . 'pagina=' . $n : $u;
          };
          ?>
          <?php if ($pagina > 1): ?>
            <a class="pager-step" href="<?= h($pag($pagina - 1)) ?>">‹ Anterior</a>
          <?php else: ?>
            <span class="pager-step is-disabled" aria-hidden="true">‹ Anterior</span>
          <?php endif; ?>
          <?php for ($i = 1; $i <= $paginas; $i++): ?>
            <a href="<?= h($pag($i)) ?>" aria-label="Página <?= $i ?>"<?= $i === $pagina ? ' aria-current="page"' : '' ?>><?= $i ?></a>
          <?php endfor; ?>
          <?php if ($pagina < $paginas): ?>
            <a class="pager-step" href="<?= h($pag($pagina + 1)) ?>">Siguiente ›</a>
          <?php else: ?>
            <span class="pager-step is-disabled" aria-hidden="true">Siguiente ›</span>
          <?php endif; ?>
        </nav>
        <?php endif; ?>
      </section>
    </div>
  </main>
<?php pie();
