---
title: Análisis de precios
icon: bi-graph-up-arrow
summary: Compara tu precio con la competencia y lo que cobran tus proveedores; el sistema te sugiere un precio.
module: inventory
permissions: price-intel.view
routes: price-intel.*
---

## Para qué sirve

Responde dos preguntas: **¿estoy caro o barato frente a otras tiendas?** y **¿le compro al proveedor más barato?** Junta tres fuentes:

- **Competencia:** precios que viste o te contaron de otras tiendas.
- **Compras:** lo que realmente pagaste a cada proveedor (sale solo de tus compras).
- **Cotizaciones:** listas de precios de proveedores a los que aún no les compraste.

## Registrar un precio de la competencia

Lo más rápido es desde la **app**: **Inventario → Precios de mercado → Registrar precio**.

1. Elige el producto (o escanea su código).
2. Elige **Competencia** y la tienda. Si no existe, créala ahí mismo.
3. Escribe el precio: la app te dice al instante si estás más caro o más barato.
4. Si quieres, toma una foto de la etiqueta y guarda.

En la web también puedes usar **Mercado → Alertas de precio → Registrar precio**.

> Para una **cotización de proveedor**, elige **Proveedor** en lugar de Competencia.

## Leer el análisis

En la sección **Mercado** del menú verás:

- **Alertas:** productos que requieren atención.
  - **Estás caro:** tu precio supera en más de 10 % el promedio de la competencia.
  - **Podrías subir:** estás por debajo del más barato de la competencia.
  - **Margen apretado:** tu ganancia sobre el costo quedó por debajo del **margen mínimo**.
  - **Proveedor más barato:** otro proveedor te lo deja a menos de lo que pagas hoy.
- **Competencia:** mínimo, promedio y máximo de las tiendas (el último precio de cada una en los últimos 90 días) y tu posición en %.
- **Proveedores:** a quién le compraste por última vez, quién es el más barato y cuánto ahorrarías por unidad.

La ficha de cada producto también muestra un resumen en **Precios de mercado**.

## Precio sugerido

El sugerido busca el **promedio de la competencia**, pero **nunca** baja de tu costo más el **margen mínimo** (15 % si no lo cambias; se ajusta arriba a la derecha o en **Mercado → Configuración**). Se redondea como en el POS.

Presiona **Aplicar**, revisa el margen que te queda y confirma. El cambio queda en el **historial de precios** como «Análisis de precios».

> Si la competencia vende por debajo de tu costo más el margen, bajar el precio no es la salida: el sistema te dice qué costo necesitarías y si algún proveedor te lo ofrece.

## Configuración: limpiar registros antiguos

En **Mercado → Configuración** (lo ven quienes pueden aplicar precios) eliges cuánto tiempo guardar los precios registrados:

- **No borrar nada** (así viene de fábrica).
- **Más de 3, 4 o 6 meses, 1 año o 2 años:** una vez al día se borran solos los precios de la competencia y las cotizaciones de proveedores con fecha anterior a ese límite, junto con sus fotos.

Al elegir una opción ves cuántos registros se borrarían. Si no quieres esperar a la limpieza del día, usa **Limpiar ahora** (te pide confirmar; no se puede deshacer).

> Los comentarios, tareas y etiquetas del Tablero no se borran, y las tiendas de la competencia tampoco.

## Preguntas frecuentes

**No aparece un producto en el análisis.**
Solo aparecen los que tienen precios de competencia, compras con proveedor o cotizaciones.

**¿Cuenta un precio viejo de la competencia?**
Se usan los de los últimos 90 días, y de cada tienda solo el más reciente.

## Tablero de mercado

En **Mercado → Tablero** ves los precios de la competencia en una matriz. Arriba eliges qué va en las **filas** y qué en las **columnas**: productos, competidores o marcas. El botón **⇄** las intercambia.

- Cada celda muestra el precio más bajo de la tienda y tu posición: **rojo** si estás más caro, **verde** si estás más barato y **gris** si están parejos.
- Haz clic en una celda para abrir el panel lateral. Ahí puedes:
  - ver el historial de precios y sus fotos;
  - ponerle una **etiqueta** (Revisar, Oportunidad, Atención o Negociar);
  - dejar **comentarios** para tu equipo o crear **tareas** con casilla;
  - **registrar un precio** nuevo sin salir del tablero.
- La celda «producto × tienda» es la misma que «tienda × producto»: las notas se ven en las dos vistas.

> Para que el cruce **Producto × Marca** sea útil, al registrar un precio elige la **marca que ofrece la tienda**. Si no la eliges, se usa la marca de tu producto.
