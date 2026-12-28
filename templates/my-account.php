<?php
/**
 * Caja de la cuenta (sustituye myaccount/my-account.php de WooCommerce): el menú a un lado y, al otro, la cabecera de
 * la pantalla y el contenido de WooCommerce. La caja lleva solo las variables del 22MW Design Kit (vf-vars), sin su
 * escudo: el contenido de WooCommerce y de otros plugins conserva su HTML y su CSS, y lo viste assets/css/mi-portal.css.
 *
 * @package Mi_Portal
 */

defined('ABSPATH') || exit;

VF_Front_Kit::acct_start(['class' => 'mp-cuenta']);

/**
 * Menú de la cuenta.
 *
 * @since WooCommerce 2.6.0
 */
do_action('woocommerce_account_navigation');

VF_Front_Kit::acct_main_start();
VF_Front_Kit::acct_head(Mi_Portal_Menu::cabecera());
?>
<div class="woocommerce-MyAccount-content<?php echo Mi_Portal_Menu::contenido_suelto() ? ' mp-contenido--suelto' : ''; ?>">
	<?php
	/**
	 * Contenido de la cuenta.
	 *
	 * @since WooCommerce 2.6.0
	 */
	do_action('woocommerce_account_content');
	?>
</div>
<?php
VF_Front_Kit::acct_main_end();
VF_Front_Kit::acct_end();
