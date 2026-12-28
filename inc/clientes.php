<?php
/* MJ Shopping Time — cuentas de clientes (correo y contraseña, o entrar con Google).
   Se guardan en datos/clientes.php (carpeta privada). Las contraseñas se guardan cifradas: nadie las puede ver,
   ni la dueña. La sesión es una cookie firmada por la tienda que dura 30 días; si alguien cambia su
   contraseña, todas sus sesiones abiertas se cierran. */
declare(strict_types=1);

const CLIENTE_COOKIE = 'mimi_cliente';
const CLIENTE_FORM = 'mimi_form';
const CLIENTE_DIAS = 30;
const CLIENTE_CLAVE_MIN = 8;
const CLIENTE_CLAVE_MAX = 200;

/* ---------- Guardado (con candado, para que dos registros al mismo tiempo no se pisen) ---------- */
function clientes_todos(): array
{
    $d = leer_privado('clientes.php', ['clientes' => []]);
    return is_array($d['clientes'] ?? null) ? array_values(array_filter($d['clientes'], 'is_array')) : [];
}
function clientes_con_candado(callable $fn)
{
    $lock = @fopen(ruta_datos('clientes.lock'), 'c');
    if ($lock) flock($lock, LOCK_EX);
    try {
        $lista = clientes_todos();
        $antes = $lista;
        $r = $fn($lista);
        if ($lista !== $antes && !guardar_privado('clientes.php', ['clientes' => array_values($lista)])) $r = null;
        return $r;
    } finally {
        if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
    }
}
function cliente_buscar(string $id): ?array
{
    foreach (clientes_todos() as $c) if (($c['id'] ?? '') === $id) return $c;
    return null;
}
function cliente_buscar_correo(string $correo): ?array
{
    foreach (clientes_todos() as $c) if (($c['correo'] ?? '') === $correo) return $c;
    return null;
}
function cliente_cambiar(string $id, array $cambios): ?array
{
    return clientes_con_candado(function (array &$lista) use ($id, $cambios) {
        foreach ($lista as $i => $c) {
            if (($c['id'] ?? '') === $id) { $lista[$i] = array_merge($c, $cambios); return $lista[$i]; }
        }
        return null;
    });
}
function cliente_borrar(string $id): bool
{
    return (bool) clientes_con_candado(function (array &$lista) use ($id) {
        $n = count($lista);
        $lista = array_values(array_filter($lista, fn($c) => ($c['id'] ?? '') !== $id));
        return count($lista) < $n;
    });
}
/** Crea la cuenta. Devuelve la cuenta, o '' si el correo ya existe. */
function cliente_crear(string $nombre, string $correo, string $clave)
{
    $nueva = [
        'id' => 'c' . bin2hex(random_bytes(8)),
        'nombre' => $nombre,
        'correo' => $correo,
        'whatsapp' => '',
        'hash' => password_hash($clave, PASSWORD_DEFAULT),
        'ver' => 1,
        'google' => '',
        'reset' => '',
        'reset_vence' => 0,
        'creada' => date('c'),
        'ultima_vez' => date('c'),
    ];
    return clientes_con_candado(function (array &$lista) use ($nueva) {
        foreach ($lista as $c) if (($c['correo'] ?? '') === $nueva['correo']) return '';
        $lista[] = $nueva;
        return $nueva;
    });
}

/* ---------- Revisar lo que escriben ---------- */
function cliente_limpiar_nombre(string $s): string
{
    $s = preg_replace('/[\x00-\x1F\x7F<>]/u', '', $s) ?? '';
    return mb_substr(trim(preg_replace('/\s+/u', ' ', $s) ?? ''), 0, 60);
}
/** Correo en minúsculas y sin espacios; '' si no es un correo válido. */
function cliente_limpiar_correo(string $s): string
{
    $s = mb_strtolower(trim($s));
    return (mb_strlen($s) <= 120 && filter_var($s, FILTER_VALIDATE_EMAIL)) ? $s : '';
}
/** WhatsApp de 10 dígitos ('' si viene vacío o no es válido). */
function cliente_limpiar_whatsapp(string $s): string
{
    $t = preg_replace('/\D/', '', $s) ?? '';
    if (strlen($t) === 13 && strncmp($t, '521', 3) === 0) $t = substr($t, 3);
    if (strlen($t) === 12 && strncmp($t, '52', 2) === 0) $t = substr($t, 2);
    return strlen($t) === 10 ? $t : '';
}
function cliente_clave_valida(string $clave): bool
{
    $n = mb_strlen($clave);
    return $n >= CLIENTE_CLAVE_MIN && $n <= CLIENTE_CLAVE_MAX;
}
const CLIENTE_CLAVE_FACIL = 'Esa contraseña es muy fácil de adivinar. Usa otra: por ejemplo, dos palabras y un número.';
/** Revisa la contraseña sin decir si el correo existe (tarda lo mismo en los dos casos). */
function cliente_revisar_clave(?array $c, string $clave): bool
{
    static $falso = null;
    if (!$c || (string) ($c['hash'] ?? '') === '') {
        $falso ??= password_hash('no-es-una-cuenta', PASSWORD_DEFAULT);
        password_verify($clave, $falso);
        return false;
    }
    return password_verify($clave, (string) $c['hash']);
}

/* ---------- Sesión: cookie firmada ---------- */
function clientes_secreto(): string
{
    $s = (string) (ajustes()['clientes_secreto'] ?? '');
    if (strlen($s) < 64) {
        $s = bin2hex(random_bytes(32));
        guardar_ajustes(['clientes_secreto' => $s]);
    }
    return $s;
}
function cliente_cookie_segura(): bool
{
    return strncmp(url_absoluta(), 'https://', 8) === 0;
}
function cliente_poner_cookie(string $nombre, string $valor, int $vence, string $samesite = 'Lax'): void
{
    if (headers_sent()) return;
    setcookie($nombre, $valor, ['expires' => $vence, 'path' => '/', 'httponly' => true, 'samesite' => $samesite, 'secure' => cliente_cookie_segura()]);
    if ($vence > 0 && $vence < time()) unset($_COOKIE[$nombre]); else $_COOKIE[$nombre] = $valor;
}
function cliente_firma(string $id, int $vence, int $ver): string
{
    return hash_hmac('sha256', $id . '|' . $vence . '|' . $ver, clientes_secreto());
}
/** Abre la sesión de esa cuenta en este aparato. */
function cliente_iniciar(array $c): void
{
    $vence = time() + CLIENTE_DIAS * 86400;
    cliente_poner_cookie(CLIENTE_COOKIE, $c['id'] . '.' . $vence . '.' . cliente_firma($c['id'], $vence, (int) ($c['ver'] ?? 1)), $vence);
    cliente_actual(true);
    cliente_cambiar($c['id'], ['ultima_vez' => date('c')]);
}
function cliente_salir(): void
{
    cliente_poner_cookie(CLIENTE_COOKIE, '', time() - 3600);
    cliente_actual(true);
}
/** La cuenta con la sesión abierta en este aparato (o null). */
function cliente_actual(bool $olvidar = false): ?array
{
    static $yo = false;
    if ($olvidar) { $yo = false; }
    if ($yo !== false) return $yo;
    $yo = null;
    $v = (string) ($_COOKIE[CLIENTE_COOKIE] ?? '');
    if (!preg_match('/^(c[a-f0-9]{16})\.(\d{10})\.([a-f0-9]{64})$/', $v, $m)) return null;
    if ((int) $m[2] < time()) return null;
    $c = cliente_buscar($m[1]);
    if ($c && hash_equals(cliente_firma($c['id'], (int) $m[2], (int) ($c['ver'] ?? 1)), $m[3])) $yo = $c;
    return $yo;
}

/* ---------- Formularios: cada envío trae un código que solo tiene esta página ---------- */
function cliente_form_token(): string
{
    static $t = null;
    if ($t !== null) return $t;
    $t = (string) ($_COOKIE[CLIENTE_FORM] ?? '');
    if (!preg_match('/^[a-f0-9]{48}$/', $t)) {
        $t = bin2hex(random_bytes(24));
        cliente_poner_cookie(CLIENTE_FORM, $t, 0, 'Strict');
    }
    return $t;
}
function cliente_campo_token(): string
{
    return '<input type="hidden" name="token" value="' . h(cliente_form_token()) . '">';
}
function cliente_envio_valido(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return false;
    $t = $_POST['token'] ?? '';
    $c = (string) ($_COOKIE[CLIENTE_FORM] ?? '');
    return is_string($t) && $c !== '' && hash_equals($c, $t);
}

/* ---------- Cambiar contraseña con un enlace (por correo, o el que crea la dueña en el panel) ---------- */
/** Crea un enlace de un solo uso. Devuelve la dirección completa. */
function cliente_enlace_clave(array $c, int $horas): string
{
    $codigo = bin2hex(random_bytes(24));
    cliente_cambiar($c['id'], ['reset' => hash('sha256', $codigo), 'reset_vence' => time() + $horas * 3600]);
    return url_absoluta('cuenta.php?restablecer=' . rawurlencode($c['id'] . '.' . $codigo));
}
/** La cuenta de ese enlace, si sigue vigente. */
function cliente_por_enlace(string $valor): ?array
{
    if (!preg_match('/^(c[a-f0-9]{16})\.([a-f0-9]{48})$/', $valor, $m)) return null;
    $c = cliente_buscar($m[1]);
    if (!$c || (string) ($c['reset'] ?? '') === '' || (int) ($c['reset_vence'] ?? 0) < time()) return null;
    return hash_equals((string) $c['reset'], hash('sha256', $m[2])) ? $c : null;
}
/** Pone la contraseña nueva y cierra las sesiones que hubiera abiertas en otros aparatos. */
function cliente_poner_clave(array $c, string $clave): ?array
{
    return cliente_cambiar($c['id'], ['hash' => password_hash($clave, PASSWORD_DEFAULT), 'ver' => (int) ($c['ver'] ?? 1) + 1, 'reset' => '', 'reset_vence' => 0]);
}

/** Pedidos hechos con la sesión abierta: por transferencia (esperando pago o pagados) y pagados con tarjeta. */
function cliente_pedidos(string $id): array
{
    if (!function_exists('pedidos_todos')) require_once __DIR__ . '/pedidos.php';
    $lista = array_filter(pedidos_todos(), fn($p) => ($p['cuenta'] ?? '') === $id && in_array($p['estado'] ?? '', ['espera', 'pagado', 'revision', 'reembolsado'], true));
    usort($lista, fn($a, $b) => strcmp((string) (($b['pagado_en'] ?? '') ?: $b['creado']), (string) (($a['pagado_en'] ?? '') ?: $a['creado'])));
    return array_values($lista);
}


/** "Mis compras": lo pagado con tarjeta y las transferencias que la tienda ya confirmó (Ya pagó). Lo más nuevo primero. */
function cliente_compras(string $id): array
{
    if (!function_exists('pedidos_todos')) require_once __DIR__ . '/pedidos.php';
    $lista = array_filter(pedidos_todos(), fn($p) => ($p['cuenta'] ?? '') === $id && in_array($p['estado'] ?? '', ['pagado', 'reembolsado'], true));
    usort($lista, fn($a, $b) => strcmp((string) (($b['pagado_en'] ?? '') ?: $b['creado']), (string) (($a['pagado_en'] ?? '') ?: $a['creado'])));
    return array_values($lista);
}

/* ---------- Entrar con Google ----------
   La dueña pega en el panel el "ID de cliente" y el "secreto" que le da Google. La clave secreta nunca sale del servidor. */
const GOOGLE_COOKIE = 'mimi_google';

function google_listo(): bool
{
    $a = ajustes();
    return (string) ($a['google_id'] ?? '') !== '' && (string) ($a['google_secreto'] ?? '') !== '' && function_exists('curl_init');
}
/** La dirección a la que Google regresa a la clienta (la dueña la pega en Google). */
function google_regreso(): string
{
    return url_absoluta('entrar-google.php');
}
/**
 * Con lo que Google confirmó (su número de cuenta de Google, su correo ya verificado y su nombre):
 * entra a su cuenta, o la conecta si ya tenía una con ese correo, o la crea.
 * Devuelve [cuenta, 'nueva' | 'conectada' | ''] o null si no se pudo guardar.
 */
function cliente_con_google(string $sub, string $correo, string $nombre): ?array
{
    return clientes_con_candado(function (array &$lista) use ($sub, $correo, $nombre) {
        foreach ($lista as $c) if (($c['google'] ?? '') === $sub) return [$c, ''];
        foreach ($lista as $i => $c) {
            if (($c['correo'] ?? '') !== $correo) continue;
            // Google confirmó que ese correo es suyo. La contraseña anterior deja de servir y se cierran las
            // sesiones abiertas: así nadie que haya creado la cuenta con un correo ajeno puede seguir entrando.
            $tenia = (string) ($c['hash'] ?? '') !== '';
            $lista[$i] = array_merge($c, ['google' => $sub, 'hash' => '', 'ver' => (int) ($c['ver'] ?? 1) + 1, 'reset' => '', 'reset_vence' => 0]);
            return [$lista[$i], $tenia ? 'conectada' : ''];
        }
        $nueva = [
            'id' => 'c' . bin2hex(random_bytes(8)),
            'nombre' => $nombre,
            'correo' => $correo,
            'whatsapp' => '',
            'hash' => '',
            'ver' => 1,
            'google' => $sub,
            'reset' => '',
            'reset_vence' => 0,
            'creada' => date('c'),
            'ultima_vez' => date('c'),
        ];
        $lista[] = $nueva;
        return [$nueva, 'nueva'];
    });
}
/** Cómo entra esa cuenta, en palabras. */
function cliente_como_entra(array $c): string
{
    $google = (string) ($c['google'] ?? '') !== '';
    $clave = (string) ($c['hash'] ?? '') !== '';
    if ($google && $clave) return 'Con Google o con tu correo y contraseña';
    if ($google) return 'Con tu cuenta de Google';
    return 'Con tu correo y contraseña';
}
