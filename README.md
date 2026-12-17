# MJ Shopping Time

Tienda en línea que hice para el negocio de mi hermana, vende bolsas, perfumes, ropa y calzado originales y está funcionando en [mjshoppingtime.com](https://mjshoppingtime.com).

![Inicio en computadora](capturas/inicio-compu.jpg)

<p>
  <img src="capturas/inicio-celular.jpg" width="250" alt="Inicio en celular">
  <img src="capturas/producto-celular.jpg" width="250" alt="Producto en celular">
  <img src="capturas/panel-pedidos-celular.jpg" width="250" alt="Pedidos del panel en celular">
</p>

## Qué hace

Para quien compra
- Catálogo con categorías, buscador y página de cada producto con varias fotos
- Carrito y pedido con folio, se paga por transferencia y se puede subir la foto del comprobante
- Pago con tarjeta y a meses con Mercado Pago
- Cuenta opcional para ver sus compras, también se puede entrar con Google
- Un chat que se llama SiriTime y contesta dudas sobre los productos usando Google Gemini, si Google no responde sigue funcionando con respuestas propias
- Se ve bien en celular y en computadora

Para la dueña, desde su panel
- Subir y editar productos, fotos, precios, ofertas y piezas disponibles, lo agotado se oculta solo
- Ver los pedidos, marcarlos como pagados o entregados y revisar los pagos con tarjeta
- Avisos en la página de inicio y diseños de temporada (Navidad, Día de las Madres, Buen Fin y otras) que cambian solos por fechas
- Le llega un correo con cada pedido nuevo

## Cómo se ve

El catálogo y la página de un producto

![Catálogo](capturas/catalogo-compu.jpg)
![Producto](capturas/producto-compu.jpg)

El panel de la dueña, con pedidos de ejemplo

![Productos en el panel](capturas/panel-productos.jpg)
![Pedidos en el panel](capturas/panel-pedidos.jpg)

## Con qué está hecha

PHP 8 sin frameworks ni base de datos, los productos y pedidos se guardan en archivos JSON, y el diseño es CSS y JavaScript sin librerías. Usa la API de Orders de Mercado Pago para los cobros, Google Gemini para el chat y está publicada en Hostinger.

## Probarla en tu compu

Necesitas PHP 8 o más nuevo.

```
php -S localhost:8000 dev-router.php
```

Luego abre http://localhost:8000 y para el panel http://localhost:8000/admin/, la primera vez te pide crear una cuenta.

Las claves de Mercado Pago, de Google y del correo no vienen en este repositorio y los pedidos de las clientas tampoco, todo eso se configura desde el panel en Ajustes.

## Sobre cómo la hice

La hice yo, Eron Cardenas, estudiante de Ingeniería en Sistemas, con ayuda de Claude (IA de Anthropic) para escribir y revisar el código.
