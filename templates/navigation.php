<?php
/**
 * Menú de la cuenta (sustituye myaccount/navigation.php de WooCommerce): la marca con el nombre del cliente y las
 * pestañas por grupos, con su icono. Conserva las clases de WooCommerce (nav.woocommerce-MyAccount-navigation y
 * li.woocommerce-MyAccount-navigation-link--{pestaña}, con is-active) y sus dos ganchos.
 *
 * @package Mi_Portal
 */

defined('ABSPATH') || exit;

do_action('woocommerce_before_account_navigation');

VF_Front_Kit::acct_nav(Mi_Portal_Menu::nav());

do_action('woocommerce_after_account_navigation');
