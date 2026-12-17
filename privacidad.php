<?php
/* MJ Shopping Time — Aviso de privacidad.
   El nombre de la responsable y el domicilio para recibir avisos se escriben aquí abajo
   y aparecen solos en el aviso. */
declare(strict_types=1);
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/plantilla.php';

$responsable = 'Karla Merlin Ortuño Muñoz'; // Nombre completo de la dueña o de su negocio
$domicilio = 'Paseo del Nogal 12, Prados Verdes, C.P. 58110, Morelia, Michoacán'; // Domicilio para recibir avisos
$actualizado = '9 de diciembre de 2026';
$wa = whatsapp_numero();

cabecera([
    'titulo' => 'Aviso de privacidad — ' . TIENDA_NOMBRE,
    'descripcion' => 'Cómo cuida ' . TIENDA_NOMBRE . ' tus datos: qué pedimos, para qué y cómo puedes verlos, corregirlos o borrarlos.',
    'activo' => 'privacidad',
]);
?>
  <main id="contenido" class="container legal">
    <p class="eyebrow">Tus datos</p>
    <h1>Aviso de privacidad</h1>
    <p class="legal-fecha">Última actualización: <?= h($actualizado) ?></p>

    <section>
      <h2>Quién cuida tus datos</h2>
      <p><?= h(TIENDA_NOMBRE) ?><?= $responsable !== '' ? ', a nombre de ' . h($responsable) . ',' : '' ?> es responsable de los datos personales que nos das en esta tienda.<?= $domicilio !== '' ? ' Domicilio para recibir avisos: ' . h($domicilio) . '.' : '' ?> Para cualquier duda sobre tus datos, escríbenos a <a href="mailto:<?= h(TIENDA_CORREO) ?>"><?= h(TIENDA_CORREO) ?></a><?php if ($wa !== ''): ?> o por <a href="https://wa.me/<?= h($wa) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?>.</p>
    </section>

    <section>
      <h2>Qué datos pedimos</h2>
      <ul>
        <li><strong>Si creas tu cuenta:</strong> tu nombre, tu correo, tu contraseña y, si quieres, tu WhatsApp. La contraseña se guarda cifrada: nadie la puede ver, ni la tienda.</li>
        <li><strong>Si entras con Google:</strong> Google nos comparte tu nombre y tu correo (ya confirmado por Google). Nunca recibimos tu contraseña de Google.</li>
        <li><strong>Si pagas con tarjeta:</strong> tu nombre, correo y teléfono que nos comparte Mercado Pago, lo que compraste y si el pago quedó aprobado. Los datos de tu tarjeta los recibe Mercado Pago; la tienda nunca los ve.</li>
        <li><strong>Si pagas por transferencia:</strong> el nombre que escribes en el carrito (si lo escribes) y lo que pediste, con un número de pedido. Ese pedido nos llega por correo, y tú nos lo mandas por WhatsApp para darte los datos de la transferencia.</li>
        <li><strong>Si usas el chat con SiriTime o el buscador:</strong> lo que escribes, solo para contestarte.</li>
        <li><strong>Para evitar abusos:</strong> tu dirección de conexión, guardada de forma cifrada y solo por un rato.</li>
      </ul>
      <p>No pedimos datos sensibles ni datos de tarjetas.</p>
    </section>

    <section>
      <h2>Para qué los usamos</h2>
      <ul>
        <li>Crear y cuidar tu cuenta, y guardar tus compras en “Mis compras”.</li>
        <li>Preparar, cobrar y entregar lo que compras, y avisarte sobre tu pedido (por ejemplo, mandarte a tu correo la confirmación de tu pedido o de tu pago).</li>
        <li>Contestar tus dudas.</li>
        <li>Mandarte un enlace si olvidas tu contraseña.</li>
        <li>Cuidar la seguridad de la tienda y de tu cuenta.</li>
      </ul>
      <p>No usamos tus datos para publicidad, no te mandamos promociones y no vendemos tus datos.</p>
    </section>

    <section>
      <h2>Con quién los compartimos</h2>
      <p>Solo con las empresas que nos ayudan a darte el servicio, y solo lo necesario:</p>
      <ul>
        <li><strong>Mercado Pago</strong>, que cobra los pagos con tarjeta.</li>
        <li>La empresa que guarda la página en internet y el servicio que envía los correos de la tienda.</li>
        <li>Cuando está encendido, el servicio de inteligencia artificial de Google que ayuda a SiriTime y al buscador a contestar. Solo recibe el texto que escribes, y Google puede usarlo para mejorar sus servicios, así que no escribas ahí datos personales.</li>
        <li>WhatsApp, cuando tú nos escribes por ahí.</li>
      </ul>
      <p>No compartimos tus datos con nadie más, salvo que una autoridad lo pida conforme a la ley.</p>
    </section>

    <section>
      <h2>Cookies y lo que se guarda en tu teléfono</h2>
      <ul>
        <li>Una cookie para que sigas dentro de tu cuenta (dura 30 días, o hasta que cierres sesión).</li>
        <li>Una cookie de seguridad para los formularios.</li>
        <li>Tu carrito y tu conversación con SiriTime se guardan en tu propio navegador.</li>
      </ul>
      <p>No usamos cookies de publicidad ni de rastreo.</p>
    </section>

    <section>
      <h2>Tus derechos</h2>
      <p>Puedes pedir ver tus datos, corregirlos, borrarlos u oponerte a que los usemos, y también retirar tu permiso.</p>
      <ul>
        <li>En <a href="cuenta.php">Mi cuenta</a> puedes ver y corregir tus datos, y borrar tu cuenta tú misma.</li>
        <li>Para todo lo demás, escríbenos a <a href="mailto:<?= h(TIENDA_CORREO) ?>"><?= h(TIENDA_CORREO) ?></a><?= $wa !== '' ? ' o por <a href="https://wa.me/' . h($wa) . '" target="_blank" rel="noopener">WhatsApp</a>' : '' ?> diciendo qué necesitas. Para cuidar tu cuenta, te podemos pedir que confirmes que eres tú. Te respondemos en un máximo de 20 días hábiles.</li>
      </ul>
    </section>

    <section>
      <h2>Cuánto tiempo los guardamos</h2>
      <p>Tu cuenta, hasta que la borres. Los pedidos pagados se quedan en el registro de ventas de la tienda el tiempo que piden las leyes de impuestos. Los pedidos que no se pagan se borran solos: los de tarjeta a los 30 días y los de transferencia a los 60.</p>
    </section>

    <section>
      <h2>Cambios a este aviso</h2>
      <p>Si cambiamos este aviso, lo publicamos en esta misma página con la fecha nueva.</p>
    </section>
  </main>
<?php
pie();
