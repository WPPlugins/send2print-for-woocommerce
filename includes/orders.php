<?php
namespace Send2Print\Woo;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/payload.php';

final class Orders {
    private const SUBMIT = 's2p_woo_submit';
    private const POLL = 's2p_woo_track';
    private const GROUP = 'send2print';
    private const META = '_s2p_woo_order';

    public static function register(): void {
        foreach ( [ 'payment_complete', 'order_status_processing', 'order_status_completed' ] as $event ) {
            add_action( 'woocommerce_' . $event, [ self::class, 'automatic' ] );
        }
        add_action( self::SUBMIT, [ self::class, 'submit' ], 10, 4 );
        add_action( self::POLL, [ self::class, 'refresh' ] );
        add_filter( 'woocommerce_order_actions', [ self::class, 'actions' ], 10, 2 );
        add_action( 'woocommerce_order_action_s2p_submit', static function ( $order ) {
            if ( current_user_can( 'manage_woocommerce' ) ) {
                self::queue( $order, Settings::get(), false );
            }
        } );
        add_action( 'woocommerce_order_action_s2p_refresh', static function ( $order ) {
            if ( current_user_can( 'manage_woocommerce' ) ) {
                self::refresh( $order->get_id() );
            }
        } );
        add_action( 'woocommerce_admin_order_data_after_shipping_address', [ self::class, 'admin' ] );
        add_action( 'woocommerce_order_details_after_order_table', [ self::class, 'customer' ] );
    }

    public static function actions( $actions, $order ) {
        if ( $order instanceof \WC_Order && current_user_can( 'manage_woocommerce' ) ) {
            if ( $order->get_meta( self::META ) ) {
                $actions['s2p_refresh'] = 'Refresh Send2Print tracking';
            } elseif ( Settings::get()['map'] ) {
                $actions['s2p_submit'] = 'Send to Send2Print (may debit wallet)';
            }
        }
        return $actions;
    }

    public static function automatic( $id ): void {
        $config = Settings::get();
        if ( $config['auto'] && $config['map'] ) {
            $order = wc_get_order( $id );
            if ( $order instanceof \WC_Order && $order->get_date_created()
                && $order->get_date_created()->getTimestamp() >= $config['enabled_at'] ) {
                self::queue( $order, $config, true );
            }
        }
    }

    private static function queue( \WC_Order $order, array $config, bool $auto ): void {
        if ( $order->get_meta( self::META ) ) {
            return;
        }
        $body = Payload::build( $order, $config );
        if ( is_wp_error( $body ) ) {
            if ( ! $auto || $body->get_error_code() !== 'unmapped' ) {
                self::error( $order, $body->get_error_message() );
            }
            return;
        }
        // Use a stable key even when payment and status callbacks run concurrently.
        if ( ! $order->get_meta( '_s2p_woo_key' ) ) {
            $key = 'wc-' . hash( 'sha256', home_url() . '|' . get_current_blog_id() . '|' . $order->get_id() );
            $order->update_meta_data( '_s2p_woo_key', $key );
            $order->save_meta_data();
        }
        $args = [ $order->get_id(), $auto, hash( 'sha256', $config['key'] . $body ), 0 ];
        if ( ! as_has_scheduled_action( self::SUBMIT, $args, self::GROUP )
            && ! as_enqueue_async_action( self::SUBMIT, $args, self::GROUP, true ) ) {
            self::error( $order, 'Unable to queue submission. Check WooCommerce scheduled actions.' );
        }
    }

    public static function submit( $id, $auto, $fingerprint, $attempt ): void {
        $order = wc_get_order( $id );
        if ( ! $order instanceof \WC_Order || $order->get_meta( self::META ) ) {
            return;
        }
        $config = Settings::get();
        if ( $auto && ( ! $config['auto'] || $order->get_date_created()->getTimestamp() < $config['enabled_at'] ) ) {
            self::error( $order, 'Automatic submission paused. Review and send manually if needed.' );
            return;
        }
        $body = Payload::build( $order, $config );
        if ( is_wp_error( $body ) ) {
            self::error( $order, $body->get_error_message() );
            return;
        }
        $key = $order->get_meta( '_s2p_woo_key' );
        if ( ! $key || ! hash_equals( $fingerprint, hash( 'sha256', $config['key'] . $body ) ) ) {
            self::error( $order, 'Order or configuration changed while queued. Review in Send2Print before resubmitting.' );
            return;
        }
        $result = Api::request( $config, '/orders', $body, $key );
        if ( is_wp_error( $result ) ) {
            if ( $result->get_error_code() === 'temporary' && $attempt < 3 ) {
                $args = [ $id, $auto, $fingerprint, $attempt + 1 ];
                if ( as_schedule_single_action( time() + 60 * ( 5 ** $attempt ), self::SUBMIT, $args, self::GROUP, true ) ) {
                    self::error( $order, 'Submission unconfirmed. Retrying with the same order key.' );
                    return;
                }
            }
            self::error( $order, $result->get_error_message() . ' Review in Send2Print before retrying this order.' );
            return;
        }
        self::record( $order, $result );
    }

    public static function refresh( $id ): void {
        $order = wc_get_order( $id );
        $saved = $order instanceof \WC_Order ? $order->get_meta( self::META ) : null;
        $config = Settings::get();
        if ( ! $saved || ! $config['key'] ) {
            as_unschedule_all_actions( self::POLL, [ $id ], self::GROUP );
            return;
        }
        $result = Api::request( $config, '/orders?orderId=' . rawurlencode( $saved['orderId'] ) );
        if ( is_wp_error( $result ) || $result['orderId'] !== $saved['orderId'] ) {
            self::error( $order, is_wp_error( $result ) ? $result->get_error_message() : 'Unexpected tracking response.' );
            self::schedule( $order, $saved['status'] );
            return;
        }
        self::record( $order, $result );
    }

    private static function error( \WC_Order $order, string $message ): void {
        if ( $message !== $order->get_meta( '_s2p_woo_error' ) ) {
            $order->update_meta_data( '_s2p_woo_error', $message );
            $order->save_meta_data();
            $order->add_order_note( 'Send2Print — ' . $message );
        }
    }

    private static function record( \WC_Order $order, array $result ): void {
        $saved = [];
        foreach ( [ 'orderId', 'orderNumber', 'status', 'fundingStatus', 'trackingNumber', 'courierName' ] as $field ) {
            $saved[ $field ] = sanitize_text_field( $result[ $field ] ?? '' );
        }
        $changed = $order->get_meta( self::META ) !== $saved;
        $order->update_meta_data( self::META, $saved );
        $order->delete_meta_data( '_s2p_woo_error' );
        $order->save_meta_data();
        if ( $changed ) {
            $note = 'Send2Print ' . $saved['orderNumber'] . ' — ' . $saved['status'];
            if ( $saved['fundingStatus'] === 'awaiting_funds' ) {
                $note .= '. Check your S2P wallet. Do not submit a second order.';
            }
            $order->add_order_note( trim( $note . ' ' . $saved['courierName'] . ' ' . $saved['trackingNumber'] ) );
        }
        self::schedule( $order, $saved['status'] );
    }

    private static function schedule( \WC_Order $order, string $status ): void {
        $args = [ $order->get_id() ];
        if ( in_array( $status, [ 'Delivered', 'Rejected', 'Cancelled' ], true ) ) {
            as_unschedule_all_actions( self::POLL, $args, self::GROUP );
            return;
        }
        // Only count pending checks. The current job is still running while it queues its successor.
        $pending = as_get_scheduled_actions( [
            'hook' => self::POLL, 'group' => self::GROUP, 'args' => $args, 'status' => 'pending', 'per_page' => 1,
        ], 'ids' );
        if ( ! $pending && ! as_schedule_single_action( time() + HOUR_IN_SECONDS, self::POLL, $args, self::GROUP ) ) {
            self::error( $order, 'Tracking could not be scheduled. Refresh manually in Order actions.' );
        }
    }

    public static function admin( $order ): void {
        $saved = $order->get_meta( self::META );
        if ( $saved ) {
            echo '<p><strong>Send2Print ' . esc_html( $saved['orderNumber'] ) . '</strong><br>';
            echo esc_html( $saved['status'] . ' · ' . str_replace( '_', ' ', $saved['fundingStatus'] ) );
            self::tracking( $saved );
            echo '</p>';
        }
        if ( $order->get_meta( '_s2p_woo_error' ) ) {
            echo '<p><strong>Send2Print</strong> ' . esc_html( $order->get_meta( '_s2p_woo_error' ) ) . '</p>';
        }
    }

    public static function customer( $order ): void {
        $saved = $order->get_meta( self::META );
        if ( ! $saved ) {
            return;
        }
        $status = match ( $saved['status'] ) {
            'Delivered', 'Shipped', 'Out for Delivery', 'Ready For Shipment', 'Ready For Delivery', 'Cancelled' => $saved['status'],
            'Rejected', 'On Hold' => 'Please contact the store',
            'Accepted', 'Processing' => 'In production',
            default => 'Order received',
        };
        echo '<section><h2>Book shipment</h2><p>' . esc_html( $status );
        self::tracking( $saved );
        echo '</p></section>';
    }

    private static function tracking( array $saved ): void {
        if ( $saved['trackingNumber'] !== '' ) {
            $url = 'https://send2print.in/track-order?orderNumber=' . rawurlencode( $saved['orderNumber'] );
            echo '<br>' . esc_html( $saved['courierName'] ) . ' <a href="' . esc_url( $url ) . '">Track shipment ' . esc_html( $saved['trackingNumber'] ) . '</a>';
        }
    }
}
