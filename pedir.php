<?php
/* MJ Shopping Time — pedido para pagar por transferencia.
   Recibe el carrito (JSON), lo revisa contra la tienda (inc/carrito-servidor.php), guarda el pedido con su número
   y regresa la dirección de la página del pedido (con fotos y el botón para mandarlo por WhatsApp).
   Después de contestar, le manda a la dueña el aviso por correo con las fotos (y a la clienta con cuenta, su confirmación). */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require_once __DIR__ . '/inc/pedidos.php';
require_once __DIR__ . '/inc/carrito-servidor.php';
carrito_cabeceras();

$c = carrito_leer_peticion();

/* Pedidos grandes: por WhatsApp, para que nadie pida "toda la tienda" de un jalón. */
if (array_sum(array_column($c['items'], 'cantidad')) > PIEZAS_POR_PEDIDO) {
    fallo('Por la página puedes pedir hasta ' . PIEZAS_POR_PEDIDO . ' piezas en un pedido. Para un pedido más grande escríbenos por WhatsApp y con gusto te ayudamos.', 409);
}

/* La misma persona (mismo navegador o misma cuenta) no hace dos veces el mismo pedido ni pide dos veces la última pieza. */
$huella = pedido_huella($c['navegador']);
$repetido = pedido_repetido($c['items'], $huella, (string) ($c['cliente']['id'] ?? ''));
if (isset($repetido['igual'])) {
    responder(['ok' => true, 'pedido' => $repetido['igual']['id'], 'url' => pedido_url($repetido['igual'], false) . '&repetido=1']);
}
if (isset($repetido['choca'])) {
    responder(['ok' => false, 'url' => pedido_url($repetido['choca'], false),
        'error' => 'Ya pediste “' . $repetido['producto'] . '” en tu pedido ' . $repetido['choca']['id'] . ' y no hay más piezas. Mándanos ese pedido por WhatsApp para terminar; si quieres cambiar algo, escríbenos.'], 409);
}

/* Límite: nadie puede llenar la tienda (ni el correo de la dueña) de pedidos. */
if (!limite_conexion('pedir', 6, 600)) {
    fallo('Hiciste muchos pedidos seguidos. Espera unos minutos o escríbenos por WhatsApp.', 429);
}
if (!limite_conexion('pedirdia', PEDIDOS_POR_DIA, 86400)) {
    fallo('Ya hiciste muchos pedidos hoy. Si quieres pedir algo más, escríbenos por WhatsApp y con gusto te ayudamos.', 429);
}

$pedido = pedido_crear(['nombre' => $c['nombre'], 'telefono' => $c['telefono'], 'items' => $c['items'], 'total' => $c['total'],
    'cuenta' => $c['cliente']['id'] ?? '', 'correo' => $c['cliente']['correo'] ?? '', 'pago' => 'transferencia', 'navegador' => $huella]);
if (!$pedido) fallo('No se pudo guardar tu pedido. Intenta de nuevo en un momento o escríbenos por WhatsApp.', 500);

responder_y_seguir(['ok' => true, 'pedido' => $pedido['id'], 'url' => pedido_url($pedido, false) . '&nuevo=1']);

/* Ya contestamos: ahora, con calma, la imagen para WhatsApp y los correos. */
pedido_collage($pedido);
// Si de pronto llegan muchísimos pedidos juntos, se siguen guardando en el panel pero ya no sale
// un correo por cada uno: así nadie puede llenar de correos a la dueña (ni a otra persona).
if (!limite_tienda('correospedidos', CORREOS_PEDIDOS_POR_HORA, 3600)) {
    pedido_cambiar($pedido['id'], ['aviso_correo' => 'pausado']);
    exit;
}
require_once __DIR__ . '/inc/correo.php';
$r = correo_avisar_venta($pedido);
if ($r !== 'sin-correo') pedido_cambiar($pedido['id'], ['aviso_correo' => $r === '' ? 'enviado' : 'fallo']);
// Si compró con su cuenta abierta, le llega su confirmación a su correo.
if ($pedido['correo'] !== '') correo_confirmar_a_clienta($pedido['id']);
