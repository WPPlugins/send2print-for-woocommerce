<?php
namespace Send2Print\Woo;

defined( 'ABSPATH' ) || exit;

final class Api {
    private const BASE = 'https://business.send2print.in/api/v1/author';

    public static function request( array $config, string $path, string $body = '', string $key = '' ) {
        if ( empty( $config['key'] ) || empty( $config['secret'] ) ) {
            return new \WP_Error( 'credentials', 'Connect your author account under WooCommerce → Send2Print.' );
        }
        $args = [
            'timeout' => 25,
            'redirection' => 0,
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode( $config['key'] . ':' . $config['secret'] ),
                'Accept' => 'application/json',
            ],
        ];
        if ( $body !== '' ) {
            $args['method'] = 'POST';
            $args['headers']['Content-Type'] = 'application/json';
            $args['headers']['Idempotency-Key'] = $key;
            $args['body'] = $body;
        }
        $response = wp_remote_request( self::BASE . $path, $args );
        if ( is_wp_error( $response ) ) {
            return new \WP_Error( 'temporary', 'Could not reach Send2Print.' );
        }
        $status = wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( in_array( $status, [ 200, 201 ], true ) && ( $data['success'] ?? false ) === true ) {
            if ( $path === '/books' && is_array( $data['books'] ?? null ) ) {
                return $data['books'];
            }
            $order = $data['order'] ?? [];
            if ( $path !== '/books' && preg_match( '/^book_[a-f0-9]{32}$/D', $order['orderId'] ?? '' )
                && ! empty( $order['status'] ) && ! empty( $order['orderNumber'] ) ) {
                return $order;
            }
        }
        if ( $status === 401 || $status === 403 ) {
            return new \WP_Error( 'credentials', 'Check your API credentials and account access.' );
        }
        if ( $status >= 400 && $status < 500 && ! in_array( $status, [ 408, 429 ], true ) ) {
            $code = sanitize_key( $data['error']['code'] ?? 'request_failed' );
            $message = match ( $code ) {
                'idempotency_conflict' => 'An earlier submission used different order details. Check the original order with Send2Print.',
                'invalid_book', 'order_not_ready' => 'Review approval and pricing, refresh the catalogue and check your mappings.',
                'order_not_found' => 'Check that the connected author owns this order.',
                default => 'Check the recipient details and mapped books.',
            };
            return new \WP_Error( $code, $message . ' (' . $status . ' ' . $code . ')' );
        }
        return new \WP_Error( 'temporary', 'Send2Print did not return a valid confirmation.' );
    }
}
