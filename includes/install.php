<?php
/**
 * Activar / desactivar el plugin.
 *
 * Al activar: opciones por defecto y la activación de cada módulo
 * encendido (tablas, cron). Al desactivar: se quitan los cron de los
 * módulos, nunca datos. El borrado está en uninstall.php.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function seos_activate() {
	add_option( 'seos_version', SEOS_VERSION );
	if ( get_option( 'seos_modules', null ) === null ) {
		update_option( 'seos_modules', seos_active_modules() );
	}
	$reg = seos_modules_registry();
	foreach ( seos_active_modules() as $id ) {
		seos_load_module_file( $id );
		if ( ! empty( $reg[ $id ]['activate'] ) && function_exists( $reg[ $id ]['activate'] ) ) {
			call_user_func( $reg[ $id ]['activate'] );
		}
	}
	update_option( 'seos_flush_rewrite', 1 );
}

function seos_deactivate() {
	$reg = seos_modules_registry();
	foreach ( seos_active_modules() as $id ) {
		if ( empty( $reg[ $id ]['deactivate'] ) ) continue;
		seos_load_module_file( $id );
		if ( function_exists( $reg[ $id ]['deactivate'] ) ) call_user_func( $reg[ $id ]['deactivate'] );
	}
	flush_rewrite_rules( false );
}

/* Las reglas de reescritura se regeneran en la siguiente petición, cuando
 * los módulos ya han registrado las suyas. Hacerlo dentro de la
 * activación las regeneraría sin ellas. */
add_action( 'init', function () {
	if ( get_option( 'seos_flush_rewrite' ) ) {
		delete_option( 'seos_flush_rewrite' );
		flush_rewrite_rules( false );
	}
}, 99 );

/* Actualizaciones del plugin: si cambia la versión, se vuelve a pasar por
 * la activación (dbDelta es idempotente). */
add_action( 'plugins_loaded', function () {
	if ( get_option( 'seos_version' ) !== SEOS_VERSION ) {
		seos_activate();
		update_option( 'seos_version', SEOS_VERSION );
	}
}, 6 );
