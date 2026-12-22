# Optimizar imágenes: WebP, peso máximo y copia en ZIP

Diseño acordado con Alejandro el 22-12-2026. Amplía el módulo **Imágenes** de Tidy SEO (`modules/images/`), que hoy solo revisa: peso, dimensiones, formato, alt, nombre y GPS de cada imagen de la biblioteca.

## Para qué

Que las fotos de la web pesen poco sin pasarlas una a una por Squoosh antes de subirlas. El módulo pasa de avisar a actuar: convierte a WebP, recomprime hasta un peso máximo y lo hace solo al subir. Todo cambio sobre imágenes que ya están publicadas deja antes una copia en el ordenador del usuario, que se puede volver a subir para dejarlo todo como estaba.

## Qué hace

### 1. Al subir una imagen (automático)

Si la opción «Optimizar al subir» está encendida (lo está por defecto) y el servidor sabe generar WebP:

1. Si mide más que el ancho máximo (`max_px`, ya existe, 2560 px por defecto) en su lado mayor, la reduce a esa medida.
2. La guarda como WebP con la calidad por defecto (82). Las rotaciones del EXIF se aplican antes, y los metadatos (GPS incluido) no pasan al WebP.
3. Si pesa más que el peso máximo, baja la calidad de 5 en 5 hasta la calidad mínima (60). Si sigue sin llegar, reduce las dimensiones un 15 % cada vez, sin bajar de 1200 px de lado mayor. Si ni así llega, se queda con el resultado más ligero y la imagen sale en la lista marcada como «No llega al peso máximo».
4. WordPress genera los tamaños recortados a partir del WebP, así que todos salen en WebP. Como la imagen ya no supera el umbral, WordPress no crea la copia «-scaled» ni guarda el original aparte.

Se aplica a JPG, PNG y WebP. Las PNG con transparencia se convierten igual, porque WebP la conserva. **No** se tocan GIF (pueden estar animados), SVG ni otros formatos.

**Cuándo no se toca una imagen** (al subir, en tandas y en la vista Squoosh):

- Un WebP que ya está por debajo del peso máximo y del ancho máximo se deja como está. Recomprimirlo perdería calidad sin ganar nada.
- Si el resultado no pesa menos que el original, se queda el original y la imagen sale como **«Omitida: ya estaba bien comprimida»**. Pasa con JPG ya muy optimizados o con PNG pequeños.
- **PNG** (logos, capturas con texto): primero se prueba WebP sin pérdida. Si así cumple el peso máximo y pesa menos que el original, se usa ese. Si no, se siguen los pasos de calidad con pérdida como con cualquier foto.

Al subir no hay ZIP: el original lo tiene quien lo sube, y la imagen aún no está en ninguna página.

### 2. Imágenes que ya están en la biblioteca (por tandas, nunca automático)

Pestaña nueva **Optimizar** en *Tidy SEO → Imágenes*, junto a «Biblioteca» y «En las páginas».

- Arriba, el resumen: «38 imágenes pasan de 200 KB · 112 siguen en JPG o PNG», y cuánto ocupan.
- Dos filtros que se pueden combinar: **Pasan del peso máximo** (marcado por defecto) y **Siguen en JPG o PNG**.
- Lista con casilla por imagen (miniatura, nombre, peso, formato y dimensiones), con «Seleccionar todas».
- Botón **Compactar seleccionadas**. El proceso:
  1. **Copia.** El plugin parte la selección en tandas y genera en el servidor el ZIP de la primera tanda. El navegador lo descarga. El botón para seguir no se activa hasta que el usuario ha pulsado «Descargar copia» y ha marcado «Tengo la copia guardada en mi ordenador». El ZIP temporal se borra del servidor después.
  2. **Conversión.** Una imagen por petición AJAX, con barra de progreso. Así el hosting no corta por tiempo y un fallo afecta solo a una imagen.
  3. **Siguiente tanda.** Vuelve al paso 1 con un ZIP nuevo.
  4. **Resumen.** Cuánto pesaban, cuánto pesan («de 24 MB a 5 MB»), qué imágenes no han llegado al peso máximo, cuáles han fallado y por qué, y los avisos de referencias que no se han podido cambiar (ver más abajo).

**Tamaño de cada tanda.** El ZIP de una tanda no pasa del 90 % del límite de subida del servidor (el menor entre `upload_max_filesize` y `post_max_size`) ni de 100 imágenes. Así, cualquier copia que el plugin entregue se puede volver a subir en el mismo servidor. Una imagen que sola ya supere ese límite va en una tanda propia, y se avisa de que esa copia quizá no se pueda volver a subir.

### 3. Vista estilo Squoosh (una imagen)

Botón **Optimizar** en cada fila de la pestaña «Biblioteca» y de «Optimizar». Abre un panel con:

- La imagen antes y después, superpuestas, con una barra que se arrastra para comparar, y zoom al 100 %.
- Un control de calidad (de 40 a 95) y otro de ancho máximo.
- El peso actual, el peso resultante y el porcentaje que se ahorra, que se actualizan al mover los controles.
- **Aplicar**: misma secuencia que una tanda de una sola imagen, con ZIP obligatorio antes.

La vista previa la genera el servidor con el mismo código que la conversión real, para que lo que se ve sea exactamente lo que se guarda. Cada cambio de control lanza una petición tras una pausa de unos 400 ms. Las vistas previas son archivos temporales en una carpeta propia dentro de uploads, con nombre aleatorio, y un cron los borra cuando tienen más de una hora.

### 4. Qué cambia cuando se convierte una imagen publicada

**Si la imagen ya es WebP** (por ejemplo, porque se convirtió antes y ahora se recomprime con otro peso máximo), se recomprime **en el sitio**: mismos nombres de archivo, se reescriben el principal y sus tamaños, y se actualizan los metadatos. No cambia ninguna URL, así que se saltan los pasos 3, 4 y 5. Tiene igualmente su ZIP antes, y se restaura igual.

Para una imagen JPG o PNG, en este orden, para que un fallo a mitad no deje nada roto:

1. **Archivos nuevos.** Genera el WebP principal y sus tamaños recortados con nombres nuevos (`foto.jpg` → `foto.webp`, `foto-300x200.jpg` → `foto-300x200.webp`). Si el nombre ya existe, usa el sufijo único de WordPress.
2. **La imagen en WordPress.** Actualiza `_wp_attached_file`, `_wp_attachment_metadata` (archivo, tamaños, `mime-type`, quita `original_image`) y `post_mime_type`. El `guid` no se toca, como hace WordPress.
3. **Referencias.** Cambia cada URL vieja (principal, «-scaled», original y cada tamaño) por la nueva equivalente en:
   - `post_content` y `post_excerpt` de todos los tipos de contenido, menos las revisiones;
   - `postmeta`. Si el valor está serializado, se deserializa, se reemplaza de forma recursiva y se vuelve a serializar. También se cubren las URLs con las barras escapadas (`\/`) que guardan como JSON algunos maquetadores.

   No se tocan las opciones (`wp_options`) ni el código del tema. Si una URL vieja aparece en `wp_options`, el resumen lo avisa con el nombre de la opción.
4. **Redirecciones.** Guarda una 301 por cada URL vieja hacia la nueva en una tabla propia del módulo de imágenes (ver abajo), con el id de la imagen y el id de tanda.
5. **Archivos viejos.** Solo al final, borra los archivos viejos y vuelve a analizar la imagen (`seos_img_analyze`). Guarda en la imagen el id de la tanda que la cambió por última vez (`_seos_img_tanda`).

Si falla un paso anterior al 5, se deshace lo hecho para esa imagen, se conservan los archivos viejos y la imagen sale en el resumen como fallida.

**Las 301 de imágenes van aparte, no en el módulo de redirecciones.** Hay dos motivos:

- El router de redirecciones carga todas las redirecciones activas en cada página sin caché y las recorre en PHP. Con una 301 por tamaño de cada imagen (de 8 a 15 por foto) se sumarían miles de filas a cada carga de página.
- Ignora a propósito todo lo que está bajo `/wp-content`.

Por eso las 301 de imágenes viven en una tabla propia, `{prefix}seos_img_redirects`, con estos campos: `source` (ruta, con índice único), `target`, `attachment_id` y `tanda`. Las sirve un gancho propio del módulo de imágenes al principio de la carga de WordPress, que solo consulta la tabla cuando la ruta pedida está dentro de la carpeta de uploads y tiene extensión de imagen. Una sola consulta por índice. En el resto de páginas el coste es una comparación de texto. Además, un archivo que existe lo sirve el servidor sin llegar a WordPress, así que solo llegan aquí las imágenes que no existen.

- **Sin cadenas.** Cuando se crea una 301 hacia una URL nueva, cualquier 301 de la tabla que apuntara a la URL vieja pasa a apuntar a la nueva.
- **Visibilidad.** La pestaña «Optimizar» muestra cuántas 301 de imágenes hay. No salen en la lista ni en la exportación del módulo de redirecciones.
- **Independencia.** No depende de que el módulo de redirecciones esté encendido.

**Comprobación del servidor.** En algunos servidores, sobre todo nginx, una imagen que no existe se responde con un 404 sin pasar por WordPress, y la 301 no llegaría nunca. Antes de borrar los archivos viejos de la primera imagen de cada tanda, el plugin pide la URL vieja desde el propio servidor sin seguir redirecciones. Antes de esa petición, renombra temporalmente el archivo viejo, porque si existe el servidor lo sirve directamente. Si no recibe una 301:

- la tanda se detiene y explica por qué;
- se ofrece seguir en modo **«Conservar los archivos viejos»**: se hace todo menos el paso 5, así que las URLs viejas siguen sirviendo el JPG y no se ahorra espacio en disco, pero la web carga los WebP.

Si la comprobación no se puede hacer, porque el hosting bloquea las peticiones a sí mismo, se avisa y se pregunta lo mismo.

### 5. La copia (ZIP) y la vuelta atrás

**Qué lleva el ZIP**, uno por tanda, generado con `ZipArchive`:

- `imagenes/…`: cada archivo original de la tanda (principal, «-scaled», original aparte y todos los tamaños), con su ruta relativa a la carpeta de uploads.
- `manifiesto.json`: la URL de la web, la versión del plugin, la fecha, el id de tanda y, para cada imagen, su id, `_wp_attached_file`, `_wp_attachment_metadata` y `post_mime_type` de antes, y la lista de archivos.

Nombre del archivo: `tidy-seo-copia-imagenes-<dominio>-<fecha>-<id de tanda>.zip`.

**Restaurar.** Sección «Restaurar una copia» al pie de la pestaña «Optimizar»: se sube el ZIP y el plugin muestra qué va a deshacer antes de hacerlo. Al confirmar:

1. Comprueba que el manifiesto existe y se puede leer. Si la URL de la web no coincide, avisa y pide confirmación expresa.
2. Para cada imagen del manifiesto que siga existiendo **y cuya última tanda (`_seos_img_tanda`) sea la de este ZIP**. Si la imagen se ha vuelto a cambiar después, se salta y el resumen dice que hay que restaurar primero el ZIP más reciente de esa imagen. Así se deshace en orden, sin dejar 301 hacia archivos que ya no existen.
   - Vuelve a poner sus archivos originales en su sitio. Solo extrae rutas dentro de la carpeta de uploads y con extensión de imagen; cualquier otra entrada del ZIP se ignora.
   - Restaura sus metadatos y su tipo.
   - Cambia las URLs nuevas por las viejas en los mismos sitios del punto 4.3. El mapa entre URLs viejas y nuevas se calcula con el manifiesto y los metadatos actuales, así que no hace falta guardar un registro aparte en el servidor.
   - Borra los archivos WebP de esa imagen y vuelve a analizarla.
3. Borra de `{prefix}seos_img_redirects` las 301 de esa tanda para las imágenes restauradas. Las 301 de tandas anteriores que se reapuntaron a los WebP vuelven a apuntar a la URL original restaurada.
4. Resume lo restaurado y lo que se ha saltado: imágenes borradas de la biblioteca desde entonces, o archivos que faltaban en el ZIP.

Si después de convertir se insertó el WebP en una entrada nueva, la restauración también la cambia al JPG, que vuelve a existir, así que no queda nada roto.

## Ajustes

En la configuración actual del módulo (`seos_img`):

| Ajuste | Por defecto | Notas |
|---|---|---|
| Peso máximo (KB) | 200 | Es el actual `kb_aviso` con otra etiqueta: el aviso «Pesada» y el objetivo de compactar usan el mismo número. Se conserva el valor de quien ya lo tuviera guardado; el nuevo valor por defecto (antes 300) solo afecta a quien nunca lo cambió. |
| Ancho máximo (px) | 2560 | `max_px`, ya existe. |
| Calidad | 82 | Nuevo. |
| Calidad mínima | 60 | Nuevo. Por debajo no se baja para llegar al peso. |
| Optimizar al subir | Sí | Nuevo. |

`kb_error` sigue como está.

## Requisitos y comprobación del servidor

- La pestaña «Optimizar» muestra arriba qué puede hacer el servidor: si `wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) )` da verdadero, con qué editor (Imagick o GD), si existe `ZipArchive` y el límite de subida.
- Sin soporte WebP: la optimización al subir no actúa, y la pestaña explica que hay que pedir al hosting Imagick o GD con WebP. Nada falla en silencio.
- Sin `ZipArchive`: no se puede convertir nada ya publicado, porque sin copia no hay cambios. Se explica igual.

## Objetivos

- Ninguna foto nueva pasa del peso máximo sin que el usuario haga nada.
- Compactar la biblioteca existente en tandas, con una copia descargada antes de cada tanda.
- Afinar una foto concreta viendo el antes y el después.
- Volver atrás subiendo el ZIP, sin pasos a mano.

## Fuera de esta versión

- AVIF.
- Pasar PNG con transparencia a JPG.
- Imágenes que no están en la biblioteca de medios (las del tema, las de CSS).
- Guardar copias de los originales en el servidor.
- Servicios externos o claves de API, y codificar en el navegador (WASM).
- `<picture>` o servir WebP a escondidas manteniendo la URL `.jpg`.
- Purgar cachés o CDN.

## Lo que no puede pasar

- Que una imagen ya publicada cambie sin que exista antes su copia descargada.
- Que una imagen quede sin archivo o con una referencia rota a mitad de proceso.
- Que el ZIP no se pueda volver a subir en el mismo servidor (salvo una imagen que sola supere el límite, avisado).
- Cargar algo nuevo en el front. Lo único que corre fuera del admin es el gancho de las 301 de imágenes: una comparación de texto en cada petición, y una consulta por índice solo en las peticiones de imágenes que no existen.
- Peticiones largas que el hosting corte: todo por tandas, una imagen por petición.

## Reglas del proyecto que aplican

- PHP 7.4 y WordPress 6.0. Funciones con prefijo `seos_img_`, textos con `__( …, 'tidy-seo' )`, sangría con tabuladores.
- Todo lo que cambia imágenes ya publicadas o restaura una copia exige `manage_options` y nonce. La optimización al subir se aplica a cualquiera que pueda subir archivos.
- Salida escapada y `$wpdb->prepare` en las consultas.
- La tabla de módulos del README se actualiza con lo nuevo.
- La tabla `seos_img_redirects` se crea con `dbDelta` al encender el módulo y se repara sola si falta, como las demás tablas del plugin.
- `uninstall.php` borra las opciones nuevas, la tabla de 301 de imágenes, la carpeta de temporales y el cron.

## Decisiones de diseño tomadas por Claude (no pedidas por Alejandro)

- Valores por defecto: peso máximo 200 KB, calidad 82, calidad mínima 60 y suelo de 1200 px al reducir dimensiones.
- Las 301 de imágenes van en una tabla propia, no en el módulo de redirecciones, para no cargar cada página con miles de filas.
- Un WebP se recomprime en el sitio. Si convertir no aligera la imagen, se deja la original.
- Las PNG prueban primero WebP sin pérdida.
- Solo se restaura una imagen con el ZIP de su última tanda.
- El tamaño de las tandas se ajusta al límite de subida del servidor.
- Modo «Conservar los archivos viejos» cuando el servidor no deja llegar las 301.

## Decisiones que se dejan a quien lo construya

- Reparto en archivos dentro de `modules/images/` (por ejemplo `optimize.php`, `optimize-admin.php`, `backup.php` y sus assets).
- El gancho exacto para convertir al subir (`wp_handle_upload` o equivalente), siempre que ocurra antes de que WordPress genere los tamaños.
- Cómo buscar las referencias sin recorrer la base de datos entera por cada imagen (por ejemplo, un `LIKE` por el nombre base del archivo para elegir las filas candidatas).
- El aspecto del panel estilo Squoosh, siguiendo los estilos de `assets/admin.css`.

## Cómo se comprueba

- `php -l` sin errores en todos los archivos PHP.
- En un WordPress de pruebas:
  - subir un JPG grande y un PNG con transparencia;
  - compactar una tanda con imágenes usadas en entradas, en la imagen destacada y en un postmeta serializado;
  - comprobar que las URLs viejas devuelven 301;
  - restaurar el ZIP y comprobar que todo vuelve: archivos, metadatos, contenido y redirecciones borradas;
  - probar con el módulo de redirecciones apagado y con un servidor sin soporte WebP.
