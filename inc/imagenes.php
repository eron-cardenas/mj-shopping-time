<?php
/* Mimi — procesamiento de fotos (GD).
   Toda foto, venga del panel o de la carga inicial, termina igual:
   recortada a 4:5 y guardada en WebP en dos tamaños:
     - "sm": 480×600 para las tarjetas del catálogo
     - "lg": hasta 1200×1500 para la ficha del producto
   Volver a codificar la imagen también descarta cualquier contenido extraño
   que pudiera venir escondido en el archivo subido. */

const MIMI_SM_W = 480;
const MIMI_SM_H = 600;
const MIMI_LG_W = 1200;
const MIMI_LG_H = 1500;

/** Abre una imagen (JPEG, PNG, WebP, GIF) y corrige la rotación de las fotos de celular. */
function mimi_cargar_imagen(string $path)
{
    $info = @getimagesize($path);
    if ($info === false || empty($info[0]) || empty($info[1])) return false;
    if ($info[0] * $info[1] > 40000000) return false; // más de 40 megapíxeles: no
    $im = @imagecreatefromstring((string) file_get_contents($path));
    if (!$im) return false;
    if (($info[2] ?? 0) === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($path);
        $o = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($rot) {
            $r = imagerotate($im, $rot, 0);
            if ($r) $im = $r;
        }
    }
    if (!imageistruecolor($im)) imagepalettetotruecolor($im);
    return $im;
}

/**
 * Recorta a proporción 4:5.
 * $fx, $fy: punto de interés (0–1). $zoom: 1 = recorte más grande posible; 2 = la mitad de ancho.
 */
function mimi_recortar_45($im, float $fx = 0.5, float $fy = 0.5, float $zoom = 1.0)
{
    $w = imagesx($im); $h = imagesy($im);
    $ratio = 4 / 5;
    if ($w / $h > $ratio) { $ch = $h; $cw = (int) round($h * $ratio); }
    else { $cw = $w; $ch = (int) round($w / $ratio); }
    $zoom = max(1.0, $zoom);
    $cw = (int) round($cw / $zoom); $ch = (int) round($ch / $zoom);
    $x = (int) round($fx * $w - $cw / 2); $y = (int) round($fy * $h - $ch / 2);
    $x = max(0, min($w - $cw, $x)); $y = max(0, min($h - $ch, $y));
    $out = imagecreatetruecolor($cw, $ch);
    imagecopy($out, $im, 0, 0, $x, $y, $cw, $ch);
    return $out;
}

/** Escala a un tamaño exacto (o al máximo sin agrandar, si $exacto es false) y guarda WebP. */
function mimi_guardar($im, string $dest, int $tw, int $th, bool $exacto, int $calidad = 78): array
{
    $w = imagesx($im); $h = imagesy($im);
    if (!$exacto && $w <= $tw) { $tw = $w; $th = $h; }
    $out = imagecreatetruecolor($tw, $th);
    imagecopyresampled($out, $im, 0, 0, 0, 0, $tw, $th, $w, $h);
    $ok = function_exists('imagewebp') ? imagewebp($out, $dest, $calidad) : false;
    return $ok ? [$tw, $th] : [];
}

/**
 * Procesa una foto y devuelve ['sm' => ruta, 'lg' => ruta] (rutas relativas a la raíz de la web)
 * o null si el archivo no es una imagen válida.
 */
function mimi_procesar_foto(string $origen, string $raiz, string $base, float $fx = 0.5, float $fy = 0.5, float $zoom = 1.0): ?array
{
    @ini_set('memory_limit', '512M');
    $im = mimi_cargar_imagen($origen);
    if (!$im) return null;
    $crop = mimi_recortar_45($im, $fx, $fy, $zoom);
    $sm = "fotos/{$base}-sm.webp";
    $lg = "fotos/{$base}-lg.webp";
    $a = mimi_guardar($crop, "$raiz/$sm", MIMI_SM_W, MIMI_SM_H, true, 76);
    $b = mimi_guardar($crop, "$raiz/$lg", MIMI_LG_W, MIMI_LG_H, false, 80);
    if (!$a || !$b) return null;
    return ['sm' => $sm, 'lg' => $lg];
}

/** Borra los archivos de una foto guardada. */
function mimi_borrar_foto(string $raiz, array $foto): void
{
    foreach (['sm', 'lg'] as $k) {
        $p = $foto[$k] ?? '';
        if ($p && strpos($p, 'fotos/') === 0 && strpos($p, '..') === false && is_file("$raiz/$p")) @unlink("$raiz/$p");
    }
}
