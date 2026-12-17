<?php
/* MJ Shopping Time — base del panel de la dueña: sesión, seguridad y plantilla. */
declare(strict_types=1);
require dirname(__DIR__) . '/inc/app.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: frame-ancestors 'none'");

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
    return !empty($_SESSION['cuenta']) && (time() - (int) ($_SESSION['ultimo'] ?? 0)) < 8 * 3600
        && buscar_cuenta((string) $_SESSION['cuenta']) !== null;
}
/** La cuenta con la que se entró al panel. */
function cuenta_actual(): ?array
{
    return empty($_SESSION['cuenta']) ? null : buscar_cuenta((string) $_SESSION['cuenta']);
}
function requiere_sesion(): void
{
    if (!sesion_iniciada()) {
        header('Location: entrar.php');
        exit;
    }
    $_SESSION['ultimo'] = time();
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
/* ---------- Límite de intentos al entrar (5 cada 15 minutos por conexión) ---------- */
const MIMI_INTENTOS = 5;
const MIMI_VENTANA = 900;
function clave_intento(): string
{
    return hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
}
function intentos_vigentes(): array
{
    $todos = leer_privado('intentos.php', []);
    $ahora = time();
    return array_filter($todos, fn($r) => is_array($r) && ($ahora - (int) ($r[1] ?? 0)) < MIMI_VENTANA);
}
function bloqueado_por_intentos(): int
{
    $r = intentos_vigentes()[clave_intento()] ?? null;
    if (!$r || (int) $r[0] < MIMI_INTENTOS) return 0;
    return max(1, (int) ceil((MIMI_VENTANA - (time() - (int) $r[1])) / 60));
}
function registrar_fallo(): void
{
    $todos = intentos_vigentes();
    $k = clave_intento();
    $r = $todos[$k] ?? [0, time()];
    $todos[$k] = [(int) $r[0] + 1, (int) $r[1]];
    guardar_privado('intentos.php', $todos);
}
function limpiar_fallos(): void
{
    $todos = intentos_vigentes();
    unset($todos[clave_intento()]);
    guardar_privado('intentos.php', $todos);
}
function iniciar_sesion(string $usuario): void
{
    session_regenerate_id(true);
    unset($_SESSION['duena']);
    $_SESSION['cuenta'] = $usuario;
    $_SESSION['ultimo'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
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
