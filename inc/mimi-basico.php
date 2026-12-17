<?php
/* MJ Shopping Time — SiriTime en modo básico (sin inteligencia artificial).
   Contesta con lo que ya sabe la tienda: el buscador, los productos visibles y respuestas fijas.
   Se usa cuando no hay clave de Google, cuando se acaba el límite del día o cuando Google no responde.
   Nunca inventa productos, precios, envíos ni formas de pago. */
declare(strict_types=1);
require_once __DIR__ . '/mercadopago.php';

/** Palabras de plática que no sirven para buscar productos. */
const MIMI_RELLENO = ['recomienda', 'recomiendas', 'recomiendame', 'recomendar', 'recomendarme', 'recomendacion', 'recomendaciones',
    'sugiere', 'sugieres', 'sugerencia', 'puedes', 'podrias', 'puede', 'pueden', 'podria', 'ayuda', 'ayudar', 'ayudame', 'ayudas',
    'gustaria', 'quisiera', 'queria', 'busca', 'buscar', 'buscando', 'encuentra', 'encontrar', 'ensenas', 'mostrar', 'muestra', 'muestras',
    'informacion', 'info', 'sobre', 'acerca', 'disponible', 'disponibles', 'existencia', 'existencias', 'stock', 'hola', 'buenas',
    'buenos', 'dias', 'tardes', 'noches', 'gracias', 'oye', 'mimi', 'bonita', 'bonito', 'bonitas', 'bonitos', 'linda', 'lindo',
    'lindas', 'lindos', 'cuanto', 'cuantos', 'cuanta', 'vale', 'valen', 'venden', 'vendes', 'manejan', 'manejas', 'tendran',
    'tendras', 'tienes', 'otra', 'otro', 'otras', 'otros', 'plis', 'porfis', 'tambien', 'solo', 'aqui', 'ahi', 'esta', 'estan',
    'este', 'estos', 'estas', 'esas', 'esos', 'ese', 'esa', 'eso', 'tienda', 'producto', 'productos', 'articulo', 'articulos',
    'cosa', 'cosas', 'opcion', 'opciones', 'modelo', 'modelos', 'tengo', 'seria', 'sea', 'sean', 'asi', 'hago', 'hacer', 'hace',
    'puedo', 'quieres', 'saber', 'favor', 'gusta', 'gustan', 'nos', 'les', 'le', 'ustedes', 'usted', 'yo', 'mis', 'cual', 'cuales',
    'que', 'qué', 'pues', 'bien', 'super', 'muy', 'poco', 'mucho', 'bueno', 'buena', 'buenos', 'buenas', 'chido', 'chida', 'vendan',
    'regalo', 'regalos', 'regalar', 'obsequio', 'sorpresa', 'cumpleanos', 'aniversario', 'hacen', 'haces', 'tendrian', 'ofrecen'];

/** Temas que se contestan con texto fijo (y que no cuentan como búsqueda). */
const MIMI_TEMAS = [
    'comprar' => ['comprar', 'compro', 'compra', 'pedido', 'pedidos', 'pedir', 'pido', 'ordenar', 'ordeno', 'carrito', 'apartar', 'aparto', 'apartado'],
    'envio' => ['envio', 'envios', 'enviar', 'envian', 'mandan', 'entrega', 'entregas', 'entregan', 'domicilio', 'paqueteria', 'llega', 'llegan', 'recoger'],
    'pago' => ['pago', 'pagos', 'pagar', 'tarjeta', 'tarjetas', 'transferencia', 'efectivo', 'deposito', 'oxxo', 'meses', 'contado'],
    'lugar' => ['ubicacion', 'ubicados', 'ubican', 'direccion', 'donde', 'fisica', 'local', 'horario', 'horarios', 'abren', 'cierran'],
    'original' => ['original', 'originales', 'pirata', 'piratas', 'replica', 'replicas', 'clon', 'autentico', 'autenticos', 'autentica', 'autenticas'],
    'talla' => ['talla', 'tallas', 'medida', 'medidas', 'mido', 'calzo', 'numero'],
    'cambios' => ['garantia', 'devolucion', 'devoluciones', 'cambio', 'cambios', 'reembolso', 'devolver'],
    'whatsapp' => ['whatsapp', 'whats', 'wasap', 'telefono', 'contacto', 'contactar', 'llamar'],
];

function mimi_respuesta_tema(string $tema): string
{
    switch ($tema) {
        case 'comprar':
            if (mp_activo()) {
                return "Así haces tu pedido:\n1. Entra al producto que te guste, elige la talla (si tiene) y la cantidad, y toca “Agregar al carrito”.\n2. Abre tu carrito (arriba a la derecha). Toca “Pagar con transferencia” (te llega tu número de pedido y por WhatsApp te mandamos los datos para transferir) o “Pagar con tarjeta” para pagar en la página segura de Mercado Pago.\n3. La entrega la acordamos contigo por WhatsApp.";
            }
            return "Así haces tu pedido:\n1. Entra al producto que te guste, elige la talla (si tiene) y la cantidad, y toca “Agregar al carrito”.\n2. Abre tu carrito (arriba a la derecha) y toca “Pagar con transferencia”: te llega tu número de pedido y el mensaje de WhatsApp sale listo con tus productos y el total.\n3. Por WhatsApp te mandamos los datos para transferir y acordamos la entrega.";
        case 'envio':
            return 'La entrega se acuerda contigo por WhatsApp cuando haces tu pedido. Escríbenos y lo platicamos.';
        case 'pago':
            if (mp_activo()) {
                return 'Puedes pagar por transferencia: en tu carrito toca “Pagar con transferencia” y por WhatsApp te mandamos los datos. También puedes pagar con tarjeta de crédito o débito con el botón “Pagar con tarjeta” (es la página segura de Mercado Pago'
                    . (mp_hay_meses() ? '; con tarjeta de crédito puedes pagar ' . mp_meses_nombre() . ', que dependen de tu banco' : '')
                    . ').';
            }
            return 'Se paga por transferencia: en tu carrito toca “Pagar con transferencia”, te llega tu número de pedido y por WhatsApp te mandamos los datos para transferir.'
                . (mp_vista_previa() ? ' El pago con tarjeta (' . mp_meses_nombre() . ') llega muy pronto.' : '');
        case 'lugar':
            return 'Para ubicación, horarios o entregas en persona, escríbenos por WhatsApp y te damos los detalles.';
        case 'original':
            return 'Todos los productos de la tienda son originales. Si quieres más detalles de alguno, pregúntanos por WhatsApp.';
        case 'talla':
            return 'Las tallas disponibles aparecen en la página de cada producto. Si dudas cuál te queda, escríbenos por WhatsApp y te ayudamos.';
        case 'cambios':
            return 'Para cambios, devoluciones o reembolsos, escríbenos por WhatsApp.';
        case 'whatsapp':
            return 'Puedes escribirnos con el botón de WhatsApp que está al final de la página. Si ya elegiste, en tu carrito toca “Pagar con transferencia” y manda tu pedido por WhatsApp desde ahí.';
    }
    return '';
}

/** Lista corta de productos con precio y enlace. */
function mimi_lista_productos(array $lista, array &$enlaces): string
{
    $lineas = [];
    foreach (array_slice($lista, 0, 4) as $p) {
        $precio = dinero($p['precio']);
        if (descuento($p)) $precio .= ' (en oferta, antes ' . dinero($p['precio_antes']) . ')';
        $tallas = !empty($p['tallas']) ? ' · ' . etiqueta_talla($p) . ': ' . implode(', ', $p['tallas']) : '';
        $lineas[] = '• ' . $p['nombre'] . ' — ' . $precio . $tallas . ' ' . url_producto($p);
        $enlaces[$p['id']] = $p['nombre'];
    }
    return implode("\n", $lineas);
}

/** Secciones que sí tienen productos, en texto ("bolsas y mochilas, lociones y perfumes y …"). */
function mimi_secciones_texto(): string
{
    $conteo = [];
    foreach (productos_visibles() as $p) $conteo[$p['cat']] = true;
    $nombres = array_map(fn($c) => mb_strtolower(nombre_cat($c)), array_keys(array_intersect_key(CATEGORIAS, $conteo)));
    if (count($nombres) < 2) return implode('', $nombres);
    $ultimo = array_pop($nombres);
    return implode(', ', $nombres) . ' y ' . $ultimo;
}

/**
 * Responde una pregunta sin IA.
 * Devuelve ['texto' => string, 'enlaces' => [id => nombre]].
 */
function mimi_basico(string $pregunta): array
{
    $enlaces = [];
    $t = ' ' . trim(preg_replace('/[^a-z0-9$ ]+/', ' ', normaliza($pregunta)) ?? '') . ' ';
    $palabras_todas = array_values(array_filter(explode(' ', trim($t))));

    // 0. Si preguntan su nombre o quién es, se presenta (sin buscar productos).
    if (preg_match('/ (como te llamas|cual es tu nombre|tu nombre|quien eres|quien me atiende|con quien hablo|eres un robot|eres una persona|eres real) /', $t)) {
        return ['texto' => 'Me llamo SiriTime y soy la asistente de ' . TIENDA_NOMBRE . '. Te ayudo a encontrar productos de la tienda y te explico cómo hacer tu pedido. ¿Qué buscas hoy?', 'enlaces' => []];
    }

    // 1. Temas con respuesta fija
    $temas = [];
    foreach (MIMI_TEMAS as $tema => $lista) {
        foreach ($lista as $w) {
            if (strpos($t, ' ' . $w . ' ') !== false) { $temas[] = $tema; break; }
        }
    }
    if (preg_match('/ como (le )?(hago|compro|pido|ordeno|funciona|se compra|se pide) /', $t)) $temas[] = 'comprar';
    $temas = array_values(array_unique($temas));
    if (in_array('comprar', $temas, true) && in_array('whatsapp', $temas, true)) $temas = array_values(array_diff($temas, ['whatsapp']));

    // 2. Búsqueda de productos con lo que sobra
    $i = interpretar_busqueda($pregunta);
    $quitar = array_merge(MIMI_RELLENO, ...array_values(MIMI_TEMAS));
    $i['palabras'] = array_values(array_filter($i['palabras'], fn($w) => !in_array($w, $quitar, true) && !ctype_digit($w)));
    $con_filtros = $i['depto'] || $i['cats'] || $i['marca'] || $i['oferta'] || $i['max'] || $i['min'] || $i['barato'];
    $busca = $con_filtros || $i['palabras'];

    $partes = [];
    $pregunta_como = (bool) preg_match('/ como /', $t);

    $resultado = '';
    $hay_productos = false;
    if ($busca) {
        $parcial = false;
        $lista = filtrar($i, $parcial);
        $aviso = '';
        if (!$lista && $i['palabras'] && $con_filtros) {
            $lista = filtrar(array_merge($i, ['palabras' => []]));
            if ($lista) $aviso = 'No encontré exactamente eso, pero mira estas opciones:';
        }
        $orden_precio = '';
        if (!$lista && ($i['max'] || $i['min']) && ($i['cats'] || $i['depto'] || $i['marca'] || $i['oferta'])) {
            $lista = filtrar(array_merge($i, ['palabras' => [], 'max' => 0, 'min' => 0]));
            if ($lista) {
                $aviso = 'No encontré opciones en ese precio; estas son las más cercanas:';
                $orden_precio = $i['min'] ? 'precio-desc' : 'precio-asc';
            }
        }
        $orden = $orden_precio ?: ($i['barato'] ? 'precio-asc' : ($i['palabras'] && !$aviso ? 'relevancia' : 'nuevo'));
        $lista = ordenar($lista, $orden);
        if (!$i['barato'] && $orden === 'nuevo') {
            usort($lista, fn($a, $b) => (int) !empty($b['destacado']) <=> (int) !empty($a['destacado']));
        }

        $conteo = conteo_secciones();
        if (!$lista && count($i['cats']) === 1 && empty($conteo[$i['cats'][0]])) {
            $resultado = 'Todavía no tenemos ' . mb_strtolower(nombre_cat($i['cats'][0])) . '; esa sección llega muy pronto. Si buscas algo en especial, pregúntanos por WhatsApp y te decimos qué podemos conseguir.';
        } elseif (!$lista && ($con_filtros || !$temas)) {
            $resultado = 'No encontré eso en la tienda. Ahora tenemos ' . mimi_secciones_texto() . '. Dime qué te interesa o pregúntanos por WhatsApp.';
        } elseif ($lista) {
            $hay_productos = true;
            $total = count($lista);
            $intro = $aviso ?: ($total > 4 ? "Encontré {$total} opciones; aquí van algunas:" : ($total === 1 ? 'Encontré esta opción:' : 'Encontré estas opciones:'));
            $resultado = $intro . "\n" . mimi_lista_productos($lista, $enlaces);
            if ($total > 4) $resultado .= "\nPuedes ver todas con el buscador de arriba.";
        }
    }

    // Respuestas fijas primero; "cómo comprar" corto si ya hay productos y no lo preguntó con "cómo".
    foreach ($temas as $tema) {
        if ($tema === 'comprar' && $hay_productos && !$pregunta_como) continue;
        $partes[] = mimi_respuesta_tema($tema);
    }
    if ($resultado !== '') $partes[] = $resultado;
    if ($hay_productos && !array_intersect($temas, ['envio', 'pago', 'lugar', 'whatsapp'])) {
        $partes[] = in_array('comprar', $temas, true) && !$pregunta_como
            ? 'Para pedirlo, agrégalo al carrito y toca “Pagar con transferencia”: te sale tu número de pedido y lo mandas por WhatsApp.'
            : 'Si alguno te gusta, agrégalo al carrito y haz tu pedido desde ahí.';
    }

    if (!$partes) {
        $saludo = (bool) array_intersect($palabras_todas, ['hola', 'buenas', 'buenos', 'hey', 'saludos', 'holi', 'ola']);
        $gracias = (bool) array_intersect($palabras_todas, ['gracias', 'grax', 'thanks', 'gracia']);
        $que_hay = (bool) array_intersect($palabras_todas, ['venden', 'vendes', 'manejan', 'manejas', 'tienen', 'tienes', 'ofrecen', 'catalogo', 'hay', 'venta', 'secciones']);
        if ($gracias) {
            $partes[] = '¡Con mucho gusto! Si buscas algo más, aquí estoy.';
        } elseif ($que_hay) {
            $partes[] = ($saludo ? '¡Hola! ' : '') . 'Ahora tenemos ' . mimi_secciones_texto() . '. Escríbeme qué buscas (por ejemplo “bolsa negra”, “perfume para regalo” o “algo de menos de $500”) y te muestro opciones.';
        } elseif ($saludo && count($palabras_todas) <= 4) {
            $partes[] = '¡Hola! Soy SiriTime. Te ayudo a encontrar productos de la tienda y te explico cómo hacer tu pedido. Escríbeme lo que buscas, por ejemplo “bolsa negra”, “perfume para regalo” o “algo de menos de $500”.';
        } else {
            $partes[] = 'Perdón, con eso no te puedo ayudar; solo sé de la tienda. Ahora tenemos ' . mimi_secciones_texto() . '. Escríbeme qué buscas (por ejemplo “bolsa negra” o “perfume para regalo”) o pregúntame cómo hacer tu pedido.';
        }
    }

    return ['texto' => implode("\n\n", $partes), 'enlaces' => $enlaces];
}
