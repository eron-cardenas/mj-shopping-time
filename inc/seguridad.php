<?php
/* MJ Shopping Time — protecciones que usan la tienda y el panel:
   de qué conexión viene cada visita, límite de intentos para entrar al panel, contraseñas demasiado
   fáciles y la lista de lo único que el navegador puede cargar. */
declare(strict_types=1);

/* ---------- De dónde viene la visita ---------- */
/**
 * La conexión de quien visita, para contar intentos. Con las direcciones nuevas de internet (IPv6) cada casa
 * tiene millones de direcciones: se toma la parte que es de toda la casa, para que cambiar de una a otra
 * no dé más intentos.
 */
function conexion_visitante(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $b = @inet_pton($ip);
    if ($b === false || strlen($b) !== 16) return $ip;
    if (strncmp($b, str_repeat("\0", 10) . "\xff\xff", 12) === 0) return (string) inet_ntop(substr($b, 12)); // una de las de antes, escrita al modo nuevo
    return inet_ntop(substr($b, 0, 8) . str_repeat("\0", 8)) . '/64';
}

/* ---------- Entrar al panel: límite de intentos ---------- */
const PANEL_INTENTOS = 5;             // intentos fallidos de una misma conexión…
const PANEL_VENTANA = 900;            // …cada 15 minutos
const PANEL_INTENTOS_TODOS = 30;      // intentos fallidos de todas las conexiones juntas…
const PANEL_VENTANA_TODOS = 3600;     // …cada hora (los aparatos donde ya se entró antes no se detienen por esto)

function panel_intentos_con_candado(callable $fn)
{
    $lock = @fopen(ruta_datos('intentos.lock'), 'c');
    if ($lock) flock($lock, LOCK_EX);
    try {
        $ahora = time();
        $d = [];
        foreach (leer_privado('intentos.php', []) as $k => $t) {
            if (!is_array($t)) continue;
            $ventana = $k === 'todos' ? PANEL_VENTANA_TODOS : PANEL_VENTANA;
            $vigentes = array_values(array_filter($t, fn($x) => is_int($x) && $ahora - $x < $ventana));
            if ($vigentes) $d[$k] = $vigentes;
        }
        $r = $fn($d, $ahora);
        guardar_privado('intentos.php', $d);
        return $r;
    } finally {
        if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
    }
}
/**
 * Anota un intento de entrar ANTES de revisar la contraseña (así, mil intentos al mismo tiempo cuentan como mil).
 * Regresa 0 si se puede revisar, o los minutos que hay que esperar.
 */
function panel_intento(bool $aparato_conocido): int
{
    return panel_intentos_con_candado(function (array &$d, int $ahora) use ($aparato_conocido): int {
        $yo = hash('sha256', conexion_visitante());
        $falta = fn(array $t, int $ventana): int => max(1, (int) ceil(($ventana - ($ahora - min($t))) / 60));
        if (count($d[$yo] ?? []) >= PANEL_INTENTOS) return $falta($d[$yo], PANEL_VENTANA);
        if (!$aparato_conocido && count($d['todos'] ?? []) >= PANEL_INTENTOS_TODOS) return $falta($d['todos'], PANEL_VENTANA_TODOS);
        $d[$yo][] = $ahora;
        if (!$aparato_conocido) $d['todos'][] = $ahora;
        return 0;
    });
}
/** Entró bien: se olvidan los intentos de esta conexión (y ese intento no cuenta como fallido). */
function panel_intentos_limpiar(bool $aparato_conocido): void
{
    panel_intentos_con_candado(function (array &$d) use ($aparato_conocido): bool {
        unset($d[hash('sha256', conexion_visitante())]);
        if (!$aparato_conocido && !empty($d['todos'])) array_pop($d['todos']);
        return true;
    });
}

/* ---------- Sesión del panel ---------- */
/** Marca de la contraseña de una cuenta: al cambiar la contraseña, cambia, y las sesiones que ya estaban abiertas se cierran. */
function marca_cuenta(array $c): string
{
    return substr(hash('sha256', 'sesion|' . (string) ($c['hash'] ?? '')), 0, 32);
}
/** La cuenta de una sesión del panel que sigue siendo válida (o null). */
function cuenta_de_sesion(array $s): ?array
{
    if (empty($s['cuenta']) || (time() - (int) ($s['ultimo'] ?? 0)) >= 8 * 3600) return null;
    $c = buscar_cuenta((string) $s['cuenta']);
    return $c && hash_equals(marca_cuenta($c), (string) ($s['marca'] ?? '')) ? $c : null;
}

/* ---------- Contraseñas ---------- */
/** ¿Es de las que se adivinan primero? (12345678, qwerty, contraseña1, el nombre o el correo de la persona…) */
function clave_muy_facil(string $clave, array $datos = []): bool
{
    $c = preg_replace('/[^a-z0-9]/', '', normaliza($clave)) ?? '';
    if (strlen($c) < 6) return mb_strlen($clave) < 10 && strlen($c) > 0;
    if (count(array_unique(str_split($c))) <= 3) return true;
    foreach (['012345678901234567890', '098765432109876543210', 'abcdefghijklmnopqrstuvwxyz', 'qwertyuiopasdfghjklzxcvbnm', '1q2w3e4r5t6y7u8i9o0p', '123qweasdzxc'] as $fila) {
        if (strpos($fila, $c) !== false) return true;
    }
    $palabra = trim($c, '0123456789');
    if ($palabra === '') return strlen($c) < 9; // puros números: hacen falta más
    $faciles = ['password', 'passw0rd', 'contrasena', 'contrasenia', 'clave', 'qwerty', 'qwertyuiop', 'admin', 'administrador', 'administradora', 'usuario', 'iloveyou',
        'teamo', 'teamomucho', 'tequiero', 'bienvenido', 'bienvenida', 'hola', 'holamundo', 'mexico', 'america', 'chivas', 'futbol', 'princesa', 'mariposa', 'estrella',
        'corazon', 'familia', 'bonita', 'hermosa', 'secreto', 'dragon', 'monkey', 'letmein', 'welcome', 'abc', 'abcd', 'asd', 'asdf', 'asdfgh', 'qwe', 'tienda', 'mitienda',
        'shopping', 'shoppingtime', 'mjshopping', 'mjshoppingtime', 'siritime', 'mimi'];
    foreach ($datos as $x) {
        foreach (preg_split('/[^a-z0-9]+/', normaliza((string) $x)) ?: [] as $p) if (strlen($p) >= 3) $faciles[] = trim($p, '0123456789');
        $faciles[] = trim(preg_replace('/[^a-z0-9]/', '', normaliza((string) $x)) ?? '', '0123456789');
    }
    return in_array($palabra, $faciles, true);
}

/* ---------- Lo único que el navegador puede cargar ----------
   Si algún día alguien lograra meter código en un texto de la tienda, el navegador no lo ejecuta:
   solo corre los archivos de la propia tienda (y el pedacito de $permitido, que se reconoce por su huella). */
function politica_contenido(string $en_marcos = "'self'", string $permitido = ''): string
{
    return "default-src 'self'; script-src 'self'" . ($permitido !== '' ? " 'sha256-" . base64_encode(hash('sha256', $permitido, true)) . "'" : '')
        . "; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: blob:"
        . "; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors " . $en_marcos;
}
