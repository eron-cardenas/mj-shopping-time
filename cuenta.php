<?php
/* MJ Shopping Time — Mi cuenta: entrar (con correo o con Google), crear cuenta, recuperar la contraseña,
   la información de la cuenta, sus compras y sus datos.
   Tener cuenta es opcional: se puede comprar sin cuenta. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require_once __DIR__ . '/inc/clientes.php';
require_once __DIR__ . '/inc/pedidos.php';
require_once __DIR__ . '/inc/correo.php';
require_once __DIR__ . '/inc/compras.php';
require __DIR__ . '/inc/plantilla.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer'); // el enlace para cambiar la contraseña no se comparte con otras páginas

function cuenta_ir(string $url): void
{
    header('Location: ' . $url, true, 303);
    exit;
}
/** Manda a la otra página de inmediato y sigue trabajando por detrás (por ejemplo, mandando un correo). */
function cuenta_ir_y_seguir(string $url): void
{
    ignore_user_abort(true);
    header('Location: ' . $url, true, 303);
    header('Content-Length: 0');
    header('Connection: close');
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); return; }
    if (function_exists('litespeed_finish_request')) { litespeed_finish_request(); return; }
    while (ob_get_level() > 0) @ob_end_flush();
    flush();
}
function cuenta_post(string $k, int $max = 200): string
{
    $v = $_POST[$k] ?? '';
    return is_string($v) ? mb_substr($v, 0, $max) : '';
}

$yo = cliente_actual();
cliente_form_token(); // antes de escribir la página (pone su cookie si hace falta)
$error = '';
$ok = '';
$vista = in_array(param('ver'), ['crear', 'olvide'], true) ? param('ver') : 'entrar';
$enlace = param('restablecer');
$por_enlace = $enlace !== '' ? cliente_por_enlace($enlace) : null;
$lleno = ['nombre' => '', 'correo' => ''];
// Si viene de "Mis compras", al entrar regresa ahí.
$volver = param('volver') === 'compras' || cuenta_post('volver', 10) === 'compras' ? 'compras' : '';

/* ---------- Envíos ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $accion = cuenta_post('accion', 20);
    if (!cliente_envio_valido()) {
        $error = 'La página estuvo abierta mucho tiempo. Intenta de nuevo.';
    } elseif ($accion === 'entrar' && !$yo) {
        $correo = cliente_limpiar_correo(cuenta_post('correo', 120));
        $lleno['correo'] = $correo;
        // Por conexión y también por cuenta: así no sirve intentar desde muchos lugares a la vez.
        if (!limite_conexion('entrar', 10, 900) || ($correo !== '' && !limite_contar('entrarcuenta', $correo, 30, 3600))) {
            $error = 'Hubo muchos intentos. Espera unos minutos e intenta de nuevo.';
        } else {
            $c = $correo !== '' ? cliente_buscar_correo($correo) : null;
            if (cliente_revisar_clave($c, cuenta_post('clave', CLIENTE_CLAVE_MAX))) {
                if (password_needs_rehash((string) $c['hash'], PASSWORD_DEFAULT)) {
                    $c = cliente_cambiar($c['id'], ['hash' => password_hash(cuenta_post('clave', CLIENTE_CLAVE_MAX), PASSWORD_DEFAULT)]) ?? $c;
                }
                cliente_iniciar($c);
                cuenta_ir($volver === 'compras' ? 'compras.php' : 'cuenta.php');
            }
            // El mismo mensaje siempre: no se dice si ese correo tiene cuenta ni cómo entra.
            $error = 'El correo o la contraseña no coinciden.' . (google_listo() ? ' Si creaste tu cuenta con Google, toca “Continuar con Google”.' : '');
        }
    } elseif ($accion === 'crear' && !$yo) {
        $vista = 'crear';
        $nombre = cliente_limpiar_nombre(cuenta_post('nombre', 120));
        $correo_crudo = trim(cuenta_post('correo', 120));
        $correo = cliente_limpiar_correo($correo_crudo);
        $clave = cuenta_post('clave', CLIENTE_CLAVE_MAX + 1);
        $lleno = ['nombre' => $nombre, 'correo' => $correo !== '' ? $correo : $correo_crudo];
        if (mb_strlen($nombre) < 2) $error = 'Escribe tu nombre.';
        elseif ($correo === '') $error = 'Revisa tu correo: parece que le falta algo.';
        elseif (!cliente_clave_valida($clave)) $error = 'Tu contraseña debe tener al menos ' . CLIENTE_CLAVE_MIN . ' letras o números.';
        elseif (clave_muy_facil($clave, [$nombre, strtok($correo, '@')])) $error = CLIENTE_CLAVE_FACIL;
        elseif (!limite_conexion('registro', 6, 3600)) $error = 'Hubo muchos intentos. Espera un rato e intenta de nuevo.';
        else {
            $c = cliente_crear($nombre, $correo, $clave);
            if ($c === '') $error = 'Ya hay una cuenta con ese correo. Entra con tu contraseña o recupérala.';
            elseif (!is_array($c)) $error = 'No se pudo crear tu cuenta. Intenta de nuevo en un momento.';
            else {
                cliente_iniciar($c);
                cuenta_ir($volver === 'compras' ? 'compras.php?listo=bienvenida' : 'cuenta.php?listo=bienvenida');
            }
        }
    } elseif ($accion === 'olvide' && !$yo) {
        $vista = 'olvide';
        $correo = cliente_limpiar_correo(cuenta_post('correo', 120));
        $lleno['correo'] = $correo;
        if ($correo === '') $error = 'Escribe el correo con el que creaste tu cuenta.';
        elseif (!correo_listo()) $error = 'sin-correo';
        elseif (!limite_conexion('olvide', 5, 3600)) $error = 'Hubo muchos intentos. Espera un rato e intenta de nuevo.';
        else {
            // Se contesta primero y el correo sale después. Mismo mensaje y misma espera haya o no cuenta,
            // para no revelar quién tiene cuenta. Máximo 3 correos por hora a la misma persona.
            cuenta_ir_y_seguir('cuenta.php?listo=enlace');
            $c = cliente_buscar_correo($correo);
            if ($c && limite_contar('olvidecorreo', $correo, 3, 3600)) {
                $url = cliente_enlace_clave($c, 1);
                $nombre1 = explode(' ', (string) $c['nombre'])[0];
                $col = CORREO_COLORES;
                $html = correo_marco('Cambia tu contraseña', 'TU CUENTA', 'Elige una contraseña nueva para tu cuenta en ' . TIENDA_NOMBRE . '.',
                    '<tr><td style="padding:28px 28px 26px;font:15px/1.6 Arial,Helvetica,sans-serif;color:' . $col['crema'] . ';">'
                    . '<p style="margin:0 0 12px;font:600 20px Georgia,\'Times New Roman\',serif;">' . correo_claro('Hola ' . h($nombre1) . ':') . '</p>'
                    . '<p style="margin:0 0 20px;color:' . $col['suave'] . ';">' . correo_claro('Pediste cambiar la contraseña de tu cuenta en ' . h(TIENDA_NOMBRE) . '. Toca el botón para elegir una nueva. El enlace sirve una sola vez y vence en 1 hora.') . '</p>'
                    . correo_boton($url, 'Elegir contraseña nueva', true)
                    . '<p style="margin:16px 0 0;font-size:13px;color:' . $col['suave'] . ';">' . correo_claro('Si no fuiste tú, ignora este correo: tu contraseña no cambia.') . '</p>'
                    . '</td></tr>');
                $texto = "Hola $nombre1:\n\nPediste cambiar la contraseña de tu cuenta en " . TIENDA_NOMBRE . ". Abre este enlace para elegir una nueva (sirve una vez y vence en 1 hora):\n$url\n\nSi no fuiste tú, ignora este correo.";
                correo_enviar(correo_config(), $c['correo'], 'Cambia tu contraseña — ' . TIENDA_NOMBRE, $html, $texto, correo_logo());
            }
            exit;
        }
    } elseif ($accion === 'restablecer' && !$yo) {
        $por_enlace = cliente_por_enlace(cuenta_post('enlace', 120));
        $enlace = cuenta_post('enlace', 120);
        $clave = cuenta_post('clave', CLIENTE_CLAVE_MAX + 1);
        if (!$por_enlace) $error = 'Este enlace ya no sirve. Pide uno nuevo.';
        elseif (!cliente_clave_valida($clave)) $error = 'Tu contraseña debe tener al menos ' . CLIENTE_CLAVE_MIN . ' letras o números.';
        elseif (clave_muy_facil($clave, [$por_enlace['nombre'], strtok((string) $por_enlace['correo'], '@')])) $error = CLIENTE_CLAVE_FACIL;
        else {
            $c = cliente_poner_clave($por_enlace, $clave);
            if ($c) {
                cliente_iniciar($c);
                cuenta_ir('cuenta.php?listo=clave');
            }
            $error = 'No se pudo guardar. Intenta de nuevo.';
        }
    } elseif ($accion === 'datos' && $yo) {
        $nombre = cliente_limpiar_nombre(cuenta_post('nombre', 120));
        $wa_crudo = trim(cuenta_post('whatsapp', 30));
        $wa = cliente_limpiar_whatsapp($wa_crudo);
        if (mb_strlen($nombre) < 2) $error = 'Escribe tu nombre.';
        elseif ($wa_crudo !== '' && $wa === '') $error = 'Tu WhatsApp debe tener 10 dígitos (o déjalo vacío).';
        elseif (cliente_cambiar($yo['id'], ['nombre' => $nombre, 'whatsapp' => $wa])) cuenta_ir('cuenta.php?listo=datos#datos');
        else $error = 'No se pudo guardar. Intenta de nuevo.';
    } elseif ($accion === 'clave' && $yo) {
        $nueva = cuenta_post('nueva', CLIENTE_CLAVE_MAX + 1);
        $sin_clave = (string) ($yo['hash'] ?? '') === ''; // entra con Google: puede ponerse una contraseña
        if (!limite_conexion('confirmar', 10, 900)) $error = 'Hubo muchos intentos. Espera unos minutos e intenta de nuevo.';
        elseif (!$sin_clave && !cliente_revisar_clave($yo, cuenta_post('actual', CLIENTE_CLAVE_MAX))) $error = 'Tu contraseña actual no coincide.';
        elseif (!cliente_clave_valida($nueva)) $error = 'Tu contraseña nueva debe tener al menos ' . CLIENTE_CLAVE_MIN . ' letras o números.';
        elseif (clave_muy_facil($nueva, [$yo['nombre'], strtok((string) $yo['correo'], '@')])) $error = CLIENTE_CLAVE_FACIL;
        elseif ($c = cliente_poner_clave($yo, $nueva)) {
            cliente_iniciar($c); // esta sesión sigue abierta; las de otros aparatos se cierran
            cuenta_ir('cuenta.php?listo=clave');
        } else $error = 'No se pudo guardar. Intenta de nuevo.';
    } elseif ($accion === 'salir') {
        cliente_salir();
        cuenta_ir('cuenta.php?listo=salir');
    } elseif ($accion === 'borrar' && $yo) {
        $sin_clave = (string) ($yo['hash'] ?? '') === '';
        $puede = limite_conexion('confirmar', 10, 900);
        $confirmo = $puede && ($sin_clave
            ? hash_equals((string) $yo['correo'], mb_strtolower(trim(cuenta_post('confirmar', 120))))
            : cliente_revisar_clave($yo, cuenta_post('clave', CLIENTE_CLAVE_MAX)));
        if (!$puede) $error = 'Hubo muchos intentos. Espera unos minutos e intenta de nuevo.';
        elseif (!$confirmo) $error = $sin_clave ? 'El correo no coincide. Tu cuenta no se borró.' : 'Tu contraseña no coincide. Tu cuenta no se borró.';
        elseif (cliente_borrar($yo['id'])) {
            cliente_salir();
            cuenta_ir('cuenta.php?listo=borrada');
        } else $error = 'No se pudo borrar. Intenta de nuevo.';
    }
}

$mensajes = [
    'bienvenida' => '¡Listo! Ya tienes tu cuenta. Tus compras van a quedar guardadas en “Mis compras”.',
    'google-conectada' => 'Listo: tu cuenta ya está conectada con Google y desde ahora entras con Google. Por seguridad, la contraseña que tenías ya no sirve; si quieres, ponle una nueva abajo.',
    'datos' => 'Guardamos tus datos.',
    'clave' => 'Tu contraseña nueva quedó guardada.',
    'salir' => 'Cerraste tu sesión.',
    'borrada' => 'Tu cuenta se borró, con todos tus datos.',
    'enlace' => 'Si hay una cuenta con ese correo, te mandamos un enlace para elegir una contraseña nueva. Revisa tu bandeja (y la de correo no deseado).',
];
if ($error === '' && isset($mensajes[param('listo')])) $ok = $mensajes[param('listo')];
$errores_google = [
    'apagado' => 'Entrar con Google no está disponible por ahora. Entra con tu correo.',
    'cancelado' => 'No se completó la entrada con Google. Intenta de nuevo cuando quieras.',
    'error' => 'No pudimos entrar con Google. Intenta de nuevo o entra con tu correo.',
    'muchos' => 'Hubo muchos intentos. Espera unos minutos e intenta de nuevo.',
];
if ($error === '' && isset($errores_google[param('google')])) $error = $errores_google[param('google')];

$titulo = $yo ? 'Mi cuenta' : ($por_enlace ? 'Elige una contraseña nueva' : ($vista === 'olvide' ? 'Recupera tu contraseña' : 'Entra o crea tu cuenta'));
cabecera(['titulo' => $titulo . ' — ' . TIENDA_NOMBRE, 'activo' => 'cuenta']);

/** Campo de contraseña con botón para verla. */
function campo_clave(string $etiqueta, string $nombre, string $autocompletar, string $ayuda = '', string $id = ''): string
{
    $id = $id !== '' ? $id : 'f-' . $nombre;
    return '<label class="field" for="' . $id . '">' . h($etiqueta)
        . '<span class="clave-caja"><input id="' . $id . '" type="password" name="' . h($nombre) . '" required minlength="' . ($autocompletar === 'new-password' ? CLIENTE_CLAVE_MIN : 1) . '" maxlength="' . CLIENTE_CLAVE_MAX . '" autocomplete="' . h($autocompletar) . '">'
        . '<button class="clave-ver" type="button" data-ver-clave aria-pressed="false" aria-controls="' . $id . '" hidden>Mostrar</button></span>'
        . ($ayuda !== '' ? '<span class="field-ayuda">' . h($ayuda) . '</span>' : '') . '</label>';
}
$aviso_error = function () use ($error): string {
    if ($error === '' || $error === 'sin-correo') return '';
    return '<p class="form-error" role="alert">' . h($error) . '</p>';
};
?>
  <main id="contenido" class="container cuenta-pagina">
<?php if ($yo):
    $compras = cliente_compras($yo['id']);
    $nombre1 = explode(' ', (string) $yo['nombre'])[0];
    $sin_clave = (string) ($yo['hash'] ?? '') === '';
    $wa = (string) ($yo['whatsapp'] ?? '');
    $wa_bonito = preg_match('/^(\d{3})(\d{3})(\d{4})$/', $wa, $mw) ? "$mw[1] $mw[2] $mw[3]" : $wa;
    $t = strtotime((string) ($yo['creada'] ?? '')) ?: time();
    $desde = (int) date('j', $t) . ' de ' . CORREO_MESES[(int) date('n', $t) - 1] . ' de ' . date('Y', $t);
?>
    <div class="cuenta-cabeza">
      <div>
        <p class="eyebrow">Mi cuenta</p>
        <h1>Hola, <?= h($nombre1) ?></h1>
        <p class="cuenta-correo"><?= h($yo['correo']) ?></p>
      </div>
      <form method="post" action="cuenta.php">
        <?= cliente_campo_token() ?>
        <button class="btn btn-ghost btn-sm" type="submit" name="accion" value="salir">Cerrar sesión</button>
      </form>
    </div>
    <?php if ($ok !== ''): ?><p class="form-ok" role="status"><?= h($ok) ?></p><?php endif; ?>
    <?= $aviso_error() ?>

    <div class="cuenta-columnas cuenta-resumen">
      <section class="cuenta-seccion" aria-labelledby="t-info">
        <h2 id="t-info">Información de mi cuenta</h2>
        <dl class="cuenta-datos">
          <div><dt>Nombre</dt><dd><?= h($yo['nombre']) ?></dd></div>
          <div><dt>Correo</dt><dd><?= h($yo['correo']) ?></dd></div>
          <div><dt>WhatsApp</dt><dd><?= $wa !== '' ? h($wa_bonito) : '<span class="cuenta-vacio">Sin WhatsApp</span> · <a class="link-btn" href="#datos">Agregar</a>' ?></dd></div>
          <div><dt>Cómo entras</dt><dd><?= h(cliente_como_entra($yo)) ?></dd></div>
          <div><dt>Cliente desde</dt><dd><?= h($desde) ?></dd></div>
          <div><dt>Compras</dt><dd><?= count($compras) ?> · <a class="link-btn" href="compras.php">Ver mis compras</a></dd></div>
        </dl>
      </section>

      <section class="cuenta-seccion" aria-labelledby="t-compras">
        <div class="cuenta-seccion-cabeza">
          <h2 id="t-compras">Mis compras</h2>
          <?php if (count($compras) > 2): ?><a class="link-btn" href="compras.php">Ver todas (<?= count($compras) ?>)</a><?php endif; ?>
        </div>
        <?php if (!$compras): ?>
          <p class="cuenta-nota">Todavía no tienes compras guardadas. Las que pagues con tarjeta aparecen al momento; las de transferencia, cuando confirmamos tu pago.</p>
          <a class="btn btn-primary" href="catalogo.php">Ver la tienda</a>
        <?php else: ?>
          <?= compras_lista($compras, 2) ?>
        <?php endif; ?>
      </section>
    </div>

    <div class="cuenta-columnas">
      <section class="cuenta-seccion" id="datos" aria-labelledby="t-datos">
        <h2 id="t-datos">Mis datos</h2>
        <form class="cuenta-form" method="post" action="cuenta.php#datos">
          <?= cliente_campo_token() ?>
          <label class="field">Tu nombre
            <input type="text" name="nombre" required maxlength="60" autocomplete="name" value="<?= h($yo['nombre']) ?>">
          </label>
          <label class="field">Tu WhatsApp (opcional)
            <input type="tel" name="whatsapp" maxlength="16" inputmode="tel" autocomplete="tel-national" placeholder="10 dígitos" value="<?= h($yo['whatsapp']) ?>">
            <span class="field-ayuda">Para avisarte de tus pedidos. Si lo dejas vacío, nos escribes tú.</span>
          </label>
          <button class="btn btn-primary" type="submit" name="accion" value="datos">Guardar mis datos</button>
        </form>
      </section>

      <section class="cuenta-seccion" aria-labelledby="t-clave">
        <h2 id="t-clave">Contraseña</h2>
        <form class="cuenta-form" method="post" action="cuenta.php">
          <?= cliente_campo_token() ?>
          <input type="email" name="correo" value="<?= h($yo['correo']) ?>" autocomplete="username" hidden>
          <?php if ($sin_clave): ?>
            <p class="cuenta-nota">Entras con tu cuenta de Google. Si quieres, ponle también una contraseña para entrar con tu correo.</p>
          <?php else: ?>
            <?= campo_clave('Contraseña actual', 'actual', 'current-password') ?>
          <?php endif; ?>
          <?= campo_clave('Contraseña nueva', 'nueva', 'new-password', 'Al menos ' . CLIENTE_CLAVE_MIN . ' letras o números.') ?>
          <button class="btn btn-ghost" type="submit" name="accion" value="clave"><?= $sin_clave ? 'Poner contraseña' : 'Cambiar contraseña' ?></button>
        </form>
      </section>
    </div>

    <details class="cuenta-borrar">
      <summary>Borrar mi cuenta</summary>
      <form class="cuenta-form" method="post" action="cuenta.php" data-confirmar="¿Borrar tu cuenta? Se borran tu nombre, tu correo y tu WhatsApp. No se puede deshacer.">
        <?= cliente_campo_token() ?>
        <p class="cuenta-nota">Se borran tu nombre, tu correo y tu WhatsApp de la tienda. Los pedidos ya pagados se quedan en el registro de ventas de la tienda.</p>
        <?php if ($sin_clave): ?>
          <label class="field">Escribe tu correo para confirmar
            <input type="email" name="confirmar" required maxlength="120" autocomplete="off" inputmode="email" placeholder="<?= h($yo['correo']) ?>">
          </label>
        <?php else: ?>
          <?= campo_clave('Escribe tu contraseña para confirmar', 'clave', 'current-password') ?>
        <?php endif; ?>
        <button class="btn btn-ghost btn-peligro" type="submit" name="accion" value="borrar">Borrar mi cuenta</button>
      </form>
    </details>

<?php elseif ($por_enlace || ($enlace !== '' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST')): ?>
    <div class="cuenta-sola">
      <p class="eyebrow">Mi cuenta</p>
      <h1>Elige una contraseña nueva</h1>
      <?= $aviso_error() ?>
      <?php if ($por_enlace): ?>
      <form class="cuenta-form" method="post" action="cuenta.php?restablecer=<?= h(rawurlencode($enlace)) ?>">
        <?= cliente_campo_token() ?>
        <input type="hidden" name="enlace" value="<?= h($enlace) ?>">
        <input type="email" name="correo" value="<?= h($por_enlace['correo']) ?>" autocomplete="username" hidden>
        <p class="cuenta-nota">Cuenta: <strong><?= h($por_enlace['correo']) ?></strong></p>
        <?= campo_clave('Contraseña nueva', 'clave', 'new-password', 'Al menos ' . CLIENTE_CLAVE_MIN . ' letras o números.') ?>
        <button class="btn btn-primary btn-block" type="submit" name="accion" value="restablecer">Guardar y entrar</button>
      </form>
      <?php else: ?>
      <a class="btn btn-primary" href="cuenta.php?ver=olvide">Pedir otro enlace</a>
      <?php endif; ?>
    </div>

<?php elseif ($enlace !== ''): ?>
    <div class="cuenta-sola">
      <p class="eyebrow">Mi cuenta</p>
      <h1>Este enlace ya no sirve</h1>
      <p class="cuenta-nota">Los enlaces para cambiar la contraseña sirven una sola vez y vencen pronto. Pide uno nuevo.</p>
      <div class="hero-ctas"><a class="btn btn-primary" href="cuenta.php?ver=olvide">Pedir otro enlace</a><a class="btn btn-ghost" href="cuenta.php">Entrar</a></div>
    </div>

<?php elseif ($vista === 'olvide'): ?>
    <div class="cuenta-sola">
      <p class="eyebrow">Mi cuenta</p>
      <h1>Recupera tu contraseña</h1>
      <?php if ($ok !== ''): ?><p class="form-ok" role="status"><?= h($ok) ?></p><?php endif; ?>
      <?= $aviso_error() ?>
      <?php if (!correo_listo() || $error === 'sin-correo'): ?>
        <p class="cuenta-nota">Escríbenos por WhatsApp con el correo de tu cuenta y te mandamos un enlace para elegir una contraseña nueva.</p>
        <div class="hero-ctas"><a class="btn btn-primary" href="https://wa.me/" data-wa="Hola, olvidé la contraseña de mi cuenta en la tienda. Mi correo es: "><?= icono('wa', 'ico ico-fill') ?> Escribir por WhatsApp</a><a class="btn btn-ghost" href="cuenta.php">Volver</a></div>
      <?php else: ?>
      <form class="cuenta-form" method="post" action="cuenta.php?ver=olvide">
        <?= cliente_campo_token() ?>
        <p class="cuenta-nota">Escribe el correo de tu cuenta y te mandamos un enlace para elegir una contraseña nueva.</p>
        <label class="field">Tu correo
          <input type="email" name="correo" required maxlength="120" autocomplete="email" inputmode="email" value="<?= h($lleno['correo']) ?>">
        </label>
        <button class="btn btn-primary btn-block" type="submit" name="accion" value="olvide">Mandar enlace</button>
        <a class="link-btn" href="cuenta.php">Volver a entrar</a>
      </form>
      <?php endif; ?>
    </div>

<?php else:
    /* Entrar o crear cuenta: una sola tarjeta en dos mitades. A la izquierda, el letrero vino con lo que
       ganas con tu cuenta; a la derecha, Google arriba y abajo dos pestañas (Entrar / Crear cuenta).
       Las pestañas funcionan sin JavaScript (dos botones de opción y CSS). */
    $con_google = google_listo();
    $abre_crear = $vista === 'crear';
?>
    <div class="acceso">
      <div class="acceso-marca">
        <?= logo(64, 'acceso-logo') ?>
        <p class="eyebrow acceso-eyebrow">Mi cuenta</p>
        <h1>Entra o crea tu <em>cuenta</em></h1>
        <ul class="acceso-ventajas">
          <li><span class="acceso-ico"><?= icono('compras') ?></span><span><strong>Tus compras guardadas</strong> en “Mis compras”, con su número y sus fotos.</span></li>
          <li><span class="acceso-ico"><?= icono('user') ?></span><span><strong>Tus datos listos</strong> para tu próximo pedido, sin escribirlos cada vez.</span></li>
          <?php if ($con_google): ?><li><span class="acceso-ico"><?= icono('check') ?></span><span><strong>Entra con Google</strong> en un toque, sin crear contraseña.</span></li><?php endif; ?>
        </ul>
        <p class="acceso-opcional">Es opcional: también puedes comprar sin cuenta.</p>
      </div>

      <div class="acceso-caja" id="acceso">
        <?php if ($ok !== ''): ?><p class="form-ok" role="status"><?= h($ok) ?></p><?php endif; ?>
        <?= $aviso_error() ?>
        <?php if ($con_google): ?>
        <div class="acceso-google">
          <?= boton_google($volver !== '' ? $volver : 'cuenta') ?>
          <p class="field-ayuda">Sin contraseña. Solo usamos tu nombre y tu correo.</p>
        </div>
        <p class="acceso-o"><span>o con tu correo</span></p>
        <?php endif; ?>

        <div class="acceso-modos">
          <input class="sr-only" type="radio" name="acceso-modo" id="modo-entrar"<?= $abre_crear ? '' : ' checked' ?>>
          <input class="sr-only" type="radio" name="acceso-modo" id="modo-crear"<?= $abre_crear ? ' checked' : '' ?>>
          <div class="acceso-tabs">
            <label for="modo-entrar">Ya tengo cuenta</label>
            <label for="modo-crear">Crear cuenta</label>
          </div>

          <section class="acceso-panel acceso-entrar" aria-labelledby="t-entrar">
            <h2 class="sr-only" id="t-entrar">Entrar con tu correo</h2>
            <form class="cuenta-form" method="post" action="cuenta.php#acceso">
              <?= cliente_campo_token() ?>
              <?php if ($volver !== ''): ?><input type="hidden" name="volver" value="compras"><?php endif; ?>
              <label class="field">Tu correo
                <input type="email" name="correo" required maxlength="120" autocomplete="username" inputmode="email" value="<?= $vista === 'entrar' ? h($lleno['correo']) : '' ?>">
              </label>
              <?= campo_clave('Tu contraseña', 'clave', 'current-password') ?>
              <a class="link-btn acceso-olvide" href="cuenta.php?ver=olvide">¿Olvidaste tu contraseña?</a>
              <button class="btn btn-primary btn-block" type="submit" name="accion" value="entrar">Entrar</button>
            </form>
            <p class="acceso-cambio">¿Todavía no tienes cuenta? <label for="modo-crear">Crea una aquí</label></p>
          </section>

          <section class="acceso-panel acceso-crear" id="crear" aria-labelledby="t-crear">
            <h2 class="sr-only" id="t-crear">Crear cuenta</h2>
            <form class="cuenta-form" method="post" action="cuenta.php#acceso">
              <?= cliente_campo_token() ?>
              <?php if ($volver !== ''): ?><input type="hidden" name="volver" value="compras"><?php endif; ?>
              <label class="field">Tu nombre
                <input type="text" name="nombre" required maxlength="60" autocomplete="name" value="<?= h($lleno['nombre']) ?>">
              </label>
              <label class="field">Tu correo
                <input type="email" name="correo" required maxlength="120" autocomplete="email" inputmode="email" value="<?= $vista === 'crear' ? h($lleno['correo']) : '' ?>">
              </label>
              <?= campo_clave('Elige una contraseña', 'clave', 'new-password', 'Al menos ' . CLIENTE_CLAVE_MIN . ' letras o números.', 'f-clave-nueva') ?>
              <button class="btn btn-primary btn-block" type="submit" name="accion" value="crear">Crear mi cuenta</button>
              <p class="field-ayuda">Al crear tu cuenta aceptas nuestro <a href="privacidad.php">Aviso de privacidad</a>.</p>
            </form>
            <p class="acceso-cambio">¿Ya tienes cuenta? <label for="modo-entrar">Entra aquí</label></p>
          </section>
        </div>
      </div>
    </div>
<?php endif; ?>
  </main>
<?php
pie();
