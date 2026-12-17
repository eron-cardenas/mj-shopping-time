<?php
/* MJ Shopping Time — pagos con tarjeta por Mercado Pago (Checkout Pro).
   La clave de Mercado Pago (Access Token) vive solo en datos/ajustes.php y solo viaja del servidor
   a Mercado Pago; nunca se manda al navegador. La persona paga en la página segura de Mercado Pago
   (la tienda nunca ve ni guarda datos de tarjetas) y luego regresa a pedido.php.
   El estado del pago SIEMPRE se pregunta a Mercado Pago; nunca se cree lo que diga la dirección. */
declare(strict_types=1);
require_once __DIR__ . '/pedidos.php';
require_once __DIR__ . '/correo.php';

const MIMI_MP_BASE = 'https://api.mercadopago.com/';
const MP_MESES = [1, 3, 6, 9, 12];

/** ¿Se muestra el botón "Pagar con tarjeta"? */
function mp_activo(): bool
{
    $a = ajustes();
    return !empty($a['mp_activo']) && (string) ($a['mp_token'] ?? '') !== '' && function_exists('curl_init');
}
function mp_prueba(): bool
{
    return strncmp((string) (ajustes()['mp_token'] ?? ''), 'TEST-', 5) === 0;
}
function mp_meses(): int
{
    $m = (int) (ajustes()['mp_meses'] ?? 3);
    return in_array($m, MP_MESES, true) ? $m : 3;
}
/** ¿Se ofrecen meses en la tienda? (siempre CON intereses: los paga quien compra, no la dueña) */
function mp_hay_meses(): bool
{
    return mp_activo() && mp_meses() > 1;
}
/** Cuántos meses se ofrecen en una compra (con intereses no hay monto mínimo: a la dueña no le cuesta). */
function mp_meses_para(float $total): int
{
    return mp_meses();
}

/*
 * Vista previa: mientras el pago con tarjeta está apagado, la tienda enseña igual los meses y el botón
 * "Pagar con tarjeta" (lo pidió la dueña, para ver el avance). No se cobra nada: el botón no abre
 * Mercado Pago. En la Mac explica cómo encenderlo; en internet le dice a la clienta que llega muy pronto
 * y que por ahora pague con transferencia. SiriTime tampoco promete que ya se puede pagar con tarjeta.
 */
function mp_vista_previa(): bool
{
    return !mp_activo();
}
/** ¿Se enseña el pago con tarjeta? (de verdad, o como vista previa en la casa) */
function mp_mostrar(): bool
{
    return mp_activo() || mp_vista_previa();
}
/** ¿Se enseña el pago a meses (con intereses)? */
function mp_meses_anuncio(): bool
{
    return mp_mostrar() && mp_meses() > 1;
}

/**
 * Interés que cobra Mercado Pago a quien compra por pagar a meses (porcentaje sobre el precio),
 * el más bajo entre los bancos. Lo da Mercado Pago con la clave de la dueña y se guarda 12 horas.
 * Sin clave (o si Mercado Pago no lo da) es null: entonces la tienda dice "$X al mes + intereses".
 */
function mp_interes(): ?float
{
    static $memo = false;
    if ($memo !== false) return $memo;
    $memo = null;
    $meses = mp_meses();
    if ($meses < 2 || (string) (ajustes()['mp_token'] ?? '') === '' || !function_exists('curl_init')) return null;
    $guardado = leer_privado('mp-interes.php', []);
    $vigente = ($guardado['meses'] ?? 0) === $meses && isset($guardado['tasa']) && is_numeric($guardado['tasa']);
    $edad = time() - (int) ($guardado['cuando'] ?? 0);
    if ($vigente && $edad < 12 * 3600) return $memo = (float) $guardado['tasa'];
    if ($edad >= 15 * 60) {
        // Se marca antes de preguntar, para que dos visitas al mismo tiempo no le pregunten las dos a Mercado Pago.
        guardar_privado('mp-interes.php', ['meses' => $guardado['meses'] ?? $meses, 'tasa' => $guardado['tasa'] ?? null, 'cuando' => time()]);
        $tasa = mp_interes_preguntar($meses);
        if ($tasa !== null) {
            guardar_privado('mp-interes.php', ['meses' => $meses, 'tasa' => $tasa, 'cuando' => time()]);
            return $memo = $tasa;
        }
    }
    // Si Mercado Pago no contestó, sirve el último dato hasta por 7 días.
    return $memo = ($vigente && $edad < 7 * 86400) ? (float) $guardado['tasa'] : null;
}
/** Pregunta a Mercado Pago las mensualidades de una compra de $1,000 con Visa y Mastercard de crédito. */
function mp_interes_preguntar(int $meses): ?float
{
    $menor = null;
    foreach (['visa', 'master'] as $marca) {
        $r = mp_llamar('GET', 'v1/payment_methods/installments?' . http_build_query([
            'amount' => 1000, 'payment_method_id' => $marca, 'payment_type_id' => 'credit_card',
        ]), null, null, 5);
        if ($r['http'] !== 200 || !is_array($r['datos'])) continue;
        foreach ($r['datos'] as $opcion) {
            foreach ((array) ($opcion['payer_costs'] ?? []) as $c) {
                if ((int) ($c['installments'] ?? 0) !== $meses) continue;
                $tasa = (float) ($c['installment_rate'] ?? 0);
                // 0% sería una promoción del banco (sin intereses): no se anuncia como el interés normal.
                if ($tasa > 0 && $tasa < 80 && ($menor === null || $tasa < $menor)) $menor = round($tasa, 2);
            }
        }
    }
    return $menor;
}
/** "$366.67" o "$367": cantidad de dinero con centavos solo si hacen falta. */
function mp_pesos(float $n): string
{
    $n = round($n, 2);
    return fmod($n, 1.0) > 0.004 ? '$' . number_format($n, 2, '.', ',') : dinero(round($n));
}
/**
 * Lo que se paga cada mes con intereses.
 * ['meses' => 3, 'cuota' => '$366.67', 'exacta' => true] si Mercado Pago dio el interés;
 * si no, 'cuota' es el precio entre los meses y 'exacta' es false (se muestra "+ intereses").
 */
function mp_mensualidad(float $precio): array
{
    $meses = max(1, mp_meses());
    $tasa = mp_interes();
    $total = $tasa !== null ? $precio * (1 + $tasa / 100) : $precio;
    return ['meses' => $meses, 'cuota' => mp_pesos($total / $meses), 'exacta' => $tasa !== null];
}
/** Texto corto: "3 meses desde $366.67 con intereses" o "3 meses de $333.33 + intereses". */
function mp_mensualidad_texto(float $precio): string
{
    $m = mp_mensualidad($precio);
    return $m['exacta'] ? $m['meses'] . ' meses desde ' . $m['cuota'] . ' con intereses' : $m['meses'] . ' meses de ' . $m['cuota'] . ' + intereses';
}
/** "hasta 3 meses con intereses" */
function mp_meses_nombre(): string
{
    return 'hasta ' . mp_meses() . ' meses con intereses';
}

/**
 * Llama a Mercado Pago. Devuelve ['http' => código, 'datos' => respuesta decodificada].
 * http 0 = no hubo conexión.
 */
function mp_llamar(string $metodo, string $ruta, ?array $cuerpo = null, ?string $token = null, int $espera = 15): array
{
    $token = $token ?? (string) (ajustes()['mp_token'] ?? '');
    if (!function_exists('curl_init') || $token === '') return ['http' => 0, 'datos' => []];
    $ch = curl_init(MIMI_MP_BASE . ltrim($ruta, '/'));
    $cabeceras = ['Accept: application/json', 'Authorization: Bearer ' . $token];
    $opciones = [
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT => $espera,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if ($cuerpo !== null) {
        $cabeceras[] = 'Content-Type: application/json';
        // Mercado Pago pide una marca única por intento: si la conexión se corta y se repite, no cobra dos veces.
        $u = random_bytes(16);
        $u[6] = chr((ord($u[6]) & 0x0f) | 0x40);
        $u[8] = chr((ord($u[8]) & 0x3f) | 0x80);
        $cabeceras[] = 'X-Idempotency-Key: ' . vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($u), 4));
        $opciones[CURLOPT_POSTFIELDS] = json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    $opciones[CURLOPT_HTTPHEADER] = $cabeceras;
    curl_setopt_array($ch, $opciones);
    $texto = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($texto === false || curl_errno($ch)) return ['http' => 0, 'datos' => []];
    $datos = json_decode((string) $texto, true);
    if (!is_array($datos)) $datos = [];
    if ($http < 200 || $http >= 300) {
        // Para la dueña o el técnico: queda en el registro del servidor, sin la clave.
        error_log('[MJ Shopping Time] Mercado Pago respondió ' . $http . ' en ' . strtok($ruta, '?') . ': ' . mb_substr((string) ($datos['message'] ?? ''), 0, 200));
    }
    return ['http' => $http, 'datos' => $datos];
}

/** Revisa que la clave funcione. tipo: ok | clave | red | curl */
function mp_probar(string $token): array
{
    if (!function_exists('curl_init')) return ['tipo' => 'curl', 'mensaje' => 'El servidor no tiene activada la conexión que necesitan los pagos (cURL). Pide a tu hosting que la active.'];
    $r = mp_llamar('GET', 'users/me', null, $token, 12);
    if ($r['http'] === 200) {
        $sitio = (string) ($r['datos']['site_id'] ?? '');
        if ($sitio !== '' && $sitio !== 'MLM') {
            return ['tipo' => 'clave', 'mensaje' => 'Esa clave es de una cuenta de Mercado Pago de otro país. Usa la de tu cuenta de México.'];
        }
        $quien = trim((string) ($r['datos']['nickname'] ?? ''));
        // Las claves de "Credenciales de prueba" ya empiezan con APP_USR- igual que las reales; si Mercado Pago
        // dice que la cuenta es de prueba, no se guarda: en la tienda en línea los pagos reales fallarían.
        if (in_array('test_user', (array) ($r['datos']['tags'] ?? []), true) || stripos($quien, 'TESTUSER') === 0) {
            return ['tipo' => 'clave', 'mensaje' => 'Esa clave es de prueba: no cobra de verdad. Copia el Access Token de “Credenciales de producción” en Mercado Pago.'];
        }
        return ['tipo' => 'ok', 'mensaje' => 'La clave funciona' . ($quien !== '' ? ' (cuenta ' . $quien . ')' : '') . '.'];
    }
    if ($r['http'] === 0) return ['tipo' => 'red', 'mensaje' => 'No se pudo conectar con Mercado Pago para revisar la clave. Intenta de nuevo en un momento.'];
    if ($r['http'] >= 500) return ['tipo' => 'red', 'mensaje' => 'Mercado Pago no respondió bien en este momento. Intenta de nuevo en un rato.'];
    return ['tipo' => 'clave', 'mensaje' => 'Mercado Pago no aceptó la clave. Revisa que copiaste el “Access Token” completo, sin espacios.'];
}

/** ¿La tienda está en una dirección pública con candado (https)? Mercado Pago solo avisa a direcciones así. */
function mp_sitio_publico(): bool
{
    return sitio_publico();
}

/** "1200.00": así pide Mercado Pago las cantidades de dinero. */
function mp_monto(float $n): string
{
    return number_format(round($n, 2), 2, '.', '');
}

/**
 * Crea el cobro en Mercado Pago (Checkout Pro con "orders", la forma nueva que recomienda Mercado Pago).
 * Devuelve la dirección de la página de pago o '' si no se pudo.
 * Los avisos de pago llegan a pago-mp.php: esa dirección se pone una vez en Mercado Pago
 * (Tus integraciones → la aplicación → Webhooks, evento "Order"). Si no llegan, la tienda pregunta sola
 * cuando la persona regresa y cuando la dueña abre Pedidos.
 */
function mp_crear_cobro(array $pedido): string
{
    $publico = mp_sitio_publico();
    $vuelta = url_absoluta('pedido.php?' . http_build_query(['id' => $pedido['id'], 'k' => $pedido['clave']]));
    $items = [];
    $suma = 0;   // en centavos, para que el total cuadre exacto con las piezas (Mercado Pago lo exige)
    foreach ($pedido['items'] as $it) {
        $centavos = (int) round((float) $it['precio'] * 100);
        $cantidad = max(1, (int) $it['cantidad']);
        $item = [
            'external_code' => mb_substr((string) $it['id'], 0, 60),
            'title' => mb_substr($it['nombre'] . ($it['talla'] !== '' ? ' (talla ' . $it['talla'] . ')' : ''), 0, 150),
            'quantity' => $cantidad,
            'unit_price' => mp_monto($centavos / 100),
        ];
        if ($publico && !empty($it['foto'])) $item['picture_url'] = url_absoluta($it['foto']);
        $items[] = $item;
        $suma += $centavos * $cantidad;
    }
    if (!$items || abs($suma - (int) round((float) $pedido['total'] * 100)) > 1) {
        error_log('[MJ Shopping Time] El total del pedido ' . $pedido['id'] . ' no cuadra con sus piezas; no se abrió el pago.');
        return '';
    }
    $config = [
        'statement_descriptor' => 'MJ SHOPPING',
        'payment_method' => [
            // Tarjetas de crédito y débito (y saldo de Mercado Pago). Efectivo y transferencias se atienden por WhatsApp.
            'not_allowed_types' => ['ticket', 'atm', 'bank_transfer'],
            // Hasta los meses que eligió la dueña, con intereses (los paga quien compra).
            'max_installments' => mp_meses_para((float) $pedido['total']),
        ],
    ];
    if ($publico) {
        $config['online'] = ['success_url' => $vuelta, 'pending_url' => $vuelta, 'failure_url' => $vuelta, 'auto_return' => 'approved'];
    }
    $cuerpo = [
        'type' => 'online',
        'processing_mode' => 'manual',
        'total_amount' => mp_monto($suma / 100),
        'external_reference' => $pedido['id'],
        'description' => 'Pedido ' . $pedido['id'] . ' en ' . TIENDA_NOMBRE,
        'expiration_time' => 'P2D',
        'items' => $items,
        'config' => $config,
    ];
    $correo = (string) ($pedido['correo'] ?? '');
    if ($correo !== '' && filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $cuerpo['payer'] = ['email' => $correo];
        $nombre = trim((string) $pedido['nombre']);
        if ($nombre !== '') $cuerpo['payer']['first_name'] = mb_substr(explode(' ', $nombre)[0], 0, 40);
    }
    $r = mp_llamar('POST', 'v1/orders', $cuerpo);
    if ($r['http'] < 200 || $r['http'] >= 300) return '';
    $url = (string) ($r['datos']['checkout_url'] ?? '');
    $orden = (string) ($r['datos']['id'] ?? '');
    if (!mp_es_orden($orden) || !preg_match('#^https://([a-z0-9-]+\.)*mercadopago\.com(\.mx)?/#i', $url)) return '';
    pedido_cambiar($pedido['id'], ['mp_orden' => $orden]);
    return $url;
}

/** ¿Parece un número de cobro de Mercado Pago? ("ORD01J49MMW3SSBK5PSV3DFR32959") */
function mp_es_orden(string $id): bool
{
    return (bool) preg_match('/^ORD[A-Z0-9]{8,60}$/', $id);
}

/** Traduce el estado del cobro de Mercado Pago al de la tienda. null = todavía no paga (se queda como está). */
function mp_estado(string $status): ?string
{
    switch ($status) {
        case 'processed': return 'pagado';
        case 'failed': return 'rechazado';
        case 'canceled':
        case 'expired': return 'cancelado';
        case 'refunded':
        case 'charged_back': return 'reembolsado';
        case 'created': return null;
        default: return 'revision'; // processing, action_required y cualquier otro: que la dueña lo revise
    }
}

/**
 * Pregunta a Mercado Pago por un cobro y actualiza el pedido que le corresponde.
 * Si $pedido_id viene, el cobro tiene que ser de ese pedido. Devuelve el pedido actualizado o null.
 */
function mp_revisar_orden(string $orden_id, ?string $pedido_id = null, int $espera = 15): ?array
{
    if (!mp_es_orden($orden_id)) return null;
    $r = mp_llamar('GET', 'v1/orders/' . $orden_id, null, null, $espera);
    if ($r['http'] !== 200) return null;
    return mp_aplicar_orden($r['datos'], $pedido_id);
}

/**
 * Revisa con Mercado Pago cómo va el pago de un pedido con tarjeta.
 * Usa el número de cobro que guardó la tienda; si no lo tiene, prueba el que trae la dirección de regreso
 * (solo si es de este mismo pedido) y, al final, lo busca por número de pedido.
 */
function mp_revisar_pedido(array $pedido, string $pista = '', int $espera = 15): ?array
{
    $orden = (string) ($pedido['mp_orden'] ?? '');
    if (mp_es_orden($orden)) return mp_revisar_orden($orden, $pedido['id'], $espera);
    if (mp_es_orden($pista)) {
        $r = mp_revisar_orden($pista, $pedido['id'], $espera);
        if ($r) return $r;
    }
    $desde = max((int) strtotime((string) $pedido['creado']) - 3600, time() - 29 * 86400);
    $r = mp_llamar('GET', 'v1/orders?' . http_build_query([
        'external_reference' => $pedido['id'],
        'begin_date' => gmdate('Y-m-d\TH:i:s\Z', $desde),
        'end_date' => gmdate('Y-m-d\TH:i:s\Z'),
        'limit' => 10,
    ]), null, null, $espera);
    if ($r['http'] !== 200 || !is_array($r['datos']['data'] ?? null)) return null;
    $mejor = null;
    foreach ($r['datos']['data'] as $o) {
        if (!is_array($o) || ($o['external_reference'] ?? '') !== $pedido['id']) continue;
        if (($o['status'] ?? '') === 'processed') { $mejor = $o; break; }
        if ($mejor === null) $mejor = $o;
    }
    if (!$mejor) return pedido_buscar($pedido['id']);
    // La búsqueda trae el resumen; el detalle completo (con el monto pagado) se pide por su número.
    return mp_revisar_orden((string) ($mejor['id'] ?? ''), $pedido['id'], $espera);
}

/**
 * Red de seguridad por si el aviso de Mercado Pago no llegó: al abrir Pedidos se revisan solos
 * (pocos a la vez) los pagos con tarjeta recientes que siguen sin resolverse.
 */
function mp_revisar_pendientes(int $maximo = 3): void
{
    if ((string) (ajustes()['mp_token'] ?? '') === '') return;
    $ahora = time();
    $inicio = microtime(true);
    $cuantos = 0;
    foreach (array_reverse(pedidos_todos()) as $p) {
        // Pocos y rápido: que el panel nunca se quede esperando a Mercado Pago.
        if ($cuantos >= $maximo || microtime(true) - $inicio > 6) break;
        if (pedido_es_transferencia($p) || !in_array($p['estado'] ?? '', ['creado', 'revision'], true)) continue;
        if ($ahora - (int) strtotime((string) $p['creado']) > 3 * 86400) continue;
        if ($ahora - (int) ($p['revisado'] ?? 0) < 120) continue;
        pedido_cambiar($p['id'], ['revisado' => $ahora]);
        mp_revisar_pedido($p, '', 4);
        $cuantos++;
    }
}

/** Aplica al pedido lo que dice Mercado Pago de su cobro (estado, tarjeta, meses, datos de quien pagó). */
function mp_aplicar_orden(array $orden, ?string $pedido_id): ?array
{
    $ref = (string) ($orden['external_reference'] ?? '');
    $orden_id = (string) ($orden['id'] ?? '');
    if ($ref === '' || !mp_es_orden($orden_id) || ($pedido_id !== null && $ref !== $pedido_id)) return null;
    $nuevo = mp_estado((string) ($orden['status'] ?? ''));
    // El pago que cuenta: el último aprobado, o si no hay, el último intento.
    $pago = [];
    foreach ((array) ($orden['transactions']['payments'] ?? []) as $t) {
        if (!is_array($t)) continue;
        if (($t['status'] ?? '') === 'processed' || !$pago || ($pago['status'] ?? '') !== 'processed') $pago = $t;
    }
    // El número de operación que la dueña ve en su Mercado Pago.
    $operacion = $pago['reference']['id'] ?? ($pago['reference_id'] ?? ($pago['id'] ?? ''));
    $operacion = is_scalar($operacion) ? mb_substr((string) $operacion, 0, 40) : '';

    $resultado = pedidos_con_candado(function (array &$lista) use ($ref, $orden, $orden_id, $pago, $operacion, $nuevo) {
        foreach ($lista as $i => $p) {
            if (($p['id'] ?? '') !== $ref) continue;
            if ($nuevo === null) {
                // Todavía no paga: solo se recuerda el número de cobro.
                $lista[$i] = array_merge($p, ['mp_orden' => $orden_id, 'revisado' => time()]);
                return [$lista[$i], false];
            }
            // Un rechazo o vencimiento que llega tarde no borra un pago que ya se aprobó.
            if ($p['estado'] === 'pagado' && in_array($nuevo, ['rechazado', 'cancelado', 'revision'], true)) return [$p, false];
            $cambios = ['estado' => $nuevo, 'mp_orden' => $orden_id, 'revisado' => time()];
            if (!empty($pago['payment_method']['id'])) {
                $cambios['mp_pago'] = $operacion;
                $cambios['metodo'] = mb_substr((string) $pago['payment_method']['id'], 0, 30);
                $cambios['meses'] = max(1, (int) ($pago['payment_method']['installments'] ?? 1));
            }
            // Si no dejaron nombre o WhatsApp en el carrito, se toman los que trae el cobro.
            $payer = is_array($orden['payer'] ?? null) ? $orden['payer'] : [];
            if (trim((string) $p['nombre']) === '') {
                $titular = ($payer['first_name'] ?? '') . ' ' . ($payer['last_name'] ?? '');
                $titular = mb_substr(trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F<>]/u', '', (string) $titular) ?? '') ?? ''), 0, 60);
                if (mb_strlen($titular) >= 2) $cambios['nombre'] = mb_convert_case(mb_strtolower($titular), MB_CASE_TITLE);
            }
            if ((string) $p['telefono'] === '') {
                $t = preg_replace('/\D/', '', (string) ($payer['phone']['area_code'] ?? '') . (string) ($payer['phone']['number'] ?? '')) ?? '';
                if (strlen($t) === 12 && strncmp($t, '52', 2) === 0) $t = substr($t, 2);
                if (strlen($t) === 10) $cambios['telefono'] = $t;
            }
            $correo = (string) ($payer['email'] ?? '');
            if ($correo !== '' && filter_var($correo, FILTER_VALIDATE_EMAIL) && mb_strlen($correo) <= 120) $cambios['correo'] = $correo;
            $monto = round((float) ($orden['total_paid_amount'] ?? 0), 2);
            $parcial = ($orden['status_detail'] ?? '') === 'partially_refunded';
            if ($parcial) {
                $cambios['nota'] = 'Se devolvió una parte del dinero desde Mercado Pago.';
            } elseif ($nuevo === 'pagado' && ((string) ($orden['currency'] ?? '') !== 'MXN' || abs($monto - (float) $p['total']) > 0.01)) {
                $cambios['estado'] = 'revision';
                $cambios['nota'] = 'El monto pagado ($' . number_format($monto, 2) . ') no coincide con el pedido. Revísalo en Mercado Pago.';
            }
            if ($cambios['estado'] === 'pagado' && $p['pagado_en'] === '') {
                $cambios['pagado_en'] = date('c');
            }
            if ($nuevo === 'reembolsado' && !empty($p['piezas_descontadas'])) {
                $cambios['nota'] = 'Se devolvió el dinero. Si la pieza regresa, súmala de nuevo en Productos.';
            }
            $descontar = $cambios['estado'] === 'pagado' && empty($p['piezas_descontadas']);
            if ($descontar) $cambios['piezas_descontadas'] = true;
            $lista[$i] = array_merge($p, $cambios);
            return [$lista[$i], $descontar];
        }
        return null;
    });
    if (!is_array($resultado)) return null;
    [$pedido, $descontar] = $resultado;
    if ($descontar) {
        $faltan = pedido_descontar_piezas($pedido);
        if ($faltan) {
            $pedido = pedido_cambiar($pedido['id'], ['nota' => 'Ojo: cuando se pagó, ya no había suficientes piezas de: ' . implode(', ', $faltan) . '. Habla con la persona para cambiarlo o devolver el dinero.']) ?? $pedido;
        }
        // Aviso de venta por correo (una sola vez, junto con el descuento de piezas).
        $r = correo_avisar_venta($pedido);
        if ($r !== 'sin-correo') $pedido = pedido_cambiar($pedido['id'], ['aviso_correo' => $r === '' ? 'enviado' : 'fallo']) ?? $pedido;
        // Su confirmación a la clienta (al correo de su cuenta o el que le dio a Mercado Pago). Sale al final, sin hacer esperar su página.
        if (filter_var((string) ($pedido['correo'] ?? ''), FILTER_VALIDATE_EMAIL)) {
            $id = $pedido['id'];
            register_shutdown_function(function () use ($id) {
                if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
                correo_confirmar_a_clienta($id);
            });
        }
    }
    return $pedido;
}
