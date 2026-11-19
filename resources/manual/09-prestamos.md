---
title: Préstamos de repuestos
icon: bi-box-arrow-up-right
summary: Anotar lo que se llevan mecánicos o clientes "prestado" y cerrarlo cuando lo devuelvan o lo usen.
module: sales
permissions: loans.view
routes: loans.*
---

## Para qué sirve

A veces un mecánico (del taller o de afuera) se lleva un repuesto "prestado" para probarlo. Después nadie recuerda si lo devolvió o si lo usó. Con **Ventas → Préstamos** queda todo anotado:

- ves **qué sigue afuera**, quién lo tiene y desde cuándo;
- cada repuesto se cierra como **Devolvió** (vuelve al stock) o **Lo usó** (se convierte en una venta).

> El stock **baja al prestar**, así no se vende dos veces algo que no está en el local.

## Prestar un repuesto

1. Entra a **Ventas → Préstamos** y presiona **Prestar repuesto**.
2. En **¿Quién se lo lleva?** busca al mecánico o al cliente por nombre, CI o teléfono. Si es alguien nuevo, usa **Registrar un cliente nuevo** y anota su **teléfono**: sirve para el recordatorio por WhatsApp.
3. Si tienes varios almacenes, elige de cuál sale.
4. Indica la fecha en **Devolver hasta**. Por defecto es mañana.
5. Busca los repuestos y ajusta la cantidad de cada uno. Verás el stock y la ubicación en el local.
6. Presiona **Registrar préstamo**.

## Cerrar un préstamo

Abre el préstamo desde la lista. En cada repuesto pendiente tienes dos botones:

- **Devolvió**: escribe cuánto devolvió. Vuelve al stock del mismo almacén.
- **Lo usó**: se registra una **venta** con lo que usó. Puedes cambiar el precio y elegir:
  - **Contado** (con la forma de pago): necesitas tu **caja abierta**;
  - **A crédito**: necesitas un **cliente registrado** y la fecha en que debe pagar.

También puedes cerrar todo de una vez con **Devolvió todo** o **Usó todo (vender)**. Puedes cerrar por partes, por ejemplo: de 4 bujías devolvió 2 y usó 2.

> La venta de lo prestado **no vuelve a descontar** el stock, porque ya salió al prestarlo. Si después anulas esa venta, el repuesto vuelve al stock como en cualquier anulación.

Si lo usó un mecánico del taller, elige en la venta el cliente al que se le cobra, o deja **Cliente general**.

## No olvidarse

- La lista muestra arriba los **pendientes**, los **vencidos** y el **valor** de lo que está afuera.
- Los vencidos salen en **rojo**, con un número en el menú y un aviso en el **Inicio**.
- Con el botón de **WhatsApp** le mandas al mecánico un recordatorio con la lista de lo que tiene.

## Preguntas frecuentes

**¿Dónde veo el movimiento en el kardex?**
Al prestar aparece una salida con la referencia **PRES-00001** (el código del préstamo); al devolver, una entrada con la misma referencia.

**Quiero cobrar al contado y me dice que abra la caja.**
El dinero entra a tu caja: ábrela con **Abrir caja** y vuelve a intentarlo.

**¿Puedo prestar algo que no tiene stock?**
No. El sistema solo presta lo que hay en el almacén elegido.
