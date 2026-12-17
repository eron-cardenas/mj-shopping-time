<?php
/* MJ Shopping Time — Mis compras: siempre a la mano desde la barra de arriba.
   Con sesión: lo pagado con tarjeta y las transferencias ya confirmadas por la tienda. Sin sesión: invita a entrar. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require_once __DIR__ . '/inc/clientes.php';
require_once __DIR__ . '/inc/pedidos.php';
require_once __DIR__ . '/inc/correo.php';
require_once __DIR__ . '/inc/compras.php';
require __DIR__ . '/inc/plantilla.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$yo = cliente_actual();
$ok = $yo && param('listo') === 'bienvenida' ? '¡Listo! Ya tienes tu cuenta. Tus compras van a quedar guardadas aquí.' : '';
cabecera(['titulo' => 'Mis compras — ' . TIENDA_NOMBRE, 'activo' => 'compras']);
?>
  <main id="contenido" class="container cuenta-pagina compras-pagina">
<?php if ($yo):
    $compras = cliente_compras($yo['id']);
?>
    <div class="cuenta-cabeza">
      <div>
        <p class="eyebrow">Mi cuenta</p>
        <h1>Mis compras</h1>
        <p class="cuenta-nota">Aquí quedan guardadas tus compras con tarjeta y las que pagaste por transferencia, en cuanto confirmamos tu pago.</p>
      </div>
      <a class="btn btn-ghost btn-sm" href="cuenta.php"><?= icono('user') ?> Mi cuenta</a>
    </div>
    <?php if ($ok !== ''): ?><p class="form-ok" role="status"><?= h($ok) ?></p><?php endif; ?>
    <section class="cuenta-seccion" aria-label="Mis compras">
      <?php if (!$compras): ?>
        <p class="cuenta-nota">Todavía no tienes compras guardadas. Las que pagues con tarjeta aparecen aquí al momento; las de transferencia, cuando confirmamos tu pago.</p>
        <a class="btn btn-primary" href="catalogo.php">Ver la tienda</a>
      <?php else: ?>
        <p class="compras-cuenta"><?= count($compras) ?> <?= count($compras) === 1 ? 'compra' : 'compras' ?></p>
        <?= compras_lista($compras) ?>
      <?php endif; ?>
    </section>
<?php else: ?>
    <div class="compras-invita">
      <span class="compras-invita-ico"><?= icono('compras') ?></span>
      <p class="eyebrow">Mis compras</p>
      <h1>Inicia sesión para guardar tus compras</h1>
      <p class="cuenta-nota">Con tu cuenta, cada compra queda guardada aquí con su número, sus fotos y lo que pagaste.</p>
      <div class="compras-botones">
        <?php if (google_listo()): ?><?= boton_google('compras') ?><?php endif; ?>
        <a class="btn btn-primary" href="cuenta.php?volver=compras#acceso">Entrar con mi correo</a>
        <a class="btn btn-ghost" href="cuenta.php?ver=crear&amp;volver=compras#acceso">Crear mi cuenta</a>
      </div>
      <p class="field-ayuda">También puedes comprar sin cuenta<?= mp_activo() ? ': si pagas con tarjeta, te mandamos tu comprobante al correo que pones en Mercado Pago' : '' ?>.</p>
    </div>
<?php endif; ?>
  </main>
<?php
pie();
