<?php
/* Cuentas de clientas: quién se registró, enlace para cambiar contraseña y borrar cuentas.
   Las contraseñas están cifradas: nadie las puede ver, ni desde aquí. */
declare(strict_types=1);
require __DIR__ . '/_base.php';
require_once dirname(__DIR__) . '/inc/clientes.php';
require_once dirname(__DIR__) . '/inc/pedidos.php';
requiere_sesion();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verificar_envio()) {
        aviso('La página se quedó abierta mucho tiempo. Vuelve a intentarlo.', 'error');
        ir('clientes.php');
    }
    $id = post_str('id', 20);
    $accion = post_str('accion', 20);
    $c = cliente_buscar($id);
    if (!$c) {
        aviso('Esa cuenta ya no existe.', 'error');
        ir('clientes.php');
    }
    if ($accion === 'enlace') {
        $_SESSION['enlace_cliente'] = [$c['id'], cliente_enlace_clave($c, 24)];
        aviso('Listo. Mándale este enlace a ' . explode(' ', (string) $c['nombre'])[0] . ': sirve una sola vez durante 24 horas.');
        ir('clientes.php#c-' . $c['id']);
    }
    if ($accion === 'borrar') {
        $ok = cliente_borrar($c['id']);
        aviso($ok ? 'Se borró la cuenta de ' . $c['nombre'] . '.' : 'No se pudo borrar. Intenta de nuevo.', $ok ? 'ok' : 'error');
    }
    ir('clientes.php');
}

$enlace = $_SESSION['enlace_cliente'] ?? null;
unset($_SESSION['enlace_cliente']);

$lista = clientes_todos();
usort($lista, fn($a, $b) => strcmp((string) ($b['creada'] ?? ''), (string) ($a['creada'] ?? '')));
$q = mb_strtolower(param('q'));
if ($q !== '') {
    $lista = array_values(array_filter($lista, fn($c) => mb_strpos(mb_strtolower($c['nombre'] . ' ' . $c['correo'] . ' ' . $c['whatsapp']), $q) !== false));
}
$fecha = fn(string $iso): string => ($t = strtotime($iso)) ? date('d/m/Y', $t) : '';

panel_cabecera('Clientas');
?>
    <div class="panel-head">
      <div>
        <h1>Clientas con cuenta</h1>
        <p class="panel-lead">Quienes crearon su cuenta en la tienda. Las contraseñas están cifradas: nadie las puede ver. Si alguien olvida la suya, crea un enlace y mándaselo por WhatsApp.</p>
      </div>
    </div>

    <div class="pclientes-buscar">
      <form class="panel-buscar panel-buscar-simple" method="get" action="clientes.php" role="search">
        <label class="sr-only" for="q">Buscar clienta</label>
        <input id="q" type="search" name="q" value="<?= h(param('q')) ?>" placeholder="Busca por nombre, correo o WhatsApp" maxlength="80">
        <button class="btn btn-ghost btn-sm" type="submit">Buscar</button>
      </form>
    </div>

    <?php if (!$lista): ?>
      <div class="panel-vacio">
        <p><?= $q !== '' ? 'No hay cuentas con esa búsqueda.' : 'Todavía nadie ha creado su cuenta.' ?></p>
      </div>
    <?php else: ?>
      <p class="panel-lead"><?= count($lista) ?> <?= count($lista) === 1 ? 'cuenta' : 'cuentas' ?></p>
      <ul class="pedlist">
        <?php foreach ($lista as $c):
          $tel = (string) ($c['whatsapp'] ?? '');
          $tel_bonito = preg_match('/^(\d{3})(\d{3})(\d{4})$/', $tel, $m) ? "$m[1] $m[2] $m[3]" : $tel;
          $pedidos = cliente_pedidos($c['id']);
          $mio = $enlace && $enlace[0] === $c['id'] ? $enlace[1] : '';
          $nombre1 = explode(' ', (string) $c['nombre'])[0];
        ?>
        <li class="pedlist-item" id="c-<?= h($c['id']) ?>">
          <div class="pedlist-top">
            <div>
              <strong class="pedlist-id"><?= h($c['nombre']) ?></strong>
              <span class="pedlist-fecha">Desde <?= h($fecha((string) ($c['creada'] ?? ''))) ?><?= !empty($c['ultima_vez']) ? ' · Entró el ' . h($fecha((string) $c['ultima_vez'])) : '' ?></span>
            </div>
            <span class="pedlist-tags">
              <?php if (!empty($c['google'])): ?><span class="tag tag-suave">Entra con Google</span><?php endif; ?>
              <span class="tag tag-suave"><?= count($pedidos) ?> <?= count($pedidos) === 1 ? 'pedido' : 'pedidos' ?></span>
            </span>
          </div>
          <p class="pedlist-quien"><a href="mailto:<?= h($c['correo']) ?>"><?= h($c['correo']) ?></a><?php if ($tel !== ''): ?> · <a href="<?= h('https://wa.me/52' . $tel) ?>" target="_blank" rel="noopener">WhatsApp <?= h($tel_bonito) ?> ↗</a><?php endif; ?></p>
          <?php if ($mio !== ''):
            $texto = 'Hola ' . $nombre1 . ', aquí está tu enlace para elegir una contraseña nueva en ' . TIENDA_NOMBRE . ' (sirve una vez, durante 24 horas): ' . $mio;
          ?>
            <div class="penlace">
              <label class="pf-label" for="enlace-<?= h($c['id']) ?>">Enlace para cambiar la contraseña</label>
              <input class="penlace-campo" id="enlace-<?= h($c['id']) ?>" type="text" value="<?= h($mio) ?>" readonly data-seleccionar>
              <p class="pf-ayuda">Solo se muestra esta vez. Si lo pierdes, crea otro (el anterior deja de servir).</p>
              <div class="pia-botones">
                <?php if ($tel !== ''): ?>
                  <a class="btn btn-primary btn-sm" href="<?= h('https://wa.me/52' . $tel . '?text=' . rawurlencode($texto)) ?>" target="_blank" rel="noopener">Mandárselo por WhatsApp ↗</a>
                <?php else: ?>
                  <span class="pf-ayuda">No dejó WhatsApp: copia el enlace y mándaselo por el chat donde te escribió.</span>
                <?php endif; ?>
              </div>
            </div>
          <?php endif; ?>
          <div class="pedlist-acciones">
            <form method="post" action="clientes.php">
              <?= campo_token() ?>
              <input type="hidden" name="id" value="<?= h($c['id']) ?>">
              <button type="submit" name="accion" value="enlace" class="btn btn-ghost btn-sm">Crear enlace para cambiar contraseña</button>
            </form>
            <form method="post" action="clientes.php" data-confirmar="¿Borrar la cuenta de <?= h($c['nombre']) ?>? Se borran su nombre, correo y WhatsApp. Sus pedidos pagados se quedan en Pedidos.">
              <?= campo_token() ?>
              <input type="hidden" name="id" value="<?= h($c['id']) ?>">
              <button type="submit" name="accion" value="borrar" class="link-btn pborrar-btn">Borrar cuenta</button>
            </form>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
<?php panel_pie();
