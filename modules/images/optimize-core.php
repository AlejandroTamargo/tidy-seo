<?php
/**
 * Imágenes · núcleo de «Optimizar»: la lógica que no necesita WordPress.
 *
 * Aquí solo hay cálculos sobre datos (qué se toca, qué calidad, qué URL
 * va a cuál, cómo se reparten las tandas, qué ruta de un ZIP es segura),
 * para poder probarlos en consola con tests/run.php. Lo que lee o escribe
 * archivos y base de datos está en optimize.php y backup.php.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* Extensiones de imagen que el módulo reconoce en rutas y ZIP. */
function seos_img_extensiones() {
	return array( 'jpg', 'jpeg', 'png', 'webp', 'gif' );
}

/* ¿Qué hacer con una imagen? 'convertir' (JPG y PNG pasan a WebP),
 * 'recomprimir' (un WebP que pasa del peso o del lado máximo) o 'no'
 * (GIF, que puede estar animado, SVG, otros formatos y los WebP que ya
 * cumplen: recomprimirlos perdería calidad sin ganar nada). */
function seos_img_debe_tocar( $mime, $bytes, $w, $h, $set ) {
	if ( $mime === 'image/jpeg' || $mime === 'image/png' ) return 'convertir';
	if ( $mime === 'image/webp' ) {
		$pesada = (int) $bytes > (int) $set['kb_aviso'] * 1024;
		$grande = max( (int) $w, (int) $h ) > (int) $set['max_px'];
		return ( $pesada || $grande ) ? 'recomprimir' : 'no';
	}
	return 'no';
}

/* Busca la versión WebP más ligera que cumpla el peso máximo.
 *
 * $codificar( int $calidad, int $lado, bool $sin_perdida ) devuelve
 * [ 'ruta' => archivo temporal, 'bytes' => int ] o null si no puede (p. ej.
 * el servidor no sabe hacer WebP sin pérdida).
 *
 * $p: calidad, calidad_min, kb_max, lado (lado mayor actual), lado_max,
 * lado_min, png (bool), bytes_original y, opcional, fija (bool: codificar
 * una sola vez con «calidad», para la vista estilo Squoosh).
 *
 * Orden: PNG sin pérdida primero (logos y capturas con texto); después la
 * calidad de 5 en 5 hasta la mínima; si aun así no llega, el lado mayor
 * un 15 % menos cada vez, sin bajar de lado_min.
 *
 * Devuelve ruta, bytes, calidad, lado, sin_perdida, llega, mejora (pesa
 * menos que el original) y descartes (temporales que hay que borrar), o
 * null si no se pudo codificar nada. */
function seos_img_buscar_calidad( $codificar, $p ) {
	$limite   = (int) $p['kb_max'] * 1024;
	$lado_max = (int) $p['lado_max'];
	$lado     = (int) $p['lado'] > 0 ? min( (int) $p['lado'], $lado_max ) : $lado_max;
	$lado_min = (int) $p['lado_min'];
	$calidad  = (int) $p['calidad'];
	$cal_min  = min( $calidad, (int) $p['calidad_min'] );
	$rutas    = array();
	$mejor    = null;

	$probar = function ( $q, $l, $sp ) use ( $codificar, &$rutas, &$mejor ) {
		$r = $codificar( $q, $l, $sp );
		if ( ! is_array( $r ) || empty( $r['ruta'] ) ) return null;
		$r = array_merge( $r, array( 'calidad' => $q, 'lado' => $l, 'sin_perdida' => (bool) $sp ) );
		$rutas[] = $r['ruta'];
		if ( $mejor === null || $r['bytes'] < $mejor['bytes'] ) $mejor = $r;
		return $r;
	};
	$cumple = function ( $r ) use ( $limite ) {
		return $r !== null && (int) $r['bytes'] <= $limite;
	};

	$elegido = null;
	if ( ! empty( $p['fija'] ) ) {
		$elegido = $probar( $calidad, $lado, false );
	} else {
		if ( ! empty( $p['png'] ) ) {
			$r = $probar( 100, $lado, true );
			if ( $cumple( $r ) && $r['bytes'] < (int) $p['bytes_original'] ) $elegido = $r;
		}
		if ( $elegido === null ) {
			$ultima = null;
			for ( $q = $calidad; $q >= $cal_min; $q -= 5 ) {
				$ultima = $q;
				$r = $probar( $q, $lado, false );
				if ( $cumple( $r ) ) { $elegido = $r; break; }
			}
			/* Los pasos de 5 pueden saltarse la mínima (82 → … → 62): se prueba también. */
			if ( $elegido === null && $ultima !== $cal_min ) {
				$r = $probar( $cal_min, $lado, false );
				if ( $cumple( $r ) ) $elegido = $r;
			}
			while ( $elegido === null && $lado > $lado_min ) {
				$lado = max( $lado_min, (int) floor( $lado * 0.85 ) );
				$r = $probar( $cal_min, $lado, false );
				if ( $cumple( $r ) ) $elegido = $r;
			}
		}
		if ( $elegido === null ) $elegido = $mejor;
	}
	if ( $elegido === null ) return null;

	$elegido['llega']     = $cumple( $elegido );
	$elegido['mejora']    = (int) $elegido['bytes'] < (int) $p['bytes_original'];
	$elegido['descartes'] = array_values( array_diff( $rutas, array( $elegido['ruta'] ) ) );
	return $elegido;
}

/* «foto-scaled.jpg» → «foto.webp», «foto-300x200.jpg» → «foto-300x200.webp». */
function seos_img_nombre_webp( $archivo ) {
	$nombre = pathinfo( (string) $archivo, PATHINFO_FILENAME );
	return preg_replace( '/-scaled$/', '', $nombre ) . '.webp';
}

/* Qué ruta vieja pasa a cuál nueva, desde la raíz de la web
 * («/wp-content/uploads/2024/05/foto.jpg»), para que sirva igual con
 * http, https o sin dominio. El principal viejo («-scaled» incluido) y el
 * original guardado aparte van al principal nuevo; cada tamaño, a su
 * tamaño nuevo, o al principal si ya no existe. Incluye la forma con
 * %20 y demás si el nombre lleva espacios o tildes. */
function seos_img_mapa_rutas( $base_path, $meta_viejo, $meta_nuevo ) {
	$base = rtrim( (string) $base_path, '/' );
	$ruta = function ( $dir, $archivo ) use ( $base ) {
		return $base . '/' . ( $dir !== '' ? $dir . '/' : '' ) . $archivo;
	};
	$dir_de = function ( $file ) {
		$d = dirname( (string) $file );
		return ( $d === '.' || $d === '/' ) ? '' : $d;
	};
	$dir_v = $dir_de( $meta_viejo['file'] ?? '' );
	$dir_n = $dir_de( $meta_nuevo['file'] ?? '' );
	$nuevo = $ruta( $dir_n, basename( (string) ( $meta_nuevo['file'] ?? '' ) ) );

	$mapa = array();
	$mapa[ $ruta( $dir_v, basename( (string) ( $meta_viejo['file'] ?? '' ) ) ) ] = $nuevo;
	if ( ! empty( $meta_viejo['original_image'] ) ) $mapa[ $ruta( $dir_v, $meta_viejo['original_image'] ) ] = $nuevo;
	foreach ( (array) ( $meta_viejo['sizes'] ?? array() ) as $k => $s ) {
		if ( empty( $s['file'] ) ) continue;
		$destino = ! empty( $meta_nuevo['sizes'][ $k ]['file'] ) ? $ruta( $dir_n, $meta_nuevo['sizes'][ $k ]['file'] ) : $nuevo;
		$mapa[ $ruta( $dir_v, $s['file'] ) ] = $destino;
	}

	$codificar = function ( $r ) {
		return implode( '/', array_map( 'rawurlencode', explode( '/', $r ) ) );
	};
	foreach ( $mapa as $viejo => $nuevo_r ) {
		if ( $viejo === $nuevo_r ) { unset( $mapa[ $viejo ] ); continue; }
		$cv = $codificar( $viejo );
		if ( $cv !== $viejo && ! isset( $mapa[ $cv ] ) ) $mapa[ $cv ] = $codificar( $nuevo_r );
		/* La que deja esc_url: espacios en %20 y tildes tal cual. */
		$ce = str_replace( ' ', '%20', $viejo );
		if ( $ce !== $viejo && ! isset( $mapa[ $ce ] ) ) $mapa[ $ce ] = str_replace( ' ', '%20', $nuevo_r );
	}
	return $mapa;
}

/* Trozos de texto para buscar en la base de datos las filas que pueden
 * llevar alguna ruta del mapa (LIKE '%trozo%'): carpeta y nombre base sin
 * extensión, «-scaled» ni «-300x200», en forma normal y con las barras
 * escapadas del JSON. Las filas que salen se comprueban luego una a una. */
function seos_img_patrones( $mapa, $base_path ) {
	$base   = rtrim( (string) $base_path, '/' ) . '/';
	$troncos = array();
	foreach ( array_keys( $mapa ) as $k ) {
		$rel = strpos( $k, $base ) === 0 ? substr( $k, strlen( $base ) ) : ltrim( $k, '/' );
		$dir = dirname( $rel );
		$t   = preg_replace( '/-(scaled|\d+x\d+)$/', '', pathinfo( $rel, PATHINFO_FILENAME ) );
		$troncos[] = ( $dir === '.' ? '' : $dir . '/' ) . $t;
	}
	$out = array();
	foreach ( array_unique( $troncos ) as $t ) {
		$out[] = $t;
		$e = str_replace( '/', '\/', $t );
		if ( $e !== $t ) $out[] = $e;
		$j = seos_img_json_forma( $t );
		if ( $j !== '' ) $out[] = $j;
	}
	return array_values( array_unique( $out ) );
}

/* Los pares del mapa que llevan 301: sin las formas con %20, que el
 * servidor decodifica antes de llegar a la tabla. */
function seos_img_pares_redirect( $mapa ) {
	$pares = array();
	foreach ( $mapa as $viejo => $nuevo ) {
		$plano = rawurldecode( $viejo );
		if ( $plano !== $viejo && isset( $mapa[ $plano ] ) ) continue;
		$pares[ $viejo ] = $nuevo;
	}
	return $pares;
}

/* ¿Es un valor serializado por PHP? (como is_serialized de WordPress, sin depender de él) */
function seos_img_es_serializado( $v ) {
	if ( ! is_string( $v ) ) return false;
	$v = trim( $v );
	if ( $v === 'N;' ) return true;
	if ( strlen( $v ) < 4 || $v[1] !== ':' || strpos( 'aOCsidb', $v[0] ) === false ) return false;
	$fin = substr( $v, -1 );
	return $fin === ';' || $fin === '}';
}

/* ¿Hay algún objeto dentro? (los objetos no se reescriben: sus clases
 * pueden no estar cargadas y se romperían al volver a serializarlos) */
function seos_img_tiene_objeto( $v ) {
	if ( is_object( $v ) ) return true;
	if ( is_array( $v ) ) {
		foreach ( $v as $x ) if ( seos_img_tiene_objeto( $x ) ) return true;
	}
	return false;
}

/* Cambia las rutas del mapa dentro de un valor de la base de datos.
 * Cubre texto normal, JSON con las barras escapadas («\/») y datos
 * serializados (se deserializan, se cambian y se vuelven a serializar,
 * para que las longitudes cuadren). Un serializado con objetos dentro no
 * se toca: se avisa con el tercer valor si contenía alguna ruta.
 * Devuelve [ valor nuevo, ¿cambió?, ¿objeto omitido? ]. */
function seos_img_reemplazar_valor( $valor, $mapa ) {
	if ( ! is_string( $valor ) || $valor === '' || ! $mapa ) return array( $valor, false, false );

	if ( seos_img_es_serializado( $valor ) ) {
		$datos = @unserialize( trim( $valor ), array( 'allowed_classes' => false ) ); // phpcs:ignore -- un valor roto se trata como texto
		if ( $datos !== false || trim( $valor ) === 'b:0;' ) {
			if ( seos_img_tiene_objeto( $datos ) ) {
				return array( $valor, false, seos_img_contiene_ruta( $valor, $mapa ) );
			}
			list( $nuevos, $cambiado, $objeto ) = seos_img_reemplazar_datos( $datos, $mapa );
			return $cambiado ? array( serialize( $nuevos ), true, $objeto ) : array( $valor, false, $objeto );
		}
	}

	$nuevo = strtr( strtr( $valor, $mapa ), seos_img_mapa_escapado( $mapa ) );
	return array( $nuevo, $nuevo !== $valor, false );
}

/* Recorre un array deserializado cambiando sus textos. */
function seos_img_reemplazar_datos( $datos, $mapa ) {
	if ( is_string( $datos ) ) return seos_img_reemplazar_valor( $datos, $mapa );
	if ( ! is_array( $datos ) ) return array( $datos, false, false );
	$cambiado = false;
	$objeto   = false;
	foreach ( $datos as $k => $x ) {
		list( $n, $c, $o ) = seos_img_reemplazar_datos( $x, $mapa );
		if ( $c ) { $datos[ $k ] = $n; $cambiado = true; }
		if ( $o ) $objeto = true;
	}
	return array( $datos, $cambiado, $objeto );
}

/* ¿Aparece alguna ruta vieja del mapa (normal o escapada) en el texto? */
function seos_img_contiene_ruta( $texto, $mapa ) {
	foreach ( array_merge( array_keys( $mapa ), array_keys( seos_img_mapa_escapado( $mapa ) ) ) as $k ) {
		if ( strpos( $texto, (string) $k ) !== false ) return true;
	}
	return false;
}

/* Reparte las imágenes en tandas cuyo ZIP no pase del límite de subida
 * (para poder volver a subirlo) ni de $max imágenes. $pesos: [ id => bytes
 * de todos sus archivos ]. Una imagen que sola pasa del límite va aparte. */
function seos_img_tandas( $pesos, $limite, $max = 100 ) {
	$tandas = array();
	$actual = array();
	$suma   = 0;
	foreach ( $pesos as $id => $bytes ) {
		$bytes = (int) $bytes;
		if ( $bytes > $limite ) {
			if ( $actual ) $tandas[] = $actual;
			$tandas[] = array( (int) $id );
			$actual   = array();
			$suma     = 0;
			continue;
		}
		if ( $actual && ( $suma + $bytes > $limite || count( $actual ) >= $max ) ) {
			$tandas[] = $actual;
			$actual   = array();
			$suma     = 0;
		}
		$actual[] = (int) $id;
		$suma    += $bytes;
	}
	if ( $actual ) $tandas[] = $actual;
	return $tandas;
}

/* «64M» → bytes. Sin límite («0», «-1» o vacío) → PHP_INT_MAX. */
function seos_img_bytes_ini( $v ) {
	$v = strtolower( trim( (string) $v ) );
	$n = (int) $v;
	if ( $n <= 0 ) return PHP_INT_MAX;
	$unidad = substr( $v, -1 );
	if ( $unidad === 'g' ) $n *= 1073741824;
	elseif ( $unidad === 'm' ) $n *= 1048576;
	elseif ( $unidad === 'k' ) $n *= 1024;
	return $n;
}

/* Ruta de una entrada de un ZIP de copia dentro de la carpeta de uploads,
 * o null si intenta salir de ella o no es una imagen (un ZIP manipulado
 * no puede escribir nada fuera de uploads ni nada que no sea imagen). */
function seos_img_ruta_segura( $entrada, $base ) {
	$entrada = (string) $entrada;
	if ( $entrada === '' || strpos( $entrada, "\0" ) !== false || strpos( $entrada, '\\' ) !== false ) return null;
	if ( $entrada[0] === '/' || preg_match( '/^[a-zA-Z]:/', $entrada ) ) return null;
	foreach ( explode( '/', $entrada ) as $seg ) {
		if ( $seg === '' || $seg === '.' || $seg === '..' ) return null;
	}
	if ( ! in_array( strtolower( pathinfo( $entrada, PATHINFO_EXTENSION ) ), seos_img_extensiones(), true ) ) return null;
	return rtrim( (string) $base, '/' ) . '/' . $entrada;
}

/* Si la petición es de una imagen dentro de uploads, su ruta decodificada
 * y sin query («/wp-content/uploads/2024/05/mi foto.jpg»); si no, null. */
function seos_img_ruta_imagen( $uri, $base_path ) {
	$ruta = parse_url( (string) $uri, PHP_URL_PATH );
	if ( ! is_string( $ruta ) ) return null;
	$ruta = rawurldecode( $ruta );
	if ( strpos( $ruta, rtrim( (string) $base_path, '/' ) . '/' ) !== 0 ) return null;
	if ( ! in_array( strtolower( pathinfo( $ruta, PATHINFO_EXTENSION ) ), seos_img_extensiones(), true ) ) return null;
	return $ruta;
}

/* Qué dice la respuesta a la URL vieja con su archivo apartado. Una 301
 * nuestra (X-Redirect-By: Tidy SEO): la redirección llega. 200 o 404:
 * responde el servidor sin pasar por WordPress, así que la 301 nunca
 * llegaría. Cualquier otra cosa (una 301 de http a https o de otro plugin,
 * un inicio de sesión, un proxy, un error) no prueba nada: no se sabe. */
function seos_img_veredicto_301( $codigo, $redirigido_por = '' ) {
	$codigo = (int) $codigo;
	if ( $codigo === 301 && trim( (string) $redirigido_por ) === 'Tidy SEO' ) return 'ok';
	if ( $codigo === 200 || $codigo === 404 ) return 'no';
	return 'desconocido';
}

/* Con qué URL y qué archivo se prueba la 301: el primer par cuyo archivo
 * viejo se va a borrar (está entre los viejos y no entre los creados). Se
 * aparta ese mismo archivo, no el principal: en un WebP recomprimido en su
 * sitio el principal no cambia de nombre y no está en el mapa.
 * Devuelve [ ruta desde la raíz de la web, archivo ] o null. */
function seos_img_par_a_comprobar( $pares, $base_path, $basedir, $viejos, $creados ) {
	$base   = rtrim( (string) $base_path, '/' ) . '/';
	$dir    = rtrim( str_replace( '\\', '/', (string) $basedir ), '/' ) . '/';
	$norm   = function ( $a ) { return str_replace( '\\', '/', (string) $a ); };
	$viejos = array_map( $norm, (array) $viejos );
	$creados = array_map( $norm, (array) $creados );
	foreach ( array_keys( (array) $pares ) as $ruta ) {
		if ( strpos( $ruta, $base ) !== 0 ) continue;
		$archivo = $dir . substr( $ruta, strlen( $base ) );
		if ( in_array( $archivo, $viejos, true ) && ! in_array( $archivo, $creados, true ) ) return array( $ruta, $archivo );
	}
	return null;
}

/* Una ruta tal como queda dentro de un JSON de json_encode sin opciones:
 * barras «\/» y lo que no es ASCII como «ñ». '' si no se puede. */
function seos_img_json_forma( $s ) {
	$j = json_encode( (string) $s );
	return is_string( $j ) ? substr( $j, 1, -1 ) : '';
}

/* Las formas con barras escapadas en que puede aparecer cada par del mapa
 * dentro de un JSON: «\/» con el texto tal cual y, si lleva tildes,
 * también con «ñ». */
function seos_img_mapa_escapado( $mapa ) {
	$out = array();
	foreach ( $mapa as $k => $v ) {
		$out[ str_replace( '/', '\/', $k ) ] = str_replace( '/', '\/', $v );
		$jk = seos_img_json_forma( $k );
		$jv = seos_img_json_forma( $v );
		if ( $jk !== '' && $jv !== '' && ! isset( $out[ $jk ] ) ) $out[ $jk ] = $jv;
	}
	return $out;
}

/* Los navegadores guardan una 301 sin fecha de caducidad. Con un día como
 * mucho, si se restaura una copia nadie se queda pidiendo para siempre un
 * WebP que ya no existe. A Google no le cambia nada. */
function seos_img_cabecera_cache_301() {
	return 'Cache-Control: public, max-age=86400';
}

/* Qué hacer con una imagen de una copia al restaurarla. '' : su último
 * cambio es de esta copia, se restaura. 'sin_cambio': no se cambió en esta
 * tanda (nunca se tocó, o se omitió y sigue con la marca de la anterior).
 * 'otra': después se cambió en otra tanda, que hay que restaurar antes.
 * $anterior es la tanda que tenía al hacer la copia (null en copias viejas). */
function seos_img_motivo_restaurar( $ultima, $tanda, $anterior ) {
	$ultima = (string) $ultima;
	if ( $ultima === (string) $tanda ) return '';
	if ( $ultima === '' ) return 'sin_cambio';
	if ( $anterior !== null && $ultima === (string) $anterior ) return 'sin_cambio';
	return 'otra';
}
