<?php
declare(strict_types=1);
require __DIR__ . '/_base.php';
require dirname(__DIR__) . '/inc/imagenes.php';
requiere_sesion();

$id = param('id');
$original = $id !== '' ? buscar_producto($id, true) : null;
if ($id !== '' && !$original) {
    aviso('Ese producto ya no existe.', 'error');
    ir('index.php');
}
$nuevo = $original === null;

$vacio = [
    'id' => '', 'nombre' => '', 'depto' => 'mujer', 'cat' => 'bolsas', 'marca' => '', 'precio' => '', 'precio_antes' => null,
    'descripcion' => '', 'detalles' => [], 'tallas' => [], 'etiquetas' => [], 'fotos' => [],
    'piezas' => 1, 'destacado' => false, 'visible' => true, 'creado' => '',
];
$p = $original ?? $vacio;
$errores = [];

/** Convierte "1,299.50" o "$1299" en número entero de pesos. */
function a_pesos(string $s): int
{
    $s = preg_replace('/[^\d.]/', '', str_replace(',', '', $s)) ?? '';
    return $s === '' ? 0 : (int) round((float) $s);
}

if (envio_demasiado_grande()) {
    $errores[] = 'Las fotos pesan demasiado juntas. Sube menos fotos a la vez (por ejemplo 3) y guarda; después agregas las demás.';
} elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verificar_envio()) {
        $errores[] = 'La página se quedó abierta mucho tiempo. Vuelve a intentarlo.';
    } else {
        // 1. Datos del formulario
        $p['nombre'] = post_str('nombre', 80);
        $d = post_str('depto', 10);
        if (isset(DEPTOS[$d])) $p['depto'] = $d; else $errores[] = 'Elige para quién es.';
        $c = post_str('cat', 20);
        if (isset(CATEGORIAS[$c])) $p['cat'] = $c; else $errores[] = 'Elige la sección.';
        // Marca: una de la lista, "Otra" escrita a mano o ninguna.
        $sel = post_str('marca_sel', 60);
        $otra = trim(preg_replace('/\s+/u', ' ', post_str('marca_otra', 40)) ?? '');
        $p['marca'] = '';
        foreach (marcas_para_elegir() as $m) {
            if ($sel === $m || ($sel === '__otra' && normaliza($otra) === normaliza($m))) { $p['marca'] = $m; break; }
        }
        if ($p['marca'] === '' && $sel === '__otra') $p['marca'] = $otra;
        $etiquetas = [];
        foreach (preg_split('/[,;\n]+/u', post_str('etiquetas', 400)) ?: [] as $e) {
            $e = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $e) ?? ''));
            $e = mb_substr(ltrim($e, '#'), 0, 30);
            if ($e !== '' && !in_array($e, $etiquetas, true)) $etiquetas[] = $e;
        }
        $p['etiquetas'] = array_slice($etiquetas, 0, 12);
        $p['precio'] = a_pesos(post_str('precio', 20));
        $antes = a_pesos(post_str('precio_antes', 20));
        $p['precio_antes'] = $antes > $p['precio'] ? $antes : null;
        $p['descripcion'] = post_str('descripcion', 1500);
        // "Características" ya no se muestra en la tienda: se conservan las que ya tenía (ayudan al buscador).
        if (isset($_POST['detalles'])) {
            $p['detalles'] = array_slice(array_values(array_filter(array_map(
                fn($l) => mb_substr(trim($l), 0, 120),
                preg_split('/\R/', post_str('detalles', 2000)) ?: []
            ), fn($l) => $l !== '')), 0, 12);
        }

        $tallas = array_values(array_intersect(MIMI_TALLAS, array_filter((array) ($_POST['tallas'] ?? []), 'is_string')));
        foreach (preg_split('/[,;\s]+/', post_str('otras_tallas', 80)) ?: [] as $t) {
            $t = mb_strtoupper(mb_substr(trim($t), 0, 8));
            if ($t !== '' && preg_match('/^[\p{L}\d.\/-]+$/u', $t) && !in_array($t, $tallas, true)) $tallas[] = $t;
        }
        $p['tallas'] = array_slice($tallas, 0, 12);
        $p['destacado'] = !empty($_POST['destacado']);
        $p['visible'] = !empty($_POST['visible']);
        $p['piezas'] = max(0, min(999, (int) post_str('piezas', 4)));

        if ($p['nombre'] === '') $errores[] = 'Escribe el nombre del producto.';
        if ($p['precio'] < 1) $errores[] = 'Escribe el precio (solo el número, por ejemplo 599).';

        // 2. Fotos que ya tenía: quitar las marcadas y poner la principal primero
        $quitar = array_map('intval', array_filter((array) ($_POST['quitar'] ?? []), 'is_string'));
        $principal = (int) post_str('principal', 3);
        $fotos = [];
        $quitadas = [];
        foreach ($original['fotos'] ?? [] as $i => $f) {
            if (in_array($i, $quitar, true)) { $quitadas[] = $f; continue; }
            if ($i === $principal) array_unshift($fotos, $f); else $fotos[] = $f;
        }

        // 3. Fotos nuevas (solo si lo demás está bien, para no dejar archivos sueltos)
        $subidas = [];
        $avisos_fotos = [];
        if (!$errores && isset($_FILES['fotos']['tmp_name']) && is_array($_FILES['fotos']['tmp_name'])) {
            $base_id = $nuevo ? slug($p['nombre']) : $p['id'];
            foreach ($_FILES['fotos']['tmp_name'] as $i => $tmp) {
                $err = (int) ($_FILES['fotos']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
                $nombre_archivo = (string) ($_FILES['fotos']['name'][$i] ?? 'foto');
                if ($err === UPLOAD_ERR_NO_FILE) continue;
                if (count($fotos) + count($subidas) >= MIMI_MAX_FOTOS) {
                    $avisos_fotos[] = 'Cada producto puede tener hasta ' . MIMI_MAX_FOTOS . ' fotos; algunas no se agregaron.';
                    break;
                }
                if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                    $avisos_fotos[] = "“{$nombre_archivo}” pesa demasiado.";
                    continue;
                }
                if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
                    $avisos_fotos[] = "“{$nombre_archivo}” no se pudo subir.";
                    continue;
                }
                $base = $base_id . '-' . bin2hex(random_bytes(4));
                $foto = mimi_procesar_foto($tmp, MIMI_RAIZ, $base);
                if ($foto) $subidas[] = $foto;
                else $avisos_fotos[] = "“{$nombre_archivo}” no es una foto que se pueda usar (prueba con JPG o PNG).";
            }
        }

        if (!$errores) {
            $p['fotos'] = array_merge($fotos, $subidas);
            $lista = todos_los_productos();
            if ($nuevo) {
                $ids = array_column($lista, 'id');
                $base_id = slug($p['nombre']);
                $p['id'] = $base_id;
                for ($n = 2; in_array($p['id'], $ids, true); $n++) $p['id'] = "$base_id-$n";
                $p['creado'] = date('c');
            }
            // Si no movió las piezas, se respeta lo que haya ahora (pudo venderse una mientras editaba).
            if (!$nuevo && (int) post_str('piezas_antes', 4) === $p['piezas']) {
                foreach ($lista as $x) if ($x['id'] === $p['id']) $p['piezas'] = piezas($x);
            }
            // Mismo orden de datos para todos los productos
            $p = array_merge($vacio, array_intersect_key($p, $vacio));
            if ($nuevo) $lista[] = $p;
            else foreach ($lista as $i => $x) if ($x['id'] === $p['id']) $lista[$i] = $p;
            if (guardar_productos($lista)) {
                $en_uso = [];
                foreach ($lista as $x) foreach ($x['fotos'] ?? [] as $f) $en_uso[$f['sm'] ?? ''] = true;
                foreach ($quitadas as $f) if (empty($en_uso[$f['sm'] ?? ''])) mimi_borrar_foto(MIMI_RAIZ, $f);

                $msg = $nuevo ? "Se agregó “{$p['nombre']}”." : 'Cambios guardados.';
                if ($p['visible'] && !$p['fotos']) $msg .= ' Ojo: todavía no tiene fotos.';
                if (!$p['visible']) $msg .= ' Está oculto: no se ve en la tienda.';
                elseif ($p['piezas'] === 0) $msg .= ' Está agotado (0 piezas): no se ve en la tienda.';
                if ($avisos_fotos) $msg .= ' ' . implode(' ', array_unique($avisos_fotos));
                aviso($msg, $avisos_fotos ? 'error' : 'ok');
                ir('editar.php?id=' . rawurlencode($p['id']));
            }
            $errores[] = 'No se pudo guardar. Intenta de nuevo.';
            foreach ($subidas as $f) mimi_borrar_foto(MIMI_RAIZ, $f);
            $p['fotos'] = $original['fotos'] ?? [];
        }
    }
}

$titulo = $nuevo ? 'Agregar producto' : 'Editar producto';
$otras = implode(', ', array_diff($p['tallas'], MIMI_TALLAS));
panel_cabecera($titulo);
?>
    <div class="panel-head">
      <div>
        <p class="panel-migas"><a href="index.php">Productos</a> / <?= $nuevo ? 'Nuevo' : h($p['nombre']) ?></p>
        <h1><?= h($titulo) ?></h1>
      </div>
      <?php if (!$nuevo && !empty($p['visible'])): ?>
        <a class="btn btn-ghost" href="../<?= h(url_producto($p)) ?>" target="_blank" rel="noopener">Ver en la tienda ↗</a>
      <?php endif; ?>
    </div>

    <?php if ($errores): ?>
      <div class="panel-aviso panel-aviso-error" role="alert">
        <?php foreach ($errores as $e): ?><p><?= h($e) ?></p><?php endforeach; ?>
        <?php if (!empty($_FILES['fotos']['name'][0])): ?><p>Si habías elegido fotos nuevas, vuelve a elegirlas.</p><?php endif; ?>
      </div>
    <?php endif; ?>

    <form class="panel-form pform" method="post" enctype="multipart/form-data" action="editar.php<?= $nuevo ? '' : '?id=' . h(rawurlencode($p['id'])) ?>" data-enviando>
      <?= campo_token() ?>

      <section class="pcaja">
        <h2>Fotos</h2>
        <?php if ($p['fotos']): ?>
          <p class="pf-ayuda">La foto marcada como <strong>principal</strong> es la que se ve primero en el catálogo.</p>
          <ul class="pfotos">
            <?php foreach ($p['fotos'] as $i => $f): ?>
            <li class="pfoto">
              <img src="../<?= h($f['sm']) ?>" alt="Foto <?= $i + 1 ?>" width="480" height="600">
              <label class="pfoto-op"><input type="radio" name="principal" value="<?= $i ?>" <?= $i === 0 ? 'checked' : '' ?>> Principal</label>
              <label class="pfoto-op pfoto-quitar"><input type="checkbox" name="quitar[]" value="<?= $i ?>"> Quitar</label>
            </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <label class="psubir">
          <input type="file" name="fotos[]" accept="image/jpeg,image/png,image/webp,image/*" multiple data-fotos>
          <span class="psubir-txt"><strong><?= $p['fotos'] ? '+ Agregar más fotos' : '+ Elegir fotos' ?></strong><br>Desde tu galería o tu cámara. Hasta <?= MIMI_MAX_FOTOS ?> por producto.</span>
        </label>
        <ul class="pfotos pfotos-nuevas" data-previas hidden></ul>
        <p class="pf-ayuda">Se recortan solas en vertical, con el mismo tamaño que las demás de la tienda. Funcionan mejor con fondo liso y buena luz.</p>
      </section>

      <section class="pcaja">
        <h2>Datos</h2>
        <label class="pf">
          <span class="pf-label">Nombre</span>
          <input type="text" name="nombre" value="<?= h($p['nombre']) ?>" required maxlength="80" placeholder="Ej.: Bolsa Tommy Hilfiger negra">
        </label>
        <div class="pf-fila">
          <label class="pf">
            <span class="pf-label">Sección</span>
            <select name="cat" class="input" required>
              <?php foreach (CATEGORIAS as $ck => $cn): ?>
                <option value="<?= h($ck) ?>" <?= $p['cat'] === $ck ? 'selected' : '' ?>><?= h($cn) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="pf">
            <span class="pf-label">Para</span>
            <select name="depto" class="input" required>
              <?php foreach (['mujer' => 'Mujer', 'hombre' => 'Hombre', 'unisex' => 'Unisex (para todos)'] as $dk => $dn): ?>
                <option value="<?= h($dk) ?>" <?= $p['depto'] === $dk ? 'selected' : '' ?>><?= h($dn) ?></option>
              <?php endforeach; ?>
            </select>
            <span class="pf-ayuda">“Unisex” aparece tanto en Mujer como en Hombre.</span>
          </label>
        </div>
        <?php $marcas_lista = marcas_para_elegir(); $marca_actual = (string) ($p['marca'] ?? ''); $es_otra = $marca_actual !== '' && !in_array($marca_actual, $marcas_lista, true); ?>
        <div class="pf-fila">
          <label class="pf">
            <span class="pf-label">Marca</span>
            <select name="marca_sel" class="input" data-marca>
              <option value="">Sin marca</option>
              <?php foreach ($marcas_lista as $m): ?>
                <option value="<?= h($m) ?>" <?= $marca_actual === $m ? 'selected' : '' ?>><?= h($m) ?></option>
              <?php endforeach; ?>
              <option value="__otra" <?= $es_otra ? 'selected' : '' ?>>Otra…</option>
            </select>
          </label>
          <label class="pf" data-marca-otra <?= $es_otra ? '' : 'hidden' ?>>
            <span class="pf-label">¿Cuál marca?</span>
            <input type="text" name="marca_otra" value="<?= $es_otra ? h($marca_actual) : '' ?>" maxlength="40" autocomplete="off" placeholder="Ej.: Furla">
            <span class="pf-ayuda">La próxima vez ya aparecerá en la lista.</span>
          </label>
        </div>
        <div class="pf-fila">
          <label class="pf">
            <span class="pf-label">Precio</span>
            <span class="pf-pesos"><input type="text" inputmode="numeric" name="precio" value="<?= h($p['precio']) ?>" required placeholder="599" pattern="[\d$,. ]+"></span>
          </label>
          <label class="pf">
            <span class="pf-label">Precio antes <em>(opcional)</em></span>
            <span class="pf-pesos"><input type="text" inputmode="numeric" name="precio_antes" value="<?= h($p['precio_antes'] ?? '') ?>" placeholder="799" pattern="[\d$,. ]*"></span>
            <span class="pf-ayuda">Si lo llenas, se muestra tachado y la pieza lleva la notita de “Oferta” de la temporada.</span>
          </label>
        </div>
        <label class="pf">
          <span class="pf-label">Descripción</span>
          <textarea name="descripcion" rows="4" maxlength="1500" placeholder="Cómo es, medidas, material, para qué ocasión, qué incluye…"><?= h($p['descripcion']) ?></textarea>
        </label>
        <label class="pf">
          <span class="pf-label">Etiquetas <em>(separadas por comas)</em></span>
          <input type="text" name="etiquetas" value="<?= h(implode(', ', $p['etiquetas'] ?? [])) ?>" maxlength="400" autocomplete="off" placeholder="Ej.: original, negra, de hombro, para regalo">
          <span class="pf-ayuda">Palabras con las que la gente lo buscaría: color, estilo, ocasión. Ayudan al buscador y a SiriTime. No se muestran en la tienda.</span>
        </label>
      </section>

      <section class="pcaja">
        <h2>Tallas</h2>
        <div class="ptallas">
          <?php foreach (MIMI_TALLAS as $t): ?>
            <label class="ptalla"><input type="checkbox" name="tallas[]" value="<?= $t ?>" <?= in_array($t, $p['tallas'], true) ? 'checked' : '' ?>><span><?= $t ?></span></label>
          <?php endforeach; ?>
        </div>
        <label class="pf">
          <span class="pf-label">Otras tallas <em>(opcional)</em></span>
          <input type="text" name="otras_tallas" value="<?= h($otras) ?>" maxlength="80" placeholder="Ej.: 26, 28, 30 o 23, 24, 25">
          <span class="pf-ayuda">Para ropa o zapatos, sepáralas con comas. Si no marcas ninguna talla, al comprar no se pide talla (para bolsas, perfumes, etc.).</span>
        </label>
      </section>

      <section class="pcaja">
        <h2>En la tienda</h2>
        <label class="pf pf-piezas">
          <span class="pf-label">Piezas disponibles</span>
          <input type="number" name="piezas" value="<?= (int) piezas($p) ?>" min="0" max="999" step="1" inputmode="numeric" required>
          <input type="hidden" name="piezas_antes" value="<?= (int) piezas($original ?? $p) ?>">
          <span class="pf-ayuda">Cada venta con tarjeta resta una sola. Si vendes por WhatsApp, toca “Vendí una” en la lista. Cuando llega a 0, el producto deja de verse en la tienda.</span>
        </label>
        <label class="pcheck"><input type="checkbox" name="visible" value="1" <?= !empty($p['visible']) ? 'checked' : '' ?>><span><strong>Visible en la tienda</strong><br>Si lo desmarcas, el producto se guarda pero nadie lo ve.</span></label>
        <label class="pcheck"><input type="checkbox" name="destacado" value="1" <?= !empty($p['destacado']) ? 'checked' : '' ?>><span><strong>Destacado</strong><br>Aparece en “Destacados” de la página de inicio y en la portada.</span></label>
      </section>

      <div class="pform-pie">
        <a class="btn btn-ghost" href="index.php">Cancelar</a>
        <button type="submit" class="btn btn-primary" data-guardar><?= $nuevo ? 'Agregar producto' : 'Guardar cambios' ?></button>
      </div>
    </form>

    <?php if (!$nuevo): ?>
    <form class="pborrar" method="post" action="accion.php" data-confirmar="¿Borrar “<?= h($p['nombre']) ?>” para siempre? Si solo se agotó, mejor ocúltalo.">
      <?= campo_token() ?>
      <input type="hidden" name="id" value="<?= h($p['id']) ?>">
      <input type="hidden" name="volver" value="index.php">
      <button type="submit" name="accion" value="borrar" class="link-btn pborrar-btn">Borrar este producto</button>
    </form>
    <?php endif; ?>
<?php panel_pie();
