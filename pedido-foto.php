<?php
/* MJ Shopping Time — la imagen de un pedido (las fotos de lo que se pidió).
   WhatsApp la enseña cuando alguien manda el enlace del pedido. Solo se abre con el número y la clave. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require_once __DIR__ . '/inc/pedidos.php';
require_once __DIR__ . '/inc/pedido-fotos.php';

header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');

$id = param('id');
$k = param('k');
$pedido = preg_match('/^MJ-\d{4}-[A-Z0-9]{6}$/', $id) ? pedido_buscar($id) : null;
$archivo = ($pedido && preg_match('/^[a-f0-9]{32}$/', $k) && hash_equals((string) $pedido['clave'], $k)) ? pedido_collage($pedido) : null;
if (!$archivo) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No encontrada.';
    exit;
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($archivo));
header('Cache-Control: private, max-age=86400');
readfile($archivo);
