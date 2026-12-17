# MJ Shopping Time

An online store I built for my sister's business. It sells original brand-name bags, perfumes, clothing and shoes, and it's live at [mjshoppingtime.com](https://mjshoppingtime.com).

More of my work: [eron-cardenas.github.io](https://eron-cardenas.github.io)

![Home page on a computer](capturas/inicio-compu.jpg)

<p>
<img src="capturas/inicio-celular.jpg" width="250" alt="Home page on a phone">
<img src="capturas/producto-celular.jpg" width="250" alt="Product page on a phone">
<img src="capturas/panel-pedidos-celular.jpg" width="250" alt="Admin panel orders on a phone">
</p>

## What it does

For shoppers
- Catalog with categories, search, and a page for each product with several photos
- Cart and orders with an order number; customers can pay by bank transfer and upload a photo of their receipt
- Card payments, including monthly installments, with Mercado Pago
- Optional account to see past purchases, with Sign in with Google
- A chat assistant called SiriTime that answers questions about the products using Google Gemini; if Google doesn't respond, it keeps working with its own answers
- Works well on phones and computers

For the owner, from her admin panel
- Add and edit products, photos, prices, sales and stock; sold-out items are hidden automatically
- See orders, mark them as paid or delivered, and check card payments
- Home page announcements and seasonal designs (Christmas, Mother's Day, Buen Fin and more) that switch on and off by date
- An email for every new order

## Screenshots

The catalog and a product page

![Catalog](capturas/catalogo-compu.jpg)
![Product](capturas/producto-compu.jpg)

The owner's admin panel, with sample orders

![Products in the admin panel](capturas/panel-productos.jpg)
![Orders in the admin panel](capturas/panel-pedidos.jpg)

## How it's built

PHP 8 with no frameworks and no database: products and orders are stored in JSON files, and the front end is plain CSS and JavaScript with no libraries. It uses the Mercado Pago Orders API for payments and Google Gemini for the chat, and it's hosted on Hostinger.

## Run it on your computer

You need PHP 8 or newer.

```
php -S localhost:8000 dev-router.php
```

Then open http://localhost:8000, and http://localhost:8000/admin/ for the admin panel. The first time, it asks you to create an account.

The Mercado Pago, Google and email keys are not in this repository, and neither are customer orders. All of that is set up from the admin panel under Ajustes (Settings).

## How I made it

I built it myself, Eron Cárdenas Ortuño, a Computer Systems Engineering student, with help from Claude (Anthropic's AI) to write and review the code.
