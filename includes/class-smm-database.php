<?php
class SMM_Database {

    public static function activate() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $matches      = $wpdb->prefix . 'soccer_matches';
        $players      = $wpdb->prefix . 'soccer_players';
        $teams        = $wpdb->prefix . 'soccer_teams';
        $locations    = $wpdb->prefix . 'soccer_locations';
        $attendance   = $wpdb->prefix . 'soccer_attendance';
        $competitions = $wpdb->prefix . 'soccer_competitions';
        $leagues      = $wpdb->prefix . 'soccer_leagues';
        $team_locations = $wpdb->prefix . 'soccer_team_locations';

        $sql_leagues = "CREATE TABLE $leagues (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            league_name varchar(150) NOT NULL,
            season varchar(50) DEFAULT '',
            age_group varchar(50) DEFAULT '',
            color varchar(7) DEFAULT '#0d6efd',
            logo_id bigint(20) DEFAULT 0,
            notes text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY league_name (league_name)
        ) $charset_collate;";

        $sql_competitions = "CREATE TABLE $competitions (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            competition_name varchar(150) NOT NULL,
            short_label varchar(50) DEFAULT '',
            season varchar(50) DEFAULT '',
            age_group varchar(50) DEFAULT '',
            color varchar(7) DEFAULT '#0d6efd',
            league_id mediumint(9) DEFAULT 0,
            location_id mediumint(9) DEFAULT 0,
            periods smallint DEFAULT 2,
            period_minutes smallint DEFAULT 45,
            break_minutes smallint DEFAULT 5,
            halftime_minutes smallint DEFAULT 15,
            water_break_minutes smallint DEFAULT 0,
            notes text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY competition_name (competition_name),
            KEY league_id (league_id),
            KEY location_id (location_id)
        ) $charset_collate;";

        $sql_teams = "CREATE TABLE $teams (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            team_name varchar(150) NOT NULL,
            team_logo_id bigint(20) DEFAULT 0,
            default_duration smallint DEFAULT NULL,
            league_id mediumint(9) DEFAULT 0,
            is_placeholder tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY team_name (team_name),
            KEY league_id (league_id),
            KEY is_placeholder (is_placeholder)
        ) $charset_collate;";

        $sql_players = "CREATE TABLE $players (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            player_name varchar(100) NOT NULL,
            player_email varchar(150) DEFAULT '',
            team_id mediumint(9) DEFAULT 0,
            availability varchar(20) DEFAULT 'available',
            is_active tinyint(1) DEFAULT 1,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY player_name (player_name),
            KEY team_id (team_id)
        ) $charset_collate;";

        $sql_locations = "CREATE TABLE $locations (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            location_name varchar(200) NOT NULL,
            location_address varchar(255) DEFAULT '',
            latitude decimal(10,7) DEFAULT NULL,
            longitude decimal(10,7) DEFAULT NULL,
            travel_buffer_minutes smallint DEFAULT 30,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY location_name (location_name)
        ) $charset_collate;";

        $sql_matches = "CREATE TABLE $matches (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            match_date date NOT NULL,
            match_time time NULL DEFAULT NULL,
            match_duration smallint DEFAULT NULL,
            home_team_id mediumint(9) DEFAULT 0,
            away_team_id mediumint(9) DEFAULT 0,
            home_team varchar(150) DEFAULT '',
            away_team varchar(150) DEFAULT '',
            location_id mediumint(9) DEFAULT 0,
            location varchar(255) NOT NULL,
            status varchar(20) DEFAULT 'scheduled',
            competition_id mediumint(9) DEFAULT 0,
            competition varchar(150) DEFAULT '',
            round varchar(50) DEFAULT '',
            notes text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY match_date (match_date),
            KEY location_id (location_id),
            KEY status (status),
            KEY competition_id (competition_id)
        ) $charset_collate;";

        $sql_attendance = "CREATE TABLE $attendance (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            match_id mediumint(9) NOT NULL,
            player_id mediumint(9) NOT NULL,
            attending tinyint(1) DEFAULT 1,
            status varchar(20) NOT NULL DEFAULT 'going',
            auto_added tinyint(1) DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY match_player (match_id, player_id),
            KEY match_id (match_id),
            KEY player_id (player_id),
            KEY status (status)
        ) $charset_collate;";

        $sql_team_locations = "CREATE TABLE $team_locations (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            team_id mediumint(9) NOT NULL,
            location_id mediumint(9) NOT NULL,
            is_primary tinyint(1) DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY team_location (team_id, location_id),
            KEY team_id (team_id),
            KEY location_id (location_id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql_leagues);
        dbDelta($sql_competitions);
        dbDelta($sql_teams);
        dbDelta($sql_players);
        dbDelta($sql_locations);
        dbDelta($sql_matches);
        dbDelta($sql_attendance);
        dbDelta($sql_team_locations);

        // dbDelta does not reliably apply nullability-only changes.
        // Force the match_time column to be nullable once, guarded so it
        // only runs if the column isn't already nullable.
        self::ensure_match_time_nullable();

        // Backfill defaults
        $wpdb->query("UPDATE $matches SET status = 'scheduled' WHERE status IS NULL OR status = ''");
        $wpdb->query("UPDATE $players SET availability = 'available' WHERE availability IS NULL OR availability = ''");
        $wpdb->query("UPDATE $competitions SET periods = 2 WHERE periods IS NULL");
        $wpdb->query("UPDATE $competitions SET period_minutes = 45 WHERE period_minutes IS NULL");
        $wpdb->query("UPDATE $competitions SET break_minutes = 5 WHERE break_minutes IS NULL");
        $wpdb->query("UPDATE $competitions SET halftime_minutes = 15 WHERE halftime_minutes IS NULL");
        $wpdb->query("UPDATE $competitions SET water_break_minutes = 0 WHERE water_break_minutes IS NULL");
        $wpdb->query("UPDATE $leagues SET logo_id = 0 WHERE logo_id IS NULL");
        $wpdb->query("UPDATE $attendance SET status = 'going' WHERE status IS NULL OR status = ''");
        $wpdb->query("UPDATE $competitions SET location_id = 0 WHERE location_id IS NULL");

        // Legacy migrations
        self::migrate_legacy_competitions();
        self::seed_default_placeholder_team();
    }

    /**
     * dbDelta silently ignores MODIFY clauses that only change NULLability.
     * This method inspects the current schema and issues a direct ALTER TABLE
     * once, so TBD matches can actually be stored as NULL.
     */
    private static function ensure_match_time_nullable() {
        global $wpdb;
        $table = $wpdb->prefix . 'soccer_matches';

        $col = $wpdb->get_row($wpdb->prepare(
            "SHOW COLUMNS FROM `$table` LIKE %s", 'match_time'
        ));
        if (!$col) return; // table missing — nothing to do

        // Already nullable — nothing to do
        if (strtoupper($col->Null) === 'YES') return;

        // Force the change
        $wpdb->query("ALTER TABLE `$table` MODIFY `match_time` TIME NULL DEFAULT NULL");

        if ($wpdb->last_error) {
            error_log('[SMM] Could not make match_time nullable: ' . $wpdb->last_error);
        } else {
            error_log('[SMM] match_time column changed to NULL-able.');
        }
    }

    private static function migrate_legacy_competitions() {
        global $wpdb;
        $matches = $wpdb->prefix . 'soccer_matches';
        $comps   = $wpdb->prefix . 'soccer_competitions';

        $rows = $wpdb->get_results(
            "SELECT DISTINCT competition FROM $matches 
             WHERE competition IS NOT NULL 
               AND competition != '' 
               AND (competition_id IS NULL OR competition_id = 0)"
        );
        if (!$rows) return;

        foreach ($rows as $r) {
            $name = trim($r->competition);
            if (!$name) continue;

            $id = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $comps WHERE competition_name = %s", $name
            ));
            if (!$id) {
                $wpdb->insert($comps, array(
                    'competition_name' => sanitize_text_field($name),
                ));
                $id = $wpdb->insert_id;
            }
            if ($id) {
                $wpdb->update(
                    $matches,
                    array('competition_id' => intval($id)),
                    array('competition' => $name),
                    array('%d'),
                    array('%s')
                );
            }
        }
    }

    private static function seed_default_placeholder_team() {
        global $wpdb;
        $table = $wpdb->prefix . 'soccer_teams';

        $exists = $wpdb->get_var(
            "SELECT id FROM $table WHERE is_placeholder = 1 LIMIT 1"
        );
        if ($exists) return;

        // If a team named 'TBD' already exists, mark it as a placeholder; otherwise insert it.
        $tbd_id = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table WHERE team_name = %s", 'TBD'
        ));

        if ($tbd_id) {
            $wpdb->update($table, array('is_placeholder' => 1), array('id' => intval($tbd_id)));
        } else {
            $wpdb->insert($table, array(
                'team_name'      => 'TBD',
                'is_placeholder' => 1,
                'league_id'      => 0,
            ));
        }
    }

    public static function get_matches($args = array()) {
        global $wpdb;
        $table = $wpdb->prefix . 'soccer_matches';

        $defaults = array(
            'orderby' => 'match_date, match_time',
            'order'   => 'ASC',
            'limit' => -1,
            'where' => '',
            'search' => '',
            'date_from' => '',
            'date_to' => '',
            'team_id' => 0,
            'location_id' => 0,
            'status' => '',
            'competition_id' => 0,
        );
        $args = wp_parse_args($args, $defaults);

        $conds = array();
        $params = array();

        if (!empty($args['where'])) {
            $conds[] = '(' . $args['where'] . ')';
        }
        if (!empty($args['search'])) {
            $like = '%' . $wpdb->esc_like($args['search']) . '%';
            $conds[] = '(home_team LIKE %s OR away_team LIKE %s OR competition LIKE %s OR location LIKE %s OR notes LIKE %s OR round LIKE %s)';
            $params[] = $like; $params[] = $like; $params[] = $like;
            $params[] = $like; $params[] = $like; $params[] = $like;
        }
        if (!empty($args['date_from'])) {
            $conds[] = 'match_date >= %s';
            $params[] = $args['date_from'];
        }
        if (!empty($args['date_to'])) {
            $conds[] = 'match_date <= %s';
            $params[] = $args['date_to'];
        }
        if (!empty($args['team_id'])) {
            $conds[] = '(home_team_id = %d OR away_team_id = %d)';
            $params[] = intval($args['team_id']); $params[] = intval($args['team_id']);
        }
        if (!empty($args['location_id'])) {
            $conds[] = 'location_id = %d';
            $params[] = intval($args['location_id']);
        }
        if (!empty($args['status'])) {
            $conds[] = 'status = %s';
            $params[] = $args['status'];
        }
        if (!empty($args['competition_id'])) {
            $conds[] = 'competition_id = %d';
            $params[] = intval($args['competition_id']);
        }

        // Safe multi-column ORDER BY
        $allowed_cols = array(
            'id', 'match_date', 'match_time', 'match_duration',
            'home_team', 'away_team', 'location', 'status',
            'competition', 'round', 'created_at',
        );
        $order = (strtoupper($args['order']) === 'DESC') ? 'DESC' : 'ASC';

        $requested = array();
        foreach (array_map('trim', explode(',', $args['orderby'])) as $col) {
            if (in_array($col, $allowed_cols, true)) $requested[] = $col;
        }
        if (empty($requested)) $requested = array('match_date', 'match_time');

        if (!in_array('match_date', $requested, true) && $requested !== array('id')) {
            $requested[] = 'match_date';
        }
        if (in_array('match_date', $requested, true)
            && !in_array('match_time', $requested, true)) {
            $requested[] = 'match_time';
        }
        $requested = array_values(array_unique($requested));

        $orderby_parts = array();
        foreach ($requested as $col) $orderby_parts[] = $col . ' ' . $order;

        $sql = "SELECT * FROM $table";
        if ($conds) $sql .= ' WHERE ' . implode(' AND ', $conds);
        if ($params) $sql = $wpdb->prepare($sql, $params);
        $sql .= ' ORDER BY ' . implode(', ', $orderby_parts);
        if ($args['limit'] > 0) $sql .= " LIMIT " . intval($args['limit']);

        return $wpdb->get_results($sql);
    }

    public static function get_match($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}soccer_matches WHERE id = %d", $id
        ));
    }

    public static function insert_match($data) {
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'soccer_matches', $data);
        return $wpdb->insert_id;
    }

    public static function update_match($id, $data) {
        global $wpdb;
        return $wpdb->update($wpdb->prefix . 'soccer_matches', $data, array('id' => $id));
    }

    public static function delete_match($id) {
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'soccer_attendance', array('match_id' => $id), array('%d'));
        return $wpdb->delete($wpdb->prefix . 'soccer_matches', array('id' => $id), array('%d'));
    }

        /**
     * Returns all attendance rows for a match, joined with player + team info.
     * Sorted so going → maybe → not_going appear in a stable order.
     */
    public static function get_attendance($match_id) {
        global $wpdb;
        $att = $wpdb->prefix . 'soccer_attendance';
        $pl  = $wpdb->prefix . 'soccer_players';
        $tm  = $wpdb->prefix . 'soccer_teams';

        return $wpdb->get_results($wpdb->prepare(
            "SELECT a.*, p.player_name, p.team_id, p.availability,
                    t.team_name, t.team_logo_id
             FROM $att a
             JOIN $pl p ON p.id = a.player_id
             LEFT JOIN $tm t ON t.id = p.team_id
             WHERE a.match_id = %d
             ORDER BY 
                FIELD(a.status, 'going', 'maybe', 'not_going'),
                p.player_name ASC",
            $match_id
        ));
    }

    /**
     * Player IDs on a match that count for conflict detection.
     * Only 'going' and 'maybe' count — 'not_going' players are excluded,
     * as are players whose own availability is 'unavailable' or 'injured'.
     */
    public static function get_attending_player_ids($match_id) {
        global $wpdb;
        $att = $wpdb->prefix . 'soccer_attendance';
        $pl  = $wpdb->prefix . 'soccer_players';

        return $wpdb->get_col($wpdb->prepare(
            "SELECT a.player_id
             FROM $att a
             JOIN $pl p ON p.id = a.player_id
             WHERE a.match_id = %d
               AND a.status IN ('going', 'maybe')
               AND p.availability IN ('available', 'maybe')",
            $match_id
        ));
    }

    /**
     * Save attendance for a match.
     *
     * $attendance is an array of ['player_id' => int, 'status' => 'going'|'maybe'|'not_going']
     * $auto_player_ids is a list of player IDs auto-added from team rosters —
     * they get status 'going' unless already set explicitly.
     *
     * Only 'not_going' rows keep their exclusion; every other state counts.
     */
    public static function set_attendance($match_id, $attendance = array(), $auto_player_ids = array()) {
        global $wpdb;
        $table = $wpdb->prefix . 'soccer_attendance';
        $match_id = intval($match_id);

        // Clear existing
        $wpdb->delete($table, array('match_id' => $match_id), array('%d'));

        // Normalize: player_id => status
        $by_player = array();
        foreach ((array) $attendance as $row) {
            if (is_array($row)) {
                $pid = intval($row['player_id'] ?? 0);
                $status = self::sanitize_attendance_status($row['status'] ?? 'going');
            } else {
                // Backward-compat: bare player IDs from old callers
                $pid = intval($row);
                $status = 'going';
            }
            if ($pid) $by_player[$pid] = $status;
        }

        // Auto-added players get 'going' unless already in the map
        foreach ((array) $auto_player_ids as $pid) {
            $pid = intval($pid);
            if ($pid && !isset($by_player[$pid])) {
                $by_player[$pid] = 'going';
            }
        }

        // Insert
        foreach ($by_player as $pid => $status) {
            $wpdb->insert($table, array(
                'match_id'   => $match_id,
                'player_id'  => $pid,
                'attending'  => $status === 'not_going' ? 0 : 1, // legacy mirror
                'status'     => $status,
                'auto_added' => in_array($pid, array_map('intval', (array) $auto_player_ids), true) ? 1 : 0,
            ));
        }
    }

    private static function sanitize_attendance_status($status) {
        $status = sanitize_key($status);
        return in_array($status, array('going', 'maybe', 'not_going'), true)
            ? $status
            : 'going';
    }
}