<?php
/**
 * Course Manager 4.0.0 handler tests with a fake WordPress (#27 spec v1.5.0 3.5, 3.7, 3.9).
 * Run: php tests/run.php
 */
$GLOBALS['T'] = [ 'pass' => 0, 'fail' => 0 ];
function t_eq( $e, $a, $l ) { if ( $e === $a ) { $GLOBALS['T']['pass']++; return; } $GLOBALS['T']['fail']++; echo "FAIL: $l\n  expected: " . var_export( $e, true ) . "\n  actual:   " . var_export( $a, true ) . "\n"; }

require __DIR__ . '/bootstrap.php';

// mfsd_cm_back() calls exit; make it testable by overriding through a redirect check:
// we can't stop `exit`, so handlers are run in a child process per case.
function child( $h, array $post, array $setup = [] ) {
    $payload = base64_encode( serialize( [ $h, $post, $setup ] ) );
    $out = shell_exec( 'php ' . escapeshellarg( __DIR__ . '/child.php' ) . ' ' . $payload );
    return unserialize( base64_decode( trim( (string) $out ) ) );
}

// ── 3.9: every new action refuses a non-admin and a missing nonce ──
$actions = [ 'admin_post_mfsd_cm_save_pacing', 'admin_post_mfsd_cm_default_schedule', 'admin_post_mfsd_cm_plan',
             'admin_post_mfsd_cm_start_date', 'admin_post_mfsd_cm_test_family', 'admin_post_mfsd_cm_add_link' ];
foreach ( $actions as $a ) {
    t_eq( true, isset( $GLOBALS['W']['hooks'][ $a ] ), "$a registered" );
    $r = child( $a, [], [ 'caps' => [] ] );
    t_eq( 'die:Unauthorised', $r['halt'], "$a refuses a non-admin" );
    $r = child( $a, [], [ 'nonce_ok' => false ] );
    t_eq( 'nonce', $r['halt'], "$a refuses a bad nonce" );
}

// ── 3.7: Add parent link ──
$r = child( 'admin_post_mfsd_cm_add_link', [ 'parent_id' => 20, 'student_id' => 10, 'primary' => 1 ] );
t_eq( 1, count( $r['links'] ), 'link added' );
t_eq( [ 'parent_user_id' => 20, 'student_user_id' => 10, 'link_status' => 'active', 'is_primary_contact' => 1 ], $r['links'][0], 'link has the columns the Parent Portal reads' );
$r = child( 'admin_post_mfsd_cm_add_link', [ 'parent_id' => 20, 'student_id' => 10 ], [ 'links' => [ [ 'parent_user_id' => 20, 'student_user_id' => 10, 'link_status' => 'active', 'is_primary_contact' => 1 ] ] ] );
t_eq( 1, count( $r['links'] ), 'duplicate link refused' );
t_eq( true, $r['notice']['error'], 'duplicate shows an error' );
$r = child( 'admin_post_mfsd_cm_add_link', [ 'parent_id' => 30, 'student_id' => 10 ] );
t_eq( 0, count( $r['links'] ), 'non-parent account refused' );
$r = child( 'admin_post_mfsd_cm_add_link', [ 'parent_id' => 20, 'student_id' => 20 ] );
t_eq( 0, count( $r['links'] ), 'non-student child refused' );
// one primary per child
$r = child( 'admin_post_mfsd_cm_add_link', [ 'parent_id' => 20, 'student_id' => 11, 'primary' => 1 ],
    [ 'users_extra' => [ 21 => [ 'roles' => [ 'parent' ] ] ], 'links' => [ [ 'parent_user_id' => 21, 'student_user_id' => 11, 'link_status' => 'active', 'is_primary_contact' => 1 ] ] ] );
t_eq( 0, $r['links'][0]['is_primary_contact'], 'old primary cleared' );
t_eq( 1, $r['links'][1]['is_primary_contact'], 'new primary set' );

// ── 3.5: test family only for a linked child ──
$r = child( 'admin_post_mfsd_cm_test_family', [ 'mode' => 'off', 'student_id' => 10, 'course_id' => 1, 'parent_id' => 20 ] );
t_eq( [], $r['override_calls'], 'unlinked child: no override set' );
$r = child( 'admin_post_mfsd_cm_test_family', [ 'mode' => 'off', 'student_id' => 10, 'course_id' => 1, 'parent_id' => 20 ],
    [ 'links' => [ [ 'parent_user_id' => 20, 'student_user_id' => 10, 'link_status' => 'active', 'is_primary_contact' => 1 ] ] ] );
t_eq( [ [ 10, 1, 'off', 20 ] ], $r['override_calls'], 'linked child: override set off' );
$r = child( 'admin_post_mfsd_cm_test_family', [ 'mode' => 'none', 'student_id' => 10, 'course_id' => 1 ] );
t_eq( [ [ 10, 1, 'none', 0 ] ], $r['override_calls'], 'turn pacing back on needs no link' );

// ── 3.7: start date needs a Monday and a confirm step ──
$r = child( 'admin_post_mfsd_cm_start_date', [ 'student_id' => 10, 'course_id' => 1, 'start_date' => '2027-01-05', 'do' => 'confirm' ] );
t_eq( [], $r['start_calls'], 'non-Monday never reaches mfsd_set_start_date' );
$r = child( 'admin_post_mfsd_cm_start_date', [ 'student_id' => 10, 'course_id' => 1, 'start_date' => '2027-01-11', 'do' => 'preview' ] );
t_eq( [], $r['start_calls'], 'preview changes nothing' );
$r = child( 'admin_post_mfsd_cm_start_date', [ 'student_id' => 10, 'course_id' => 1, 'start_date' => '2027-01-11', 'do' => 'confirm' ] );
t_eq( [ [ 10, 1, '2027-01-11' ] ], $r['start_calls'], 'confirm changes the date' );

// ── 3.6: re-sequence needs a dry run of this exact plan, on this course (review S3) ──
$plan = "a, 1, 1\nb, 1, 2";
$key  = 'mfsd_cm_plan_1';
$r = child( 'admin_post_mfsd_cm_plan', [ 'course_id' => 1, 'plan' => $plan, 'do' => 'apply', 'confirm' => 1 ] );
t_eq( [], $r['plan_calls'], 'apply without a dry run refused' );
$r = child( 'admin_post_mfsd_cm_plan', [ 'course_id' => 1, 'plan' => $plan, 'do' => 'check' ] );
t_eq( true, $r['tr'][ $key ]['checked'], 'dry run recorded' );
t_eq( [], $r['plan_calls'], 'dry run saves nothing' );
$checked = [ $key => [ 'text' => $plan, 'course_id' => 1, 'checked' => true, 'report' => [] ] ];
$r = child( 'admin_post_mfsd_cm_plan', [ 'course_id' => 1, 'plan' => $plan . "\n", 'do' => 'apply', 'confirm' => 1 ], [ 'tr' => [ $key => [ 'text' => "b, 1, 1\na, 1, 2", 'course_id' => 1, 'checked' => true ] ] ] );
t_eq( [], $r['plan_calls'], 'edited plan refused' );
$r = child( 'admin_post_mfsd_cm_plan', [ 'course_id' => 2, 'plan' => $plan, 'do' => 'apply', 'confirm' => 1 ], [ 'tr' => $checked ] );
t_eq( [], $r['plan_calls'], 'dry run of course 1 cannot be applied to course 2' );
$r = child( 'admin_post_mfsd_cm_plan', [ 'course_id' => 1, 'plan' => $plan, 'do' => 'apply' ], [ 'tr' => $checked ] );
t_eq( [], $r['plan_calls'], 'apply needs the confirm box' );
$r = child( 'admin_post_mfsd_cm_plan', [ 'course_id' => 1, 'plan' => $plan, 'do' => 'apply', 'confirm' => 1 ], [ 'tr' => $checked ] );
t_eq( [ [ 1, [ 'a', 'b' ] ] ], $r['plan_calls'], 'checked plan applied' );

// ── Save pacing handler ──
$r = child( 'admin_post_mfsd_cm_save_pacing', [ 'course_id' => 1, 'pacing_enabled' => 1, 'unlock_time' => '07:00', 'length_weeks' => 6,
    'unlock_day' => [ 5 => '2', 6 => '' ], 'page_url' => [ 5 => 'my-future-self-foundation-course/who-inspired/', 6 => '' ] ] );
$course = array_values( array_filter( $r['updates'], function ( $u ) { return $u[0] === 'wp_mfsd_courses'; } ) )[0][1];
t_eq( [ 'pacing_enabled' => 1, 'unlock_time' => '07:00:00', 'length_weeks' => 6 ], $course, 'course settings saved' );
t_eq( 1, count( array_filter( $r['queries'], function ( $q ) { return strpos( $q, 'unlock_day = NULL' ) !== false && strpos( $q, 'id = 6' ) !== false; } ) ), 'blank day saved as NULL' );
$urls = array_values( array_filter( $r['updates'], function ( $u ) { return isset( $u[1]['page_url'] ); } ) );
t_eq( '/my-future-self-foundation-course/who-inspired/', $urls[0][1]['page_url'], 'page address gets a leading slash' );
// Review M1: addresses are saved in one clean form, so moves can follow them.
$cases = [
    'https://myfutureself.academy/my-future-self-foundation-course/week-2/dream-life/' => '/my-future-self-foundation-course/week-2/dream-life/',
    'https://myfutureself.academy/my-future-self-foundation-course/dream-life?x=1'     => '/my-future-self-foundation-course/dream-life/',
    '/my-future-self-foundation-course/dream-life'                                     => '/my-future-self-foundation-course/dream-life/',
    'my-future-self-foundation-course//dream-life/'                                    => '/my-future-self-foundation-course/dream-life/',
    'https://other.example/page/'                                                      => 'https://other.example/page/',
];
foreach ( $cases as $in => $want ) {
    $r = child( 'admin_post_mfsd_cm_save_pacing', [ 'course_id' => 1, 'unlock_time' => '07:00', 'length_weeks' => 6, 'unlock_day' => [ 5 => '' ], 'page_url' => [ 5 => $in ] ] );
    $u = array_values( array_filter( $r['updates'], function ( $u ) { return array_key_exists( 'page_url', $u[1] ); } ) );
    t_eq( $want, $u[0][1]['page_url'], "saved as $want" );
}
foreach ( [ '99:99', '24:00', '7:00', '' ] as $bad ) {
    $r = child( 'admin_post_mfsd_cm_save_pacing', [ 'course_id' => 1, 'unlock_time' => $bad, 'length_weeks' => 6 ] );
    t_eq( [], array_values( array_filter( $r['updates'], function ( $u ) { return $u[0] === 'wp_mfsd_courses'; } ) ), "bad unlock time '$bad' refused, nothing saved" );
}

// ── #40: text arrives slashed from WordPress ($_POST has magic quotes); it must be saved without the backslash ──
$r = child( 'wp_ajax_mfsd_cm_add_task', wp_slash( [ 'course_id' => 1, 'week' => 6, 'task_no' => 1, 'task_slug' => 'youre_the_boss', 'display_name' => "You're the Boss" ] ) );
$task = array_values( array_filter( $r['inserts'], function ( $i ) { return strpos( $i[0], 'mfsd_task_order' ) !== false; } ) );
t_eq( "You're the Boss", $task[0][1]['display_name'] ?? null, '#40 add task: apostrophe saved without a backslash' );
$r = child( 'wp_ajax_mfsd_cm_update_task', wp_slash( [ 'id' => 5, 'week' => 6, 'task_no' => 1, 'display_name' => "You're the Boss" ] ) );
$upd = array_values( array_filter( $r['updates'], function ( $u ) { return strpos( $u[0], 'mfsd_task_order' ) !== false && isset( $u[1]['display_name'] ); } ) );
t_eq( "You're the Boss", $upd[0][1]['display_name'] ?? null, '#40 edit task: apostrophe saved without a backslash' );
$r = child( 'wp_ajax_mfsd_cm_save_week_title', wp_slash( [ 'course_id' => 1, 'week' => 4, 'title' => "What's next for me" ] ) );
t_eq( true, (bool) preg_match( "/'What's next for me'/", implode( ' ', $r['queries'] ) ), '#40 week title: apostrophe saved without a backslash' );
$r = child( 'wp_ajax_mfsd_cm_add_course', wp_slash( [ 'course_name' => "Mark's Test Course" ] ) );
$c = array_values( array_filter( $r['inserts'], function ( $i ) { return strpos( $i[0], 'mfsd_courses' ) !== false; } ) );
t_eq( "Mark's Test Course", $c[0][1]['course_name'] ?? null, '#40 add course: apostrophe saved without a backslash' );

// review M3: the other text fields on the same forms
$r = child( 'wp_ajax_mfsd_cm_add_task', wp_slash( [ 'course_id' => 1, 'task_slug' => 'x', 'display_name' => 'X', 'badge_slug' => 'badge_x', 'badge_image' => "https://academy.test/it's.png" ] ) );
$task = array_values( array_filter( $r['inserts'], function ( $i ) { return strpos( $i[0], 'mfsd_task_order' ) !== false; } ) );
t_eq( [ 'badge_x', "https://academy.test/it's.png" ], [ $task[0][1]['badge_slug'] ?? null, $task[0][1]['badge_image'] ?? null ], 'M3 add task: badge slug and image unslashed' );
$r = child( 'wp_ajax_mfsd_cm_update_task', wp_slash( [ 'id' => 5, 'display_name' => 'X', 'badge_slug' => 'badge_x', 'badge_image' => "https://academy.test/it's.png" ] ) );
$upd = array_values( array_filter( $r['updates'], function ( $u ) { return strpos( $u[0], 'mfsd_task_order' ) !== false && isset( $u[1]['display_name'] ); } ) );
t_eq( "https://academy.test/it's.png", $upd[0][1]['badge_image'] ?? null, 'M3 edit task: badge image unslashed' );
$r = child( 'wp_ajax_mfsd_cm_save_course_image', wp_slash( [ 'id' => 1, 'image_url' => "https://academy.test/it's.png" ] ) );
$img = array_values( array_filter( $r['updates'], function ( $u ) { return strpos( $u[0], 'mfsd_courses' ) !== false; } ) );
t_eq( "https://academy.test/it's.png", $img[0][1]['image_url'] ?? null, 'M3 course image unslashed' );

$r = $GLOBALS['T'];
echo "\n{$r['pass']} passed, {$r['fail']} failed\n";
exit( $r['fail'] ? 1 : 0 );
