<?php
/* MJ Shopping Time — avisos de pedidos por correo.
   Cada pedido nuevo por transferencia y cada pago aprobado con tarjeta mandan un correo con todo:
   número de pedido, fotos de cada producto, tallas, cantidades, total y datos de quien compró.
   Las fotos van dentro del correo (no se bajan de la página), así se ven aunque la tienda no esté publicada.
   Se envía con el correo de la tienda (Hostinger o Gmail). La contraseña de ese correo vive solo en
   datos/ajustes.php y nunca se muestra en la página ni en el panel. */
declare(strict_types=1);
require_once __DIR__ . '/pedidos.php';
require_once __DIR__ . '/pedido-fotos.php';

/** Cuántas fotos de productos caben en un correo (las demás líneas van sin foto). */
const CORREO_MAX_FOTOS = 12;
/** Logo redondo de la tienda (PNG con fondo transparente) que va arriba de cada correo. */
const CORREO_LOGO = __DIR__ . '/../assets/img/logo-correo.png';
const CORREO_LOGO_CID = 'logo@mjshopping';

/** Servicios de correo que se pueden usar para mandar los avisos. */
const CORREO_SERVICIOS = [
    'gmail' => ['nombre' => 'Gmail', 'host' => 'smtp.gmail.com', 'puerto' => 465, 'cifrado' => 'ssl'],
    'hostinger' => ['nombre' => 'Correo de Hostinger', 'host' => 'smtp.hostinger.com', 'puerto' => 465, 'cifrado' => 'ssl'],
];

const CORREO_METODOS = [
    'visa' => 'Visa', 'master' => 'Mastercard', 'amex' => 'American Express', 'debvisa' => 'Visa débito',
    'debmaster' => 'Mastercard débito', 'account_money' => 'Saldo de Mercado Pago', 'consumer_credits' => 'Mercado Crédito',
];
const CORREO_MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

/** ¿Están puestos el correo y la contraseña? */
function correo_listo(): bool
{
    $a = ajustes();
    return isset(CORREO_SERVICIOS[$a['correo_servicio'] ?? '']) && (string) ($a['correo_usuario'] ?? '') !== '' && (string) ($a['correo_clave'] ?? '') !== '';
}
/** A dónde llegan los avisos (si no se puso otro, al mismo correo de la tienda). */
function correo_destino(): string
{
    $a = ajustes();
    $d = (string) ($a['correo_destino'] ?? '');
    return $d !== '' ? $d : (string) ($a['correo_usuario'] ?? '');
}

/* ---------- Envío (SMTP) ---------- */

/**
 * Manda un correo con versión bonita (HTML) y versión de solo texto.
 * $imagenes: fotos que van dentro del correo, ['nombre-cid' => bytes JPEG]; en el HTML se usan como src="cid:nombre-cid".
 * Devuelve '' si salió bien, o el tipo de problema: conexion | clave | rechazo | datos
 */
function correo_enviar(array $cfg, string $para, string $asunto, string $html, string $texto, array $imagenes = []): string
{
    $de = (string) $cfg['usuario'];
    if (!filter_var($de, FILTER_VALIDATE_EMAIL) || !filter_var($para, FILTER_VALIDATE_EMAIL)) return 'datos';
    $srv = CORREO_SERVICIOS[$cfg['servicio']] ?? null;
    if (!$srv) return 'datos';

    $dominio = substr((string) strrchr($de, '@'), 1);
    $limpio = fn(string $s): string => trim(str_replace(["\r", "\n"], ' ', $s));
    $codificar = fn(string $s): string => '=?UTF-8?B?' . base64_encode($limpio($s)) . '?=';
    $b64 = fn(string $x): string => rtrim(chunk_split(base64_encode($x), 76, "\r\n"));
    $limite = 'mj-' . bin2hex(random_bytes(12));
    $alternativas = '--' . $limite . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . $b64($texto) . "\r\n"
        . '--' . $limite . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . $b64($html) . "\r\n"
        . '--' . $limite . "--\r\n";
    $imagenes = array_filter($imagenes, fn($bytes, $cid) => is_string($bytes) && $bytes !== '' && preg_match('/^[a-z0-9.\-]+@[a-z0-9.\-]+$/', (string) $cid), ARRAY_FILTER_USE_BOTH);
    if ($imagenes) {
        // Texto, HTML y las fotos juntos ("related"): el HTML enseña cada foto con cid:…
        $relacion = 'mj-r-' . bin2hex(random_bytes(12));
        $tipo = 'multipart/related; boundary="' . $relacion . '"';
        $partes = '--' . $relacion . "\r\nContent-Type: multipart/alternative; boundary=\"" . $limite . "\"\r\n\r\n" . $alternativas;
        foreach ($imagenes as $cid => $bytes) {
            $png = substr($bytes, 0, 8) === "\x89PNG\r\n\x1a\n";
            $archivo = strtok((string) $cid, '.@') . ($png ? '.png' : '.jpg');
            $partes .= '--' . $relacion . "\r\nContent-Type: image/" . ($png ? 'png' : 'jpeg') . "; name=\"" . $archivo . "\"\r\nContent-Transfer-Encoding: base64\r\n"
                . 'Content-ID: <' . $cid . ">\r\nContent-Disposition: inline; filename=\"" . $archivo . "\"\r\n\r\n" . $b64($bytes) . "\r\n";
        }
        $partes .= '--' . $relacion . "--\r\n";
    } else {
        $tipo = 'multipart/alternative; boundary="' . $limite . '"';
        $partes = $alternativas;
    }
    $cabeceras = [
        'Date: ' . date('r'),
        'From: ' . $codificar(TIENDA_NOMBRE) . ' <' . $de . '>',
        'To: <' . $para . '>',
        'Subject: ' . $codificar($asunto),
        'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . $dominio . '>',
        'MIME-Version: 1.0',
        'Content-Type: ' . $tipo,
    ];
    $cuerpo = implode("\r\n", $cabeceras) . "\r\n\r\n" . $partes;

    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $srv['host']]]);
    $s = @stream_socket_client(($srv['cifrado'] === 'ssl' ? 'ssl://' : 'tcp://') . $srv['host'] . ':' . $srv['puerto'], $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$s) return 'conexion';
    stream_set_timeout($s, 15);
    $leer = function () use ($s): int {
        $codigo = 0;
        while (($l = fgets($s, 2048)) !== false) {
            $codigo = (int) substr($l, 0, 3);
            if (strlen($l) < 4 || $l[3] !== '-') break;
        }
        return $codigo;
    };
    $decir = function (string $linea) use ($s, $leer): int {
        fwrite($s, $linea . "\r\n");
        return $leer();
    };
    $yo = preg_replace('/[^a-z0-9.\-]/i', '', (string) parse_url(url_absoluta(), PHP_URL_HOST)) ?: 'localhost';
    $error = '';
    if ($leer() !== 220 || $decir('EHLO ' . $yo) !== 250) {
        $error = 'conexion';
    } elseif ($srv['cifrado'] === 'tls' && ($decir('STARTTLS') !== 220
        || !stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) || $decir('EHLO ' . $yo) !== 250)) {
        $error = 'conexion';
    } elseif ($decir('AUTH LOGIN') !== 334 || $decir(base64_encode($de)) !== 334 || $decir(base64_encode((string) $cfg['clave'])) !== 235) {
        $error = 'clave';
    } elseif ($decir('MAIL FROM:<' . $de . '>') !== 250 || !in_array($decir('RCPT TO:<' . $para . '>'), [250, 251], true) || $decir('DATA') !== 354) {
        $error = 'rechazo';
    } else {
        // Las líneas que empiezan con punto se duplican (regla del correo); el contenido va en base64.
        $datos = preg_replace('/^\./m', '..', $cuerpo);
        if ($decir($datos . "\r\n.") !== 250) $error = 'rechazo';
    }
    @fwrite($s, "QUIT\r\n");
    fclose($s);
    if ($error !== '') error_log('[MJ Shopping Time] No se pudo mandar el correo (' . $error . ') con ' . $srv['host']);
    return $error;
}

function correo_mensaje_error(string $error): string
{
    switch ($error) {
        case 'clave': return 'El correo o la contraseña no son correctos. Si usas Gmail, necesitas una “contraseña de aplicación” (abajo te explico cómo).';
        case 'conexion': return 'No se pudo conectar con el servicio de correo. Revisa que elegiste el servicio correcto e intenta de nuevo en un rato.';
        case 'datos': return 'Revisa que los correos estén bien escritos.';
        default: return 'El servicio de correo no aceptó el mensaje. Intenta de nuevo en un rato.';
    }
}

/* ---------- El aviso de cada pedido ---------- */

function correo_fecha(string $iso): string
{
    $t = strtotime($iso) ?: time();
    return (int) date('j', $t) . ' de ' . CORREO_MESES[(int) date('n', $t) - 1] . ' de ' . date('Y', $t) . ', ' . date('g:i a', $t);
}
function correo_metodo(array $p): string
{
    if (pedido_es_transferencia($p)) return 'Transferencia (le mandas tus datos por WhatsApp)';
    $m = (string) ($p['metodo'] ?? '');
    $txt = CORREO_METODOS[$m] ?? ($m !== '' ? ucfirst($m) : 'Tarjeta');
    if ((int) ($p['meses'] ?? 0) > 1) $txt .= ' · a ' . (int) $p['meses'] . ' meses';
    return $txt;
}
function correo_tel(string $tel): string
{
    return preg_match('/^(\d{3})(\d{3})(\d{4})$/', $tel, $m) ? "$m[1] $m[2] $m[3]" : $tel;
}

/** El logo para ir dentro del correo: [cid => PNG], o vacío si no está el archivo. */
function correo_logo(): array
{
    $bytes = is_file(CORREO_LOGO) ? (string) @file_get_contents(CORREO_LOGO) : '';
    return $bytes !== '' ? [CORREO_LOGO_CID => $bytes] : [];
}

/** La etiqueta del logo para el HTML del correo ('' si no hay logo). */
function correo_logo_html(int $tam = 64): string
{
    if (!correo_logo()) return '';
    return '<img src="cid:' . CORREO_LOGO_CID . '" width="' . $tam . '" height="' . $tam . '" alt="' . htmlspecialchars(TIENDA_NOMBRE, ENT_QUOTES) . '"'
        . ' style="display:block;border:0;width:' . $tam . 'px;height:' . $tam . 'px;border-radius:50%;">';
}

/** Las fotos de los productos del pedido, listas para ir dentro del correo: [índice de la línea => cid] y [cid => JPEG]. */
function correo_fotos_pedido(array $p): array
{
    $cids = [];
    $imagenes = [];
    $hechas = [];
    foreach ($p['items'] as $i => $it) {
        $foto = (string) ($it['foto'] ?? '');
        if ($foto === '') continue;
        if (isset($hechas[$foto])) { $cids[$i] = $hechas[$foto]; continue; }
        if (count($imagenes) >= CORREO_MAX_FOTOS) continue;
        $bytes = foto_jpeg($foto, 192, 240);
        if ($bytes === '') continue;
        $cid = 'foto' . ($i + 1) . '.' . strtolower(preg_replace('/[^A-Za-z0-9]/', '', (string) $p['id'])) . '@mjshopping';
        $imagenes[$cid] = $bytes;
        $cids[$i] = $hechas[$foto] = $cid;
    }
    return [$cids, $imagenes];
}

/** Colores de los correos: oscuro vino y dorado, igual que la tienda. */
const CORREO_COLORES = [
    'fondo' => '#0d090a', 'tarjeta' => '#171113', 'caja' => '#211819', 'linea' => '#34272b',
    'crema' => '#efe5d3', 'suave' => '#b3a698', 'dorado' => '#c9a35a', 'borde' => '#8a6d38',
];

/** Fondo de un color que Gmail con modo oscuro no voltea a claro (se pone también como "imagen" del mismo color). */
function correo_fondo(string $color): string
{
    return 'background-color:' . $color . ';background-image:linear-gradient(' . $color . ',' . $color . ');';
}

/**
 * Texto claro que se queda claro en Gmail con modo oscuro (Gmail voltea los colores; este truco de mezcla
 * los regresa). En los demás programas de correo no cambia nada.
 */
function correo_claro(string $html): string
{
    return '<span class="mj-s"><span class="mj-d">' . $html . '</span></span>';
}

/** Botón redondo: vino con borde dorado (principal) o solo con borde dorado. */
function correo_boton(string $url, string $txt, bool $principal): string
{
    $c = CORREO_COLORES;
    $base = 'display:inline-block;margin:0 8px 10px 0;padding:13px 22px;border-radius:999px;font:600 15px Arial,Helvetica,sans-serif;text-decoration:none;';
    $url = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return $principal
        ? '<a href="' . $url . '" style="' . $base . 'background-color:#5c1b32;background-image:linear-gradient(135deg,#7a2442,#4a1528);border:1px solid ' . $c['dorado'] . ';color:' . $c['crema'] . ';">' . correo_claro($txt) . '</a>'
        : '<a href="' . $url . '" style="' . $base . 'border:1px solid ' . $c['borde'] . ';color:' . $c['dorado'] . ';">' . $txt . '</a>';
}

/**
 * Marco de todos los correos de la tienda: fondo negro, tarjeta oscura, encabezado vino con el logo y una línea dorada.
 * $contenido son filas <tr> de la tarjeta.
 */
function correo_marco(string $titulo, string $etiqueta, string $previa, string $contenido): string
{
    $c = CORREO_COLORES;
    $e = fn($s): string => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="color-scheme" content="light dark"><meta name="supported-color-schemes" content="light dark">'
        . '<title>' . $e($titulo) . '</title>'
        . '<style>:root{color-scheme:light dark;supported-color-schemes:light dark;}'
        . 'u + .body .mj-s{background:#000;mix-blend-mode:screen;}u + .body .mj-d{background:#000;mix-blend-mode:difference;}</style></head>'
        . '<body class="body" style="margin:0;padding:0;' . correo_fondo($c['fondo']) . '">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">' . $e($previa) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="' . $c['fondo'] . '" style="' . correo_fondo($c['fondo']) . '"><tr><td align="center" style="padding:24px 12px;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="' . $c['tarjeta'] . '" style="max-width:600px;' . correo_fondo($c['tarjeta']) . 'border-radius:18px;overflow:hidden;">'
        // Encabezado vino con el logo
        . '<tr><td bgcolor="#2b1219" style="background-color:#2b1219;background-image:linear-gradient(135deg,#5c1b32 0%,#2b1219 55%,#160e11 100%);padding:22px 28px;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0"><tr>'
        . (correo_logo() ? '<td style="padding-right:16px;vertical-align:middle;">' . correo_logo_html(68) . '</td>' : '')
        . '<td style="vertical-align:middle;">'
        . '<div style="font:600 22px/1.25 Georgia,\'Times New Roman\',serif;color:' . $c['crema'] . ';">' . correo_claro('MJ')
        . ' <span style="font-style:italic;font-weight:400;color:' . $c['dorado'] . ';">Shopping Time</span></div>'
        . '<div style="font:600 11px Arial,Helvetica,sans-serif;letter-spacing:2.5px;color:' . $c['dorado'] . ';margin-top:6px;">' . $e($etiqueta) . '</div>'
        . '</td></tr></table></td></tr>'
        // Línea dorada
        . '<tr><td height="2" style="height:2px;line-height:2px;font-size:0;background-color:#a8843f;background-image:linear-gradient(90deg,#4a3818,#d4b06a,#4a3818);">&nbsp;</td></tr>'
        . $contenido
        . '</table>'
        . '<div style="padding:16px 12px 0;font:12px/1.6 Arial,Helvetica,sans-serif;color:' . $c['suave'] . ';">' . correo_claro($e(TIENDA_NOMBRE) . ' · Bolsos, ropa y calzado original') . '</div>'
        . '</td></tr></table></body></html>';
}

/* ---------- Piezas que comparten los correos de pedidos (el de la dueña y el de la clienta) ---------- */

function correo_e($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
/** Una línea fina para separar. */
function correo_linea(int $cols = 1): string
{
    return '<tr><td colspan="' . $cols . '" height="1" style="height:1px;line-height:1px;font-size:0;' . correo_fondo(CORREO_COLORES['linea']) . '">&nbsp;</td></tr>';
}
/** Etiqueta chiquita en dorado y mayúsculas. */
function correo_etiqueta(string $t, string $margen = '0 0 8px'): string
{
    return '<div style="margin:' . $margen . ';font:600 11.5px Arial,Helvetica,sans-serif;letter-spacing:2px;color:' . CORREO_COLORES['dorado'] . ';">' . $t . '</div>';
}
function correo_fuerte(string $t): string
{
    return '<strong style="font-weight:600;color:' . CORREO_COLORES['crema'] . ';">' . $t . '</strong>';
}
/** Caja de aviso: la de prueba en dorado; la importante en vino. $html ya viene escapado. */
function correo_aviso(string $html, bool $importante = false, string $margen = '20px 28px 0'): string
{
    $c = CORREO_COLORES;
    return '<tr><td style="padding:' . $margen . ';"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="' . correo_fondo($importante ? '#3a1622' : '#2a2112') . 'border-radius:12px;"><tr>'
        . ($importante
            ? '<td style="padding:14px 16px;font:14px/1.5 Arial,Helvetica,sans-serif;color:' . $c['crema'] . ';"><strong style="color:' . $c['dorado'] . ';">Importante:</strong> ' . correo_claro($html) . '</td>'
            : '<td style="padding:12px 16px;font:13px/1.55 Arial,Helvetica,sans-serif;color:' . $c['dorado'] . ';">' . $html . '</td>')
        . '</tr></table></td></tr>';
}
/** Arriba de cada correo de pedido: etiqueta, título grande, resumen y el número de pedido. */
function correo_cabeza(string $etiqueta, string $titulo, string $resumen, string $id): string
{
    $c = CORREO_COLORES;
    return '<tr><td style="padding:28px 28px 8px;">'
        . correo_etiqueta($etiqueta)
        . '<h1 style="margin:0 0 8px;font:600 30px/1.2 Georgia,\'Times New Roman\',serif;color:' . $c['crema'] . ';">' . $titulo . '</h1>'
        . '<p style="margin:0 0 18px;font:15px/1.55 Arial,Helvetica,sans-serif;color:' . $c['suave'] . ';">' . correo_claro($resumen) . '</p>'
        . '<table role="presentation" cellpadding="0" cellspacing="0" style="' . correo_fondo($c['caja']) . 'border:1px solid ' . $c['borde'] . ';border-radius:12px;"><tr><td style="padding:11px 18px 12px;">'
        . '<div style="font:12.5px Arial,Helvetica,sans-serif;color:' . $c['suave'] . ';">' . correo_claro('Pedido número') . '</div>'
        . '<div style="font:700 22px/1.3 Arial,Helvetica,sans-serif;letter-spacing:1.5px;color:' . $c['crema'] . ';white-space:nowrap;">' . correo_claro(correo_e($id)) . '</div>'
        . '</td></tr></table></td></tr>';
}
/** Los productos con su foto, y el total. */
function correo_productos(array $p, array $cids, string $total_txt): string
{
    $c = CORREO_COLORES;
    $filas = '';
    foreach ($p['items'] as $i => $it) {
        $foto = '<td style="padding:14px 14px 14px 0;width:88px;vertical-align:top;">'
            . (isset($cids[$i])
                ? '<img src="cid:' . correo_e($cids[$i]) . '" width="88" height="110" alt="' . correo_e($it['nombre']) . '" style="display:block;border:0;width:88px;height:110px;border-radius:10px;' . correo_fondo($c['caja']) . '">'
                : '<div style="width:88px;height:110px;border-radius:10px;' . correo_fondo($c['caja']) . '"></div>') . '</td>';
        $filas .= '<tr>' . $foto
            . '<td style="padding:14px 8px 14px 0;vertical-align:top;font:15px/1.45 Arial,Helvetica,sans-serif;color:' . $c['crema'] . ';">'
            . correo_claro('<strong style="font-weight:600;">' . correo_e($it['nombre']) . '</strong>') . '<br>'
            . '<span style="font-size:13px;color:' . $c['suave'] . ';">' . correo_claro(($it['talla'] !== '' ? 'Talla ' . correo_fuerte(correo_e($it['talla'])) . '<br>' : '')
                . 'Cantidad: ' . correo_fuerte((string) (int) $it['cantidad']) . ' × ' . correo_e(dinero($it['precio']))) . '</span></td>'
            . '<td align="right" style="padding:14px 0;vertical-align:top;white-space:nowrap;font:600 17px Georgia,\'Times New Roman\',serif;color:' . $c['crema'] . ';">'
            . correo_claro(correo_e(dinero($it['precio'] * $it['cantidad']))) . '</td></tr>'
            . correo_linea(3);
    }
    return '<tr><td style="padding:14px 28px 4px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0">'
        . correo_linea(3) . $filas
        . '<tr><td></td><td style="padding:16px 0 0;font:14px Arial,Helvetica,sans-serif;color:' . $c['suave'] . ';">' . correo_claro($total_txt) . '</td>'
        . '<td align="right" style="padding:14px 0 0;white-space:nowrap;font:600 26px Georgia,\'Times New Roman\',serif;color:' . $c['dorado'] . ';">' . correo_e(dinero($p['total'])) . '</td></tr>'
        . '</table></td></tr>';
}
/** Una fila "dato: valor" de la caja oscura ($v ya viene escapado). */
function correo_dato(string $k, string $v): string
{
    $c = CORREO_COLORES;
    return '<tr><td style="padding:5px 14px 5px 0;font:13px Arial,Helvetica,sans-serif;color:' . $c['suave'] . ';white-space:nowrap;vertical-align:top;">' . correo_claro($k)
        . '</td><td style="padding:5px 0;font:15px/1.45 Arial,Helvetica,sans-serif;color:' . $c['crema'] . ';">' . $v . '</td></tr>';
}
/** La caja oscura con sus secciones: [etiqueta dorada => filas de correo_dato]. */
function correo_caja(array $secciones): string
{
    $html = '';
    foreach ($secciones as $titulo => $filas) {
        $html .= correo_etiqueta((string) $titulo, $html === '' ? '0 0 6px' : '14px 0 6px') . '<table role="presentation" cellpadding="0" cellspacing="0">' . $filas . '</table>';
    }
    return '<tr><td style="padding:22px 28px 10px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="' . correo_fondo(CORREO_COLORES['caja']) . 'border-radius:14px;"><tr><td style="padding:16px 18px;">'
        . $html . '</td></tr></table></td></tr>';
}
/** La pastilla del estado del pago: vino si ya está pagado; dorado si falta ($txt ya viene escapado). */
function correo_estado(string $estado, string $txt): string
{
    $c = CORREO_COLORES;
    return $estado === 'pagado'
        ? '<span style="display:inline-block;padding:4px 11px;border-radius:8px;' . correo_fondo('#5c1b32') . 'font-size:13px;line-height:1.4;font-weight:600;color:' . $c['crema'] . ';">' . correo_claro($txt) . '</span>'
        : '<span style="display:inline-block;padding:4px 11px;border-radius:8px;' . correo_fondo('#33270f') . 'font-size:13px;line-height:1.4;font-weight:600;color:' . $c['dorado'] . ';">' . $txt . '</span>';
}
/** "Qué sigue": los pasos con su número en dorado, y los botones. */
function correo_pasos(array $pasos, string $botones): string
{
    $c = CORREO_COLORES;
    $lista = '';
    foreach ($pasos as $n => $paso) {
        $lista .= '<tr><td style="width:30px;padding:0 0 10px;vertical-align:top;font:600 17px/1.4 Georgia,\'Times New Roman\',serif;color:' . $c['dorado'] . ';">' . ($n + 1) . '</td>'
            . '<td style="padding:1px 0 10px;vertical-align:top;font:14px/1.6 Arial,Helvetica,sans-serif;color:' . $c['suave'] . ';">' . correo_claro($paso) . '</td></tr>';
    }
    return '<tr><td style="padding:18px 28px 8px;">'
        . '<div style="margin:0 0 12px;font:600 20px Georgia,\'Times New Roman\',serif;color:' . $c['crema'] . ';">' . correo_claro('Qué sigue') . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 10px;">' . $lista . '</table>'
        . $botones
        . '</td></tr>';
}
/** El pie: una línea fina y el texto chiquito. */
function correo_pie(string $html): string
{
    return '<tr><td style="padding:10px 28px 0;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . correo_linea(1) . '</table></td></tr>'
        . '<tr><td style="padding:16px 28px 26px;font:12px/1.6 Arial,Helvetica,sans-serif;color:' . CORREO_COLORES['suave'] . ';">' . correo_claro($html) . '</td></tr>';
}

/** Aviso de pedido para la dueña, con formato bonito (tablas y estilos dentro de cada etiqueta, como lo piden Gmail y Outlook). */
function correo_pedido_html(array $p, bool $prueba = false, array $cids = []): string
{
    $c = CORREO_COLORES;
    $e = fn($s): string => correo_e($s);
    $transferencia = pedido_es_transferencia($p);
    $nombre1 = explode(' ', trim((string) $p['nombre']))[0];
    $tel = (string) $p['telefono'];
    $wa = 'https://wa.me/52' . rawurlencode($tel) . '?text='
        . rawurlencode('Hola' . ($nombre1 !== '' ? ' ' . $nombre1 : '') . ', te escribimos de ' . TIENDA_NOMBRE . ' por tu pedido ' . $p['id'] . '. '
            . ($transferencia ? 'Te paso los datos para la transferencia:' : '¡Gracias por tu compra! ¿Cómo quedamos para la entrega?'));
    $panel = url_absoluta('admin/pedidos.php');
    $ver_pedido = !empty($p['clave']) ? pedido_url($p) : '';
    $piezas = array_sum(array_map(fn($it) => (int) $it['cantidad'], $p['items']));

    // Quién pidió y el pago
    $enlace = fn(string $url, string $t): string => '<a href="' . $e($url) . '" style="color:' . $c['dorado'] . ';font-weight:600;text-decoration:none;">' . $t . '</a>';
    $quien = correo_dato('Nombre', correo_claro(correo_fuerte($e($p['nombre'] !== '' ? $p['nombre'] : 'No lo escribió'))))
        . ($tel !== '' ? correo_dato('WhatsApp', $enlace($wa, $e(correo_tel($tel)))) : '')
        . (!empty($p['correo']) ? correo_dato('Correo', $enlace('mailto:' . $p['correo'], $e($p['correo']))) : '')
        . (!empty($p['cuenta']) ? correo_dato('Cuenta', correo_claro('Tiene cuenta en la tienda')) : '');
    $pago = correo_dato($transferencia ? 'Va a pagar con' : 'Pagó con', correo_claro($e(correo_metodo($p))))
        . correo_dato('Estado', correo_estado((string) $p['estado'], $e(PEDIDO_ESTADOS[$p['estado']] ?? $p['estado'])))
        . correo_dato('Fecha', correo_claro($e(correo_fecha((string) (($p['pagado_en'] ?? '') ?: $p['creado'])))))
        . (!empty($p['mp_pago']) ? correo_dato('Operación', correo_claro('Mercado Pago #' . $e($p['mp_pago']))) : '');

    if ($transferencia) {
        $etiqueta = 'NUEVO PEDIDO POR TRANSFERENCIA';
        $titulo = correo_claro('¡Nuevo pedido de ') . '<span style="color:' . $c['dorado'] . ';">' . $e(dinero($p['total'])) . '</span>' . correo_claro('!');
        $resumen = ($nombre1 !== '' ? $e($nombre1) : 'Alguien') . ' pidió ' . $piezas . ($piezas === 1 ? ' pieza' : ' piezas') . ' y va a pagar por transferencia.';
        $pasos = [
            ($nombre1 !== '' ? $e($nombre1) : 'Te') . ' te va a escribir por WhatsApp con el número de pedido ' . correo_fuerte($e($p['id'])) . '. Mándale tus datos para transferir.',
            'Cuando veas el dinero en tu cuenta, entra al panel → Pedidos → ' . correo_fuerte('Ya pagó') . '. Así se descuentan las piezas de la tienda.',
            'Acuerden la entrega y, cuando se la entregues, márcalo: ' . correo_fuerte('Ya lo entregué') . '.',
        ];
        $pie = 'Las piezas se descuentan de la tienda cuando marcas en el panel que ya pagó.';
        $total_txt = 'Total a pagar';
        $botones = ($tel !== '' ? correo_boton($wa, 'Escribirle por WhatsApp', true) : '')
            . ($ver_pedido !== '' ? correo_boton($ver_pedido, 'Ver el pedido con fotos', $tel === '') : '')
            . correo_boton($panel, 'Ver en el panel', false);
    } else {
        $etiqueta = 'NUEVA VENTA CON TARJETA';
        $titulo = correo_claro('¡Vendiste ') . '<span style="color:' . $c['dorado'] . ';">' . $e(dinero($p['total'])) . '</span>' . correo_claro('!');
        $resumen = ($nombre1 !== '' ? $e($nombre1) : 'Alguien') . ' compró ' . $piezas . ($piezas === 1 ? ' pieza' : ' piezas') . ' y ya pagó con tarjeta.';
        $pasos = [
            $tel !== ''
                ? 'Escríbele por WhatsApp para acordar la entrega.'
                : 'No dejó WhatsApp: le pedimos que te escriba con su número de pedido (' . correo_fuerte($e($p['id'])) . ') para acordar la entrega.' . (!empty($p['correo']) ? ' También puedes escribirle a su correo.' : ''),
            'Cuando se la entregues, márcalo en el panel: Pedidos → ' . correo_fuerte('Ya lo entregué') . '.',
        ];
        $pie = 'Las piezas vendidas ya se descontaron de la tienda. El dinero llega a tu cuenta de Mercado Pago.';
        $total_txt = 'Total pagado';
        $botones = ($tel !== '' ? correo_boton($wa, 'Escribirle por WhatsApp', true) : (!empty($p['correo']) ? correo_boton('mailto:' . $p['correo'], 'Escribirle un correo', true) : ''))
            . correo_boton($panel, 'Ver en el panel', $tel === '' && empty($p['correo']));
    }

    $contenido = ($prueba ? correo_aviso('Este es un <strong>correo de prueba</strong> para que veas cómo se verán tus avisos. No es un pedido real.') : '')
        . correo_cabeza($etiqueta, $titulo, $resumen, (string) $p['id'])
        . correo_productos($p, $cids, $total_txt)
        . correo_caja([($transferencia ? 'QUIÉN PIDIÓ' : 'QUIÉN COMPRÓ') => $quien, 'EL PAGO' => $pago])
        . (!empty($p['nota']) ? correo_aviso($e($p['nota']), true, '0 28px 8px') : '')
        . correo_pasos($pasos, $botones)
        . correo_pie($pie . '<br>Este aviso lo manda tu tienda ' . $e(TIENDA_NOMBRE) . ' con cada pedido nuevo.');

    $previa = html_entity_decode(strip_tags($resumen), ENT_QUOTES, 'UTF-8') . ' Pedido ' . $p['id'] . ' · ' . dinero($p['total']) . '.';
    return correo_marco('Pedido ' . $p['id'], 'AVISO DE PEDIDO', $previa, $contenido);
}

/** La misma información en texto simple (para programas de correo que no muestran el formato). */
function correo_pedido_texto(array $p, bool $prueba = false): string
{
    $transferencia = pedido_es_transferencia($p);
    $l = [];
    if ($prueba) $l[] = "CORREO DE PRUEBA: así se verán tus avisos. No es un pedido real.\n";
    $l[] = ($transferencia ? 'Nuevo pedido por transferencia: ' : '¡Vendiste ') . dinero($p['total']) . ($transferencia ? '' : '!');
    $l[] = 'Pedido número: ' . $p['id'];
    $l[] = '';
    foreach ($p['items'] as $it) {
        $l[] = '• ' . $it['nombre'] . ($it['talla'] !== '' ? ' (talla ' . $it['talla'] . ')' : '') . ' — ' . (int) $it['cantidad'] . ' × ' . dinero($it['precio']) . ' = ' . dinero($it['precio'] * $it['cantidad']);
    }
    $l[] = ($transferencia ? 'Total a pagar: ' : 'Total pagado: ') . dinero($p['total']);
    $l[] = '';
    $l[] = ($transferencia ? 'Quién pidió: ' : 'Quién compró: ') . ($p['nombre'] !== '' ? $p['nombre'] : 'No lo escribió');
    if ((string) $p['telefono'] !== '') $l[] = 'WhatsApp: ' . correo_tel((string) $p['telefono']) . '  (https://wa.me/52' . $p['telefono'] . ')';
    if (!empty($p['correo'])) $l[] = 'Correo: ' . $p['correo'];
    $l[] = ($transferencia ? 'Va a pagar con: ' : 'Pagó con: ') . correo_metodo($p);
    $l[] = 'Fecha: ' . correo_fecha((string) (($p['pagado_en'] ?? '') ?: $p['creado']));
    if (!empty($p['nota'])) $l[] = "\nIMPORTANTE: " . $p['nota'];
    $l[] = '';
    if ($transferencia) {
        $l[] = 'Qué sigue: te va a escribir por WhatsApp con el número de pedido; mándale tus datos para transferir. Cuando veas el dinero, entra al panel (Pedidos → Ya pagó) para que se descuenten las piezas.';
        if (!empty($p['clave'])) $l[] = 'El pedido con fotos: ' . pedido_url($p);
    } else {
        $l[] = (string) $p['telefono'] !== ''
            ? 'Qué sigue: escríbele por WhatsApp para acordar la entrega y, cuando se la entregues, márcalo en el panel (Pedidos → Ya lo entregué).'
            : 'Qué sigue: no dejó WhatsApp; le pedimos que te escriba con su número de pedido (' . $p['id'] . ') para acordar la entrega. Cuando se la entregues, márcalo en el panel (Pedidos → Ya lo entregué).';
    }
    $l[] = 'Panel: ' . url_absoluta('admin/pedidos.php');
    return implode("\n", $l) . "\n";
}

/** Asunto, HTML, texto y fotos del correo de un pedido. */
function correo_pedido_partes(array $p, bool $prueba = false): array
{
    [$cids, $imagenes] = correo_fotos_pedido($p);
    $imagenes = correo_logo() + $imagenes;
    $quien = $p['nombre'] !== '' ? ' — ' . $p['nombre'] : '';
    $asunto = ($prueba ? '[Prueba] ' : '') . (pedido_es_transferencia($p)
        ? 'Nuevo pedido ' . $p['id'] . ' · ' . dinero($p['total']) . ' por transferencia' . $quien
        : 'Nueva venta ' . $p['id'] . ' · ' . dinero($p['total']) . ' con tarjeta' . $quien);
    return [$asunto, correo_pedido_html($p, $prueba, $cids), correo_pedido_texto($p, $prueba), $imagenes];
}

function correo_config(): array
{
    $a = ajustes();
    return ['servicio' => (string) ($a['correo_servicio'] ?? ''), 'usuario' => (string) ($a['correo_usuario'] ?? ''), 'clave' => (string) ($a['correo_clave'] ?? '')];
}

/** Manda el aviso de un pedido (venta con tarjeta o pedido por transferencia). '' si salió bien; 'sin-correo' si no hay correo configurado. */
function correo_avisar_venta(array $pedido, bool $prueba = false): string
{
    if (!correo_listo()) return 'sin-correo';
    [$asunto, $html, $texto, $imagenes] = correo_pedido_partes($pedido, $prueba);
    return correo_enviar(correo_config(), correo_destino(), $asunto, $html, $texto, $imagenes);
}

/* ---------- La confirmación que le llega a la clienta ---------- */

/** El enlace de WhatsApp de la tienda con un mensaje ya escrito ('' si la tienda no tiene WhatsApp en Ajustes). */
function correo_wa_tienda(string $texto): string
{
    $n = whatsapp_numero();
    return $n !== '' ? 'https://wa.me/' . $n . '?text=' . rawurlencode($texto) : '';
}

/**
 * La confirmación de la clienta: el mismo estilo que el aviso de la dueña, pero con lo que a ella le sirve
 * (su pedido, su pago y qué sigue). Nunca lleva el panel ni datos de nadie más.
 */
function correo_clienta_html(array $p, array $cids = [], bool $prueba = false): string
{
    $e = fn($s): string => correo_e($s);
    $transferencia = pedido_es_transferencia($p);
    $pagado = ($p['estado'] ?? '') === 'pagado';
    $nombre1 = explode(' ', trim((string) $p['nombre']))[0];
    $gracias = '¡Gracias' . ($nombre1 !== '' ? ', ' . $e($nombre1) : '') . '!';
    $hola = $nombre1 !== '' ? 'Hola, soy ' . $p['nombre'] . '. ' : 'Hola. ';
    $ver = !empty($p['clave']) ? pedido_url($p) : '';
    $piezas = array_sum(array_map(fn($it) => (int) $it['cantidad'], $p['items']));
    $piezas_txt = $piezas . ($piezas === 1 ? ' pieza' : ' piezas');
    $total = correo_fuerte($e(dinero($p['total'])));
    $numero = correo_fuerte($e($p['id']));
    $meses = (int) ($p['meses'] ?? 0);

    if (!$pagado) {
        $marco = 'TU PEDIDO';
        $etiqueta = 'PEDIDO POR TRANSFERENCIA';
        $titulo = correo_claro($gracias . ' Ya tenemos tu pedido');
        $resumen = 'Pediste ' . $piezas_txt . ' por ' . $total . '. Solo falta tu transferencia.';
        $pasos = [
            // WhatsApp no se manda solo: la clienta lo manda desde la página de su pedido. Aquí solo se le recuerda por si no lo hizo.
            'Si todavía no lo haces, mándanos tu pedido por WhatsApp con el botón de abajo. Tu número es ' . $numero . '.',
            'Te pasamos los datos para hacer la transferencia.',
            'Cuando recibimos tu pago, acordamos contigo la entrega.',
        ];
        $wa = correo_wa_tienda(pedido_texto_whatsapp($p));
        $wa_txt = 'Mandar mi pedido por WhatsApp';
        $total_txt = 'Total a pagar';
    } else {
        $marco = $transferencia ? 'PAGO RECIBIDO' : 'PAGO APROBADO';
        $etiqueta = $transferencia ? 'PEDIDO POR TRANSFERENCIA' : 'PAGO CON TARJETA';
        $titulo = correo_claro($gracias . ($transferencia ? ' Ya recibimos tu pago' : ' Tu pago quedó aprobado'));
        $resumen = 'Recibimos tu pago de ' . $total . (!$transferencia && $meses > 1 ? ' a ' . $meses . ' meses' : '') . ' por ' . $piezas_txt . '.';
        $pasos = [
            'Escríbenos por WhatsApp con tu número de pedido ' . $numero . ' para acordar la entrega.',
            'Guarda este correo: es el comprobante de tu compra.',
        ];
        $wa = correo_wa_tienda($hola . 'Ya pagué ' . ($transferencia ? '' : 'con tarjeta ') . 'mi pedido ' . $p['id'] . '. ¿Cómo quedamos para la entrega?');
        $wa_txt = 'Escribir por WhatsApp';
        $total_txt = 'Total pagado';
    }
    $pago = correo_dato($pagado ? 'Pagaste con' : 'Vas a pagar con', correo_claro($e($transferencia ? 'Transferencia' : correo_metodo($p))))
        . correo_dato('Estado', correo_estado($pagado ? 'pagado' : 'espera', $e($pagado ? 'Pagado' : 'Esperando tu transferencia')))
        . correo_dato('Fecha', correo_claro($e(correo_fecha((string) (($p['pagado_en'] ?? '') ?: $p['creado'])))))
        . (!empty($p['mp_pago']) ? correo_dato('Operación', correo_claro('Mercado Pago #' . $e($p['mp_pago']))) : '');
    // Si dos personas pagaron la última pieza, se le pide que escriba (igual que en la página de su pedido).
    $ojo = $pagado && strpos((string) ($p['nota'] ?? ''), 'Ojo') === 0
        ? correo_aviso('Escríbenos por WhatsApp con tu número de pedido: hay que confirmar una de las piezas.', true, '0 28px 8px')
        : '';
    $botones = ($wa !== '' ? correo_boton($wa, $wa_txt, true) : '') . ($ver !== '' ? correo_boton($ver, 'Ver mi pedido', $wa === '') : '');

    $contenido = ($prueba ? correo_aviso('Este es un <strong>correo de prueba</strong>: así le llega la confirmación a tu clienta. No es un pedido real.') : '')
        . correo_cabeza($etiqueta, $titulo, $resumen, (string) $p['id'])
        . correo_productos($p, $cids, $total_txt)
        . correo_caja([($pagado ? 'TU PAGO' : 'EL PAGO') => $pago])
        . $ojo
        . correo_pasos($pasos, $botones)
        . correo_pie('¿Tienes dudas? Escríbenos por WhatsApp o responde a este correo.<br>Te llegó porque hiciste un pedido en ' . $e(TIENDA_NOMBRE) . '.');

    $previa = html_entity_decode(strip_tags($resumen), ENT_QUOTES, 'UTF-8') . ' Pedido ' . $p['id'] . '.';
    return correo_marco(($pagado ? 'Tu compra ' : 'Tu pedido ') . $p['id'], $marco, $previa, $contenido);
}

/** La confirmación de la clienta en texto simple. */
function correo_clienta_texto(array $p, bool $prueba = false): string
{
    $transferencia = pedido_es_transferencia($p);
    $pagado = ($p['estado'] ?? '') === 'pagado';
    $nombre1 = explode(' ', trim((string) $p['nombre']))[0];
    $l = [];
    if ($prueba) $l[] = "CORREO DE PRUEBA: así le llega la confirmación a tu clienta. No es un pedido real.\n";
    $l[] = '¡Gracias' . ($nombre1 !== '' ? ', ' . $nombre1 : '') . '! ' . (!$pagado ? 'Ya tenemos tu pedido.' : ($transferencia ? 'Ya recibimos tu pago.' : 'Tu pago quedó aprobado.'));
    $l[] = 'Pedido número: ' . $p['id'];
    $l[] = '';
    foreach ($p['items'] as $it) {
        $l[] = '• ' . $it['nombre'] . ($it['talla'] !== '' ? ' (talla ' . $it['talla'] . ')' : '') . ' — ' . (int) $it['cantidad'] . ' × ' . dinero($it['precio']) . ' = ' . dinero($it['precio'] * $it['cantidad']);
    }
    $l[] = ($pagado ? 'Total pagado: ' : 'Total a pagar: ') . dinero($p['total']);
    $l[] = ($pagado ? 'Pagaste con: ' : 'Vas a pagar con: ') . ($transferencia ? 'Transferencia' : correo_metodo($p)) . (!empty($p['mp_pago']) ? ' (Mercado Pago #' . $p['mp_pago'] . ')' : '');
    $l[] = 'Fecha: ' . correo_fecha((string) (($p['pagado_en'] ?? '') ?: $p['creado']));
    $l[] = '';
    $l[] = !$pagado
        ? 'Qué sigue: si todavía no lo haces, mándanos tu pedido por WhatsApp con tu número de pedido y te pasamos los datos para transferir. Cuando recibimos tu pago, acordamos contigo la entrega.'
        : 'Qué sigue: escríbenos por WhatsApp con tu número de pedido para acordar la entrega. Guarda este correo: es el comprobante de tu compra.';
    if ($pagado && strpos((string) ($p['nota'] ?? ''), 'Ojo') === 0) $l[] = 'IMPORTANTE: escríbenos por WhatsApp con tu número de pedido: hay que confirmar una de las piezas.';
    if (whatsapp_numero() !== '') $l[] = 'WhatsApp de la tienda: https://wa.me/' . whatsapp_numero();
    if (!empty($p['clave'])) $l[] = 'Tu pedido con fotos: ' . pedido_url($p);
    $l[] = '';
    $l[] = '¿Tienes dudas? Responde a este correo. — ' . TIENDA_NOMBRE;
    return implode("\n", $l) . "\n";
}

/** Asunto, HTML, texto y fotos de la confirmación de la clienta. */
function correo_clienta_partes(array $p, bool $prueba = false): array
{
    [$cids, $imagenes] = correo_fotos_pedido($p);
    $imagenes = correo_logo() + $imagenes;
    $asunto = ($prueba ? '[Prueba] ' : '') . (($p['estado'] ?? '') !== 'pagado'
        ? 'Recibimos tu pedido ' . $p['id'] . ' · ' . dinero($p['total'])
        : (pedido_es_transferencia($p) ? 'Ya recibimos tu pago' : 'Tu pago quedó aprobado') . ' · Pedido ' . $p['id'] . ' · ' . dinero($p['total']));
    return [$asunto, correo_clienta_html($p, $cids, $prueba), correo_clienta_texto($p, $prueba), $imagenes];
}

/** Manda la confirmación a la clienta (a su correo del pedido). '' si salió; 'sin-correo' si no hay correo de la tienda o de la clienta. */
function correo_avisar_clienta(array $pedido, string $para = '', bool $prueba = false): string
{
    $para = $para !== '' ? $para : trim((string) ($pedido['correo'] ?? ''));
    if (!correo_listo() || !filter_var($para, FILTER_VALIDATE_EMAIL)) return 'sin-correo';
    [$asunto, $html, $texto, $imagenes] = correo_clienta_partes($pedido, $prueba);
    return correo_enviar(correo_config(), $para, $asunto, $html, $texto, $imagenes);
}

/** Después de guardar un pedido: la confirmación para la clienta, una sola vez, y se anota si salió. */
function correo_confirmar_a_clienta(string $id): void
{
    $p = pedido_buscar($id);
    if (!$p || ($p['aviso_clienta'] ?? '') === 'enviado') return;
    $r = correo_avisar_clienta($p);
    if ($r !== 'sin-correo') pedido_cambiar($id, ['aviso_clienta' => $r === '' ? 'enviado' : 'fallo']);
}

/** Un pedido de ejemplo para el correo de prueba (con productos reales de la tienda, sin tocar nada). */
function correo_pedido_ejemplo(): array
{
    $items = [];
    foreach (array_slice(productos_visibles(), 0, 2) as $x) {
        $items[] = ['id' => $x['id'], 'nombre' => $x['nombre'], 'talla' => (string) ($x['tallas'][0] ?? ''), 'cantidad' => 1, 'precio' => (float) $x['precio'], 'foto' => (string) ($x['fotos'][0]['sm'] ?? '')];
    }
    if (!$items) $items[] = ['id' => 'ejemplo', 'nombre' => 'Producto de ejemplo', 'talla' => '', 'cantidad' => 1, 'precio' => 500.0, 'foto' => ''];
    return [
        'id' => 'MJ-' . date('md') . '-PRUEBA', 'clave' => '', 'nombre' => 'Clienta de Ejemplo', 'telefono' => '', 'correo' => '', 'cuenta' => '',
        'items' => $items, 'total' => array_sum(array_map(fn($it) => $it['precio'] * $it['cantidad'], $items)),
        'pago' => 'transferencia', 'estado' => 'espera', 'metodo' => '', 'meses' => 0, 'mp_pago' => '', 'pagado_en' => '', 'creado' => date('c'), 'nota' => '',
    ];
}
