<?php
/* MJ Shopping Time — empieza un pago con tarjeta.
   Recibe el carrito del navegador (JSON), lo revisa contra la tienda (inc/carrito-servidor.php),
   guarda el pedido y pide a Mercado Pago la página de pago. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require_once __DIR__ . '/inc/mercadopago.php';

require_once __DIR__ . '/inc/carrito-servidor.php';
carrito_cabeceras();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    fallo('Esta dirección solo se usa desde el carrito de la tienda.', 405);
}
if (!mp_activo()) {
    fallo('El pago con tarjeta no está disponible por ahora. Toca “De contado o transferencia por WhatsApp” y te ayudamos.', 503);
}
$c = carrito_leer_peticion();
$nombre = $c['nombre'];
$tel = $c['telefono'];
$yo = $c['cliente'];
$items = $c['items'];
$total = $c['total'];

/* ---------- La tarjeta es solo para meses sin intereses: compra mínima ---------- */
if (!mp_alcanza((float) $total)) {
    fallo('Para pagar a ' . mp_meses() . ' meses sin intereses tu compra debe ser de ' . dinero(mp_minimo()) . ' o más (te faltan '
        . mp_pesos(mp_minimo() - (float) $total) . '). De contado, toca “De contado o transferencia por WhatsApp”.', 400);
}

/* ---------- Límite: nadie puede llenar la tienda de pedidos ---------- */
if (!limite_conexion('pagar', 8, 600)) {
    fallo('Hiciste muchos intentos seguidos. Espera unos minutos o paga por transferencia.', 429);
}
if (!limite_conexion('pagardia', PEDIDOS_POR_DIA * 2, 86400)) {
    fallo('Ya hiciste muchos intentos hoy. Si quieres pedir algo más, escríbenos por WhatsApp y con gusto te ayudamos.', 429);
}

/* ---------- Guardar el pedido y pedir la página de pago ---------- */
$pedido = pedido_crear(['nombre' => $nombre, 'telefono' => $tel, 'items' => $items, 'total' => round($total, 2),
    'cuenta' => $yo['id'] ?? '', 'correo' => $yo['correo'] ?? '', 'pago' => 'tarjeta']);
if (!$pedido) fallo('No se pudo guardar tu pedido. Intenta de nuevo en un momento.', 500);
$url = mp_crear_cobro($pedido);
if ($url === '') {
    pedido_cambiar($pedido['id'], ['estado' => 'cancelado', 'nota' => 'No se pudo abrir el pago en Mercado Pago.']);
    fallo('No se pudo abrir el pago con Mercado Pago en este momento. Intenta de nuevo o paga por transferencia.', 502);
}
responder(['ok' => true, 'url' => $url, 'pedido' => $pedido['id']]);
