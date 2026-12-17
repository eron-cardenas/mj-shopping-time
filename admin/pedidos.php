<?php
/* Pedidos de la tienda: por transferencia (se cobran por WhatsApp y aquí se marcan como pagados)
   y con tarjeta (Mercado Pago avisa solo). */
declare(strict_types=1);
require __DIR__ . '/_base.php';
require_once dirname(__DIR__) . '/inc/mercadopago.php';
require_once dirname(__DIR__) . '/inc/correo.php';
requiere_sesion();

$vistas = [
    'cobrar' => 'Por cobrar',
    'pendientes' => 'Por entregar',
    'entregados' => 'Entregados',
    'sinpagar' => 'Sin pagar',
    'todos' => 'Todos',
];
$vista = param('ver');
if (!isset($vistas[$vista])) $vista = '';
$volver = 'pedidos.php' . ($vista !== '' ? '?ver=' . $vista : '');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verificar_envio()) {
        aviso('La página se quedó abierta mucho tiempo. Vuelve a intentarlo.', 'error');
        ir($volver);
    }
    $id = post_str('id', 30);
    $accion = post_str('accion', 20);
    $p = pedido_buscar($id);
    if (!$p) {
        aviso('Ese pedido ya no existe.', 'error');
        ir($volver);
    }
    if ($accion === 'ya-pago' && pedido_es_transferencia($p) && $p['estado'] === 'espera') {
        // Transferencia recibida: el pedido queda pagado y se descuentan las piezas (una sola vez).
        $faltan = empty($p['piezas_descontadas']) ? pedido_descontar_piezas($p) : [];
        $nota = $faltan ? 'Ojo: ya no había piezas suficientes de ' . implode(', ', $faltan) . '. Revisa con la clienta.' : (string) ($p['nota'] ?? '');
        $ok = pedido_cambiar($id, ['estado' => 'pagado', 'pagado_en' => date('c'), 'piezas_descontadas' => true, 'nota' => $nota]);
        aviso($ok ? ($faltan ? "Pedido {$id} pagado. " . $nota : "Pedido {$id} pagado. Ya se descontaron las piezas de la tienda; ahora está en “Por entregar”.") : 'No se pudo guardar. Intenta de nuevo.', $ok && !$faltan ? 'ok' : 'error');
    } elseif ($accion === 'cancelar' && pedido_es_transferencia($p) && $p['estado'] === 'espera') {
        $ok = pedido_cambiar($id, ['estado' => 'cancelado']);
        aviso($ok ? "Pedido {$id} cancelado." : 'No se pudo guardar. Intenta de nuevo.', $ok ? 'ok' : 'error');
    } elseif ($accion === 'reabrir' && pedido_es_transferencia($p) && $p['estado'] === 'cancelado') {
        $ok = pedido_cambiar($id, ['estado' => 'espera']);
        aviso($ok ? "Pedido {$id} regresó a “Por cobrar”." : 'No se pudo guardar. Intenta de nuevo.', $ok ? 'ok' : 'error');
    } elseif ($accion === 'entregado' || $accion === 'no-entregado') {
        $ok = pedido_cambiar($id, ['entregado' => $accion === 'entregado']);
        aviso($ok ? ($accion === 'entregado' ? "Pedido {$id} marcado como entregado." : "Pedido {$id} regresó a “Por entregar”.") : 'No se pudo guardar. Intenta de nuevo.', $ok ? 'ok' : 'error');
    } elseif ($accion === 'revisar' && !pedido_es_transferencia($p)) {
        if ((string) ajustes()['mp_token'] === '') {
            aviso('Para revisar pagos, primero guarda tu clave de Mercado Pago en Ajustes.', 'error');
        } else {
            $r = mp_revisar_pedido($p);
            if ($r) {
                pedido_cambiar($id, ['revisado' => time()]);
                aviso("Revisado con Mercado Pago: {$id} está “" . (PEDIDO_ESTADOS[$r['estado']] ?? $r['estado']) . '”.');
            } else {
                aviso('No se pudo revisar con Mercado Pago en este momento. Intenta de nuevo en un rato.', 'error');
            }
        }
    } elseif ($accion === 'borrar' && !in_array($p['estado'], ['pagado', 'revision', 'espera'], true)) {
        $ok = pedidos_con_candado(function (array &$lista) use ($id) {
            $lista = array_values(array_filter($lista, fn($x) => ($x['id'] ?? '') !== $id));
            pedido_fotos_limpiar(array_column($lista, 'id'));
            return true;
        });
        aviso($ok ? "Se borró el pedido {$id}." : 'No se pudo borrar. Intenta de nuevo.', $ok ? 'ok' : 'error');
    }
    ir($volver);
}

// Por si algún aviso de Mercado Pago no llegó: los pagos con tarjeta recientes sin resolver se revisan solos.
mp_revisar_pendientes();

$todos = array_reverse(pedidos_todos());
$en = function (array $p, string $v): bool {
    switch ($v) {
        case 'cobrar': return $p['estado'] === 'espera';
        case 'pendientes': return ($p['estado'] === 'pagado' && empty($p['entregado'])) || $p['estado'] === 'revision';
        case 'entregados': return $p['estado'] === 'pagado' && !empty($p['entregado']);
        case 'sinpagar': return in_array($p['estado'], ['creado', 'rechazado', 'cancelado'], true);
        default: return true;
    }
};
$cuenta = [];
foreach (array_keys($vistas) as $v) $cuenta[$v] = count(array_filter($todos, fn($p) => $en($p, $v)));
// Sin elegir: se abre "Por cobrar" si hay transferencias esperando; si no, "Por entregar".
if ($vista === '') $vista = $cuenta['cobrar'] > 0 ? 'cobrar' : 'pendientes';
$lista = array_values(array_filter($todos, fn($p) => $en($p, $vista)));
/* Avisos para las transferencias por cobrar: cuántas piezas quedan de cada producto,
   en qué pedidos sin pagar está cada uno (en orden de llegada) y en qué pedido se vendió. */
$quedan = [];
foreach (todos_los_productos() as $x) $quedan[$x['id']] = piezas($x);
$esperan = [];
$vendido_en = [];
foreach (pedidos_todos() as $x) {
    if (pedido_es_transferencia($x) && $x['estado'] === 'espera') {
        foreach ($x['items'] as $it) $esperan[$it['id']][$x['id']] = ($esperan[$it['id']][$x['id']] ?? 0) + (int) $it['cantidad'];
    } elseif (in_array($x['estado'], ['pagado', 'revision'], true)) {
        foreach ($x['items'] as $it) $vendido_en[$it['id']] = $x['id'];
    }
}
/** Los avisos de un pedido por cobrar: [lista de avisos, productos que ya no tienen pieza]. */
$avisos_de = function (array $p) use ($quedan, $esperan, $vendido_en): array {
    $ojos = [];
    $sin = [];
    [$cuantas, $nombres] = pedido_cuantas($p['items']);
    foreach ($cuantas as $pid => $n) {
        $nombre = '“' . $nombres[$pid] . '”';
        $hay = $quedan[$pid] ?? 0;
        if ($hay < $n) {
            $sin[] = $nombre;
            $ojos[] = 'Ya no hay ' . $nombre . (isset($vendido_en[$pid]) ? ': se vendió en el pedido ' . $vendido_en[$pid]
                : (!isset($quedan[$pid]) ? ': ya no está en la tienda' : '')) . '. Avísale a la clienta antes de pasarle los datos para transferir.';
            continue;
        }
        $todos = $esperan[$pid] ?? [];
        if (count($todos) < 2 || array_sum($todos) <= $hay) continue;
        $antes = [];
        $despues = [];
        $ya = false;
        foreach (array_keys($todos) as $oid) {
            if ($oid === $p['id']) { $ya = true; continue; }
            if ($ya) $despues[] = $oid; else $antes[] = $oid;
        }
        $partes = [];
        if ($antes) $partes[] = (count($antes) === 1 ? 'el pedido ' : 'los pedidos ') . implode(', ', $antes) . ' (lo pidieron antes)';
        if ($despues) $partes[] = (count($despues) === 1 ? 'el pedido ' : 'los pedidos ') . implode(', ', $despues) . ' (lo pidieron después)';
        $ojos[] = 'Ojo: ' . ($hay === 1 ? 'solo hay 1 pieza de ' : 'solo hay ' . $hay . ' piezas de ') . $nombre
            . ' y también está en ' . implode(' y en ', $partes) . '. Pásale los datos para transferir solo a una clienta.';
    }
    return [$ojos, $sin];
};

$tags = ['pagado' => 'tag-ok', 'revision' => '', 'espera' => '', 'creado' => 'tag-off', 'rechazado' => 'tag-off', 'cancelado' => 'tag-off', 'reembolsado' => 'tag-off'];

panel_cabecera('Pedidos');
?>
    <div class="panel-head">
      <div>
        <h1>Pedidos</h1>
        <p class="panel-lead">Todos los pedidos de la tienda, con su número. <strong>Por transferencia:</strong> te llegan por correo y por WhatsApp; cuando veas el dinero en tu cuenta toca <em>Ya pagó</em> y se descuentan las piezas. <strong>Con tarjeta:</strong> Mercado Pago avisa solo.</p>
      </div>
    </div>

    <?php if (!correo_listo()): ?>
      <p class="panel-aviso panel-aviso-ok">Los avisos por correo están apagados. Para recibir cada pedido con fotos en <?= h(TIENDA_CORREO) ?>, ve a <a href="ajustes.php#correo">Ajustes → Avisos por correo</a>.</p>
    <?php endif; ?>

    <div class="panel-filtros">
      <nav class="panel-tabs" aria-label="Mostrar">
        <?php foreach ($vistas as $k => $txt): ?>
          <a href="pedidos.php?ver=<?= h($k) ?>"<?= $k === $vista ? ' aria-current="page"' : '' ?>><?= h($txt) ?> <span><?= $cuenta[$k] ?></span></a>
        <?php endforeach; ?>
      </nav>
    </div>

    <?php if (!$lista): ?>
      <div class="panel-vacio">
        <p><?= $vista === 'pendientes' ? 'No hay pedidos por entregar.' : ($vista === 'cobrar' ? 'No hay transferencias por cobrar.' : 'No hay pedidos aquí.') ?></p>
      </div>
    <?php else: ?>
      <ul class="pedlist">
        <?php foreach ($lista as $p):
          $tel = (string) $p['telefono'];
          $tel_bonito = preg_match('/^(\d{3})(\d{3})(\d{4})$/', $tel, $m) ? "$m[1] $m[2] $m[3]" : $tel;
          $es_tr = pedido_es_transferencia($p);
          $saludo = 'Hola' . ($p['nombre'] !== '' ? ' ' . explode(' ', $p['nombre'])[0] : '') . ', te escribimos de ' . TIENDA_NOMBRE . ' por tu pedido ' . $p['id'] . '.';
          $wa = 'https://wa.me/52' . rawurlencode($tel) . '?text=' . rawurlencode($saludo);
          $fecha = strtotime((string) (($p['pagado_en'] ?? '') ?: $p['creado']));
          [$ojos, $sin_pieza] = $es_tr && $p['estado'] === 'espera' ? $avisos_de($p) : [[], []];
        ?>
        <li class="pedlist-item" id="<?= h($p['id']) ?>">
          <div class="pedlist-top">
            <div>
              <strong class="pedlist-id"><?= h($p['id']) ?></strong>
              <span class="pedlist-fecha"><?= $fecha ? date('d/m/Y H:i', $fecha) : '' ?></span>
            </div>
            <span class="pedlist-tags">
              <span class="tag <?= h($tags[$p['estado']] ?? '') ?>"><?= h(PEDIDO_ESTADOS[$p['estado']] ?? $p['estado']) ?></span>
              <?php if ($p['estado'] === 'pagado'): ?><span class="tag tag-suave"><?= !empty($p['entregado']) ? 'Entregado' : 'Falta entregar' ?></span><?php endif; ?>
              <span class="tag tag-suave"><?= $es_tr ? 'Transferencia' : 'Tarjeta' ?></span>
              <?php if ((int) ($p['meses'] ?? 0) > 1): ?><span class="tag tag-suave"><?= (int) $p['meses'] ?> meses</span><?php endif; ?>
              <?php if (!empty($p['cuenta'])): ?><span class="tag tag-suave">Con cuenta</span><?php endif; ?>
              <?php if (($p['aviso_correo'] ?? '') === 'enviado'): ?><span class="tag tag-suave">Aviso por correo enviado</span><?php elseif (($p['aviso_correo'] ?? '') === 'fallo'): ?><span class="tag tag-off">No salió el aviso por correo</span><?php elseif (($p['aviso_correo'] ?? '') === 'pausado'): ?><span class="tag tag-off">Sin correo: llegaron muchos pedidos juntos</span><?php endif; ?>
              <?php if (($p['aviso_clienta'] ?? '') === 'enviado'): ?><span class="tag tag-suave">Le llegó su confirmación por correo</span><?php elseif (($p['aviso_clienta'] ?? '') === 'fallo'): ?><span class="tag tag-off">No salió su confirmación por correo</span><?php endif; ?>
            </span>
          </div>
          <p class="pedlist-quien"><strong><?= h($p['nombre'] !== '' ? $p['nombre'] : 'Sin nombre') ?></strong><?php if ($tel !== ''): ?> · <a href="<?= h($wa) ?>" target="_blank" rel="noopener">WhatsApp <?= h($tel_bonito) ?> ↗</a><?php endif; ?><?php if (!empty($p['correo'])): ?> · <a href="mailto:<?= h($p['correo']) ?>"><?= h($p['correo']) ?></a><?php endif; ?></p>
          <ul class="pedlist-items">
            <?php foreach ($p['items'] as $it): ?>
              <li>
                <?php if (foto_ruta_segura((string) ($it['foto'] ?? '')) !== null): ?><img src="../<?= h($it['foto']) ?>" width="44" height="55" alt="" decoding="async"><?php else: ?><span class="pedlist-sinfoto" aria-hidden="true"></span><?php endif; ?>
                <span><?= h($it['nombre']) ?><?= $it['talla'] !== '' ? ' · Talla ' . h($it['talla']) : '' ?> × <?= (int) $it['cantidad'] ?></span><span><?= dinero($it['precio'] * $it['cantidad']) ?></span></li>
            <?php endforeach; ?>
            <li class="pedlist-total"><span>Total</span><strong><?= dinero($p['total']) ?></strong></li>
          </ul>
          <?php if ($ojos): ?>
            <div class="pedlist-ojo" role="note">
              <?php foreach ($ojos as $o): ?><p><?= h($o) ?></p><?php endforeach; ?>
            </div>
          <?php endif; ?>
          <?php if (!empty($p['nota'])): ?><p class="pedlist-nota"><?= h($p['nota']) ?></p><?php endif; ?>
          <?php $accion_url = 'pedidos.php?ver=' . $vista; ?>
          <div class="pedlist-acciones">
            <?php if ($es_tr && $p['estado'] === 'espera'): ?>
            <form method="post" action="<?= h($accion_url) ?>" data-confirmar="<?= h($sin_pieza
                ? 'Ojo: ya no hay ' . implode(', ', $sin_pieza) . ' en la tienda. ¿De verdad te llegó la transferencia de ' . dinero($p['total']) . ' del pedido ' . $p['id'] . '? Si es así, queda pagado y hay que avisarle a la clienta por WhatsApp.'
                : '¿Ya te llegó la transferencia de ' . dinero($p['total']) . ' del pedido ' . $p['id'] . '? Se descuentan las piezas de la tienda.') ?>">
              <?= campo_token() ?>
              <input type="hidden" name="id" value="<?= h($p['id']) ?>">
              <button type="submit" name="accion" value="ya-pago" class="btn btn-primary btn-sm">Ya pagó</button>
            </form>
            <?php endif; ?>
            <form method="post" action="<?= h($accion_url) ?>">
              <?= campo_token() ?>
              <input type="hidden" name="id" value="<?= h($p['id']) ?>">
              <?php if ($p['estado'] === 'pagado'): ?>
                <button type="submit" name="accion" value="<?= !empty($p['entregado']) ? 'no-entregado' : 'entregado' ?>" class="btn <?= !empty($p['entregado']) ? 'btn-ghost' : 'btn-primary' ?> btn-sm"><?= !empty($p['entregado']) ? 'Regresar a “Por entregar”' : 'Ya lo entregué' ?></button>
              <?php endif; ?>
              <?php if (!$es_tr): ?><button type="submit" name="accion" value="revisar" class="btn btn-ghost btn-sm">Revisar pago</button><?php endif; ?>
              <?php if ($es_tr && $p['estado'] === 'cancelado'): ?><button type="submit" name="accion" value="reabrir" class="btn btn-ghost btn-sm">Regresar a “Por cobrar”</button><?php endif; ?>
            </form>
            <?php if (!empty($p['clave'])): ?><a class="btn btn-ghost btn-sm" href="../<?= h(pedido_url($p, false)) ?>" target="_blank" rel="noopener">Ver con fotos ↗</a><?php endif; ?>
            <?php if ($es_tr && $p['estado'] === 'espera'): ?>
            <form method="post" action="<?= h($accion_url) ?>" data-confirmar="¿Cancelar el pedido <?= h($p['id']) ?>? No se toca nada de la tienda.">
              <?= campo_token() ?>
              <input type="hidden" name="id" value="<?= h($p['id']) ?>">
              <button type="submit" name="accion" value="cancelar" class="link-btn pborrar-btn">Cancelar</button>
            </form>
            <?php endif; ?>
            <?php if (!in_array($p['estado'], ['pagado', 'revision', 'espera'], true)): ?>
            <form method="post" action="<?= h($accion_url) ?>" data-confirmar="¿Borrar el pedido <?= h($p['id']) ?>? No estaba pagado.">
              <?= campo_token() ?>
              <input type="hidden" name="id" value="<?= h($p['id']) ?>">
              <button type="submit" name="accion" value="borrar" class="link-btn pborrar-btn">Borrar</button>
            </form>
            <?php endif; ?>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
<?php panel_pie();
