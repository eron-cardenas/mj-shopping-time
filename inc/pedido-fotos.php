<?php
/* MJ Shopping Time — fotos de los pedidos.
   - Una imagen con las fotos de lo que se pidió (para que WhatsApp la enseñe al mandar el enlace del pedido).
   - Fotos chicas en JPEG para meterlas dentro del correo (así se ven aunque la tienda no esté publicada). */
declare(strict_types=1);

const PEDIDO_COLLAGE_ANCHO = 1200;
const PEDIDO_COLLAGE_ALTO = 630;

/** Ruta completa de una foto de producto, solo si es una foto de la tienda que existe. */
function foto_ruta_segura(string $foto): ?string
{
    if (!preg_match('#^(fotos|assets/img)/[a-z0-9-]+\.(webp|jpe?g|png)$#', $foto)) return null;
    $ruta = MIMI_RAIZ . '/' . $foto;
    return is_file($ruta) ? $ruta : null;
}
/** Abre una foto con GD (webp, jpg o png). */
function foto_abrir(string $ruta)
{
    if (!function_exists('imagecreatetruecolor')) return null;
    $ext = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
    $im = null;
    if ($ext === 'webp' && function_exists('imagecreatefromwebp')) $im = @imagecreatefromwebp($ruta);
    elseif (($ext === 'jpg' || $ext === 'jpeg') && function_exists('imagecreatefromjpeg')) $im = @imagecreatefromjpeg($ruta);
    elseif ($ext === 'png' && function_exists('imagecreatefrompng')) $im = @imagecreatefrompng($ruta);
    return $im ?: null;
}
/** Copia la foto en $dest llenando el rectángulo (recorta lo que sobra, sin deformar). */
function foto_llenar($dest, $src, int $x, int $y, int $w, int $h): void
{
    $sw = imagesx($src);
    $sh = imagesy($src);
    $escala = max($w / $sw, $h / $sh);
    $cw = (int) round($w / $escala);
    $ch = (int) round($h / $escala);
    imagecopyresampled($dest, $src, $x, $y, (int) (($sw - $cw) / 2), (int) (($sh - $ch) / 2), $w, $h, $cw, $ch);
}

/** Foto de un producto en JPEG, del tamaño pedido (para el correo). '' si no se pudo. */
function foto_jpeg(string $foto, int $w, int $h, int $calidad = 82): string
{
    $ruta = foto_ruta_segura($foto);
    $src = $ruta ? foto_abrir($ruta) : null;
    if (!$src) return '';
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 235, 225, 209));
    foto_llenar($im, $src, 0, 0, $w, $h);
    ob_start();
    imagejpeg($im, null, $calidad);
    return (string) ob_get_clean();
}

/** Carpeta privada donde se guardan las imágenes de los pedidos. */
function pedido_fotos_dir(): string
{
    $dir = ruta_datos('pedidos-fotos');
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    return $dir;
}

/**
 * Imagen con las fotos de lo que se pidió (hasta 4), en un fondo oscuro.
 * Se hace una vez y se guarda. Devuelve la ruta del JPEG, o null si no hay fotos.
 */
function pedido_collage(array $p): ?string
{
    $archivo = pedido_fotos_dir() . '/' . preg_replace('/[^A-Z0-9-]/', '', (string) $p['id']) . '.jpg';
    if (is_file($archivo)) return $archivo;
    $fotos = [];
    foreach ($p['items'] as $it) {
        $ruta = foto_ruta_segura((string) ($it['foto'] ?? ''));
        if ($ruta && !in_array($ruta, $fotos, true)) $fotos[] = $ruta;
        if (count($fotos) === 4) break;
    }
    if (!$fotos || !function_exists('imagecreatetruecolor')) return null;

    $W = PEDIDO_COLLAGE_ANCHO;
    $H = PEDIDO_COLLAGE_ALTO;
    $im = imagecreatetruecolor($W, $H);
    // Fondo: negro con un poco de vino, como la tienda.
    for ($y = 0; $y < $H; $y++) {
        $t = $y / $H;
        $c = imagecolorallocate($im, (int) (36 - 14 * $t), (int) (18 - 4 * $t), (int) (24 - 6 * $t));
        imageline($im, 0, $y, $W, $y, $c);
    }
    $n = count($fotos);
    $margen = 40;
    $hueco = 20;
    $w = (int) floor(($W - 2 * $margen - ($n - 1) * $hueco) / $n);
    $h = (int) round($w * 1.25);
    if ($h > $H - 2 * $margen) {
        $h = $H - 2 * $margen;
        $w = (int) round($h / 1.25);
    }
    $x = (int) round(($W - ($n * $w + ($n - 1) * $hueco)) / 2);
    $y = (int) round(($H - $h) / 2);
    $dorado = imagecolorallocate($im, 212, 176, 106);
    foreach ($fotos as $ruta) {
        $src = foto_abrir($ruta);
        if ($src) {
            foto_llenar($im, $src, $x, $y, $w, $h);
        } else {
            imagefilledrectangle($im, $x, $y, $x + $w - 1, $y + $h - 1, imagecolorallocate($im, 60, 44, 48));
        }
        $x += $w + $hueco;
    }
    // Línea dorada abajo, como firma de la tienda.
    imagefilledrectangle($im, 0, $H - 6, $W, $H, $dorado);
    $tmp = $archivo . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (!imagejpeg($im, $tmp, 80) || !@rename($tmp, $archivo)) {
        @unlink($tmp);
        return null;
    }
    return $archivo;
}

/** Borra las imágenes de pedidos que ya no existen. */
function pedido_fotos_limpiar(array $ids): void
{
    $dir = ruta_datos('pedidos-fotos');
    if (!is_dir($dir)) return;
    $vigentes = array_flip($ids);
    foreach ((array) glob($dir . '/*.jpg') as $f) {
        if (!isset($vigentes[basename((string) $f, '.jpg')])) @unlink((string) $f);
    }
}
