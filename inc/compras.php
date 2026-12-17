<?php
/* MJ Shopping Time — piezas de "Mis compras" y el botón de Google (las usan cuenta.php y compras.php). */
declare(strict_types=1);

/** Botón "Continuar con Google" (versión oscura de Google). $volver: a dónde regresa después ('cuenta' o 'compras'). */
function boton_google(string $volver = 'cuenta'): string
{
    return '<a class="btn-google" href="entrar-google.php?volver=' . h($volver) . '">'
        . '<svg viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>'
        . '<path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>'
        . '<path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>'
        . '<path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>'
        . '<span>Continuar con Google</span></a>';
}

/** Estado de una compra, en palabras de la clienta. */
function compra_estado(array $p): string
{
    return ($p['estado'] ?? '') === 'reembolsado' ? 'Escríbenos por WhatsApp' : 'Pagado';
}

/** La lista de compras con fotos. $max > 0 enseña solo las más recientes. */
function compras_lista(array $lista, int $max = 0): string
{
    if ($max > 0) $lista = array_slice($lista, 0, $max);
    $html = '<ul class="mis-compras">';
    foreach ($lista as $p) {
        $fecha = strtotime((string) (($p['pagado_en'] ?? '') ?: $p['creado']));
        $piezas = array_sum(array_map(fn($it) => (int) $it['cantidad'], $p['items']));
        $fotos = '';
        $vistas = [];
        foreach ($p['items'] as $it) {
            $f = (string) ($it['foto'] ?? '');
            if ($f === '' || isset($vistas[$f]) || count($vistas) >= 3) continue;
            $vistas[$f] = true;
            $fotos .= '<img src="' . h($f) . '" alt="" width="64" height="80" loading="eager" decoding="async">';
        }
        $metodo = pedido_es_transferencia($p) ? 'Transferencia' : 'Tarjeta' . ((int) ($p['meses'] ?? 0) > 1 ? ' · ' . (int) $p['meses'] . ' meses' : '');
        $clase = ($p['estado'] ?? '') === 'reembolsado' ? 'is-aviso' : 'is-pagado';
        $html .= '<li class="mi-compra">'
            . '<div class="mi-compra-fotos">' . ($fotos !== '' ? $fotos : '<i></i>') . '</div>'
            . '<div class="mi-compra-info">'
            . '<div class="mi-pedido-top"><strong>' . h($p['id']) . '</strong><span class="mi-pedido-estado ' . $clase . '">' . h(compra_estado($p)) . '</span></div>'
            . '<p class="mi-pedido-meta">' . ($fecha ? h(correo_fecha(date('c', $fecha))) . ' · ' : '') . $piezas . ($piezas === 1 ? ' pieza' : ' piezas') . ' · ' . h($metodo) . '</p>'
            . '<p class="mi-pedido-items">' . h(implode(', ', array_map(fn($it) => $it['nombre'] . ($it['talla'] !== '' ? ' (' . $it['talla'] . ')' : ''), $p['items']))) . '</p>'
            . '<div class="mi-pedido-pie"><strong class="mi-pedido-total">' . dinero($p['total']) . '</strong>'
            . '<a class="link-btn" href="' . h('pedido.php?' . http_build_query(['id' => $p['id'], 'k' => $p['clave']])) . '">Ver compra</a></div>'
            . '</div></li>';
    }
    return $html . '</ul>';
}
