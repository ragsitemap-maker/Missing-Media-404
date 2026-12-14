<?php
/** WordPress-native scan controls and reports. */
namespace Missing_Media_404;
defined( 'ABSPATH' ) || exit;

final class Admin {
    private static $file;
    public static function register( $file ) {
        self::$file = $file;
        add_action( 'admin_init', array( __CLASS__, 'initialize' ) );
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_action( 'admin_post_missing_media_404_response', array( __CLASS__, 'save_response' ) );
        // Follow Rank Math's admin_menu and HTML's admin_head ordering.
        add_action( 'admin_head', array( __CLASS__, 'order_menu' ), PHP_INT_MAX );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
        foreach ( array( 'start', 'cancel', 'clear', 'ignore', 'restore' ) as $action ) { add_action( 'admin_post_missing_media_404_' . $action, array( __CLASS__, $action ) ); }
        add_action( 'wp_ajax_missing_media_404_scan_step', array( __CLASS__, 'step' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( $file ), array( __CLASS__, 'links' ) );
    }
    public static function initialize() {
        global $pagenow;
        if ( current_user_can( 'manage_options' ) && 'admin-post.php' !== $pagenow && ! wp_doing_ajax() && 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
            Response::initialize();
            if ( ! Scan_Store::ready() ) { Scan_Store::install(); }
        }
    }
    public static function menu() { add_management_page( 'Missing Media 404', 'Missing Media 404', 'manage_options', 'missing-media-404', array( __CLASS__, 'render' ) ); }
    public static function order_menu() {
        global $submenu;
        if ( empty( $submenu['tools.php'] ) || ! is_array( $submenu['tools.php'] ) ) { return; }
        $items = array_values( $submenu['tools.php'] ); $own = null; $anchor = null;
        foreach ( $items as $index => $item ) {
            if ( isset( $item[2] ) && 'missing-media-404' === $item[2] ) { $own = $index; }
            elseif ( isset( $item[2] ) && 'shortcode-for-rank-math' === $item[2] ) { $anchor = $index; }
        }
        if ( null === $own || null === $anchor || $own === $anchor + 1 ) { return; }
        $item = $items[ $own ];
        array_splice( $items, $own, 1 );
        if ( $own < $anchor ) { --$anchor; }
        array_splice( $items, $anchor + 1, 0, array( $item ) );
        $submenu['tools.php'] = $items;
    }
    public static function url() { return admin_url( 'tools.php?page=missing-media-404' ); }
    public static function scan_url() { return add_query_arg( 'view', 'scan', self::url() ); }
    public static function ignored_url() { return add_query_arg( 'view', 'ignored', self::url() ); }
    private static function view() {
        $view = self::query( 'view' );
        if ( in_array( $view, array( 'scan', 'ignored' ), true ) ) { return $view; }
        // Preserve pre-tab report and runner links.
        if ( '' === $view ) {
            foreach ( array( 'run', 'post', 'image', 'kind', 's', 'paged', 'notice' ) as $key ) { if ( isset( $_GET[ $key ] ) ) { return 'scan'; } }
        }
        return 'overview';
    }
    public static function save_response() {
        self::authorize( 'response' );
        $enabled = isset( $_POST['enabled'] ) && is_string( $_POST['enabled'] ) ? wp_unslash( $_POST['enabled'] ) : '';
        if ( ! in_array( $enabled, array( '0', '1' ), true ) ) {
            wp_die( esc_html__( 'Invalid setting. No changes were saved.', 'missing-media-404' ), '', array( 'response' => 400 ) );
        }
        Response::initialize();
        update_option( Response::OPTION, $enabled, true );
        $saved = $enabled === get_option( Response::OPTION );
        wp_safe_redirect( add_query_arg( 'response_notice', $saved ? 'saved' : 'failed', self::url() ) ); exit;
    }
    private static function overview() {
        $enabled = Response::enabled();
        $registered = false !== has_action( 'template_redirect', array( 'Missing_Media_404\Response', 'maybe_respond' ) );
        $notice = self::query( 'response_notice' );
        ?>
        <?php if ( in_array( $notice, array( 'saved', 'failed' ), true ) ) : ?><div class="notice <?php echo 'saved' === $notice ? 'notice-success' : 'notice-error'; ?> inline"><p><?php echo esc_html( 'saved' === $notice ? __( 'Main feature setting saved.', 'missing-media-404' ) : __( 'The setting could not be saved. Reload and try again.', 'missing-media-404' ) ); ?></p></div><?php endif; ?>
        <section class="mm404-panel mm404-main-feature">
            <div class="mm404-feature-heading"><h2><?php esc_html_e( 'Main feature: lightweight 404 responses', 'missing-media-404' ); ?></h2>
            <span class="mm404-badge <?php echo $enabled && $registered ? 'mm404-on' : 'mm404-off'; ?>"><?php echo esc_html( $enabled ? ( $registered ? __( 'Enabled', 'missing-media-404' ) : __( 'Handler unavailable', 'missing-media-404' ) ) : __( 'Disabled', 'missing-media-404' ) ); ?></span></div>
            <p class="mm404-lead"><?php esc_html_e( 'When WordPress confirms that a local upload image is missing, return a short 404 response without rendering the full theme error page.', 'missing-media-404' ); ?></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php self::form_fields( 'response' ); ?>
                <input type="hidden" name="enabled" value="0">
                <label class="mm404-switch" for="mm404-enabled"><input id="mm404-enabled" type="checkbox" role="switch" name="enabled" value="1" <?php checked( $enabled ); ?> aria-describedby="mm404-enabled-help"><span class="mm404-switch-track" aria-hidden="true"></span><strong><?php esc_html_e( 'Enable lightweight 404 handling', 'missing-media-404' ); ?></strong></label>
                <p id="mm404-enabled-help"><?php esc_html_e( 'On by default. Works automatically without running a scan. Turning it off restores the site\'s normal 404 handling; the scan tool remains available.', 'missing-media-404' ); ?></p>
                <?php submit_button( __( 'Save setting', 'missing-media-404' ), 'primary', 'mm404-save-response', false ); ?>
            </form>
            <div class="mm404-benefits">
                <div><strong><?php esc_html_e( 'Keep the 404 status', 'missing-media-404' ); ?></strong><p><?php esc_html_e( 'GET returns 10 bytes of plain text; HEAD returns no body.', 'missing-media-404' ); ?></p></div>
                <div><strong><?php esc_html_e( 'Skip the full error page', 'missing-media-404' ); ?></strong><p><?php esc_html_e( 'Avoid theme error-page rendering for eligible missing-image requests.', 'missing-media-404' ); ?></p></div>
                <div><strong><?php esc_html_e( 'No visitor logging', 'missing-media-404' ); ?></strong><p><?php esc_html_e( 'Missing-image requests do not write scan results or log files.', 'missing-media-404' ); ?></p></div>
            </div>
        </section>
        <section class="mm404-panel"><h2><?php esc_html_e( 'What this feature handles', 'missing-media-404' ); ?></h2>
            <p><?php esc_html_e( 'Only confirmed missing images in this site\'s local uploads directory, after the request reaches WordPress. Existing images, ordinary page 404s, external/CDN images and dynamic image URLs keep their original handling.', 'missing-media-404' ); ?></p>
            <p class="description"><?php esc_html_e( 'WordPress startup still runs. This feature reduces error-page rendering; it does not restore or replace missing images.', 'missing-media-404' ); ?></p>
        </section>
        <section class="mm404-panel"><h2><?php esc_html_e( 'Supporting tool: find pages to repair', 'missing-media-404' ); ?></h2>
            <p><?php esc_html_e( 'Run a one-time content scan when you need missing-image paths, source pages and editing links. Starting, cancelling or clearing a scan does not change the main feature switch.', 'missing-media-404' ); ?></p>
            <a class="button" href="<?php echo esc_url( self::scan_url() ); ?>"><?php esc_html_e( 'Open missing image scan', 'missing-media-404' ); ?></a>
        </section>
        <?php
    }
    public static function links( $links ) {
        if ( current_user_can( 'manage_options' ) ) { array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Overview', 'missing-media-404' ) . '</a>' ); }
        return $links;
    }
    public static function assets( $hook ) {
        if ( 'tools_page_missing-media-404' !== $hook ) { return; }
        wp_enqueue_style( 'missing-media-404-admin', plugins_url( 'assets/admin.css', self::$file ), array(), '0.5.1' );
        if ( 'overview' === self::view() ) { return; }
        wp_enqueue_script( 'missing-media-404-admin', plugins_url( 'assets/admin.js', self::$file ), array(), '0.5.1', true );
        if ( 'scan' !== self::view() ) { return; }
        $state = Scan_Store::state();
        wp_localize_script( 'missing-media-404-admin', 'mm404Scan', array(
            'endpoint' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'missing_media_404_scan_step' ),
            'state' => is_wp_error( $state ) ? array( 'status' => 'unavailable' ) : $state,
            'auto' => ! is_wp_error( $state ) && isset( $state['job'] ) && self::query( 'run' ) === $state['job'],
            'url' => self::scan_url(), 'running' => __( 'Scanning in small batches. Keep this page open.', 'missing-media-404' ),
            'failed' => __( 'Scan paused. Reload this page, then resume. Completed batches are saved.', 'missing-media-404' ),
        ) );
    }
    private static function authorize( $action ) {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You cannot manage this plugin.', 'missing-media-404' ), '', array( 'response' => 403 ) ); }
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( esc_html__( 'Use the form to make this change.', 'missing-media-404' ), '', array( 'response' => 405 ) ); }
        if ( ! isset( $_POST['_wpnonce'] ) || ! is_string( $_POST['_wpnonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['_wpnonce'] ), 'missing_media_404_' . $action ) ) {
            wp_die( esc_html__( 'The security check failed. Reload the page and try again.', 'missing-media-404' ), '', array( 'response' => 403 ) );
        }
    }
    private static function confirmed() {
        if ( ! isset( $_POST['confirm'] ) || '1' !== $_POST['confirm'] ) { wp_die( esc_html__( 'Confirm the change before continuing.', 'missing-media-404' ), '', array( 'response' => 400 ) ); }
    }
    private static function job() { return isset( $_POST['job'] ) && is_string( $_POST['job'] ) ? wp_unslash( $_POST['job'] ) : ''; }
    private static function redirect( $result, $run = false ) {
        $args = array( 'notice' => is_wp_error( $result ) ? $result->get_error_code() : 'updated' );
        if ( $run && ! is_wp_error( $result ) ) { $args['run'] = $result['job']; }
        wp_safe_redirect( add_query_arg( $args, self::scan_url() ) ); exit;
    }
    public static function start() {
        self::authorize( 'start' ); self::confirmed();
        if ( ! Scan_Store::ready() && ! Scan_Store::install() ) { self::redirect( new \WP_Error( 'database' ) ); }
        self::redirect( Scanner::start(), true );
    }
    public static function cancel() { self::authorize( 'cancel' ); self::redirect( Scanner::cancel( self::job() ) ); }
    public static function clear() { self::authorize( 'clear' ); self::confirmed(); self::redirect( Scan_Store::clear() ); }
    public static function ignore() { self::change_ignored( false ); }
    public static function restore() { self::change_ignored( true ); }
    private static function change_ignored( $restore ) {
        self::authorize( $restore ? 'restore' : 'ignore' );
        $scope = isset( $_POST['scope'] ) && is_string( $_POST['scope'] ) ? wp_unslash( $_POST['scope'] ) : '';
        $ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? $_POST['ids'] : array();
        // Last field in each form: reject a truncated max_input_vars payload.
        if ( ! isset( $_POST['selection_complete'] ) || '1' !== $_POST['selection_complete'] || ! in_array( $scope, array( 'pages', 'items' ), true ) || ! $ids || count( $ids ) > ( 'pages' === $scope ? 25 : 1000 ) ) {
            wp_die( esc_html__( 'Select pages or items, then try again. No changes were saved.', 'missing-media-404' ), '', array( 'response' => 400 ) );
        }
        foreach ( $ids as &$id ) {
            if ( ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]{0,9}$/D', $id ) || (float) $id > PHP_INT_MAX ) {
                wp_die( esc_html__( 'Invalid selection. No changes were saved.', 'missing-media-404' ), '', array( 'response' => 400 ) );
            }
            $id = wp_unslash( $id );
        }
        unset( $id );
        $result = Scan_Store::change_ignored( $ids, $scope, $restore, self::job() );
        $url = $restore ? self::ignored_url() : self::scan_url();
        wp_safe_redirect( add_query_arg( 'selection_notice', is_wp_error( $result ) ? 'failed' : 'saved', $url ) ); exit;
    }
    public static function step() {
        self::authorize( 'scan_step' );
        $result = Scanner::step( self::job() );
        if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'code' => $result->get_error_code() ), 409 ); }
        wp_send_json_success( $result );
    }
    private static function query( $key, $default = '' ) { return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( substr( wp_unslash( $_GET[ $key ] ), 0, 200 ) ) : $default; }
    private static function reason( $reason ) {
        $messages = array(
            'missing_file' => __( 'File missing from local uploads', 'missing-media-404' ),
            'dynamic_query' => __( 'Dynamic image URL: verify manually', 'missing-media-404' ),
            'path_unavailable' => __( 'Cannot safely inspect this path or its permissions', 'missing-media-404' ),
            'ambiguous_path' => __( 'Ambiguous encoded path: verify manually', 'missing-media-404' ),
            'unsafe_url' => __( 'URL contains credentials: verify manually', 'missing-media-404' ),
            'opted_out' => __( 'Excluded by a media recovery integration', 'missing-media-404' ),
            'attachment_unavailable' => __( 'Attachment reference could not be resolved', 'missing-media-404' ),
            'block_unavailable' => __( 'Reusable block could not be resolved', 'missing-media-404' ),
            'dynamic_gallery' => __( 'Gallery has no explicit image IDs: verify manually', 'missing-media-404' ),
            'content_limit' => __( 'Content exceeds the scan size limit', 'missing-media-404' ),
            'reference_limit' => __( 'More than 1,000 image references: verify the remainder', 'missing-media-404' ),
            'metadata_limit' => __( 'More than 2,000 custom fields: verify the remainder', 'missing-media-404' ),
            'structure_limit' => __( 'Content structure exceeds the scan limit', 'missing-media-404' ),
        );
        return $messages[ $reason ] ?? __( 'Verify manually', 'missing-media-404' );
    }
    private static function location( $location ) {
        $parts = explode( ':', $location, 2 );
        $labels = array( 'content' => __( 'Post content', 'missing-media-404' ), 'featured' => __( 'Featured image', 'missing-media-404' ), 'meta' => __( 'Custom field', 'missing-media-404' ), 'metadata' => __( 'Custom fields', 'missing-media-404' ), 'reusable' => __( 'Reusable block', 'missing-media-404' ) );
        return ( $labels[ $parts[0] ] ?? $parts[0] ) . ( isset( $parts[1] ) ? ' · ' . $parts[1] : '' );
    }
    private static function selection_start( $ignored, $scope, $job ) {
        echo '<form class="mm404-selection" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        self::form_fields( $ignored ? 'restore' : 'ignore', $job );
        echo '<input type="hidden" name="scope" value="' . esc_attr( $scope ) . '">';
    }
    private static function selection_end( $ignored, $scope ) {
        $label = $ignored ? __( 'Restore selected items', 'missing-media-404' ) : __( 'Ignore selected items', 'missing-media-404' );
        if ( 'pages' === $scope ) { $label = $ignored ? __( 'Restore items on selected pages', 'missing-media-404' ) : __( 'Ignore current items on selected pages', 'missing-media-404' ); }
        echo '<p>'; submit_button( $label, 'secondary', '', false ); echo '</p><input type="hidden" name="selection_complete" value="1"></form>';
    }
    private static function select_all() {
        echo '<th class="mm404-check"><label><input type="checkbox" data-mm404-select-all><span class="screen-reader-text">' . esc_html__( 'Select all on this page', 'missing-media-404' ) . '</span></label></th>';
    }
    private static function selection_notice() {
        $notice = self::query( 'selection_notice' );
        if ( ! in_array( $notice, array( 'saved', 'failed' ), true ) ) { return; }
        echo '<div class="notice ' . ( 'saved' === $notice ? 'notice-success' : 'notice-error' ) . ' inline"><p>';
        echo esc_html( 'saved' === $notice ? __( 'Ignore list updated.', 'missing-media-404' ) : __( 'Nothing changed. The scan or selection may have changed, or storage is busy. Reload and try again.', 'missing-media-404' ) );
        echo '</p></div>';
    }
    /** Rebuild a display URL from the saved path, never from request Host or private URL parameters. */
    private static function image_url( $row ) {
        $path = $row['path'];
        $home = wp_parse_url( home_url( '/' ) );
        if ( '' === $path || '/' !== $path[0] || '//' === substr( $path, 0, 2 ) || ! is_array( $home ) || empty( $home['host'] ) || ! in_array( $home['scheme'] ?? '', array( 'http', 'https' ), true ) ) { return ''; }
        // Ambiguous references retain their original encoding and are shown as text only.
        if ( 'ambiguous_path' !== $row['detail'] ) { $path = implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) ); }
        return $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $path;
    }
    private static function image_link( $row ) {
        $url = self::image_url( $row );
        if ( '' === $url ) { echo '<span class="description">' . esc_html( self::reason( $row['detail'] ) ) . '</span>'; return; }
        if ( 'ambiguous_path' === $row['detail'] ) { echo '<code class="mm404-image-url">' . esc_html( $url ) . '</code>'; return; }
        echo '<a class="mm404-image-url" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $url ) . '</a>';
    }
    private static function details( $id, $ignored = false, $job = '' ) {
        $rows = Scan_Store::details( $id, $ignored );
        if ( false === $rows ) { echo '<p>' . esc_html__( 'Results unavailable. Reload and try again.', 'missing-media-404' ) . '</p>'; return; }
        if ( ! $rows ) { return; }
        $title = get_the_title( $id ) ?: ( $ignored ? $rows[0]['post_title'] : '' );
        $url = $ignored ? self::ignored_url() : self::scan_url();
        ?>
        <section class="mm404-panel" id="mm404-details"><h2><?php echo esc_html( $title ?: '#' . $id ); ?> — <?php esc_html_e( 'Image locations', 'missing-media-404' ); ?></h2>
        <p><?php if ( current_user_can( 'edit_post', $id ) ) : ?><a class="button" href="<?php echo esc_url( get_edit_post_link( $id, 'raw' ) ); ?>"><?php esc_html_e( 'Edit page', 'missing-media-404' ); ?></a><?php endif; ?></p>
        <?php self::selection_start( $ignored, 'items', $job ); ?>
        <div class="mm404-table-scroll"><table class="widefat striped mm404-selectable"><thead><tr><?php self::select_all(); ?><th><?php esc_html_e( 'Image URL', 'missing-media-404' ); ?></th><th><?php esc_html_e( 'Location in page', 'missing-media-404' ); ?></th><th><?php esc_html_e( 'Result', 'missing-media-404' ); ?></th></tr></thead><tbody>
        <?php foreach ( $rows as $row ) : ?><tr><td class="mm404-check"><label><input type="checkbox" name="ids[]" value="<?php echo esc_attr( $row['id'] ); ?>"><span class="screen-reader-text"><?php echo esc_html( sprintf( __( 'Select item: %s', 'missing-media-404' ), $row['path'] ?: $row['detail'] ) ); ?></span></label></td><td class="mm404-path"><?php self::image_link( $row ); ?>
        <?php if ( 'missing' === $row['kind'] ) : ?><br><a href="<?php echo esc_url( add_query_arg( 'image', hash( 'sha256', $row['path'] . '|missing_file' ), $url ) ); ?>"><?php esc_html_e( 'Find all pages using this image', 'missing-media-404' ); ?></a><?php endif; ?></td>
        <td><?php foreach ( (array) json_decode( $row['locations'], true ) as $location ) : ?><div><?php echo esc_html( self::location( $location ) ); ?></div><?php endforeach; ?></td>
        <td><?php echo esc_html( self::reason( $row['detail'] ) ); ?><?php if ( $ignored ) : ?><br><small><?php echo esc_html( sprintf( __( 'Ignored at: %s', 'missing-media-404' ), wp_date( 'Y-m-d H:i:s', (int) $row['ignored_at'] ) ) ); ?></small><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div>
        <?php self::selection_end( $ignored, 'items' ); ?></section>
        <?php
    }
    private static function report_list( $ignored = false, $job = '' ) {
        $url = $ignored ? self::ignored_url() : self::scan_url();
        $kind = self::query( 'kind', $ignored ? 'all' : 'missing' );
        if ( ! in_array( $kind, $ignored ? array( 'all', 'missing', 'warning' ) : array( 'missing', 'warning' ), true ) ) { $kind = $ignored ? 'all' : 'missing'; }
        $search = self::query( 's' ); $page = self::query( 'paged', '1' );
        $image = self::query( 'image' ); $image = preg_match( '/^[a-f0-9]{64}$/D', $image ) ? $image : '';
        $id = self::query( 'post' ); if ( preg_match( '/^[1-9][0-9]{0,9}$/D', $id ) ) { self::details( (int) $id, $ignored, $job ); }
        $report = Scan_Store::report( $kind, ctype_digit( $page ) ? (int) $page : 1, $search, $image, $ignored ); ?>
        <h2><?php echo esc_html( $ignored ? __( 'Ignored pages and items', 'missing-media-404' ) : __( 'Affected pages', 'missing-media-404' ) ); ?></h2>
        <p class="description"><?php esc_html_e( 'Image URLs use the current site address and saved paths, without query parameters or login information. Items without an image URL show their review reason.', 'missing-media-404' ); ?></p>
        <p><?php echo esc_html( $ignored ? __( 'Restore all recorded items on selected pages, or open a page to restore individual items.', 'missing-media-404' ) : __( 'Selecting a page ignores all its current missing and review items, including items outside this filter. Open image locations to select individual items. New findings remain visible.', 'missing-media-404' ) ); ?></p>
        <?php if ( $image ) : ?><p><?php esc_html_e( 'Find all pages using this image', 'missing-media-404' ); ?> · <a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Reset', 'missing-media-404' ); ?></a></p><?php endif; ?>
        <form method="get" action="<?php echo esc_url( admin_url( 'tools.php' ) ); ?>" class="mm404-filters"><input type="hidden" name="page" value="missing-media-404"><input type="hidden" name="view" value="<?php echo $ignored ? 'ignored' : 'scan'; ?>"><input type="hidden" name="image" value="<?php echo esc_attr( $image ); ?>">
        <label for="mm404-kind" class="screen-reader-text"><?php esc_html_e( 'Result', 'missing-media-404' ); ?></label><select id="mm404-kind" name="kind"><?php if ( $ignored ) : ?><option value="all" <?php selected( $kind, 'all' ); ?>><?php esc_html_e( 'All items', 'missing-media-404' ); ?></option><?php endif; ?><option value="missing" <?php selected( $kind, 'missing' ); ?>><?php esc_html_e( 'Confirmed missing', 'missing-media-404' ); ?></option><option value="warning" <?php selected( $kind, 'warning' ); ?>><?php esc_html_e( 'Needs manual review', 'missing-media-404' ); ?></option></select>
        <label for="mm404-search"><?php esc_html_e( 'Title or image path', 'missing-media-404' ); ?></label><input id="mm404-search" type="search" name="s" maxlength="200" value="<?php echo esc_attr( $search ); ?>"><?php submit_button( __( 'Filter', 'missing-media-404' ), 'secondary', '', false ); ?></form>
        <?php if ( false === $report ) : ?><p><?php esc_html_e( 'Results unavailable. Reload and try again.', 'missing-media-404' ); ?></p><?php return; endif;
        self::selection_start( $ignored, 'pages', $job ); ?>
        <div class="mm404-table-scroll"><table class="widefat striped mm404-selectable mm404-page-list"><thead><tr><?php self::select_all(); ?><th><?php esc_html_e( 'Page', 'missing-media-404' ); ?></th><th><?php esc_html_e( 'Images / items', 'missing-media-404' ); ?></th><th><?php esc_html_e( 'Image URL', 'missing-media-404' ); ?></th><th><?php esc_html_e( 'Action', 'missing-media-404' ); ?></th></tr></thead><tbody>
        <?php if ( ! $report['rows'] ) : ?><tr><td colspan="5" class="mm404-empty"><?php echo esc_html( $ignored ? __( 'No ignored items match this filter.', 'missing-media-404' ) : __( 'No matching results in the scanned content.', 'missing-media-404' ) ); ?></td></tr><?php endif; ?>
        <?php foreach ( $report['rows'] as $row ) : $title = $row['post_title'] ?: __( 'Untitled or deleted page', 'missing-media-404' ); ?><tr><td class="mm404-check"><label><input type="checkbox" name="ids[]" value="<?php echo esc_attr( $row['post_id'] ); ?>"><span class="screen-reader-text"><?php echo esc_html( sprintf( __( 'Select page: %s', 'missing-media-404' ), $title ) ); ?></span></label></td><td><?php echo esc_html( $title ); ?><br><small>#<?php echo esc_html( $row['post_id'] ); ?></small><?php if ( 'publish' === $row['post_status'] ) : ?><br><a href="<?php echo esc_url( get_permalink( $row['post_id'] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View page', 'missing-media-404' ); ?></a><?php endif; ?></td>
        <td><?php echo esc_html( number_format_i18n( $row['items'] ) ); ?></td><td><ul class="mm404-image-urls"><?php foreach ( $row['references'] as $reference ) : ?><li><?php self::image_link( $reference ); ?></li><?php endforeach; ?></ul></td><td><a class="button" href="<?php echo esc_url( add_query_arg( array( 'post' => $row['post_id'], 'kind' => $kind ), $url ) . '#mm404-details' ); ?>"><?php echo esc_html( $ignored ? __( 'View ignored items', 'missing-media-404' ) : __( 'View image locations', 'missing-media-404' ) ); ?></a>
        <?php if ( current_user_can( 'edit_post', $row['post_id'] ) ) : ?><a class="button" href="<?php echo esc_url( get_edit_post_link( $row['post_id'], 'raw' ) ); ?>"><?php esc_html_e( 'Edit page', 'missing-media-404' ); ?></a><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div>
        <?php self::selection_end( $ignored, 'pages' ); ?>
        <nav class="mm404-pagination" aria-label="<?php esc_attr_e( 'Result pages', 'missing-media-404' ); ?>"><span><?php echo esc_html( sprintf( __( '%1$s pages · Page %2$s of %3$s', 'missing-media-404' ), number_format_i18n( $report['total'] ), number_format_i18n( $report['page'] ), number_format_i18n( $report['pages'] ) ) ); ?></span>
        <?php foreach ( array( -1 => __( 'Previous', 'missing-media-404' ), 1 => __( 'Next', 'missing-media-404' ) ) as $delta => $label ) : $next = $report['page'] + $delta; if ( $next >= 1 && $next <= $report['pages'] ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( array( 'kind' => $kind, 's' => $search, 'image' => $image, 'paged' => $next ), $url ) ); ?>"><?php echo esc_html( $label ); ?></a><?php endif; endforeach; ?></nav>
        <?php
    }
    private static function form_fields( $action, $job = '' ) {
        echo '<input type="hidden" name="action" value="missing_media_404_' . esc_attr( $action ) . '">';
        wp_nonce_field( 'missing_media_404_' . $action );
        if ( $job ) { echo '<input type="hidden" name="job" value="' . esc_attr( $job ) . '">'; }
    }
    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You cannot manage this plugin.', 'missing-media-404' ), '', array( 'response' => 403 ) ); }
        $view = self::view();
        ?>
        <div class="wrap mm404"><h1>Missing Media 404</h1><p class="mm404-intro"><?php esc_html_e( 'Lightweight responses for missing images, with an optional tool to find pages to repair.', 'missing-media-404' ); ?></p>
        <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Plugin sections', 'missing-media-404' ); ?>"><a class="nav-tab <?php echo 'overview' === $view ? 'nav-tab-active' : ''; ?>" <?php if ( 'overview' === $view ) { echo 'aria-current="page"'; } ?> href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Overview', 'missing-media-404' ); ?></a><a class="nav-tab <?php echo 'scan' === $view ? 'nav-tab-active' : ''; ?>" <?php if ( 'scan' === $view ) { echo 'aria-current="page"'; } ?> href="<?php echo esc_url( self::scan_url() ); ?>"><?php esc_html_e( 'Missing image scan', 'missing-media-404' ); ?></a><a class="nav-tab <?php echo 'ignored' === $view ? 'nav-tab-active' : ''; ?>" <?php if ( 'ignored' === $view ) { echo 'aria-current="page"'; } ?> href="<?php echo esc_url( self::ignored_url() ); ?>"><?php esc_html_e( 'Ignored items', 'missing-media-404' ); ?></a></nav>
        <?php if ( 'overview' === $view ) { self::overview(); echo '</div>'; return; }
        self::selection_notice();
        if ( 'ignored' === $view ) {
            echo '<p class="mm404-intro">' . esc_html__( 'Ignored items stay here after rescanning or clearing scan results. These are saved snapshots, not proof that an image was repaired. Restoring makes matching current results visible; run a scan if results were cleared.', 'missing-media-404' ) . '</p>';
            self::report_list( true ); echo '</div>'; return;
        }
        $state = Scan_Store::state(); ?>
        <p class="mm404-intro"><?php esc_html_e( 'Find pages with missing local upload images. Run once, repair the results, then scan again when needed.', 'missing-media-404' ); ?></p>
        <?php if ( is_wp_error( $state ) ) : ?><div class="notice notice-error inline"><p><?php esc_html_e( 'Scan storage is unavailable. Check database access. The main feature setting is unchanged.', 'missing-media-404' ); ?></p></div></div><?php return; endif;
        $status = $state['status']; $running = 'running' === $status; $notice = self::query( 'notice' );
        $statuses = array( 'idle' => __( 'No scan yet', 'missing-media-404' ), 'running' => __( 'Scan incomplete', 'missing-media-404' ), 'complete' => __( 'Scan complete', 'missing-media-404' ), 'cancelled' => __( 'Scan cancelled — partial results', 'missing-media-404' ) );
        if ( $notice && 'updated' !== $notice ) : ?><div class="notice notice-error inline"><p><?php echo esc_html( 'uploads_unavailable' === $notice ? __( 'Local uploads are unavailable or use another origin. Check the uploads configuration.', 'missing-media-404' ) : __( 'The operation could not be completed. A scan may be busy or storage unavailable. Reload and try again.', 'missing-media-404' ) ); ?></p></div><?php endif; ?>
        <section class="mm404-panel"><h2><?php esc_html_e( 'One-time content scan', 'missing-media-404' ); ?></h2>
        <p id="mm404-status" role="status" aria-live="polite"><strong><?php echo esc_html( $statuses[ $status ] ?? $status ); ?></strong></p>
        <p><?php esc_html_e( 'Scans published posts and pages, featured images, and image URLs in Elementor and custom fields. Only local uploads are checked; frontend pages are not loaded.', 'missing-media-404' ); ?></p>
        <p><?php esc_html_e( 'Five pages per batch. Keep this page open while scanning. Closing it stops after the current batch; reopen and resume. Nothing runs after completion.', 'missing-media-404' ); ?></p>
        <progress id="mm404-progress" max="<?php echo esc_attr( max( 1, $state['total'] ?? 0 ) ); ?>" value="<?php echo esc_attr( $state['scanned'] ?? 0 ); ?>" aria-label="<?php esc_attr_e( 'Scan progress', 'missing-media-404' ); ?>"></progress>
        <?php if ( $running ) : ?><p><button type="button" class="button button-primary" id="mm404-resume"><?php esc_html_e( 'Resume scan', 'missing-media-404' ); ?></button></p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php self::form_fields( 'cancel', $state['job'] ); submit_button( __( 'Cancel scan', 'missing-media-404' ), 'secondary', '', false ); ?></form>
        <?php else : ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php self::form_fields( 'start' ); ?>
        <p><label><input type="checkbox" name="confirm" value="1" required> <?php esc_html_e( 'Replace the previous scan results with a new scan.', 'missing-media-404' ); ?></label></p>
        <?php submit_button( __( 'Start scan', 'missing-media-404' ), 'primary', 'mm404-start', false ); ?></form><?php endif; ?>
        <p class="description"><?php esc_html_e( 'Visitor 404 requests do not record files or database rows. There is no scheduled scan.', 'missing-media-404' ); ?></p></section>
        <div class="mm404-stats">
        <?php foreach ( array( 'scanned' => __( 'Pages scanned', 'missing-media-404' ), 'missing_pages' => __( 'Pages with missing images', 'missing-media-404' ), 'missing_references' => __( 'Missing page/image pairs', 'missing-media-404' ), 'warning_pages' => __( 'Pages needing review', 'missing-media-404' ) ) as $key => $label ) : ?><div><span><?php echo esc_html( $label ); ?></span><strong id="mm404-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( number_format_i18n( $state[ $key ] ?? 0 ) ); ?></strong></div><?php endforeach; ?></div>
        <?php if ( ! empty( $state['ended'] ) ) : ?><p><?php esc_html_e( 'Finished at', 'missing-media-404' ); ?> <?php echo esc_html( wp_date( get_option( 'date_format' ) . ' H:i:s', $state['ended'] ) ); ?></p><?php endif; ?>
        <p class="description"><?php esc_html_e( 'Results are a snapshot. Edits, new posts and restored files require another scan. Theme templates, JavaScript, external CSS and custom fields containing only image IDs are outside this scan.', 'missing-media-404' ); ?></p>
        <p><?php esc_html_e( 'Scan totals include ignored items. The affected-pages list hides ignored items. Ignoring never changes lightweight 404 handling.', 'missing-media-404' ); ?></p>
        <?php self::report_list( false, $state['job'] ?? '' ); ?>
        <section class="mm404-panel"><h2><?php esc_html_e( 'Clear scan results', 'missing-media-404' ); ?></h2><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php self::form_fields( 'clear' ); ?>
        <p><label><input type="checkbox" name="confirm" value="1" required> <?php esc_html_e( 'Cancel the scan and delete its results. Ignored items are kept. This does not repair images.', 'missing-media-404' ); ?></label></p><?php submit_button( __( 'Clear results', 'missing-media-404' ), 'secondary', '', false ); ?></form></section></div>
        <?php
    }
}
