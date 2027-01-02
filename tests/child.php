<?php
/** Runs one handler in its own process (handlers end with exit). Prints the resulting state. */
require __DIR__ . '/bootstrap.php';
[ $hook, $post, $setup ] = unserialize( base64_decode( $argv[1] ) );
$GLOBALS['W']['halt'] = null;
if ( isset( $setup['caps'] ) )     $GLOBALS['W']['caps'] = $setup['caps'];
if ( isset( $setup['nonce_ok'] ) ) $GLOBALS['W']['nonce_ok'] = $setup['nonce_ok'];
if ( isset( $setup['links'] ) )    $GLOBALS['wpdb']->links = $setup['links'];
foreach ( $setup['tr'] ?? [] as $k => $v ) $GLOBALS['W']['tr'][ $k ] = $v;
foreach ( $setup['users_extra'] ?? [] as $id => $u ) $GLOBALS['W']['users'][ $id ] = (object) ( [ 'ID' => $id, 'display_name' => "U$id", 'user_email' => "u$id@x" ] + $u );
register_shutdown_function( function () {
    echo base64_encode( serialize( [
        'halt' => $GLOBALS['W']['halt'], 'links' => $GLOBALS['wpdb']->links, 'notice' => $GLOBALS['W']['notice'],
        'override_calls' => $GLOBALS['W']['override_calls'], 'start_calls' => $GLOBALS['W']['start_calls'] ?? [], 'redirect' => $GLOBALS['W']['redirect'],
        'plan_calls' => $GLOBALS['W']['plan_calls'] ?? [], 'updates' => $GLOBALS['wpdb']->updates, 'queries' => $GLOBALS['wpdb']->queries, 'tr' => $GLOBALS['W']['tr'] ?? [], 'inserts' => $GLOBALS['wpdb']->inserts, 'json' => $GLOBALS['W']['json'] ?? null,
    ] ) );
} );
$_POST = $post;
try { ( $GLOBALS['W']['hooks'][ $hook ] )(); } catch ( Halt $e ) { $GLOBALS['W']['halt'] = $e->getMessage(); }
