<?php
/* MJ Shopping Time — página de un pedido (con fotos).
   - Por transferencia: aquí llega la persona al hacer su pedido; desde aquí lo manda por WhatsApp.
     El enlace del pedido va en ese mensaje, así la dueña también lo abre y WhatsApp enseña las fotos.
   - Con tarjeta: aquí regresa la persona desde Mercado Pago. El estado del pago se pregunta a Mercado Pago,
     nunca se toma de la dirección.
   Solo se abre con el número de pedido y su clave secreta (vienen en la dirección). */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require_once __DIR__ . '/inc/mercadopago.php';
require __DIR__ . '/inc/plantilla.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$id = param('id');
$k = param('k');
$pedido = preg_match('/^MJ-\d{4}-[A-Z0-9]{6}$/', $id) ? pedido_buscar($id) : null;
if (!$pedido || !preg_match('/^[a-f0-9]{32}$/', $k) || !hash_equals((string) $pedido['clave'], $k)) {
    http_response_code(404);
    cabecera(['titulo' => 'Pedido no encontrado — ' . TIENDA_NOMBRE]);
    ?>
  <main id="contenido" class="container vacio vacio-pagina">
    <p class="eyebrow">Pedido</p>
    <h1>No encontramos este pedido</h1>
    <p>El enlace está incompleto o ya no es válido. Si pagaste y tienes dudas, escríbenos por WhatsApp y lo revisamos contigo.</p>
    <div class="hero-ctas"><a class="btn btn-primary" href="https://wa.me/" data-wa="Hola, tengo una duda sobre un pago que hice en la tienda.">Escribir por WhatsApp</a><a class="btn btn-ghost" href="index.php">Ir al inicio</a></div>
  </main>
<?php
    pie();
    exit;
}

$transferencia = pedido_es_transferencia($pedido);

/* Con tarjeta: preguntar a Mercado Pago cómo va el pago (sin repetir la pregunta a cada segundo).
   Al volver de Mercado Pago se pregunta en seguida; lo que diga la dirección solo sirve de pista. */
$orden_url = param('order_id');
$volvio = mp_es_orden($orden_url) || param('collection_status') !== '' || param('status') !== '';
$final = in_array($pedido['estado'], ['pagado', 'reembolsado'], true);
$hace = time() - (int) ($pedido['revisado'] ?? 0);
if (!$transferencia && !$final && (string) (ajustes()['mp_token'] ?? '') !== '' && ($volvio || $hace >= 10) && limite_conexion('pedido', 40, 600)) {
    pedido_cambiar($pedido['id'], ['revisado' => time()]);
    $actualizado = mp_revisar_pedido($pedido, $orden_url);
    if ($actualizado) $pedido = $actualizado;
}

$estado = $pedido['estado'];
$nombre = explode(' ', trim((string) $pedido['nombre']))[0];
$wa_texto = $nombre !== '' ? "Hola, soy {$pedido['nombre']}. " : 'Hola. ';
$wa_boton = 'Escribir por WhatsApp';
$titulo = '';
$texto = '';
$nuevo = param('nuevo') === '1';
// Si alguien más pagó primero una pieza de este pedido (o la dueña la quitó), se le dice claro antes de que transfiera.
$vendidas = $transferencia && $estado === 'espera' ? pedido_piezas_vendidas($pedido) : [];
$todas_vendidas = $vendidas && count($vendidas) === count(pedido_cuantas($pedido['items'])[0]);
$ojo = '';
if ($transferencia) {
    switch ($estado) {
        case 'pagado':
            $titulo = '¡Gracias' . ($nombre !== '' ? ', ' . $nombre : '') . '! Ya recibimos tu pago';
            $texto = 'Escríbenos por WhatsApp con tu número de pedido para acordar la entrega.';
            $wa_texto .= "Ya pagué mi pedido {$pedido['id']}. ¿Cómo quedamos para la entrega?";
            break;
        case 'cancelado':
            $titulo = 'Este pedido se canceló';
            $texto = 'Si todavía quieres tus productos, haz un pedido nuevo desde la tienda o escríbenos por WhatsApp.';
            $wa_texto .= "Tengo una duda sobre mi pedido {$pedido['id']}.";
            break;
        default:
            if ($todas_vendidas) {
                $titulo = count($vendidas) === 1 ? 'Esta pieza ya se vendió' : 'Las piezas de tu pedido ya se vendieron';
                $texto = 'Lo sentimos: alguien más pagó primero. No hagas ninguna transferencia por este pedido; escríbenos por WhatsApp y te ayudamos a encontrar algo parecido.';
                $wa_texto .= "Mi pedido {$pedido['id']} dice que ya se vendió. ¿Tienen algo parecido?";
                break;
            }
            $titulo = $nuevo ? '¡Listo! Ya tenemos tu pedido' : (param('repetido') === '1' ? 'Este pedido ya lo tenías' : 'Tu pedido está esperando tu transferencia');
            $texto = (param('repetido') === '1' ? 'Ya habías hecho este mismo pedido, así que no hicimos otro. ' : '')
                . 'Último paso: mándanos tu pedido por WhatsApp y te pasamos los datos para transferir. Cuando recibimos tu pago, acordamos contigo la entrega.';
            $wa_texto = pedido_texto_whatsapp($pedido);
            $wa_boton = 'Mandar mi pedido por WhatsApp';
            if ($vendidas) {
                $ojo = 'Ojo: ' . implode(', ', array_map(fn($n) => '“' . $n . '”', $vendidas)) . (count($vendidas) === 1 ? ' ya se vendió' : ' ya se vendieron')
                    . '. Antes de transferir, escríbenos por WhatsApp para ajustar tu pedido.';
            }
    }
} else {
    switch ($estado) {
        case 'pagado':
            $titulo = '¡Gracias' . ($nombre !== '' ? ', ' . $nombre : '') . '! Tu pago quedó aprobado';
            $texto = 'Recibimos tu pago' . ($pedido['meses'] > 1 ? ' a ' . $pedido['meses'] . ' meses' : '') . '. Escríbenos por WhatsApp con tu número de pedido para acordar la entrega.';
            $wa_texto .= "Ya pagué con tarjeta mi pedido {$pedido['id']}. ¿Cómo quedamos para la entrega?";
            break;
        case 'revision':
            $titulo = 'Tu pago está en revisión';
            $texto = 'Mercado Pago está revisando tu pago. Normalmente tarda unos minutos. No tienes que volver a pagar: toca “Actualizar” en unos minutos o escríbenos por WhatsApp con tu número de pedido.';
            $wa_texto .= "Mi pago del pedido {$pedido['id']} quedó en revisión.";
            break;
        case 'rechazado':
            $titulo = 'El pago no se completó';
            $texto = 'Mercado Pago no aprobó el pago y no se hizo ningún cargo. Puedes intentar con otra tarjeta desde tu carrito, o pagar por transferencia.';
            $wa_texto .= "Intenté pagar el pedido {$pedido['id']} con tarjeta y no pasó. ¿Me ayudan?";
            break;
        case 'cancelado':
            $titulo = 'Este pago se canceló';
            $texto = 'No se hizo ningún cargo. Si quieres tus productos, vuelve a intentarlo desde tu carrito o paga por transferencia.';
            $wa_texto .= "Tengo una duda sobre mi pedido {$pedido['id']}.";
            break;
        case 'reembolsado':
            // Devoluciones y reembolsos: solo se les pide escribir por WhatsApp (así lo pidió la dueña).
            $titulo = 'Escríbenos sobre este pedido';
            $texto = 'Para cualquier duda sobre este pedido, escríbenos por WhatsApp con tu número de pedido.';
            $wa_texto .= "Tengo una duda sobre mi pedido {$pedido['id']}.";
            break;
        default:
            $titulo = 'Todavía no vemos tu pago';
            $texto = 'Si ya pagaste, espera un momento y toca “Actualizar”. Si no terminaste de pagar, puedes intentarlo otra vez desde tu carrito o pagar por transferencia.';
            $wa_texto .= "Tengo una duda sobre mi pedido {$pedido['id']}.";
    }
}
// Recién hecho por transferencia: WhatsApp se abre solo con el pedido listo (una vez; el botón se queda por si acaso).
$auto_wa = $transferencia && $estado === 'espera' && $nuevo && !$todas_vendidas;
$piezas = array_sum(array_map(fn($it) => (int) $it['cantidad'], $pedido['items']));
$con_foto = pedido_collage($pedido) !== null;
$aqui = 'pedido.php?' . http_build_query(['id' => $pedido['id'], 'k' => $pedido['clave']]);

cabecera([
    'titulo' => 'Pedido ' . $pedido['id'] . ' — ' . TIENDA_NOMBRE,
    'descripcion' => $piezas . ($piezas === 1 ? ' pieza' : ' piezas') . ' · Total ' . dinero($pedido['total']) . ' · '
        . implode(', ', array_map(fn($it) => $it['nombre'] . ($it['talla'] !== '' ? ' (talla ' . $it['talla'] . ')' : ''), array_slice($pedido['items'], 0, 4)))
        . (count($pedido['items']) > 4 ? ' y más' : ''),
    'imagen' => $con_foto ? 'pedido-foto.php?' . http_build_query(['id' => $pedido['id'], 'k' => $pedido['clave']]) : null,
    'imagen_tam' => [1200, 630],
]);
?>
  <main id="contenido" class="container pedido-pagina"<?= $estado === 'pagado' && !$transferencia ? ' data-pedido-pagado="' . h($pedido['id']) . '"' : '' ?>>
    <div class="pedido-estado is-<?= h($estado) ?>">
      <p class="eyebrow"><?= $transferencia ? 'Pedido por transferencia' : 'Pedido con tarjeta' ?></p>
      <p class="pedido-numero"><span>Tu número de pedido</span><strong><?= h($pedido['id']) ?></strong></p>
      <h1><?= h($titulo) ?></h1>
      <p><?= h($texto) ?></p>
      <?php if ($ojo !== ''): ?><p class="pedido-ojo"><?= h($ojo) ?></p><?php endif; ?>
      <?php if (!empty($pedido['nota']) && $estado === 'pagado' && strpos($pedido['nota'], 'Ojo') === 0): ?>
        <p class="pedido-ojo">Escríbenos por WhatsApp con tu número de pedido: hay que confirmar una de las piezas.</p>
      <?php endif; ?>
      <div class="hero-ctas">
        <a class="btn btn-primary" href="https://wa.me/" data-wa="<?= h($wa_texto) ?>"<?= $auto_wa ? ' data-wa-auto="' . h($pedido['id']) . '"' : '' ?>><?= icono('wa', 'ico ico-fill') ?> <?= h($wa_boton) ?></a>
        <?php if (!$transferencia && in_array($estado, ['creado', 'revision'], true)): ?>
          <a class="btn btn-ghost" href="<?= h($aqui) ?>"><?= icono('reset') ?> Actualizar</a>
        <?php elseif (!$transferencia && in_array($estado, ['rechazado', 'cancelado'], true)): ?>
          <button class="btn btn-ghost" type="button" data-cart-open><?= icono('card') ?> Intentar de nuevo</button>
        <?php else: ?>
          <a class="btn btn-ghost" href="catalogo.php">Seguir viendo la tienda</a>
        <?php endif; ?>
      </div>
      <?php if ($auto_wa): ?>
        <p class="pedido-nota pedido-abriendo" data-wa-abriendo hidden>Abriendo WhatsApp con tu pedido… Si no se abre, toca el botón de arriba.</p>
      <?php endif; ?>
      <?php if ($transferencia && $estado === 'espera' && !$todas_vendidas): ?>
        <p class="pedido-nota">El mensaje ya va listo con tu número de pedido, tus productos y el enlace a esta página con las fotos. Solo toca enviar.</p>
      <?php endif; ?>
      <?php if (admin_visitante()): ?>
        <p class="pedido-duena"><a href="admin/pedidos.php?ver=todos#<?= h($pedido['id']) ?>">Ver este pedido en el panel →</a></p>
      <?php endif; ?>
    </div>

    <section class="pedido-resumen" aria-labelledby="resumen-titulo">
      <h2 id="resumen-titulo">Tu pedido</h2>
      <ul class="pedido-lista">
        <?php foreach ($pedido['items'] as $it):
          $foto_ok = (string) ($it['foto'] ?? '') !== '' && foto_ruta_segura((string) $it['foto']) !== null; ?>
          <li>
            <?php if ($foto_ok): ?><img class="pedido-foto" src="<?= h($it['foto']) ?>" width="72" height="90" alt="" decoding="async"><?php else: ?><span class="pedido-foto pedido-foto-vacia" aria-hidden="true"></span><?php endif; ?>
            <span class="pedido-item-txt"><?= h($it['nombre']) ?>
              <small><?= $it['talla'] !== '' ? 'Talla ' . h($it['talla']) . ' · ' : '' ?><?= (int) $it['cantidad'] ?> × <?= dinero($it['precio']) ?></small>
              <?php if (isset($vendidas[$it['id']])): ?><small class="pedido-vendida">Ya se vendió</small><?php endif; ?></span>
            <strong><?= dinero($it['precio'] * $it['cantidad']) ?></strong>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="pedido-total"><span><?= $transferencia && $estado !== 'pagado' ? ($vendidas ? 'Total del pedido' : 'Total a pagar') : 'Total' ?></span><strong><?= dinero($pedido['total']) ?></strong></p>
      <p class="pedido-nota">Guarda esta página o tu número de pedido: <strong><?= h($pedido['id']) ?></strong>.
        <?= $transferencia ? 'Los datos para transferir solo te los damos por WhatsApp, desde el número de la tienda.' : 'El pago se hace en la página segura de Mercado Pago; la tienda nunca ve los datos de tu tarjeta.' ?></p>
    </section>
  </main>
<?php
pie();
