<?php
t( 'ajustes por defecto', function () {
	$s = seos_img_settings();
	igual( 200, $s['kb_aviso'], 'kb_aviso' );
	igual( 82, $s['calidad'], 'calidad' );
	igual( 60, $s['calidad_min'], 'calidad_min' );
	igual( 1, $s['auto_subida'], 'auto_subida' );
	igual( 2560, $s['max_px'], 'max_px' );
} );

t( 'conserva lo guardado', function () {
	$GLOBALS['seos_test_options']['seos_img'] = array( 'kb_aviso' => 300 );
	$s = seos_img_settings();
	igual( 300, $s['kb_aviso'], 'kb_aviso' );
	igual( 82, $s['calidad'], 'calidad' );
} );
