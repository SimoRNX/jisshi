<?php
declare(strict_types=1);

/*
 * Jisshi application package.
 * Questo file fa parte del pacchetto scaricato dal bootstrap index.php:
 * l'applicazione non vive più in un unico file. Template/componenti sono
 * funzioni PHP modulari e CSS/JS/Bootstrap sono asset separati in public/.
 */

const JISSHI_VERSION = '0.8.0';
if (!defined('JISSHI_ROOT')) define('JISSHI_ROOT', dirname(__DIR__, 3));
if (!defined('CONFIG_FILE')) define('CONFIG_FILE', JISSHI_ROOT . '/jisshi-config.php');

function h(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function jisshi_redirect(string $url): never { header('Location: ' . $url); exit; }
function jisshi_now(): string { return date('Y-m-d H:i:s'); }
function token(int $bytes = 32): string { return bin2hex(random_bytes($bytes)); }
function starts_with(string $haystack, string $needle): bool { return str_starts_with($haystack, $needle); }
function is_https(): bool {
    if(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    static $trustedProxy=null;
    if($trustedProxy===null){
        $trustedProxy=false;
        if(is_file(CONFIG_FILE)){
            $cfg=require CONFIG_FILE;
            $trustedProxy=is_array($cfg)&&!empty($cfg['trusted_proxy']);
        }
    }
    return $trustedProxy && (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}
function csp_nonce(): string {
    static $nonce = null;
    if ($nonce === null) $nonce = base64_encode(random_bytes(18));
    return $nonce;
}
function security_headers(bool $private = true): void {
    if (headers_sent()) return;
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . csp_nonce() . "'; style-src 'self'; img-src 'self' data:; font-src 'self' data:; connect-src 'self'; manifest-src 'self'; worker-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('X-Permitted-Cross-Domain-Policies: none');
    if (is_https()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    if ($private) header('Cache-Control: no-store, private');
}
function clean_text(mixed $value, int $max, string $label, bool $required = true): string {
    $text = trim((string)$value);
    if ($required && $text === '') throw new \App\Exceptions\JisshiValidationException($label . ' è obbligatorio.');
    if (mb_strlen($text) > $max) throw new \App\Exceptions\JisshiValidationException($label . ' è troppo lungo.');
    return $text;
}
function valid_email(string $email): string {
    $email = strtolower(clean_text($email, 190, 'Email'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new \App\Exceptions\JisshiValidationException('Email non valida.');
    return $email;
}
function validate_password(string $password): void {
    if (strlen($password) < 12 || strlen($password) > 200
        || !preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password)
        || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
        throw new \App\Exceptions\JisshiValidationException('La password deve avere almeno 12 caratteri, con maiuscola, minuscola, numero e simbolo.');
    }
}
function valid_date(string $date, string $label): string {
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) throw new \App\Exceptions\JisshiValidationException($label . ' non è valida.');
    return $date;
}
function csv_safe(mixed $value): string {
    $text = (string)$value;
    return preg_match('/^[\s]*[=+\-@\t\r]/', $text) ? "'" . $text : $text;
}
function rotate_csrf(): void { $_SESSION['csrf'] = token(24); }

function jisshi_config(): ?array {
    if (!is_file(CONFIG_FILE)) return null;
    $config = require CONFIG_FILE;
    return is_array($config) ? $config : null;
}

function db(array $config): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['db_host'], (int)($config['db_port'] ?? 3306), $config['db_name']);
    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function table(array $config, string $name): string {
    if (!preg_match('/^[a-z_]+$/', $name)) throw new InvalidArgumentException('Tabella non valida.');
    $prefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($config['db_prefix'] ?? 'jisshi_'));
    return '`' . $prefix . $name . '`';
}

function schema_sql(array $config): array {
    $t = fn(string $n): string => table($config, $n);
    return [
        "CREATE TABLE IF NOT EXISTS {$t('settings')} (k VARCHAR(120) PRIMARY KEY, v TEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('identities')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, name VARCHAR(190) NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'active', is_demo TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, updated_at DATETIME NULL, KEY idx_identity_status (status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('platform_roles')} (identity_id BIGINT UNSIGNED NOT NULL, role VARCHAR(40) NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (identity_id, role), KEY idx_platform_role (role)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('tenants')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL, code VARCHAR(30) NOT NULL UNIQUE, type VARCHAR(40) NOT NULL DEFAULT 'statale', status VARCHAR(30) NOT NULL DEFAULT 'active', is_demo TINYINT(1) NOT NULL DEFAULT 0, levels VARCHAR(500) NULL, campuses VARCHAR(500) NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL, KEY idx_tenant_status (status), KEY idx_tenant_demo (is_demo)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('memberships')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identity_id BIGINT UNSIGNED NOT NULL, tenant_id BIGINT UNSIGNED NOT NULL, campus_id BIGINT UNSIGNED NOT NULL DEFAULT 0, role VARCHAR(40) NOT NULL, label VARCHAR(190) NULL, status VARCHAR(30) NOT NULL DEFAULT 'active', valid_from DATE NULL, valid_to DATE NULL, created_at DATETIME NULL, updated_at DATETIME NULL, UNIQUE KEY uq_membership (identity_id, tenant_id, role, campus_id), KEY idx_membership_tenant (tenant_id,status), KEY idx_membership_identity (identity_id,status), KEY idx_membership_campus (tenant_id,campus_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('classes')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, campus_id BIGINT UNSIGNED NOT NULL DEFAULT 0, academic_year_id BIGINT UNSIGNED NOT NULL DEFAULT 0, code VARCHAR(40) NULL, name VARCHAR(80) NOT NULL, level VARCHAR(80) NULL, section VARCHAR(40) NULL, group_type VARCHAR(30) NOT NULL DEFAULT 'class', level_code VARCHAR(40) NULL, grade_year INT NULL, study_track_code VARCHAR(60) NULL, study_track_name VARCHAR(190) NULL, status VARCHAR(30) NOT NULL DEFAULT 'active', capacity INT NULL, coordinator_person_id BIGINT UNSIGNED NULL, search_name VARCHAR(190) NULL, created_at DATETIME NULL, updated_at DATETIME NULL, UNIQUE KEY uq_class (tenant_id, academic_year_id, campus_id, name), UNIQUE KEY uq_class_tenant_id (tenant_id,id), KEY idx_class_tenant (tenant_id,status), KEY idx_class_campus (tenant_id,campus_id,academic_year_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('subjects')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, code VARCHAR(40) NULL, name VARCHAR(120) NOT NULL, level_code VARCHAR(40) NULL, competition_class VARCHAR(30) NULL, reference_code VARCHAR(80) NULL, status VARCHAR(30) NOT NULL DEFAULT 'active', created_at DATETIME NULL, updated_at DATETIME NULL, UNIQUE KEY uq_subject (tenant_id, name), UNIQUE KEY uq_subject_tenant_id (tenant_id,id), KEY idx_subject_tenant (tenant_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('students')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, person_id BIGINT UNSIGNED NULL, class_id BIGINT UNSIGNED NULL, identity_id BIGINT UNSIGNED NULL, code VARCHAR(60) NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, birth_date DATE NULL, status VARCHAR(30) NOT NULL DEFAULT 'active', search_name VARCHAR(220) NULL, created_at DATETIME NULL, updated_at DATETIME NULL, UNIQUE KEY uq_student_tenant_id (tenant_id,id), UNIQUE KEY uq_student_code (tenant_id,code), KEY idx_student_tenant_class (tenant_id, class_id,status), KEY idx_student_identity (identity_id), KEY idx_student_person (tenant_id,person_id), KEY idx_student_search (tenant_id,search_name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('guardians')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, person_id BIGINT UNSIGNED NULL, identity_id BIGINT UNSIGNED NULL, student_id BIGINT UNSIGNED NOT NULL, relation VARCHAR(80) NOT NULL DEFAULT 'Genitore', relation_type VARCHAR(40) NOT NULL DEFAULT 'parent', is_primary TINYINT(1) NOT NULL DEFAULT 0, parental_responsibility TINYINT(1) NOT NULL DEFAULT 1, can_pickup TINYINT(1) NOT NULL DEFAULT 0, can_view_grades TINYINT(1) NOT NULL DEFAULT 1, can_receive_communications TINYINT(1) NOT NULL DEFAULT 1, emergency_priority INT NULL, status VARCHAR(30) NOT NULL DEFAULT 'active', valid_from DATE NULL, valid_to DATE NULL, created_at DATETIME NULL, updated_at DATETIME NULL, UNIQUE KEY uq_guardian (tenant_id, identity_id, student_id), KEY idx_guardian_identity (identity_id,status), KEY idx_guardian_person (tenant_id,person_id,status), KEY idx_guardian_student (tenant_id,student_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('assignments')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, identity_id BIGINT UNSIGNED NOT NULL, person_id BIGINT UNSIGNED NULL, campus_id BIGINT UNSIGNED NOT NULL DEFAULT 0, academic_year_id BIGINT UNSIGNED NOT NULL DEFAULT 0, class_id BIGINT UNSIGNED NOT NULL, subject_id BIGINT UNSIGNED NOT NULL, assignment_role VARCHAR(40) NOT NULL DEFAULT 'teacher', status VARCHAR(30) NOT NULL DEFAULT 'active', valid_from DATE NULL, valid_to DATE NULL, weekly_hours DECIMAL(5,2) NULL, created_at DATETIME NULL, updated_at DATETIME NULL, UNIQUE KEY uq_assignment (tenant_id, identity_id, class_id, subject_id, assignment_role, academic_year_id), KEY idx_assignment_teacher (tenant_id, identity_id,status), KEY idx_assignment_class (tenant_id,class_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('tenant_levels')} (tenant_id BIGINT UNSIGNED NOT NULL, level_code VARCHAR(40) NOT NULL, source VARCHAR(40) NOT NULL DEFAULT 'manual', status VARCHAR(30) NOT NULL DEFAULT 'active', created_at DATETIME NULL, updated_at DATETIME NULL, PRIMARY KEY (tenant_id,level_code), KEY idx_tenant_level (level_code,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('campuses')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, code VARCHAR(40) NOT NULL, name VARCHAR(190) NOT NULL, address VARCHAR(255) NULL, city VARCHAR(120) NULL, postal_code VARCHAR(20) NULL, phone VARCHAR(60) NULL, email VARCHAR(190) NULL, reference_code VARCHAR(80) NULL, municipality_code VARCHAR(20) NULL, province VARCHAR(160) NULL, region VARCHAR(160) NULL, is_primary TINYINT(1) NOT NULL DEFAULT 0, primary_tenant_id BIGINT UNSIGNED GENERATED ALWAYS AS (IF(is_primary=1,tenant_id,NULL)) STORED, status VARCHAR(30) NOT NULL DEFAULT 'active', created_at DATETIME NULL, updated_at DATETIME NULL, UNIQUE KEY uq_campus_code (tenant_id,code), UNIQUE KEY uq_campus_tenant_id (tenant_id,id), UNIQUE KEY uq_campus_primary (primary_tenant_id), KEY idx_campus_tenant (tenant_id,status,is_primary)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('academic_years')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, label VARCHAR(30) NOT NULL, starts_on DATE NOT NULL, ends_on DATE NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'active', is_current TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NULL, updated_at DATETIME NULL, UNIQUE KEY uq_year_label (tenant_id,label), UNIQUE KEY uq_year_tenant_id (tenant_id,id), KEY idx_year_tenant (tenant_id,status,is_current)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('people')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, identity_id BIGINT UNSIGNED NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, birth_date DATE NULL, birth_place VARCHAR(160) NULL, fiscal_code_hash CHAR(64) NULL, email VARCHAR(190) NULL, phone VARCHAR(60) NULL, address VARCHAR(255) NULL, city VARCHAR(120) NULL, postal_code VARCHAR(20) NULL, person_type VARCHAR(40) NOT NULL DEFAULT 'other', status VARCHAR(30) NOT NULL DEFAULT 'active', search_name VARCHAR(240) NULL, created_at DATETIME NULL, updated_at DATETIME NULL, UNIQUE KEY uq_person_tenant_id (tenant_id,id), UNIQUE KEY uq_person_fiscal (tenant_id,fiscal_code_hash), UNIQUE KEY uq_person_identity (tenant_id,identity_id), KEY idx_person_tenant (tenant_id,status,person_type), KEY idx_person_search (tenant_id,search_name), KEY idx_person_email (tenant_id,email)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('enrollments')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, student_id BIGINT UNSIGNED NOT NULL, class_id BIGINT UNSIGNED NULL, campus_id BIGINT UNSIGNED NOT NULL DEFAULT 0, academic_year_id BIGINT UNSIGNED NOT NULL DEFAULT 0, status VARCHAR(30) NOT NULL DEFAULT 'active', enrollment_type VARCHAR(40) NOT NULL DEFAULT 'ordinary', valid_from DATE NOT NULL, valid_to DATE NULL, previous_class_id BIGINT UNSIGNED NULL, source VARCHAR(60) NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NULL, updated_at DATETIME NULL, KEY idx_enrollment_student (tenant_id,student_id,status,valid_from), KEY idx_enrollment_class (tenant_id,class_id,status), KEY idx_enrollment_year (tenant_id,academic_year_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('invitations')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, identity_id BIGINT UNSIGNED NULL, person_id BIGINT UNSIGNED NULL, student_id BIGINT UNSIGNED NULL, email VARCHAR(190) NOT NULL, role VARCHAR(40) NOT NULL, campus_id BIGINT UNSIGNED NOT NULL DEFAULT 0, relation_type VARCHAR(40) NULL, token_hash CHAR(64) NOT NULL UNIQUE, status VARCHAR(30) NOT NULL DEFAULT 'pending', expires_at DATETIME NOT NULL, accepted_at DATETIME NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL, KEY idx_invitation_tenant (tenant_id,status,expires_at), KEY idx_invitation_email (email,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('entity_history')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, entity_type VARCHAR(60) NOT NULL, entity_id BIGINT UNSIGNED NOT NULL, event VARCHAR(80) NOT NULL, valid_from DATE NULL, valid_to DATE NULL, actor_id BIGINT UNSIGNED NULL, details VARCHAR(255) NULL, created_at DATETIME NOT NULL, KEY idx_history_entity (tenant_id,entity_type,entity_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('school_profiles')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, campus_id BIGINT UNSIGNED NOT NULL DEFAULT 0, level_code VARCHAR(40) NOT NULL, school_type VARCHAR(40) NOT NULL DEFAULT 'statale', years_count INT NOT NULL DEFAULT 5, sections VARCHAR(100) NOT NULL DEFAULT 'A', study_track_code VARCHAR(60) NULL, study_track_name VARCHAR(190) NULL, default_capacity INT NULL, workflow VARCHAR(100) NOT NULL DEFAULT 'standard', source_reference_code VARCHAR(60) NULL, inherited_from VARCHAR(40) NOT NULL DEFAULT 'preset', overrides TEXT NULL, status VARCHAR(30) NOT NULL DEFAULT 'active', created_at DATETIME NULL, updated_at DATETIME NULL, UNIQUE KEY uq_profile (tenant_id,campus_id,level_code,study_track_code), KEY idx_profile_tenant (tenant_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('reference_sources')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(80) NOT NULL, name VARCHAR(190) NOT NULL, source_url VARCHAR(500) NULL, license VARCHAR(120) NULL, version VARCHAR(80) NOT NULL, data_date DATE NULL, checksum CHAR(64) NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'active', format VARCHAR(10) NULL, etag VARCHAR(255) NULL, last_modified VARCHAR(120) NULL, record_count INT NULL, imported_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL, UNIQUE KEY uq_reference_source (code,version), KEY idx_reference_source_status (status), KEY idx_reference_source_code_status (code,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('reference_entries')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, source_id BIGINT UNSIGNED NOT NULL, entry_type VARCHAR(60) NOT NULL, code VARCHAR(80) NOT NULL, name VARCHAR(255) NOT NULL, parent_code VARCHAR(80) NULL, level_code VARCHAR(40) NULL, school_type VARCHAR(40) NULL, municipality VARCHAR(160) NULL, municipality_code VARCHAR(20) NULL, province VARCHAR(160) NULL, region VARCHAR(160) NULL, address VARCHAR(255) NULL, postal_code VARCHAR(20) NULL, study_track VARCHAR(190) NULL, is_primary_site TINYINT(1) NOT NULL DEFAULT 0, entry_hash CHAR(64) NULL, metadata TEXT NULL, search_name VARCHAR(300) NULL, status VARCHAR(30) NOT NULL DEFAULT 'active', UNIQUE KEY uq_reference_entry (source_id,entry_type,code), KEY idx_reference_lookup (entry_type,code,status), KEY idx_reference_parent (source_id,parent_code), KEY idx_reference_level (source_id,level_code,school_type), KEY idx_reference_place (source_id,region,province,municipality), KEY idx_reference_search (entry_type,search_name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('lessons')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, class_id BIGINT UNSIGNED NOT NULL, subject_id BIGINT UNSIGNED NOT NULL, teacher_id BIGINT UNSIGNED NOT NULL, lesson_date DATE NOT NULL, starts_at TIME NOT NULL, ends_at TIME NOT NULL, topic TEXT NULL, homework TEXT NULL, notes TEXT NULL, signed_at DATETIME NULL, KEY idx_lesson_tenant_date (tenant_id, lesson_date), KEY idx_lesson_teacher (tenant_id, teacher_id, lesson_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('attendance')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, lesson_id BIGINT UNSIGNED NOT NULL, student_id BIGINT UNSIGNED NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'present', note VARCHAR(255) NULL, UNIQUE KEY uq_attendance (tenant_id, lesson_id, student_id), KEY idx_attendance_student (tenant_id, student_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('grades')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, student_id BIGINT UNSIGNED NOT NULL, subject_id BIGINT UNSIGNED NOT NULL, teacher_id BIGINT UNSIGNED NOT NULL, grade_date DATE NOT NULL, value VARCHAR(20) NOT NULL, description VARCHAR(255) NULL, published TINYINT(1) NOT NULL DEFAULT 1, KEY idx_grade_student (tenant_id, student_id), KEY idx_grade_teacher (tenant_id, teacher_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('assessment_periods')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, academic_year_id BIGINT UNSIGNED NOT NULL DEFAULT 0, name VARCHAR(120) NOT NULL, period_type VARCHAR(40) NOT NULL DEFAULT 'quadrimestre', starts_on DATE NOT NULL, ends_on DATE NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'open', created_at DATETIME NULL, updated_at DATETIME NULL, UNIQUE KEY uq_period (tenant_id,academic_year_id,name), KEY idx_period_tenant (tenant_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('report_cards')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, period_id BIGINT UNSIGNED NOT NULL, class_id BIGINT UNSIGNED NULL, student_id BIGINT UNSIGNED NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'draft', outcome VARCHAR(60) NULL, general_judgment TEXT NULL, behavior VARCHAR(80) NULL, absences INT NOT NULL DEFAULT 0, published_at DATETIME NULL, approved_by BIGINT UNSIGNED NULL, created_at DATETIME NULL, updated_at DATETIME NULL, UNIQUE KEY uq_report_card (tenant_id,period_id,student_id), KEY idx_report_tenant (tenant_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('report_card_items')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, report_card_id BIGINT UNSIGNED NOT NULL, subject_id BIGINT UNSIGNED NOT NULL, proposed_value VARCHAR(40) NULL, final_value VARCHAR(40) NULL, competency TEXT NULL, notes TEXT NULL, created_at DATETIME NULL, updated_at DATETIME NULL, UNIQUE KEY uq_report_item (tenant_id,report_card_id,subject_id), KEY idx_report_item (tenant_id,report_card_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('communications')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, class_id BIGINT UNSIGNED NULL, author_id BIGINT UNSIGNED NOT NULL, title VARCHAR(190) NOT NULL, body TEXT NOT NULL, created_at DATETIME NOT NULL, KEY idx_comm_tenant (tenant_id, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('communication_reads')} (communication_id BIGINT UNSIGNED NOT NULL, identity_id BIGINT UNSIGNED NOT NULL, read_at DATETIME NOT NULL, PRIMARY KEY (communication_id, identity_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('justifications')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, student_id BIGINT UNSIGNED NOT NULL, guardian_id BIGINT UNSIGNED NOT NULL, date_from DATE NOT NULL, date_to DATE NOT NULL, reason TEXT NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'pending', created_at DATETIME NOT NULL, KEY idx_just_tenant (tenant_id, status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('colloqui_slots')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, teacher_id BIGINT UNSIGNED NOT NULL, starts_at DATETIME NOT NULL, location VARCHAR(190) NOT NULL DEFAULT 'Online', KEY idx_slot_tenant (tenant_id, starts_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('colloqui_bookings')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, slot_id BIGINT UNSIGNED NOT NULL, guardian_id BIGINT UNSIGNED NOT NULL, student_id BIGINT UNSIGNED NOT NULL, UNIQUE KEY uq_booking_slot (tenant_id, slot_id), KEY idx_booking_guardian (guardian_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('jobs')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, type VARCHAR(80) NOT NULL, payload TEXT NULL, run_at DATETIME NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'pending', attempts INT NOT NULL DEFAULT 0, locked_until DATETIME NULL, last_error TEXT NULL, created_at DATETIME NOT NULL, KEY idx_jobs_due (status, run_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('login_attempts')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identifier_hash CHAR(64) NOT NULL, ip_hash CHAR(64) NOT NULL, success TINYINT(1) NOT NULL DEFAULT 0, attempted_at DATETIME NOT NULL, KEY idx_login_identifier (identifier_hash, attempted_at), KEY idx_login_ip (ip_hash, attempted_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('module_records')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, module VARCHAR(60) NOT NULL, record_type VARCHAR(80) NOT NULL, title VARCHAR(220) NOT NULL, status VARCHAR(40) NOT NULL DEFAULT 'draft', visibility VARCHAR(30) NOT NULL DEFAULT 'staff', student_id BIGINT UNSIGNED NULL, class_id BIGINT UNSIGNED NULL, campus_id BIGINT UNSIGNED NULL, subject_id BIGINT UNSIGNED NULL, person_id BIGINT UNSIGNED NULL, owner_id BIGINT UNSIGNED NULL, starts_at DATETIME NULL, ends_at DATETIME NULL, due_date DATE NULL, amount_cents BIGINT NULL, quantity DECIMAL(12,2) NULL, unit VARCHAR(40) NULL, reference_code VARCHAR(120) NULL, details TEXT NULL, metadata TEXT NULL, retention_until DATE NULL, search_name VARCHAR(300) NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL, UNIQUE KEY uq_module_tenant_id (tenant_id,id), KEY idx_module_tenant (tenant_id,module,status,due_date), KEY idx_module_student (tenant_id,student_id,module), KEY idx_module_class (tenant_id,class_id,module), KEY idx_module_search (tenant_id,search_name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('module_events')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, record_id BIGINT UNSIGNED NOT NULL, event_type VARCHAR(60) NOT NULL, status_from VARCHAR(40) NULL, status_to VARCHAR(40) NULL, actor_id BIGINT UNSIGNED NULL, note TEXT NULL, metadata TEXT NULL, created_at DATETIME NOT NULL, KEY idx_module_event_record (tenant_id,record_id,created_at), KEY idx_module_event_type (tenant_id,event_type,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('module_participants')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, record_id BIGINT UNSIGNED NOT NULL, identity_id BIGINT UNSIGNED NULL, person_id BIGINT UNSIGNED NULL, student_id BIGINT UNSIGNED NULL, participant_role VARCHAR(60) NOT NULL DEFAULT 'participant', can_view TINYINT(1) NOT NULL DEFAULT 1, acknowledged_at DATETIME NULL, signed_at DATETIME NULL, signature_method VARCHAR(60) NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL, UNIQUE KEY uq_module_participant_identity (tenant_id,record_id,identity_id,participant_role), KEY idx_module_participant_record (tenant_id,record_id), KEY idx_module_participant_identity (tenant_id,identity_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('module_items')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, record_id BIGINT UNSIGNED NOT NULL, item_type VARCHAR(60) NOT NULL, title VARCHAR(220) NOT NULL, status VARCHAR(40) NOT NULL DEFAULT 'planned', student_id BIGINT UNSIGNED NULL, person_id BIGINT UNSIGNED NULL, starts_at DATETIME NULL, ends_at DATETIME NULL, due_date DATE NULL, amount_cents BIGINT NULL, quantity DECIMAL(12,2) NULL, unit VARCHAR(40) NULL, reference_code VARCHAR(120) NULL, details TEXT NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL, UNIQUE KEY uq_module_item_tenant_id (tenant_id,id), KEY idx_module_item_record (tenant_id,record_id,item_type,status), KEY idx_module_item_due (tenant_id,due_date,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('module_attachments')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, record_id BIGINT UNSIGNED NOT NULL, original_name VARCHAR(255) NOT NULL, stored_name VARCHAR(120) NOT NULL UNIQUE, mime_type VARCHAR(120) NOT NULL, size_bytes BIGINT UNSIGNED NOT NULL, sha256 CHAR(64) NOT NULL, classification VARCHAR(40) NOT NULL DEFAULT 'internal', version_no INT NOT NULL DEFAULT 1, retention_until DATE NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL, KEY idx_module_attachment_record (tenant_id,record_id), KEY idx_module_attachment_retention (tenant_id,retention_until)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('identity_mfa')} (identity_id BIGINT UNSIGNED PRIMARY KEY, secret_encrypted TEXT NOT NULL, enabled TINYINT(1) NOT NULL DEFAULT 0, last_counter BIGINT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('api_tokens')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE, scopes VARCHAR(255) NOT NULL DEFAULT 'read', status VARCHAR(30) NOT NULL DEFAULT 'active', last_used_at DATETIME NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL, KEY idx_api_tenant (tenant_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('identity_sessions')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identity_id BIGINT UNSIGNED NOT NULL, session_hash CHAR(64) NOT NULL UNIQUE, device_label VARCHAR(80) NOT NULL, ip_hash CHAR(64) NOT NULL, user_agent_hash CHAR(64) NOT NULL, created_at DATETIME NOT NULL, last_seen_at DATETIME NOT NULL, revoked_at DATETIME NULL, KEY idx_identity_session (identity_id,revoked_at,last_seen_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('identity_reset_tokens')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identity_id BIGINT UNSIGNED NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE, created_by BIGINT UNSIGNED NULL, expires_at DATETIME NOT NULL, used_at DATETIME NULL, created_at DATETIME NOT NULL, KEY idx_reset_identity (identity_id,used_at,expires_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('identity_recovery_codes')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identity_id BIGINT UNSIGNED NOT NULL, code_hash CHAR(64) NOT NULL, created_at DATETIME NOT NULL, used_at DATETIME NULL, UNIQUE KEY uq_recovery_code (identity_id,code_hash), KEY idx_recovery_identity (identity_id,used_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('webauthn_credentials')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identity_id BIGINT UNSIGNED NOT NULL, credential_id VARCHAR(512) NOT NULL UNIQUE, user_handle VARCHAR(128) NOT NULL, public_key_pem TEXT NOT NULL, algorithm INT NOT NULL, sign_count BIGINT UNSIGNED NOT NULL DEFAULT 0, device_label VARCHAR(120) NOT NULL DEFAULT 'Passkey', created_at DATETIME NOT NULL, last_used_at DATETIME NULL, revoked_at DATETIME NULL, KEY idx_webauthn_identity (identity_id,revoked_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('push_subscriptions')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identity_id BIGINT UNSIGNED NOT NULL, endpoint_hash CHAR(64) NOT NULL UNIQUE, endpoint TEXT NOT NULL, p256dh VARCHAR(255) NOT NULL, auth VARCHAR(255) NOT NULL, device_label VARCHAR(120) NOT NULL DEFAULT 'Dispositivo', created_at DATETIME NOT NULL, last_seen_at DATETIME NOT NULL, revoked_at DATETIME NULL, KEY idx_push_identity (identity_id,revoked_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('webhook_subscriptions')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL, url VARCHAR(1000) NOT NULL, secret_encrypted TEXT NOT NULL, events VARCHAR(255) NOT NULL DEFAULT 'module.status_changed', status VARCHAR(30) NOT NULL DEFAULT 'active', last_delivered_at DATETIME NULL, last_error VARCHAR(255) NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL, KEY idx_webhook_tenant (tenant_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('backup_runs')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NULL, scope VARCHAR(30) NOT NULL, action VARCHAR(40) NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'completed', checksum CHAR(64) NULL, counts_json TEXT NULL, encrypted TINYINT(1) NOT NULL DEFAULT 0, actor_id BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL, KEY idx_backup_run (scope,action,created_at), KEY idx_backup_run_tenant (tenant_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('audit')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NULL, identity_id BIGINT UNSIGNED NULL, action VARCHAR(120) NOT NULL, details TEXT NULL, created_at DATETIME NOT NULL, KEY idx_audit_tenant (tenant_id, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
}

function create_schema(PDO $pdo, array $config): void {
    foreach (schema_sql($config) as $sql) $pdo->exec($sql);
    foreach ([['module_records','campus_id','BIGINT UNSIGNED NULL'],['module_records','subject_id','BIGINT UNSIGNED NULL'],['module_records','person_id','BIGINT UNSIGNED NULL'],['module_records','starts_at','DATETIME NULL'],['module_records','ends_at','DATETIME NULL'],['module_records','quantity','DECIMAL(12,2) NULL'],['module_records','unit','VARCHAR(40) NULL'],['module_records','retention_until','DATE NULL'],['api_tokens','expires_at','DATETIME NULL'],['api_tokens','request_count','INT NOT NULL DEFAULT 0'],['api_tokens','window_started_at','DATETIME NULL'],['api_tokens','rate_limit_per_minute','INT NOT NULL DEFAULT 120'],['identity_mfa','last_counter','BIGINT NULL'],['module_attachments','version_no','INT NOT NULL DEFAULT 1']] as [$tn,$col,$def]) if(!column_exists($pdo,$config,$tn,$col)) $pdo->exec('ALTER TABLE '.table($config,$tn).' ADD COLUMN `'.$col.'` '.$def);
    migrate_schema($pdo, $config);
}

function column_exists(PDO $pdo, array $config, string $tableName, string $column): bool {
    $prefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($config['db_prefix'] ?? 'jisshi_'));
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $stmt->execute([$prefix . $tableName, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function index_exists(PDO $pdo, array $config, string $tableName, string $index): bool {
    $prefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($config['db_prefix'] ?? 'jisshi_'));
    $stmt=$pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=?');
    $stmt->execute([$prefix.$tableName,$index]);
    return (int)$stmt->fetchColumn()>0;
}
function normalize_search(string $value): string {
    $value=mb_strtolower(trim($value));
    $map=['à'=>'a','á'=>'a','â'=>'a','ä'=>'a','è'=>'e','é'=>'e','ê'=>'e','ë'=>'e','ì'=>'i','í'=>'i','î'=>'i','ï'=>'i','ò'=>'o','ó'=>'o','ô'=>'o','ö'=>'o','ù'=>'u','ú'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n'];
    $value=strtr($value,$map);
    return trim((string)preg_replace('/[^a-z0-9@._-]+/',' ',$value));
}
function split_name(string $name): array {
    $parts=preg_split('/\s+/',trim($name)) ?: [];
    if(count($parts)<=1) return [$name,''];
    $last=array_pop($parts);
    return [implode(' ',$parts),$last];
}
function fiscal_hash(array $config, int $tenantId, string $fiscalCode): ?string {
    $fiscalCode=strtoupper((string)preg_replace('/[^A-Za-z0-9]/','',$fiscalCode));
    if($fiscalCode==='') return null;
    if(!preg_match('/^[A-Z0-9]{11,16}$/',$fiscalCode)) throw new \App\Exceptions\JisshiValidationException('Codice fiscale non valido.');
    return hash_hmac('sha256',$tenantId.':'.$fiscalCode,(string)($config['app_key']??'jisshi'));
}
function record_history(PDO $pdo,array $config,int $tenantId,string $type,int $id,string $event,?int $actorId=null,string $details='',?string $validFrom=null,?string $validTo=null): void {
    try{
        $stmt=$pdo->prepare('INSERT INTO '.table($config,'entity_history').' (tenant_id,entity_type,entity_id,event,valid_from,valid_to,actor_id,details,created_at) VALUES (?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$tenantId,$type,$id,$event,$validFrom,$validTo,$actorId,mb_substr($details,0,255),jisshi_now()]);
    }catch(Throwable){}
}
function ensure_person(PDO $pdo,array $config,int $tenantId,?int $identityId,string $first,string $last,string $type='other',?string $email=null,?string $birthDate=null): int {
    if($identityId){
        $row=fetch_one($pdo,'SELECT id FROM '.table($config,'people').' WHERE tenant_id=? AND identity_id=?',[$tenantId,$identityId]);
        if($row) return (int)$row['id'];
    }
    $search=normalize_search($last.' '.$first.' '.($email??''));
    $stmt=$pdo->prepare('INSERT INTO '.table($config,'people').' (tenant_id,identity_id,first_name,last_name,birth_date,email,person_type,status,search_name,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([$tenantId,$identityId,$first,$last,$birthDate,$email,$type,'active',$search,jisshi_now(),jisshi_now()]);
    return (int)$pdo->lastInsertId();
}
function current_academic_year_dates(): array {
    $year=(int)date('Y'); $month=(int)date('n');
    $startYear=$month>=9?$year:$year-1;
    return [$startYear.'/'.($startYear+1),$startYear.'-09-01',($startYear+1).'-08-31'];
}
function level_codes_from_text(?string $text): array {
    $normalized=' '.normalize_search((string)$text).' ';
    $aliases=[
        'nido'=>['nido','sezione primavera'],
        'infanzia'=>['infanzia','scuola dell infanzia'],
        'primaria'=>['primaria','elementare'],
        'secondaria_1'=>['secondaria 1','secondaria i grado','secondaria di primo grado','secondaria primo grado','media','medie'],
        'secondaria_2'=>['secondaria 2','secondaria ii grado','secondaria di secondo grado','secondaria secondo grado','superiore','superiori','liceo','istituto tecnico','istituto professionale'],
        'cpia'=>['cpia','educazione adulti'],
        'iefp'=>['iefp','formazione professionale'],
        'afam'=>['afam'],
        'altro'=>['altro percorso'],
    ];
    $codes=[];
    foreach($aliases as $code=>$terms)foreach($terms as $term)if(str_contains($normalized,' '.$term.' ')||str_contains($normalized,' '.$term.',')){$codes[]=$code;break;}
    return $codes;
}
function selected_level_codes(mixed $values,array $fallback=[]): array {
    if(is_string($values))$values=preg_split('/[,;]+/',$values)?:[];
    if(!is_array($values))$values=[];
    $codes=[];
    foreach($values as $value){
        $value=trim((string)$value);
        if(isset(school_presets()[$value]))$codes[]=$value;
        else $codes=array_merge($codes,level_codes_from_text($value));
    }
    $codes=array_values(array_unique($codes));
    return $codes?:array_values(array_unique(array_filter($fallback,fn($c)=>isset(school_presets()[$c]))));
}
function tenant_level_codes(PDO $pdo,array $config,int $tenantId): array {
    try{$rows=fetch_all($pdo,'SELECT level_code FROM '.table($config,'tenant_levels').' WHERE tenant_id=? AND status=\'active\' ORDER BY level_code',[$tenantId]);}
    catch(Throwable){return [];}
    $order=array_keys(school_presets());$codes=array_column($rows,'level_code');
    usort($codes,fn($a,$b)=>array_search($a,$order,true)<=>array_search($b,$order,true));
    return array_values(array_filter($codes,fn($c)=>isset(school_presets()[$c])));
}
function tenant_levels_label(array $codes): string {
    return implode(', ',array_map(fn($c)=>school_presets()[$c]['label']??$c,$codes));
}
function sync_tenant_levels(PDO $pdo,array $config,int $tenantId,array $codes,string $source='manual'): array {
    $codes=selected_level_codes($codes);
    execute_sql($pdo,'DELETE FROM '.table($config,'tenant_levels').' WHERE tenant_id=?',[$tenantId]);
    foreach($codes as $code)execute_sql($pdo,'INSERT INTO '.table($config,'tenant_levels').' (tenant_id,level_code,source,status,created_at,updated_at) VALUES (?,?,?,?,?,?)',[$tenantId,$code,$source,'active',jisshi_now(),jisshi_now()]);
    execute_sql($pdo,'UPDATE '.table($config,'tenants').' SET levels=?,updated_at=? WHERE id=?',[tenant_levels_label($codes),jisshi_now(),$tenantId]);
    return $codes;
}
function level_multiselect(array $selected,string $name='level_codes'): string {
    $selected=selected_level_codes($selected);
    $labels=tenant_levels_label($selected);
    $html='<fieldset class="full multi-select"><legend>Percorsi presenti nell’istituto</legend>'
        .'<details class="multi-select-menu"><summary><span>'.h($labels?:'Seleziona uno o più percorsi').'</span><span class="muted">'.count($selected).' selezionati</span></summary><div class="multi-select-options" role="group" aria-label="Percorsi presenti nell’istituto">';
    foreach(school_presets() as $code=>$preset){
        $html.='<label class="multi-select-option"><input type="checkbox" name="'.h($name).'[]" value="'.h($code).'"'.(in_array($code,$selected,true)?' checked':'').'><span><strong>'.h($preset['label']).'</strong><small>'.$preset['years'].' anni</small></span></label>';
    }
    return $html.'</div></details><span class="field-help">Un istituto può comprendere più percorsi. Seleziona tutte le voci applicabili; i valori restano modificabili senza reinserirli.</span></fieldset>';
}
function primary_campus(PDO $pdo,array $config,int $tenantId): ?array {
    return fetch_one($pdo,'SELECT * FROM '.table($config,'campuses').' WHERE tenant_id=? AND is_primary=1 ORDER BY id LIMIT 1',[$tenantId]);
}
function set_primary_campus(PDO $pdo,array $config,int $tenantId,int $campusId,?int $actorId=null): void {
    $campus=fetch_one($pdo,'SELECT * FROM '.table($config,'campuses').' WHERE id=? AND tenant_id=?',[$campusId,$tenantId]);
    if(!$campus)throw new \App\Exceptions\JisshiValidationException('Plesso non trovato per questa istituzione.');
    if(($campus['status']??'active')==='archived')throw new \App\Exceptions\JisshiValidationException('Un plesso archiviato non può essere principale.');
    $previous=primary_campus($pdo,$config,$tenantId);
    if($previous && (int)$previous['id']===$campusId)return;
    execute_sql($pdo,'UPDATE '.table($config,'campuses').' SET is_primary=0,updated_at=? WHERE tenant_id=? AND is_primary=1',[jisshi_now(),$tenantId]);
    execute_sql($pdo,'UPDATE '.table($config,'campuses').' SET is_primary=1,updated_at=? WHERE id=? AND tenant_id=?',[jisshi_now(),$campusId,$tenantId]);
    record_history($pdo,$config,$tenantId,'campus',$campusId,'primary_changed',$actorId,'previous:'.(int)($previous['id']??0));
    audit($pdo,$config,$tenantId,$actorId,'campus_primary_changed',(string)$campusId);
}
function ensure_primary_campus(PDO $pdo,array $config,int $tenantId): ?array {
    $campuses=fetch_all($pdo,'SELECT * FROM '.table($config,'campuses').' WHERE tenant_id=? ORDER BY (status=\'active\') DESC,is_primary DESC,id',[$tenantId]);
    if(!$campuses)return null;
    $primaries=array_values(array_filter($campuses,fn($c)=>(int)($c['is_primary']??0)===1));
    $candidate=null;
    foreach($campuses as $campus)if(($campus['status']??'active')==='active'){$candidate=$campus;break;}
    $candidate??=$campuses[0];
    if(count($primaries)!==1 || (int)$primaries[0]['id']!==(int)$candidate['id'] && ($primaries[0]['status']??'')==='archived'){
        execute_sql($pdo,'UPDATE '.table($config,'campuses').' SET is_primary=0,updated_at=? WHERE tenant_id=? AND is_primary=1',[jisshi_now(),$tenantId]);
        execute_sql($pdo,'UPDATE '.table($config,'campuses').' SET is_primary=1,updated_at=? WHERE id=? AND tenant_id=?',[jisshi_now(),(int)$candidate['id'],$tenantId]);
    }
    return primary_campus($pdo,$config,$tenantId);
}
function campus_code_candidate(PDO $pdo,array $config,int $tenantId,string $name,string $preferred=''): string {
    $base=strtoupper((string)preg_replace('/[^A-Z0-9_-]/','',normalize_search($preferred?:$name)));
    $base=substr($base?:'SEDE',0,32);
    $code=$base;$suffix=2;
    while(fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=? AND code=?',[$tenantId,$code]))$code=substr($base,0,28).'-'.$suffix++;
    return $code;
}
function sync_legacy_campuses(PDO $pdo,array $config,array $tenant): ?array {
    $tenantId=(int)$tenant['id'];
    $names=array_values(array_unique(array_filter(array_map('trim',preg_split('/[,;]+/',(string)($tenant['campuses']??''))?:[]))));
    foreach($names as $name){
        if(fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=? AND LOWER(name)=LOWER(?)',[$tenantId,$name]))continue;
        $code=campus_code_candidate($pdo,$config,$tenantId,$name,$name==='Sede centrale'?'SEDE':'');
        execute_sql($pdo,'INSERT INTO '.table($config,'campuses').' (tenant_id,code,name,is_primary,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',[$tenantId,$code,$name,0,'active',jisshi_now(),jisshi_now()]);
    }
    $primary=ensure_primary_campus($pdo,$config,$tenantId);
    if($primary){
        $labels=array_column(fetch_all($pdo,'SELECT name FROM '.table($config,'campuses').' WHERE tenant_id=? ORDER BY is_primary DESC,name',[$tenantId]),'name');
        execute_sql($pdo,'UPDATE '.table($config,'tenants').' SET campuses=?,updated_at=? WHERE id=?',[implode(', ',$labels),jisshi_now(),$tenantId]);
    }
    return $primary;
}

function backfill_registry(PDO $pdo,array $config): void {
    $tenants=fetch_all($pdo,'SELECT * FROM '.table($config,'tenants').' ORDER BY id');
    foreach($tenants as $tenant){
        $tenantId=(int)$tenant['id'];
        $levelCodes=tenant_level_codes($pdo,$config,$tenantId);
        if(!$levelCodes){
            $levelCodes=level_codes_from_text((string)($tenant['levels']??''));
            foreach(fetch_all($pdo,'SELECT DISTINCT level_code FROM '.table($config,'school_profiles').' WHERE tenant_id=?',[$tenantId]) as $row)$levelCodes[]=$row['level_code'];
            foreach(fetch_all($pdo,'SELECT DISTINCT level_code FROM '.table($config,'classes').' WHERE tenant_id=? AND level_code IS NOT NULL',[$tenantId]) as $row)$levelCodes[]=$row['level_code'];
            if($levelCodes)sync_tenant_levels($pdo,$config,$tenantId,$levelCodes,'migration');
        }
        $primaryCampus=sync_legacy_campuses($pdo,$config,$tenant);
        if(!$primaryCampus){
            execute_sql($pdo,'INSERT INTO '.table($config,'campuses').' (tenant_id,code,name,is_primary,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',[$tenantId,'SEDE','Sede centrale',1,'active',jisshi_now(),jisshi_now()]);
            $primaryCampus=primary_campus($pdo,$config,$tenantId);
        }
        $campusId=(int)$primaryCampus['id'];
        [$label,$starts,$ends]=current_academic_year_dates();
        $year=fetch_one($pdo,'SELECT id FROM '.table($config,'academic_years').' WHERE tenant_id=? AND label=?',[$tenantId,$label]);
        if(!$year){
            execute_sql($pdo,'INSERT INTO '.table($config,'academic_years').' (tenant_id,label,starts_on,ends_on,status,is_current,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',[$tenantId,$label,$starts,$ends,'active',1,jisshi_now(),jisshi_now()]);
            $yearId=(int)$pdo->lastInsertId();
        } else $yearId=(int)$year['id'];
        execute_sql($pdo,'UPDATE '.table($config,'classes').' SET campus_id=CASE WHEN campus_id=0 THEN ? ELSE campus_id END, academic_year_id=CASE WHEN academic_year_id=0 THEN ? ELSE academic_year_id END, code=COALESCE(NULLIF(code,\'\'),UPPER(REPLACE(name,\' \',\'-\'))), status=COALESCE(NULLIF(status,\'\'),\'active\'), search_name=LOWER(CONCAT(name,\' \',COALESCE(level,\'\'))), created_at=COALESCE(created_at,NOW()), updated_at=COALESCE(updated_at,NOW()) WHERE tenant_id=?',[$campusId,$yearId,$tenantId]);
        execute_sql($pdo,'UPDATE '.table($config,'subjects').' SET code=COALESCE(NULLIF(code,\'\'),UPPER(LEFT(REPLACE(name,\' \',\'\'),12))), status=COALESCE(NULLIF(status,\'\'),\'active\'), created_at=COALESCE(created_at,NOW()), updated_at=COALESCE(updated_at,NOW()) WHERE tenant_id=?',[$tenantId]);
        execute_sql($pdo,'UPDATE '.table($config,'memberships').' SET status=COALESCE(NULLIF(status,\'\'),\'active\'), created_at=COALESCE(created_at,NOW()), updated_at=COALESCE(updated_at,NOW()) WHERE tenant_id=?',[$tenantId]);
        $members=fetch_all($pdo,'SELECT m.identity_id,m.role,i.name,i.email FROM '.table($config,'memberships').' m JOIN '.table($config,'identities').' i ON i.id=m.identity_id WHERE m.tenant_id=?',[$tenantId]);
        foreach($members as $member){
            [$first,$last]=split_name((string)$member['name']);
            $type=in_array($member['role'],['teacher','secretary','admin'],true)?'staff':($member['role']==='parent'?'guardian':'student');
            ensure_person($pdo,$config,$tenantId,(int)$member['identity_id'],$first,$last,$type,(string)$member['email']);
        }
        $students=fetch_all($pdo,'SELECT * FROM '.table($config,'students').' WHERE tenant_id=?',[$tenantId]);
        foreach($students as $student){
            $personId=!empty($student['person_id'])?(int)$student['person_id']:ensure_person($pdo,$config,$tenantId,!empty($student['identity_id'])?(int)$student['identity_id']:null,(string)$student['first_name'],(string)$student['last_name'],'student',null,$student['birth_date']??null);
            execute_sql($pdo,'UPDATE '.table($config,'students').' SET person_id=?, code=COALESCE(NULLIF(code,\'\'),?), status=COALESCE(NULLIF(status,\'\'),\'active\'), search_name=?, created_at=COALESCE(created_at,NOW()), updated_at=COALESCE(updated_at,NOW()) WHERE id=? AND tenant_id=?',
                [$personId,'STU-'.$student['id'],normalize_search($student['last_name'].' '.$student['first_name']),(int)$student['id'],$tenantId]);
            if(!empty($student['class_id'])){
                $exists=fetch_one($pdo,'SELECT id FROM '.table($config,'enrollments').' WHERE tenant_id=? AND student_id=? AND class_id=? AND status=\'active\'',[$tenantId,(int)$student['id'],(int)$student['class_id']]);
                if(!$exists) execute_sql($pdo,'INSERT INTO '.table($config,'enrollments').' (tenant_id,student_id,class_id,campus_id,academic_year_id,status,enrollment_type,valid_from,source,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                    [$tenantId,(int)$student['id'],(int)$student['class_id'],$campusId,$yearId,'active','ordinary',$starts,'migration',jisshi_now(),jisshi_now()]);
            }
        }
        $guardians=fetch_all($pdo,'SELECT g.*,i.name,i.email FROM '.table($config,'guardians').' g LEFT JOIN '.table($config,'identities').' i ON i.id=g.identity_id WHERE g.tenant_id=?',[$tenantId]);
        foreach($guardians as $guardian){
            $personId=!empty($guardian['person_id'])?(int)$guardian['person_id']:null;
            if(!$personId && !empty($guardian['identity_id'])){
                [$first,$last]=split_name((string)($guardian['name']??'Tutore'));
                $personId=ensure_person($pdo,$config,$tenantId,(int)$guardian['identity_id'],$first,$last,'guardian',$guardian['email']??null);
            }
            execute_sql($pdo,'UPDATE '.table($config,'guardians').' SET person_id=?, status=COALESCE(NULLIF(status,\'\'),\'active\'), created_at=COALESCE(created_at,NOW()), updated_at=COALESCE(updated_at,NOW()) WHERE id=? AND tenant_id=?',[$personId,(int)$guardian['id'],$tenantId]);
        }
        execute_sql($pdo,'UPDATE '.table($config,'assignments').' SET campus_id=CASE WHEN campus_id=0 THEN ? ELSE campus_id END, academic_year_id=CASE WHEN academic_year_id=0 THEN ? ELSE academic_year_id END, status=COALESCE(NULLIF(status,\'\'),\'active\'), valid_from=COALESCE(valid_from,?), valid_to=COALESCE(valid_to,?), created_at=COALESCE(created_at,NOW()), updated_at=COALESCE(updated_at,NOW()) WHERE tenant_id=?',
            [$campusId,$yearId,$starts,$ends,$tenantId]);
        $assignments=fetch_all($pdo,'SELECT a.id,a.identity_id,i.name,i.email FROM '.table($config,'assignments').' a JOIN '.table($config,'identities').' i ON i.id=a.identity_id WHERE a.tenant_id=? AND a.person_id IS NULL',[$tenantId]);
        foreach($assignments as $assignment){
            [$first,$last]=split_name((string)$assignment['name']);
            $personId=ensure_person($pdo,$config,$tenantId,(int)$assignment['identity_id'],$first,$last,'staff',(string)$assignment['email']);
            execute_sql($pdo,'UPDATE '.table($config,'assignments').' SET person_id=? WHERE id=? AND tenant_id=?',[$personId,(int)$assignment['id'],$tenantId]);
        }
    }
}
function migrate_schema(PDO $pdo, array $config): void {
    if((int)(setting($pdo,$config,'schema_version')??'0')>=4){
        $pdo->exec("CREATE TABLE IF NOT EXISTS ".table($config,'identity_reset_tokens')." (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identity_id BIGINT UNSIGNED NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE, created_by BIGINT UNSIGNED NULL, expires_at DATETIME NOT NULL, used_at DATETIME NULL, created_at DATETIME NOT NULL, KEY idx_reset_identity (identity_id,used_at,expires_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        ensure_superadmin($pdo,$config);
        return;
    }
    if((int)(setting($pdo,$config,'schema_version')??'0')>=3){
        $referenceColumns=[['reference_sources','format','VARCHAR(10) NULL'],['reference_sources','etag','VARCHAR(255) NULL'],['reference_sources','last_modified','VARCHAR(120) NULL'],['reference_sources','record_count','INT NULL'],['reference_entries','municipality_code','VARCHAR(20) NULL'],['reference_entries','address','VARCHAR(255) NULL'],['reference_entries','postal_code','VARCHAR(20) NULL'],['reference_entries','study_track','VARCHAR(190) NULL'],['reference_entries','is_primary_site','TINYINT(1) NOT NULL DEFAULT 0'],['reference_entries','entry_hash','CHAR(64) NULL']];
        foreach($referenceColumns as [$tableName,$column,$definition])if(!column_exists($pdo,$config,$tableName,$column))$pdo->exec('ALTER TABLE '.table($config,$tableName).' ADD COLUMN `'.$column.'` '.$definition);
        foreach([['reference_sources','idx_reference_source_code_status','KEY idx_reference_source_code_status (code,status)'],['reference_entries','idx_reference_parent','KEY idx_reference_parent (source_id,parent_code)'],['reference_entries','idx_reference_level','KEY idx_reference_level (source_id,level_code,school_type)'],['reference_entries','idx_reference_place','KEY idx_reference_place (source_id,region,province,municipality)']] as [$tableName,$index,$definition])if(!index_exists($pdo,$config,$tableName,$index)){try{$pdo->exec('ALTER TABLE '.table($config,$tableName).' ADD '.$definition);}catch(Throwable){}}
        setting($pdo,$config,'schema_version','5');
        ensure_superadmin($pdo,$config);
        return;
    }
    if(false){
        ensure_superadmin($pdo,$config);
        return;
    }
    $columns=[
        ['identities','is_demo','TINYINT(1) NOT NULL DEFAULT 0'],['identities','status',"VARCHAR(30) NOT NULL DEFAULT 'active'"],['identities','updated_at','DATETIME NULL'],
        ['tenants','status',"VARCHAR(30) NOT NULL DEFAULT 'active'"],['tenants','is_demo','TINYINT(1) NOT NULL DEFAULT 0'],['tenants','levels','VARCHAR(500) NULL'],['tenants','campuses','VARCHAR(500) NULL'],['tenants','updated_at','DATETIME NULL'],
        ['campuses','reference_code','VARCHAR(80) NULL'],['campuses','municipality_code','VARCHAR(20) NULL'],['campuses','province','VARCHAR(160) NULL'],['campuses','region','VARCHAR(160) NULL'],['campuses','is_primary','TINYINT(1) NOT NULL DEFAULT 0'],['campuses','primary_tenant_id','BIGINT UNSIGNED GENERATED ALWAYS AS (IF(is_primary=1,tenant_id,NULL)) STORED'],['memberships','campus_id','BIGINT UNSIGNED NOT NULL DEFAULT 0'],['memberships','status',"VARCHAR(30) NOT NULL DEFAULT 'active'"],['memberships','valid_from','DATE NULL'],['memberships','valid_to','DATE NULL'],['memberships','created_at','DATETIME NULL'],['memberships','updated_at','DATETIME NULL'],
        ['classes','campus_id','BIGINT UNSIGNED NOT NULL DEFAULT 0'],['classes','academic_year_id','BIGINT UNSIGNED NOT NULL DEFAULT 0'],['classes','code','VARCHAR(40) NULL'],['classes','section','VARCHAR(40) NULL'],['classes','group_type',"VARCHAR(30) NOT NULL DEFAULT 'class'"],['classes','status',"VARCHAR(30) NOT NULL DEFAULT 'active'"],['classes','capacity','INT NULL'],['classes','coordinator_person_id','BIGINT UNSIGNED NULL'],['classes','level_code','VARCHAR(40) NULL'],['classes','grade_year','INT NULL'],['classes','study_track_code','VARCHAR(60) NULL'],['classes','study_track_name','VARCHAR(190) NULL'],['classes','search_name','VARCHAR(190) NULL'],['classes','created_at','DATETIME NULL'],['classes','updated_at','DATETIME NULL'],
        ['subjects','code','VARCHAR(40) NULL'],['subjects','level_code','VARCHAR(40) NULL'],['subjects','competition_class','VARCHAR(30) NULL'],['subjects','reference_code','VARCHAR(80) NULL'],['subjects','status',"VARCHAR(30) NOT NULL DEFAULT 'active'"],['subjects','created_at','DATETIME NULL'],['subjects','updated_at','DATETIME NULL'],
        ['students','person_id','BIGINT UNSIGNED NULL'],['students','code','VARCHAR(60) NULL'],['students','status',"VARCHAR(30) NOT NULL DEFAULT 'active'"],['students','search_name','VARCHAR(220) NULL'],['students','created_at','DATETIME NULL'],['students','updated_at','DATETIME NULL'],
        ['guardians','person_id','BIGINT UNSIGNED NULL'],['guardians','relation_type',"VARCHAR(40) NOT NULL DEFAULT 'parent'"],['guardians','is_primary','TINYINT(1) NOT NULL DEFAULT 0'],['guardians','parental_responsibility','TINYINT(1) NOT NULL DEFAULT 1'],['guardians','can_pickup','TINYINT(1) NOT NULL DEFAULT 0'],['guardians','can_view_grades','TINYINT(1) NOT NULL DEFAULT 1'],['guardians','can_receive_communications','TINYINT(1) NOT NULL DEFAULT 1'],['guardians','emergency_priority','INT NULL'],['guardians','status',"VARCHAR(30) NOT NULL DEFAULT 'active'"],['guardians','valid_from','DATE NULL'],['guardians','valid_to','DATE NULL'],['guardians','created_at','DATETIME NULL'],['guardians','updated_at','DATETIME NULL'],
        ['assignments','person_id','BIGINT UNSIGNED NULL'],['assignments','campus_id','BIGINT UNSIGNED NOT NULL DEFAULT 0'],['assignments','academic_year_id','BIGINT UNSIGNED NOT NULL DEFAULT 0'],['assignments','assignment_role',"VARCHAR(40) NOT NULL DEFAULT 'teacher'"],['assignments','status',"VARCHAR(30) NOT NULL DEFAULT 'active'"],['assignments','valid_from','DATE NULL'],['assignments','valid_to','DATE NULL'],['assignments','weekly_hours','DECIMAL(5,2) NULL'],['assignments','created_at','DATETIME NULL'],['assignments','updated_at','DATETIME NULL'],
    ];
    foreach($columns as [$tableName,$column,$definition]){
        if(!column_exists($pdo,$config,$tableName,$column)) $pdo->exec('ALTER TABLE '.table($config,$tableName).' ADD COLUMN `'.$column.'` '.$definition);
    }
    // guardians.identity_id deve poter essere nullo per delegati senza account.
    try{$pdo->exec('ALTER TABLE '.table($config,'guardians').' MODIFY identity_id BIGINT UNSIGNED NULL');}catch(Throwable){}
    $indexes=[
        ['classes','uq_class_tenant_id','UNIQUE KEY uq_class_tenant_id (tenant_id,id)'],
        ['subjects','uq_subject_tenant_id','UNIQUE KEY uq_subject_tenant_id (tenant_id,id)'],
        ['students','uq_student_tenant_id','UNIQUE KEY uq_student_tenant_id (tenant_id,id)'],
        ['students','uq_student_code','UNIQUE KEY uq_student_code (tenant_id,code)'],
        ['students','idx_student_search','KEY idx_student_search (tenant_id,search_name)'],
        ['memberships','idx_membership_campus','KEY idx_membership_campus (tenant_id,campus_id,status)'],
        ['guardians','idx_guardian_student','KEY idx_guardian_student (tenant_id,student_id,status)'],
        ['assignments','idx_assignment_class','KEY idx_assignment_class (tenant_id,class_id,status)'],
        ['campuses','uq_campus_primary','UNIQUE KEY uq_campus_primary (primary_tenant_id)'],
        ['campuses','idx_campus_tenant','KEY idx_campus_tenant (tenant_id,status,is_primary)'],
    ];
    foreach($indexes as [$tableName,$index,$definition]){
        if($index!=='uq_campus_primary' && !index_exists($pdo,$config,$tableName,$index)){
            try{$pdo->exec('ALTER TABLE '.table($config,$tableName).' ADD '.$definition);}catch(Throwable $e){error_log('Jisshi index migration skipped: '.$tableName.'.'.$index);}
        }
    }
    if(setting($pdo,$config,'demo_enabled')==='1'){
        $stmt=$pdo->prepare('UPDATE '.table($config,'tenants').' SET is_demo=1 WHERE (code=? AND name=?) OR (code=? AND name=?)');
        $stmt->execute(['RMIC000001','Istituto Comprensivo Aurora','RM1A000002','Scuola Paritaria Lumen']);
        $pdo->exec('UPDATE '.table($config,'identities')." SET is_demo=1 WHERE email LIKE '%@jisshi.local'");
    }
    backfill_registry($pdo,$config);
    if(!index_exists($pdo,$config,'campuses','uq_campus_primary')){try{$pdo->exec('ALTER TABLE '.table($config,'campuses').' ADD UNIQUE KEY uq_campus_primary (primary_tenant_id)');}catch(Throwable $e){error_log('Jisshi index migration skipped: campuses.uq_campus_primary');}}
    // Foreign key composte sulle nuove relazioni, aggiunte solo se i dati sono coerenti.
    $foreignKeys=[
        ['enrollments','fk_enrollment_student','FOREIGN KEY fk_enrollment_student (tenant_id,student_id) REFERENCES '.table($config,'students').' (tenant_id,id)'],
        ['enrollments','fk_enrollment_class','FOREIGN KEY fk_enrollment_class (tenant_id,class_id) REFERENCES '.table($config,'classes').' (tenant_id,id)'],
        ['people','fk_person_tenant','FOREIGN KEY fk_person_tenant (tenant_id) REFERENCES '.table($config,'tenants').' (id)'],
        ['campuses','fk_campus_tenant','FOREIGN KEY fk_campus_tenant (tenant_id) REFERENCES '.table($config,'tenants').' (id)'],
        ['tenant_levels','fk_tenant_level_tenant','FOREIGN KEY fk_tenant_level_tenant (tenant_id) REFERENCES '.table($config,'tenants').' (id)'],
        ['academic_years','fk_year_tenant','FOREIGN KEY fk_year_tenant (tenant_id) REFERENCES '.table($config,'tenants').' (id)'],
    ];
    foreach($foreignKeys as [$tableName,$constraint,$definition]){
        $prefix=preg_replace('/[^a-zA-Z0-9_]/','',(string)($config['db_prefix']??'jisshi_'));
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME=?');
        $stmt->execute([$prefix.$tableName,$constraint]);
        if((int)$stmt->fetchColumn()===0){
            try{$pdo->exec('ALTER TABLE '.table($config,$tableName).' ADD CONSTRAINT '.$definition);}catch(Throwable){error_log('Jisshi foreign key migration skipped: '.$constraint);}
        }
    }
    setting($pdo,$config,'schema_version','5');
    ensure_superadmin($pdo,$config);
}

function ensure_superadmin(PDO $pdo, array $config): void {
    $count=(int)$pdo->query('SELECT COUNT(*) FROM '.table($config,'platform_roles')." WHERE role='superadmin'")->fetchColumn();
    if ($count > 0) return;
    $identityCount=(int)$pdo->query('SELECT COUNT(*) FROM '.table($config,'identities'))->fetchColumn();
    if ($identityCount === 0) return; // Piattaforma nuova: lo crea l'installer.
    // Installazioni con schema precedente: promuovi chi ha installato, altrimenti il primo
    // amministratore scolastico. Nessun dato viene cancellato o duplicato.
    $candidate=null;
    $stmt=$pdo->query('SELECT identity_id FROM '.table($config,'audit')." WHERE action='installed' AND identity_id IS NOT NULL ORDER BY id ASC LIMIT 1");
    $row=$stmt->fetch();
    if ($row) $candidate=(int)$row['identity_id'];
    if (!$candidate) {
        $stmt=$pdo->query('SELECT identity_id FROM '.table($config,'memberships')." WHERE role='admin' ORDER BY id ASC LIMIT 1");
        $row=$stmt->fetch();
        if ($row) $candidate=(int)$row['identity_id'];
    }
    if (!$candidate) {
        $stmt=$pdo->query('SELECT id FROM '.table($config,'identities').' ORDER BY id ASC LIMIT 1');
        $row=$stmt->fetch();
        if ($row) $candidate=(int)$row['id'];
    }
    if ($candidate) {
        $stmt=$pdo->prepare('INSERT IGNORE INTO '.table($config,'platform_roles').' (identity_id,role,created_at) VALUES (?,?,?)');
        $stmt->execute([$candidate,'superadmin',jisshi_now()]);
        audit($pdo,$config,null,$candidate,'superadmin_migrated','Migrazione automatica da schema precedente');
    }
}

function is_superadmin(PDO $pdo, array $config, int $identityId): bool {
    $stmt=$pdo->prepare('SELECT COUNT(*) FROM '.table($config,'platform_roles')." WHERE identity_id=? AND role='superadmin'");
    $stmt->execute([$identityId]);
    return (int)$stmt->fetchColumn() > 0;
}
function require_superadmin(PDO $pdo, array $config, array $user): void {
    if (!is_superadmin($pdo,$config,(int)$user['id'])) { http_response_code(403); exit('Permesso negato. Solo il superadmin può gestire scuole e piattaforma.'); }
}

function setting(PDO $pdo, array $config, string $key, ?string $value = null): ?string {
    if ($value !== null) {
        $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'settings') . ' (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)');
        $stmt->execute([$key, $value]);
        return $value;
    }
    $stmt = $pdo->prepare('SELECT v FROM ' . table($config, 'settings') . ' WHERE k=?');
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    return $row ? (string)$row['v'] : null;
}

function audit(PDO $pdo, array $config, ?int $tenantId, ?int $identityId, string $action, string $details = ''): void {
    try {
        $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'audit') . ' (tenant_id,identity_id,action,details,created_at) VALUES (?,?,?,?,?)');
        $stmt->execute([$tenantId, $identityId, $action, $details, jisshi_now()]);
    } catch (Throwable) {}
}

function create_identity(PDO $pdo, array $config, string $email, string $password, string $name): int {
    $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'identities') . ' (email,password_hash,name,created_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name), id=LAST_INSERT_ID(id)');
    $stmt->execute([strtolower(trim($email)), password_hash($password, PASSWORD_DEFAULT), $name, jisshi_now()]);
    return (int)$pdo->lastInsertId();
}

function add_membership(PDO $pdo, array $config, int $identityId, int $tenantId, string $role, string $label = ''): void {
    $stmt = $pdo->prepare('INSERT IGNORE INTO ' . table($config, 'memberships') . ' (identity_id,tenant_id,role,label) VALUES (?,?,?,?)');
    $stmt->execute([$identityId, $tenantId, $role, $label]);
}

function demo_tenants(PDO $pdo, array $config): array {
    $stmt=$pdo->query('SELECT * FROM '.table($config,'tenants').' WHERE is_demo=1 ORDER BY id');
    return $stmt->fetchAll();
}
function seed_demo(PDO $pdo, array $config): bool {
    // Idempotente: una seconda installazione riattiva la demo esistente,
    // senza duplicare scuole, persone, voti o comunicazioni.
    if (demo_tenants($pdo,$config)) {
        $pdo->exec('UPDATE '.table($config,'tenants')." SET status='active', updated_at='".jisshi_now()."' WHERE is_demo=1");
        setting($pdo,$config,'demo_enabled','1');
        return false;
    }
    $password = 'JisshiDemo2026!';
    $pdo->beginTransaction();
    try {
        $mkTenant = function (string $name, string $code, string $type) use ($pdo, $config): int {
            $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'tenants') . ' (name,code,type,status,is_demo,levels,campuses,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name), type=VALUES(type), status=VALUES(status), is_demo=1, levels=VALUES(levels), campuses=VALUES(campuses), updated_at=VALUES(updated_at), id=LAST_INSERT_ID(id)');
            $stmt->execute([$name, $code, $type, 'active', 1, $type === 'statale' ? 'Primaria, Secondaria I grado' : 'Infanzia, Primaria', 'Sede centrale', jisshi_now(), jisshi_now()]);
            return (int)$pdo->lastInsertId();
        };
        $aurora = $mkTenant('Istituto Comprensivo Aurora', 'RMIC000001', 'statale'); sync_tenant_levels($pdo,$config,$aurora,['primaria','secondaria_1'],'demo');
        $lumen = $mkTenant('Scuola Paritaria Lumen', 'RM1A000002', 'paritaria'); sync_tenant_levels($pdo,$config,$lumen,['infanzia','primaria'],'demo');

        $admin = create_identity($pdo, $config, 'admin@jisshi.local', $password, 'Amministratore Jisshi');
        $secretary = create_identity($pdo, $config, 'segreteria@jisshi.local', $password, 'Sara Segreteria');
        $teacher = create_identity($pdo, $config, 'docente@jisshi.local', $password, 'Laura Docente');
        $parent = create_identity($pdo, $config, 'genitore@jisshi.local', $password, 'Marco Rossi');
        $studentUser = create_identity($pdo, $config, 'studente@jisshi.local', $password, 'Giulia Rossi');
        $pdo->exec('UPDATE '.table($config,'identities')." SET is_demo=1 WHERE email LIKE '%@jisshi.local'");

        add_membership($pdo, $config, $admin, $aurora, 'admin', 'Amministratore');
        add_membership($pdo, $config, $admin, $lumen, 'admin', 'Amministratore');
        add_membership($pdo, $config, $secretary, $aurora, 'secretary', 'Segreteria');
        add_membership($pdo, $config, $teacher, $aurora, 'teacher', 'Docente');
        add_membership($pdo, $config, $teacher, $lumen, 'parent', 'Genitore');
        add_membership($pdo, $config, $parent, $aurora, 'parent', 'Genitore');
        add_membership($pdo, $config, $parent, $lumen, 'parent', 'Genitore');
        add_membership($pdo, $config, $studentUser, $aurora, 'student', 'Studente');

        $mkClass = function (int $tenant, string $name, string $level) use ($pdo, $config): int {
            $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'classes') . ' (tenant_id,name,level) VALUES (?,?,?) ON DUPLICATE KEY UPDATE level=VALUES(level), id=LAST_INSERT_ID(id)');
            $stmt->execute([$tenant, $name, $level]);
            return (int)$pdo->lastInsertId();
        };
        $mkSubject = function (int $tenant, string $name) use ($pdo, $config): int {
            $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'subjects') . ' (tenant_id,name) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
            $stmt->execute([$tenant, $name]);
            return (int)$pdo->lastInsertId();
        };
        $class2b = $mkClass($aurora, '2ª B', 'Secondaria I grado');
        $class1a = $mkClass($aurora, '1ª A', 'Secondaria I grado');
        $classLumen = $mkClass($lumen, '4ª A', 'Primaria');
        $math = $mkSubject($aurora, 'Matematica');
        $science = $mkSubject($aurora, 'Scienze');
        $italian = $mkSubject($lumen, 'Italiano');

        $mkStudent = function (int $tenant, int $class, ?int $identity, string $first, string $last) use ($pdo, $config): int {
            $stmt = $pdo->prepare('SELECT id FROM ' . table($config, 'students') . ' WHERE tenant_id=? AND first_name=? AND last_name=?');
            $stmt->execute([$tenant, $first, $last]);
            $row = $stmt->fetch();
            if ($row) return (int)$row['id'];
            $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'students') . ' (tenant_id,class_id,identity_id,first_name,last_name) VALUES (?,?,?,?,?)');
            $stmt->execute([$tenant, $class, $identity, $first, $last]);
            return (int)$pdo->lastInsertId();
        };
        $giulia = $mkStudent($aurora, $class2b, $studentUser, 'Giulia', 'Rossi');
        $luca = $mkStudent($aurora, $class2b, null, 'Luca', 'Bianchi');
        $sofia = $mkStudent($aurora, $class1a, null, 'Sofia', 'Verdi');
        $teo = $mkStudent($lumen, $classLumen, null, 'Teo', 'Rossi');
        $mia = $mkStudent($lumen, $classLumen, null, 'Mia', 'Docente');

        foreach ([[$aurora,$parent,$giulia],[$lumen,$parent,$teo],[$lumen,$teacher,$mia]] as [$tenant,$guardian,$student]) {
            $stmt = $pdo->prepare('INSERT IGNORE INTO ' . table($config, 'guardians') . ' (tenant_id,identity_id,student_id,relation) VALUES (?,?,?,?)');
            $stmt->execute([$tenant, $guardian, $student, 'Genitore']);
        }
        foreach ([[$class2b,$math],[$class2b,$science],[$class1a,$math]] as [$class,$subject]) {
            $stmt = $pdo->prepare('INSERT IGNORE INTO ' . table($config, 'assignments') . ' (tenant_id,identity_id,class_id,subject_id) VALUES (?,?,?,?)');
            $stmt->execute([$aurora, $teacher, $class, $subject]);
        }

        $today = date('Y-m-d');
        $lessons = [
            [$aurora,$class2b,$math,$teacher,$today,'09:00:00','10:00:00','Equazioni di primo grado','Esercizi 12-18 pagina 84',''],
            [$aurora,$class2b,$science,$teacher,$today,'10:00:00','11:00:00','Il ciclo dell’acqua','Leggere il capitolo 4','Laboratorio'],
            [$aurora,$class1a,$math,$teacher,$today,'11:00:00','12:00:00','Frazioni equivalenti','Scheda 3',''],
        ];
        foreach ($lessons as $lesson) {
            $stmt = $pdo->prepare('SELECT id FROM ' . table($config, 'lessons') . ' WHERE tenant_id=? AND class_id=? AND subject_id=? AND lesson_date=? AND starts_at=?');
            $stmt->execute([$lesson[0],$lesson[1],$lesson[2],$lesson[4],$lesson[5]]);
            if (!$stmt->fetch()) {
                $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'lessons') . ' (tenant_id,class_id,subject_id,teacher_id,lesson_date,starts_at,ends_at,topic,homework,notes) VALUES (?,?,?,?,?,?,?,?,?,?)');
                $stmt->execute($lesson);
            }
        }
        $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'grades') . ' (tenant_id,student_id,subject_id,teacher_id,grade_date,value,description,published) VALUES (?,?,?,?,?,?,?,1)');
        $stmt->execute([$aurora,$giulia,$math,$teacher,$today,'8','Verifica sulle equazioni']);
        $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'communications') . ' (tenant_id,class_id,author_id,title,body,created_at) VALUES (?,?,?,?,?,?)');
        $stmt->execute([$aurora,null,$secretary,'Benvenuti in Jisshi','Questa è una comunicazione dimostrativa per famiglie, studenti e personale.',jisshi_now()]);
        $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'colloqui_slots') . ' (tenant_id,teacher_id,starts_at,location) VALUES (?,?,?,?)');
        $stmt->execute([$aurora,$teacher,date('Y-m-d H:i:s', strtotime('+2 days 15:00')),'Videocall']);
        $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'jobs') . ' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)');
        $stmt->execute(['maintenance', json_encode(['source'=>'demo']), jisshi_now(), 'pending', jisshi_now()]);
        setting($pdo,$config,'demo_enabled','1');
        backfill_registry($pdo,$config);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function remove_demo(PDO $pdo, array $config): int {
    $tenants=demo_tenants($pdo,$config);
    if (!$tenants) { setting($pdo,$config,'demo_enabled','0'); return 0; }
    $ids=array_map(fn($t)=>(int)$t['id'],$tenants);
    $placeholders=implode(',',array_fill(0,count($ids),'?'));
    $pdo->beginTransaction();
    try {
        // Solo dati marcati demo: le scuole reali non vengono toccate.
        $stmt=$pdo->prepare('DELETE r FROM '.table($config,'communication_reads').' r JOIN '.table($config,'communications').' c ON c.id=r.communication_id WHERE c.tenant_id IN ('.$placeholders.')');
        $stmt->execute($ids);
        foreach (['attendance','grades','justifications','colloqui_bookings','colloqui_slots','communications','lessons','invitations','entity_history','school_profiles','tenant_levels','enrollments','assignments','guardians','students','people','subjects','classes','academic_years','campuses','memberships'] as $name) {
            $stmt=$pdo->prepare('DELETE FROM '.table($config,$name).' WHERE tenant_id IN ('.$placeholders.')');
            $stmt->execute($ids);
        }
        $stmt=$pdo->prepare('DELETE FROM '.table($config,'audit').' WHERE tenant_id IN ('.$placeholders.')');
        $stmt->execute($ids);
        $stmt=$pdo->prepare('DELETE FROM '.table($config,'tenants').' WHERE id IN ('.$placeholders.') AND is_demo=1');
        $stmt->execute($ids);
        // Elimina gli account demo solo se non sono superadmin e non hanno
        // più membership in scuole reali.
        $pdo->exec('DELETE i FROM '.table($config,'identities').' i LEFT JOIN '.table($config,'memberships').' m ON m.identity_id=i.id LEFT JOIN '.table($config,'platform_roles').' pr ON pr.identity_id=i.id WHERE i.is_demo=1 AND m.id IS NULL AND pr.identity_id IS NULL');
        setting($pdo,$config,'demo_enabled','0');
        $pdo->commit();
        return count($ids);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

