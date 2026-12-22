<?php
/**
 * Plugin Name: Homefood – Autocompletar pedidos
 * Description: Pasa cada pedido pagado de "Procesando" a "Completado" 3 días después, para que arranque el recordatorio de recompra. Solo pedidos pagados después de instalar el plugin.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: homefood-autocompletar-pedidos
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Días entre que el pedido pasa a "Procesando" y que se completa solo.
const HFAC_DIAS = 3;
// true = el cliente recibe el mail "Pedido completado" de WooCommerce al autocompletarse.
const HFAC_ENVIAR_MAIL = false;

const HFAC_HOOK   = 'hfac_completar_pedido';
const HFAC_GRUPO  = 'homefood-autocompletar';
const HFAC_OPCION = 'hfac_instalado_en';
const HFAC_META   = '_hfac_autocompletado';

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

/** Pagado después de instalar el plugin: los pedidos anteriores no se tocan nunca. */
function hfac_corresponde( $order ) {
	$desde = (int) get_option( HFAC_OPCION );
	$pago  = $order->get_date_paid();
	return $desde && $pago && $pago->getTimestamp() >= $desde;
}

function hfac_agendar( $order_id, $timestamp ) {
	as_unschedule_all_actions( HFAC_HOOK, [ (int) $order_id ], HFAC_GRUPO );
	as_schedule_single_action( $timestamp, HFAC_HOOK, [ (int) $order_id ], HFAC_GRUPO );
}

// Mercado Pago aprobado, o transferencia confirmada a mano: ambos entran a "Procesando".
add_action( 'woocommerce_order_status_processing', function ( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( $order && hfac_corresponde( $order ) ) {
		hfac_agendar( $order_id, time() + HFAC_DIAS * DAY_IN_SECONDS );
	}
} );

// Al vencer el plazo solo se completa si sigue en "Procesando" (no cancelado,
// reembolsado, en espera ni completado a mano).
add_action( HFAC_HOOK, function ( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order || ! $order->has_status( 'processing' ) || ! hfac_corresponde( $order ) ) {
		return;
	}
	$order->update_meta_data( HFAC_META, 'yes' );
	$order->update_status( 'completed', sprintf( 'Completado automáticamente a los %d días.', HFAC_DIAS ) );
} );

// Se decide por la marca del pedido: los que se completan a mano mandan el mail normal.
add_filter( 'woocommerce_email_enabled_customer_completed_order', function ( $enabled, $order = null ) {
	if ( ! HFAC_ENVIAR_MAIL && $order instanceof WC_Order && 'yes' === $order->get_meta( HFAC_META ) ) {
		return false;
	}
	return $enabled;
}, 10, 2 );

register_activation_hook( __FILE__, function () {
	// add_option no pisa la fecha original si el plugin se desactiva y reactiva.
	add_option( HFAC_OPCION, time() );

	if ( ! function_exists( 'wc_get_orders' ) || ! function_exists( 'as_schedule_single_action' ) ) {
		return;
	}
	// Al reactivar, retoma los pedidos que quedaron sin agenda (en la primera
	// activación no hay ninguno).
	$orders = wc_get_orders( [
		'type'      => 'shop_order',
		'status'    => 'processing',
		'date_paid' => '>=' . (int) get_option( HFAC_OPCION ),
		'limit'     => -1,
	] );
	foreach ( $orders as $order ) {
		if ( hfac_corresponde( $order ) ) {
			$vence = $order->get_date_paid()->getTimestamp() + HFAC_DIAS * DAY_IN_SECONDS;
			hfac_agendar( $order->get_id(), max( time() + MINUTE_IN_SECONDS, $vence ) );
		}
	}
} );

register_deactivation_hook( __FILE__, function () {
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( HFAC_HOOK, [], HFAC_GRUPO );
	}
} );
