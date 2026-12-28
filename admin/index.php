<?php
declare(strict_types=1);
require __DIR__ . '/_base.php';
requiere_sesion();

$depto = param('depto');
if (!isset(DEPTOS[$depto])) $depto = '';
$estado = param('estado');
if (!in_array($estado, ['visibles', 'ocultos', 'agotados'], true)) $estado = '';
$q = mb_substr(param('q'), 0, 60);

$todos = ordenar(todos_los_productos(), 'nuevo');
$destacados = array_flip(array_column(productos_destacados(8), 'id')); // los mismos del inicio: se eligen solos
$conteo = ['' => count($todos), 'mujer' => 0, 'hombre' => 0];
$ocultos = 0;
$agotados = 0;
foreach ($todos as $p) {
    $conteo[$p['depto']] = ($conteo[$p['depto']] ?? 0) + 1;
    if (piezas($p) === 0) $agotados++;
    elseif (empty($p['visible'])) $ocultos++;
}

$qn = normaliza($q);
$lista = array_values(array_filter($todos, function ($p) use ($depto, $estado, $qn) {
    if ($depto !== '' && $p['depto'] !== $depto) return false;
    $en_tienda = !empty($p['visible']) && piezas($p) > 0;
    if ($estado === 'visibles' && !$en_tienda) return false;
    if ($estado === 'ocultos' && (!empty($p['visible']) || piezas($p) === 0)) return false;
    if ($estado === 'agotados' && piezas($p) > 0) return false;
    if ($qn !== '' && strpos(normaliza($p['nombre'] . ' ' . nombre_cat($p['cat']) . ' ' . ($p['marca'] ?? '') . ' ' . implode(' ', $p['etiquetas'] ?? [])), $qn) === false) return false;
    return true;
}));

function url_panel(array $p): string
{
    $p = array_filter($p, fn($v) => $v !== '');
    return 'index.php' . ($p ? '?' . http_build_query($p) : '');
}
$volver = url_panel(['depto' => $depto, 'estado' => $estado, 'q' => $q]);

panel_cabecera('Productos');
?>
    <div class="panel-head">
      <div>
        <h1>Productos</h1>
        <p class="panel-lead"><?= count($todos) ?> en total<?= $ocultos ? " · $ocultos oculto" . ($ocultos === 1 ? '' : 's') : '' ?><?= $agotados ? " · $agotados agotado" . ($agotados === 1 ? '' : 's') : '' ?></p>
      </div>
      <a class="btn btn-primary" href="editar.php">+ Agregar producto</a>
    </div>

    <div class="panel-filtros">
      <nav class="panel-tabs" aria-label="Departamento">
        <a href="<?= h(url_panel(['estado' => $estado, 'q' => $q])) ?>" <?= $depto === '' ? 'aria-current="page"' : '' ?>>Todos <span><?= $conteo[''] ?></span></a>
        <?php foreach (DEPTOS as $k => $d): ?>
          <a href="<?= h(url_panel(['depto' => $k, 'estado' => $estado, 'q' => $q])) ?>" <?= $depto === $k ? 'aria-current="page"' : '' ?>><?= h($d) ?> <span><?= $conteo[$k] ?? 0 ?></span></a>
        <?php endforeach; ?>
      </nav>
      <form class="panel-buscar" method="get" action="index.php">
        <?php if ($depto): ?><input type="hidden" name="depto" value="<?= h($depto) ?>"><?php endif; ?>
        <label class="sr-only" for="pq">Buscar producto</label>
        <input id="pq" type="search" name="q" value="<?= h($q) ?>" placeholder="Buscar por nombre…">
        <select name="estado" class="input" aria-label="Mostrar" data-autosubmit>
          <option value="">Todos</option>
          <option value="visibles" <?= $estado === 'visibles' ? 'selected' : '' ?>>Solo visibles</option>
          <option value="ocultos" <?= $estado === 'ocultos' ? 'selected' : '' ?>>Solo ocultos</option>
          <option value="agotados" <?= $estado === 'agotados' ? 'selected' : '' ?>>Agotados</option>
        </select>
        <button type="submit" class="btn btn-ghost btn-sm">Buscar</button>
      </form>
    </div>

    <?php if (!$lista): ?>
      <div class="panel-vacio">
        <p><?= $todos ? 'No hay productos con esos filtros.' : 'Todavía no hay productos.' ?></p>
        <?php if ($todos): ?><a class="link-btn" href="index.php">Ver todos</a><?php else: ?><a class="btn btn-primary" href="editar.php">Agregar el primero</a><?php endif; ?>
      </div>
    <?php else: ?>
      <ul class="plist">
        <?php foreach ($lista as $p):
            $foto = $p['fotos'][0]['sm'] ?? '';
            $visible = !empty($p['visible']);
            $quedan = piezas($p);
            $en_tienda = $visible && $quedan > 0; ?>
        <li class="plist-item<?= $en_tienda ? '' : ' is-oculto' ?>">
          <a class="plist-foto" href="editar.php?id=<?= h(rawurlencode($p['id'])) ?>" tabindex="-1" aria-hidden="true">
            <?php if ($foto): ?><img src="../<?= h($foto) ?>" alt="" width="480" height="600"><?php else: ?><span>Sin foto</span><?php endif; ?>
          </a>
          <div class="plist-info">
            <a class="plist-nombre" href="editar.php?id=<?= h(rawurlencode($p['id'])) ?>"><?= h($p['nombre']) ?></a>
            <span class="plist-meta"><?= h(nombre_cat($p['cat'])) ?> · <?= h(nombre_depto($p['depto'])) ?><?= !empty($p['marca']) ? ' · ' . h($p['marca']) : '' ?></span>
            <span class="plist-precio"><?= dinero($p['precio']) ?><?php if (descuento($p)): ?> <s><?= dinero($p['precio_antes']) ?></s><?php endif; ?></span>
            <span class="plist-tags">
              <span class="tag <?= $en_tienda ? 'tag-ok' : 'tag-off' ?>"><?= $quedan === 0 ? 'Agotado' : ($visible ? 'Visible' : 'Oculto') ?></span>
              <span class="tag tag-suave"><?= $quedan ?> pieza<?= $quedan === 1 ? '' : 's' ?></span>
              <?php if (isset($destacados[$p['id']])): ?><span class="tag">Destacado</span><?php endif; ?>
              <span class="tag tag-suave"><?= count($p['fotos'] ?? []) ?> foto<?= count($p['fotos'] ?? []) === 1 ? '' : 's' ?></span>
            </span>
          </div>
          <div class="plist-acciones">
            <a class="btn btn-ghost btn-sm" href="editar.php?id=<?= h(rawurlencode($p['id'])) ?>">Editar</a>
            <form method="post" action="accion.php">
              <?= campo_token() ?>
              <input type="hidden" name="id" value="<?= h($p['id']) ?>">
              <input type="hidden" name="volver" value="<?= h($volver) ?>">
              <?php if ($quedan > 0): ?><button type="submit" name="accion" value="vendida" class="btn btn-ghost btn-sm" title="Resta una pieza; si era la última, el producto se quita de la tienda">Vendí una</button><?php endif; ?>
              <button type="submit" name="accion" value="<?= $visible ? 'ocultar' : 'mostrar' ?>" class="btn btn-ghost btn-sm"><?= $visible ? 'Ocultar' : 'Mostrar' ?></button>
            </form>
            <?php if ($en_tienda): ?><a class="link-btn" href="../<?= h(url_producto($p)) ?>" target="_blank" rel="noopener">Ver en tienda ↗</a><?php endif; ?>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
<?php panel_pie();
