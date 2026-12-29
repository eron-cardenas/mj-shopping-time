<?php
/* MJ Shopping Time — núcleo: datos de la tienda y utilidades compartidas. */
declare(strict_types=1);
date_default_timezone_set('America/Mexico_City');
if (!headers_sent()) header_remove('X-Powered-By');

const MIMI_VERSION = '20261211a';
/**
 * Marca de versión de un archivo de estilo o de código (styles.css, main.js…): cambia sola cada vez
 * que el archivo cambia. Así el navegador de la clienta puede guardarlo un año (carga más rápido)
 * y nunca se queda con uno viejo.
 */
function v_archivo(string $ruta): string
{
    $t = @filemtime(dirname(__DIR__) . '/' . ltrim($ruta, '/'));
    return MIMI_VERSION . ($t ? '.' . base_convert((string) $t, 10, 36) : '');
}
define('MIMI_RAIZ', dirname(__DIR__));
require_once __DIR__ . '/seguridad.php';

/* Una dirección con algo de más después de la página (por ejemplo /cuenta.php/admin) se veía sin diseño,
   porque el navegador buscaba los estilos en el lugar equivocado. Se manda a la página limpia; si lo de más
   empieza con /admin, al panel (es el error más común al querer entrar al panel). */
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    $mimi_script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $mimi_ruta = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if ($mimi_script !== '' && str_ends_with($mimi_script, '.php') && str_starts_with($mimi_ruta, $mimi_script . '/')) {
        $mimi_extra = substr($mimi_ruta, strlen($mimi_script));
        $mimi_en_raiz = dirname((string) realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''))) === MIMI_RAIZ;
        if ($mimi_en_raiz && preg_match('#^/admin(/|$)#i', $mimi_extra)) {
            $mimi_destino = rtrim(str_replace('\\', '/', dirname($mimi_script)), '/') . '/admin/';
        } else {
            $q = (string) ($_SERVER['QUERY_STRING'] ?? '');
            $mimi_destino = $mimi_script . ($q !== '' ? '?' . $q : '');
        }
        header('Location: ' . $mimi_destino, true, 302);
        exit;
    }
    unset($mimi_script, $mimi_ruta);
}
const MIMI_POR_PAGINA = 12;
const MIMI_TALLAS = ['XS', 'S', 'M', 'L', 'XL'];
const MIMI_MAX_FOTOS = 8;

const TIENDA_NOMBRE = 'MJ Shopping Time';
const TIENDA_LEMA = 'Bolsos, ropa y calzado original';
/** Código con el que Google comprueba que la tienda es nuestra (Search Console, cuenta de la tienda). No quitarlo:
    si se quita, Google deja de reconocerla. Va junto con el archivo googlefb0450edd853496a.html. */
const GOOGLE_VERIFICACION = 'RePdBCMZlnXsPUzHG4aNiePwapzWtOCyd_ZjYwLFR-A';
/** Código con el que Bing comprueba que la tienda es nuestra (Bing Webmaster Tools, cuenta de la tienda). No quitarlo. */
const BING_VERIFICACION = 'B874416FD7B2E61C198924002C4A279C';
/** Otras formas en que la gente escribe el nombre de la tienda (para que los buscadores sepan que es la misma). */
const TIENDA_OTROS_NOMBRES = ['mjshoppingtime', 'MJShoppingTime', 'MJ ShoppingTime', 'MJ Shopping', 'mjshoppingtime.com', 'MJ Shopping Time tienda'];
/** Correo de la tienda: se enseña en la página y desde ahí salen los avisos de pedidos. */
const TIENDA_CORREO = 'mjshoppingtime@gmail.com';

/* Asistente con IA (Google Gemini). Los modelos se cambian solo aquí.
   Con la clave gratis, el modelo principal da solo 20 respuestas al día (contadas por Google, por modelo)
   y a veces tarda de 20 a 40 segundos en contestar (medido el 2026-12-16; otras veces 3). El ligero contesta
   en 1 a 3 segundos y tiene mucho más uso gratis. Por eso SiriTime y la búsqueda inteligente usan primero
   el ligero; SiriTime usa el principal solo si al ligero se le acabó el uso del día o falló, y no
   espera a ninguno más de 8 segundos (CHAT_ESPERA, en chat.php). Si los dos fallan, SiriTime contesta en su modo básico y el
   buscador busca normal. */
const MIMI_GEMINI_MODELO = 'gemini-3.6-flash';
const MIMI_GEMINI_MODELO_LIGERO = 'gemini-3.1-flash-lite';
const MIMI_GEMINI_BASE = 'https://generativelanguage.googleapis.com/v1beta/';

/** Para quién es cada producto. "Unisex" aparece en Mujer y en Hombre. */
const DEPTOS = [
    'mujer' => 'Mujer',
    'hombre' => 'Hombre',
    'unisex' => 'Unisex',
];

/** Secciones del catálogo, en el orden en que se muestran. */
const CATEGORIAS = [
    'blusas' => 'Blusas',
    'playeras' => 'Playeras y camisas',
    'perfumes' => 'Lociones y perfumes',
    'cuidado' => 'Cremas y cuidado personal',
    'accesorios' => 'Accesorios',
    'calzado' => 'Tenis y calzado',
    'bolsas' => 'Bolsas y mochilas',
    'carteras' => 'Carteras',
    'sueteres' => 'Suéteres y chamarras',
    'lenceria' => 'Lencería',
    'gorras' => 'Gorras',
];
/** Marcas que se ofrecen en el panel (además de las que ya tengan los productos). */
const MIMI_MARCAS = ['Adidas', 'Bath & Body Works', 'Calvin Klein', 'Carolina Herrera', 'Coach', 'Guess', 'Kate Spade', 'Michael Kors',
    'Nike', 'Ralph Lauren', 'Steve Madden', 'Tommy Hilfiger', 'Versace', "Victoria's Secret"];

/** Secciones de ropa con tallas de letra (para mostrar la guía de tallas). */
const CATS_ROPA = ['blusas', 'playeras', 'sueteres', 'lenceria'];

/* ---------- Texto ---------- */
function h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function dinero($n): string
{
    return '$' . number_format((float) $n, 0, '.', ',');
}
function normaliza(string $s): string
{
    $s = mb_strtolower($s, 'UTF-8');
    return strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
}
function slug(string $s): string
{
    $s = preg_replace('/[^a-z0-9]+/', '-', normaliza($s)) ?? '';
    $s = trim($s, '-');
    return substr($s !== '' ? $s : 'producto', 0, 60);
}

/** Lee un parámetro de la URL como texto (ignora listas y valores raros). */
function param(string $k): string
{
    $v = $_GET[$k] ?? '';
    return is_string($v) ? trim($v) : '';
}

/* ---------- Archivos de datos ---------- */
function ruta_datos(string $archivo): string
{
    return MIMI_RAIZ . '/datos/' . $archivo;
}
function escribir_atomico(string $ruta, string $contenido): bool
{
    $tmp = $ruta . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (file_put_contents($tmp, $contenido, LOCK_EX) === false) return false;
    if (!rename($tmp, $ruta)) { @unlink($tmp); return false; }
    if (function_exists('opcache_invalidate')) @opcache_invalidate($ruta, true);
    return true;
}
/** Datos privados en .php: aunque alguien pidiera el archivo, el servidor no muestra nada. */
function leer_privado(string $archivo, array $defecto): array
{
    $ruta = ruta_datos($archivo);
    if (!is_file($ruta)) return $defecto;
    $v = include $ruta;
    return is_array($v) ? $v + $defecto : $defecto;
}
function guardar_privado(string $archivo, array $datos): bool
{
    return escribir_atomico(ruta_datos($archivo), "<?php\nreturn " . var_export($datos, true) . ";\n");
}

function ajustes(bool $recargar = false): array
{
    static $a = null;
    if ($a === null || $recargar) {
        $a = leer_privado('ajustes.php', ['whatsapp' => '', 'clave_hash' => '', 'cuentas' => [], 'gemini_key' => '', 'chat_activo' => true,
            'mp_token' => '', 'mp_activo' => false, 'mp_meses' => 3, 'mp_minimo' => 1200,
            'correo_servicio' => '', 'correo_usuario' => '', 'correo_clave' => '', 'correo_destino' => '']);
    }
    return $a;
}
function guardar_ajustes(array $nuevos): bool
{
    $a = array_merge(ajustes(), $nuevos);
    $ok = guardar_privado('ajustes.php', $a);
    ajustes(true);
    return $ok;
}
function whatsapp_numero(): string
{
    return preg_replace('/\D/', '', (string) (ajustes()['whatsapp'] ?? '')) ?? '';
}
/** SiriTime aparece para todas las visitas mientras la dueña no la apague en Ajustes. */
function chat_activo(): bool
{
    return !empty(ajustes()['chat_activo']);
}
/** Con clave de Google, SiriTime contesta con IA; sin clave, contesta en modo básico (buscador de la tienda). */
function chat_con_ia(): bool
{
    return chat_activo() && (string) (ajustes()['gemini_key'] ?? '') !== '';
}

/* ---------- Cuentas de administradora ---------- */
/**
 * Cuentas que pueden entrar al panel: [['usuario', 'nombre', 'hash', 'rol', 'creada'], …].
 * La contraseña de antes (una sola, sin usuario) se convierte en la cuenta "admin".
 */
function cuentas(): array
{
    $a = ajustes();
    $c = is_array($a['cuentas'] ?? null) ? array_values(array_filter($a['cuentas'], 'is_array')) : [];
    if (!$c && (string) ($a['clave_hash'] ?? '') !== '') {
        $c = [['usuario' => 'admin', 'nombre' => 'Administradora', 'hash' => (string) $a['clave_hash'], 'rol' => 'admin', 'creada' => date('Y-m-d')]];
        guardar_ajustes(['cuentas' => $c, 'clave_hash' => '']);
    }
    return $c;
}
function guardar_cuentas(array $c): bool
{
    return guardar_ajustes(['cuentas' => array_values($c), 'clave_hash' => '']);
}
function buscar_cuenta(string $usuario): ?array
{
    foreach (cuentas() as $c) {
        if (strcasecmp((string) ($c['usuario'] ?? ''), $usuario) === 0) return $c;
    }
    return null;
}
/** Usuario válido: letras, números, punto, guion; de 3 a 30. */
function usuario_valido(string $u): bool
{
    return (bool) preg_match('/^[a-z0-9][a-z0-9._-]{2,29}$/', $u);
}
/**
 * ¿Quien ve la tienda tiene abierta una sesión del panel? (para mostrarle el enlace "Panel").
 * Solo lee la sesión si ya existe su cookie; a las visitas normales no se les crea nada.
 */
function admin_visitante(): bool
{
    static $r = null;
    if ($r !== null) return $r;
    $r = false;
    $id = (string) ($_COOKIE['mimi_panel'] ?? '');
    if ($id === '' || !preg_match('/^[A-Za-z0-9,-]{20,128}$/', $id) || headers_sent() || session_status() !== PHP_SESSION_NONE) return $r;
    // Se lee con el id de la cookie, sin mandar cookies ni encabezados nuevos.
    session_name('mimi_panel');
    session_id($id);
    session_cache_limiter('');
    if (!@session_start(['use_cookies' => 0, 'read_and_close' => true])) return $r;
    $r = cuenta_de_sesion($_SESSION) !== null;
    $_SESSION = [];
    return $r;
}

/* ---------- Productos ---------- */
function todos_los_productos(): array
{
    $ruta = ruta_datos('productos.json');
    if (!is_file($ruta)) return [];
    $j = json_decode((string) file_get_contents($ruta), true);
    return is_array($j['productos'] ?? null) ? $j['productos'] : [];
}
/** Piezas disponibles. Si el producto no las tiene anotadas, cuenta como 1. */
function piezas(array $p): int
{
    return array_key_exists('piezas', $p) ? max(0, (int) $p['piezas']) : 1;
}
/** Lo que se ve en la tienda: marcado como visible y con piezas. Al agotarse desaparece solo. */
function productos_visibles(): array
{
    static $v = null;
    if ($v === null) {
        $v = array_values(array_filter(todos_los_productos(), fn($p) => !empty($p['visible']) && piezas($p) > 0));
    }
    return $v;
}
function guardar_productos(array $lista): bool
{
    $json = json_encode(['productos' => array_values($lista)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $json !== false && escribir_atomico(ruta_datos('productos.json'), $json);
}
function buscar_producto(string $id, bool $incluir_ocultos = false): ?array
{
    foreach ($incluir_ocultos ? todos_los_productos() : productos_visibles() as $p) {
        if (($p['id'] ?? '') === $id) return $p;
    }
    return null;
}
function nombre_depto(string $d): string
{
    return DEPTOS[$d] ?? '';
}
function nombre_cat(string $c): string
{
    return CATEGORIAS[$c] ?? '';
}
/** Cuántos productos hay en cada sección (para menús y filtros). */
function conteo_secciones(): array
{
    static $c = null;
    if ($c === null) {
        $c = array_fill_keys(array_keys(CATEGORIAS), 0);
        foreach (productos_visibles() as $p) if (isset($c[$p['cat']])) $c[$p['cat']]++;
    }
    return $c;
}

/**
 * Los destacados: siempre los productos más caros que se ven en la tienda (con foto), del más caro al más barato.
 * Se eligen solos: cuando se agrega, se vende o cambia de precio algo, se actualizan. $lista: para elegir solo entre esos.
 */
function productos_destacados(int $max, ?array $lista = null): array
{
    $lista = array_values(array_filter($lista ?? productos_visibles(), fn($p) => !empty($p['fotos'][0]['sm']) && (float) $p['precio'] > 0));
    usort($lista, fn($a, $b) => ((float) $b['precio'] <=> (float) $a['precio']) ?: strcmp((string) $a['nombre'], (string) $b['nombre']));
    return array_slice($lista, 0, $max);
}

/**
 * Foto que representa una sección: la de su producto más caro;
 * si todavía no tiene productos, la portada de assets/img/secciones/.
 */
function foto_seccion(string $cat): string
{
    $lista = productos_destacados(1, array_filter(productos_visibles(), fn($p) => $p['cat'] === $cat));
    if ($lista) return (string) $lista[0]['fotos'][0]['sm'];
    $portada = 'assets/img/secciones/' . $cat . '.webp';
    if (is_file(MIMI_RAIZ . '/' . $portada)) return $portada;
    foreach (todos_los_productos() as $p) {
        if (($p['cat'] ?? '') === $cat && !empty($p['fotos'][0]['sm'])) return (string) $p['fotos'][0]['sm'];
    }
    return '';
}

/** Los dos tamaños de una foto para que cada pantalla baje el que necesita. Usa el ancho real de la grande
 *  (hay fotos de 600 y de 1200). $medida: qué tan ancha se ve en la página. */
function foto_tamanos(array $foto, string $medida, string $prefijo = ''): string
{
    $sm = (string) ($foto['sm'] ?? '');
    $lg = (string) ($foto['lg'] ?? '');
    $tam = $sm !== '' && $lg !== '' ? @getimagesize(MIMI_RAIZ . '/' . $lg) : false;
    if (!$tam || $tam[0] <= 480) return '';
    return ' srcset="' . h($prefijo . $sm) . ' 480w, ' . h($prefijo . $lg) . ' ' . (int) $tam[0] . 'w" sizes="' . h($medida) . '"';
}

/** Versión chiquita (96×120) de una foto para menús; se crea una sola vez (fotos/mini-….webp). */
function mini_foto(string $src): string
{
    $origen = MIMI_RAIZ . '/' . $src;
    if ($src === '' || !is_file($origen) || !function_exists('imagewebp')) return $src;
    $mini = 'fotos/mini-' . substr(md5($src . '|' . filemtime($origen)), 0, 16) . '.webp';
    $destino = MIMI_RAIZ . '/' . $mini;
    if (is_file($destino)) return $mini;
    if (!is_dir(dirname($destino)) && !@mkdir(dirname($destino), 0755, true)) return $src;
    $im = @imagecreatefromstring((string) file_get_contents($origen));
    if (!$im) return $src;
    $w = imagesx($im); $h = imagesy($im);
    if ($w / $h > 0.8) { $cw = (int) round($h * 0.8); $ch = $h; } else { $cw = $w; $ch = (int) round($w / 0.8); }
    $out = imagecreatetruecolor(96, 120);
    imagecopyresampled($out, $im, 0, 0, (int) (($w - $cw) / 2), (int) (($h - $ch) / 2), 96, 120, $cw, $ch);
    $tmp = $destino . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $ok = @imagewebp($out, $tmp, 76) && @rename($tmp, $destino);
    if (!$ok) @unlink($tmp);
    return $ok ? $mini : $src;
}

/** Lista de marcas para elegir en el panel: las fijas más las que ya se usaron, sin repetir. */
function marcas_para_elegir(): array
{
    $lista = [];
    foreach (array_merge(MIMI_MARCAS, array_keys(marcas(todos_los_productos()))) as $m) {
        $m = trim((string) $m);
        if ($m !== '' && !isset($lista[normaliza($m)])) $lista[normaliza($m)] = $m;
    }
    natcasesort($lista);
    return array_values($lista);
}

function descuento(array $p): int
{
    $antes = (float) ($p['precio_antes'] ?? 0);
    $ahora = (float) ($p['precio'] ?? 0);
    return ($antes > $ahora && $ahora > 0) ? (int) round((1 - $ahora / $antes) * 100) : 0;
}
/** Nombre de la opción a elegir según la sección (talla de ropa, de calzado…). */
function etiqueta_talla(array $p): string
{
    $t = $p['tallas'] ?? [];
    if (($p['cat'] ?? '') === 'calzado') return 'Talla (MX)';
    return 'Talla';
}
/** Marcas que hay en la tienda, con cuántos productos tiene cada una. */
function marcas(?array $lista = null): array
{
    $m = [];
    foreach ($lista ?? productos_visibles() as $p) {
        $k = trim((string) ($p['marca'] ?? ''));
        if ($k !== '') $m[$k] = ($m[$k] ?? 0) + 1;
    }
    ksort($m, SORT_NATURAL | SORT_FLAG_CASE);
    return $m;
}
function ordenar(array $lista, string $orden): array
{
    usort($lista, function ($a, $b) use ($orden) {
        if ($orden === 'precio-asc') return $a['precio'] <=> $b['precio'];
        if ($orden === 'precio-desc') return $b['precio'] <=> $a['precio'];
        if ($orden === 'relevancia') {
            return (($b['_puntos'] ?? 0) <=> ($a['_puntos'] ?? 0)) ?: strcmp((string) ($b['creado'] ?? ''), (string) ($a['creado'] ?? ''));
        }
        return strcmp((string) ($b['creado'] ?? ''), (string) ($a['creado'] ?? ''));
    });
    return $lista;
}

/* ---------- Buscador que entiende frases ---------- */

/** Palabras que no ayudan a buscar ("de", "para", "quiero"…). */
const BUSCA_VACIAS = ['de', 'del', 'la', 'las', 'el', 'los', 'lo', 'un', 'una', 'unos', 'unas', 'para', 'por', 'con', 'sin',
    'en', 'y', 'o', 'a', 'al', 'que', 'mi', 'me', 'te', 'tu', 'su', 'sus', 'se', 'es', 'son', 'hay', 'tienen', 'tienes', 'tiene',
    'quiero', 'busco', 'buscando', 'necesito', 'algo', 'alguna', 'alguno', 'algun', 'ver', 'muestrame', 'ensename', 'dame',
    'favor', 'porfa', 'porfavor', 'hola', 'como', 'cual', 'cuales', 'donde', 'tipo', 'estilo', 'color', 'talla', 'mas', 'muy',
    'pesos', 'precio', 'precios', 'cuesta', 'cuestan', 'original', 'originales', 'nuevo', 'nueva', 'nuevos', 'nuevas'];

/** Sinónimos: lo que la gente escribe → cómo está ordenada la tienda. */
const BUSCA_DEPTOS = [
    'mujer' => ['mujer', 'mujeres', 'dama', 'damas', 'femenino', 'femenina', 'femeninos', 'femeninas', 'senora', 'senoras', 'chica', 'chicas', 'ella', 'ellas', 'nina', 'ninas', 'novia', 'novias', 'esposa', 'mama', 'mami', 'amiga', 'amigas'],
    'hombre' => ['hombre', 'hombres', 'caballero', 'caballeros', 'masculino', 'masculina', 'masculinos', 'senor', 'senores', 'chico', 'chicos', 'varon', 'varones', 'nino', 'ninos', 'novio', 'novios', 'esposo', 'papa', 'papi', 'amigo', 'amigos'],
];
const BUSCA_CATS = [
    'blusas' => ['blusa', 'blusas', 'top', 'tops', 'crop'],
    'playeras' => ['playera', 'playeras', 'camiseta', 'camisetas', 'camisa', 'camisas', 'polo', 'polos', 'tshirt', 'remera', 'remeras'],
    'perfumes' => ['perfume', 'perfumes', 'locion', 'lociones', 'fragancia', 'fragancias', 'colonia', 'colonias', 'bruma', 'brumas', 'mist', 'splash', 'kit', 'kits', 'aroma', 'aromas'],
    'cuidado' => ['crema', 'cremas', 'gel', 'geles', 'antibacterial', 'antibacteriales', 'jabon', 'jabones', 'lotion', 'corporal', 'humectante', 'exfoliante'],
    'accesorios' => ['accesorio', 'accesorios', 'cinturon', 'cinturones', 'lentes', 'gafas', 'arete', 'aretes', 'collar', 'collares', 'pulsera', 'pulseras', 'reloj', 'relojes', 'llavero', 'llaveros', 'bufanda', 'bufandas'],
    'calzado' => ['tenis', 'zapato', 'zapatos', 'zapatilla', 'zapatillas', 'calzado', 'sandalia', 'sandalias', 'chancla', 'chanclas', 'huarache', 'huaraches', 'bota', 'botas', 'botines', 'tacones', 'flats', 'sneakers'],
    'bolsas' => ['bolsa', 'bolsas', 'bolso', 'bolsos', 'mochila', 'mochilas', 'tote', 'crossbody', 'bandolera', 'clutch', 'backpack'],
    'carteras' => ['cartera', 'carteras', 'monedero', 'monederos', 'billetera', 'billeteras', 'tarjetero', 'tarjeteros'],
    'sueteres' => ['sueter', 'sueteres', 'sudadera', 'sudaderas', 'hoodie', 'hoodies', 'chamarra', 'chamarras', 'chaqueta', 'chaquetas', 'abrigo', 'abrigos', 'saco', 'sacos', 'chaleco', 'cardigan'],
    'lenceria' => ['lenceria', 'brasier', 'brasieres', 'bra', 'bras', 'calzon', 'calzones', 'panti', 'pantis', 'bralette', 'pijama', 'pijamas', 'interior'],
    'gorras' => ['gorra', 'gorras', 'cachucha', 'cachuchas', 'sombrero', 'sombreros', 'gorro', 'gorros', 'beanie'],
];
/** Palabras de sección que además afinan la búsqueda (no toda la sección es "mochila"). */
const BUSCA_AFINAN = ['mochila', 'mochilas', 'tote', 'crossbody', 'sandalia', 'sandalias', 'chancla', 'chanclas', 'tenis', 'camisa', 'camisas',
    'playera', 'playeras', 'gel', 'geles', 'antibacterial', 'kit', 'kits', 'bruma', 'brumas', 'falda', 'faldas', 'short', 'shorts',
    'pijama', 'pijamas', 'sudadera', 'sudaderas', 'chamarra', 'chamarras', 'reloj', 'relojes', 'aretes', 'collar', 'pulsera', 'manos'];
const BUSCA_OFERTA = ['oferta', 'ofertas', 'descuento', 'descuentos', 'rebaja', 'rebajas', 'promo', 'promos', 'promocion', 'promociones', 'sale', 'remate', 'ofertazo'];
const BUSCA_BARATO = ['barato', 'barata', 'baratos', 'baratas', 'economico', 'economica', 'economicos', 'economicas'];
/** Apodos de marcas que la gente usa. */
const BUSCA_MARCAS = ['th' => 'tommy hilfiger', 'tommy' => 'tommy hilfiger', 'hilfiger' => 'tommy hilfiger', 'bbw' => 'bath & body works', 'bath' => 'bath & body works'];

/** Quita plurales sencillos para comparar ("bolsas" ≈ "bolsa"). */
function raiz(string $w): string
{
    if (strlen($w) > 4 && substr($w, -2) === 'es' && !in_array(substr($w, -3, 1), ['a', 'e', 'i', 'o', 'u'], true)) return substr($w, 0, -2);
    if (strlen($w) > 3 && substr($w, -1) === 's') return substr($w, 0, -1);
    return $w;
}

/**
 * Convierte lo que escribió la persona en filtros de la tienda.
 * "playeras de hombre" → sección Playeras y camisas + Hombre.
 * "bolsa tommy negra en oferta" → Bolsas + marca + oferta + palabra "negra".
 */
function interpretar_busqueda(string $q): array
{
    $r = ['depto' => '', 'cats' => [], 'marca' => '', 'oferta' => false, 'max' => 0, 'min' => 0, 'barato' => false, 'palabras' => []];
    $base = preg_replace('/(\d),(\d{3})/', '$1$2', normaliza($q)) ?? '';

    // Precios: "menos de 500", "hasta $1,000", "más de 800"
    if (preg_match('/(menos de|menor a|menores a|abajo de|bajo|hasta|maximo|max|no mas de)\s*\$?\s*(\d{2,6})/', $base, $m)) {
        $r['max'] = (int) $m[2];
        $base = str_replace($m[0], ' ', $base);
    }
    if (preg_match('/(mas de|mayor a|desde|arriba de|minimo)\s*\$?\s*(\d{2,6})/', $base, $m)) {
        $r['min'] = (int) $m[2];
        $base = str_replace($m[0], ' ', $base);
    }
    $t = ' ' . trim(preg_replace('/[^a-z0-9]+/', ' ', $base) ?? '') . ' ';

    // Marcas de la tienda (por nombre completo, primera palabra o apodo)
    foreach (array_keys(marcas(todos_los_productos())) as $marca) {
        $mn = trim(preg_replace('/[^a-z0-9]+/', ' ', normaliza($marca)) ?? '');
        $primera = explode(' ', $mn)[0];
        $marca_bonita = normaliza($marca);
        $apodos = array_keys(array_filter(BUSCA_MARCAS, fn($v) => $v === $marca_bonita));
        $formas = array_unique(array_merge([$mn], strlen($primera) >= 4 ? [$primera] : [], $apodos));
        usort($formas, fn($a, $b) => strlen($b) <=> strlen($a));
        foreach ($formas as $forma) {
            if ($forma !== '' && strpos($t, ' ' . $forma . ' ') !== false) {
                $r['marca'] = $marca;
                $t = str_replace(' ' . $forma . ' ', ' ', $t);
            }
        }
        if ($r['marca'] === $marca) {
            foreach (explode(' ', $mn) as $w) if (strlen($w) > 2) $t = str_replace(' ' . $w . ' ', ' ', $t);
        }
    }

    foreach (preg_split('/\s+/', trim($t)) ?: [] as $w) {
        if ($w === '') continue;
        if (in_array($w, BUSCA_OFERTA, true)) { $r['oferta'] = true; continue; }
        if (in_array($w, BUSCA_BARATO, true)) { $r['barato'] = true; continue; }
        foreach (BUSCA_DEPTOS as $d => $lista) {
            if (in_array($w, $lista, true)) { $r['depto'] = $d; continue 2; }
        }
        foreach (BUSCA_CATS as $c => $lista) {
            if (in_array($w, $lista, true)) {
                if (!in_array($c, $r['cats'], true)) $r['cats'][] = $c;
                if (in_array($w, BUSCA_AFINAN, true)) $r['palabras'][] = $w;
                continue 2;
            }
        }
        if (in_array($w, BUSCA_VACIAS, true) || strlen($w) < 2) continue;
        $r['palabras'][] = $w;
    }
    $r['palabras'] = array_values(array_unique($r['palabras']));
    return $r;
}

/** Texto donde se busca: nombre, marca, sección, etiquetas, descripción y características. */
function texto_busqueda(array $p): string
{
    return normaliza(implode(' ', [
        // La sección y el departamento ya se filtran aparte (si no, "mochila" encontraría todas las bolsas).
        $p['nombre'] ?? '', $p['marca'] ?? '',
        implode(' ', $p['etiquetas'] ?? []), $p['descripcion'] ?? '', implode(' ', $p['detalles'] ?? []),
    ]));
}
function coincide_palabra(string $texto, string $w): bool
{
    if (strpos($texto, $w) !== false) return true;
    $r = raiz($w);
    return $r !== $w && strlen($r) >= 3 && strpos($texto, $r) !== false;
}

/**
 * Filtra la tienda.
 * $f: depto (mujer|hombre: incluye unisex), cats (lista) o cat, marca, etiqueta, oferta, max, min,
 *     palabras (lista): primero se exigen todas; si nada coincide, se muestra lo que más se parece y $parcial = true.
 */
function filtrar(array $f, ?bool &$parcial = null): array
{
    $parcial = false;
    $cats = $f['cats'] ?? (!empty($f['cat']) ? [$f['cat']] : []);
    $base = array_values(array_filter(productos_visibles(), function ($p) use ($f, $cats) {
        if (!empty($f['depto']) && $p['depto'] !== $f['depto'] && $p['depto'] !== 'unisex') return false;
        if ($cats && !in_array($p['cat'], $cats, true)) return false;
        if (!empty($f['marca']) && normaliza((string) ($p['marca'] ?? '')) !== normaliza($f['marca'])) return false;
        if (!empty($f['etiqueta']) && !in_array(normaliza($f['etiqueta']), array_map('normaliza', $p['etiquetas'] ?? []), true)) return false;
        if (!empty($f['oferta']) && !descuento($p)) return false;
        if (!empty($f['max']) && $p['precio'] > $f['max']) return false;
        if (!empty($f['min']) && $p['precio'] < $f['min']) return false;
        return true;
    }));
    // Búsqueda con IA: solo los productos que eligió, en su orden.
    if (isset($f['ids']) && is_array($f['ids'])) {
        $pos = array_flip($f['ids']);
        $base = array_values(array_filter($base, fn($p) => isset($pos[$p['id']])));
        usort($base, fn($a, $b) => $pos[$a['id']] <=> $pos[$b['id']]);
    }
    $palabras = $f['palabras'] ?? [];
    if (!$palabras) return $base;

    $con_puntos = [];
    foreach ($base as $p) {
        $texto = texto_busqueda($p);
        $titulo = normaliza(($p['nombre'] ?? '') . ' ' . implode(' ', $p['etiquetas'] ?? []));
        $hits = 0; $puntos = 0;
        foreach ($palabras as $w) {
            if (coincide_palabra($texto, $w)) { $hits++; $puntos += coincide_palabra($titulo, $w) ? 3 : 1; }
        }
        $p['_puntos'] = $puntos;
        $p['_hits'] = $hits;
        $con_puntos[] = $p;
    }
    $todas = array_values(array_filter($con_puntos, fn($p) => $p['_hits'] === count($palabras)));
    if ($todas) return $todas;
    $algunas = array_values(array_filter($con_puntos, fn($p) => $p['_hits'] > 0));
    if ($algunas) $parcial = true;
    return $algunas;
}

function url_catalogo(array $params): string
{
    // Se quitan los valores vacíos y los que ya son el valor normal (página 1, orden "nuevo").
    $params = array_filter($params, fn($v, $k) => $v !== null && $v !== '' && $v !== 0 && $v !== false && $v !== []
        && !($k === 'pagina' && (int) $v <= 1) && !($k === 'orden' && $v === 'nuevo'), ARRAY_FILTER_USE_BOTH);
    if (isset($params['oferta'])) $params['oferta'] = 1;
    return 'catalogo.php' . ($params ? '?' . http_build_query($params) : '');
}
function url_producto(array $p): string
{
    return 'producto.php?id=' . rawurlencode($p['id']);
}
/** ¿La tienda está publicada en una dirección pública con candado (https)? (en la Mac de pruebas, no) */
function sitio_publico(): bool
{
    $url = url_absoluta();
    $host = (string) parse_url($url, PHP_URL_HOST);
    if (strncmp($url, 'https://', 8) !== 0 || $host === 'localhost' || substr($host, -6) === '.local') return false;
    if (filter_var($host, FILTER_VALIDATE_IP)) return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    return strpos($host, '.') !== false;
}
/** ¿La página se está viendo en la Mac o en un aparato de la misma red de la casa? (nunca en la tienda publicada) */
/** ¿Es una dirección IP de casa o reservada (192.168…, 10…, 127.0.0.1)? */
function ip_privada(string $x): bool
{
    return (bool) filter_var($x, FILTER_VALIDATE_IP)
        && !filter_var($x, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}
/** ¿La dirección es de esta computadora o de la red de la casa (no un dominio público)? */
function host_local(string $host): bool
{
    $host = trim(strtolower((string) parse_url('http://' . $host, PHP_URL_HOST)), '[]');
    return $host === 'localhost' || substr($host, -6) === '.local' || substr($host, -10) === '.localhost' || ip_privada($host);
}
/** La dirección con la que se abrió esta página (limpia, en minúsculas). */
function host_actual(): string
{
    return strtolower(preg_replace('/[^a-z0-9.\-:\[\]]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost');
}
/** Las direcciones públicas de la tienda (la más reciente primero). Se anotan solas cuando la dueña entra al panel. */
function tienda_hosts(): array
{
    $h = ajustes()['hosts'] ?? [];
    return is_array($h) ? array_values(array_filter($h, fn($x) => is_string($x) && $x !== '')) : [];
}
function tienda_anotar_host(): void
{
    $host = host_actual();
    if (host_local($host)) return;
    $lista = tienda_hosts();
    if (($lista[0] ?? '') === $host) return;
    array_unshift($lista, $host);
    guardar_ajustes(['hosts' => array_slice(array_values(array_unique($lista)), 0, 6)]);
}
function vista_local(): bool
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return host_local((string) parse_url(url_absoluta(), PHP_URL_HOST)) && $ip !== '' && ip_privada($ip);
}
/**
 * Dirección completa del sitio (para compartir en WhatsApp y redes, y el enlace del pedido).
 * En el dominio público siempre va con https: el enlace del pedido lleva su clave y debe viajar seguro,
 * y así abre bien desde WhatsApp en cualquier navegador.
 */
function url_absoluta(string $ruta = ''): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = host_actual();
    if (!host_local($host)) {
        // Los enlaces que van en correos (como el de cambiar la contraseña) solo usan direcciones que la tienda
        // conoce: así nadie puede pedir un correo de la tienda con un enlace que lleve a otra página.
        $conocidas = tienda_hosts();
        if ($conocidas && !in_array($host, $conocidas, true)) $host = $conocidas[0];
        $https = true;
    }
    $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    if (substr($dir, -6) === '/admin') $dir = substr($dir, 0, -6);
    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/' . ltrim($ruta, '/');
}
