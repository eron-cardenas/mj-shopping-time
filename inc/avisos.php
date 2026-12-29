<?php
/* MJ Shopping Time — portada: vitrina de destacados y avisos (promociones, temporadas, novedades).
   La vitrina es un letrero grande ("3 meses sin intereses") con los productos más caros, que van
   pasando solos (se detienen al tocarlos o al pasar el cursor; también tienen flechas a los lados). Los avisos los arma la dueña en el panel → Avisos;
   esos se pasan con las flechas o deslizando el dedo. Se guardan en datos/avisos.json. */
declare(strict_types=1);
require_once __DIR__ . '/mercadopago.php';

const AVISOS_MAX = 8;

/** Colores de los avisos (todos combinan con el logo). */
const AVISO_ESTILOS = [
    'vino' => 'Vino',
    'negro' => 'Negro y dorado',
    'dorado' => 'Dorado',
    'rosa' => 'Rosa',
    'rojo' => 'Rojo',
    'verde' => 'Verde',
];

/** Plantillas para empezar rápido. La dueña cambia lo que quiera antes de guardar. */
const AVISO_PLANTILLAS = [
    'buenfin' => ['nombre' => 'El Buen Fin', 'etiqueta' => 'El Buen Fin', 'titulo' => 'Descuentos de Buen Fin',
        'texto' => 'Precios especiales por tiempo limitado. ¡Aprovecha antes de que se acaben!', 'boton' => 'Ver ofertas', 'enlace' => 'ofertas', 'estilo' => 'rojo'],
    'hotsale' => ['nombre' => 'Hot Sale', 'etiqueta' => 'Hot Sale', 'titulo' => 'Hot Sale en MJ Shopping Time',
        'texto' => 'Precios especiales en bolsas, perfumes y más, solo por unos días.', 'boton' => 'Ver ofertas', 'enlace' => 'ofertas', 'estilo' => 'rojo'],
    'navidad' => ['nombre' => 'Navidad', 'etiqueta' => 'Navidad', 'titulo' => 'Regalos de Navidad',
        'texto' => 'Bolsas, perfumes y más para regalar (o regalarte) esta Navidad.', 'boton' => 'Ver la tienda', 'enlace' => 'tienda', 'estilo' => 'verde'],
    'sanvalentin' => ['nombre' => 'San Valentín', 'etiqueta' => '14 de febrero', 'titulo' => 'Regalos de San Valentín',
        'texto' => 'Sorprende con un perfume o una bolsa original.', 'boton' => 'Ver perfumes', 'enlace' => 'cat:perfumes', 'estilo' => 'rosa'],
    'madres' => ['nombre' => 'Día de las Madres', 'etiqueta' => '10 de mayo', 'titulo' => 'Día de las Madres',
        'texto' => 'Encuentra el regalo perfecto para mamá.', 'boton' => 'Ver para mujer', 'enlace' => 'depto:mujer', 'estilo' => 'rosa'],
    'padre' => ['nombre' => 'Día del Padre', 'etiqueta' => 'Día del Padre', 'titulo' => 'Regalos para papá',
        'texto' => 'Lociones, carteras, gorras y más.', 'boton' => 'Ver para hombre', 'enlace' => 'depto:hombre', 'estilo' => 'negro'],
    'nuevo' => ['nombre' => 'Mercancía nueva', 'etiqueta' => 'Nuevo', 'titulo' => 'Llegó mercancía nueva',
        'texto' => 'Mira lo más reciente de la tienda.', 'boton' => 'Ver lo nuevo', 'enlace' => 'tienda', 'estilo' => 'dorado'],
    'blanco' => ['nombre' => 'En blanco', 'etiqueta' => '', 'titulo' => '', 'texto' => '', 'boton' => 'Ver más', 'enlace' => 'tienda', 'estilo' => 'vino'],
];

const AVISO_MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

/** Un aviso vacío, con todos sus campos. */
function aviso_vacio(): array
{
    return ['id' => '', 'etiqueta' => '', 'titulo' => '', 'texto' => '', 'boton' => 'Ver más', 'enlace' => 'tienda', 'estilo' => 'vino',
        'foto' => null, 'producto' => '', 'desde' => '', 'hasta' => '', 'activo' => true, 'creado' => ''];
}

/** ['vitrina' => mostrar la vitrina de destacados, 'avisos' => lista en orden, 'temporada' => versión de la tienda]. */
function avisos_datos(): array
{
    global $MIMI_AVISOS;
    if (is_array($MIMI_AVISOS ?? null)) return $MIMI_AVISOS;
    $ruta = ruta_datos('avisos.json');
    $j = is_file($ruta) ? json_decode((string) file_get_contents($ruta), true) : null;
    $lista = [];
    foreach ((is_array($j['avisos'] ?? null) ? $j['avisos'] : []) as $a) {
        if (is_array($a) && !empty($a['id'])) $lista[] = $a + aviso_vacio();
    }
    return $MIMI_AVISOS = [
        'vitrina' => !is_array($j) || !array_key_exists('vitrina', $j) || !empty($j['vitrina']),
        'avisos' => $lista,
        'temporada' => temporada_limpia($j['temporada'] ?? null),
    ];
}
function avisos_guardar(array $datos): bool
{
    global $MIMI_AVISOS;
    $json = json_encode([
        'vitrina' => !empty($datos['vitrina']),
        'avisos' => array_values($datos['avisos'] ?? []),
        'temporada' => temporada_limpia($datos['temporada'] ?? null),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $ok = $json !== false && escribir_atomico(ruta_datos('avisos.json'), $json);
    $MIMI_AVISOS = null;
    return $ok;
}

/* ---------- Temporadas de la tienda (San Valentín, Día de las Madres, Navidad…) ----------
   Diseños ya hechos: dos opciones por celebración (Navidad tiene una, la que eligió la dueña). Ella
   solo elige una en el panel (Avisos → Vitrina) y la portada se viste de ese diseño, con una franja
   arriba en todas las páginas. No se cambian textos. Se quita sola después de su fecha. Nunca enseña porcentajes (cada pieza baja distinto): solo dice que hay
   ofertas, y solo si de verdad hay piezas con "precio antes". */

/*  clave => nombre, en qué fechas y textos (los diseños están en TEMPORADA_DISENOS).
    'de'  completa "ofertas de…"; si no hay piezas con descuento, la franja dice 'sin' ("Regalos para…" o "Llegó…")
    y el botón dice 'boton' ("Ver regalos" o "Ver la tienda"). */
const TEMPORADAS = [
    'sanvalentin' => [
        'nombre' => 'San Valentín', 'de' => 'San Valentín', 'cuando' => '14 de febrero',
        'titulo' => 'Regala con amor',
        'texto' => 'Sorprende con un perfume, una bolsa o un detalle original este 14 de febrero.',
    ],
    'madres' => [
        'nombre' => 'Día de las Madres', 'de' => 'Día de las Madres', 'para' => 'el Día de las Madres', 'cuando' => '10 de mayo',
        'titulo' => 'Consiente a mamá',
        'texto' => 'Consiente a mamá este 10 de mayo con algo original: bolsas, perfumes y más.',
    ],
    'hotsale' => [
        'nombre' => 'Hot Sale', 'de' => 'Hot Sale', 'sin' => 'Llegó el Hot Sale', 'boton' => 'Ver la tienda', 'cuando' => 'fin de mayo',
        'titulo' => 'Días de ofertas',
        'texto' => 'Los días de compras en línea: bolsas, ropa, calzado y perfumes originales.',
    ],
    'padre' => [
        'nombre' => 'Día del Padre', 'de' => 'Día del Padre', 'para' => 'el Día del Padre', 'cuando' => 'tercer domingo de junio',
        'titulo' => 'Para papá, lo mejor',
        'texto' => 'Sorprende a papá con una cartera, un perfume o una pieza original.',
    ],
    'buenfin' => [
        'nombre' => 'El Buen Fin', 'de' => 'El Buen Fin', 'sin' => 'Llegó El Buen Fin', 'boton' => 'Ver la tienda', 'cuando' => 'mediados de noviembre',
        'titulo' => 'El Buen Fin',
        'texto' => 'El fin de semana más esperado para comprar bolsas, ropa, calzado y perfumes originales.',
    ],
    'blackfriday' => [
        'nombre' => 'Black Friday', 'de' => 'Black Friday', 'sin' => 'Llegó el Black Friday', 'boton' => 'Ver la tienda', 'cuando' => 'fin de noviembre',
        'titulo' => 'Black Friday',
        'texto' => 'Del viernes al Cyber Monday, encuentra tus piezas originales favoritas.',
    ],
    'navidad' => [
        'nombre' => 'Navidad', 'de' => 'Navidad', 'para' => 'Navidad', 'cuando' => 'diciembre',
        'titulo' => 'Regala algo original',
        'texto' => 'Bolsas, perfumes y más para regalar (o regalarte) esta Navidad.',
    ],
];

/*  Los diseños de cada temporada: uno por celebración, los que eligió la dueña el 13 de diciembre de 2026
    (San Valentín A, Madres B, Hot Sale B, Padre A, Buen Fin A, Black Friday A; Navidad tiene uno). Cada uno tiene su acomodo, su arte (dibujos dorados en
    assets/img/temporadas/) y su fondo (styles.css, sección 8b):
      clasico  → letras a la izquierda y piezas a la derecha (Navidad y Black Friday A, como ya estaban)
      titulo   → el nombre de la celebración enorme con un sello dorado de "3 meses" (San Valentín)
      centrado → letras al centro con arte a los lados y las piezas abajo (5 en compu grande) (Hot Sale)
      marco    → letras dentro de un marco: una etiqueta de precio (Buen Fin)
      espejo   → piezas a la izquierda y letras a la derecha (Madres y Día del Padre)
    'arte'  va detrás de todo; 'arte_copy' se acomoda alrededor de las letras.
    'particula': lo que cae, sube o brilla (cada celebración tiene la suya: corazón, pétalo, llama, corbata y
                 moño (se turnan), cupón, etiqueta, copo; varias van separadas por coma). Con "Reducir movimiento" en la compu o el celular no se mueven: se quedan
                 quietas, repartidas, y solo brillan suave (styles.css, sección 8b). */
const TEMPORADA_DISENOS = [
    'sanvalentin' => [
        'a' => ['nombre' => 'Corazón de un trazo', 'acomodo' => 'titulo', 'particula' => 'corazon',
            'arte_copy' => ['sv-linea-1'], 'arte' => [],
            'idea' => '“San Valentín” en grande con un corazón dorado dibujado de un solo trazo y corazones que suben.'],
    ],
    'madres' => [
        'b' => ['nombre' => 'Arco de flores', 'acomodo' => 'espejo', 'particula' => 'petalo',
            'arte_copy' => ['madres-arco-1', 'madres-arco-2'], 'arte' => [],
            'idea' => 'Las letras dentro de un arco dorado coronado con una rosa, pétalos que caen meciéndose; las piezas a la izquierda.'],
    ],
    'hotsale' => [
        'b' => ['nombre' => 'Bolsas de compras', 'acomodo' => 'centrado', 'particula' => 'llama',
            'arte_copy' => [], 'arte' => ['hs-bolsas-1', 'hs-bolsas-2'],
            'idea' => 'Bolsas de compras doradas con moño a los dos lados y llamitas de fuego que suben; las letras al centro y las piezas abajo.'],
    ],
    'padre' => [
        'a' => ['nombre' => 'Caballero', 'acomodo' => 'espejo', 'particula' => 'corbata,mono',
            'arte_copy' => ['pa-corbata', 'pa-reloj'], 'arte' => [],
            'idea' => 'Fondo de traje a rayas, una corbata vino, reloj de bolsillo con su segundero, pluma, y corbatas y moños que caen; las piezas a la izquierda.'],
    ],
    'buenfin' => [
        'a' => ['nombre' => 'Etiqueta de precio', 'acomodo' => 'marco', 'particula' => 'cupon',
            'arte_copy' => [], 'arte' => [],
            'idea' => 'Las letras dentro de una etiqueta de precio dorada gigante y cupones que caen dando vueltas.'],
    ],
    'blackfriday' => [
        'a' => ['nombre' => 'Cinta y etiquetas', 'acomodo' => 'clasico', 'particula' => 'etiqueta',
            'arte_copy' => [], 'arte' => [],
            'idea' => 'Fondo negro con cinta dorada arriba, etiquetas doradas que cuelgan y etiquetas negras que caen.'],
    ],
    'navidad' => [
        'a' => ['nombre' => 'Luces y esferas', 'acomodo' => 'clasico', 'particula' => 'copo',
            'arte_copy' => [], 'arte' => [],
            'idea' => 'Foquitos que brillan, esferas que se mecen y nieve dorada que cae.'],
    ],
];

/** El día (AAAA-MM-DD) en que termina la temporada en el año $y (después se quita sola). */
function temporada_fin_en(string $tema, int $y): string
{
    $dia = fn(string $s) => date('Y-m-d', strtotime($s));
    switch ($tema) {
        case 'sanvalentin': return "$y-02-14";
        case 'madres': return "$y-05-10";
        case 'hotsale': return $dia("last monday of may $y +8 days");          // 9 días, de lunes a martes
        case 'padre': return $dia("third sunday of june $y");
        case 'buenfin': return $dia("third monday of november $y");            // de viernes al lunes del puente
        case 'blackfriday': return $dia("fourth thursday of november $y +4 days"); // hasta el Cyber Monday
        case 'navidad': return "$y-01-06";                                      // Día de Reyes
    }
    return '';
}
/** La próxima fecha de fin desde hoy (este año o el que sigue). */
function temporada_fin(string $tema, ?string $hoy = null): string
{
    $hoy = $hoy ?? date('Y-m-d');
    $y = (int) substr($hoy, 0, 4);
    $fin = temporada_fin_en($tema, $y);
    return ($fin !== '' && $fin < $hoy) ? temporada_fin_en($tema, $y + 1) : $fin;
}

function temporada_limpia($t): array
{
    $t = is_array($t) ? $t : [];
    $tema = (string) ($t['tema'] ?? '');
    $hasta = (string) ($t['hasta'] ?? '');
    if (!isset(TEMPORADAS[$tema]) || !aviso_fecha_valida($hasta) || $hasta === '') return ['tema' => 'normal', 'diseno' => '', 'hasta' => ''];
    $diseno = (string) ($t['diseno'] ?? '');
    if (!isset(TEMPORADA_DISENOS[$tema][$diseno])) $diseno = (string) array_key_first(TEMPORADA_DISENOS[$tema]);
    return ['tema' => $tema, 'diseno' => $diseno, 'hasta' => $hasta];
}
/** activo | terminado | normal */
function temporada_estado(array $t): string
{
    if (!isset(TEMPORADAS[$t['tema']])) return 'normal';
    return date('Y-m-d') > $t['hasta'] ? 'terminado' : 'activo';
}
/** La temporada que se ve hoy (con sus textos) o null si la tienda está normal. */
function temporada_activa(): ?array
{
    $t = $GLOBALS['mimi_temporada_vista'] ?? avisos_datos()['temporada'];
    if (temporada_estado($t) !== 'activo') return null;
    $base = TEMPORADAS[$t['tema']];
    return $t + ['d' => TEMPORADA_DISENOS[$t['tema']][$t['diseno']]] + $base + ['sin' => 'Regalos para ' . ($base['para'] ?? $base['de']), 'boton' => 'Ver regalos'];
}
/**
 * Solo para la vista previa del panel: dibuja la franja y la vitrina como si estuviera puesto otro diseño
 * ("madres-b", o "normal" para sin temporada). Con null regresa a la temporada que está guardada.
 */
function temporada_vista_previa(?string $valor): void
{
    if ($valor === null) { unset($GLOBALS['mimi_temporada_vista']); return; }
    $e = temporada_eleccion($valor);
    $GLOBALS['mimi_temporada_vista'] = $e && $valor !== 'normal'
        ? ['tema' => $e[0], 'diseno' => $e[1], 'hasta' => temporada_fin($e[0])]
        : ['tema' => 'normal', 'diseno' => '', 'hasta' => ''];
}
/** "madres-b" → ['madres', 'b'] si existe ese diseño (o "madres" → el diseño que eligió la dueña); si no, null. */
function temporada_eleccion(string $valor): ?array
{
    [$tema, $diseno] = array_pad(explode('-', $valor, 2), 2, '');
    if ($diseno === '' && isset(TEMPORADA_DISENOS[$tema])) $diseno = (string) array_key_first(TEMPORADA_DISENOS[$tema]);
    return isset(TEMPORADA_DISENOS[$tema][$diseno]) ? [$tema, $diseno] : null;
}
/** ¿Hay piezas con descuento ("precio antes") en la tienda? */
function hay_ofertas(): bool
{
    static $r = null;
    return $r ??= count(filtrar(['oferta' => 1])) > 0;
}
/** El título con la última palabra en dorado cursiva ("Regala con <em>amor</em>"). */
function temporada_titulo_html(string $t): string
{
    $t = trim($t);
    $pos = mb_strrpos($t, ' ');
    if ($pos === false) return '<em>' . h($t) . '</em>';
    return h(mb_substr($t, 0, $pos)) . ' <em>' . h(mb_substr($t, $pos + 1)) . '</em>';
}
/** Estrellita dorada (adorno). */
function temporada_estrella(): string
{
    return '<svg class="tp-estrella" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 1.5l1.9 6.6 6.6 1.9-6.6 1.9L12 18.5l-1.9-6.6L3.5 10l6.6-1.9z"/></svg>';
}
/** La notita de las piezas con descuento (nunca porcentajes). Cambia con la temporada que esté puesta;
    sin temporada es la de siempre: vino con estrellita dorada. [texto, dibujito] */
const OFERTA_NOTITAS = [
    'sanvalentin' => ['Oferta', 'corazon'],      // corazón que late
    'madres'      => ['Oferta', 'flor'],         // letra elegante y florecita que gira
    'hotsale'     => ['Hot Sale', 'llama'],      // llamita que parpadea
    'padre'       => ['Oferta', 'corbata'],      // negra de caballero con corbata
    'buenfin'     => ['Buen Fin', 'estrella'],   // con forma de cupón
    'blackfriday' => ['Black Friday', ''],       // con forma de etiqueta de precio que se columpia
    'navidad'     => ['Oferta', 'copo'],         // copo de nieve dorado, sencillo
];
/** $clase dice dónde va (card-badge en las tarjetas y la página de la pieza, vitrina-off en la vitrina).
    $tema: la temporada; si no se da, la que esté puesta hoy. */
function oferta_notita_html(string $clase, ?string $tema = null): string
{
    if ($tema === null) $tema = temporada_activa()['tema'] ?? '';
    if (!isset(OFERTA_NOTITAS[$tema])) $tema = 'siempre';
    [$texto, $dibujo] = OFERTA_NOTITAS[$tema] ?? ['Oferta', 'estrella'];
    return '<span class="' . h($clase) . ' notita-oferta notita-' . $tema . '">' . oferta_dibujo($dibujo)
        . ($texto === 'Oferta' ? '' : '<span class="sr-only">Oferta de </span>')
        . '<span class="nt-txt">' . h($texto) . '</span></span>';
}
/** Dibujitos de la notita (dorados; los colores salen de styles.css). */
function oferta_dibujo(string $d): string
{
    $dibujos = [
        'estrella' => ['0 0 24 24', '<path fill="currentColor" d="M12 1.5l1.9 6.6 6.6 1.9-6.6 1.9L12 18.5l-1.9-6.6L3.5 10l6.6-1.9z"/>'],
        'corazon'  => ['0 0 24 24', '<path fill="currentColor" d="M12 21.2S3.2 15.9 2.2 10.2C1.6 6.8 3.8 4 6.9 4c2 0 3.6 1.1 5.1 3 1.5-1.9 3.1-3 5.1-3 3.1 0 5.3 2.8 4.7 6.2-1 5.7-9.8 11-9.8 11z"/>'],
        'flor'     => ['0 0 24 24', '<g fill="currentColor"><ellipse cx="12" cy="6.6" rx="3.3" ry="4.5"/><ellipse cx="12" cy="6.6" rx="3.3" ry="4.5" transform="rotate(72 12 12)"/><ellipse cx="12" cy="6.6" rx="3.3" ry="4.5" transform="rotate(144 12 12)"/><ellipse cx="12" cy="6.6" rx="3.3" ry="4.5" transform="rotate(216 12 12)"/><ellipse cx="12" cy="6.6" rx="3.3" ry="4.5" transform="rotate(288 12 12)"/></g><circle class="nt-centro" cx="12" cy="12" r="2.7"/>'],
        'llama'    => ['3 1 18 22', '<path fill="currentColor" d="M12 1.5c1 4 6 6.5 6 12a6 6 0 0 1-12 0c0-3 1.6-4.9 3-6.3.1 2 .8 3.3 2 4.1-.4-4.1 0-6.8 1-9.8z"/><path class="nt-centro" d="M12 12.6c.7 1.7 2.7 2.8 2.7 5a2.7 2.7 0 0 1-5.4 0c0-1.5.9-2.5 2.7-5z"/>'],
        'corbata'  => ['6.5 1 11 22', '<path fill="currentColor" d="M9.6 1.8h4.8l-1 4.4h-2.8z"/><path fill="currentColor" d="M10.5 6.8h3l2.3 10.4L12 22l-3.8-4.8z"/><path class="nt-centro" d="M9.75 10.2L13.96 8.9L14.21 10L9.5 11.3zM9 13.6L14.72 12.3L14.96 13.4L8.75 14.7z"/>'],
        'copo'     => ['0 0 24 24', '<g fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3L12 21M19.8 7.5L4.2 16.5M19.8 16.5L4.2 7.5"/><path d="M9.1 4.1L12 5.8L14.9 4.1M3.7 10.5L6.6 8.9L6.6 5.6M6.6 18.4L6.6 15.1L3.7 13.5M14.9 19.9L12 18.2L9.1 19.9M20.3 13.5L17.4 15.1L17.4 18.4M17.4 5.6L17.4 8.9L20.3 10.5"/></g>'],
    ];
    if (!isset($dibujos[$d])) return '';
    return '<svg class="nt-ico nt-' . $d . '" viewBox="' . $dibujos[$d][0] . '" aria-hidden="true">' . $dibujos[$d][1] . '</svg>';
}
/** Franja de arriba en todas las páginas de la tienda ('' si no hay temporada). */
function temporada_franja_html(string $prefijo = ''): string
{
    $t = temporada_activa();
    if (!$t) return '';
    $ofertas = hay_ofertas();
    $partes = ['<span>' . h($ofertas ? 'Hay ofertas de ' . $t['de'] : $t['sin']) . '</span>'];
    if (mp_meses_anuncio()) $partes[] = '<span>' . h(ucfirst(mp_meses_nombre())) . '</span>';
    return '<a class="tp-franja tp-franja-' . h($t['tema']) . '" href="' . h($prefijo . ($ofertas ? 'catalogo.php?oferta=1' : 'catalogo.php')) . '">'
        . temporada_estrella() . '<span class="tp-franja-txt">' . implode('<span class="tp-franja-sep" aria-hidden="true">·</span>', $partes) . '</span>' . temporada_estrella() . '</a>';
}

/** Fecha válida AAAA-MM-DD (o vacío). */
function aviso_fecha_valida(string $f): bool
{
    if ($f === '') return true;
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $f, $m)) return false;
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}
/** "16 de noviembre" */
function aviso_fecha_bonita(string $f): string
{
    $t = strtotime($f . ' 12:00');
    return $t ? (int) date('j', $t) . ' de ' . AVISO_MESES[(int) date('n', $t) - 1] : $f;
}

/** activo | programado | terminado | apagado (según la fecha de hoy en México). */
function aviso_estado(array $a): string
{
    if (empty($a['activo'])) return 'apagado';
    $hoy = date('Y-m-d');
    if ($a['desde'] !== '' && $hoy < $a['desde']) return 'programado';
    if ($a['hasta'] !== '' && $hoy > $a['hasta']) return 'terminado';
    return 'activo';
}

/** A dónde puede llevar el botón: [clave => texto], agrupado para el panel. */
function aviso_destinos(): array
{
    $grupos = [
        'Tienda' => ['tienda' => 'Toda la tienda', 'ofertas' => 'Ofertas', 'depto:mujer' => 'Mujer', 'depto:hombre' => 'Hombre'],
        'Una sección' => [],
        'Un producto' => [],
    ];
    foreach (CATEGORIAS as $k => $n) $grupos['Una sección']['cat:' . $k] = $n;
    foreach (ordenar(productos_visibles(), 'nuevo') as $p) $grupos['Un producto']['producto:' . $p['id']] = $p['nombre'];
    return $grupos;
}
/** Dirección del botón. Si la sección o el producto ya no existen, lleva a toda la tienda. */
function aviso_url(string $enlace): string
{
    [$tipo, $valor] = array_pad(explode(':', $enlace, 2), 2, '');
    switch ($tipo) {
        case 'ofertas': return url_catalogo(['oferta' => 1]);
        case 'depto': return isset(DEPTOS[$valor]) ? url_catalogo(['depto' => $valor]) : 'catalogo.php';
        case 'cat': return isset(CATEGORIAS[$valor]) ? url_catalogo(['cat' => $valor]) : 'catalogo.php';
        case 'producto':
            $p = buscar_producto($valor);
            return $p ? url_producto($p) : 'catalogo.php';
        default: return 'catalogo.php';
    }
}
/** Foto del aviso: la que subió la dueña o la de un producto. ['sm', 'lg'] o null. */
function aviso_foto(array $a): ?array
{
    if (is_array($a['foto']) && !empty($a['foto']['sm'])) return $a['foto'];
    if ($a['producto'] !== '') {
        $p = buscar_producto((string) $a['producto']);
        if ($p && !empty($p['fotos'][0]['sm'])) return $p['fotos'][0];
    }
    return null;
}
/** Precio que se pone sobre la foto cuando el aviso usa la foto de un producto (0 = sin precio). */
function aviso_precio(array $a): float
{
    if (is_array($a['foto']) && !empty($a['foto']['sm'])) return 0.0;
    $p = $a['producto'] !== '' ? buscar_producto((string) $a['producto']) : null;
    return $p ? (float) $p['precio'] : 0.0;
}
/** Deja un aviso listo para dibujarse (dirección del botón, foto y precio). */
function aviso_preparar(array $a): array
{
    $a['url'] = aviso_url((string) $a['enlace']);
    $a['precio'] = aviso_precio($a); // antes de la foto: si la foto es del producto, lleva su precio
    $a['foto'] = aviso_foto($a);
    if (!isset(AVISO_ESTILOS[$a['estilo']])) $a['estilo'] = 'vino';
    return $a;
}

/** Lo que se ve en la portada, en orden (solo los avisos activos de la dueña). */
function avisos_portada(): array
{
    $lista = [];
    foreach (avisos_datos()['avisos'] as $a) {
        if (aviso_estado($a) !== 'activo' || trim((string) $a['titulo']) === '') continue;
        $lista[] = aviso_preparar($a);
    }
    return $lista;
}

/** Dibuja un aviso (en la portada y en la vista previa del panel). $prefijo: "" en la tienda, "../" en el panel.
    $arriba: si es lo primero que se ve; su foto carga antes que todo (si no, espera a que alguien se acerque). */
function aviso_html(array $a, int $i = 0, int $total = 1, string $prefijo = '', bool $arriba = true): string
{
    $url = $prefijo . ($a['url'] ?? 'catalogo.php');
    $boton = trim((string) ($a['boton'] ?? ''));
    $prioridad = $arriba && $i === 0 && $prefijo === '' ? ' fetchpriority="high"' : ' loading="lazy"';

    // Lado derecho: la foto del aviso.
    $media = '';
    if (!empty($a['foto']['sm'])) {
        $f = $a['foto'];
        $media = '<a class="aviso-foto" href="' . h($url) . '" tabindex="-1" aria-hidden="true">'
            . '<img src="' . h($prefijo . $f['sm']) . '"'
            . foto_tamanos($f, '(min-width: 960px) 300px, 40vw', $prefijo)
            . ' width="480" height="600" alt="" decoding="async"' . $prioridad . '>'
            . (!empty($a['precio']) ? '<span class="aviso-precio">' . dinero($a['precio']) . '</span>' : '')
            . '</a>';
    }

    $h = '<article class="aviso aviso-' . h($a['estilo']) . ($media !== '' ? ' aviso-con-media' : '') . '"'
        . ($total > 1 ? ' aria-roledescription="aviso" aria-label="' . ($i + 1) . ' de ' . $total . '"' : '') . '>';
    $h .= '<div class="aviso-inner"><div class="aviso-copy">';
    if (trim((string) $a['etiqueta']) !== '') $h .= '<span class="aviso-etiqueta">' . h($a['etiqueta']) . '</span>';
    $h .= '<h2 class="aviso-titulo">' . h($a['titulo']) . '</h2>';
    if (trim((string) $a['texto']) !== '') $h .= '<p class="aviso-texto">' . h($a['texto']) . '</p>';
    $pie = '';
    if ($boton !== '') $pie .= '<a class="aviso-btn" href="' . h($url) . '">' . h($boton) . ' <span aria-hidden="true">→</span></a>';
    if (!empty($a['hasta'])) $pie .= '<span class="aviso-fecha">Válido hasta el ' . h(aviso_fecha_bonita($a['hasta'])) . '</span>';
    if ($pie !== '') $h .= '<div class="aviso-pie">' . $pie . '</div>';
    $h .= '</div>';
    if ($media !== '') $h .= '<div class="aviso-media">' . $media . '</div>';
    return $h . '</div></article>';
}

/** Carrusel completo para la portada, a todo lo ancho ('' si no hay avisos). $arriba: false si antes va la vitrina. */
function avisos_carrusel(bool $arriba = true): string
{
    $lista = avisos_portada();
    $n = count($lista);
    if (!$n) return '';
    $slides = '';
    foreach ($lista as $i => $a) $slides .= aviso_html($a, $i, $n, '', $arriba);
    $controles = '';
    if ($n > 1) {
        $controles = '<button class="gal-arrow gal-prev aviso-flecha" type="button" data-prev aria-label="Aviso anterior">' . icono('left') . '</button>'
            . '<button class="gal-arrow gal-next aviso-flecha" type="button" data-next aria-label="Aviso siguiente">' . icono('right') . '</button>';
    }
    return '<section class="avisos" aria-label="Avisos y promociones">'
        . '<div class="avisos-carrusel' . ($n > 1 ? ' avisos-varios' : '') . '" data-gallery' . ($n > 1 ? ' aria-roledescription="carrusel"' : '') . '>'
        . '<div class="gal-track avisos-track" data-track>' . $slides . '</div>' . $controles
        . ($n > 1 ? '<div class="gal-dots avisos-dots" aria-hidden="true">' . str_repeat('<span></span>', $n) . '</div>' : '')
        . '</div></section>';
}

/* ---------- Vitrina de destacados (hasta arriba de la portada) ---------- */

/** Los productos más caros que se ven en la tienda (con foto), del más caro al más barato. */
function vitrina_productos(int $max = 10): array
{
    return productos_destacados($max);
}

/** Cómo carga cada foto de la vitrina: en el celular se ven dos al abrir (la primera va antes que todo);
    las demás las pide main.js poco antes de que les toque pasar. En las vistas previas del panel, todas esperan. */
function vitrina_carga(int $i, string $prefijo = ''): string
{
    if ($prefijo !== '') return ' loading="lazy"';
    return $i === 0 ? ' fetchpriority="high"' : ($i === 1 ? '' : ' loading="lazy"');
}

/** Lo grande del letrero: "3 meses sin intereses" y, abajo, "en compras desde $1,200" (igual en todas las temporadas). */
function vitrina_meses_grande(): string
{
    return '<span class="vg-num">' . mp_meses() . '</span> <span class="vg-txt">meses <span>sin intereses</span></span>'
        . ' <span class="vg-min"><span class="vg-min-txt">En compras desde</span> <span class="vg-min-precio">' . h(dinero(mp_minimo())) . '</span></span>';
}

/**
 * La vitrina: un letrero grande a todo lo ancho. A la izquierda, en grande, "3 meses sin intereses" (en compras desde $1,200)
 * (cuando se enseña el pago con tarjeta; si no, "Piezas destacadas"). A la derecha, bloques grandes con
 * los productos más caros, pasando solos uno por uno; también se mueven con las flechas de los lados
 * o con el dedo. Se detienen solos mientras la persona pasa el cursor, los toca o usa el teclado.
 * $prefijo: "" en la tienda, "../" en la vista previa del panel.
 */
function vitrina_html(string $prefijo = ''): string
{
    $lista = vitrina_productos();
    if (count($lista) < 2) return '';
    $temporada = temporada_activa();
    if ($temporada) return vitrina_temporada_html($temporada, $lista, $prefijo);
    $meses = mp_meses_anuncio();
    $items = '';
    foreach ($lista as $i => $p) {
        $precio = (float) $p['precio'];
        $off = descuento($p);
        $items .= '<li class="vitrina-item"><a href="' . h($prefijo . url_producto($p)) . '">'
            . '<span class="vitrina-foto"><img src="' . h($prefijo . $p['fotos'][0]['sm']) . '" width="480" height="600" alt=""' . vitrina_carga($i, $prefijo) . ' decoding="async">'
            . ($off ? oferta_notita_html('vitrina-off', '') : '') . '</span>'
            . '<span class="vitrina-nombre">' . h($p['nombre']) . '</span>'
            . '<span class="vitrina-precio">' . dinero($precio) . ($off ? ' <s class="tp-antes"><span class="sr-only">antes </span>' . dinero((float) $p['precio_antes']) . '</s>' : '') . '</span>'
            . mp_mensualidad_html($precio, 'vitrina-meses')
            . '</a></li>';
    }
    $copy = '';
    if ($meses) {
        if (mp_vista_previa() && vista_local()) $copy .= '<span class="vitrina-previa">Vista previa · en tu compu; en internet ya se ve</span>';
        $copy .= '<span class="vitrina-etiqueta">Meses sin intereses</span>'
            . '<h2 id="vitrina-titulo" class="vitrina-grande">' . vitrina_meses_grande() . '</h2>'
            . '<p class="vitrina-texto">Llévate tu pieza favorita y págala en ' . mp_meses() . ' mensualidades sin intereses con tu tarjeta de crédito.</p>'
            . '<ul class="vitrina-tarjetas" aria-label="Tarjetas de crédito"><li>Visa</li><li>Mastercard</li><li>American Express</li></ul>'
            . '<a class="vitrina-cta" href="' . h($prefijo . 'catalogo.php?orden=precio-desc') . '">Comprar ahora <span aria-hidden="true">→</span></a>'
            . '<p class="vitrina-legal">Con tarjeta de crédito, en la página segura de Mercado Pago. De contado, paga por transferencia.</p>';
    } else {
        $copy .= '<span class="vitrina-etiqueta">Lo más especial de la tienda</span>'
            . '<h2 id="vitrina-titulo" class="vitrina-titulo">Piezas <em>destacadas</em></h2>'
            . '<p class="vitrina-texto">Nuestras piezas más especiales, todas originales.</p>'
            . '<a class="vitrina-cta" href="' . h($prefijo . 'catalogo.php?orden=precio-desc') . '">Comprar ahora <span aria-hidden="true">→</span></a>';
    }
    return '<section class="vitrina" aria-labelledby="vitrina-titulo">'
        . '<div class="container vitrina-inner">'
        . '<div class="vitrina-copy">' . $copy . '</div>'
        . '<div class="vitrina-marco" data-vitrina role="region" aria-roledescription="carrusel" aria-label="Piezas destacadas">'
        . '<button class="vitrina-flecha vitrina-prev" type="button" data-vitrina-prev aria-label="Pieza anterior">' . icono('left') . '</button>'
        . '<ul class="vitrina-track" data-vitrina-track>' . $items . '</ul>'
        . '<button class="vitrina-flecha vitrina-next" type="button" data-vitrina-next aria-label="Pieza siguiente">' . icono('right') . '</button>'
        . '</div></div></section>';
}

/**
 * La vitrina vestida de temporada, con el acomodo y el arte del diseño que eligió la dueña
 * (ver TEMPORADA_DISENOS). Siempre dice en grande "N meses sin intereses" con la compra mínima (cuando se enseña el
 * pago con tarjeta), la frase de ofertas en grande ("¡Hay ofertas de Navidad en toda la tienda!", solo si
 * hay piezas con descuento), el texto y el botón.
 * Las piezas con descuento van primero, con "Oferta" y su precio de antes tachado (sin porcentajes).
 */
function vitrina_temporada_html(array $t, array $lista, string $prefijo = ''): string
{
    usort($lista, fn($a, $b) => ((int) (descuento($b) > 0) <=> (int) (descuento($a) > 0)) ?: ((float) $b['precio'] <=> (float) $a['precio']));
    $d = $t['d'];
    $acomodo = $d['acomodo'];
    $meses = mp_meses_anuncio();
    $ofertas = hay_ofertas();
    $items = '';
    foreach ($lista as $i => $p) {
        $precio = (float) $p['precio'];
        $off = descuento($p) > 0;
        $items .= '<li class="vitrina-item"><a href="' . h($prefijo . url_producto($p)) . '">'
            . '<span class="vitrina-foto"><img src="' . h($prefijo . $p['fotos'][0]['sm']) . '" width="480" height="600" alt=""' . vitrina_carga($i, $prefijo) . ' decoding="async">'
            . ($off ? oferta_notita_html('vitrina-off tp-oferta', $t['tema']) : '') . '</span>'
            . '<span class="vitrina-nombre">' . h($p['nombre']) . '</span>'
            . '<span class="vitrina-precio">' . dinero($precio) . ($off ? ' <s class="tp-antes"><span class="sr-only">antes </span>' . dinero((float) $p['precio_antes']) . '</s>' : '') . '</span>'
            . mp_mensualidad_html($precio, 'vitrina-meses')
            . '</a></li>';
    }
    $grande = vitrina_meses_grande();
    $nombre = temporada_titulo_html($t['nombre']);
    switch ($acomodo) {
        case 'titulo':   // El nombre enorme y, encima, un sello dorado con los meses
            $cabeza = '<div class="tp-titulo-bloque"><h2 id="vitrina-titulo" class="vitrina-titulo tp-gran-titulo">' . $nombre . '</h2>'
                . ($meses ? '<p class="vitrina-grande tp-sello">' . $grande . '</p>' : '') . '</div>';
            break;
        case 'centrado': // El nombre y, abajo, los meses en un renglón
            $cabeza = '<h2 id="vitrina-titulo" class="vitrina-titulo tp-nombre">' . $nombre . '</h2>'
                . ($meses ? '<p class="vitrina-grande tp-renglon">' . $grande . '</p>' : '');
            break;
        default:         // clasico, marco y espejo: los meses en grande (los nuevos llevan el nombre arriba)
            $cabeza = ($acomodo === 'clasico' ? '' : '<p class="tp-ceja">' . h($t['nombre']) . '</p>')
                . ($meses
                    ? '<h2 id="vitrina-titulo" class="vitrina-grande">' . $grande . '</h2>'
                    : '<h2 id="vitrina-titulo" class="vitrina-titulo">' . temporada_titulo_html($t['titulo']) . '</h2>');
    }
    $cta = '<a class="vitrina-cta" href="' . h($prefijo . ($ofertas ? 'catalogo.php?oferta=1' : 'catalogo.php')) . '">' . h($ofertas ? 'Ver ofertas' : $t['boton']) . ' <span aria-hidden="true">→</span></a>';
    $legal = trim(($ofertas ? 'Ofertas hasta agotar existencias. ' : '') . ($meses ? 'Meses sin intereses con tarjeta de crédito en compras desde ' . dinero(mp_minimo()) . '.' : ''));
    $copy = temporada_arte_html($d['arte_copy'], 'tp-c', $prefijo)
        . $cabeza
        . ($ofertas ? '<p class="tp-oferta-linea"><span class="tol-de">¡Hay ofertas de ' . h($t['de']) . '</span> <span class="tol-toda">en toda la tienda!</span></p>' : '')
        . '<p class="vitrina-texto">' . h($t['texto']) . '</p>'
        . $cta . ($legal !== '' ? '<p class="vitrina-legal">' . h($legal) . '</p>' : '');

    return '<section class="vitrina vitrina-temporada tp-' . h($t['tema']) . ' tp-d-' . h($t['tema'] . '-' . $t['diseno']) . ' tp-l-' . h($acomodo) . '" aria-labelledby="vitrina-titulo">'
        . '<div class="tp-decor" aria-hidden="true">' . temporada_decor_html($t, $prefijo) . '</div>'
        . '<div class="container vitrina-inner">'
        . '<div class="vitrina-copy">' . $copy . '</div>'
        . '<div class="vitrina-marco" data-vitrina role="region" aria-roledescription="carrusel" aria-label="Piezas de ' . h($t['nombre']) . '">'
        . '<button class="vitrina-flecha vitrina-prev" type="button" data-vitrina-prev aria-label="Pieza anterior">' . icono('left') . '</button>'
        . '<ul class="vitrina-track" data-vitrina-track>' . $items . '</ul>'
        . '<button class="vitrina-flecha vitrina-next" type="button" data-vitrina-next aria-label="Pieza siguiente">' . icono('right') . '</button>'
        . '</div></div></section>';
}

/** Los dibujos del diseño (archivos SVG de assets/img/temporadas), numerados tp-a1, tp-a2… o tp-c1, tp-c2…
    Llevan marca de versión: si un dibujo cambia (como el reloj con segundero), la clienta ve el nuevo al instante. */
function temporada_arte_html(array $archivos, string $clase, string $prefijo = ''): string
{
    static $tam = [];
    $h = '';
    foreach ($archivos as $n => $a) {
        $ruta = 'assets/img/temporadas/' . $a . '.svg';
        if (!isset($tam[$a])) {
            $tam[$a] = [100, 100];
            $svg = @file_get_contents(__DIR__ . '/../' . $ruta, false, null, 0, 300);
            if ($svg && preg_match('/viewBox="0 0 (\d+) (\d+)"/', $svg, $m)) $tam[$a] = [(int) $m[1], (int) $m[2]];
        }
        $h .= '<img class="tp-arte ' . $clase . ($n + 1) . '" src="' . h($prefijo . $ruta . (function_exists('v_archivo') ? '?v=' . v_archivo($ruta) : '')) . '" width="' . $tam[$a][0] . '" height="' . $tam[$a][1] . '" alt="" aria-hidden="true" decoding="async">';
    }
    return $h;
}

/** Lo de atrás: el arte del diseño, los adornos que cuelgan (Navidad y Black Friday A) y las partículas. */
function temporada_decor_html(array $t, string $prefijo = ''): string
{
    $d = $t['d'];
    $clave = $t['tema'] . '-' . $t['diseno'];
    $h = temporada_arte_html($d['arte'], 'tp-a', $prefijo);
    if ($clave === 'navidad-a') {
        // Serie de foquitos: cada foquito es un punto redondo que no se aplasta aunque la tira se estire a lo ancho.
        $h .= '<svg class="tp-foquitos" viewBox="0 0 1000 46" preserveAspectRatio="none">'
            . '<path d="M0 6 Q 62 34 125 6 T 250 6 T 375 6 T 500 6 T 625 6 T 750 6 T 875 6 T 1000 6" fill="none" stroke="rgba(212,176,106,.55)" stroke-width="1.5" vector-effect="non-scaling-stroke"/>';
        for ($k = 0; $k < 16; $k++) {
            $x = 31 + $k * 62.5;
            $h .= '<path d="M' . $x . ' 16.5V23" stroke="#8c6526" stroke-width="3" vector-effect="non-scaling-stroke"/>'
                . '<path class="tp-foco" d="M' . $x . ' 27h.01" stroke="' . ($k % 3 === 1 ? '#a33a58' : '#f1d48d') . '" stroke-width="10" stroke-linecap="round" vector-effect="non-scaling-stroke"/>';
        }
        $h .= '</svg>';
    }
    if ($clave === 'blackfriday-a') $h .= '<span class="tp-cinta"></span>';
    if ($clave === 'padre-a') $h .= '<span class="tp-rayas"></span>';
    if ($clave === 'navidad-a' || $clave === 'blackfriday-a') {
        // Adornos grandes que cuelgan de hilos, del lado del texto (en el celular quedan arriba).
        $forma = $clave === 'navidad-a' ? 'esfera' : 'etiqueta';
        $grande = $forma === 'esfera' ? 1 : 1.4;
        foreach ([[6, 40, 26, ''], [13, 22, 20, ' is-vino'], [21, 46, 24, ''], [30, 26, 18, ' is-vino'], [38, 38, 22, '']] as $k => [$x, $largo, $tam, $c]) {
            if ($grande > 1) $largo -= 6;
            $h .= '<span class="tp-colgante tp-c-' . $forma . $c . '" style="left:' . $x . '%;--t:' . round($tam * $grande) . 'px;animation-delay:-' . ($k * 0.9) . 's"><i style="height:' . $largo . 'px"></i><b></b></span>';
        }
    }
    // Partículas: caen, suben o brillan según el diseño (las de la izquierda no salen en el celular;
    // en la compu, que es más ancha, salen 6 más para que no se vea vacío).
    if ($d['particula'] !== '') {
        $lugares = [[8, 0, 14, 22], [19, 3, 18, 70], [33, 7, 12, 12], [47, 1, 16, 88], [58, 5, 13, 8], [69, 9, 19, 92], [81, 2, 15, 40], [97, 6, 12, 75],
            [3, 10, 17, 55, 1], [26, 4, 15, 34, 1], [40, 11, 19, 60, 1], [52, 8, 14, 20, 1], [75, 12, 16, 64, 1], [89, 5, 13, 26, 1]];
        $tipos = explode(',', $d['particula']);
        foreach ($lugares as $k => $l) {
            [$x, $espera, $dura, $y] = $l;
            $h .= '<span class="tp-p tp-p-' . h($tipos[$k % count($tipos)]) . ($k % 3 === 1 ? ' is-vino' : '') . ($x < 50 ? ' is-izq' : '') . (isset($l[4]) ? ' is-ancho' : '')
                . '" style="left:' . $x . '%;--y:' . $y . '%;animation-delay:-' . $espera . 's;--dura:' . $dura . 's"></span>';
        }
    }
    return $h;
}
