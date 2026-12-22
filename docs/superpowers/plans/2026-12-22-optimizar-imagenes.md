# Optimizar imágenes: plan de construcción

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Objetivo:** ampliar el módulo Imágenes de Tidy SEO con estas piezas:
- conversión a WebP al subir;
- compactación por tandas con copia ZIP obligatoria;
- 301 propias para las URLs viejas;
- vista estilo Squoosh;
- restauración desde el ZIP.

**Arquitectura:**
- La lógica que no necesita WordPress va en `modules/images/optimize-core.php`: búsqueda de calidad, mapa de URLs, reemplazo serializado, reparto en tandas y rutas seguras. Se prueba con PHP de consola, sin WordPress.
- Lo que sí lo necesita va en tres archivos: `optimize.php` (codificar, convertir, subir, 301), `backup.php` (ZIP y restaurar) y `optimize-admin.php` (pestaña, AJAX y panel), con su JS y CSS.
- La integración se prueba en WordPress Playground.

**Tecnología:** PHP 7.4+, WordPress 6.0+, `WP_Image_Editor` (Imagick o GD), `ZipArchive`, JS sin dependencias.

**Diseño:** `docs/superpowers/specs/2026-12-22-optimizar-imagenes-design.md`. Quien ejecute el plan lee los dos.

## Restricciones globales

- PHP 7.4: nada de `match`, tipos unión, `readonly`, `str_contains` ni argumentos con nombre.
- Funciones `seos_img_*`. Textos con `__( '…', 'tidy-seo' )`. Sangría con tabuladores. Comentarios en español.
- Lo que cambia imágenes ya publicadas o restaura exige `manage_options` y el nonce `seos_img`. La conversión al subir se aplica a quien pueda subir archivos.
- Salida escapada y `$wpdb->prepare` en todas las consultas con datos.
- Valores por defecto:
  - `kb_aviso` (etiqueta «Peso máximo»): 200;
  - `calidad`: 82;
  - `calidad_min`: 60;
  - `auto_subida`: 1;
  - `max_px`: 2560;
  - suelo de dimensiones: 1200 px;
  - pasos: 5 puntos de calidad y 15 % de dimensiones.
- Tandas: como mucho el 90 % del menor entre `upload_max_filesize` y `post_max_size`, y como mucho 100 imágenes.
- Una imagen por petición AJAX.
- Formatos que se tocan: `image/jpeg`, `image/png` e `image/webp`. Nunca GIF ni SVG.
- `php -l` limpio en cada archivo tocado. PHP de pruebas: `/c/laragon/bin/php/php-8.3.28-Win32-vs16-x64/php.exe` (en adelante `$PHP`).
- Los commits son locales: no se hace `git push`.

## Puntos de revisión

1. **Nombres de archivo con espacios, tildes o mayúsculas.** El contenido puede llevar la URL codificada (`foto%201.jpg`) o sin codificar. Las dos formas se cambian. La prueba está en la tarea 3.
2. **Variantes de una misma URL.** La misma imagen referenciada con `http`, con `https`, sin dominio (`/wp-content/uploads/…`) o con barras escapadas (`\/`). Todas se cambian, porque el mapa va por ruta y no por URL absoluta. La prueba está en la tarea 3.
3. **Postmeta serializado.** Si lleva objetos, no se toca y se avisa. Si lleva arrays, se reescribe con las longitudes correctas. La prueba está en la tarea 3.
4. **Dos imágenes que acabarían con el mismo nombre.** `foto.jpg` y `foto.png` en la misma carpeta darían las dos `foto.webp`. La segunda recibe un sufijo y ninguna pisa a la otra. La comprobación de integración está en la tarea 10.
5. **ZIP de otra web, manipulado o de una tanda a medias.** Las rutas fuera de uploads se ignoran. Las imágenes de la tanda que no llegaron a cambiarse se saltan con el motivo «no se cambió en esta tanda», no como error. Las pruebas están en las tareas 6 y 7.

---

### Tarea 1: arnés de pruebas y ajustes nuevos

**Archivos:**
- Crear: `tests/run.php`, `tests/bootstrap.php`, `tests/images/test-ajustes.php`
- Modificar: `modules/images/images.php:22-25` (`seos_img_settings`), `modules/images/admin.php:85-96` (guardar ajustes) y el formulario de ajustes en `seos_img_tab_biblioteca()`
- Modificar: `.gitattributes` (añadir `/tests export-ignore`)

**Interfaces:**
- Produce `t( string $nombre, callable $fn ): void` y `igual( $esperado, $real, string $msg = '' ): void`, que lanza una excepción si no coinciden. `$PHP tests/run.php` ejecuta todos los `tests/**/test-*.php`, imprime `OK`/`FALLA` por prueba y sale con código 1 si alguna falla.
- `tests/bootstrap.php` define `ABSPATH` y unos pocos sustitutos: `__`, `esc_html__`, `get_option` (lee un array global `$GLOBALS['seos_test_options']`), `wp_parse_url`, `wp_basename` y `trailingslashit`. Nada más: el núcleo no debe necesitar WordPress.
- `seos_img_settings(): array` devuelve además `calidad` (82), `calidad_min` (60) y `auto_subida` (1). El valor por defecto de `kb_aviso` pasa a 200.

- [ ] **Paso 1: escribir la prueba que falla.** En `test-ajustes.php`:
  - `t('ajustes por defecto')`: con la opción vacía, `seos_img_settings()` devuelve `kb_aviso` 200, `calidad` 82, `calidad_min` 60, `auto_subida` 1 y `max_px` 2560.
  - `t('conserva lo guardado')`: con `seos_img = ['kb_aviso' => 300]`, devuelve 300 y los demás por defecto.
- [ ] **Paso 2:** `$PHP tests/run.php` → debe salir `FALLA` en «ajustes por defecto» (`calidad` no existe).
- [ ] **Paso 3:** cambiar los valores por defecto en `seos_img_settings()`. El formulario guarda los campos nuevos:
  - `calidad` entre 40 y 95;
  - `calidad_min` entre 30 y `calidad`;
  - `auto_subida` como casilla.

  La etiqueta de `kb_aviso` pasa a «Peso máximo (KB)». Para poder cargar `images.php` en las pruebas, las llamadas a `add_filter` y `add_action` de ese archivo necesitan sustitutos vacíos en el bootstrap.
- [ ] **Paso 4:** `$PHP tests/run.php` → todo `OK`. `$PHP -l` de los dos archivos tocados.
- [ ] **Paso 5:** commit `Imágenes: ajustes de calidad y arnés de pruebas`.

### Tarea 2: núcleo, qué se toca y búsqueda de calidad

**Archivos:**
- Crear: `modules/images/optimize-core.php` (lo requiere `images.php` arriba, siempre), `tests/images/test-calidad.php`

**Interfaces:**
- `seos_img_debe_tocar( string $mime, int $bytes, int $w, int $h, array $set ): string` devuelve:
  - `'convertir'` para JPG y PNG;
  - `'recomprimir'` para un WebP que pasa de `kb_aviso` KB o de `max_px` en su lado mayor;
  - `'no'` para el resto, incluido un WebP dentro de los límites.
- `seos_img_buscar_calidad( callable $codificar, array $p ): array`.
  - `$p`: `calidad`, `calidad_min`, `kb_max`, `lado` (lado mayor actual), `lado_max`, `lado_min` (1200), `png` (bool) y `bytes_original`.
  - `$codificar( int $calidad, int $lado, bool $sin_perdida )` devuelve `['ruta' => string, 'bytes' => int]`, o `null` si no puede (por ejemplo, sin soporte de WebP sin pérdida).
  - Devuelve `['ruta', 'bytes', 'calidad', 'lado', 'sin_perdida', 'llega' => bool, 'mejora' => bool, 'descartes' => string[]]`. `descartes` son las rutas temporales que el llamador debe borrar.

**Algoritmo** (el orden importa):
```
lado = min(lado, lado_max)
si png: r = codificar(100, lado, true); si r y r.bytes <= kb_max*1024 y r.bytes < bytes_original → elegido r
si no elegido:
  para q = calidad; q >= calidad_min; q -= 5: r = codificar(q, lado, false); guardar el más ligero; si r.bytes <= kb_max*1024 → parar
  mientras no llegue y lado > lado_min: lado = max(lado_min, floor(lado*0.85)); r = codificar(calidad_min, lado, false); guardar el más ligero; parar si llega
mejora = elegido.bytes < bytes_original; llega = elegido.bytes <= kb_max*1024
```

- [ ] **Paso 1: escribir las pruebas que fallan**, con un `$codificar` falso que calcula los bytes a partir de la calidad y el lado:
  - `t('webp dentro de límites no se toca')`: `igual('no', seos_img_debe_tocar('image/webp', 150*1024, 2000, 1000, $set))`.
  - `t('gif y svg nunca')`: `'no'` para `image/gif` y `image/svg+xml` aunque pesen 5 MB.
  - `t('jpg siempre se convierte')`: `'convertir'` para `image/jpeg` de 50 KB.
  - `t('baja calidad de 5 en 5 hasta llegar')`: el falso devuelve `bytes = q * 4000` para cualquier lado, con `kb_max` 300 (307200 bytes) y `calidad` 82. Con 82 da 328000 y con 77 da 308000, que no cumplen; con 72 da 288000, que sí. Se comprueba `igual(72, $r['calidad'])`, que `lado` no ha cambiado, que `llega` es true y que hubo exactamente 3 llamadas.
  - `t('si no llega, reduce lado con suelo 1200')`: un falso que nunca llega. `$r['lado']` acaba en 1200, `llega` es false y `descartes` contiene todas las rutas menos la elegida.
  - `t('png prueba primero sin pérdida')`: con `png` true y un falso cuya versión sin pérdida cumple, `sin_perdida` es true y solo hay una llamada.
  - `t('sin mejora se marca')`: si el resultado elegido pesa más que `bytes_original`, `mejora` es false.
- [ ] **Paso 2:** `$PHP tests/run.php` → `FALLA` (las funciones no existen).
- [ ] **Paso 3:** implementar las dos funciones en `optimize-core.php`.
- [ ] **Paso 4:** `$PHP tests/run.php` → `OK`. `$PHP -l optimize-core.php`.
- [ ] **Paso 5:** commit `Imágenes: núcleo de búsqueda de calidad`.

### Tarea 3: núcleo, mapa de URLs y reemplazo

**Archivos:**
- Modificar: `modules/images/optimize-core.php`
- Crear: `tests/images/test-reemplazo.php`

**Interfaces:**
- `seos_img_mapa_rutas( string $base_path, array $meta_viejo, array $meta_nuevo ): array`.
  - `$base_path` es la ruta de uploads vista desde la raíz de la web, por ejemplo `/wp-content/uploads`.
  - Devuelve `[ruta_vieja => ruta_nueva]`, cada una desde la raíz (`/wp-content/uploads/2024/05/foto.jpg`).
  - Correspondencias: el principal viejo (incluido «-scaled») va al principal nuevo; `original_image` va al principal nuevo; cada tamaño `k` va al tamaño `k` nuevo si existe y, si no, al principal nuevo.
  - Añade también la forma codificada con `rawurlencode` por segmento de cada clave si es distinta.
- `seos_img_reemplazar_valor( $valor, array $mapa ): array`.
  - Devuelve `[ $nuevo, bool $cambiado, bool $objeto_omitido ]`.
  - Cadenas: `strtr` con el mapa, y con el mapa en forma de barras escapadas (`/` → `\/`).
  - Cadena serializada: `unserialize( $v, ['allowed_classes' => false] )`, reemplazo recursivo en arrays y `serialize`. Si aparece un objeto (incluido `__PHP_Incomplete_Class`), devuelve el valor sin tocar con `$objeto_omitido` a true.

- [ ] **Paso 1: escribir las pruebas que fallan:**
  - `t('mapa principal, scaled, original y tamaños')`. Viejo: `2024/05/foto-scaled.jpg` con `original_image` `foto.jpg` y tamaños `thumbnail` → `foto-150x150.jpg` y `medium` → `foto-300x200.jpg`. Nuevo: `2024/05/foto.webp` con `thumbnail` → `foto-150x150.webp`. Esperado: `foto-scaled.jpg` y `foto.jpg` → `foto.webp`, `foto-150x150.jpg` → `foto-150x150.webp`, y `foto-300x200.jpg` → `foto.webp`.
  - `t('mapa incluye forma codificada')`: el archivo `2024/05/mi foto.jpg` da también la clave `/wp-content/uploads/2024/05/mi%20foto.jpg`.
  - `t('reemplaza http, https y relativa')`: en `<img src="http://a.com/wp-content/uploads/2024/05/foto.jpg"> <img src="/wp-content/uploads/2024/05/foto.jpg">` cambian las dos.
  - `t('no toca nombres parecidos')`: `…/2024/05/mifoto.jpg` queda igual.
  - `t('barras escapadas')`: `"url":"https:\/\/a.com\/wp-content\/uploads\/2024\/05\/foto.jpg"` cambia a `…foto.webp`.
  - `t('serializado con array')`: tras reemplazar, `serialize(['img' => '/wp-content/uploads/2024/05/foto.jpg'])` vuelve a deserializar y contiene `foto.webp`.
  - `t('serializado con objeto no se toca')`: un `O:8:"stdClass"…` con la ruta dentro devuelve el mismo valor y `$objeto_omitido` a true.
- [ ] **Paso 2:** `$PHP tests/run.php` → `FALLA`.
- [ ] **Paso 3:** implementar.
- [ ] **Paso 4:** `$PHP tests/run.php` → `OK`.
- [ ] **Paso 5:** commit `Imágenes: mapa de rutas y reemplazo seguro con datos serializados`.

### Tarea 4: núcleo, tandas, rutas seguras y rutas de imagen

**Archivos:**
- Modificar: `modules/images/optimize-core.php`
- Crear: `tests/images/test-tandas.php`

**Interfaces:**
- `seos_img_tandas( array $pesos, int $limite, int $max = 100 ): array`.
  - `$pesos` es `[id => bytes de todos sus archivos]`. Devuelve una lista de listas de ids.
  - Reparto voraz en el orden recibido. Una imagen con `bytes > $limite` va sola en su tanda.
- `seos_img_bytes_ini( string $v ): int` convierte `'64M'` a 67108864, `'1G'` a 1073741824 y `'0'` a `PHP_INT_MAX`.
- `seos_img_ruta_segura( string $entrada, string $base ): ?string`. Devuelve `$base . '/' . $entrada` normalizada, o `null` si:
  - la entrada empieza por `/` o por una letra de unidad, o contiene `..`, `\` o un byte nulo;
  - o su extensión (en minúsculas) no es `jpg`, `jpeg`, `png`, `webp` o `gif`.
- `seos_img_ruta_imagen( string $uri, string $base_path ): ?string`. Devuelve la ruta decodificada (`rawurldecode`, sin query) si empieza por `$base_path . '/'` y termina en una de esas extensiones, sin distinguir mayúsculas. Si no, `null`.

- [ ] **Paso 1: escribir las pruebas que fallan:**
  - `t('tandas respetan límite y máximo')`: `seos_img_tandas([1=>40,2=>40,3=>40], 100)` da `[[1,2],[3]]`; `seos_img_tandas(array_fill_keys(range(1,150),1), 1000)` da tandas de 100 y 50.
  - `t('imagen enorme va sola')`: `seos_img_tandas([1=>10,2=>500,3=>10], 100)` da `[[1],[2],[3]]`.
  - `t('bytes ini')`: los tres valores de arriba.
  - `t('zip slip')`: `null` para `../wp-config.php`, `/etc/passwd`, `2024/../../x.jpg`, `a\b.jpg`, `2024/05/x.php` y `C:/x.jpg`; ruta correcta para `2024/05/Foto.JPG`.
  - `t('ruta de imagen')`: `/wp-content/uploads/2024/05/mi%20foto.JPG?v=2` da `/wp-content/uploads/2024/05/mi foto.JPG`; `/blog/foto.jpg` da `null`; `/wp-content/uploads/x.php` da `null`.
- [ ] **Paso 2:** `$PHP tests/run.php` → `FALLA`.
- [ ] **Paso 3:** implementar.
- [ ] **Paso 4:** `$PHP tests/run.php` → `OK`. `$PHP -l`.
- [ ] **Paso 5:** commit `Imágenes: tandas, rutas seguras y rutas de imagen`.

### Tarea 5: codificar, conversión al subir, tabla de 301 y capacidades

**Archivos:**
- Crear: `modules/images/optimize.php` (lo requiere `images.php`)
- Modificar: `includes/modules.php` (al módulo `images` le añade `'activate' => 'seos_img_activate'`), `uninstall.php` (añade la tabla `seos_img_redirects` y el cron `seos_img_limpiar_tmp`)

**Interfaces:**
- Consume `seos_img_debe_tocar`, `seos_img_buscar_calidad` y `seos_img_ruta_imagen`.
- Produce:
  - `seos_img_capacidades(): array{webp:bool, editor:string, zip:bool, limite:int}`. `limite` es el 90 % del menor límite de subida, en bytes.
  - `seos_img_codificador( string $origen, string $dir_tmp ): callable`. Es el `$codificar` de la tarea 2 con `wp_get_image_editor`: `resize( $lado, $lado )` solo si el lado mayor supera `$lado`, `set_quality` y `save( $ruta, 'image/webp' )`. Para la versión sin pérdida: con GD, `imagewebp( $img, $ruta, 101 )` si existe `IMG_WEBP_LOSSLESS`; con Imagick, `setOption( 'webp:lossless', 'true' )`. Si no hay ninguno, devuelve `null`. Aplica la orientación EXIF (`maybe_exif_rotate`) y no conserva metadatos.
  - `seos_img_optimizar_archivo( string $ruta, string $mime, array $set, array $forzar = array() ): array`. Devuelve `['estado' => 'hecha'|'omitida'|'no_llega', 'ruta_tmp' => string, 'bytes_antes' => int, 'bytes_despues' => int, 'calidad' => int, 'lado' => int]`. `$forzar` admite `calidad` y `lado_max`, que vienen de la vista Squoosh; con `calidad` forzada se codifica una sola vez, sin búsqueda. Cuando el estado es `omitida`, no deja ningún temporal.
  - `seos_img_activate(): void` crea con `dbDelta` la tabla `{prefix}seos_img_redirects` (`id`, `source VARCHAR(500)` con índice único sobre 191 caracteres, `target VARCHAR(500)`, `attachment_id BIGINT`, `tanda VARCHAR(20)`, `created_at`) y programa cada hora `seos_img_limpiar_tmp`. La versión de la tabla va en la opción `seos_img_db`. En `admin_init`, si falta o no coincide, se vuelve a llamar.
  - `seos_img_redirect_guardar( string $source, string $target, int $att, string $tanda ): void` reapunta a `$target` las filas cuyo `target` es `$source` y hace upsert de `$source`.
  - Gancho en `init`, prioridad 1: si `seos_img_ruta_imagen( REQUEST_URI, ruta de uploads )` no es `null`, busca una fila por `source` y, si la hay, hace `wp_redirect( home_url( target ), 301 )` y `exit`.
  - Filtro `wp_handle_upload` (`seos_img_al_subir( array $u ): array`): si `auto_subida` está activo, `webp` es true y `seos_img_debe_tocar` no devuelve `'no'`, optimiza el archivo.
    - Si el estado no es `omitida`, sustituye el archivo por `nombre.webp` (con `wp_unique_filename`), borra el original subido y devuelve `file`, `url` y `type` nuevos.
    - Si es `no_llega`, deja la transitoria `seos_img_no_llega_{md5(ruta)}`. El filtro `wp_generate_attachment_metadata`, que ya existe, la convierte en el meta `_seos_img_no_llega` = 1 de la imagen y borra la transitoria.
  - En `images.php`: la regla nueva `'no_llega' => array( 'aviso', __( 'No llega al peso máximo', 'tidy-seo' ) )` en `seos_img_rules()`. `seos_img_analyze()` la añade cuando la imagen tiene `_seos_img_no_llega`. La conversión por tandas (tarea 6) pone o quita ese meta según el resultado.
  - `seos_img_tmp_dir(): string` es `uploads/tidy-seo-tmp`, con `index.php` vacío y un `.htaccess` con `Deny from all`. Lo usa también la tarea 6.

- [ ] **Paso 1:** `$PHP -l` de los archivos nuevos y tocados.
- [ ] **Paso 2: revisar el código a mano.** Necesita WordPress, así que la prueba real va en la tarea 10. Hay que comprobar que:
  - `seos_img_al_subir` sale sin tocar nada cuando `auto_subida` es 0;
  - el gancho de `init` no hace ninguna consulta cuando `seos_img_ruta_imagen` devuelve `null`.
- [ ] **Paso 3:** commit `Imágenes: WebP al subir, 301 propias y capacidades del servidor`.

### Tarea 6: ZIP de copia y conversión de una imagen publicada

**Archivos:**
- Crear: `modules/images/backup.php` (lo requiere `images.php` solo en el admin), `tests/images/test-conversion.php` (solo las partes puras)
- Modificar: `modules/images/optimize.php`

**Interfaces:**
- Consume la tarea 5 y `seos_img_mapa_rutas`, `seos_img_reemplazar_valor` y `seos_img_tandas`.
- Produce:
  - `seos_img_zip_crear( array $ids, string $tanda ): string|WP_Error`. Devuelve la ruta del ZIP en `seos_img_tmp_dir()`, con nombre aleatorio. Escribe la transitoria `seos_img_tanda_{tanda}` = `['ids' => $ids, 'descargada' => false, 'archivo' => ruta]` durante 12 h.
    - Contenido: `imagenes/<ruta relativa a uploads>` de cada archivo existente (principal, «-scaled», `original_image` y tamaños) y `manifiesto.json` con `{web, version, fecha, tanda, imagenes: [{id, attached_file, metadata, mime, archivos[]}]}`.
  - Acción `admin-post` `seos_img_zip` (con nonce, `manage_options` y `tanda`): envía el archivo con el nombre `tidy-seo-copia-imagenes-<dominio>-<Y-m-d>-<tanda>.zip`, lo borra, marca `descargada = true` y sale.
  - `seos_img_reemplazar_en_bd( array $mapa ): array{posts:int, meta:int, opciones:string[], objetos:int}`.
    - Busca las filas candidatas con `LIKE '%<nombre base sin extensión>%'` en `post_content`, `post_excerpt` (sin revisiones) y `postmeta.meta_value`, y aplica `seos_img_reemplazar_valor`.
    - En `wp_options` solo busca y devuelve los nombres.
    - Limpia la caché de los posts tocados con `clean_post_cache`.
  - `seos_img_comprobar_301( string $url_vieja, string $archivo_viejo ): string`. Renombra `$archivo_viejo` a `.seos-tmp`, hace `wp_remote_head( $url_vieja, ['redirection' => 0, 'timeout' => 8, 'sslverify' => false] )`, deshace el renombrado y devuelve `'ok'` (301), `'no'` (otro código) o `'desconocido'` (`WP_Error`).
  - `seos_img_convertir( int $id, string $tanda, array $o ): array`.
    - `$o`: `conservar_viejos` (bool), `comprobar` (bool) y `forzar` (array).
    - Devuelve `['estado' => 'hecha'|'omitida'|'no_llega'|'fallida', 'antes' => int, 'despues' => int, 'avisos' => string[], 'comprobacion' => 'ok'|'no'|'desconocido'|'']`.
    - **Si no se ha descargado la copia, se niega:** sin la transitoria de la tanda con el `id` dentro y `descargada` a true, devuelve `fallida` con el aviso «Falta la copia de esta tanda».
    - Pasos 1 a 5 del diseño, en ese orden. Si un paso anterior al 5 falla, se deshace: se restauran los metadatos, se borran los WebP nuevos y se invierte el mapa en la base de datos.
    - WebP → WebP: se recomprime en el sitio, sin mapa ni 301.
    - Con `comprobar` y una respuesta distinta de `'ok'`: se hace todo menos el paso 5 (equivale a conservar los viejos) y se devuelve `comprobacion` para que el JS se pare.
    - Al terminar: `update_post_meta( $id, '_seos_img_tanda', $tanda )` y `seos_img_analyze( $id )`.

- [ ] **Paso 1: escribir la prueba pura que falla.** `t('nombres nuevos de tamaños')`: añade y usa en `optimize-core.php` la función `seos_img_nombre_webp( string $archivo ): string`. Ejemplos: `foto-300x200.jpg` → `foto-300x200.webp`; `foto.JPEG` → `foto.webp`; `foto-scaled.jpg` → `foto.webp`.
- [ ] **Paso 2:** `$PHP tests/run.php` → `FALLA`.
- [ ] **Paso 3:** implementar `seos_img_nombre_webp`, después `backup.php` (crear el ZIP y servirlo) y después `seos_img_reemplazar_en_bd`, `seos_img_comprobar_301` y `seos_img_convertir`.
- [ ] **Paso 4:** `$PHP tests/run.php` → `OK`. `$PHP -l` de los tres archivos.
- [ ] **Paso 5:** commit `Imágenes: copia ZIP por tanda y conversión con 301 y vuelta atrás por imagen`.

### Tarea 7: restaurar desde el ZIP

**Archivos:**
- Modificar: `modules/images/backup.php`

**Interfaces:**
- Consume `seos_img_ruta_segura` y `seos_img_mapa_rutas`.
- Produce `seos_img_restaurar( string $zip, bool $aplicar, bool $forzar_dominio ): array{dominio_ok:bool, restauradas:int[], saltadas:array<int,string>, error:string}`.
  - Con `$aplicar = false` solo describe qué haría: es la vista previa.
  - Una imagen se salta con su motivo si:
    - ya no existe: «Ya no está en la biblioteca»;
    - su `_seos_img_tanda` está vacía o no coincide con la del manifiesto: «No se cambió en esta tanda» o «Se cambió después: restaura antes la copia más reciente»;
    - falta algún archivo suyo en el ZIP.
  - Para cada imagen restaurable:
    1. Calcula el mapa inverso con `seos_img_mapa_rutas( base, meta_actual, meta_manifiesto )`.
    2. Extrae sus archivos con `seos_img_ruta_segura`.
    3. Restaura `_wp_attached_file`, `_wp_attachment_metadata` y `post_mime_type`.
    4. Aplica `seos_img_reemplazar_en_bd( mapa inverso )`.
    5. Borra los WebP que ya no aparecen en los metadatos restaurados.
    6. Borra las filas de `seos_img_redirects` de esa imagen y esa tanda, y reapunta a la ruta original las filas cuyo `target` era un WebP de esa imagen.
    7. Borra `_seos_img_tanda` y vuelve a analizar la imagen.
  - Si `web` no coincide con `home_url()` y no llega `$forzar_dominio`, devuelve `dominio_ok = false` sin tocar nada.

- [ ] **Paso 1:** implementar. La lógica de rutas ya tiene pruebas en la tarea 4.
- [ ] **Paso 2:** `$PHP -l backup.php`.
- [ ] **Paso 3:** commit `Imágenes: restaurar una copia ZIP`.

### Tarea 8: pestaña «Optimizar», AJAX y flujo por tandas

**Archivos:**
- Crear: `modules/images/optimize-admin.php` (lo requiere `admin.php`), `modules/images/assets/optimize.js`, `modules/images/assets/optimize.css`
- Modificar: `modules/images/admin.php` (pestaña nueva `optimizar` en `seos_img_page()`, encolar los assets nuevos y añadir sus textos a `seosImg`)

**Interfaces:**
- Consume las tareas 5, 6 y 7.
- Acciones AJAX, todas con `check_ajax_referer( 'seos_img', 'nonce' )` y `manage_options`:
  - `seos_img_candidatas`: recibe `pesadas` y `formato` (0/1) y devuelve la lista (`id`, `miniatura`, `nombre`, `bytes`, `mime`, `w`, `h`) a partir de `_seos_img_bytes` y `_seos_img`.
  - `seos_img_preparar`: recibe `ids[]` y devuelve `tandas` (con `seos_img_tandas` y `seos_img_capacidades()['limite']`).
  - `seos_img_zip_tanda`: recibe `ids[]` y devuelve `tanda` y `url` de descarga. La URL es la de `admin-post` de la tarea 6, con nonce.
  - `seos_img_convertir_una`: recibe `id`, `tanda`, `comprobar`, `conservar` y `calidad`/`lado` opcionales, y devuelve el resultado de `seos_img_convertir`.
  - `seos_img_restaurar`: recibe un `zip` subido, más `aplicar` y `forzar`. La vista previa guarda el ZIP en el directorio temporal con un token y la confirmación lo usa.

**Pantalla** (textos exactos del diseño):
- Caja de capacidades.
- Resumen «N imágenes pasan de X KB · M siguen en JPG o PNG».
- Los dos filtros.
- Tabla con casillas y «Seleccionar todas», y el botón **Compactar seleccionadas**.
- Recuento de 301 de imágenes.
- Sección «Restaurar una copia».

**Flujo en JS, por cada tanda:**
1. Pide el ZIP y muestra «Descargar copia».
2. Activa la casilla «Tengo la copia guardada en mi ordenador» solo después de pulsar el enlace.
3. Con la casilla marcada, aparece «Seguir».
4. Convierte una imagen por petición, con barra de progreso. La primera de la tanda lleva `comprobar=1`.
5. Si `comprobacion` no es `ok`, se para y ofrece «Seguir conservando los archivos viejos», que pasa `conservar=1` al resto.

Al final muestra el resumen: peso antes y después, `no_llega`, `omitida`, `fallida` con su aviso, y `opciones` encontradas.

Sin WebP o sin `ZipArchive`, el botón queda deshabilitado con la explicación del diseño.

- [ ] **Paso 1:** implementar.
- [ ] **Paso 2:** `$PHP -l` de los PHP tocados, y `node --check modules/images/assets/optimize.js` sin salida.
- [ ] **Paso 3:** commit `Imágenes: pestaña Optimizar con tandas, copia obligatoria y restaurar`.

### Tarea 9: vista estilo Squoosh y documentación

**Archivos:**
- Modificar: `modules/images/optimize-admin.php`, `assets/optimize.js`, `assets/optimize.css`, `modules/images/admin.php` (botón «Optimizar» en cada fila de «Biblioteca»), `includes/modules.php` (descripción del módulo), `README.md` (fila «Imágenes» de la tabla de módulos)

**Interfaces:**
- AJAX `seos_img_previa`: recibe `id`, `calidad` (40 a 95) y `lado` y devuelve `url` del temporal, `bytes`, `bytes_antes` y `ahorro` (porcentaje). Usa `seos_img_optimizar_archivo( …, ['calidad' => …, 'lado_max' => …] )` y mueve el temporal a `seos_img_tmp_dir()` con un nombre aleatorio. Para que el navegador pueda verlo, la previa se sirve por `admin-ajax` (acción `seos_img_ver_previa`, con nonce), no desde la carpeta bloqueada.
- Cron `seos_img_limpiar_tmp`: borra del directorio temporal lo que tenga más de una hora.
- **Panel modal:**
  - imagen original y previa superpuestas, con un divisor arrastrable (`clip-path`);
  - botón de zoom al 100 %;
  - deslizadores de calidad y de ancho;
  - peso antes, después y ahorro;
  - petición tras 400 ms sin cambios.

  **Aplicar** abre el mismo flujo de tanda de la tarea 8 con un solo `id` y pasa `calidad`/`lado` a `seos_img_convertir_una`.

- [ ] **Paso 1:** implementar.
- [ ] **Paso 2:** `$PHP -l` y `node --check`.
- [ ] **Paso 3:** commit `Imágenes: vista estilo Squoosh y documentación`.

### Tarea 10: prueba de integración en WordPress Playground

**Archivos:** ninguno nuevo. Solo se corrige lo que salga.

- [ ] **Paso 1:** arrancar WordPress Playground con el plugin montado:
  ```
  npx @wp-playground/cli@latest server --mount="C:/Users/Tamargo/Documents/GitHub/Tidy SEO/tidy-seo:/wordpress/wp-content/plugins/tidy-seo" --login --port=9400
  ```
  Activar Tidy SEO desde Plugins y comprobar la caja de capacidades de la pestaña «Optimizar». Si el PHP de Playground no tiene WebP, se anota y se prueba el aviso «sin soporte».
- [ ] **Paso 2:** en el navegador integrado:
  1. Subir un JPG de más de 2560 px y más de 1 MB. Debe quedar `.webp`, por debajo de 200 KB o marcado «No llega», y sin copia «-scaled».
  2. Subir un PNG con transparencia. Debe salir en WebP y conservar la transparencia.
  3. Subir un GIF. No se toca.
  4. Desactivar «Optimizar al subir». Subir `foto.jpg` y `foto.png` con el mismo nombre base, ponerlas en una entrada, en la imagen destacada y en un postmeta serializado (por ejemplo con `update_post_meta` desde un snippet de Playground).
  5. Compactar las dos imágenes. Comprobar que el ZIP se descarga y que sin la casilla no se avanza.
  6. Comprobar que no hay choque de nombres (`foto.webp` y `foto-1.webp`), que la entrada y el postmeta usan los WebP y que la URL vieja devuelve 301 o, si Playground no deja llegar la petición, se ofrece «Conservar los archivos viejos».
  7. Restaurar el ZIP. Los JPG y PNG vuelven, las referencias se restauran y desaparecen las 301 de imágenes.
  8. Restaurar un ZIP con una ruta `../` añadida a mano. La entrada se ignora.
- [ ] **Paso 3:** corregir lo que falle, con `$PHP -l`, `$PHP tests/run.php` y un commit por arreglo.
- [ ] **Paso 4:** detener Playground.
