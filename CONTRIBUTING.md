# Cómo contribuir a Tidy SEO

Gracias por querer mejorar Tidy SEO. Cualquiera puede avisar de un fallo, pedir una mejora o proponer cambios de código. Esta guía explica cómo hacerlo para que llegue a buen puerto.

## Avisar de un fallo

Abre un [issue](../../issues/new/choose) con la plantilla «Fallo». Lo que más ayuda:

- Versión de Tidy SEO, de WordPress y de PHP.
- Qué módulos tienes encendidos y de qué plugin SEO vienes, si importaste datos.
- Pasos para reproducirlo, qué esperabas y qué pasó.
- La URL afectada (si es pública) y lo que muestra el botón «SEO» de la barra de admin en esa página.

Antes de abrirlo, busca si ya hay uno igual. Si es un fallo de seguridad, **no abras un issue público**: escribe a través del formulario de contacto de [alejandrotamargo.com](https://alejandrotamargo.com/).

## Pedir una mejora

Usa la plantilla «Mejora». Cuenta el problema que quieres resolver antes que la solución: así es más fácil encontrar la que encaja con el resto del plugin. Si es algo grande (un módulo nuevo, un cambio en cómo se guardan los datos), mejor hablarlo en un issue antes de escribir código.

## Proponer cambios de código (pull requests)

1. Haz un *fork* del repositorio y crea una rama a partir de `main` con un nombre que diga lo que hace (`arreglo-sitemap-paginacion`, `mejora-redirecciones-csv`).
2. Haz el cambio. Un pull request, un tema: si arreglas dos cosas sin relación, abre dos.
3. Pruébalo en una web WordPress de pruebas, nunca en producción.
4. Abre el pull request contra `main` y rellena la plantilla.

Todos los pull requests los revisa el mantenedor antes de entrar. Puede que pida cambios o que alguno no encaje con la idea del plugin; si es así, se explica por qué.

### Reglas del código

- **PHP 7.4 o superior y WordPress 6.0 o superior.** Nada que rompa en esas versiones (por ejemplo, sin `match`, sin tipos unión ni `readonly`).
- Funciones planas con prefijo `seos_`, constantes `SEOS_` y clases `SEOS_`. Las opciones, metadatos y tablas usan también `seos_`. No lo cambies: es lo que permite pasar de SEO Suite a Tidy SEO y volver sin perder datos.
- Cada módulo vive en su carpeta de `modules/` y **solo se carga si está activo**. Un módulo apagado no puede añadir ni una consulta, ni un hook, ni un archivo CSS o JS. La única excepción son las 301 de las imágenes pasadas a WebP (`modules/images/servir-301.php`): sin ellas, las URLs viejas darían 404.
- Lo caro (recorrer todo el sitemap, pedir páginas por HTTP, reindexar) va por WP-Cron o por lotes, nunca en una petición normal de la web.
- Escapa todo lo que imprimas (`esc_html`, `esc_attr`, `esc_url`…), comprueba permisos (`current_user_can`) y nonces en cada acción del admin, y usa `$wpdb->prepare` en las consultas.
- Textos de la interfaz traducibles con el dominio `tidy-seo`: `__( 'Texto', 'tidy-seo' )`.
- Sin dependencias nuevas de Composer ni npm, y sin paso de compilación: PHP, CSS y JS tal cual.
- Si añades o cambias un filtro público, documéntalo en la tabla «Para desarrolladores de temas» del README.
- Sangría con tabuladores y estilo de WordPress, igual que el código que ya hay.

### Antes de enviar

```bash
# Que ningún archivo PHP tenga errores de sintaxis
find . -name "*.php" -print0 | xargs -0 -n1 php -l

# Las pruebas del núcleo (no necesitan WordPress)
php tests/run.php
```

Y prueba a mano lo que toque: activar y desactivar el plugin, encender y apagar el módulo afectado, y mirar el `<head>` de una página con el botón «SEO».

## Licencia

Al enviar un pull request aceptas que tu contribución se publique bajo la misma licencia del proyecto, la [GPL v2 o posterior](LICENSE).
