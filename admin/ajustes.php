<?php
declare(strict_types=1);
require __DIR__ . '/_base.php';
require dirname(__DIR__) . '/inc/gemini.php';
require_once dirname(__DIR__) . '/inc/mercadopago.php';
require_once dirname(__DIR__) . '/inc/clientes.php';
requiere_sesion();

$errores = ['wa' => '', 'clave' => '', 'ia' => '', 'cuentas' => '', 'mp' => '', 'correo' => '', 'google' => ''];
$yo = cuenta_actual();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $que = post_str('que', 20);
    if (!verificar_envio()) {
        $caja = ['clave' => 'clave', 'ia' => 'ia', 'ia-probar' => 'ia', 'ia-quitar' => 'ia', 'cuenta-nueva' => 'cuentas', 'cuenta-borrar' => 'cuentas', 'mp' => 'mp', 'mp-probar' => 'mp', 'mp-quitar' => 'mp', 'correo' => 'correo', 'correo-probar' => 'correo', 'correo-quitar' => 'correo'][$que] ?? 'wa';
        $errores[$caja] = 'La página se quedó abierta mucho tiempo. Vuelve a intentarlo.';
    } elseif ($que === 'wa') {
        $num = preg_replace('/\D/', '', post_str('whatsapp', 30)) ?? '';
        if (strlen($num) === 10) $num = '52' . $num; // número de México sin lada de país
        if (strlen($num) < 11 || strlen($num) > 15) {
            $errores['wa'] = 'Revisa el número: escribe los 10 dígitos de tu celular.';
        } elseif (($mal = confirmar_clave()) !== '') {
            $errores['wa'] = $mal . ' El número no se cambió.';
        } elseif (guardar_ajustes(['whatsapp' => $num])) {
            aviso('Número de WhatsApp guardado. Los pedidos nuevos llegarán ahí.');
            ir('ajustes.php');
        } else {
            $errores['wa'] = 'No se pudo guardar. Intenta de nuevo.';
        }
    } elseif ($que === 'clave') {
        // Mi cuenta: nombre, usuario y (si se escribe) contraseña nueva. Siempre pide la actual.
        $nombre = preg_replace('/\s+/u', ' ', post_str('nombre', 40)) ?? '';
        $usuario = mb_strtolower(post_str('usuario', 30));
        $c1 = (string) ($_POST['nueva'] ?? '');
        $c2 = (string) ($_POST['nueva2'] ?? '');
        $otra = buscar_cuenta($usuario);
        if (($mal = confirmar_clave()) !== '') {
            $errores['clave'] = $mal;
        } elseif ($nombre === '') {
            $errores['clave'] = 'Escribe tu nombre.';
        } elseif (!usuario_valido($usuario)) {
            $errores['clave'] = 'El usuario debe tener de 3 a 30 letras o números, sin espacios ni acentos (puede llevar punto o guion).';
        } elseif ($otra && $otra['usuario'] !== $yo['usuario']) {
            $errores['clave'] = 'Ese usuario ya lo tiene otra cuenta.';
        } elseif ($c1 !== '' && mb_strlen($c1) < PANEL_CLAVE_MIN) {
            $errores['clave'] = 'La nueva contraseña debe tener al menos ' . PANEL_CLAVE_MIN . ' caracteres.';
        } elseif ($c1 !== '' && clave_muy_facil($c1, [$nombre, $usuario])) {
            $errores['clave'] = PANEL_CLAVE_FACIL;
        } elseif ($c1 !== $c2) {
            $errores['clave'] = 'Las dos contraseñas nuevas no son iguales.';
        } else {
            $todas = cuentas();
            foreach ($todas as &$c) {
                if ($c['usuario'] !== $yo['usuario']) continue;
                $c['nombre'] = $nombre;
                $c['usuario'] = $usuario;
                if ($c1 !== '') $c['hash'] = password_hash($c1, PASSWORD_DEFAULT);
            }
            unset($c);
            if (guardar_cuentas($todas)) {
                iniciar_sesion($usuario);
                aviso($c1 !== '' ? 'Tu cuenta y tu contraseña quedaron guardadas.' : 'Tu cuenta quedó guardada.');
                ir('ajustes.php');
            }
            $errores['clave'] = 'No se pudo guardar. Intenta de nuevo.';
        }
    } elseif ($que === 'cuenta-nueva') {
        $nombre = preg_replace('/\s+/u', ' ', post_str('nombre', 40)) ?? '';
        $usuario = mb_strtolower(post_str('usuario', 30));
        $c1 = (string) ($_POST['clave'] ?? '');
        $c2 = (string) ($_POST['clave2'] ?? '');
        if ($nombre === '') {
            $errores['cuentas'] = 'Escribe el nombre de la persona.';
        } elseif (!usuario_valido($usuario)) {
            $errores['cuentas'] = 'El usuario debe tener de 3 a 30 letras o números, sin espacios ni acentos (puede llevar punto o guion).';
        } elseif (buscar_cuenta($usuario)) {
            $errores['cuentas'] = 'Ese usuario ya existe. Elige otro.';
        } elseif (count(cuentas()) >= 10) {
            $errores['cuentas'] = 'Ya hay 10 cuentas. Borra alguna antes de agregar otra.';
        } elseif (mb_strlen($c1) < PANEL_CLAVE_MIN) {
            $errores['cuentas'] = 'La contraseña debe tener al menos ' . PANEL_CLAVE_MIN . ' caracteres.';
        } elseif (clave_muy_facil($c1, [$nombre, $usuario])) {
            $errores['cuentas'] = PANEL_CLAVE_FACIL;
        } elseif ($c1 !== $c2) {
            $errores['cuentas'] = 'Las dos contraseñas no son iguales.';
        } elseif (($mal = confirmar_clave()) !== '') {
            $errores['cuentas'] = $mal . ' No se creó la cuenta.';
        } else {
            $todas = cuentas();
            $todas[] = ['usuario' => $usuario, 'nombre' => $nombre, 'hash' => password_hash($c1, PASSWORD_DEFAULT), 'rol' => 'admin', 'creada' => date('Y-m-d')];
            if (guardar_cuentas($todas)) {
                aviso("Cuenta creada. {$nombre} ya puede entrar al panel con el usuario “{$usuario}” y la contraseña que escribiste.");
                ir('ajustes.php#cuentas');
            }
            $errores['cuentas'] = 'No se pudo guardar. Intenta de nuevo.';
        }
    } elseif ($que === 'cuenta-borrar') {
        $usuario = mb_strtolower(post_str('usuario', 30));
        $c = buscar_cuenta($usuario);
        if (!$c) {
            $errores['cuentas'] = 'Esa cuenta ya no existe.';
        } elseif ($yo && $c['usuario'] === $yo['usuario']) {
            $errores['cuentas'] = 'No puedes borrar tu propia cuenta.';
        } elseif (count(cuentas()) < 2) {
            $errores['cuentas'] = 'Debe quedar al menos una cuenta.';
        } elseif (guardar_cuentas(array_filter(cuentas(), fn($x) => $x['usuario'] !== $c['usuario']))) {
            aviso('Se borró la cuenta de ' . $c['nombre'] . '. Ya no puede entrar al panel.');
            ir('ajustes.php#cuentas');
        } else {
            $errores['cuentas'] = 'No se pudo borrar. Intenta de nuevo.';
        }
    } elseif ($que === 'ia') {
        // La clave nunca se vuelve a mostrar: si el campo viene vacío, se queda la que ya estaba.
        $nueva = preg_replace('/\s+/', '', (string) ($_POST['gemini_key'] ?? '')) ?? '';
        $encender = !empty($_POST['chat_activo']);
        $cambios = ['chat_activo' => $encender];
        $prueba = null;
        if ($nueva !== '') {
            /* Google cambió el formato de sus claves en 2026 y no publica cómo son: aquí solo se revisa que sea
               texto común sin espacios, y la prueba con Google de abajo es la que decide si sirve. */
            if (!preg_match('/^[\x21-\x7E]{20,400}$/', $nueva)) {
                $errores['ia'] = 'Esa clave no parece completa. Cópiala otra vez desde Google AI Studio.';
            } else {
                $prueba = gemini_probar($nueva);
                if ($prueba['tipo'] === 'clave') $errores['ia'] = $prueba['mensaje'];
                else $cambios['gemini_key'] = $nueva;
            }
        }
        if (!$errores['ia']) {
            if (guardar_ajustes($cambios)) {
                $con_clave = isset($cambios['gemini_key']) || (string) ajustes()['gemini_key'] !== '';
                $msg = !$encender ? 'Guardado. SiriTime está apagada y ya no aparece en la tienda.'
                    : ($con_clave ? 'Listo: SiriTime está encendida y contesta con inteligencia artificial.'
                        : 'Listo: SiriTime está encendida en modo básico. Cuando pegues tu clave, contestará con inteligencia artificial.');
                if ($prueba) $msg = $prueba['mensaje'] . ' ' . $msg;
                $_SESSION['aviso_ia'] = [$msg, $prueba && $prueba['tipo'] !== 'ok' ? 'error' : 'ok'];
                ir('ajustes.php#asistente');
            }
            $errores['ia'] = 'No se pudo guardar. Intenta de nuevo.';
        }
    } elseif ($que === 'ia-probar') {
        $guardada = (string) ajustes()['gemini_key'];
        if ($guardada === '') {
            $errores['ia'] = 'Todavía no hay una clave guardada.';
        } else {
            $prueba = gemini_probar($guardada);
            $_SESSION['aviso_ia'] = [$prueba['mensaje'], $prueba['tipo'] === 'ok' ? 'ok' : 'error'];
            ir('ajustes.php#asistente');
        }
    } elseif ($que === 'ia-quitar') {
        if (guardar_ajustes(['gemini_key' => ''])) {
            $_SESSION['aviso_ia'] = [chat_activo() ? 'Clave quitada. SiriTime sigue en la tienda en modo básico.' : 'Clave quitada.', 'ok'];
            ir('ajustes.php#asistente');
        }
        $errores['ia'] = 'No se pudo guardar. Intenta de nuevo.';
    } elseif ($que === 'mp') {
        // Igual que la clave de Google: nunca se vuelve a mostrar; vacío = se queda la que ya estaba.
        $nueva = preg_replace('/\s+/', '', (string) ($_POST['mp_token'] ?? '')) ?? '';
        $nueva = substr($nueva, 0, 300);
        $meses = (int) post_str('mp_meses', 3);
        $minimo = (int) preg_replace('/[^0-9]/', '', post_str('mp_minimo', 9));
        $cambios = [
            'mp_activo' => !empty($_POST['mp_activo']),
            'mp_meses' => in_array($meses, MP_MESES, true) ? $meses : 3,
            'mp_minimo' => $minimo >= 1 && $minimo <= 100000 ? $minimo : MP_MINIMO,
        ];
        $prueba = null;
        if ($nueva !== '') {
            if (!preg_match('/^(APP_USR|TEST)-[A-Za-z0-9_\-]{20,280}$/', $nueva)) {
                $errores['mp'] = 'Esa clave no parece un “Access Token”. Debe empezar con APP_USR-. Cópiala otra vez de “Credenciales de producción”.';
            } elseif (($mal = confirmar_clave()) !== '') {
                $errores['mp'] = $mal . ' La clave de Mercado Pago no se cambió.';
            } else {
                $prueba = mp_probar($nueva);
                if ($prueba['tipo'] === 'clave') $errores['mp'] = $prueba['mensaje'];
                else $cambios['mp_token'] = $nueva;
            }
        }
        $con_clave = isset($cambios['mp_token']) || (string) ajustes()['mp_token'] !== '';
        if (!$errores['mp'] && $cambios['mp_activo'] && !$con_clave) {
            $errores['mp'] = 'Primero pega tu clave de Mercado Pago para poder encender el pago con tarjeta.';
        }
        if (!$errores['mp']) {
            if (guardar_ajustes($cambios)) {
                $msg = $cambios['mp_activo'] ? 'Listo: el botón “Pagar a meses sin intereses” ya aparece en el carrito.' : 'Guardado. El pago con tarjeta está apagado; el carrito solo muestra “De contado o transferencia por WhatsApp”.';
                if ($prueba) $msg = $prueba['mensaje'] . ' ' . $msg;
                $_SESSION['aviso_mp'] = [$msg, $prueba && $prueba['tipo'] !== 'ok' ? 'error' : 'ok'];
                ir('ajustes.php#pagos');
            }
            $errores['mp'] = 'No se pudo guardar. Intenta de nuevo.';
        }
    } elseif ($que === 'mp-probar') {
        $guardada = (string) ajustes()['mp_token'];
        if ($guardada === '') {
            $errores['mp'] = 'Todavía no hay una clave guardada.';
        } else {
            $prueba = mp_probar($guardada);
            $_SESSION['aviso_mp'] = [$prueba['mensaje'], $prueba['tipo'] === 'ok' ? 'ok' : 'error'];
            ir('ajustes.php#pagos');
        }
    } elseif ($que === 'mp-quitar') {
        if (guardar_ajustes(['mp_token' => '', 'mp_activo' => false])) {
            $_SESSION['aviso_mp'] = ['Clave quitada. El pago con tarjeta se apagó; el carrito solo muestra “De contado o transferencia por WhatsApp”.', 'ok'];
            ir('ajustes.php#pagos');
        }
        $errores['mp'] = 'No se pudo guardar. Intenta de nuevo.';
    } elseif ($que === 'correo') {
        // La contraseña nunca se vuelve a mostrar: si el campo viene vacío, se queda la que ya estaba.
        $servicio = post_str('correo_servicio', 20);
        $usuario = mb_strtolower(post_str('correo_usuario', 120));
        $destino = mb_strtolower(post_str('correo_destino', 120));
        $clave = trim((string) ($_POST['correo_clave'] ?? ''));
        if ($servicio === 'gmail') $clave = str_replace(' ', '', $clave); // Google la muestra en grupos de 4
        $clave = substr($clave, 0, 200);
        $misma = $usuario === (string) ajustes()['correo_usuario'] && $servicio === (string) ajustes()['correo_servicio'];
        if ($clave === '' && $misma) $clave = (string) ajustes()['correo_clave'];
        if (!isset(CORREO_SERVICIOS[$servicio])) {
            $errores['correo'] = 'Elige qué correo vas a usar (Gmail o Hostinger).';
        } elseif (!filter_var($usuario, FILTER_VALIDATE_EMAIL)) {
            $errores['correo'] = 'Revisa el correo de la tienda: parece que está mal escrito.';
        } elseif ($destino !== '' && !filter_var($destino, FILTER_VALIDATE_EMAIL)) {
            $errores['correo'] = 'Revisa el correo donde quieres recibir los avisos: parece que está mal escrito.';
        } elseif ($clave === '') {
            $errores['correo'] = 'Escribe la contraseña del correo de la tienda.';
        } else {
            // Antes de guardar, se manda un correo de prueba: así se sabe que todo funciona.
            [, $html_prueba, $texto_prueba, $fotos_prueba] = correo_pedido_partes(correo_pedido_ejemplo(), true);
            $r = correo_enviar(['servicio' => $servicio, 'usuario' => $usuario, 'clave' => $clave], $destino !== '' ? $destino : $usuario,
                '[Prueba] Así se verán tus avisos de pedidos', $html_prueba, $texto_prueba, $fotos_prueba);
            if ($r === 'clave' || $r === 'datos') {
                $errores['correo'] = correo_mensaje_error($r);
            } elseif (guardar_ajustes(['correo_servicio' => $servicio, 'correo_usuario' => $usuario, 'correo_clave' => $clave, 'correo_destino' => $destino])) {
                $_SESSION['aviso_correo'] = $r === ''
                    ? ['Listo. Te mandamos un correo de prueba a ' . ($destino !== '' ? $destino : $usuario) . '. Revisa tu bandeja de entrada (y la de spam, por si acaso). Desde ahora, cada pedido nuevo te llegará así, con fotos.', 'ok']
                    : ['Se guardó, pero el correo de prueba no salió: ' . correo_mensaje_error($r), 'error'];
                ir('ajustes.php#correo');
            } else {
                $errores['correo'] = 'No se pudo guardar. Intenta de nuevo.';
            }
        }
    } elseif ($que === 'correo-probar') {
        if (!correo_listo()) {
            $errores['correo'] = 'Primero guarda el correo de la tienda y su contraseña.';
        } else {
            $r = correo_avisar_venta(correo_pedido_ejemplo(), true);
            $_SESSION['aviso_correo'] = $r === '' ? ['Correo de prueba enviado a ' . correo_destino() . '. Revisa tu bandeja de entrada (y la de spam).', 'ok'] : [correo_mensaje_error($r), 'error'];
            ir('ajustes.php#correo');
        }
    } elseif ($que === 'correo-quitar') {
        if (guardar_ajustes(['correo_servicio' => '', 'correo_usuario' => '', 'correo_clave' => '', 'correo_destino' => ''])) {
            $_SESSION['aviso_correo'] = ['Listo. Ya no se mandarán avisos de pedidos por correo.', 'ok'];
            ir('ajustes.php#correo');
        }
        $errores['correo'] = 'No se pudo guardar. Intenta de nuevo.';
    } elseif ($que === 'google') {
        // El ID de cliente no es secreto (Google lo enseña en su página); el secreto nunca se vuelve a mostrar.
        $gid = preg_replace('/\s+/', '', (string) ($_POST['google_id'] ?? '')) ?? '';
        $gsec = preg_replace('/\s+/', '', (string) ($_POST['google_secreto'] ?? '')) ?? '';
        $cambios = [];
        if ($gid !== '' && !preg_match('/^\d{5,30}-[a-z0-9]{10,64}\.apps\.googleusercontent\.com$/', $gid)) {
            $errores['google'] = 'Ese ID de cliente no parece completo: debe terminar en .apps.googleusercontent.com. Cópialo otra vez desde Google.';
        } elseif ($gsec !== '' && !preg_match('/^[\x21-\x7E]{10,200}$/', $gsec)) {
            $errores['google'] = 'Ese secreto no parece completo. Cópialo otra vez desde Google.';
        } else {
            if ($gid !== '') $cambios['google_id'] = $gid;
            if ($gsec !== '') $cambios['google_secreto'] = $gsec;
            $final_id = $cambios['google_id'] ?? (string) (ajustes()['google_id'] ?? '');
            $final_sec = $cambios['google_secreto'] ?? (string) (ajustes()['google_secreto'] ?? '');
            if (!$cambios) $errores['google'] = 'Pega el ID de cliente y el secreto que te dio Google.';
            elseif ($final_id === '' || $final_sec === '') $errores['google'] = $final_id === '' ? 'Falta el ID de cliente.' : 'Falta el secreto del cliente.';
            elseif (guardar_ajustes($cambios)) {
                $_SESSION['aviso_google'] = ['Listo: tus clientas ya ven el botón “Continuar con Google”. Pruébalo tú: abre la tienda, toca el ícono de cuenta y entra con Google.', 'ok'];
                ir('ajustes.php#google');
            } else {
                $errores['google'] = 'No se pudo guardar. Intenta de nuevo.';
            }
        }
    } elseif ($que === 'google-quitar') {
        if (guardar_ajustes(['google_id' => '', 'google_secreto' => ''])) {
            $_SESSION['aviso_google'] = ['Listo. El botón de Google ya no aparece en la tienda. Las clientas que entraban con Google pueden entrar con “¿Olvidaste tu contraseña?”.', 'ok'];
            ir('ajustes.php#google');
        }
        $errores['google'] = 'No se pudo guardar. Intenta de nuevo.';
    }
}
$aviso_correo = $_SESSION['aviso_correo'] ?? null;
unset($_SESSION['aviso_correo']);
$aviso_google = $_SESSION['aviso_google'] ?? null;
unset($_SESSION['aviso_google']);
$google_id = (string) (ajustes()['google_id'] ?? '');
$google_sec = (string) (ajustes()['google_secreto'] ?? '');
$token_mp = (string) ajustes()['mp_token'];
$aviso_mp = $_SESSION['aviso_mp'] ?? null;
unset($_SESSION['aviso_mp']);
$mp_encendido = mp_activo();
$clave_ia = (string) ajustes()['gemini_key'];
$aviso_ia = $_SESSION['aviso_ia'] ?? null;
unset($_SESSION['aviso_ia']);
$ia_encendida = chat_activo();

$wa = whatsapp_numero();
$wa_bonito = $wa;
if (preg_match('/^52(\d{3})(\d{3})(\d{4})$/', $wa, $m)) $wa_bonito = "+52 $m[1] $m[2] $m[3]";

panel_cabecera('Ajustes');
?>
    <div class="panel-head">
      <div><h1>Ajustes</h1></div>
    </div>

    <div class="pajustes">
      <form class="panel-form pcaja" method="post" data-enviando>
        <?= campo_token() ?>
        <input type="hidden" name="que" value="wa">
        <h2>WhatsApp de pedidos</h2>
        <p class="pf-ayuda">A este número llegan los pedidos que hacen tus clientas y clientes desde el carrito.</p>
        <?php if ($errores['wa']): ?><p class="panel-aviso panel-aviso-error" role="alert"><?= h($errores['wa']) ?></p><?php endif; ?>
        <label class="pf">
          <span class="pf-label">Número</span>
          <input type="tel" name="whatsapp" value="<?= h($wa_bonito) ?>" required inputmode="tel" autocomplete="tel" placeholder="435 101 1491">
          <span class="pf-ayuda">Los 10 dígitos de tu celular. Si es de otro país, empieza con + y su clave.</span>
        </label>
        <?php if ($wa): ?><p><a class="link-btn" href="https://wa.me/<?= h($wa) ?>" target="_blank" rel="noopener">Probar este número en WhatsApp ↗</a></p><?php endif; ?>
        <?= campo_confirmar('Para que nadie más pueda cambiar a dónde llegan tus pedidos.') ?>
        <button type="submit" class="btn btn-primary">Guardar número</button>
      </form>

      <form class="panel-form pcaja" method="post" data-enviando id="mi-cuenta">
        <?= campo_token() ?>
        <input type="hidden" name="que" value="clave">
        <h2>Mi cuenta</h2>
        <?php if ($errores['clave']): ?><p class="panel-aviso panel-aviso-error" role="alert"><?= h($errores['clave']) ?></p><?php endif; ?>
        <div class="pf-fila">
          <label class="pf">
            <span class="pf-label">Tu nombre</span>
            <input type="text" name="nombre" required maxlength="40" autocomplete="name" value="<?= h($yo['nombre'] ?? '') ?>">
          </label>
          <label class="pf">
            <span class="pf-label">Usuario</span>
            <input type="text" name="usuario" required maxlength="30" autocomplete="username" autocapitalize="none" spellcheck="false" pattern="[a-z0-9][a-z0-9._\-]{2,29}" value="<?= h($yo['usuario'] ?? '') ?>">
          </label>
        </div>
        <label class="pf">
          <span class="pf-label">Contraseña nueva <em>(déjala vacía para no cambiarla)</em></span>
          <input type="password" name="nueva" minlength="<?= PANEL_CLAVE_MIN ?>" autocomplete="new-password">
        </label>
        <label class="pf">
          <span class="pf-label">Escribe la nueva otra vez</span>
          <input type="password" name="nueva2" minlength="<?= PANEL_CLAVE_MIN ?>" autocomplete="new-password">
        </label>
        <label class="pf">
          <span class="pf-label">Tu contraseña actual</span>
          <input type="password" name="actual" required autocomplete="current-password">
          <span class="pf-ayuda">Para guardar cualquier cambio de tu cuenta.</span>
        </label>
        <button type="submit" class="btn btn-primary">Guardar mi cuenta</button>
      </form>

      <section class="panel-form pcaja" id="cuentas" aria-labelledby="cuentas-titulo">
        <h2 id="cuentas-titulo">Cuentas de administradora</h2>
        <p class="pf-ayuda">Solo estas cuentas pueden entrar al panel y ven el enlace “Panel” en la tienda. Tus clientes no necesitan cuenta para comprar.</p>
        <?php if ($errores['cuentas']): ?><p class="panel-aviso panel-aviso-error" role="alert"><?= h($errores['cuentas']) ?></p><?php endif; ?>
        <ul class="pcuentas">
          <?php foreach (cuentas() as $c): $soy = $yo && $c['usuario'] === $yo['usuario']; ?>
            <li>
              <span><strong><?= h($c['nombre']) ?></strong><?= $soy ? ' <span class="tag tag-suave">Tú</span>' : '' ?><br><small>Usuario: <?= h($c['usuario']) ?></small></span>
              <?php if (!$soy): ?>
              <form method="post" action="ajustes.php#cuentas" data-confirmar="¿Borrar la cuenta de <?= h($c['nombre']) ?>? Ya no podrá entrar al panel.">
                <?= campo_token() ?>
                <input type="hidden" name="que" value="cuenta-borrar">
                <input type="hidden" name="usuario" value="<?= h($c['usuario']) ?>">
                <button type="submit" class="link-btn pborrar-btn">Borrar</button>
              </form>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
        <details <?= $errores['cuentas'] && ($que ?? '') === 'cuenta-nueva' ? 'open' : '' ?>>
          <summary class="btn btn-ghost btn-sm">+ Agregar otra cuenta</summary>
          <form class="panel-form" method="post" action="ajustes.php#cuentas" data-enviando>
            <?= campo_token() ?>
            <input type="hidden" name="que" value="cuenta-nueva">
            <div class="pf-fila">
              <label class="pf">
                <span class="pf-label">Nombre</span>
                <input type="text" name="nombre" required maxlength="40" autocomplete="off">
              </label>
              <label class="pf">
                <span class="pf-label">Usuario</span>
                <input type="text" name="usuario" required maxlength="30" autocomplete="off" autocapitalize="none" spellcheck="false" pattern="[a-z0-9][a-z0-9._\-]{2,29}">
              </label>
            </div>
            <label class="pf">
              <span class="pf-label">Contraseña</span>
              <input type="password" name="clave" required minlength="<?= PANEL_CLAVE_MIN ?>" autocomplete="new-password">
              <span class="pf-ayuda">Mínimo <?= PANEL_CLAVE_MIN ?> caracteres. Dásela en persona a quien la vaya a usar; después la puede cambiar en “Mi cuenta”.</span>
            </label>
            <label class="pf">
              <span class="pf-label">Escríbela otra vez</span>
              <input type="password" name="clave2" required minlength="<?= PANEL_CLAVE_MIN ?>" autocomplete="new-password">
            </label>
            <?= campo_confirmar('La tuya, para confirmar que eres tú quien agrega la cuenta.') ?>
            <button type="submit" class="btn btn-primary">Crear cuenta</button>
          </form>
        </details>
      </section>

      <section class="panel-form pcaja pia" id="asistente" aria-labelledby="ia-titulo">
        <h2 id="ia-titulo">Asistente con IA (SiriTime)</h2>
        <p class="pf-ayuda">SiriTime es un chat en la tienda que contesta dudas sobre tus productos, precios, tallas y cómo hacer el pedido. Solo habla de lo que tienes visible en la tienda; lo demás lo manda a tu WhatsApp.</p>
        <p class="pf-ayuda">Sin clave funciona en <strong>modo básico</strong>: busca productos y contesta las dudas más comunes. Si pegas tu clave de Google AI Studio, entiende mejor las preguntas y contesta con inteligencia artificial (Gemini).</p>
        <p class="pia-estado">
          <span class="tag <?= $ia_encendida ? 'tag-ok' : 'tag-off' ?>"><?= !$ia_encendida ? 'Apagada' : ($clave_ia !== '' ? 'Encendida · con IA' : 'Encendida · modo básico') ?></span>
          <span class="tag tag-suave"><?= $clave_ia !== '' ? 'Clave guardada: termina en ' . h(substr($clave_ia, -4)) : 'Sin clave' ?></span>
        </p>
        <?php if ($errores['ia']): ?><p class="panel-aviso panel-aviso-error" role="alert"><?= h($errores['ia']) ?></p><?php endif; ?>
        <?php if ($aviso_ia): ?><p class="panel-aviso panel-aviso-<?= h($aviso_ia[1]) ?>" role="status"><?= h($aviso_ia[0]) ?></p><?php endif; ?>

        <form class="panel-form" method="post" action="ajustes.php#asistente" data-enviando>
          <?= campo_token() ?>
          <input type="hidden" name="que" value="ia">
          <label class="pf">
            <span class="pf-label"><?= $clave_ia !== '' ? 'Cambiar la clave' : 'Clave de Google AI Studio' ?> <?= $clave_ia !== '' ? '<em>(déjalo vacío para conservar la actual)</em>' : '' ?></span>
            <input type="password" name="gemini_key" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="400" placeholder="<?= $clave_ia !== '' ? '••••••••••••' . h(substr($clave_ia, -4)) : 'Pega aquí tu clave' ?>">
            <span class="pf-ayuda">Se guarda solo en el servidor; nunca se muestra en la tienda ni aquí completa.</span>
          </label>
          <label class="pcheck"><input type="checkbox" name="chat_activo" value="1" <?= !empty(ajustes()['chat_activo']) ? 'checked' : '' ?>><span><strong>Mostrar a SiriTime en la tienda</strong><br>Aparece una bolita de chat abajo a la derecha con el mensaje “¿Necesitas ayuda?”. Si lo desmarcas, desaparece.</span></label>
          <button type="submit" class="btn btn-primary">Guardar</button>
        </form>

        <div class="pia-botones">
          <?php if ($clave_ia !== ''): ?>
          <form method="post" action="ajustes.php#asistente">
            <?= campo_token() ?>
            <input type="hidden" name="que" value="ia-probar">
            <button type="submit" class="btn btn-ghost btn-sm">Probar la clave guardada</button>
          </form>
          <form method="post" action="ajustes.php#asistente" data-confirmar="¿Quitar la clave? SiriTime seguirá en la tienda, pero en modo básico.">
            <?= campo_token() ?>
            <input type="hidden" name="que" value="ia-quitar">
            <button type="submit" class="link-btn pborrar-btn">Quitar la clave</button>
          </form>
          <?php endif; ?>
        </div>

        <details>
          <summary class="pf-label">¿Cómo saco mi clave?</summary>
          <ol class="pia-pasos">
            <li>Entra a <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">aistudio.google.com/apikey</a> con tu cuenta de Google. Si es la primera vez, te pide aceptar sus condiciones y tocar <strong>Continuar</strong>.</li>
            <li>Toca <strong>Crear clave de API</strong> (en inglés: <em>Create API key</em>). Si te pide un proyecto, elige el que aparece o crea uno nuevo.</li>
            <li>Toca el botón de copiar que está junto a la clave.</li>
            <li>Regresa aquí, pégala en el cuadro de arriba y toca <strong>Guardar</strong>.</li>
          </ol>
          <p class="pf-ayuda">Es gratis y no pide tarjeta. Con la clave gratis, Google puede usar lo que escriben en el chat y en el buscador para mejorar sus servicios; por eso el aviso de privacidad lo dice.</p>
          <p class="pf-ayuda">No compartas esta clave con nadie. Si crees que alguien la vio, bórrala en Google AI Studio, crea otra y pégala aquí.</p>
        </details>
      </section>

      <section class="panel-form pcaja pia" id="pagos" aria-labelledby="mp-titulo">
        <h2 id="mp-titulo">Pagos con tarjeta (Mercado Pago)</h2>
        <p class="pf-ayuda">Con esto aparece en el carrito el botón <strong>Pagar a <?= mp_meses() ?> meses sin intereses</strong>. La tarjeta es <strong>solo para meses sin intereses</strong>: se paga con tarjeta de crédito en la página segura de Mercado Pago y solo en compras desde la compra mínima. El carrito tiene una barrita que se llena con lo que lleva la clienta y le dice cuánto le falta. La tienda nunca ve los datos de la tarjeta.</p>
        <p class="pf-ayuda">De contado se paga con el botón “De contado o transferencia por WhatsApp” (sin comisión): ese pedido te llega por WhatsApp y por correo. Cuando un pago con tarjeta se aprueba, la pieza se descuenta sola y el pedido aparece en <a href="pedidos.php">Pedidos</a>.</p>
        <p class="pia-estado">
          <span class="tag <?= $mp_encendido ? 'tag-ok' : 'tag-off' ?>"><?= $mp_encendido ? 'Encendido' : 'Apagado' ?></span>
          <span class="tag tag-suave"><?= $token_mp !== '' ? 'Clave guardada: termina en ' . h(substr($token_mp, -4)) : 'Sin clave' ?></span>
          <?php if ($token_mp !== '' && mp_prueba()): ?><span class="tag">Modo de prueba: no cobra de verdad</span><?php endif; ?>
        </p>
        <?php if ($errores['mp']): ?><p class="panel-aviso panel-aviso-error" role="alert"><?= h($errores['mp']) ?></p><?php endif; ?>
        <?php if ($aviso_mp): ?><p class="panel-aviso panel-aviso-<?= h($aviso_mp[1]) ?>" role="status"><?= h($aviso_mp[0]) ?></p><?php endif; ?>

        <form class="panel-form" method="post" action="ajustes.php#pagos" data-enviando>
          <?= campo_token() ?>
          <input type="hidden" name="que" value="mp">
          <label class="pf">
            <span class="pf-label"><?= $token_mp !== '' ? 'Cambiar la clave' : 'Access Token de Mercado Pago' ?> <?= $token_mp !== '' ? '<em>(déjalo vacío para conservar la actual)</em>' : '' ?></span>
            <input type="password" name="mp_token" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="300" placeholder="<?= $token_mp !== '' ? '••••••••••••' . h(substr($token_mp, -4)) : 'Empieza con APP_USR-' ?>">
            <span class="pf-ayuda">Se guarda solo en el servidor; nunca se muestra en la tienda ni aquí completa.</span>
          </label>
          <?= str_replace(' required', '', campo_confirmar('Solo si vas a cambiar la clave de Mercado Pago (ahí llega el dinero). Para lo demás, déjala vacía.')) ?>
          <label class="pf">
            <span class="pf-label">Meses sin intereses</span>
            <select name="mp_meses" class="input">
              <?php foreach (MP_MESES as $m): ?>
                <option value="<?= $m ?>" <?= mp_meses() === $m ? 'selected' : '' ?>><?= $m ?> meses sin intereses</option>
              <?php endforeach; ?>
            </select>
            <span class="pf-ayuda">Pon los <strong>mismos meses</strong> que activaste en tu Mercado Pago (sección <strong>Comisiones y MSI</strong>). Cada producto muestra cuánto sale al mes: el precio entre los meses.</span>
          </label>
          <label class="pf">
            <span class="pf-label">Compra mínima para meses sin intereses</span>
            <input type="text" name="mp_minimo" class="input" inputmode="numeric" pattern="[0-9,]*" maxlength="7" value="<?= (int) mp_minimo() ?>">
            <span class="pf-ayuda">En pesos. Pon la <strong>misma cantidad</strong> que pusiste en Mercado Pago (“Configura montos mínimos”). Con menos, el carrito no deja pagar con tarjeta.</span>
          </label>
          <label class="pcheck"><input type="checkbox" name="mp_activo" value="1" <?= !empty(ajustes()['mp_activo']) ? 'checked' : '' ?>><span><strong>Mostrar “Pagar a meses sin intereses” en el carrito</strong><br>Si lo desmarcas, el carrito solo muestra “De contado o transferencia por WhatsApp”.</span></label>
          <button type="submit" class="btn btn-primary">Guardar</button>
        </form>

        <div class="pia-botones">
          <?php if ($token_mp !== ''): ?>
          <form method="post" action="ajustes.php#pagos">
            <?= campo_token() ?>
            <input type="hidden" name="que" value="mp-probar">
            <button type="submit" class="btn btn-ghost btn-sm">Probar la clave guardada</button>
          </form>
          <form method="post" action="ajustes.php#pagos" data-confirmar="¿Quitar la clave de Mercado Pago? El botón “Pagar a meses sin intereses” desaparecerá del carrito.">
            <?= campo_token() ?>
            <input type="hidden" name="que" value="mp-quitar">
            <button type="submit" class="link-btn pborrar-btn">Quitar la clave</button>
          </form>
          <?php endif; ?>
        </div>

        <details>
          <summary class="pf-label">¿Cómo saco mi clave?</summary>
          <ol class="pia-pasos">
            <li>Entra a <a href="https://www.mercadopago.com.mx/developers/panel/app" target="_blank" rel="noopener">mercadopago.com.mx/developers</a> con la cuenta de Mercado Pago donde quieres recibir el dinero.</li>
            <li>Toca <strong>Crear aplicación</strong> (si es tu primera vez, el botón dice <strong>Crear en el panel de integración</strong>).</li>
            <li>En <strong>Elige una solución para integrar</strong>, escoge <strong>Checkout Pro</strong>. En <strong>Otros datos</strong>, en <strong>Tipo de API</strong> elige <strong>API de Orders</strong> y ponle de nombre <strong>MJ Shopping Time</strong>. Acepta y toca <strong>Crear aplicación</strong>.</li>
            <li>Dentro de la aplicación, en el menú de la izquierda, entra a <strong>Producción</strong> → <strong>Credenciales de producción</strong>. Acepta, marca el “no soy un robot” y toca <strong>Activar credenciales</strong> (puede pedirte unos datos de tu negocio; de sitio web pon https://mjshoppingtime.com).</li>
            <li>Copia el <strong>Access Token</strong> de producción (empieza con <em>APP_USR-</em>), pégalo arriba y toca <strong>Guardar</strong>. Debe decir “La clave funciona” con el nombre de tu cuenta.</li>
            <li>Para que los pagos lleguen a <a href="pedidos.php">Pedidos</a> en cuanto se aprueban: en la misma aplicación, en el menú de la izquierda, entra a <strong>Configuración de Webhooks</strong>. Arriba elige <strong>Producción</strong>, en la dirección pega <strong class="pdireccion"><?= h(url_absoluta('pago-mp.php')) ?></strong>, marca el evento <strong>Order (Mercado Pago)</strong> y toca <strong>Guardar</strong>.</li>
          </ol>
          <p class="pf-ayuda">Si te falta el último paso, los pagos aprobados igual se marcan solos cuando la persona regresa a la tienda o cuando abres Pedidos; con él, llegan al momento.</p>
          <p class="pf-ayuda">Si ya habías creado una aplicación con <strong>API de Preferences</strong>, crea otra nueva con <strong>API de Orders</strong> y usa la clave de la nueva.</p>
          <p class="pf-ayuda"><strong>Ojo:</strong> el Access Token de <strong>Credenciales de prueba</strong> también empieza con <em>APP_USR-</em>, pero no cobra de verdad. Copia siempre el de <strong>Producción</strong>; tampoco sirven la Public Key ni el Client Secret. No compartas esta clave con nadie (ni por WhatsApp); si crees que alguien la vio, cámbiala en Mercado Pago y pega la nueva aquí.</p>
        </details>
        <details>
          <summary class="pf-label">¿Cómo funcionan los meses sin intereses?</summary>
          <ul class="pia-pasos">
            <li>La clienta paga con su <strong>tarjeta de crédito</strong> en mensualidades iguales, sin intereses. A ti te llega el dinero completo al momento, menos la comisión normal de Mercado Pago <strong>más la comisión por meses sin intereses</strong> (la ves en <strong>Comisiones y MSI</strong>).</li>
            <li>Solo se puede en compras desde la compra mínima. Con menos, la clienta paga de contado por transferencia y tú no pagas comisión.</li>
            <li>No se aceptan tarjeta de débito ni saldo de Mercado Pago, porque esos no dan meses. Mercado Pago deja elegir el número de pagos al final; si alguien elige un solo pago con su tarjeta de crédito, solo pagas la comisión normal.</li>
            <li>Si cambias los meses o la compra mínima en Mercado Pago, cámbialos aquí también para que la tienda diga lo mismo.</li>
          </ul>
        </details>
        <details>
          <summary class="pf-label">¿Cómo pago menos comisión?</summary>
          <ul class="pia-pasos">
            <li>En la sección <strong>Comisiones y MSI</strong> de tu Mercado Pago (<a href="https://www.mercadopago.com.mx/costs-section" target="_blank" rel="noopener">mercadopago.com.mx/costs-section</a>) eliges cuándo te llega el dinero. Si lo quieres al instante la comisión es la más alta; si esperas 14 o 30 días, baja un poco.</li>
            <li>Las transferencias por WhatsApp no tienen comisión de Mercado Pago.</li>
            <li>Mercado Pago tiene un simulador en esa misma sección para ver cuánto te queda de cada venta.</li>
          </ul>
        </details>
      </section>

      <section class="panel-form pcaja pia" id="correo" aria-labelledby="correo-titulo">
        <h2 id="correo-titulo">Avisos de pedidos por correo</h2>
        <p class="pf-ayuda">Con cada pedido nuevo (por transferencia o pagado con tarjeta) te llega un correo con todo: el número de pedido, <strong>la foto de cada producto</strong>, tallas, cantidades, el total y el nombre de quien pidió, con botones para escribirle y para ver el pedido en el panel.</p>
        <p class="pf-ayuda">El correo de la tienda es <strong><?= h(TIENDA_CORREO) ?></strong>. Para que salgan los avisos solo falta pegar abajo su <strong>contraseña de aplicación</strong> de Google (abajo te explico cómo sacarla).</p>
        <p class="pia-estado">
          <span class="tag <?= correo_listo() ? 'tag-ok' : 'tag-off' ?>"><?= correo_listo() ? 'Encendidos' : 'Apagados' ?></span>
          <?php if (correo_listo()): ?><span class="tag tag-suave">Llegan a <?= h(correo_destino()) ?></span><?php endif; ?>
        </p>
        <?php if ($errores['correo']): ?><p class="panel-aviso panel-aviso-error" role="alert"><?= h($errores['correo']) ?></p><?php endif; ?>
        <?php if ($aviso_correo): ?><p class="panel-aviso panel-aviso-<?= h($aviso_correo[1]) ?>" role="status"><?= h($aviso_correo[0]) ?></p><?php endif; ?>

        <form class="panel-form" method="post" action="ajustes.php#correo" data-enviando>
          <?= campo_token() ?>
          <input type="hidden" name="que" value="correo">
          <label class="pf">
            <span class="pf-label">¿Qué correo es el de la tienda?</span>
            <select name="correo_servicio" class="input" required>
              <option value="">Elige uno</option>
              <?php foreach (CORREO_SERVICIOS as $k => $srv): ?>
                <option value="<?= h($k) ?>" <?= ((string) ajustes()['correo_servicio'] !== '' ? (string) ajustes()['correo_servicio'] : 'gmail') === $k ? 'selected' : '' ?>><?= h($srv['nombre']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="pf">
            <span class="pf-label">Correo de la tienda</span>
            <input type="email" name="correo_usuario" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="120" value="<?= h((string) ajustes()['correo_usuario'] !== '' ? (string) ajustes()['correo_usuario'] : TIENDA_CORREO) ?>" placeholder="ventas@tudominio.com" required>
            <span class="pf-ayuda">Desde este correo se mandan los avisos.</span>
          </label>
          <label class="pf">
            <span class="pf-label">Contraseña de ese correo <?= (string) ajustes()['correo_clave'] !== '' ? '<em>(déjalo vacío para conservar la actual)</em>' : '' ?></span>
            <input type="password" name="correo_clave" autocomplete="new-password" autocapitalize="off" spellcheck="false" maxlength="200" placeholder="<?= (string) ajustes()['correo_clave'] !== '' ? '•••••••••••• (guardada)' : 'En Gmail: la contraseña de aplicación' ?>">
            <span class="pf-ayuda">Se guarda solo en el servidor; nunca se muestra en la tienda ni aquí.</span>
          </label>
          <label class="pf">
            <span class="pf-label">Mandar los avisos a <em>(opcional)</em></span>
            <input type="email" name="correo_destino" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="120" value="<?= h((string) ajustes()['correo_destino']) ?>" placeholder="Si lo dejas vacío, llegan al mismo correo de la tienda">
          </label>
          <button type="submit" class="btn btn-primary">Guardar y mandar correo de prueba</button>
        </form>

        <div class="pia-botones">
          <?php if (correo_listo()): ?>
          <form method="post" action="ajustes.php#correo">
            <?= campo_token() ?>
            <input type="hidden" name="que" value="correo-probar">
            <button type="submit" class="btn btn-ghost btn-sm">Mandar otro correo de prueba</button>
          </form>
          <form method="post" action="ajustes.php#correo" data-confirmar="¿Apagar los avisos por correo? Se borra la contraseña guardada.">
            <?= campo_token() ?>
            <input type="hidden" name="que" value="correo-quitar">
            <button type="submit" class="link-btn pborrar-btn">Apagar avisos</button>
          </form>
          <?php endif; ?>
        </div>

        <details open>
          <summary class="pf-label">Con un Gmail (el de la tienda)</summary>
          <ol class="pia-pasos">
            <li>Entra a tu Gmail <strong><?= h(TIENDA_CORREO) ?></strong> y activa la <strong>Verificación en dos pasos</strong> (Cuenta de Google → Seguridad).</li>
            <li>Entra a <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener">myaccount.google.com/apppasswords</a>, escribe un nombre (por ejemplo, Tienda) y toca <strong>Crear</strong>. Google te muestra una contraseña de 16 letras.</li>
            <li>Aquí arriba elige “Gmail”, deja el correo como está y pega esas 16 letras (no tu contraseña normal). Toca <strong>Guardar</strong>: te llega un correo de prueba con fotos.</li>
          </ol>
        </details>
        <details>
          <summary class="pf-label">Con un correo de Hostinger (cuando haya dominio)</summary>
          <ol class="pia-pasos">
            <li>Cuando la tienda ya tenga su dominio, entra a Hostinger → <strong>Correos</strong> y crea una cuenta, por ejemplo <em>ventas@tudominio.com</em>, con su propia contraseña.</li>
            <li>Aquí elige “Correo de Hostinger”, escribe ese correo y su contraseña, y toca <strong>Guardar</strong>.</li>
            <li>Los correos se leen en la página de correo de Hostinger o en la app de correo del celular.</li>
          </ol>
        </details>
      </section>

      <section class="panel-form pcaja pia" id="google" aria-labelledby="google-titulo">
        <h2 id="google-titulo">Entrar con Google</h2>
        <p class="pf-ayuda">Tus clientas entran a su cuenta con un toque, con su cuenta de Google y sin crear contraseña. Así sus compras quedan guardadas en “Mis compras”.</p>
        <p class="pia-estado">
          <span class="tag <?= google_listo() ? 'tag-ok' : 'tag-off' ?>"><?= google_listo() ? 'Encendido' : 'Apagado' ?></span>
          <span class="tag tag-suave"><?= $google_sec !== '' ? 'Secreto guardado: termina en ' . h(substr($google_sec, -4)) : 'Sin secreto' ?></span>
        </p>
        <?php if ($errores['google']): ?><p class="panel-aviso panel-aviso-error" role="alert"><?= h($errores['google']) ?></p><?php endif; ?>
        <?php if ($aviso_google): ?><p class="panel-aviso panel-aviso-<?= h($aviso_google[1]) ?>" role="status"><?= h($aviso_google[0]) ?></p><?php endif; ?>

        <form class="panel-form" method="post" action="ajustes.php#google" data-enviando>
          <?= campo_token() ?>
          <input type="hidden" name="que" value="google">
          <label class="pf">
            <span class="pf-label">ID de cliente</span>
            <input type="text" name="google_id" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="200" value="<?= h($google_id) ?>" placeholder="123456789-abc….apps.googleusercontent.com">
          </label>
          <label class="pf">
            <span class="pf-label">Secreto del cliente <?= $google_sec !== '' ? '<em>(déjalo vacío para conservar el actual)</em>' : '' ?></span>
            <input type="password" name="google_secreto" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="200" placeholder="<?= $google_sec !== '' ? '••••••••••••' . h(substr($google_sec, -4)) : 'Pega aquí el secreto' ?>">
            <span class="pf-ayuda">Se guarda solo en el servidor; nunca se muestra en la tienda ni aquí completo.</span>
          </label>
          <button type="submit" class="btn btn-primary">Guardar</button>
        </form>

        <?php if ($google_id !== '' || $google_sec !== ''): ?>
        <div class="pia-botones">
          <form method="post" action="ajustes.php#google" data-confirmar="¿Quitar Entrar con Google? El botón deja de aparecer en la tienda.">
            <?= campo_token() ?>
            <input type="hidden" name="que" value="google-quitar">
            <button type="submit" class="link-btn pborrar-btn">Quitar Entrar con Google</button>
          </form>
        </div>
        <?php endif; ?>

        <details>
          <summary class="pf-label">¿Cómo saco estos datos?</summary>
          <ol class="pia-pasos">
            <li>Entra a <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">console.cloud.google.com</a> con la cuenta de Google de la tienda y crea un proyecto nuevo llamado <strong>MJ Shopping Time</strong>.</li>
            <li>En el buscador de arriba escribe <strong>Google Auth Platform</strong>, ábrelo y toca <strong>Comenzar</strong> (<em>Get started</em>). Nombre de la app: <strong>MJ Shopping Time</strong>; correo de asistencia: el de la tienda; público: <strong>Externo</strong> (<em>External</em>). Acepta y toca <strong>Crear</strong>.</li>
            <li>Entra a <strong>Clientes</strong> (<em>Clients</em>) → <strong>Crear cliente</strong>. Tipo: <strong>Aplicación web</strong>. En <strong>URI de redireccionamiento autorizados</strong> toca <strong>Agregar URI</strong> y pega exactamente esta dirección:
              <input class="penlace-campo" type="text" value="<?= h(google_regreso()) ?>" readonly data-seleccionar aria-label="Dirección para pegar en Google"></li>
            <li>Toca <strong>Crear</strong>. Copia el <strong>ID de cliente</strong> y el <strong>Secreto del cliente</strong> y pégalos aquí arriba.</li>
            <li>En <strong>Público</strong> (<em>Audience</em>) toca <strong>Publicar app</strong>. Si no lo haces, solo pueden entrar los correos que agregues como usuarios de prueba.</li>
          </ol>
          <p class="pf-ayuda">Es gratis. Google solo acepta direcciones seguras: funciona con la tienda ya publicada en su dominio (con https). Cuando la publiques, abre esta página desde tu dominio, regresa al paso 3 y agrega la dirección que salga aquí (si tu tienda abre con y sin “www”, agrega las dos).</p>
          <p class="pf-ayuda">No compartas el secreto con nadie. Si crees que alguien lo vio, crea otro en Google y pégalo aquí.</p>
        </details>
      </section>
    </div>
<?php panel_pie();
