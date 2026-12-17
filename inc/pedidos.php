<?php
/* MJ Shopping Time — pedidos de la tienda: con tarjeta (Mercado Pago) o por transferencia (se acuerda por WhatsApp).
   Se guardan en datos/pedidos.json (carpeta privada). Cada cambio se hace con candado
   para que dos avisos de pago al mismo tiempo no se pisen. */
declare(strict_types=1);
require_once __DIR__ . '/pedido-fotos.php';

const PEDIDO_ESTADOS = [
    'creado' => 'Sin pagar',
    'espera' => 'Esperando transferencia',
    'revision' => 'Pago en revisión',
    'pagado' => 'Pagado',
    'rechazado' => 'Pago rechazado',
    'cancelado' => 'Cancelado',
    'reembolsado' => 'Reembolsado',
];

/**
 * Abre los pedidos con candado, deja que $fn los cambie y los guarda si cambiaron.
 * $fn recibe la lista por referencia y devuelve lo que se quiera regresar.
 */
function pedidos_con_candado(callable $fn)
{
    $lock = @fopen(ruta_datos('pedidos.lock'), 'c');
    if ($lock) flock($lock, LOCK_EX);
    try {
        $lista = pedidos_todos();
        $antes = $lista;
        $r = $fn($lista);
        if ($lista !== $antes) {
            $json = json_encode(['pedidos' => array_values($lista)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false || !escribir_atomico(ruta_datos('pedidos.json'), $json)) $r = null;
        }
        return $r;
    } finally {
        if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
    }
}
function pedidos_todos(): array
{
    $ruta = ruta_datos('pedidos.json');
    if (!is_file($ruta)) return [];
    $j = json_decode((string) file_get_contents($ruta), true);
    return is_array($j['pedidos'] ?? null) ? array_values(array_filter($j['pedidos'], 'is_array')) : [];
}
/** ¿Es un pedido por transferencia? (los de antes no tienen el dato: eran de tarjeta) */
function pedido_es_transferencia(array $p): bool
{
    return ($p['pago'] ?? '') === 'transferencia';
}
/** Dirección secreta del pedido (con su clave): la abre quien compró y la dueña desde WhatsApp o el correo. */
function pedido_url(array $p, bool $absoluta = true): string
{
    $ruta = 'pedido.php?' . http_build_query(['id' => $p['id'], 'k' => $p['clave']]);
    return $absoluta ? url_absoluta($ruta) : $ruta;
}
/** El mensaje de WhatsApp del pedido, con el enlace al final (así WhatsApp enseña la foto del pedido). */
function pedido_texto_whatsapp(array $p): string
{
    $l = [pedido_es_transferencia($p)
        ? 'Hola, quiero pagar por transferencia mi pedido ' . $p['id'] . ':'
        : 'Hola, es sobre mi pedido ' . $p['id'] . ':', ''];
    foreach ($p['items'] as $it) {
        $l[] = '• ' . $it['nombre'] . ($it['talla'] !== '' ? ' — Talla ' . $it['talla'] : '') . ' — ' . (int) $it['cantidad'] . ' × ' . dinero($it['precio']);
    }
    $l[] = '';
    $l[] = 'Total: ' . dinero($p['total']);
    if (trim((string) $p['nombre']) !== '') $l[] = 'Mi nombre: ' . $p['nombre'];
    $l[] = '';
    $l[] = 'Mi pedido con fotos: ' . pedido_url($p);
    return implode("\n", $l);
}

function pedido_buscar(string $id): ?array
{
    foreach (pedidos_todos() as $p) if (($p['id'] ?? '') === $id) return $p;
    return null;
}
/** Número de pedido corto y difícil de adivinar: MJ-1205-7K3QX9 */
function pedido_numero(): string
{
    $letras = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = '';
    for ($i = 0; $i < 6; $i++) $s .= $letras[random_int(0, strlen($letras) - 1)];
    return 'MJ-' . date('md') . '-' . $s;
}
function pedido_crear(array $datos): ?array
{
    $p = [
        'id' => pedido_numero(),
        'clave' => bin2hex(random_bytes(16)),
        'creado' => date('c'),
        'nombre' => $datos['nombre'],
        'telefono' => $datos['telefono'],
        'correo' => (string) ($datos['correo'] ?? ''),
        'cuenta' => (string) ($datos['cuenta'] ?? ''), // cuenta de cliente con sesión abierta al pagar ('' = sin cuenta)
        'navegador' => (string) ($datos['navegador'] ?? ''), // huella revuelta del navegador (para no repetir el mismo pedido)
        'items' => $datos['items'],
        'total' => $datos['total'],
        'pago' => ($datos['pago'] ?? '') === 'transferencia' ? 'transferencia' : 'tarjeta',
        'estado' => ($datos['pago'] ?? '') === 'transferencia' ? 'espera' : 'creado',
        'mp_orden' => '',   // número del cobro en Mercado Pago (ORD…)
        'mp_pago' => '',    // número de operación que la dueña ve en su Mercado Pago
        'metodo' => '',
        'meses' => 0,
        'pagado_en' => '',
        'piezas_descontadas' => false,
        'entregado' => false,
        'nota' => '',
    ];
    return pedidos_con_candado(function (array &$lista) use ($p) {
        // Los pedidos que nunca se pagaron se borran solos: los de tarjeta a los 30 días;
        // los de transferencia que nadie pagó, a los 60 (la dueña también los puede cancelar o borrar antes).
        $ahora = time();
        $lista = array_values(array_filter($lista, function ($x) use ($ahora) {
            $edad = $ahora - (int) strtotime((string) ($x['creado'] ?? ''));
            $estado = $x['estado'] ?? '';
            if (in_array($estado, ['creado', 'rechazado', 'cancelado'], true)) return $edad < 30 * 86400;
            if ($estado === 'espera') return $edad < 60 * 86400;
            return true;
        }));
        $lista[] = $p;
        pedido_fotos_limpiar(array_column($lista, 'id'));
        return $p;
    });
}
function pedido_cambiar(string $id, array $cambios): ?array
{
    return pedidos_con_candado(function (array &$lista) use ($id, $cambios) {
        foreach ($lista as $i => $p) {
            if (($p['id'] ?? '') === $id) { $lista[$i] = array_merge($p, $cambios); return $lista[$i]; }
        }
        return null;
    });
}

/**
 * Resta las piezas vendidas (una sola vez por pedido). Al llegar a 0 el producto deja de verse.
 * Devuelve los nombres de productos que ya no tenían suficientes piezas (por si dos personas pagaron la última).
 */
function pedido_descontar_piezas(array $pedido): array
{
    $cuantas = [];
    $nombres = [];
    foreach ($pedido['items'] as $it) {
        $cuantas[$it['id']] = ($cuantas[$it['id']] ?? 0) + (int) $it['cantidad'];
        $nombres[$it['id']] = $it['nombre'];
    }
    $faltan = [];
    $lock = @fopen(ruta_datos('productos.lock'), 'c');
    if ($lock) flock($lock, LOCK_EX);
    $lista = todos_los_productos();
    foreach ($lista as $i => $p) {
        if (!isset($cuantas[$p['id']])) continue;
        if (piezas($p) < $cuantas[$p['id']]) $faltan[] = $nombres[$p['id']];
        $lista[$i]['piezas'] = max(0, piezas($p) - $cuantas[$p['id']]);
        unset($cuantas[$p['id']]);
    }
    foreach (array_keys($cuantas) as $id) $faltan[] = $nombres[$id]; // el producto ya se borró
    guardar_productos($lista);
    if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
    return $faltan;
}

/* Topes contra pedidos falsos. Una clienta de verdad casi nunca hace más de 2 o 3 pedidos en un día,
   y la tienda no recibe 20 pedidos por transferencia en una hora. */
const PEDIDOS_POR_DIA = 10;            // pedidos por transferencia de un mismo celular o compu en 24 horas
const CORREOS_PEDIDOS_POR_HORA = 20;   // avisos por correo de pedidos nuevos, de toda la tienda junta, en una hora
const PIEZAS_POR_PEDIDO = 10;          // piezas por pedido por transferencia; para más, por WhatsApp

/**
 * Huella del navegador de quien compra: su navegador guarda un número al azar (sin datos personales)
 * y aquí solo se guarda revuelto. Sirve para reconocer si la misma persona ya hizo ese pedido.
 */
function pedido_huella(string $navegador): string
{
    return preg_match('/^[a-f0-9]{32}$/', $navegador) ? substr(hash('sha256', 'navegador|' . $navegador), 0, 24) : '';
}

/** Pedidos por transferencia que siguen esperando el pago, del más viejo al más nuevo. */
function pedidos_en_espera(): array
{
    return array_values(array_filter(pedidos_todos(), fn($p) => pedido_es_transferencia($p) && ($p['estado'] ?? '') === 'espera'));
}

/** Cuántas piezas pide de cada producto (juntando tallas) y el nombre de cada uno. */
function pedido_cuantas(array $items): array
{
    $n = [];
    $nombres = [];
    foreach ($items as $it) {
        $n[$it['id']] = ($n[$it['id']] ?? 0) + (int) $it['cantidad'];
        $nombres[$it['id']] = (string) $it['nombre'];
    }
    return [$n, $nombres];
}

/**
 * Antes de guardar un pedido por transferencia: ¿esta misma persona (mismo navegador o misma cuenta)
 * ya tiene uno esperando su pago con estas piezas?
 *  - ['igual' => pedido]: es exactamente el mismo pedido (tocó dos veces o lo volvió a hacer): se usa ese.
 *  - ['choca' => pedido, 'producto' => nombre]: ya pidió esa pieza y no alcanza para los dos pedidos.
 *  - []: todo bien.
 */
function pedido_repetido(array $items, string $huella, string $cuenta): array
{
    if ($huella === '' && $cuenta === '') return [];
    $mios = array_values(array_filter(pedidos_en_espera(), fn($p) =>
        ($huella !== '' && ($p['navegador'] ?? '') === $huella) || ($cuenta !== '' && ($p['cuenta'] ?? '') === $cuenta)));
    if (!$mios) return [];
    $firma = function (array $its): string {
        $f = array_map(fn($it) => $it['id'] . '|' . $it['talla'] . '|' . (int) $it['cantidad'], $its);
        sort($f);
        return implode(',', $f);
    };
    foreach (array_reverse($mios) as $p) {
        if ($firma($p['items']) === $firma($items)) return ['igual' => $p];
    }
    [$quiere, $nombres] = pedido_cuantas($items);
    foreach ($quiere as $id => $n) {
        $prod = buscar_producto((string) $id, true);
        $hay = $prod ? piezas($prod) : 0;
        $ya = 0;
        $donde = null;
        foreach ($mios as $p) {
            foreach ($p['items'] as $it) {
                if ($it['id'] === $id) { $ya += (int) $it['cantidad']; $donde = $donde ?? $p; }
            }
        }
        if ($ya > 0 && $ya + $n > $hay) return ['choca' => $donde, 'producto' => $nombres[$id]];
    }
    return [];
}

/**
 * De un pedido que espera su pago: los productos que ya no tienen piezas para él
 * (alguien más los pagó primero, o la dueña los quitó de la tienda). Regresa [id => nombre].
 */
function pedido_piezas_vendidas(array $pedido): array
{
    [$quiere, $nombres] = pedido_cuantas($pedido['items']);
    $faltan = [];
    foreach ($quiere as $id => $n) {
        $p = buscar_producto((string) $id, true);
        if (!$p || piezas($p) < $n) $faltan[$id] = $nombres[$id];
    }
    return $faltan;
}

/** Límite sencillo por conexión (para que nadie llene la tienda de pedidos falsos). */
function limite_conexion(string $nombre, int $max, int $ventana): bool
{
    return limite_contar($nombre, (string) ($_SERVER['REMOTE_ADDR'] ?? ''), $max, $ventana);
}
/** Límite de toda la tienda junta (no por persona): por ejemplo, cuántos correos de pedidos salen en una hora. */
function limite_tienda(string $nombre, int $max, int $ventana): bool
{
    return limite_contar($nombre, 'toda-la-tienda', $max, $ventana);
}
function limite_contar(string $nombre, string $quien, int $max, int $ventana): bool
{
    $archivo = 'limite-' . preg_replace('/[^a-z]/', '', $nombre) . '.php';
    $lock = @fopen(ruta_datos($archivo . '.lock'), 'c');
    if ($lock) flock($lock, LOCK_EX);
    $ahora = time();
    $todos = [];
    foreach (leer_privado($archivo, []) as $k => $t) {
        $vigentes = array_values(array_filter((array) $t, fn($x) => ($ahora - (int) $x) < $ventana));
        if ($vigentes) $todos[$k] = $vigentes;
    }
    $yo = hash('sha256', $nombre . '|' . $quien);
    $ok = count($todos[$yo] ?? []) < $max;
    if ($ok) $todos[$yo][] = $ahora;
    guardar_privado($archivo, $todos);
    if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
    return $ok;
}
