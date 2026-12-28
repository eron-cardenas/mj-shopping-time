<?php
declare(strict_types=1);
require __DIR__ . '/_base.php';

if (sesion_iniciada()) ir('index.php');

$modo = hay_clave() ? 'entrar' : (es_local() ? 'crear' : 'sin-clave');
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verificar_envio()) {
        $error = 'La página se quedó abierta mucho tiempo. Vuelve a intentarlo.';
    } elseif ($modo === 'crear') {
        // Primera cuenta: solo desde la computadora de la tienda.
        $nombre = preg_replace('/\s+/u', ' ', post_str('nombre', 40)) ?? '';
        $usuario = mb_strtolower(post_str('usuario', 30));
        $c1 = (string) ($_POST['clave'] ?? '');
        $c2 = (string) ($_POST['clave2'] ?? '');
        if ($nombre === '') {
            $error = 'Escribe tu nombre.';
        } elseif (!usuario_valido($usuario)) {
            $error = 'El usuario debe tener de 3 a 30 letras o números, sin espacios ni acentos (puede llevar punto o guion).';
        } elseif (mb_strlen($c1) < PANEL_CLAVE_MIN) {
            $error = 'La contraseña debe tener al menos ' . PANEL_CLAVE_MIN . ' caracteres.';
        } elseif (clave_muy_facil($c1, [$nombre, $usuario])) {
            $error = PANEL_CLAVE_FACIL;
        } elseif ($c1 !== $c2) {
            $error = 'Las dos contraseñas no son iguales.';
        } elseif (!guardar_cuentas([['usuario' => $usuario, 'nombre' => $nombre, 'hash' => password_hash($c1, PASSWORD_DEFAULT), 'rol' => 'admin', 'creada' => date('Y-m-d')]])) {
            $error = 'No se pudo guardar. Intenta de nuevo.';
        } else {
            iniciar_sesion($usuario);
            aviso('¡Listo! Tu cuenta quedó creada. Ya puedes administrar tu tienda.');
            ir('index.php');
        }
    } elseif ($modo === 'entrar') {
        $conocido = aparato_conocido();
        $espera = panel_intento($conocido); // el intento se cuenta antes de revisar la contraseña
        $usuario = mb_strtolower(post_str('usuario', 30));
        $clave = is_string($_POST['clave'] ?? '') ? (string) ($_POST['clave'] ?? '') : '';
        $cuenta = buscar_cuenta($usuario);
        if ($espera > 0) {
            $error = "Demasiados intentos. Espera $espera minuto" . ($espera === 1 ? '' : 's') . ' y vuelve a probar.';
        } elseif ($cuenta && password_verify($clave, (string) $cuenta['hash'])) {
            panel_intentos_limpiar($conocido);
            if (password_needs_rehash((string) $cuenta['hash'], PASSWORD_DEFAULT)) {
                $todas = cuentas();
                foreach ($todas as &$c) if ($c['usuario'] === $cuenta['usuario']) $c['hash'] = password_hash($clave, PASSWORD_DEFAULT);
                unset($c);
                guardar_cuentas($todas);
            }
            iniciar_sesion((string) $cuenta['usuario']);
            ir('index.php');
        } else {
            if (!$cuenta) password_verify($clave, '$2y$12$txgoe3Un/Me/a56LSIGCTuVgypAqjhctmTIiDCJujvwFivfysCcny'); // tarda lo mismo aunque el usuario no exista
            $error = 'El usuario o la contraseña no son correctos.';
        }
    }
}

panel_cabecera($modo === 'crear' ? 'Crea tu cuenta' : 'Entrar', false);
?>
    <section class="panel-entrar">
      <?php if ($modo === 'sin-clave'): ?>
        <h1>Panel de la tienda</h1>
        <p class="panel-lead">Todavía no hay cuentas para este panel. La primera se crea una sola vez, desde la computadora donde se hizo la tienda.</p>
      <?php else: ?>
        <h1><?= $modo === 'crear' ? 'Crea tu cuenta' : 'Hola de nuevo' ?></h1>
        <p class="panel-lead"><?= $modo === 'crear'
            ? 'Es la primera vez que abres el panel. Crea tu cuenta de administradora; con ella vas a entrar desde tu celular o tu computadora.'
            : 'Escribe tu usuario y contraseña para administrar la tienda.' ?></p>
        <?php if ($error): ?><p class="panel-aviso panel-aviso-error" role="alert"><?= h($error) ?></p><?php endif; ?>
        <form method="post" class="panel-form" data-enviando>
          <?= campo_token() ?>
          <?php if ($modo === 'crear'): ?>
          <label class="pf">
            <span class="pf-label">Tu nombre</span>
            <input type="text" name="nombre" required maxlength="40" autocomplete="name" value="<?= h(post_str('nombre', 40)) ?>" autofocus>
          </label>
          <?php endif; ?>
          <label class="pf">
            <span class="pf-label">Usuario</span>
            <input type="text" name="usuario" required maxlength="30" autocomplete="username" autocapitalize="none" spellcheck="false" value="<?= h(mb_strtolower(post_str('usuario', 30))) ?>" <?= $modo === 'crear' ? 'pattern="[a-z0-9][a-z0-9._\-]{2,29}"' : 'autofocus' ?>>
            <?php if ($modo === 'crear'): ?><span class="pf-ayuda">Con él vas a entrar. Ej.: mj o maria.j (sin espacios ni acentos).</span><?php endif; ?>
          </label>
          <label class="pf">
            <span class="pf-label">Contraseña</span>
            <input type="password" name="clave" required <?= $modo === 'crear' ? 'minlength="' . PANEL_CLAVE_MIN . '" autocomplete="new-password"' : 'autocomplete="current-password"' ?>>
            <?php if ($modo === 'crear'): ?><span class="pf-ayuda">Mínimo <?= PANEL_CLAVE_MIN ?> caracteres.</span><?php endif; ?>
          </label>
          <?php if ($modo === 'crear'): ?>
          <label class="pf">
            <span class="pf-label">Escríbela otra vez</span>
            <input type="password" name="clave2" required minlength="<?= PANEL_CLAVE_MIN ?>" autocomplete="new-password">
          </label>
          <?php endif; ?>
          <button type="submit" class="btn btn-primary btn-block"><?= $modo === 'crear' ? 'Crear mi cuenta y entrar' : 'Entrar' ?></button>
        </form>
      <?php endif; ?>
      <p class="panel-volver"><a class="link-btn" href="../index.php">← Volver a la tienda</a></p>
    </section>
<?php panel_pie();
