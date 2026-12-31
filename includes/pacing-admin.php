<?php
/**
 * Course Manager 4.0.0 — pacing admin (#27 spec v1.5.0 sections 3.2–3.9).
 * Every action: manage_options + nonce (3.9). Logic lives in mfsd-ordering 2.0.0.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const MFSD_CM_PARENT_ROLES = [ 'parent', 'registeredparent', 'prepurchaseparent' ];

function mfsd_cm_pacing_ready() {
    return function_exists( 'mfsd_ordering_schema_ok' ) && mfsd_ordering_schema_ok();
}

/** Guard for every admin-post handler. */
function mfsd_cm_guard( $action ) {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorised', 403 );
    check_admin_referer( $action );
}

function mfsd_cm_notice( $msg, $error = false ) {
    set_transient( 'mfsd_cm_notice_' . get_current_user_id(), [ 'msg' => $msg, 'error' => $error ], 60 );
}

function mfsd_cm_show_notice() {
    $n = get_transient( 'mfsd_cm_notice_' . get_current_user_id() );
    if ( ! $n ) return;
    delete_transient( 'mfsd_cm_notice_' . get_current_user_id() );
    printf( '<div class="notice %s is-dismissible"><p>%s</p></div>', $n['error'] ? 'notice-error' : 'notice-success', wp_kses( $n['msg'], [ 'strong' => [], 'br' => [] ] ) );
}

function mfsd_cm_back( $tab, $extra = [] ) {
    wp_safe_redirect( add_query_arg( array_merge( [ 'page' => 'mfsd-course-manager', 'tab' => $tab ], $extra ), admin_url( 'admin.php' ) ) );
    exit;
}

/**
 * One clean form for a task page address (review M1): a path like /a/b/ for this site,
 * whether typed or pasted as a full URL; a full URL kept only for another domain; '' → null.
 * Moves in MFSD Ordering match on exactly this form.
 */
function mfsd_cm_clean_page_url( $in ) {
    $in = trim( (string) $in );
    if ( $in === '' ) return null;
    if ( preg_match( '#^https?://#i', $in ) ) {
        $host = strtolower( (string) parse_url( $in, PHP_URL_HOST ) );
        $home = strtolower( (string) parse_url( home_url( '/' ), PHP_URL_HOST ) );
        if ( $host !== $home ) return esc_url_raw( $in, [ 'http', 'https' ] ) ?: null;
    }
    return class_exists( 'MFSD_Page_Moves' ) ? MFSD_Page_Moves::path( $in ) : '/' . trim( preg_replace( '#/+#', '/', (string) parse_url( $in, PHP_URL_PATH ) ), '/' ) . '/';
}

/** Highest course length, for week pickers (replaces the fixed 1–6). */
function mfsd_cm_max_weeks() {
    global $wpdb;
    if ( ! mfsd_cm_pacing_ready() ) return 6;
    $n = (int) $wpdb->get_var( "SELECT MAX(length_weeks) FROM {$wpdb->prefix}mfsd_courses WHERE active = 1" );
    return max( 1, min( 52, $n ?: 6 ) );
}

function mfsd_cm_day_label( $day ) {
    $names = [ 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ];
    return 'Week ' . ( intdiv( (int) $day, 7 ) + 1 ) . ' ' . $names[ (int) $day % 7 ];
}

// ─────────────────────────────────────────────
// TAB: PACING
// ─────────────────────────────────────────────

function mfsd_cm_tab_pacing() {
    global $wpdb;
    mfsd_cm_show_notice();
    if ( ! mfsd_cm_pacing_ready() ) {
        echo '<div class="mfsd-card"><h2>Pacing</h2><p>The course tables are still updating (MFSD Ordering 2.0.0 migration). Reload this page in a moment. If this stays, check the PHP error log for "[MFSD Ordering] migration".</p></div>';
        return;
    }
    $courses   = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}mfsd_courses WHERE active = 1 ORDER BY id ASC" );
    if ( ! $courses ) { echo '<div class="mfsd-card"><p>No active courses.</p></div>'; return; }
    $course_id = isset( $_GET['course_id'] ) ? (int) $_GET['course_id'] : (int) $courses[0]->id;
    $course    = mfsd_get_course_row( $course_id ) ?: $courses[0];
    $course_id = (int) $course->id;
    $tasks     = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}mfsd_task_order WHERE course_id = %d ORDER BY sequence_order ASC, id ASC", $course_id
    ) );
    $eff = MFSD_Pacing::effective_days( array_map( function ( $t ) {
        return [ 'slug' => $t->task_slug, 'unlock_day' => $t->unlock_day, 'active' => $t->active ];
    }, $tasks ) );
    $post = esc_url( admin_url( 'admin-post.php' ) );
    ?>
    <div class="mfsd-card">
        <h2>Pacing</h2>
        <form method="get" class="mfsd-form-row">
            <input type="hidden" name="page" value="mfsd-course-manager"><input type="hidden" name="tab" value="pacing">
            <label><strong>Course:</strong>
            <select name="course_id" onchange="this.form.submit()">
                <?php foreach ( $courses as $c ) : ?>
                    <option value="<?php echo (int) $c->id; ?>" <?php selected( $c->id, $course_id ); ?>><?php echo esc_html( $c->course_name ); ?></option>
                <?php endforeach; ?>
            </select></label>
        </form>

        <form method="post" action="<?php echo $post; ?>">
            <?php wp_nonce_field( 'mfsd_cm_save_pacing' ); ?>
            <input type="hidden" name="action" value="mfsd_cm_save_pacing">
            <input type="hidden" name="course_id" value="<?php echo $course_id; ?>">

            <h3>Course settings</h3>
            <table class="form-table" role="presentation">
                <tr><th>Pacing</th><td><label><input type="checkbox" name="pacing_enabled" value="1" <?php checked( ! empty( $course->pacing_enabled ) ); ?>> Tasks unlock on the weekly schedule from each child's start date</label>
                    <p class="description">Off: tasks unlock in order only (as before). Run the Pacing check below before switching on.</p></td></tr>
                <tr><th>Unlock time</th><td><input type="time" name="unlock_time" value="<?php echo esc_attr( substr( (string) $course->unlock_time, 0, 5 ) ); ?>" required> <span class="description">UK time (site time zone: <?php echo esc_html( wp_timezone_string() ); ?>)</span>
                    <?php if ( strpos( wp_timezone_string(), '/' ) === false ) : ?><p style="color:#b32d2e;"><strong>Set Settings → General → Timezone to "London"</strong>, not a UTC offset, or summer unlocks are an hour out.</p><?php endif; ?></td></tr>
                <tr><th>Course length</th><td><input type="number" name="length_weeks" min="1" max="52" value="<?php echo (int) $course->length_weeks; ?>" class="small-text"> weeks</td></tr>
            </table>

            <h3>Task schedule</h3>
            <p class="description">Unlock day = days after the start Monday (0 = Monday week 1, 2 = Wednesday, 5 = Saturday, 7 = Monday week 2). Leave blank to open with the task before it (the HP Debate opens with the Wheel). Page address is the task's week-free page.</p>
            <table class="mfsd-table">
                <thead><tr><th style="width:40px;">Seq</th><th style="width:60px;">Week</th><th>Task</th><th style="width:110px;">Unlock day</th><th style="width:130px;">Opens</th><th>Page address</th><th style="width:60px;">Active</th></tr></thead>
                <tbody>
                <?php foreach ( $tasks as $t ) : ?>
                    <tr<?php echo $t->active ? '' : ' style="opacity:.55;"'; ?>>
                        <td><?php echo (int) $t->sequence_order; ?></td>
                        <td><?php echo (int) $t->week; ?></td>
                        <td><strong><?php echo esc_html( $t->display_name ); ?></strong><br><code><?php echo esc_html( $t->task_slug ); ?></code></td>
                        <td><input type="number" min="0" max="400" name="unlock_day[<?php echo (int) $t->id; ?>]" value="<?php echo $t->unlock_day === null ? '' : (int) $t->unlock_day; ?>" class="small-text" placeholder="same"></td>
                        <td><?php echo esc_html( mfsd_cm_day_label( $eff[ $t->task_slug ] ?? 0 ) ); ?></td>
                        <td><input type="text" name="page_url[<?php echo (int) $t->id; ?>]" value="<?php echo esc_attr( (string) $t->page_url ); ?>" class="regular-text" placeholder="/my-future-self-foundation-course/…/"></td>
                        <td><?php echo $t->active ? 'Yes' : 'No'; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p><button class="button button-primary">Save pacing</button></p>
        </form>

        <form method="post" action="<?php echo $post; ?>" onsubmit="return confirm('Set every task to the default Monday / Wednesday / Saturday schedule? The HP Debate is left to open with the Wheel.');">
            <?php wp_nonce_field( 'mfsd_cm_default_schedule' ); ?>
            <input type="hidden" name="action" value="mfsd_cm_default_schedule">
            <input type="hidden" name="course_id" value="<?php echo $course_id; ?>">
            <button class="button">Apply default schedule</button>
        </form>
    </div>

    <?php mfsd_cm_render_plan( $course_id, $tasks ); ?>
    <?php mfsd_cm_render_pacing_check( $course_id ); ?>
    <?php
}

/** Planned order: dry run, then apply (3.6, S4). */
function mfsd_cm_render_plan( $course_id, $tasks ) {
    $key  = 'mfsd_cm_plan_' . get_current_user_id();
    $last = get_transient( $key );
    $text = $last['text'] ?? implode( "\n", array_map( function ( $t ) { return "{$t->task_slug}, {$t->week}, {$t->task_no}"; }, $tasks ) );
    $post = esc_url( admin_url( 'admin-post.php' ) );
    ?>
    <div class="mfsd-card">
        <h2>Re-sequence with a dry run</h2>
        <p class="description">One task per line: <code>slug, week, task number</code>, in the new order. Every task on the course must be listed once. <strong>Check</strong> shows which enrolled children would be affected without saving. <strong>Apply</strong> saves the order; it changes what live children can open straight away.</p>
        <form method="post" action="<?php echo $post; ?>">
            <?php wp_nonce_field( 'mfsd_cm_plan' ); ?>
            <input type="hidden" name="action" value="mfsd_cm_plan">
            <input type="hidden" name="course_id" value="<?php echo (int) $course_id; ?>">
            <textarea name="plan" rows="<?php echo max( 8, count( $tasks ) + 1 ); ?>" class="large-text code"><?php echo esc_textarea( $text ); ?></textarea>
            <p>
                <button class="button" name="do" value="check">Check (dry run)</button>
                <?php if ( ! empty( $last['checked'] ) && (int) $last['course_id'] === (int) $course_id ) : ?>
                    <label style="margin-left:12px;"><input type="checkbox" name="confirm" value="1" required> I've read the dry run</label>
                    <button class="button button-primary" name="do" value="apply">Apply this order</button>
                <?php endif; ?>
            </p>
        </form>
        <?php if ( ! empty( $last['report'] ) && (int) $last['course_id'] === (int) $course_id ) : ?>
            <h3>Dry run result</h3>
            <?php mfsd_cm_report_table( $last['report'] ); ?>
        <?php endif; ?>
    </div>
    <?php
}

function mfsd_cm_render_pacing_check( $course_id ) {
    $missing = mfsd_ordering_students_missing_start( $course_id );
    ?>
    <div class="mfsd-card">
        <h2>Pacing check (current order)</h2>
        <?php if ( $missing ) : ?>
            <p style="color:#b32d2e;"><strong>Locked — no start date:</strong> <?php echo esc_html( implode( ', ', $missing ) ); ?>. Set their start dates on the Enrolments tab.</p>
        <?php endif; ?>
        <?php mfsd_cm_report_table( mfsd_ordering_pacing_check( $course_id ) ); ?>
    </div>
    <?php
}

function mfsd_cm_report_table( array $rows ) {
    if ( ! $rows ) { echo '<p>No enrolments on this course.</p>'; return; }
    echo '<table class="mfsd-table"><thead><tr><th>Child</th><th>Start date</th><th>Pacing</th><th>Problems</th><th>Next task</th><th>Opens</th></tr></thead><tbody>';
    foreach ( $rows as $r ) {
        printf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
            esc_html( $r['name'] ),
            esc_html( $r['start_date'] ?: '—' ),
            $r['override'] === 'off' ? 'Test family (off)' : 'Normal',
            $r['problems'] ? '<span style="color:#b32d2e;">' . implode( '<br>', array_map( 'esc_html', $r['problems'] ) ) . '</span>' : '<span style="color:#2e7d32;">OK</span>',
            esc_html( $r['next_task'] ?: 'All done' ),
            esc_html( $r['next_unlock_at'] ?: '—' )
        );
    }
    echo '</tbody></table>';
}

// ─────────────────────────────────────────────
// ENROLMENTS TAB ADDITIONS
// ─────────────────────────────────────────────

/** Warning list at the top of Enrolments (3.4). */
function mfsd_cm_enrolment_warnings() {
    mfsd_cm_show_notice();
    if ( ! mfsd_cm_pacing_ready() ) return;
    foreach ( mfsd_get_courses() as $c ) {
        $missing = mfsd_ordering_students_missing_start( $c->id );
        if ( ! $missing ) continue;
        printf( '<div class="notice notice-error inline"><p><strong>%s — locked, no start date:</strong> %s</p></div>',
            esc_html( $c->course_name ), esc_html( implode( ', ', $missing ) ) );
    }
}

/** Start date + pacing cells for an enrolment row. */
function mfsd_cm_enrolment_cells( $e ) {
    $ready = mfsd_cm_pacing_ready();
    $start = $ready && ! empty( $e->start_date ) ? $e->start_date : '';
    $off   = $ready && ( $e->pacing_override ?? 'none' ) === 'off';
    $post  = esc_url( admin_url( 'admin-post.php' ) );
    ob_start(); ?>
    <td>
        <form method="post" action="<?php echo $post; ?>" class="mfsd-inline-form">
            <?php wp_nonce_field( 'mfsd_cm_start_date' ); ?>
            <input type="hidden" name="action" value="mfsd_cm_start_date">
            <input type="hidden" name="student_id" value="<?php echo (int) $e->student_id; ?>">
            <input type="hidden" name="course_id" value="<?php echo (int) $e->course_id; ?>">
            <input type="date" name="start_date" value="<?php echo esc_attr( $start ); ?>" step="7" min="2026-01-05" required <?php disabled( ! $ready ); ?>>
            <button class="button button-small" name="do" value="preview" <?php disabled( ! $ready ); ?>>Change…</button>
        </form>
        <?php if ( ! $start && ! $off ) : ?><span style="color:#b32d2e;">No start date</span><?php endif; ?>
    </td>
    <td>
        <?php if ( $off ) : ?>
            <strong>Test family</strong><br><small><?php echo esc_html( (string) ( $e->override_note ?? '' ) ); ?></small>
            <form method="post" action="<?php echo $post; ?>" class="mfsd-inline-form">
                <?php wp_nonce_field( 'mfsd_cm_test_family' ); ?>
                <input type="hidden" name="action" value="mfsd_cm_test_family">
                <input type="hidden" name="mode" value="none">
                <input type="hidden" name="student_id" value="<?php echo (int) $e->student_id; ?>">
                <input type="hidden" name="course_id" value="<?php echo (int) $e->course_id; ?>">
                <button class="button button-small">Turn pacing back on</button>
            </form>
        <?php else : ?>Normal<?php endif; ?>
    </td>
    <?php
    return ob_get_clean();
}

/** Start-date change confirm panel (3.7): shows which open tasks would re-lock or unlock. */
function mfsd_cm_start_date_confirm() {
    $p = get_transient( 'mfsd_cm_start_preview_' . get_current_user_id() );
    if ( ! $p ) return;
    $u = get_userdata( $p['student_id'] );
    $post = esc_url( admin_url( 'admin-post.php' ) );
    ?>
    <div class="mfsd-card" style="border-left:4px solid #dba617;">
        <h3>Change <?php echo esc_html( $u ? $u->display_name : 'student' ); ?>'s start date to <?php echo esc_html( $p['start_date'] ); ?>?</h3>
        <?php if ( $p['preview']['relock'] ) : ?><p><strong>These open tasks would lock again:</strong> <?php echo esc_html( implode( ', ', $p['preview']['relock'] ) ); ?></p><?php endif; ?>
        <?php if ( $p['preview']['unlock'] ) : ?><p><strong>These tasks would open now:</strong> <?php echo esc_html( implode( ', ', $p['preview']['unlock'] ) ); ?></p><?php endif; ?>
        <?php if ( ! $p['preview']['relock'] && ! $p['preview']['unlock'] ) : ?><p>No task opens or locks today because of this change. Completed and started tasks are never affected.</p><?php endif; ?>
        <form method="post" action="<?php echo $post; ?>">
            <?php wp_nonce_field( 'mfsd_cm_start_date' ); ?>
            <input type="hidden" name="action" value="mfsd_cm_start_date">
            <input type="hidden" name="do" value="confirm">
            <input type="hidden" name="student_id" value="<?php echo (int) $p['student_id']; ?>">
            <input type="hidden" name="course_id" value="<?php echo (int) $p['course_id']; ?>">
            <input type="hidden" name="start_date" value="<?php echo esc_attr( $p['start_date'] ); ?>">
            <button class="button button-primary">Confirm change</button>
            <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=mfsd-course-manager&tab=enrolments&cancel_preview=1' ) ); ?>">Cancel</a>
        </form>
    </div>
    <?php
}

/** Parent links: list, add, and the test-family action (3.5, 3.7). */
function mfsd_cm_render_links() {
    global $wpdb;
    $t = "{$wpdb->prefix}mfsd_parent_student_links";
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) {
        echo '<div class="mfsd-card"><h2>Parent links</h2><p>The parent links table does not exist on this site.</p></div>';
        return;
    }
    $links = $wpdb->get_results(
        "SELECT l.*, p.display_name AS parent_name, s.display_name AS student_name
         FROM {$t} l
         JOIN {$wpdb->users} p ON p.ID = l.parent_user_id
         JOIN {$wpdb->users} s ON s.ID = l.student_user_id
         ORDER BY s.display_name, l.is_primary_contact DESC"
    );
    $parents  = get_users( [ 'role__in' => MFSD_CM_PARENT_ROLES, 'orderby' => 'display_name' ] );
    $students = get_users( [ 'role' => 'student', 'orderby' => 'display_name' ] );
    $courses  = mfsd_get_courses();
    $post     = esc_url( admin_url( 'admin-post.php' ) );
    ?>
    <div class="mfsd-card">
        <h2>Parent links</h2>
        <table class="mfsd-table">
            <thead><tr><th>Parent</th><th>Child</th><th>Primary</th><th>Status</th><th>Test family</th></tr></thead>
            <tbody>
            <?php if ( ! $links ) : ?><tr><td colspan="5" style="text-align:center;color:#999;">No links yet.</td></tr><?php endif; ?>
            <?php foreach ( $links as $l ) : ?>
                <tr>
                    <td><?php echo esc_html( $l->parent_name ); ?></td>
                    <td><?php echo esc_html( $l->student_name ); ?></td>
                    <td><?php echo ! empty( $l->is_primary_contact ) ? 'Yes' : ''; ?></td>
                    <td><?php echo esc_html( (string) $l->link_status ); ?></td>
                    <td>
                        <?php if ( mfsd_cm_pacing_ready() && $l->link_status === 'active' ) : ?>
                        <form method="post" action="<?php echo $post; ?>" class="mfsd-inline-form" onsubmit="return confirm('Turn pacing off for this child so tasks can be done back to back? Their parent emails will go to the test inbox.');">
                            <?php wp_nonce_field( 'mfsd_cm_test_family' ); ?>
                            <input type="hidden" name="action" value="mfsd_cm_test_family">
                            <input type="hidden" name="mode" value="off">
                            <input type="hidden" name="student_id" value="<?php echo (int) $l->student_user_id; ?>">
                            <input type="hidden" name="parent_id" value="<?php echo (int) $l->parent_user_id; ?>">
                            <select name="course_id"><?php foreach ( $courses as $c ) : ?><option value="<?php echo (int) $c->id; ?>"><?php echo esc_html( $c->course_name ); ?></option><?php endforeach; ?></select>
                            <input type="text" name="note" placeholder="Note" maxlength="255" style="width:120px;">
                            <button class="button button-small">Make test family</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <h3>Add parent link</h3>
        <form method="post" action="<?php echo $post; ?>" class="mfsd-form-row">
            <?php wp_nonce_field( 'mfsd_cm_add_link' ); ?>
            <input type="hidden" name="action" value="mfsd_cm_add_link">
            <select name="parent_id" required><option value="">— parent —</option>
                <?php foreach ( $parents as $p ) : ?><option value="<?php echo (int) $p->ID; ?>"><?php echo esc_html( $p->display_name . ' (' . $p->user_email . ')' ); ?></option><?php endforeach; ?>
            </select>
            <select name="student_id" required><option value="">— child —</option>
                <?php foreach ( $students as $s ) : ?><option value="<?php echo (int) $s->ID; ?>"><?php echo esc_html( $s->display_name ); ?></option><?php endforeach; ?>
            </select>
            <label><input type="checkbox" name="primary" value="1"> Primary contact</label>
            <button class="button button-primary">Add link</button>
        </form>
    </div>
    <?php
}

// ─────────────────────────────────────────────
// HANDLERS (admin-post)
// ─────────────────────────────────────────────

add_action( 'admin_post_mfsd_cm_save_pacing', function () {
    global $wpdb;
    mfsd_cm_guard( 'mfsd_cm_save_pacing' );
    $course_id = (int) ( $_POST['course_id'] ?? 0 );
    if ( ! mfsd_cm_pacing_ready() || ! mfsd_get_course_row( $course_id ) ) { mfsd_cm_notice( 'Course not found or tables still updating.', true ); mfsd_cm_back( 'pacing' ); }

    $time_in = (string) ( $_POST['unlock_time'] ?? '' );
    if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time_in ) ) {
        mfsd_cm_notice( 'Unlock time must be a time between 00:00 and 23:59. Nothing was saved.', true );
        mfsd_cm_back( 'pacing', [ 'course_id' => $course_id ] );
    }
    $time = $time_in . ':00';
    $wpdb->update( "{$wpdb->prefix}mfsd_courses", [
        'pacing_enabled' => empty( $_POST['pacing_enabled'] ) ? 0 : 1,
        'unlock_time'    => $time,
        'length_weeks'   => max( 1, min( 52, (int) ( $_POST['length_weeks'] ?? 6 ) ) ),
    ], [ 'id' => $course_id ] );
    do_action( 'mfsd_course_pacing_saved', $course_id );

    $days = (array) ( $_POST['unlock_day'] ?? [] );
    $urls = (array) ( $_POST['page_url'] ?? [] );
    foreach ( $days as $id => $v ) {
        $id = (int) $id; $v = trim( (string) $v );
        $url = mfsd_cm_clean_page_url( isset( $urls[ $id ] ) ? wp_unslash( (string) $urls[ $id ] ) : '' );
        if ( $v === '' ) {
            $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}mfsd_task_order SET unlock_day = NULL WHERE id = %d AND course_id = %d", $id, $course_id ) );
        } else {
            $wpdb->update( "{$wpdb->prefix}mfsd_task_order", [ 'unlock_day' => max( 0, min( 400, (int) $v ) ) ], [ 'id' => $id, 'course_id' => $course_id ] );
        }
        $wpdb->update( "{$wpdb->prefix}mfsd_task_order", [ 'page_url' => $url ], [ 'id' => $id, 'course_id' => $course_id ] );
    }
    mfsd_cm_notice( 'Pacing saved.' );
    mfsd_cm_back( 'pacing', [ 'course_id' => $course_id ] );
} );

add_action( 'admin_post_mfsd_cm_default_schedule', function () {
    mfsd_cm_guard( 'mfsd_cm_default_schedule' );
    $course_id = (int) ( $_POST['course_id'] ?? 0 );
    $r = mfsd_apply_default_schedule( $course_id );
    mfsd_cm_notice( is_wp_error( $r ) ? $r->get_error_message() : 'Default schedule applied.', is_wp_error( $r ) );
    mfsd_cm_back( 'pacing', [ 'course_id' => $course_id ] );
} );

add_action( 'admin_post_mfsd_cm_plan', function () {
    mfsd_cm_guard( 'mfsd_cm_plan' );
    $course_id = (int) ( $_POST['course_id'] ?? 0 );
    $text      = sanitize_textarea_field( wp_unslash( (string) ( $_POST['plan'] ?? '' ) ) );
    $parsed    = MFSD_Pacing::parse_plan( $text );
    $key       = 'mfsd_cm_plan_' . get_current_user_id();

    if ( $parsed['errors'] ) {
        set_transient( $key, [ 'text' => $text, 'course_id' => $course_id, 'checked' => false ], HOUR_IN_SECONDS );
        mfsd_cm_notice( implode( '<br>', array_map( 'esc_html', $parsed['errors'] ) ), true );
        mfsd_cm_back( 'pacing', [ 'course_id' => $course_id ] );
    }
    $slugs = array_column( $parsed['rows'], 'slug' );

    if ( ( $_POST['do'] ?? '' ) === 'apply' ) {
        $prev = get_transient( $key );
        // The dry run must be of this exact text, on this course (review S3).
        if ( empty( $_POST['confirm'] ) || empty( $prev['checked'] ) || $prev['text'] !== $text || (int) $prev['course_id'] !== $course_id ) {
            mfsd_cm_notice( 'Run the dry run on this exact order before applying it.', true );
            mfsd_cm_back( 'pacing', [ 'course_id' => $course_id ] );
        }
        $r = mfsd_apply_task_plan( $course_id, $parsed['rows'] );
        if ( is_wp_error( $r ) ) { mfsd_cm_notice( $r->get_error_message(), true ); mfsd_cm_back( 'pacing', [ 'course_id' => $course_id ] ); }
        delete_transient( $key );
        mfsd_cm_notice( 'New order saved.' );
        mfsd_cm_back( 'pacing', [ 'course_id' => $course_id ] );
    }

    // Dry run: only active tasks take part in the order check.
    global $wpdb;
    $active = $wpdb->get_col( $wpdb->prepare( "SELECT task_slug FROM {$wpdb->prefix}mfsd_task_order WHERE course_id = %d AND active = 1", $course_id ) );
    $all    = $wpdb->get_col( $wpdb->prepare( "SELECT task_slug FROM {$wpdb->prefix}mfsd_task_order WHERE course_id = %d", $course_id ) );
    $gap    = array_merge( array_diff( $all, $slugs ), array_diff( $slugs, $all ) );
    $report = mfsd_ordering_pacing_check( $course_id, array_values( array_intersect( $slugs, $active ) ) );
    set_transient( $key, [ 'text' => $text, 'course_id' => $course_id, 'checked' => ! $gap, 'report' => $report ], HOUR_IN_SECONDS );
    mfsd_cm_notice( $gap ? 'Every task on the course must be listed once. Check: ' . esc_html( implode( ', ', $gap ) ) : 'Dry run done. Nothing has been saved.', (bool) $gap );
    mfsd_cm_back( 'pacing', [ 'course_id' => $course_id ] );
} );

add_action( 'admin_post_mfsd_cm_start_date', function () {
    mfsd_cm_guard( 'mfsd_cm_start_date' );
    $student_id = (int) ( $_POST['student_id'] ?? 0 );
    $course_id  = (int) ( $_POST['course_id'] ?? 0 );
    $date       = sanitize_text_field( (string) ( $_POST['start_date'] ?? '' ) );
    $key        = 'mfsd_cm_start_preview_' . get_current_user_id();

    if ( ! MFSD_Pacing::is_monday( $date, wp_timezone() ) ) { mfsd_cm_notice( 'The start date must be a Monday.', true ); mfsd_cm_back( 'enrolments' ); }

    if ( ( $_POST['do'] ?? '' ) === 'confirm' ) {
        delete_transient( $key );
        $r = mfsd_set_start_date( $student_id, $course_id, $date );
        mfsd_cm_notice( is_wp_error( $r ) ? $r->get_error_message() : 'Start date changed to ' . esc_html( $date ) . '.', is_wp_error( $r ) );
        mfsd_cm_back( 'enrolments' );
    }
    set_transient( $key, [ 'student_id' => $student_id, 'course_id' => $course_id, 'start_date' => $date,
        'preview' => mfsd_preview_start_date_change( $student_id, $course_id, $date ) ], 10 * MINUTE_IN_SECONDS );
    mfsd_cm_back( 'enrolments' );
} );

add_action( 'admin_post_mfsd_cm_test_family', function () {
    mfsd_cm_guard( 'mfsd_cm_test_family' );
    global $wpdb;
    $student_id = (int) ( $_POST['student_id'] ?? 0 );
    $course_id  = (int) ( $_POST['course_id'] ?? 0 );
    $parent_id  = (int) ( $_POST['parent_id'] ?? 0 );
    $mode       = ( $_POST['mode'] ?? '' ) === 'off' ? 'off' : 'none';

    if ( $mode === 'off' ) {
        // Only a child actually linked to the chosen parent (3.5).
        $linked = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}mfsd_parent_student_links WHERE parent_user_id = %d AND student_user_id = %d AND link_status = 'active'",
            $parent_id, $student_id
        ) );
        if ( ! $linked ) { mfsd_cm_notice( 'That child is not linked to that parent.', true ); mfsd_cm_back( 'enrolments' ); }
    }
    $r = mfsd_set_pacing_override( $student_id, $course_id, $mode, $parent_id, sanitize_text_field( wp_unslash( (string) ( $_POST['note'] ?? '' ) ) ) );
    mfsd_cm_notice( is_wp_error( $r ) ? $r->get_error_message() : ( $mode === 'off' ? 'Test family on: pacing off for this child.' : 'Pacing back on for this child.' ), is_wp_error( $r ) );
    mfsd_cm_back( 'enrolments' );
} );

add_action( 'admin_post_mfsd_cm_add_link', function () {
    mfsd_cm_guard( 'mfsd_cm_add_link' );
    global $wpdb;
    $t          = "{$wpdb->prefix}mfsd_parent_student_links";
    $parent_id  = (int) ( $_POST['parent_id'] ?? 0 );
    $student_id = (int) ( $_POST['student_id'] ?? 0 );
    $primary    = empty( $_POST['primary'] ) ? 0 : 1;
    $p = get_userdata( $parent_id ); $s = get_userdata( $student_id );

    if ( ! $p || ! array_intersect( MFSD_CM_PARENT_ROLES, (array) $p->roles ) ) { mfsd_cm_notice( 'Pick a parent account.', true ); mfsd_cm_back( 'enrolments' ); }
    if ( ! $s || ! in_array( 'student', (array) $s->roles, true ) )            { mfsd_cm_notice( 'Pick a student account.', true ); mfsd_cm_back( 'enrolments' ); }
    $dup = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE parent_user_id = %d AND student_user_id = %d", $parent_id, $student_id ) );
    if ( $dup ) { mfsd_cm_notice( 'That parent is already linked to that child.', true ); mfsd_cm_back( 'enrolments' ); }

    if ( $primary ) $wpdb->update( $t, [ 'is_primary_contact' => 0 ], [ 'student_user_id' => $student_id ] ); // one primary per child
    $ok = $wpdb->insert( $t, [
        'parent_user_id'     => $parent_id,
        'student_user_id'    => $student_id,
        'link_status'        => 'active',
        'is_primary_contact' => $primary,
    ] );
    mfsd_cm_notice( $ok ? 'Link added.' : 'Could not add the link: ' . esc_html( $wpdb->last_error ), ! $ok );
    mfsd_cm_back( 'enrolments' );
} );
