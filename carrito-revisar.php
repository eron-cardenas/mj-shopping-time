<?php
/* MJ Shopping Time — pone al día el carrito: precio de hoy y piezas que quedan de lo que la clienta tiene guardado.
   Solo lee la tienda (no guarda nada). Lo que ya se vendió o ya no está a la venta no viene en la respuesta,
   y el carrito lo quita solo con un aviso. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require_once __DIR__ . '/inc/carrito-servidor.php';
carrito_cabeceras();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    fallo('Esta dirección solo se usa desde el carrito de la tienda.', 405);
}
$ids = array_slice(array_values(array_unique(array_filter(
    explode(',', substr((string) ($_GET['ids'] ?? ''), 0, 4000)),
    fn($x) => preg_match('/^[a-z0-9-]{1,120}$/', $x) === 1
))), 0, 30);

$productos = [];
foreach ($ids as $id) {
    $p = buscar_producto($id);
    if ($p && (float) $p['precio'] > 0) $productos[$id] = ['precio' => (float) $p['precio'], 'piezas' => piezas($p)];
}
responder(['ok' => true, 'productos' => (object) $productos]);
