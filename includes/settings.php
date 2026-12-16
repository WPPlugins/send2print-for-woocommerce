<?php
namespace Send2Print\Woo;

defined( 'ABSPATH' ) || exit;

final class Settings {
    private const OPTION = 's2p_woo_settings';

    public static function register(): void {
        add_action( 'admin_menu', static function () {
            add_submenu_page( 'woocommerce', 'Send2Print', 'Send2Print', 'manage_woocommerce', 'send2print', [ self::class, 'page' ] );
        } );
    }

    public static function get(): array {
        return get_option( self::OPTION, [] ) + [
            'key' => '', 'secret' => '', 'books' => [], 'map' => [], 'auto' => false, 'enabled_at' => 0,
        ];
    }

    private static function save( array $config ) {
        check_admin_referer( 's2p_woo_settings' );
        $input = [];
        foreach ( [ 's2p_action', 'key', 'secret', 'sku', 'book', 'product', 'auto' ] as $field ) {
            $input[ $field ] = isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] )
                ? trim( sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) ) : '';
        }
        switch ( $input['s2p_action'] ) {
            case 'connect':
                $key = $input['key'];
                $secret = $input['secret'];
                if ( $key !== $config['key'] || $secret !== '' ) {
                    $config['key'] = $key;
                    $config['secret'] = $secret;
                }
                $books = Api::request( $config, '/books' );
                if ( is_wp_error( $books ) ) {
                    return $books;
                }
                $config['books'] = array_column( $books, null, 'bookId' );
                $message = count( $books ) . ' approved variants loaded. Review pricing and mappings before enabling automatic submission.';
                $config['auto'] = false;
                break;
            case 'map':
                $product_id = wc_get_product_id_by_sku( $input['sku'] );
                $product = $product_id ? wc_get_product( $product_id ) : false;
                $book = $input['book'];
                if ( ! $product || $product->get_sku( 'edit' ) !== $input['sku'] || ! $product->get_sku( 'edit' )
                    || ! $product->is_type( [ 'simple', 'variation' ] ) || $product->is_virtual() ) {
                    return new \WP_Error( 'sku', 'Enter the exact SKU of a physical simple product or an individual variation.' );
                }
                if ( ! isset( $config['books'][ $book ] ) ) {
                    return new \WP_Error( 'book', 'Choose an approved variant.' );
                }
                if ( isset( $config['map'][ $product->get_id() ] ) ) {
                    return new \WP_Error( 'mapped', 'Remove the existing mapping before replacing it.' );
                }
                $config['map'][ $product->get_id() ] = $book;
                $message = 'Product mapped.';
                break;
            case 'remove':
                unset( $config['map'][ absint( $input['product'] ) ] );
                if ( ! $config['map'] ) {
                    $config['auto'] = false;
                }
                $message = 'Mapping removed.';
                break;
            case 'automation':
                if ( ! $config['auto'] && $input['auto'] === 'yes' ) {
                    $config['enabled_at'] = time();
                }
                $config['auto'] = $input['auto'] === 'yes';
                if ( $config['auto'] && ( ! $config['map'] || array_diff( $config['map'], array_keys( $config['books'] ) ) ) ) {
                    return new \WP_Error( 'map', 'Check your mappings before enabling automatic submission.' );
                }
                $message = $config['auto'] ? 'Automatic submission enabled.' : 'Automatic submission paused.';
                break;
            case 'disconnect':
                delete_option( self::OPTION );
                return 'Credentials and mappings removed from this site. Check open orders in Send2Print.';
            default:
                return new \WP_Error( 'invalid', 'Unknown action.' );
        }
        update_option( self::OPTION, $config, false );
        return $message;
    }

    private static function form( string $action ): void {
        echo '<form method="post"><input type="hidden" name="s2p_action" value="' . esc_attr( $action ) . '">';
        echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 's2p_woo_settings' ) ) . '">';
    }

    private static function label( array $book ): string {
        return sprintf( '%s · %s / %s · ₹%s per copy', $book['title'], $book['bookSku'], $book['variantSku'], $book['basePrintingPrice'] );
    }

    public static function page(): void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( 'Access denied.' );
        }
        $method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
        $result = $method === 'POST' ? self::save( self::get() ) : null;
        $config = self::get();
        ?>
        <div class="wrap" style="max-width:960px">
            <h1>Send2Print for WooCommerce</h1>
            <?php if ( $result ) : ?>
                <div class="notice <?php echo is_wp_error( $result ) ? 'notice-error' : 'notice-success'; ?>"><p>
                    <?php echo esc_html( is_wp_error( $result ) ? $result->get_error_message() : $result ); ?>
                </p></div>
            <?php endif; ?>
            <h2>Author account</h2>
            <p>Use the Custom API credentials from your <a href="https://business.send2print.in/authors/dashboard?view=integration">Author workspace</a>.
            Connecting reads your approved catalogue. Refreshing pauses automatic submission for price review.</p>
            <?php self::form( 'connect' ); ?>
                <p><label>API key<br><input class="regular-text" name="key" required autocomplete="off" value="<?php echo esc_attr( $config['key'] ); ?>"></label></p>
                <p><label>API secret<br><input class="regular-text" name="secret" type="password" autocomplete="new-password"
                    placeholder="<?php echo $config['secret'] ? 'Leave blank to keep saved secret' : ''; ?>"></label></p>
                <button class="button button-primary"><?php echo $config['key'] ? 'Refresh catalogue' : 'Connect and load books'; ?></button>
            </form>
            <?php if ( $config['key'] ) : ?>
                <h2>Product mappings</h2>
                <p>Only mapped items go to Send2Print. Choose a separate SKU for each variation. Packaging and shipping cost extra.</p>
                <?php if ( $config['map'] ) : ?>
                    <table class="widefat striped"><thead><tr><th>WooCommerce product</th><th>Send2Print variant</th><th>Action</th></tr></thead><tbody>
                    <?php foreach ( $config['map'] as $id => $book ) :
                        $product = wc_get_product( $id );
                        ?>
                        <tr><td><?php echo esc_html( $product ? $product->get_name() . ' · ' . $product->get_sku() : 'Missing product #' . $id ); ?></td>
                            <td><?php echo esc_html( isset( $config['books'][ $book ] ) ? self::label( $config['books'][ $book ] ) : 'Unavailable. Check approval.' ); ?></td>
                            <td><?php self::form( 'remove' ); ?><button class="button" name="product" value="<?php echo absint( $id ); ?>">Remove</button></form></td></tr>
                    <?php endforeach; ?>
                    </tbody></table>
                <?php endif; ?>
                <?php if ( $config['books'] ) : ?>
                    <?php self::form( 'map' ); ?>
                        <p><label>WooCommerce SKU<br><input name="sku" required></label></p>
                        <p><label>Approved print variant<br><select name="book" required style="max-width:100%">
                            <option value="">Choose a variant</option>
                            <?php foreach ( $config['books'] as $id => $book ) : ?>
                                <option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( self::label( $book ) ); ?></option>
                            <?php endforeach; ?>
                        </select></label></p>
                        <button class="button">Add mapping</button>
                    </form>
                <?php else : ?>
                    <p>No approved variants. Check your Bookshelf and refresh the catalogue.</p>
                <?php endif; ?>
                <h2>Order submission</h2>
                <p>Use <strong>Order actions → Send to Send2Print</strong> for individual paid orders. Submitting shares the recipient’s name, phone, delivery address and mapped items with Send2Print and may debit your wallet.
                Handle changes, refunds and cancellations separately in Send2Print.</p>
                <?php self::form( 'automation' ); ?>
                    <p><label><input type="checkbox" name="auto" value="yes" <?php checked( $config['auto'] ); ?>>
                        Automatically submit new paid orders for printing and delivery in India</label></p>
                    <button class="button button-primary">Save submission settings</button>
                </form>
                <hr>
                <?php self::form( 'disconnect' ); ?>
                    <p><label><input type="checkbox" required> Remove saved credentials and mappings and stop tracking updates</label></p>
                    <button class="button">Disconnect</button>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }
}
