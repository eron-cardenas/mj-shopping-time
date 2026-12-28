<?php
/* MJ Shopping Time — base del panel de la dueña: sesión, seguridad y plantilla. */
declare(strict_types=1);
require dirname(__DIR__) . '/inc/app.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Content-Security-Policy: ' . politica_contenido("'none'"));

ini_set('session.use_strict_mode', '1');
session_name('mimi_panel');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Strict',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

/** ¿La petición viene de esta misma computadora? (para crear la contraseña la primera vez) */
function es_local(): bool
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return in_array($ip, ['127.0.0.1', '::1'], true) && host_local(host_actual());
}
function hay_clave(): bool
{
    return (bool) cuentas();
}
function sesion_iniciada(): bool
{
    return cuenta_de_sesion($_SESSION) !== null;
}
/** La cuenta con la que se entró al panel. */
function cuenta_actual(): ?array
{
    return cuenta_de_sesion($_SESSION);
}
function requiere_sesion(): void
{
    if (!sesion_iniciada()) {
        header('Location: entrar.php');
        exit;
    }
    $_SESSION['ultimo'] = time();
    if (!aparato_conocido()) aparato_recordar(cuenta_actual());
    tienda_anotar_host();
}
function token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function campo_token(): string
{
    return '<input type="hidden" name="token" value="' . h(token()) . '">';
}
/** Rechaza cualquier envío que no venga de un formulario del panel. */
function verificar_envio(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return false;
    $t = $_POST['token'] ?? '';
    return is_string($t) && $t !== '' && hash_equals(token(), $t);
}
/** El envío se pasó del límite de tamaño (PHP descarta todo el formulario). */
function envio_demasiado_grande(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}
/* ---------- Aparatos conocidos ----------
   Al entrar, el navegador guarda una marca firmada que dura medio año. Si alguien intenta adivinar la contraseña
   desde muchas conexiones a la vez, la entrada se detiene para todos MENOS para los aparatos que ya conoce la tienda:
   así la dueña no se queda fuera de su propio panel. Si cambia la contraseña, las marcas viejas dejan de servir. */
const APARATO_COOKIE = 'mimi_aparato';
const APARATO_DIAS = 180;
function aparato_firma(array $c, int $vence): string
{
    return hash_hmac('sha256', 'aparato|' . $vence, (string) $c['hash']);
}
function aparato_conocido(): bool
{
    $v = (string) ($_COOKIE[APARATO_COOKIE] ?? '');
    if (!preg_match('/^(\d{10})\.([a-f0-9]{64})$/', $v, $m) || (int) $m[1] < time()) return false;
    foreach (cuentas() as $c) if (hash_equals(aparato_firma($c, (int) $m[1]), $m[2])) return true;
    return false;
}
function aparato_recordar(array $c): void
{
    $vence = time() + APARATO_DIAS * 86400;
    $p = session_get_cookie_params();
    setcookie(APARATO_COOKIE, $vence . '.' . aparato_firma($c, $vence), ['expires' => $vence, 'path' => $p['path'],
        'httponly' => true, 'samesite' => 'Strict', 'secure' => $p['secure']]);
}
/**
 * Lo que decide a dónde llega el dinero o quién entra al panel (WhatsApp de los pedidos, clave de Mercado Pago, cuentas)
 * pide otra vez la contraseña: si alguien encuentra el panel abierto, no lo puede cambiar. Regresa '' si es correcta.
 */
function confirmar_clave(): string
{
    require_once dirname(__DIR__) . '/inc/pedidos.php';
    if (!limite_conexion('confirmar', 10, 900)) return 'Hubo muchos intentos. Espera unos minutos y vuelve a probar.';
    $yo = cuenta_actual();
    $clave = $_POST['actual'] ?? '';
    return $yo && is_string($clave) && password_verify($clave, (string) $yo['hash']) ? '' : 'La contraseña actual no es correcta.';
}
function campo_confirmar(string $ayuda): string
{
    return '<label class="pf"><span class="pf-label">Tu contraseña del panel</span>'
        . '<input type="password" name="actual" required autocomplete="current-password"><span class="pf-ayuda">' . h($ayuda) . '</span></label>';
}
function iniciar_sesion(string $usuario): void
{
    session_regenerate_id(true);
    unset($_SESSION['duena']);
    $c = buscar_cuenta($usuario);
    $_SESSION['cuenta'] = $usuario;
    $_SESSION['marca'] = $c ? marca_cuenta($c) : '';
    $_SESSION['ultimo'] = time();
    if ($c) aparato_recordar($c);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
const PANEL_CLAVE_MIN = 10; // para contraseñas nuevas; las que ya existen siguen sirviendo
const PANEL_CLAVE_FACIL = 'Esa contraseña es de las que se adivinan primero. Usa otra: por ejemplo, tres palabras que no tengan que ver entre sí y un número.';
function ir(string $url): void
{
    header('Location: ' . $url, true, 303);
    exit;
}

function aviso(string $texto, string $tipo = 'ok'): void
{
    $_SESSION['aviso'] = [$texto, $tipo];
}
function post_str(string $k, int $max = 500): string
{
    $v = $_POST[$k] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

function panel_cabecera(string $titulo, bool $con_menu = true): void
{
    $aviso = $_SESSION['aviso'] ?? null;
    unset($_SESSION['aviso']);
    // Transferencias esperando pago: se ven como numerito junto a "Pedidos".
    $por_cobrar = 0;
    if ($con_menu) {
        require_once dirname(__DIR__) . '/inc/pedidos.php';
        $por_cobrar = count(array_filter(pedidos_todos(), fn($p) => ($p['estado'] ?? '') === 'espera'));
    }
    ?>
<!doctype html>
<html lang="es-MX" data-modo="oscuro">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="color-scheme" content="dark">
  <meta name="theme-color" content="#141012">
  <title><?= h($titulo) ?> — Panel de <?= h(TIENDA_NOMBRE) ?></title>
  <link rel="icon" href="../assets/favicon-64.png?v=<?= v_archivo('assets/favicon-64.png') ?>" type="image/png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500;1,600&family=Inter:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="../styles.css?v=<?= v_archivo('styles.css') ?>">
  <link rel="stylesheet" href="panel.css?v=<?= v_archivo('admin/panel.css') ?>">
  <script defer src="panel.js?v=<?= v_archivo('admin/panel.js') ?>"></script>
</head>
<body class="panel">
  <header class="panel-top">
    <div class="container panel-top-inner">
      <a class="brand panel-brand" href="index.php"><img class="logo" src="../assets/img/logo-oscuro-160.webp?v=<?= v_archivo('assets/img/logo-oscuro-160.webp') ?>" width="40" height="40" alt=""><span>MJ <em>Shopping Time</em></span> <span class="panel-tag">Panel</span></a>
      <?php if ($con_menu): ?>
      <nav class="panel-nav" aria-label="Panel">
        <a href="index.php">Productos</a>
        <a href="pedidos.php">Pedidos<?php if ($por_cobrar): ?> <span class="panel-badge" title="Transferencias por cobrar"><?= $por_cobrar ?></span><?php endif; ?></a>
        <a href="clientes.php">Clientas</a>
        <a href="avisos.php">Avisos</a>
        <a href="editar.php">+ Agregar</a>
        <a href="ajustes.php">Ajustes</a>
        <a href="../index.php">Tienda ↗</a>
        <form method="post" action="salir.php"><?= campo_token() ?><button type="submit" class="link-btn">Salir</button></form>
      </nav>
      <?php endif; ?>
    </div>
  </header>
  <main class="container panel-main" id="contenido">
    <?php if ($aviso): ?>
      <p class="panel-aviso panel-aviso-<?= h($aviso[1]) ?>" role="status"><?= h($aviso[0]) ?></p>
    <?php endif; ?>
<?php
}

function panel_pie(): void
{
    echo "  </main>\n</body>\n</html>\n";
}
