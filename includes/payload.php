<?php
namespace Send2Print\Woo;

defined( 'ABSPATH' ) || exit;

final class Payload {
    public static function build( \WC_Order $order, array $config ) {
        $items = [];
        foreach ( $order->get_items() as $item ) {
            $id = $item->get_variation_id() ?: $item->get_product_id();
            $book = $config['map'][ $id ] ?? null;
            if ( ! $book ) {
                continue;
            }
            $version = $config['books'][ $book ]['pricingVersion'] ?? null;
            if ( ! is_int( $version ) || $version < 0 ) {
                return new \WP_Error( 'approval', 'A mapped variant is unavailable. Check approval and refresh the catalogue.' );
            }
            $quantity = ( $items[ $book ]['quantity'] ?? 0 ) + $item->get_quantity();
            if ( ! is_int( $quantity ) || $item->get_quantity() < 1 || $quantity > 100000 ) {
                return new \WP_Error( 'quantity', 'Use 1 to 100,000 whole copies per variant.' );
            }
            $items[ $book ] = [ 'bookId' => $book, 'quantity' => $quantity, 'expectedPricingVersion' => $version ];
        }
        if ( ! $items ) {
            return new \WP_Error( 'unmapped', 'No mapped products in this order.' );
        }
        if ( count( $items ) > 50 ) {
            return new \WP_Error( 'limit', 'An order can include up to 50 different print variants.' );
        }
        if ( ! $order->is_paid() || ! $order->get_date_paid() || $order->get_payment_method() === 'cod'
            || $order->get_refunds() || ! $order->has_status( [ 'processing', 'completed' ] ) ) {
            return new \WP_Error( 'payment', 'Only paid, unrefunded orders qualify. Cash on delivery is excluded.' );
        }
        foreach ( $order->get_shipping_methods() as $method ) {
            if ( in_array( $method->get_method_id(), [ 'local_pickup', 'pickup_location' ], true ) ) {
                return new \WP_Error( 'pickup', 'Pickup orders require manual handling.' );
            }
        }
        $address = $order->get_address( 'shipping' );
        if ( ! array_filter( $address ) ) {
            $address = $order->get_address( 'billing' );
        }
        $phone = preg_replace( '/[\s()-]/', '', $address['phone'] ?: $order->get_billing_phone() );
        $phone = preg_replace( '/^(?:\+91|0091|91|0)(?=\d{10}$)/', '', $phone );
        $name = trim( $address['first_name'] . ' ' . $address['last_name'] );
        if ( $address['country'] !== 'IN' || $name === '' || ! trim( $address['address_1'] )
            || ! trim( $address['city'] ) || ! trim( $address['state'] )
            || ! preg_match( '/^\d{6}$/D', $address['postcode'] ) || ! preg_match( '/^\d{10}$/D', $phone ) ) {
            return new \WP_Error( 'address', 'Check the Indian delivery address, recipient, six-digit PIN and ten-digit phone number.' );
        }
        $states = WC()->countries->get_states( 'IN' );
        ksort( $items );
        $body = wp_json_encode( [
            'externalOrderId' => 'WC-' . $order->get_order_number(),
            'externalOrderDate' => gmdate( 'Y-m-d\TH:i:s\Z', $order->get_date_created()->getTimestamp() ),
            'salesChannel' => 'WooCommerce',
            'fulfillmentMode' => 'print_on_demand',
            'items' => array_values( $items ),
            'shippingAddress' => [
                'fullName' => $name,
                'address' => implode( ', ', array_filter( [ $address['company'], $address['address_1'], $address['address_2'] ] ) ),
                'city' => $address['city'],
                'state' => $states[ $address['state'] ] ?? $address['state'],
                'pincode' => $address['postcode'],
                'phone' => $phone,
            ],
        ] );
        if ( ! $body || strlen( $body ) > 65536 ) {
            return new \WP_Error( 'size', 'Check order details. The API accepts up to 64 KB.' );
        }
        return $body;
    }
}
