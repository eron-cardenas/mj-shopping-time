<?php
/**
 * Mapa de la tienda para los buscadores (se abre como /sitemap.xml).
 * Lleva la portada, la tienda completa, cada sección con productos y cada producto a la venta,
 * así Google encuentra todo sin tener que ir de enlace en enlace. Se arma solo: al subir o
 * esconder un producto desde el panel, el mapa cambia a la vez.
 */
require __DIR__ . '/inc/app.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: no-cache');

$hoy = date('Y-m-d');
$fecha = function ($p) use ($hoy) {
    $t = strtotime((string) ($p['actualizado'] ?? $p['creado'] ?? ''));
    return $t ? date('Y-m-d', $t) : $hoy;
};
$urls = [
    ['', 'daily', '1.0', $hoy],
    ['catalogo.php', 'daily', '0.9', $hoy],
];
foreach (conteo_secciones() as $cat => $n) {
    if ($n > 0) $urls[] = [url_catalogo(['cat' => $cat]), 'weekly', '0.7', $hoy];
}
foreach (productos_visibles() as $p) {
    $urls[] = [url_producto($p), 'weekly', '0.8', $fecha($p)];
}
$urls[] = ['privacidad.php', 'yearly', '0.2', null];

echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
foreach ($urls as [$ruta, $cada, $prioridad, $cambio]) {
    echo '  <url><loc>', htmlspecialchars(url_absoluta($ruta), ENT_XML1 | ENT_QUOTES, 'UTF-8'), '</loc>',
        $cambio ? '<lastmod>' . $cambio . '</lastmod>' : '',
        '<changefreq>', $cada, '</changefreq><priority>', $prioridad, '</priority></url>', "\n";
}
echo '</urlset>', "\n";
