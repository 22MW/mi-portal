<?php
/**
 * Escritorio de la cuenta (sustituye myaccount/dashboard.php de WooCommerce). El saludo va en la cabecera de la
 * pantalla; aquí, las tarjetas o el resumen (según los ajustes) y lo que añadan otros plugins por los ganchos de
 * WooCommerce, que sale en su propia caja. Sin el párrafo de explicación de WooCommerce.
 *
 * @package Mi_Portal
 */

defined('ABSPATH') || exit;

Mi_Portal_Escritorio::pintar();

ob_start();
/**
 * Escritorio de la cuenta.
 *
 * @since WooCommerce 2.6.0
 */
do_action('woocommerce_account_dashboard');
do_action('woocommerce_before_my_account'); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- Gancho antiguo de WooCommerce, que algunos plugins siguen usando.
do_action('woocommerce_after_my_account'); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- Gancho antiguo de WooCommerce, que algunos plugins siguen usando.
$mi_portal_extra = ob_get_clean();

if ('' !== trim((string) $mi_portal_extra)) {
	echo '<div class="mp-caja">' . $mi_portal_extra . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Lo escriben otros plugins por los ganchos de WooCommerce, como en su plantilla.
}
