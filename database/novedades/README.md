# Novedades automáticas de Rodex

Cada archivo `AAAA-MM-DD-slug.php` de esta carpeta es una novedad de la campanita.
El nombre del archivo (sin `.php`) es su identificador único (slug).

Al subir el código, Rodex detecta los archivos nuevos solo (la primera vez que
alguien abre la web) y los guarda **programados para el día siguiente a las 09:00**.
No hay que ejecutar ningún SQL.

```php
<?php
return [
    'title'      => 'Nuevo: …',
    'kind'       => 'feature',        // feature | improvement | fix
    'version'    => null,             // opcional, ej. '2.4'
    'publish_at' => null,             // opcional: '2026-12-20 09:00' o 'now'; por defecto mañana 09:00
    'replaces'   => [],               // opcional: slugs de novedades que esta reemplaza (pasan a borrador)
    'body'       => <<<'TXT'
Texto en lenguaje simple. Un salto de línea por idea.
TXT,
];
```

- Si la novedad ya existe en la base (mismo slug), **no se toca**: lo que edites en
  Sistema → Novedades se respeta.
- Para corregir el texto ya publicado: Sistema → Novedades → Editar.
- Forzar la sincronización: `php artisan novedades:sync`.
