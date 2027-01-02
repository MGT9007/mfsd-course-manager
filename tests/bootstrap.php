<?php
/** Fake WordPress for Course Manager tests. */
if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );
class Halt extends Exception {}
class WP_Error { public $c; public $m; function __construct( $c = '', $m = '' ) { $this->c = $c; $this->m = $m; } function get_error_message() { return $this->m; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }

$GLOBALS['W'] = [];
function W_reset() {
    $GLOBALS['W'] = [ 'hooks' => [], 'caps' => [ 'manage_options' ], 'nonce_ok' => true, 'redirect' => null, 'notice' => null,
        'users' => [
            10 => (object) [ 'ID' => 10, 'roles' => [ 'student' ], 'display_name' => 'Kid', 'user_email' => 'k@x' ],
            11 => (object) [ 'ID' => 11, 'roles' => [ 'student' ], 'display_name' => 'Kid2', 'user_email' => 'k2@x' ],
            20 => (object) [ 'ID' => 20, 'roles' => [ 'registeredparent' ], 'display_name' => 'Dad', 'user_email' => 'd@x' ],
            30 => (object) [ 'ID' => 30, 'roles' => [ 'subscriber' ], 'display_name' => 'Other', 'user_email' => 'o@x' ],
        ],
        'override_calls' => [] ];
}
W_reset();
function add_action( $h, $cb ) { $GLOBALS['W']['hooks'][ $h ] = $cb; }
function current_user_can( $c ) { return in_array( $c, $GLOBALS['W']['caps'], true ); }
function check_admin_referer( $a ) { if ( ! $GLOBALS['W']['nonce_ok'] ) throw new Halt( 'nonce' ); return true; }
function wp_die( $m = '', $c = 0 ) { throw new Halt( 'die:' . $m ); }
function wp_safe_redirect( $u ) { $GLOBALS['W']['redirect'] = $u; }
function add_query_arg( $a, $u ) { return $u . '?' . http_build_query( $a ); }
function admin_url( $p = '' ) { return 'https://x/wp-admin/' . $p; }
function set_transient( $k, $v, $t = 0 ) { if ( strpos( $k, 'notice' ) ) $GLOBALS['W']['notice'] = $v; $GLOBALS['W']['tr'][ $k ] = $v; }
function get_transient( $k ) { return $GLOBALS['W']['tr'][ $k ] ?? false; }
function delete_transient( $k ) { unset( $GLOBALS['W']['tr'][ $k ] ); }
function get_current_user_id() { return 1; }
function get_userdata( $id ) { return $GLOBALS['W']['users'][ $id ] ?? false; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_unslash( $s ) { return is_array( $s ) ? array_map( 'wp_unslash', $s ) : ( is_string( $s ) ? stripslashes( $s ) : $s ); } // as WordPress
function wp_slash( $s ) { return is_array( $s ) ? array_map( 'wp_slash', $s ) : ( is_string( $s ) ? addslashes( $s ) : $s ); }
function check_ajax_referer( $a, $f = false ) { if ( ! $GLOBALS['W']['nonce_ok'] ) throw new Halt( 'nonce' ); return true; }
function wp_send_json_error( $d = null ) { $GLOBALS['W']['json'] = [ false, $d ]; throw new Halt( 'json' ); }
function wp_send_json_success( $d = null ) { $GLOBALS['W']['json'] = [ true, $d ]; throw new Halt( 'json' ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_title( $s ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $s ) ), '-' ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function wp_timezone() { return new DateTimeZone( 'Europe/London' ); }
define( 'HOUR_IN_SECONDS', 3600 ); define( 'MINUTE_IN_SECONDS', 60 );
function mfsd_ordering_schema_ok() { return true; }
function mfsd_set_pacing_override( $s, $c, $m, $p = 0, $n = '' ) { $GLOBALS['W']['override_calls'][] = [ $s, $c, $m, $p ]; return true; }
function mfsd_set_start_date( $s, $c, $d ) { $GLOBALS['W']['start_calls'][] = [ $s, $c, $d ]; return true; }
function mfsd_preview_start_date_change() { return [ 'relock' => [], 'unlock' => [] ]; }
function mfsd_get_course_row( $id ) { return $id == 1 || $id == 2 ? (object) [ 'id' => $id ] : null; }
function mfsd_apply_task_plan( $c, $rows ) { $GLOBALS['W']['plan_calls'][] = [ $c, array_column( $rows, 'slug' ) ]; return true; }
function mfsd_ordering_pacing_check() { return []; }
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function esc_url_raw( $u ) { return $u; }
function do_action() {}
require __DIR__ . '/../../mfsd-ordering/includes/class-mfsd-pacing.php';
require __DIR__ . '/../../mfsd-ordering/includes/class-mfsd-page-moves.php';
function home_url( $p = '' ) { return 'https://myfutureself.academy' . ( $p === '' ? '' : '/' . ltrim( $p, '/' ) ); }

class Fake_WPDB {
    public $prefix = 'wp_'; public $users = 'wp_users'; public $last_error = '';
    public $links = [];
    function prepare( $q, ...$a ) { $i = 0; return preg_replace_callback( '/%[ds]/', function ( $m ) use ( &$i, $a ) { $v = $a[ $i++ ] ?? ''; return $m[0] === '%d' ? (int) $v : "'$v'"; }, $q ); }
    function get_var( $q ) {
        if ( preg_match( "/parent_student_links WHERE parent_user_id = (\d+) AND student_user_id = (\d+)( AND link_status = 'active')?/", $q, $m ) ) {
            $n = 0; foreach ( $this->links as $l ) if ( $l['parent_user_id'] == $m[1] && $l['student_user_id'] == $m[2] && ( empty( $m[3] ) || $l['link_status'] === 'active' ) ) $n++;
            return $n;
        }
        return 0;
    }
    function update( $t, $d, $w ) {
        $this->updates[] = [ $t, $d, $w ];
        if ( strpos( $t, 'parent_student_links' ) !== false ) foreach ( $this->links as &$l ) { $hit = true; foreach ( $w as $k => $v ) if ( $l[ $k ] != $v ) $hit = false; if ( $hit ) $l = array_merge( $l, $d ); }
        return 1;
    }
    public $updates = []; public $queries = [];
    function get_col( $q ) { return [ 'a', 'b' ]; }
    function query( $q ) { $this->queries[] = $q; return 1; }
    public $inserts = []; public $insert_id = 0;
    function insert( $t, $d ) { $this->inserts[] = [ $t, $d ]; if ( strpos( $t, 'parent_student_links' ) !== false ) $this->links[] = $d; return 1; }
}
$GLOBALS['wpdb'] = new Fake_WPDB();
require __DIR__ . '/../mfsd-course-manager.php'; // loads includes/pacing-admin.php too; only registers hooks

