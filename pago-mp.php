<?php
/* MJ Shopping Time — aviso de Mercado Pago cuando cambia un cobro (evento "Order").
   Esta dirección se pone una vez en Mercado Pago: Tus integraciones → la aplicación → Webhooks → Producción.
   No se cree nada de lo que llega: solo se toma el número del cobro y se pregunta a Mercado Pago
   (con la clave de la tienda) cómo está. Así nadie puede marcar un pedido como pagado desde fuera. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require_once __DIR__ . '/inc/mercadopago.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
$cuerpo = json_decode((string) file_get_contents('php://input', false, null, 0, 20000), true);
$cuerpo = is_array($cuerpo) ? $cuerpo : [];
// El número viene en el cuerpo (data.id) y también en la dirección (?data.id=…, que PHP lee como data_id).
$orden = $cuerpo['data']['id'] ?? ($_GET['data_id'] ?? ($_GET['id'] ?? ''));
$orden = is_scalar($orden) ? (string) $orden : '';

if (mp_es_orden($orden) && (string) (ajustes()['mp_token'] ?? '') !== '' && limite_conexion('avisomp', 120, 600)) {
    $r = mp_llamar('GET', 'v1/orders/' . $orden);
    if ($r['http'] === 0 || $r['http'] >= 500) {
        // Mercado Pago no contestó: se le pide que repita el aviso más tarde.
        http_response_code(503);
        exit;
    }
    if ($r['http'] === 200) mp_aplicar_orden($r['datos'], null);
}
// Siempre "recibido" para que Mercado Pago no repita el aviso sin fin.
http_response_code(200);
echo 'ok';
