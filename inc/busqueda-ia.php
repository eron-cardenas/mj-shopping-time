<?php
/* MJ Shopping Time — buscador con IA.
   Con la clave de Google (la misma de SiriTime), la búsqueda completa se manda a Gemini junto con la lista de
   productos visibles, y Gemini elige cuáles sirven y en qué orden. Las respuestas se guardan 7 días
   (datos/busquedas/) para no repetir la misma pregunta. Si no hay clave, se pasa el límite o Google falla,
   la tienda usa su buscador normal. La clave nunca sale del servidor. */
declare(strict_types=1);
require_once __DIR__ . '/gemini.php';

const BUSCA_IA_POR_PERSONA = 30;   // búsquedas con IA por conexión…
const BUSCA_IA_VENTANA = 600;      // …cada 10 minutos
const BUSCA_IA_TOPE_DIA = 800;     // tope de toda la tienda por día (cuida el límite gratuito)
const BUSCA_IA_GUARDAR = 7 * 86400;

function busqueda_ia_disponible(): bool
{
    return (string) (ajustes()['gemini_key'] ?? '') !== '' && function_exists('curl_init');
}

/** Cuenta la búsqueda; false si esta conexión o la tienda ya pasaron su límite. */
function busqueda_ia_permitida(): bool
{
    $lock = @fopen(ruta_datos('busca-limite.lock'), 'c');
    if ($lock) flock($lock, LOCK_EX);
    $ahora = time();
    $hoy = date('Y-m-d');
    $d = leer_privado('busca-limite.php', ['dia' => $hoy, 'total' => 0, 'ips' => []]);
    if (($d['dia'] ?? '') !== $hoy) $d = ['dia' => $hoy, 'total' => 0, 'ips' => []];
    $ips = [];
    foreach ((array) $d['ips'] as $k => $t) {
        $vigentes = array_values(array_filter((array) $t, fn($x) => ($ahora - (int) $x) < BUSCA_IA_VENTANA));
        if ($vigentes) $ips[$k] = $vigentes;
    }
    $yo = hash('sha256', 'busca|' . (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    $ok = count($ips[$yo] ?? []) < BUSCA_IA_POR_PERSONA && (int) $d['total'] < BUSCA_IA_TOPE_DIA;
    if ($ok) {
        $ips[$yo][] = $ahora;
        $d['total'] = (int) $d['total'] + 1;
    }
    $d['ips'] = $ips;
    guardar_privado('busca-limite.php', $d);
    if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
    return $ok;
}

/** Solo deja ids que existen y están a la venta, sin repetir. */
function busqueda_ia_limpiar(array $r): array
{
    $validos = array_flip(array_column(productos_visibles(), 'id'));
    $ids = [];
    foreach ((array) ($r['ids'] ?? []) as $id) {
        if (is_string($id) && isset($validos[$id]) && !in_array($id, $ids, true)) $ids[] = $id;
    }
    $nota = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($r['nota'] ?? ''))) ?? '');
    return ['ids' => array_slice($ids, 0, 60), 'nota' => mb_substr($nota, 0, 110)];
}

/**
 * Busca con IA. Devuelve ['ids' => [...en orden...], 'nota' => 'lo que entendió'] o null para usar el buscador normal.
 */
function busqueda_ia(string $q): ?array
{
    $q = trim(preg_replace('/\s+/u', ' ', $q) ?? '');
    if ($q === '' || mb_strlen($q) > 80 || !busqueda_ia_disponible() || !productos_visibles()) return null;

    // 1. ¿Ya se buscó esto con el mismo catálogo?
    $firma = sha1(normaliza($q) . '|' . (int) @filemtime(ruta_datos('productos.json')) . '|' . MIMI_GEMINI_MODELO_LIGERO);
    $carpeta = ruta_datos('busquedas');
    $archivo = $carpeta . '/' . $firma . '.json';
    if (is_file($archivo) && (time() - (int) filemtime($archivo)) < BUSCA_IA_GUARDAR) {
        $guardado = json_decode((string) file_get_contents($archivo), true);
        if (is_array($guardado)) return busqueda_ia_limpiar($guardado);
    }
    if (!busqueda_ia_permitida()) return null;

    // 2. Lista corta de productos visibles
    $lineas = [];
    foreach (array_slice(productos_visibles(), 0, 400) as $p) {
        $desc = preg_replace('/\s+/', ' ', (string) $p['descripcion']) ?? '';
        if (mb_strlen($desc) > 160) $desc = mb_substr($desc, 0, 157) . '…';
        $lineas[] = implode(' | ', array_filter([
            $p['id'],
            $p['nombre'],
            'para ' . nombre_depto($p['depto']),
            nombre_cat($p['cat']),
            !empty($p['marca']) ? 'marca ' . $p['marca'] : '',
            '$' . (int) $p['precio'] . (descuento($p) ? ' (oferta, antes $' . (int) $p['precio_antes'] . ')' : ''),
            !empty($p['tallas']) ? 'tallas ' . implode(' ', $p['tallas']) : '',
            !empty($p['etiquetas']) ? implode(', ', $p['etiquetas']) : '',
            $desc,
        ]));
    }
    $reglas = "Eres el buscador de la tienda en línea MJ Shopping Time (México). Recibes lo que una persona escribió en el buscador "
        . "y la lista de productos a la venta (uno por renglón: id | nombre | para quién | sección | marca | precio en pesos | tallas | palabras | descripción).\n"
        . "Devuelve en \"ids\" los id de los productos que sí responden a lo que busca, del más al menos adecuado.\n"
        . "- Entiende sinónimos, errores de ortografía, plurales, palabras de México y frases completas (\"algo para regalarle a mi mamá\", \"tenis para correr\").\n"
        . "- Para quién: \"novia\", \"mamá\", \"esposa\" = Mujer; \"novio\", \"papá\" = Hombre. Unisex sirve para los dos.\n"
        . "- Respeta colores, marcas, ocasión y presupuesto (\"menos de 500\", \"barato\" = los de menor precio).\n"
        . "- Si nada de la lista sirve, devuelve \"ids\" vacío. Nunca inventes ids: usa solo los de la lista.\n"
        . "En \"nota\" escribe en español, en menos de 80 letras, qué entendiste (por ejemplo: Bolsas negras para mujer). Sin comillas ni emojis.";
    $cuerpo = [
        'systemInstruction' => ['parts' => [['text' => $reglas]]],
        'contents' => [['role' => 'user', 'parts' => [['text' => "Búsqueda: " . $q . "\n\nProductos:\n" . implode("\n", $lineas)]]]],
        'generationConfig' => [
            'maxOutputTokens' => 800,
            'responseMimeType' => 'application/json',
            'responseSchema' => [
                'type' => 'OBJECT',
                'properties' => [
                    'ids' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                    'nota' => ['type' => 'STRING'],
                ],
                'required' => ['ids', 'nota'],
            ],
            'thinkingConfig' => ['thinkingLevel' => 'low'],
        ],
    ];
    // El modelo ligero: mucho más uso gratis al día y deja las respuestas del principal para SiriTime.
    $r = gemini_llamar('POST', 'models/' . rawurlencode(MIMI_GEMINI_MODELO_LIGERO) . ':generateContent', $cuerpo, (string) ajustes()['gemini_key'], 9);
    if ($r['http'] !== 200) return null;
    $j = json_decode(gemini_texto($r['datos']), true);
    if (!is_array($j) || !isset($j['ids']) || !is_array($j['ids'])) return null;
    $limpio = busqueda_ia_limpiar($j);

    // 3. Guardar para la próxima vez (y de vez en cuando borrar las viejas)
    if (is_dir($carpeta) || @mkdir($carpeta, 0700, true)) {
        escribir_atomico($archivo, (string) json_encode($limpio, JSON_UNESCAPED_UNICODE));
        if (random_int(1, 50) === 1) {
            foreach ((array) glob($carpeta . '/*.json') as $f) {
                if (is_string($f) && (time() - (int) @filemtime($f)) > BUSCA_IA_GUARDAR) @unlink($f);
            }
        }
    }
    return $limpio;
}
