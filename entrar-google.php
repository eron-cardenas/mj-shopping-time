<?php
/* MJ Shopping Time — Entrar con Google.
   1) Sin respuesta de Google: manda a la clienta a la página de Google, con un código de un solo uso guardado en este aparato.
   2) Google la regresa aquí: la tienda le pregunta directo a Google quién es (con la clave secreta, que nunca sale del
      servidor), revisa que la respuesta sea para esta tienda y que Google haya confirmado su correo, y abre su sesión. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require_once __DIR__ . '/inc/clientes.php';
require_once __DIR__ . '/inc/pedidos.php'; // límite de intentos

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

const GOOGLE_VOLVER = ['cuenta' => 'cuenta.php', 'compras' => 'compras.php'];

function google_ir(string $url): void
{
    header('Location: ' . $url, true, 303);
    exit;
}

/** Cambia el código que dio Google por los datos de la clienta. null si algo no cuadra. */
function google_datos(string $code, string $id, string $secreto): ?array
{
    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'code' => $code, 'client_id' => $id, 'client_secret' => $secreto,
            'redirect_uri' => google_regreso(), 'grant_type' => 'authorization_code',
        ]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 15,
    ]);
    $res = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($http !== 200 || !is_string($res)) return null;
    $d = json_decode($res, true);
    $partes = explode('.', is_array($d) ? (string) ($d['id_token'] ?? '') : '');
    if (count($partes) !== 3) return null;
    $datos = json_decode((string) base64_decode(strtr($partes[1], '-_', '+/')), true);
    return is_array($datos) ? $datos : null;
}

$a = ajustes();
$id_cliente = (string) ($a['google_id'] ?? '');
$secreto = (string) ($a['google_secreto'] ?? '');
if (!google_listo()) google_ir('cuenta.php?google=apagado');

/* ---------- 1) Ir a Google ---------- */
if (!isset($_GET['code']) && !isset($_GET['error'])) {
    $volver = param('volver');
    if (!isset(GOOGLE_VOLVER[$volver])) $volver = 'cuenta';
    if (cliente_actual()) google_ir(GOOGLE_VOLVER[$volver]);
    // Si abrió la tienda con otra dirección (por ejemplo con "www"), primero se pasa a la principal,
    // que es la que conoce Google.
    $principal = (string) parse_url(google_regreso(), PHP_URL_HOST) . (parse_url(google_regreso(), PHP_URL_PORT) ? ':' . parse_url(google_regreso(), PHP_URL_PORT) : '');
    if ($principal !== host_actual()) google_ir(google_regreso() . '?volver=' . $volver);
    if (!limite_conexion('google', 20, 600)) google_ir('cuenta.php?google=muchos');
    $estado = bin2hex(random_bytes(16));
    $nonce = bin2hex(random_bytes(16));
    cliente_poner_cookie(GOOGLE_COOKIE, $estado . '.' . $nonce . '.' . $volver, time() + 600, 'Lax');
    google_ir('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => $id_cliente,
        'redirect_uri' => google_regreso(),
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => $estado,
        'nonce' => $nonce,
        'prompt' => 'select_account',
    ]));
}

/* ---------- 2) Regreso de Google ---------- */
$guardado = (string) ($_COOKIE[GOOGLE_COOKIE] ?? '');
cliente_poner_cookie(GOOGLE_COOKIE, '', time() - 3600);
$state = is_string($_GET['state'] ?? null) ? $_GET['state'] : '';
if (!preg_match('/^([a-f0-9]{32})\.([a-f0-9]{32})\.([a-z]{1,12})$/', $guardado, $m) || !hash_equals($m[1], $state)) {
    google_ir('cuenta.php?google=error');
}
$volver = isset(GOOGLE_VOLVER[$m[3]]) ? $m[3] : 'cuenta';
if (isset($_GET['error'])) google_ir('cuenta.php?google=cancelado');
$code = is_string($_GET['code'] ?? null) ? $_GET['code'] : '';
if ($code === '' || strlen($code) > 2048) google_ir('cuenta.php?google=error');
if (!limite_conexion('google', 20, 600)) google_ir('cuenta.php?google=muchos');

$d = google_datos($code, $id_cliente, $secreto);
$verificado = $d && (($d['email_verified'] ?? false) === true || ($d['email_verified'] ?? '') === 'true');
$sub = $d ? (string) ($d['sub'] ?? '') : '';
$correo = $d ? cliente_limpiar_correo((string) ($d['email'] ?? '')) : '';
$valido = $d
    && in_array((string) ($d['iss'] ?? ''), ['accounts.google.com', 'https://accounts.google.com'], true)
    && (string) ($d['aud'] ?? '') === $id_cliente
    && (int) ($d['exp'] ?? 0) > time()
    && hash_equals($m[2], (string) ($d['nonce'] ?? ''))
    && $verificado
    && preg_match('/^\d{5,40}$/', $sub)
    && $correo !== '';
if (!$valido) google_ir('cuenta.php?google=error');

$nombre = cliente_limpiar_nombre((string) ($d['name'] ?? ''));
if (mb_strlen($nombre) < 2) $nombre = cliente_limpiar_nombre(ucfirst(explode('@', $correo)[0]));
$r = cliente_con_google($sub, $correo, $nombre);
if (!$r) google_ir('cuenta.php?google=error');
[$cuenta, $que] = $r;
cliente_iniciar($cuenta);
if ($que === 'nueva') google_ir(($volver === 'compras' ? 'compras.php' : 'cuenta.php') . '?listo=bienvenida');
if ($que === 'conectada') google_ir('cuenta.php?listo=google-conectada');
google_ir(GOOGLE_VOLVER[$volver]);
