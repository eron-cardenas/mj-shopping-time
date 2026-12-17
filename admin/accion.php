<?php
/* Acciones rápidas del panel: mostrar, ocultar, marcar una venta y borrar productos. */
declare(strict_types=1);
require __DIR__ . '/_base.php';
require dirname(__DIR__) . '/inc/imagenes.php';
requiere_sesion();

$volver = post_str('volver', 300);
if (!preg_match('#^index\.php(\?[A-Za-z0-9_=&%.+\-]*)?$#', $volver)) $volver = 'index.php';

if (!verificar_envio()) {
    aviso('La página se quedó abierta mucho tiempo. Vuelve a intentarlo.', 'error');
    ir($volver);
}

$id = post_str('id', 80);
$accion = post_str('accion', 20);
$lista = todos_los_productos();
$pos = null;
foreach ($lista as $i => $p) {
    if (($p['id'] ?? '') === $id) { $pos = $i; break; }
}
if ($pos === null) {
    aviso('Ese producto ya no existe.', 'error');
    ir($volver);
}
$nombre = $lista[$pos]['nombre'];

if ($accion === 'mostrar' || $accion === 'ocultar') {
    $lista[$pos]['visible'] = $accion === 'mostrar';
    if (guardar_productos($lista)) {
        aviso($accion === 'mostrar' ? "“{$nombre}” ya se ve en la tienda." : "“{$nombre}” quedó oculto. No se borró: puedes mostrarlo cuando quieras.");
    } else {
        aviso('No se pudo guardar el cambio. Intenta de nuevo.', 'error');
    }
    ir($volver);
}

if ($accion === 'vendida') {
    // Venta por WhatsApp o en persona: resta una pieza. En 0 el producto deja de verse en la tienda.
    $quedan = max(0, piezas($lista[$pos]) - 1);
    $lista[$pos]['piezas'] = $quedan;
    if (guardar_productos($lista)) {
        aviso($quedan === 0
            ? "Listo. “{$nombre}” se agotó y ya no aparece en la tienda. Si te llegan más, cambia las piezas en Editar."
            : "Listo. De “{$nombre}” quedan {$quedan} pieza" . ($quedan === 1 ? '' : 's') . '.');
    } else {
        aviso('No se pudo guardar el cambio. Intenta de nuevo.', 'error');
    }
    ir($volver);
}

if ($accion === 'borrar') {
    $fotos = $lista[$pos]['fotos'] ?? [];
    array_splice($lista, $pos, 1);
    if (!guardar_productos($lista)) {
        aviso('No se pudo borrar. Intenta de nuevo.', 'error');
        ir($volver);
    }
    // Las fotos solo se borran si ningún otro producto las usa.
    $en_uso = [];
    foreach ($lista as $p) foreach ($p['fotos'] ?? [] as $f) $en_uso[$f['sm'] ?? ''] = true;
    foreach ($fotos as $f) {
        if (is_array($f) && empty($en_uso[$f['sm'] ?? ''])) mimi_borrar_foto(MIMI_RAIZ, $f);
    }
    aviso("Se borró “{$nombre}”.");
    ir('index.php');
}

ir($volver);
