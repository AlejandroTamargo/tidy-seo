<?php
/**
 * Plugin Name:       Tidy SEO
 * Plugin URI:        https://alejandrotamargo.com/
 * Description:       SEO por módulos: títulos y metas, sitemaps (con sitemaps propios), robots.txt, redirecciones con monitor de 404, schema, inspector y auditoría, y enlazado interno por palabra clave. Importa de Rank Math, Yoast SEO, All in One SEO, SEOPress, Redirection, Redirect Manager e Internal Linking Checker.
 * Version:           2.2.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Alejandro Tamargo
 * Author URI:        https://alejandrotamargo.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tidy-seo
 *
 * Copyright (C) 2026 Alejandro Tamargo
 *
 * This program is free software; you can redistribute it and/or modify it
 * under the terms of the GNU General Public License as published by the
 * Free Software Foundation; either version 2 of the License, or (at your
 * option) any later version. This program is distributed in the hope that
 * it will be useful, but WITHOUT ANY WARRANTY; without even the implied
 * warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License (LICENSE) for more details.
 *
 * ─────────────────────────────────────────────────────────────
 * Arquitectura (ver README.md):
 *   includes/   lo común: módulos, instalación, ayudas, admin, compatibilidad
 *   modules/    un directorio por módulo; solo se carga si está activo
 *
 * Funciones planas con prefijo seos_. Los módulos que vienen de Redirect
 * Manager y de Internal Linking Checker conservan su forma, renombrada a
 * seos_rdm_* y SEOS_ILC_* para poder convivir con los plugins originales
 * durante la migración sin chocar.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/* Tidy SEO y SEO Suite (el plugin del que nace) comparten funciones y
 * datos (prefijo seos_): si el otro ya está cargado, este no carga y lo
 * avisa. Así activar los dos a la vez no tumba la web, y se puede pasar
 * de uno a otro sin perder nada. */
if ( defined( 'SEOS_VERSION' ) ) {
	add_action( 'admin_notices', function () {
		if ( ! current_user_can( 'activate_plugins' ) ) return;
		echo '<div class="notice notice-error"><p>' . esc_html( sprintf( __( 'Tidy SEO no se ha cargado porque %s ya está activo. Desactiva uno de los dos: comparten los datos, así que no pierdes nada.', 'tidy-seo' ), defined( 'SEOS_EDICION' ) ? SEOS_EDICION : 'SEO Suite' ) ) . '</p></div>';
	} );
	return;
}

define( 'SEOS_VERSION',  '2.2.2' );
define( 'SEOS_EDICION',  'Tidy SEO' );
define( 'SEOS_FILE',     __FILE__ );
define( 'SEOS_DIR',      plugin_dir_path( __FILE__ ) );
define( 'SEOS_URL',      plugin_dir_url( __FILE__ ) );
define( 'SEOS_BASENAME', plugin_basename( __FILE__ ) );

require_once SEOS_DIR . 'includes/helpers.php';
require_once SEOS_DIR . 'includes/modules.php';
require_once SEOS_DIR . 'includes/install.php';
require_once SEOS_DIR . 'includes/compat.php';
require_once SEOS_DIR . 'includes/keywords.php';

if ( is_admin() ) {
	require_once SEOS_DIR . 'includes/admin.php';
}

register_activation_hook( __FILE__,   'seos_activate' );
register_deactivation_hook( __FILE__, 'seos_deactivate' );

/* Los módulos se cargan pronto, para que puedan enganchar init, query_vars
 * y template_redirect como cualquier plugin. */
add_action( 'plugins_loaded', 'seos_load_modules', 5 );

add_filter( 'plugin_action_links_' . SEOS_BASENAME, function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=seo-suite' ) ) . '">' . esc_html__( 'Módulos', 'tidy-seo' ) . '</a>' );
	return $links;
} );
