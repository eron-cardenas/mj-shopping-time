<?php
/* Avisos de la portada: promociones, temporadas (Buen Fin, Navidad…) y novedades. */
declare(strict_types=1);
require __DIR__ . '/_base.php';
require dirname(__DIR__) . '/inc/imagenes.php';
require_once dirname(__DIR__) . '/inc/avisos.php';
require_once dirname(__DIR__) . '/inc/plantilla.php'; // icono() para la vista previa de la vitrina
requiere_sesion();

$datos = avisos_datos();
$errores = [];

/** Posición de un aviso en la lista (o -1). */
function aviso_pos(array $lista, string $id): int
{
    foreach ($lista as $i => $a) if (($a['id'] ?? '') === $id) return $i;
    return -1;
}

/* ---------- Qué se está editando ---------- */
$editar_id = param('id');
$plantilla = param('nuevo');
$editando = null;
$ver_temporada = param('vitrina') === '1';
if ($editar_id !== '') {
    $pos = aviso_pos($datos['avisos'], $editar_id);
    if ($pos < 0) {
        aviso('Ese aviso ya no existe.', 'error');
        ir('avisos.php');
    }
    $editando = $datos['avisos'][$pos];
} elseif ($plantilla !== '') {
    if (!isset(AVISO_PLANTILLAS[$plantilla])) ir('avisos.php');
    if (count($datos['avisos']) >= AVISOS_MAX) {
        aviso('Ya tienes ' . AVISOS_MAX . ' avisos. Borra uno que ya no uses para crear otro.', 'error');
        ir('avisos.php');
    }
    $editando = array_merge(aviso_vacio(), array_diff_key(AVISO_PLANTILLAS[$plantilla], ['nombre' => 1]));
}

/* ---------- Guardar ---------- */
if (envio_demasiado_grande()) {
    $errores[] = 'La foto pesa demasiado. Prueba con otra o tómale captura de pantalla.';
} elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verificar_envio()) {
        aviso('La página se quedó abierta mucho tiempo. Vuelve a intentarlo.', 'error');
        ir('avisos.php');
    }
    $accion = post_str('accion', 20);
    $id = post_str('id', 20);

    if ($accion === 'vitrina-si' || $accion === 'vitrina-no') {
        $datos['vitrina'] = $accion === 'vitrina-si';
        $ok = avisos_guardar($datos);
        aviso($ok ? ($datos['vitrina'] ? 'Listo, la vitrina de destacados se muestra en la portada.' : 'Listo, la vitrina de destacados ya no se muestra.') : 'No se pudo guardar. Intenta de nuevo.', $ok ? 'ok' : 'error');
        ir('avisos.php');
    }

    if ($accion === 'temporada') {
        // Diseños ya hechos: solo se elige uno (p. ej. "madres-b"). Se pone hoy y se quita solo después de su fecha.
        $valor = post_str('temporada', 30);
        $eleccion = $valor === 'normal' ? null : temporada_eleccion($valor);
        $ver_temporada = true;
        if ($valor !== 'normal' && !$eleccion) {
            $errores[] = 'Elige uno de los diseños.';
        } else {
            [$tema, $diseno] = $eleccion ?? ['normal', ''];
            $datos['temporada'] = $tema === 'normal' ? ['tema' => 'normal', 'diseno' => '', 'hasta' => ''] : ['tema' => $tema, 'diseno' => $diseno, 'hasta' => temporada_fin($tema)];
            if (avisos_guardar($datos)) {
                if ($tema === 'normal') aviso('Listo, la portada regresó a la normal.');
                else aviso('Listo, ya está puesto el diseño “' . TEMPORADA_DISENOS[$tema][$diseno]['nombre'] . '” de ' . TEMPORADAS[$tema]['nombre'] . '. Se quita solo después del ' . aviso_fecha_bonita($datos['temporada']['hasta']) . '.');
                ir('avisos.php');
            }
            $errores[] = 'No se pudo guardar. Intenta de nuevo.';
        }
    }

    if ($accion !== 'guardar' && $accion !== 'temporada') {
        $pos = aviso_pos($datos['avisos'], $id);
        if ($pos < 0) {
            aviso('Ese aviso ya no existe.', 'error');
            ir('avisos.php');
        }
        $msg = '';
        if ($accion === 'subir' && $pos > 0) {
            [$datos['avisos'][$pos - 1], $datos['avisos'][$pos]] = [$datos['avisos'][$pos], $datos['avisos'][$pos - 1]];
            $msg = 'Orden guardado.';
        } elseif ($accion === 'bajar' && $pos < count($datos['avisos']) - 1) {
            [$datos['avisos'][$pos + 1], $datos['avisos'][$pos]] = [$datos['avisos'][$pos], $datos['avisos'][$pos + 1]];
            $msg = 'Orden guardado.';
        } elseif ($accion === 'apagar' || $accion === 'encender') {
            $datos['avisos'][$pos]['activo'] = $accion === 'encender';
            $msg = $accion === 'encender' ? 'Aviso encendido.' : 'Aviso apagado: ya no se ve en la tienda.';
        } elseif ($accion === 'borrar') {
            $foto = $datos['avisos'][$pos]['foto'];
            array_splice($datos['avisos'], $pos, 1);
            if (avisos_guardar($datos)) {
                if (is_array($foto)) mimi_borrar_foto(MIMI_RAIZ, $foto);
                aviso('Aviso borrado.');
            } else {
                aviso('No se pudo borrar. Intenta de nuevo.', 'error');
            }
            ir('avisos.php');
        }
        if ($msg !== '') {
            $ok = avisos_guardar($datos);
            aviso($ok ? $msg : 'No se pudo guardar. Intenta de nuevo.', $ok ? 'ok' : 'error');
        }
        ir('avisos.php');
    }

    // Crear o cambiar un aviso.
    if ($accion === 'guardar') {
        $nuevo = $id === '';
        $pos = $nuevo ? -1 : aviso_pos($datos['avisos'], $id);
        if (!$nuevo && $pos < 0) {
            aviso('Ese aviso ya no existe.', 'error');
            ir('avisos.php');
        }
        if ($nuevo && count($datos['avisos']) >= AVISOS_MAX) {
            aviso('Ya tienes ' . AVISOS_MAX . ' avisos. Borra uno que ya no uses para crear otro.', 'error');
            ir('avisos.php');
        }
        $antes = $nuevo ? aviso_vacio() : $datos['avisos'][$pos];
        $limpio = fn(string $k, int $max) => trim(preg_replace('/\s+/u', ' ', post_str($k, $max)) ?? '');
        $a = $antes;
        $a['etiqueta'] = $limpio('etiqueta', 30);
        $a['titulo'] = $limpio('titulo', 70);
        $a['texto'] = $limpio('texto', 160);
        $a['boton'] = $limpio('boton', 24);
        $enlace = post_str('enlace', 100);
        $validos = [];
        foreach (aviso_destinos() as $g) $validos += $g;
        $a['enlace'] = isset($validos[$enlace]) ? $enlace : 'tienda';
        $estilo = post_str('estilo', 20);
        $a['estilo'] = isset(AVISO_ESTILOS[$estilo]) ? $estilo : 'vino';
        $a['desde'] = post_str('desde', 10);
        $a['hasta'] = post_str('hasta', 10);
        $a['activo'] = !empty($_POST['activo']);
        $modo = post_str('foto_modo', 10);

        if (mb_strlen($a['titulo']) < 2) $errores[] = 'Escribe el título del aviso (lo más grande que se lee).';
        if (!aviso_fecha_valida($a['desde']) || !aviso_fecha_valida($a['hasta'])) $errores[] = 'Revisa las fechas.';
        elseif ($a['desde'] !== '' && $a['hasta'] !== '' && $a['hasta'] < $a['desde']) $errores[] = 'La fecha en que termina debe ser después de la fecha en que empieza.';

        $subida = null;
        $foto_vieja = is_array($antes['foto']) ? $antes['foto'] : null;
        if ($modo === 'producto') {
            $prod = post_str('producto', 100);
            if (!buscar_producto($prod)) $errores[] = 'Elige de qué producto es la foto.';
            $a['producto'] = $prod;
            $a['foto'] = null;
        } elseif ($modo === 'propia') {
            $a['producto'] = '';
            $f = $_FILES['foto'] ?? null;
            $err = is_array($f) && !is_array($f['error'] ?? null) ? (int) $f['error'] : UPLOAD_ERR_NO_FILE;
            if ($err === UPLOAD_ERR_NO_FILE) {
                if (!$foto_vieja) $errores[] = 'Elige la foto que quieres subir.';
            } elseif ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                $errores[] = 'La foto pesa demasiado. Prueba con otra.';
            } elseif ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
                $errores[] = 'La foto no se pudo subir. Intenta de nuevo.';
            } elseif (!$errores) {
                $subida = mimi_procesar_foto((string) $f['tmp_name'], MIMI_RAIZ, 'aviso-' . bin2hex(random_bytes(5)));
                if (!$subida) $errores[] = 'Ese archivo no es una foto que se pueda usar (prueba con JPG o PNG).';
                else $a['foto'] = $subida;
            }
        } else {
            $a['producto'] = '';
            $a['foto'] = null;
        }

        if (!$errores) {
            if ($nuevo) {
                $a['id'] = bin2hex(random_bytes(5));
                $a['creado'] = date('c');
                array_unshift($datos['avisos'], $a); // lo nuevo, primero
            } else {
                $datos['avisos'][$pos] = $a;
            }
            if (avisos_guardar($datos)) {
                if ($foto_vieja && $a['foto'] !== $foto_vieja) mimi_borrar_foto(MIMI_RAIZ, $foto_vieja);
                $estado = aviso_estado($a);
                $msg = $nuevo ? 'Aviso creado.' : 'Cambios guardados.';
                if ($estado === 'activo') $msg .= ' Ya se ve en la página de inicio.';
                elseif ($estado === 'programado') $msg .= ' Aparecerá solo el ' . aviso_fecha_bonita($a['desde']) . '.';
                elseif ($estado === 'terminado') $msg .= ' Ojo: su fecha de fin ya pasó, por eso no se ve.';
                else $msg .= ' Está apagado: no se ve en la tienda.';
                aviso($msg);
                ir('avisos.php');
            }
            if ($subida) mimi_borrar_foto(MIMI_RAIZ, $subida);
            $errores[] = 'No se pudo guardar. Intenta de nuevo.';
        }
        $editando = $a;
        if ($subida) { mimi_borrar_foto(MIMI_RAIZ, $subida); $editando['foto'] = $foto_vieja; }
        $editar_id = $nuevo ? '' : $id;
    }
}

/* ---------- Pantallas ---------- */
$estado_txt = function (array $a): array {
    switch (aviso_estado($a)) {
        case 'activo': return ['tag-ok', $a['hasta'] !== '' ? 'Se ve hasta el ' . aviso_fecha_bonita($a['hasta']) : 'Se ve en la tienda'];
        case 'programado': return ['', 'Aparece el ' . aviso_fecha_bonita($a['desde'])];
        case 'terminado': return ['tag-off', 'Terminó el ' . aviso_fecha_bonita($a['hasta'])];
        default: return ['tag-off', 'Apagado'];
    }
};

if ($ver_temporada) {
    $actual = $datos['temporada'];
    $elegida = temporada_estado($actual) === 'activo' ? $actual['tema'] . '-' . $actual['diseno'] : 'normal';
    // Muestrita de cada diseño: su fondo y su dibujo principal.
    $muestra = function (string $tema, string $op, array $d): string {
        $clave = $tema . '-' . $op;
        if ($clave === 'navidad-a') return '<span class="tp-colgante ptemporada-icono tp-c-esfera" style="--t:26px"><b></b></span><span class="tp-colgante ptemporada-icono tp-c-esfera is-vino" style="--t:20px"><b></b></span><span class="tp-colgante ptemporada-icono tp-c-esfera" style="--t:26px"><b></b></span>';
        if ($clave === 'blackfriday-a') return '<span class="tp-cinta"></span><span class="tp-colgante ptemporada-icono tp-c-etiqueta" style="--t:34px"><b></b></span><span class="tp-colgante ptemporada-icono tp-c-etiqueta is-vino" style="--t:28px"><b></b></span>';
        if ($clave === 'buenfin-a') return '<span class="ptemporada-etiqueta"><b>' . mp_meses() . '</b> meses</span>';
        $arte = $d['arte_copy'][0] ?? $d['arte'][0] ?? '';
        $h = '<img class="ptemporada-arte ptemporada-arte-' . h($clave) . '" src="../assets/img/temporadas/' . h($arte) . '.svg?v=' . h(v_archivo('assets/img/temporadas/' . $arte . '.svg')) . '" alt="">';
        return $h;
    };
    panel_cabecera('Temporada de la vitrina');
    ?>
    <div class="panel-head">
      <div>
        <p class="panel-migas"><a href="avisos.php">Avisos</a> / Vitrina</p>
        <h1>Temporada de la vitrina</h1>
        <p class="panel-lead">Diseños ya hechos: el que elegiste para cada celebración. Elige uno y toca Guardar: se pone al instante, con una franja arriba en todas las páginas, y se quita solo después de su fecha.</p>
      </div>
    </div>

    <?php if ($errores): ?>
      <div class="panel-aviso panel-aviso-error" role="alert"><?php foreach ($errores as $e): ?><p><?= h($e) ?></p><?php endforeach; ?></div>
    <?php endif; ?>

    <?php if ($datos['vitrina']):
        // Una vista previa por diseño; se ve la del diseño marcado y cambia en cuanto tocas otro (antes de guardar).
        $previas = ['normal' => 'sin temporada'];
        foreach (TEMPORADA_DISENOS as $k => $opciones) foreach ($opciones as $op => $d) $previas[$k . '-' . $op] = 'con “' . $d['nombre'] . '” (' . TEMPORADAS[$k]['nombre'] . ')';
        ?>
    <section class="aviso-vista ptemporada-vista" aria-label="Vista previa" aria-live="polite" data-temporada-vista data-actual="<?= h($elegida) ?>">
      <p class="pf-label" data-vista-titulo>Así se ve ahora en la página de inicio:</p>
      <?php foreach ($previas as $valor => $frase): temporada_vista_previa($valor); ?>
      <div class="ptemporada-previa" data-vista="<?= h($valor) ?>" data-frase="<?= h($frase) ?>"<?= $valor === $elegida ? '' : ' hidden' ?>>
        <?= str_replace(['id="vitrina-titulo"', 'aria-labelledby="vitrina-titulo"'], ['id="vitrina-titulo-' . h($valor) . '"', 'aria-labelledby="vitrina-titulo-' . h($valor) . '"'], temporada_franja_html('../') . vitrina_html('../')) ?>
      </div>
      <?php endforeach; temporada_vista_previa(null); ?>
    </section>
    <?php endif; ?>

    <form class="panel-form pform" method="post" action="avisos.php" data-enviando>
      <?= campo_token() ?>
      <input type="hidden" name="accion" value="temporada">
      <section class="pcaja">
        <h2>Elige el diseño</h2>
        <div class="ptemporadas">
          <label class="ptemporada">
            <input type="radio" name="temporada" value="normal" <?= $elegida === 'normal' ? 'checked' : '' ?>>
            <span class="ptemporada-muestra vitrina"><span class="ptemporada-num"><?= mp_meses() ?></span></span>
            <span class="ptemporada-txt"><strong>Normal</strong><small>Como se ve siempre, sin temporada.</small></span>
          </label>
        </div>
        <?php foreach (TEMPORADA_DISENOS as $k => $opciones): $tp = TEMPORADAS[$k]; ?>
        <fieldset class="ptemporada-grupo">
          <legend><?= h($tp['nombre']) ?> <small><?= count($opciones) > 1 ? 'elige la opción A o la B' : 'el diseño que elegiste' ?> · se quita solo después del <?= h(aviso_fecha_bonita(temporada_fin($k))) ?></small></legend>
          <div class="ptemporadas">
            <?php foreach ($opciones as $op => $d): $valor = $k . '-' . $op; ?>
            <label class="ptemporada">
              <input type="radio" name="temporada" value="<?= h($valor) ?>" <?= $elegida === $valor ? 'checked' : '' ?>>
              <span class="ptemporada-muestra tp-d-<?= h($valor) ?>"><?= $muestra($k, $op, $d) ?></span>
              <span class="ptemporada-txt"><strong><?= count($opciones) > 1 ? 'Opción ' . strtoupper(h($op)) . ' · ' : '' ?><?= h($d['nombre']) ?></strong><small><?= h($d['idea']) ?></small></span>
            </label>
            <?php endforeach; ?>
          </div>
        </fieldset>
        <?php endforeach; ?>
        <p class="pf-ayuda">Nunca dice porcentajes. Si tienes productos con “precio antes”, dice que hay ofertas de esa temporada y esos productos salen primero con la etiqueta “Oferta”; si no, no promete ofertas (dice “Regalos para…” o “Llegó el Buen Fin”).<?= hay_ofertas() ? '' : ' Ahora no tienes productos con “precio antes”.' ?></p>
      </section>
      <div class="pform-pie">
        <a class="btn btn-ghost" href="avisos.php">Cancelar</a>
        <button type="submit" class="btn btn-primary" data-guardar>Guardar</button>
      </div>
    </form>
    <?php
    panel_pie();
    exit;
}

if ($editando !== null) {
    $a = $editando;
    $es_nuevo = $editar_id === '';
    $modo = is_array($a['foto']) && !empty($a['foto']['sm']) ? 'propia' : ($a['producto'] !== '' ? 'producto' : 'ninguna');
    $titulo_pag = $es_nuevo ? 'Nuevo aviso' : 'Editar aviso';
    panel_cabecera($titulo_pag);
    ?>
    <div class="panel-head">
      <div>
        <p class="panel-migas"><a href="avisos.php">Avisos</a> / <?= $es_nuevo ? 'Nuevo' : h($a['titulo']) ?></p>
        <h1><?= h($titulo_pag) ?></h1>
      </div>
    </div>

    <?php if ($errores): ?>
      <div class="panel-aviso panel-aviso-error" role="alert">
        <?php foreach ($errores as $e): ?><p><?= h($e) ?></p><?php endforeach; ?>
        <?php if (!empty($_FILES['foto']['name']) && is_string($_FILES['foto']['name'])): ?><p>Si habías elegido una foto nueva, vuelve a elegirla.</p><?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if (!$es_nuevo && !$errores): ?>
    <section class="aviso-vista" aria-label="Así se ve">
      <p class="pf-label">Así se ve ahora en la página de inicio:</p>
      <?= aviso_html(aviso_preparar($a), 0, 1, '../') ?>
    </section>
    <?php endif; ?>

    <form class="panel-form pform" method="post" enctype="multipart/form-data" action="avisos.php<?= $es_nuevo ? '' : '?id=' . h(rawurlencode($editar_id)) ?>" data-enviando>
      <?= campo_token() ?>
      <input type="hidden" name="accion" value="guardar">
      <input type="hidden" name="id" value="<?= h($es_nuevo ? '' : $editar_id) ?>">

      <section class="pcaja">
        <h2>Texto</h2>
        <label class="pf">
          <span class="pf-label">Etiqueta <em>(opcional)</em></span>
          <input type="text" name="etiqueta" value="<?= h($a['etiqueta']) ?>" maxlength="30" placeholder="Ej.: El Buen Fin">
          <span class="pf-ayuda">El texto chiquito de arriba, en mayúsculas.</span>
        </label>
        <label class="pf">
          <span class="pf-label">Título</span>
          <input type="text" name="titulo" value="<?= h($a['titulo']) ?>" maxlength="70" required placeholder="Ej.: Hasta 30% en bolsas">
          <span class="pf-ayuda">Lo más grande del aviso. Mientras más corto, mejor se lee en el celular.</span>
        </label>
        <label class="pf">
          <span class="pf-label">Texto <em>(opcional)</em></span>
          <textarea name="texto" rows="2" maxlength="160" placeholder="Ej.: Solo este fin de semana, en bolsas seleccionadas."><?= h($a['texto']) ?></textarea>
        </label>
        <div class="pf-fila">
          <label class="pf">
            <span class="pf-label">Texto del botón <em>(vacío = sin botón)</em></span>
            <input type="text" name="boton" value="<?= h($a['boton']) ?>" maxlength="24" placeholder="Ej.: Ver ofertas">
          </label>
          <label class="pf">
            <span class="pf-label">El botón lleva a</span>
            <select name="enlace" class="input">
              <?php foreach (aviso_destinos() as $grupo => $ops): if (!$ops) continue; ?>
                <optgroup label="<?= h($grupo) ?>">
                  <?php foreach ($ops as $k => $txt): ?>
                    <option value="<?= h($k) ?>" <?= $a['enlace'] === $k ? 'selected' : '' ?>><?= h($txt) ?></option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endforeach; ?>
            </select>
          </label>
        </div>
      </section>

      <section class="pcaja">
        <h2>Color</h2>
        <div class="pcolores" role="radiogroup" aria-label="Color del aviso">
          <?php foreach (AVISO_ESTILOS as $k => $txt): ?>
            <label class="pcolor"><input type="radio" name="estilo" value="<?= h($k) ?>" <?= $a['estilo'] === $k ? 'checked' : '' ?>><span class="pcolor-muestra aviso-<?= h($k) ?>" aria-hidden="true"><i>Aa</i></span><span class="pcolor-nombre"><?= h($txt) ?></span></label>
          <?php endforeach; ?>
        </div>
      </section>

      <section class="pcaja">
        <h2>Foto <em class="pf-label">(opcional)</em></h2>
        <div class="pfoto-modos">
          <label class="pcheck pradio"><input type="radio" name="foto_modo" value="ninguna" <?= $modo === 'ninguna' ? 'checked' : '' ?>><span><strong>Sin foto</strong><br>Solo el texto, a todo lo ancho.</span></label>
          <label class="pcheck pradio"><input type="radio" name="foto_modo" value="producto" id="modo-producto" <?= $modo === 'producto' ? 'checked' : '' ?>><span><strong>La foto de un producto</strong></span></label>
          <label class="pf pf-sangria">
            <span class="sr-only">Producto</span>
            <select name="producto" class="input" data-activa="modo-producto">
              <option value="">Elige un producto…</option>
              <?php foreach (ordenar(productos_visibles(), 'nuevo') as $p): if (empty($p['fotos'])) continue; ?>
                <option value="<?= h($p['id']) ?>" <?= $a['producto'] === $p['id'] ? 'selected' : '' ?>><?= h($p['nombre']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="pcheck pradio"><input type="radio" name="foto_modo" value="propia" id="modo-propia" <?= $modo === 'propia' ? 'checked' : '' ?>><span><strong>Subir una foto</strong><br>Desde tu galería o tu cámara. Se recorta sola en vertical.</span></label>
          <div class="pf-sangria">
            <?php if (is_array($a['foto']) && !empty($a['foto']['sm'])): ?>
              <ul class="pfotos"><li class="pfoto"><img src="../<?= h($a['foto']['sm']) ?>" alt="Foto actual" width="480" height="600"><span class="pf-ayuda">Foto actual</span></li></ul>
            <?php endif; ?>
            <label class="psubir">
              <input type="file" name="foto" accept="image/jpeg,image/png,image/webp,image/*" data-fotos data-activa="modo-propia">
              <span class="psubir-txt"><strong><?= is_array($a['foto']) ? 'Cambiar la foto' : '+ Elegir foto' ?></strong></span>
            </label>
            <ul class="pfotos pfotos-nuevas" data-previas hidden></ul>
          </div>
        </div>
      </section>

      <section class="pcaja">
        <h2>¿Cuándo se ve?</h2>
        <div class="pf-fila">
          <label class="pf">
            <span class="pf-label">Empieza <em>(opcional)</em></span>
            <input type="date" name="desde" value="<?= h($a['desde']) ?>">
          </label>
          <label class="pf">
            <span class="pf-label">Termina <em>(opcional)</em></span>
            <input type="date" name="hasta" value="<?= h($a['hasta']) ?>">
          </label>
        </div>
        <p class="pf-ayuda">Con fechas, el aviso aparece solo el día que empieza y se quita solo cuando termina (se ve todo ese último día). Sin fechas, se ve siempre hasta que lo apagues. Si pones fecha de fin, el aviso dice “Hasta el …”.</p>
        <label class="pcheck"><input type="checkbox" name="activo" value="1" <?= !empty($a['activo']) ? 'checked' : '' ?>><span><strong>Mostrar en la tienda</strong><br>Si lo desmarcas, se guarda pero no se ve.</span></label>
      </section>

      <div class="pform-pie">
        <a class="btn btn-ghost" href="avisos.php">Cancelar</a>
        <button type="submit" class="btn btn-primary" data-guardar><?= $es_nuevo ? 'Crear aviso' : 'Guardar cambios' ?></button>
      </div>
    </form>
    <?php
    panel_pie();
    exit;
}

/* ---------- Lista ---------- */
panel_cabecera('Avisos');
$vitrina = vitrina_productos();
?>
    <div class="panel-head">
      <div>
        <h1>Avisos de la portada</h1>
        <p class="panel-lead">Lo que se ve hasta arriba de la página de inicio: la vitrina de tus piezas más caras, y tus avisos de promociones, temporadas como el Buen Fin o Navidad, y novedades. Si hay varios avisos, la gente los pasa con las flechas o deslizando el dedo.</p>
      </div>
      <a class="btn btn-ghost" href="../index.php" target="_blank" rel="noopener">Ver la portada ↗</a>
    </div>

    <section class="pcaja pavisos-nuevo">
      <h2>Crear un aviso</h2>
      <p class="pf-ayuda">Elige una plantilla para empezar; luego cambias el texto, el color, la foto y las fechas.</p>
      <?php if (count($datos['avisos']) >= AVISOS_MAX): ?>
        <p class="panel-aviso panel-aviso-error">Ya tienes <?= AVISOS_MAX ?> avisos. Borra uno que ya no uses para crear otro.</p>
      <?php else: ?>
      <ul class="pplantillas">
        <?php foreach (AVISO_PLANTILLAS as $k => $t): ?>
          <li><a class="pplantilla" href="avisos.php?nuevo=<?= h($k) ?>"><span class="pcolor-muestra aviso-<?= h($t['estilo']) ?>" aria-hidden="true"><i>Aa</i></span><?= h($t['nombre']) ?></a></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>

    <section class="pavisos" aria-label="Tus avisos">
      <article class="pavisos-item<?= $datos['vitrina'] ? '' : ' is-oculto' ?>">
        <div class="pavisos-top">
          <div>
            <h2>Vitrina de destacados <span class="tag tag-suave">Automática</span></h2>
            <p class="pf-ayuda">Es el letrero grande de hasta arriba de la portada. A la izquierda dice en grande <strong>“<?= mp_meses() ?> meses sin intereses en compras desde <?= h(dinero(mp_minimo())) ?>”</strong> (cuando el pago con tarjeta está prendido; si no, dice “Piezas destacadas”). A la derecha pasan solos, uno por uno, tus <?= count($vitrina) ?> productos más caros, y también se mueven con las flechas de los lados. Se arma sola: cuando agregas o vendes algo, se actualiza. Con “Elegir temporada” la vistes de San Valentín, Día de las Madres, Navidad y más.</p>
          </div>
          <span class="tag <?= $datos['vitrina'] && count($vitrina) >= 2 ? 'tag-ok' : 'tag-off' ?>"><?= !$datos['vitrina'] ? 'Apagada' : (count($vitrina) >= 2 ? 'Se ve en la tienda' : 'Necesita 2 productos con foto') ?></span>
        </div>
        <?php if ($vitrina): ?>
          <ul class="pvitrina-lista">
            <?php foreach ($vitrina as $vp): ?><li><img src="../<?= h($vp['fotos'][0]['sm']) ?>" width="48" height="60" alt=""><span><?= h($vp['nombre']) ?></span><strong><?= dinero($vp['precio']) ?></strong></li><?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <?php $tv = $datos['temporada']; $te = temporada_estado($tv); ?>
        <p class="pf-ayuda"><strong>Temporada:</strong> <?php
          if ($te === 'normal') echo 'Ninguna (se ve la normal)';
          elseif ($te === 'activo') echo h(TEMPORADAS[$tv['tema']]['nombre'] . ' · ' . TEMPORADA_DISENOS[$tv['tema']][$tv['diseno']]['nombre']) . ' (se quita sola después del ' . h(aviso_fecha_bonita($tv['hasta'])) . ')';
          else echo h(TEMPORADAS[$tv['tema']]['nombre']) . ' ya terminó: se ve la normal';
        ?></p>
        <div class="pavisos-acciones">
          <a class="btn btn-primary btn-sm" href="avisos.php?vitrina=1"><?= $te === 'activo' ? 'Cambiar la temporada' : 'Elegir temporada' ?></a>
          <form method="post" action="avisos.php">
            <?= campo_token() ?>
            <button type="submit" name="accion" value="<?= $datos['vitrina'] ? 'vitrina-no' : 'vitrina-si' ?>" class="btn btn-ghost btn-sm"><?= $datos['vitrina'] ? 'No mostrar la vitrina' : 'Mostrar la vitrina' ?></button>
          </form>
        </div>
      </article>

      <?php if (!$datos['avisos']): ?>
        <div class="panel-vacio"><p>Todavía no tienes avisos propios. Crea el primero con una plantilla de arriba.</p></div>
      <?php endif; ?>

      <?php $n = count($datos['avisos']); foreach ($datos['avisos'] as $i => $a):
        [$tag, $txt] = $estado_txt($a);
        $vista = aviso_preparar($a); ?>
      <article class="pavisos-item<?= aviso_estado($a) === 'activo' ? '' : ' is-oculto' ?>">
        <div class="pavisos-top">
          <h2><?= h($a['titulo'] !== '' ? $a['titulo'] : 'Sin título') ?></h2>
          <span class="tag <?= h($tag) ?>"><?= h($txt) ?></span>
        </div>
        <div class="aviso-vista"><?= aviso_html($vista, 0, 1, '../') ?></div>
        <div class="pavisos-acciones">
          <a class="btn btn-primary btn-sm" href="avisos.php?id=<?= h(rawurlencode($a['id'])) ?>">Editar</a>
          <form method="post" action="avisos.php">
            <?= campo_token() ?>
            <input type="hidden" name="id" value="<?= h($a['id']) ?>">
            <button type="submit" name="accion" value="<?= !empty($a['activo']) ? 'apagar' : 'encender' ?>" class="btn btn-ghost btn-sm"><?= !empty($a['activo']) ? 'Apagar' : 'Encender' ?></button>
            <?php if ($i > 0): ?><button type="submit" name="accion" value="subir" class="btn btn-ghost btn-sm" aria-label="Mover antes">↑ Antes</button><?php endif; ?>
            <?php if ($i < $n - 1): ?><button type="submit" name="accion" value="bajar" class="btn btn-ghost btn-sm" aria-label="Mover después">↓ Después</button><?php endif; ?>
          </form>
          <form method="post" action="avisos.php" data-confirmar="¿Borrar el aviso “<?= h($a['titulo']) ?>”?">
            <?= campo_token() ?>
            <input type="hidden" name="id" value="<?= h($a['id']) ?>">
            <button type="submit" name="accion" value="borrar" class="link-btn pborrar-btn">Borrar</button>
          </form>
        </div>
      </article>
      <?php endforeach; ?>
    </section>
<?php panel_pie();
