# Tidy SEO

Plugin SEO para WordPress hecho de **módulos** que se encienden y se apagan por separado. Un módulo apagado no carga ni una línea.

Está pensado para dos cosas que los plugins SEO grandes hacen mal:

- **Una sola fuente por página.** Título, descripción, canonical y robots se deciden una vez y se imprimen una vez, y siempre se puede ver de dónde sale cada valor.
- **Abierto a los temas.** Las rutas propias de un tema (reescrituras, páginas virtuales) declaran sus datos SEO y su sitemap con filtros documentados, en vez de pelearse con el plugin.

## Módulos

| Módulo | Qué hace |
|---|---|
| **Títulos y metas** (siempre activo) | Título, meta description, canonical, robots, Open Graph y Twitter. Plantillas por tipo de contenido con variables (las mismas que Rank Math), caja del editor con vista previa y contador de píxeles, y palabras clave por página con aviso si dos páginas comparten la misma. |
| **Sitemaps** | `sitemap_index.xml` con las mismas URLs que Rank Math. Saca solo lo que lleva noindex, redirige o tiene un canonical a otra URL. **Sitemaps propios**: crea los que quieras con nombre y elige a mano sus URLs entre las páginas que la auditoría encuentra fuera de todo sitemap. Los sitemaps que añade el tema o un plugin se pueden quitar del índice. |
| **robots.txt** | Editor del robots.txt virtual con comprobaciones (CSS o JS bloqueados, falta la línea del sitemap, un archivo físico que lo tapa). |
| **Redirecciones y 404** | 301, 302, 307, 308 y 410, con comodines y regex, registro de 404 y redirección automática al cambiar un slug. |
| **Schema** | Lee cada página como la ve Google, reconoce sus bloques JSON-LD (los imprima el tema o un plugin), los valida y deja editarlos, desactivarlos o añadir otros sin tocar el tema. |
| **Inspector y auditoría** | Botón «SEO» en la barra de admin con lo que decide el plugin y lo que recibe Google en cada página. Auditoría periódica de todo el sitemap: noindex o redirecciones dentro, canonical a otra URL, etiquetas duplicadas, títulos repetidos, enlaces internos rotos o que redirigen, páginas indexables fuera del sitemap… |
| **Imágenes** | Peso, dimensiones, formato, alt y ubicación GPS de cada imagen de la biblioteca, y las imágenes de cada página sin alt o sin medidas. **Optimizar**: al subir, cada foto se reduce al lado máximo y pasa a WebP, bajando la calidad hasta el peso máximo que elijas. Las que ya están publicadas se compactan todas seguidas: primero se descargan solos los ZIP con los originales (varios, para que cada uno quepa en el límite de subida), confirmas una vez que los tienes y el plugin las convierte, cambia las URLs en el contenido y crea una 301 de cada URL vieja. Si algo no te convence, subes su ZIP y todo vuelve a estar como antes. Vista estilo Squoosh para afinar una foto viendo el antes y el después. |
| **Imagen del blog** | Plantillas para la imagen de cada post: subes el diseño sin texto (SVG, PNG, JPG o WebP), colocas encima capas de texto e imagen arrastrándolas en un editor visual y en cada post solo cambias lo que dicen y qué imagen llevan (de una biblioteca de recursos propia). La imagen se genera en el navegador, se guarda en Medios y puede quedar como imagen destacada. Las plantillas se exportan e importan entre webs. |
| **Enlazado interno** | Enlaces por **palabra clave**: si un texto menciona la palabra clave de otra página, propone enlazar esa mención exacta, y avisa si dos páginas comparten palabra clave. Opcional: sugerencias por parecido de contenido (TF-IDF). |

## Requisitos

- WordPress 6.0 o superior
- PHP 7.4 o superior (con `mbstring`, `dom` y `openssl`)
- Para optimizar imágenes: Imagick o GD con soporte WebP, y `ZipArchive` para las copias. La pestaña **Imágenes → Optimizar** dice si tu servidor los tiene; sin ellos no se convierte nada.

## Instalación

1. Copia la carpeta `tidy-seo` en `wp-content/plugins/`.
2. Actívalo en **Plugins**.
3. En **Tidy SEO → Módulos**, enciende los que quieras.
4. Si vienes de Rank Math, Yoast SEO, All in One SEO, SEOPress, Redirection, Redirect Manager o Internal Linking Checker: **Tidy SEO → Herramientas → Importar**. Los importadores leen la base de datos directamente y nunca borran nada del origen.

Mientras Rank Math siga activo, Tidy SEO queda en espera y no imprime nada en el `<head>`. Cuando todo esté importado y revisado, usa «Tomar el control» o desactiva Rank Math.

## Para desarrolladores de temas

| Filtro | Para qué |
|---|---|
| `seos/data` | Declarar el título, la descripción, el canonical o el robots de la petición actual (rutas propias, páginas virtuales). Lo que devuelva gana a todo lo demás. |
| `seos/sitemap/providers` | Añadir un sitemap propio: `[ 'clave' => callable ]`, y el callable devuelve `[ [ 'loc' => …, 'lastmod' => … ], … ]`. Sale como `clave-sitemap.xml`. |
| `seos/vars` | Añadir variables a las plantillas de título y descripción. |
| `seos/resolved` | Retocar el resultado final del resolver. |
| `seos/schema/rules` | Añadir o cambiar los campos que el validador de schema exige por tipo. |
| `seos/modules` | Registrar módulos propios. |

```php
// Una ruta del tema declara su SEO:
add_filter( 'seos/data', function ( $d ) {
	if ( get_query_var( 'mi_ruta' ) ) {
		$d['title']     = 'Título de la página';
		$d['desc']      = 'Descripción de la página.';
		$d['canonical'] = home_url( '/mi-ruta/' );
	}
	return $d;
} );

// Y sus URLs al sitemap:
add_filter( 'seos/sitemap/providers', function ( $p ) {
	$p['mis-rutas'] = function () {
		return array(
			array( 'loc' => home_url( '/mi-ruta/' ), 'lastmod' => '2026-01-01' ),
		);
	};
	return $p;
} );
```

Por compatibilidad, también se aplican los filtros `rank_math/*` que use el tema, como `rank_math/frontend/title` o `rank_math/sitemap/entry`.

## Datos y desinstalación

Los datos se guardan en opciones y metadatos con prefijo `seos_` y en tablas propias (`{prefix}seos_*`). Desactivar el plugin no borra nada. **Borrarlo** desde Plugins elimina todos sus datos, salvo que definas en `wp-config.php`:

```php
define( 'SEOS_KEEP_DATA', true );
```

### Imágenes optimizadas

Cuando una imagen pasa a WebP, su JPG o PNG se borra del servidor: al subirla nunca llega a guardarse, y en las ya publicadas se borra al final de la conversión, después de que hayas descargado los ZIP de copia. Esos ZIP son la única copia de los originales: guárdalos todos. Si el plugin no consigue comprobar que las redirecciones funcionan en tu servidor, te ofrece conservar los archivos viejos.

Las 301 de las URLs viejas a sus WebP se guardan en la tabla `{prefix}seos_img_redirects` y las sirve el plugin, también con el módulo Imágenes apagado. Si desactivas el plugin, dejan de servirse y esas URLs dan 404 (al borrarlo, además, se borra la tabla). Las referencias del contenido ya apuntan a los WebP, así que solo afecta a enlaces de fuera de la web y a Google mientras no haya vuelto a rastrear.

### ¿Por qué `seos_`?

Tidy SEO nace de SEO Suite, y conserva su prefijo interno (`seos_`) y su formato de datos. Una web con SEO Suite puede pasar a Tidy SEO, o volver, sin perder nada. Los dos no pueden estar activos a la vez: si uno ya está cargado, el otro no carga y lo avisa.

## Contribuir

Los fallos y las ideas van en [Issues](../../issues), y los cambios de código, en pull requests. Antes de enviar uno, lee [CONTRIBUTING.md](CONTRIBUTING.md).

## Licencia

Copyright (C) 2026 Alejandro Tamargo.

Tidy SEO es software libre: puedes redistribuirlo y modificarlo bajo los términos de la Licencia Pública General de GNU, publicada por la Free Software Foundation, en su versión 2 o (a tu elección) cualquier versión posterior. Se distribuye con la esperanza de que sea útil, pero **sin ninguna garantía**. El texto completo está en [LICENSE](LICENSE).
