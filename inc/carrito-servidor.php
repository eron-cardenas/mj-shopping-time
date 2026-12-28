<?php
/* MJ Shopping Time — revisa un carrito que manda el navegador (para pagar con tarjeta o por transferencia).
   Precio, talla y piezas salen siempre de la tienda, nunca del navegador. */
declare(strict_types=1);

const CARRITO_MAX_CUERPO = 12000;

function responder(array $datos, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function fallo(string $mensaje, int $codigo, string $campo = ''): void
{
    responder(['ok' => false, 'error' => $mensaje] + ($campo !== '' ? ['campo' => $campo] : []), $codigo);
}

/** Cabeceras de una respuesta JSON que no se guarda en ningún lado. */
function carrito_cabeceras(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
}

/**
 * Lee la petición del carrito: solo POST con JSON, desde la misma tienda.
 * Regresa ['nombre', 'telefono', 'cliente' (o null), 'items', 'total'] o contesta con el error y termina.
 */
function carrito_leer_peticion(): array
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        fallo('Esta dirección solo se usa desde el carrito de la tienda.', 405);
    }
    if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0) {
        fallo('No pude leer tu carrito. Recarga la página e intenta de nuevo.', 415);
    }
    $origen = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $sitio = (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
    if (($origen !== '' && parse_url($origen, PHP_URL_HOST) . (parse_url($origen, PHP_URL_PORT) ? ':' . parse_url($origen, PHP_URL_PORT) : '') !== $host)
        || ($sitio !== '' && $sitio !== 'same-origin')) {
        fallo('Los pedidos solo se hacen desde la página de la tienda.', 403);
    }
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > CARRITO_MAX_CUERPO) fallo('Tu carrito es demasiado grande. Escríbenos por WhatsApp y te ayudamos.', 413);
    $crudo = (string) file_get_contents('php://input', false, null, 0, CARRITO_MAX_CUERPO + 1);
    if (strlen($crudo) > CARRITO_MAX_CUERPO) fallo('Tu carrito es demasiado grande. Escríbenos por WhatsApp y te ayudamos.', 413);
    $entrada = json_decode($crudo, true);
    if (!is_array($entrada) || !is_array($entrada['carrito'] ?? null)) {
        fallo('No pude leer tu carrito. Recarga la página e intenta de nuevo.', 400);
    }
    $txt = fn($v): string => is_string($v) || is_int($v) ? (string) $v : ''; // lo que no sea texto (listas y cosas raras) no cuenta
    /* Trampa para programas automáticos: un espacio escondido del carrito que una persona nunca ve ni llena. */
    if (trim($txt($entrada['sitio'] ?? '')) !== '' || is_array($entrada['sitio'] ?? '')) {
        fallo('No se pudo registrar tu pedido. Recarga la página e intenta de nuevo, o escríbenos por WhatsApp.', 400);
    }

    /* Datos de quien compra (el nombre es opcional). */
    $nombre = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F<>]/u', '', $txt($entrada['nombre'] ?? '')) ?? '') ?? '');
    $nombre = mb_substr($nombre, 0, 60);
    if (mb_strlen($nombre) < 2) $nombre = '';
    $tel = preg_replace('/\D/', '', $txt($entrada['telefono'] ?? '')) ?? '';
    if (strlen($tel) === 13 && strncmp($tel, '521', 3) === 0) $tel = substr($tel, 3);
    if (strlen($tel) === 12 && strncmp($tel, '52', 2) === 0) $tel = substr($tel, 2);
    if (strlen($tel) !== 10) $tel = '';
    // Con sesión abierta, el pedido queda en su cuenta y se usan sus datos si no escribió otros.
    require_once __DIR__ . '/clientes.php';
    $yo = cliente_actual();
    if ($yo) {
        if ($nombre === '') $nombre = (string) $yo['nombre'];
        if ($tel === '') $tel = (string) $yo['whatsapp'];
    }

    /* Cada producto, revisado contra la tienda. */
    $items = [];
    $total = 0.0;
    $por_producto = [];
    foreach (array_slice($entrada['carrito'], 0, 30) as $c) {
        if (!is_array($c)) continue;
        $p = buscar_producto($txt($c['id'] ?? ''));
        if (!$p || (float) $p['precio'] <= 0) {
            $antes = buscar_producto($txt($c['id'] ?? ''), true);
            fallo($antes ? '“' . $antes['nombre'] . '” ya se vendió o ya no está a la venta. Quítalo de tu carrito e intenta de nuevo.'
                : 'Uno de los productos de tu carrito ya no está disponible. Quítalo e intenta de nuevo.', 409);
        }
        $cantidad = (int) $txt($c['cantidad'] ?? 0);
        if ($cantidad < 1 || $cantidad > 99) fallo('Revisa las cantidades de tu carrito.', 400);
        $talla = '';
        if (!empty($p['tallas'])) {
            $talla = preg_replace('/^Talla\s+/u', '', $txt($c['talla'] ?? '')) ?? '';
            if (!in_array($talla, $p['tallas'], true)) fallo('Falta elegir la talla de “' . $p['nombre'] . '”. Quítalo del carrito y agrégalo de nuevo con tu talla.', 409);
        }
        $por_producto[$p['id']] = ($por_producto[$p['id']] ?? 0) + $cantidad;
        if ($por_producto[$p['id']] > piezas($p)) {
            $n = piezas($p);
            fallo('De “' . $p['nombre'] . '” solo ' . ($n === 1 ? 'queda 1 pieza' : 'quedan ' . $n . ' piezas') . '. Ajusta tu carrito e intenta de nuevo.', 409);
        }
        $items[] = [
            'id' => $p['id'],
            'nombre' => $p['nombre'],
            'talla' => $talla,
            'cantidad' => $cantidad,
            'precio' => (float) $p['precio'],
            'foto' => (string) ($p['fotos'][0]['sm'] ?? ''),
        ];
        $total += $cantidad * (float) $p['precio'];
    }
    if (!$items) fallo('Tu carrito está vacío.', 400);
    $navegador = $txt($entrada['navegador'] ?? '');
    return ['nombre' => $nombre, 'telefono' => $tel, 'cliente' => $yo, 'items' => $items, 'total' => round($total, 2),
        'navegador' => preg_match('/^[a-f0-9]{32}$/', $navegador) ? $navegador : ''];
}

/**
 * Manda ya la respuesta a quien compra y sigue trabajando por detrás (por ejemplo, mandando el correo),
 * para que no tenga que esperar. Si el servidor no sabe hacerlo, simplemente espera un poco más.
 */
function responder_y_seguir(array $datos): void
{
    ignore_user_abort(true);
    $json = json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    header('Content-Length: ' . strlen((string) $json));
    header('Connection: close');
    echo $json;
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); return; }
    if (function_exists('litespeed_finish_request')) { litespeed_finish_request(); return; }
    while (ob_get_level() > 0) @ob_end_flush();
    flush();
}
