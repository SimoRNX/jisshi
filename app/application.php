<?php
declare(strict_types=1);

/*
 * Jisshi application package.
 * Questo file fa parte del pacchetto scaricato dal bootstrap index.php:
 * l'applicazione non vive più in un unico file. Template/componenti sono
 * funzioni PHP modulari e CSS/JS/Bootstrap sono asset separati in public/.
 */

const JISSHI_VERSION = '0.7.0';
if (!defined('JISSHI_ROOT')) define('JISSHI_ROOT', __DIR__ . '/..');
if (!defined('CONFIG_FILE')) define('CONFIG_FILE', JISSHI_ROOT . '/jisshi-config.php');

function h(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function redirect(string $url): never { header('Location: ' . $url); exit; }
function now(): string { return date('Y-m-d H:i:s'); }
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
final class ValidationException extends RuntimeException {}
function clean_text(mixed $value, int $max, string $label, bool $required = true): string {
    $text = trim((string)$value);
    if ($required && $text === '') throw new ValidationException($label . ' è obbligatorio.');
    if (mb_strlen($text) > $max) throw new ValidationException($label . ' è troppo lungo.');
    return $text;
}
function valid_email(string $email): string {
    $email = strtolower(clean_text($email, 190, 'Email'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new ValidationException('Email non valida.');
    return $email;
}
function validate_password(string $password): void {
    if (strlen($password) < 12 || strlen($password) > 200
        || !preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password)
        || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
        throw new ValidationException('La password deve avere almeno 12 caratteri, con maiuscola, minuscola, numero e simbolo.');
    }
}
function valid_date(string $date, string $label): string {
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) throw new ValidationException($label . ' non è valida.');
    return $date;
}
function csv_safe(mixed $value): string {
    $text = (string)$value;
    return preg_match('/^[\s]*[=+\-@\t\r]/', $text) ? "'" . $text : $text;
}
function rotate_csrf(): void { $_SESSION['csrf'] = token(24); }

function config(): ?array {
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
    if(!preg_match('/^[A-Z0-9]{11,16}$/',$fiscalCode)) throw new ValidationException('Codice fiscale non valido.');
    return hash_hmac('sha256',$tenantId.':'.$fiscalCode,(string)($config['app_key']??'jisshi'));
}
function record_history(PDO $pdo,array $config,int $tenantId,string $type,int $id,string $event,?int $actorId=null,string $details='',?string $validFrom=null,?string $validTo=null): void {
    try{
        $stmt=$pdo->prepare('INSERT INTO '.table($config,'entity_history').' (tenant_id,entity_type,entity_id,event,valid_from,valid_to,actor_id,details,created_at) VALUES (?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$tenantId,$type,$id,$event,$validFrom,$validTo,$actorId,mb_substr($details,0,255),now()]);
    }catch(Throwable){}
}
function ensure_person(PDO $pdo,array $config,int $tenantId,?int $identityId,string $first,string $last,string $type='other',?string $email=null,?string $birthDate=null): int {
    if($identityId){
        $row=fetch_one($pdo,'SELECT id FROM '.table($config,'people').' WHERE tenant_id=? AND identity_id=?',[$tenantId,$identityId]);
        if($row) return (int)$row['id'];
    }
    $search=normalize_search($last.' '.$first.' '.($email??''));
    $stmt=$pdo->prepare('INSERT INTO '.table($config,'people').' (tenant_id,identity_id,first_name,last_name,birth_date,email,person_type,status,search_name,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([$tenantId,$identityId,$first,$last,$birthDate,$email,$type,'active',$search,now(),now()]);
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
    foreach($codes as $code)execute_sql($pdo,'INSERT INTO '.table($config,'tenant_levels').' (tenant_id,level_code,source,status,created_at,updated_at) VALUES (?,?,?,?,?,?)',[$tenantId,$code,$source,'active',now(),now()]);
    execute_sql($pdo,'UPDATE '.table($config,'tenants').' SET levels=?,updated_at=? WHERE id=?',[tenant_levels_label($codes),now(),$tenantId]);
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
    if(!$campus)throw new ValidationException('Plesso non trovato per questa istituzione.');
    if(($campus['status']??'active')==='archived')throw new ValidationException('Un plesso archiviato non può essere principale.');
    $previous=primary_campus($pdo,$config,$tenantId);
    if($previous && (int)$previous['id']===$campusId)return;
    execute_sql($pdo,'UPDATE '.table($config,'campuses').' SET is_primary=0,updated_at=? WHERE tenant_id=? AND is_primary=1',[now(),$tenantId]);
    execute_sql($pdo,'UPDATE '.table($config,'campuses').' SET is_primary=1,updated_at=? WHERE id=? AND tenant_id=?',[now(),$campusId,$tenantId]);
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
        execute_sql($pdo,'UPDATE '.table($config,'campuses').' SET is_primary=0,updated_at=? WHERE tenant_id=? AND is_primary=1',[now(),$tenantId]);
        execute_sql($pdo,'UPDATE '.table($config,'campuses').' SET is_primary=1,updated_at=? WHERE id=? AND tenant_id=?',[now(),(int)$candidate['id'],$tenantId]);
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
        execute_sql($pdo,'INSERT INTO '.table($config,'campuses').' (tenant_id,code,name,is_primary,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',[$tenantId,$code,$name,0,'active',now(),now()]);
    }
    $primary=ensure_primary_campus($pdo,$config,$tenantId);
    if($primary){
        $labels=array_column(fetch_all($pdo,'SELECT name FROM '.table($config,'campuses').' WHERE tenant_id=? ORDER BY is_primary DESC,name',[$tenantId]),'name');
        execute_sql($pdo,'UPDATE '.table($config,'tenants').' SET campuses=?,updated_at=? WHERE id=?',[implode(', ',$labels),now(),$tenantId]);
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
            execute_sql($pdo,'INSERT INTO '.table($config,'campuses').' (tenant_id,code,name,is_primary,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',[$tenantId,'SEDE','Sede centrale',1,'active',now(),now()]);
            $primaryCampus=primary_campus($pdo,$config,$tenantId);
        }
        $campusId=(int)$primaryCampus['id'];
        [$label,$starts,$ends]=current_academic_year_dates();
        $year=fetch_one($pdo,'SELECT id FROM '.table($config,'academic_years').' WHERE tenant_id=? AND label=?',[$tenantId,$label]);
        if(!$year){
            execute_sql($pdo,'INSERT INTO '.table($config,'academic_years').' (tenant_id,label,starts_on,ends_on,status,is_current,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',[$tenantId,$label,$starts,$ends,'active',1,now(),now()]);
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
                    [$tenantId,(int)$student['id'],(int)$student['class_id'],$campusId,$yearId,'active','ordinary',$starts,'migration',now(),now()]);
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
        $stmt->execute([$candidate,'superadmin',now()]);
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
        $stmt->execute([$tenantId, $identityId, $action, $details, now()]);
    } catch (Throwable) {}
}

function create_identity(PDO $pdo, array $config, string $email, string $password, string $name): int {
    $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'identities') . ' (email,password_hash,name,created_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name), id=LAST_INSERT_ID(id)');
    $stmt->execute([strtolower(trim($email)), password_hash($password, PASSWORD_DEFAULT), $name, now()]);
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
        $pdo->exec('UPDATE '.table($config,'tenants')." SET status='active', updated_at='".now()."' WHERE is_demo=1");
        setting($pdo,$config,'demo_enabled','1');
        return false;
    }
    $password = 'JisshiDemo2026!';
    $pdo->beginTransaction();
    try {
        $mkTenant = function (string $name, string $code, string $type) use ($pdo, $config): int {
            $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'tenants') . ' (name,code,type,status,is_demo,levels,campuses,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name), type=VALUES(type), status=VALUES(status), is_demo=1, levels=VALUES(levels), campuses=VALUES(campuses), updated_at=VALUES(updated_at), id=LAST_INSERT_ID(id)');
            $stmt->execute([$name, $code, $type, 'active', 1, $type === 'statale' ? 'Primaria, Secondaria I grado' : 'Infanzia, Primaria', 'Sede centrale', now(), now()]);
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
        $stmt->execute([$aurora,null,$secretary,'Benvenuti in Jisshi','Questa è una comunicazione dimostrativa per famiglie, studenti e personale.',now()]);
        $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'colloqui_slots') . ' (tenant_id,teacher_id,starts_at,location) VALUES (?,?,?,?)');
        $stmt->execute([$aurora,$teacher,date('Y-m-d H:i:s', strtotime('+2 days 15:00')),'Videocall']);
        $stmt = $pdo->prepare('INSERT INTO ' . table($config, 'jobs') . ' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)');
        $stmt->execute(['maintenance', json_encode(['source'=>'demo']), now(), 'pending', now()]);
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

function icon(string $name): string {
    $allowed = ['house','building','people','journal-text','gear','download','upload','shield-check','arrow-repeat','check-circle','exclamation-triangle','box-arrow-right'];
    if (!in_array($name, $allowed, true)) $name = 'house';
    return '<svg class="jisshi-icon" aria-hidden="true" focusable="false"><use href="public/assets/vendor/bootstrap-icons/bootstrap-icons.svg?v='.JISSHI_VERSION.'#bi-'.$name.'"></use></svg>';
}

function layout(string $title, string $body, ?array $user = null, ?array $memberships = null, ?array $context = null, bool $platform = false, bool $superadmin = false, array $platformTenants = []): void {
    $shell = '';
    $bodyClass = $user ? 'app-page' : 'public-page';
    if ($user) {
        $page = (string)($_GET['page'] ?? ($platform ? 'platform' : 'dashboard'));
        $links = $platform
            ? [
                'platform' => ['Panoramica', 'house', '?page=platform'],
                'platform-schools' => ['Scuole', 'building', '?page=platform&view=schools'],
                'platform-users' => ['Utenti', 'people', '?page=platform&view=users'],
                'platform-references' => ['Riferimenti', 'journal-text', '?page=platform&view=references'],
                'platform-integrations' => ['Integrazioni', 'shield-check', '?page=platform&view=integrations'],
                'platform-demo' => ['Demo', 'people', '?page=platform&view=demo'],
                'platform-system' => ['Sistema', 'gear', '?page=platform&view=system'],
            ]
            : [
                'dashboard' => ['Oggi', 'house', '?page=dashboard'],
                'search' => ['Cerca', 'search', '?page=search'],
                'lessons' => ['Registro', 'journal-text', '?page=lessons'],
                'classes' => ['Classi e plessi', 'building', '?page=classes'],
                'people' => ['Anagrafiche', 'people', '?page=people'],
                'grades' => ['Valutazioni', 'check-circle', '?page=grades'],
                'communications' => ['Avvisi', 'journal-text', '?page=communications'],
                'colloqui' => ['Colloqui', 'people', '?page=colloqui'],
                'modules' => ['Gestioni', 'journal-text', '?page=modules'],
                'security' => ['Sicurezza', 'shield-check', '?page=security'],
                'admin' => ['Gestione', 'gear', '?page=admin'],
            ];
        if (!$platform) {
            // Navigazione coerente con il ruolo nel contesto selezionato.
            $role = (string)($context['role'] ?? '');
            $hiddenByRole = [
                'parent' => ['classes', 'people', 'admin'],
                'student' => ['classes', 'people', 'admin'],
                'teacher' => ['admin'],
            ];
            if(empty($context['superadmin_context'])) foreach ($hiddenByRole[$role] ?? [] as $hiddenKey) unset($links[$hiddenKey]);
        }
        $navLinks = '';
        foreach ($links as $key => [$label, $icon, $href]) {
            $platformView=(string)($_GET['view']??'overview'); $active = ($platform && (($key==='platform'&&$platformView==='overview') || $key==='platform-'.$platformView)) || (!$platform && $page === $key);
            $navLinks .= '<a'.($active ? ' class="active" aria-current="page"' : '').' href="'.h($href).'">'.icon($icon).'<span>'.h($label).'</span></a>';
        }
        $options = '';
        $membershipTenantIds = [];
        if ($superadmin) {
            $options .= '<optgroup label="Piattaforma"><option value="platform"'.($platform && empty($_SESSION['platform_tenant_id']) ? ' selected' : '').'>Piattaforma · Superadmin</option></optgroup>';
            $real=''; $demo='';
            foreach ($platformTenants as $t) {
                $disabled = ($t['status'] ?? 'active') !== 'active';
                $selected = $platform && (int)($_SESSION['platform_tenant_id'] ?? 0) === (int)$t['id'] ? ' selected' : '';
                $label = $t['name'].' · '.((int)($t['is_demo'] ?? 0) ? 'Demo' : 'Scuola').' · '.tenant_status_label((string)$t['status']);
                $opt = '<option value="tenant:'.(int)$t['id'].'"'.$selected.($disabled ? ' disabled' : '').'>'.h($label).' · Gestione piattaforma</option>';
                foreach(['admin','secretary','teacher','parent','student'] as $ctxRole){$ctxSelected=!$platform&&!empty($context['superadmin_context'])&&(int)$context['tenant_id']===(int)$t['id']&&($context['role']??'')===$ctxRole?' selected':'';$opt.='<option value="superadmin:'.(int)$t['id'].':'.$ctxRole.'"'.$ctxSelected.($disabled?' disabled':'').'>'.h($t['name'].' · '.role_label($ctxRole).' · Superadmin').'</option>';}
                if ((int)($t['is_demo'] ?? 0)) $demo .= $opt; else $real .= $opt;
            }
            if ($real !== '') $options .= '<optgroup label="Scuole">'.$real.'</optgroup>';
            if ($demo !== '') $options .= '<optgroup label="Demo">'.$demo.'</optgroup>';
        }
        $membershipOptions='';
        foreach ($memberships ?? [] as $m) {
            if (($m['tenant_status'] ?? 'active') !== 'active' || (($m['status'] ?? 'active') !== 'active')) continue;
            $selected = !$platform && $context && (int)$context['id'] === (int)$m['id'] ? ' selected' : '';
            $membershipOptions .= '<option value="membership:'.(int)$m['id'].'"'.$selected.'>'.h($m['tenant_name'].' · '.role_label($m['role']).(((int)($m['tenant_is_demo'] ?? 0)) ? ' · Demo' : '')).'</option>';
        }
        if ($membershipOptions !== '') $options .= $superadmin ? '<optgroup label="I miei ruoli nelle scuole">'.$membershipOptions.'</optgroup>' : $membershipOptions;
        $platformTenant=null; foreach($platformTenants as $t) if((int)$t['id']===(int)($_SESSION['platform_tenant_id']??0)) $platformTenant=$t; $contextName = $platform ? ($platformTenant['name'] ?? 'Piattaforma Jisshi') : ($context['tenant_name'] ?? 'Scuola');
        $contextRole = $platform ? ($platformTenant ? 'Superadmin · gestione piattaforma' : 'Gestione scuole e sistema') : (!empty($context['superadmin_context']) ? 'Superadmin · '.role_label($context['role'] ?? '') : role_label($context['role'] ?? '')) . (!empty($context['campus_name']) ? ' · ' . $context['campus_name'] : ' · Tutta la scuola') . (!empty($context['academic_year_label']) ? ' · ' . $context['academic_year_label'] : '');
        $contextInitial = mb_strtoupper(mb_substr(trim((string)$contextName), 0, 1) ?: 'J');
        $sectionLabel = $platform ? 'Piattaforma' : 'Scuola';
        $logout = '<form method="post">'.csrf_field().'<input type="hidden" name="action" value="logout"><button class="btn ghost" type="submit">'.icon('box-arrow-right').'<span>Esci</span></button></form>';
        $contextBanner='';
        if(!empty($_SESSION['impersonation']) && is_array($_SESSION['impersonation'])){$imp=$_SESSION['impersonation'];$contextBanner='<div class="context-banner impersonation-banner" role="alert"><div><strong>Stai impersonando '.h($imp['target_name']??$user['name']).'</strong><span>'.h(($context['tenant_name']??'').' · '.role_label((string)($imp['role']??'')).' · scade alle '.date('H:i',(int)($imp['expires_at']??time())).' · Motivo: '.($imp['reason']??'')).'</span></div><form method="post">'.csrf_field().'<input type="hidden" name="action" value="stop_impersonation"><button class="btn primary" type="submit">Termina impersonificazione</button></form></div>';}
        elseif(!empty($context['superadmin_context'])){$contextBanner='<div class="context-banner" role="status"><div><strong>Contesto superadmin</strong><span>'.h(($context['tenant_name']??'').' · '.role_label((string)($context['role']??'')).' · Tutta la scuola'.(!empty($context['academic_year_label'])?' · '.$context['academic_year_label']:'').' · azioni auditate').'</span></div><form method="post">'.csrf_field().'<input type="hidden" name="action" value="switch_context"><input type="hidden" name="context" value="platform"><button class="btn secondary" type="submit">Torna alla piattaforma</button></form></div>';}
        $shell = '<div class="app-shell">'
            . '<aside class="sidebar"><a class="brand" href="'.($platform ? '?page=platform' : '?page=dashboard').'"><span class="mark" aria-hidden="true">J</span><span>Jisshi</span></a>'
            . '<div class="sidebar-section">'.h($sectionLabel).'</div>'
            . '<nav class="main-nav" aria-label="Navigazione principale">'.$navLinks.'</nav>'
            . '<div class="sidebar-account"><strong>'.h($user['name']).'</strong><span>'.h($contextRole).'</span>'.$logout.'</div></aside>'
            . '<div class="app-main"><header class="topbar-app">'
            . '<div class="mobile-brand"><a class="brand" href="'.($platform ? '?page=platform' : '?page=dashboard').'"><span class="mark" aria-hidden="true">J</span><span>Jisshi</span></a></div>'
            . '<div class="context-summary"><span class="context-avatar" aria-hidden="true">'.h($contextInitial).'</span><div><strong>'.h($contextName).'</strong><span>'.h($contextRole).'</span></div></div>'
            . '<form method="post" class="context-form">'.csrf_field().'<input type="hidden" name="action" value="switch_context"><label class="sr-only" for="context-select">Scuola e ruolo</label><select id="context-select" name="context" data-autosubmit aria-label="Scuola e ruolo">'.$options.'</select></form>'
            . '<div class="mobile-logout">'.$logout.'</div></header>'
            . '<main class="content" id="contenuto" tabindex="-1">'.$contextBanner.$body.'</main></div>'
            . '<nav class="mobile-nav" aria-label="Navigazione mobile">'.$navLinks.'</nav></div>';
    }
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
        . '<title>'.h($title).' · Jisshi</title><meta name="description" content="Piattaforma scolastica open source per registro elettronico e servizi per istituzioni scolastiche.">'
        . '<link rel="manifest" href="?route=manifest"><meta name="theme-color" content="#101c2e"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="Jisshi"><link rel="icon" href="public/assets/icons/icon.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="?route=pwa_icon&size=180">'
        . '<link href="public/assets/vendor/bootstrap/css/bootstrap.min.css?v='.JISSHI_VERSION.'" rel="stylesheet">'
        . '<link href="public/assets/css/jisshi.css?v='.JISSHI_VERSION.'" rel="stylesheet"></head><body class="'.$bodyClass.'">'
        . '<a class="skip-link" href="#contenuto">Vai al contenuto</a>'
        . ($user ? $shell : '<main id="contenuto" tabindex="-1">'.$body.'</main>')
        . '<script src="public/assets/vendor/bootstrap/js/bootstrap.bundle.min.js?v='.JISSHI_VERSION.'"></script>'
        . '<script src="public/assets/js/jisshi.js?v='.JISSHI_VERSION.'"></script></body></html>';
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = token(24);
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="'.h(csrf_token()).'">'; }
function require_csrf(): void {
    if (!hash_equals(csrf_token(), (string)($_POST['_csrf'] ?? ''))) {
        http_response_code(419); exit('Sessione scaduta. Torna indietro e riprova.');
    }
}
function flash(string $message, string $type = 'success'): void { $_SESSION['flash'] = [$type, $message]; }
function flash_html(): string {
    if (empty($_SESSION['flash'])) return '';
    [$type,$message] = $_SESSION['flash']; unset($_SESSION['flash']);
    return '<div class="alert '.h($type).'" role="'.($type === 'error' ? 'alert' : 'status').'">'.h($message).'</div>';
}
function role_label(string $role): string {
    return ['superadmin'=>'Superadmin','admin'=>'Amministratore scuola','secretary'=>'Segreteria','teacher'=>'Docente','parent'=>'Genitore/tutore','student'=>'Studente'][$role] ?? $role;
}

function installer_page(string $error = ''): void {
    $checks = [
        ['PHP ' . PHP_VERSION, version_compare(PHP_VERSION, '8.2.0', '>='), 'PHP 8.2+'],
        ['PDO MySQL', extension_loaded('pdo_mysql'), 'Database'],
        ['OpenSSL', extension_loaded('openssl'), 'Sicurezza'],
        ['Cartella scrivibile', is_writable(JISSHI_ROOT), 'Configurazione'],
        ['HTTPS', is_https(), 'Consigliato'],
        ['Cron', false, 'Facoltativo'],
    ];
    $checkHtml = '';
    foreach ($checks as [$name,$ok,$desc]) {
        $badge = $ok ? '<span class="badge">OK</span>' : (in_array($name,['Cron','HTTPS'],true) ? '<span class="badge warn">Facoltativo</span>' : '<span class="badge bad">Manca</span>');
        $checkHtml .= '<div class="check"><div><strong>'.h($name).'</strong><br><span>'.h($desc).'</span></div>'.$badge.'</div>';
    }
    $body = '<div class="install-shell">'
        . '<aside class="install-aside"><div class="brand"><span class="mark" aria-hidden="true">J</span><span>Jisshi</span></div>'
        . '<div class="aside-copy"><div class="eyebrow">Installazione guidata</div><h2>La piattaforma, pronta senza complessità.</h2>'
        . '<p>Requisiti, database e account superadmin in un percorso breve e verificabile. Nessuna scuola viene creata durante l’installazione.</p></div>'
        . '<ul class="aside-points"><li>'.icon('shield-check').'<span>Pacchetto verificato con checksum e manifest</span></li>'
        . '<li>'.icon('building').'<span>Hosting condiviso PHP/MySQL</span></li>'
        . '<li>'.icon('arrow-repeat').'<span>Manutenzione anche senza cron</span></li></ul></aside>'
        . '<section class="install-main"><div class="install-panel">'
        . '<div class="install-top"><span class="pill">Versione '.JISSHI_VERSION.'</span><span class="muted">Piattaforma inizialmente vuota</span></div>'
        . '<div class="eyebrow">Configurazione</div><h1>Configura la piattaforma</h1>'
        . '<p class="lead">Inserisci i dati del database e crea l’account che gestirà scuole, demo e aggiornamenti.</p>'
        . '<ol class="progress-steps" aria-label="Avanzamento installazione"><li class="is-complete">1 · Requisiti</li><li class="is-current" aria-current="step">2 · Database</li><li>3 · Superadmin</li></ol>'
        . ($error ? '<div class="alert error" role="alert">'.h($error).'</div>' : '')
        . '<section class="card"><div class="form-section"><h2>Requisiti hosting</h2><p>Controlli disponibili prima della creazione della piattaforma.</p><div class="checks">'.$checkHtml.'</div></div>'
        . '<form method="post">'.csrf_field().'<input type="hidden" name="action" value="install">'
        . '<div class="form-section"><h2>Database</h2><p>Usa i dati MySQL forniti dall’hosting. Le credenziali non vengono mostrate di nuovo.</p><div class="form">'
        . '<label>Host MySQL<input name="db_host" value="localhost" required autocomplete="off"></label>'
        . '<label>Porta MySQL<input name="db_port" type="number" value="3306" required inputmode="numeric"></label>'
        . '<label>Nome database<input name="db_name" required autocomplete="off"></label>'
        . '<label>Utente database<input name="db_user" required autocomplete="off"></label>'
        . '<label>Password database<input name="db_pass" type="password" autocomplete="new-password"></label>'
        . '<label>Prefisso tabelle<input name="db_prefix" value="jisshi_" pattern="[A-Za-z0-9_]+" required autocomplete="off"></label>'
        . '<label class="full">Manutenzione<select name="cron_mode"><option value="none">Senza cron — automatica</option><option value="cronjob">cron-job.org ogni 5 minuti</option><option value="hosting">Cron dell’hosting</option></select><span class="field-help">La piattaforma resta utilizzabile anche senza cron configurato sul server.</span></label>'
        . '</div></div>'
        . '<div class="form-section"><h2>Superadmin</h2><p>Questo account gestisce scuole, utenti, demo, backup e aggiornamenti. L’accesso alle funzioni di una scuola richiede selezione esplicita di scuola e ruolo ed è auditato.</p><div class="form">'
        . '<label>Nome superadmin<input name="superadmin_name" required autocomplete="name"></label>'
        . '<label>Email superadmin<input name="superadmin_email" type="email" required autocomplete="email"></label>'
        . '<label class="full">Password superadmin<input name="superadmin_password" type="password" minlength="12" required autocomplete="new-password"><span class="field-help">Almeno 12 caratteri, con maiuscola, minuscola, numero e simbolo.</span></label>'
        . '</div><div class="alert info">Nessuna scuola e nessuna demo verranno create ora.</div></div>'
        . '<div class="actions"><span class="muted">Al termine l’installatore verrà bloccato.</span><button class="btn primary" type="submit">Crea piattaforma vuota</button></div></form></section>'
        . '</div></section></div>';
    layout('Installazione', $body);
}

function handle_install(): void {
    require_csrf();
    try {
        if (is_file(CONFIG_FILE)) throw new ValidationException('Jisshi risulta già installato.');
        $dbHost = clean_text($_POST['db_host'] ?? 'localhost', 190, 'Host MySQL');
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $dbHost)) throw new ValidationException('Host MySQL non valido.');
        $dbPort = filter_var($_POST['db_port'] ?? 3306, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>65535]]);
        if ($dbPort === false) throw new ValidationException('Porta MySQL non valida.');
        $dbName = clean_text($_POST['db_name'] ?? '', 64, 'Nome database');
        $dbUser = clean_text($_POST['db_user'] ?? '', 64, 'Utente database');
        $prefix = (string)($_POST['db_prefix'] ?? 'jisshi_');
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,19}$/', $prefix)) throw new ValidationException('Prefisso tabelle non valido.');
        $cronMode = (string)($_POST['cron_mode'] ?? 'none');
        if (!in_array($cronMode, ['none','cronjob','hosting'], true)) throw new ValidationException('Modalità manutenzione non valida.');
        $superadminName = clean_text($_POST['superadmin_name'] ?? '', 190, 'Nome superadmin');
        $superadminEmail = valid_email((string)($_POST['superadmin_email'] ?? ''));
        $superadminPassword = (string)($_POST['superadmin_password'] ?? '');
        validate_password($superadminPassword);
        $config = [
            'db_host' => $dbHost, 'db_port' => $dbPort, 'db_name' => $dbName, 'db_user' => $dbUser,
            'db_pass' => (string)($_POST['db_pass'] ?? ''), 'db_prefix' => $prefix,
            'app_key' => token(32), 'cron_token' => token(32), 'cron_mode' => $cronMode,
            'installed_at' => now(), 'version' => JISSHI_VERSION,
        ];
        if (!extension_loaded('pdo_mysql')) throw new ValidationException('Estensione PDO MySQL non disponibile.');
        if (!is_writable(JISSHI_ROOT)) throw new ValidationException('La cartella non è scrivibile dal server web.');
        $pdo = db($config);
        create_schema($pdo, $config);
        $existingTenants=(int)$pdo->query('SELECT COUNT(*) FROM '.table($config,'tenants'))->fetchColumn();
        $existingIdentities=(int)$pdo->query('SELECT COUNT(*) FROM '.table($config,'identities'))->fetchColumn();
        if ($existingTenants > 0 || $existingIdentities > 0) {
            throw new ValidationException('Il database contiene già dati Jisshi. Usa un database vuoto o un prefisso tabelle diverso.');
        }
        $superadminId = create_identity($pdo, $config, $superadminEmail, $superadminPassword, $superadminName);
        $stmt=$pdo->prepare('INSERT INTO '.table($config,'platform_roles').' (identity_id,role,created_at) VALUES (?,?,?)');
        $stmt->execute([$superadminId,'superadmin',now()]);
        setting($pdo, $config, 'cron_mode', $cronMode);
        setting($pdo, $config, 'last_maintenance', now());
        setting($pdo, $config, 'demo_enabled', '0');
        setting($pdo, $config, 'platform_created_at', now());
        $storage = JISSHI_ROOT . '/jisshi-storage';
        if (!is_dir($storage) && !mkdir($storage, 0750, true) && !is_dir($storage)) throw new RuntimeException('storage');
        @chmod($storage, 0750);
        file_put_contents($storage . '/.htaccess', "Require all denied\nDeny from all\n");
        file_put_contents($storage . '/web.config', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n");
        file_put_contents($storage . '/index.html', '');
        $written = file_put_contents(CONFIG_FILE, "<?php\nreturn " . var_export($config, true) . ";\n", LOCK_EX);
        if ($written === false) throw new RuntimeException('config');
        @chmod(CONFIG_FILE, 0640);
        audit($pdo, $config, null, $superadminId, 'installed', 'Piattaforma vuota Jisshi ' . JISSHI_VERSION);
        session_regenerate_id(true); rotate_csrf();
        $_SESSION['identity_id'] = $superadminId;
        $_SESSION['context_mode'] = 'platform';
        unset($_SESSION['membership_id']);
        $_SESSION['authenticated_at'] = time(); $_SESSION['last_activity'] = time();
        flash('Piattaforma creata. Ora puoi aggiungere la prima scuola o installare la demo.');
        redirect('?page=platform');
    } catch (ValidationException $e) {
        installer_page($e->getMessage()); exit;
    } catch (Throwable $e) {
        error_log('Jisshi install failed: ' . get_class($e));
        installer_page('Installazione non riuscita. Verifica dati MySQL e permessi della cartella, poi riprova.'); exit;
    }
}

function current_user(PDO $pdo, array $config): ?array {
    if (empty($_SESSION['identity_id'])) return null;
    if(!empty($_SESSION['session_record_id'])){
        $sess=fetch_one($pdo,'SELECT revoked_at,last_seen_at FROM '.table($config,'identity_sessions').' WHERE id=? AND identity_id=?',[(int)$_SESSION['session_record_id'],(int)$_SESSION['identity_id']]);
        if(!$sess||!empty($sess['revoked_at'])){unset($_SESSION['identity_id'],$_SESSION['session_record_id']);return null;}
        if(strtotime((string)$sess['last_seen_at'])<time()-300)execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET last_seen_at=? WHERE id=?',[now(),(int)$_SESSION['session_record_id']]);
    }
    $stmt = $pdo->prepare('SELECT id,email,name,status FROM ' . table($config, 'identities') . ' WHERE id=?');
    $stmt->execute([(int)$_SESSION['identity_id']]);
    $row=$stmt->fetch() ?: null; if($row && ($row['status']??'active')!=='active'){unset($_SESSION['identity_id'],$_SESSION['session_record_id'],$_SESSION['impersonation'],$_SESSION['superadmin_context']);return null;} return $row;
}

function memberships(PDO $pdo, array $config, int $identityId): array {
    $stmt = $pdo->prepare('SELECT m.*, t.name AS tenant_name, t.code AS tenant_code, t.type AS tenant_type, t.status AS tenant_status, t.is_demo AS tenant_is_demo, cp.name AS campus_name, (SELECT y.label FROM ' . table($config, 'academic_years') . ' y WHERE y.tenant_id=m.tenant_id ORDER BY y.starts_on DESC LIMIT 1) AS academic_year_label FROM ' . table($config, 'memberships') . ' m JOIN ' . table($config, 'tenants') . ' t ON t.id=m.tenant_id LEFT JOIN ' . table($config, 'campuses') . ' cp ON cp.id=m.campus_id AND cp.tenant_id=m.tenant_id WHERE m.identity_id=? ORDER BY t.name, m.role');
    $stmt->execute([$identityId]);
    return $stmt->fetchAll();
}

function current_context(array $memberships): ?array {
    $today=date('Y-m-d'); $active=array_values(array_filter($memberships,fn($m)=>(($m['tenant_status'] ?? 'active')==='active') && (($m['status'] ?? 'active')==='active') && (empty($m['valid_from']) || $m['valid_from']<=$today) && (empty($m['valid_to']) || $m['valid_to']>=$today)));
    if (!$active) return null;
    $selected = (int)($_SESSION['membership_id'] ?? 0);
    foreach ($active as $m) if ((int)$m['id'] === $selected) return $m;
    $_SESSION['membership_id'] = (int)$active[0]['id'];
    return $active[0];
}
function platform_tenants(PDO $pdo, array $config): array { return fetch_all($pdo,'SELECT id,name,code,type,status,is_demo FROM '.table($config,'tenants').' ORDER BY is_demo ASC,name ASC'); }
function switch_context_value(PDO $pdo, array $config, array $user, bool $superadmin): bool {
    if(!empty($_SESSION['impersonation'])) return false;
    $value=(string)($_POST['context'] ?? $_POST['membership_id'] ?? '');
    if ($value==='platform' || $value==='0') { if(!$superadmin) return false; $_SESSION['context_mode']='platform'; unset($_SESSION['membership_id'],$_SESSION['platform_tenant_id'],$_SESSION['superadmin_context']); audit($pdo,$config,null,(int)$user['id'],'superadmin_context_selected','platform'); return true; }
    if (str_starts_with($value,'superadmin:')) {
        if(!$superadmin) return false; $parts=explode(':',$value); $tenantId=(int)($parts[1]??0); $role=(string)($parts[2]??'admin');
        if(!in_array($role,['admin','secretary','teacher','parent','student'],true)) return false;
        $tenant=fetch_one($pdo,'SELECT id,status FROM '.table($config,'tenants').' WHERE id=?',[$tenantId]);
        if(!$tenant || $tenant['status']!=='active') return false;
        $_SESSION['context_mode']='superadmin_tenant'; $_SESSION['superadmin_context']=['tenant_id'=>$tenantId,'role'=>$role,'started_at'=>time()]; $_SESSION['platform_tenant_id']=$tenantId; unset($_SESSION['membership_id']);
        audit($pdo,$config,$tenantId,(int)$user['id'],'superadmin_context_selected','role='.$role); return true;
    }
    if (str_starts_with($value,'tenant:')) {
        if(!$superadmin) return false; $tenantId=(int)substr($value,7);
        $tenant=fetch_one($pdo,'SELECT id,status FROM '.table($config,'tenants').' WHERE id=?',[$tenantId]);
        if(!$tenant || $tenant['status']!=='active') return false;
        $_SESSION['context_mode']='platform'; $_SESSION['platform_tenant_id']=$tenantId; unset($_SESSION['membership_id'],$_SESSION['superadmin_context']);
        audit($pdo,$config,$tenantId,(int)$user['id'],'superadmin_context_selected','platform_tenant'); return true;
    }
    $id=str_starts_with($value,'membership:') ? (int)substr($value,11) : (int)$value;
    foreach(memberships($pdo,$config,(int)$user['id']) as $m) if((int)$m['id']===$id && ($m['tenant_status']??'active')==='active' && ($m['status']??'active')==='active'){$_SESSION['membership_id']=$id;$_SESSION['context_mode']='tenant';unset($_SESSION['platform_tenant_id'],$_SESSION['superadmin_context']);return true;}
    return false;
}
function superadmin_tenant_context(PDO $pdo,array $config,array $user,bool $superadmin): ?array {
    if(!$superadmin || empty($_SESSION['superadmin_context']) || !is_array($_SESSION['superadmin_context'])) return null;
    $tenantId=(int)($_SESSION['superadmin_context']['tenant_id']??0); $role=(string)($_SESSION['superadmin_context']['role']??'admin');
    if(!in_array($role,['admin','secretary','teacher','parent','student'],true)) return null;
    $t=fetch_one($pdo,'SELECT * FROM '.table($config,'tenants').' WHERE id=? AND status=\'active\'',[$tenantId]); if(!$t) return null;
    $year=fetch_one($pdo,'SELECT label FROM '.table($config,'academic_years').' WHERE tenant_id=? ORDER BY starts_on DESC LIMIT 1',[$tenantId]);
    return ['id'=>0,'identity_id'=>(int)$user['id'],'tenant_id'=>$tenantId,'tenant_name'=>$t['name'],'tenant_code'=>$t['code'],'tenant_type'=>$t['type'],'tenant_status'=>$t['status'],'tenant_is_demo'=>$t['is_demo'],'campus_id'=>0,'campus_name'=>null,'role'=>$role,'status'=>'active','valid_from'=>null,'valid_to'=>null,'academic_year_label'=>$year['label']??null,'superadmin_context'=>true];
}
function impersonation_state(): ?array { return !empty($_SESSION['impersonation']) && is_array($_SESSION['impersonation']) ? $_SESSION['impersonation'] : null; }
function impersonation_expired(): bool { $imp=impersonation_state(); return $imp && (int)($imp['expires_at']??0)<=time(); }
function end_impersonation(PDO $pdo,array $config,string $reason='manual'): ?array {
    $imp=impersonation_state(); if(!$imp) return null;
    audit($pdo,$config,(int)$imp['tenant_id'],(int)$imp['actor_id'],'impersonation_ended','target='.(int)$imp['target_id'].' role='.$imp['role'].' reason='.$reason);
    unset($_SESSION['impersonation']); $_SESSION['context_mode']='platform'; unset($_SESSION['membership_id'],$_SESSION['superadmin_context']); $_SESSION['platform_tenant_id']=(int)$imp['tenant_id'];
    if(session_status()===PHP_SESSION_ACTIVE){session_regenerate_id(true);rotate_csrf();}
    return $imp;
}
function impersonation_blocked_action(string $action): bool {
    return in_array($action,['setup_mfa','enable_mfa','disable_mfa','generate_recovery_codes','revoke_session','revoke_other_sessions','revoke_passkey','create_api_token','revoke_api_token','create_webhook','revoke_webhook','bulk_students','bulk_users','bulk_memberships','import_commit','import_users_commit','remove_demo','restore_backup','confirm_platform_backup','confirm_platform_tenant_restore','confirm_tenant_backup','delete_school','archive_school','update_membership_status','user_identity_status','user_reset_link','user_revoke_sessions','user_disable_mfa','user_revoke_passkey','start_impersonation','switch_context','create_user','resend_invite','revoke_invite','promote_students','close_academic_year'],true);
}
function audit_context_action(PDO $pdo,array $config,array $user,?array $context,string $action): void {
    $imp=impersonation_state();
    if($imp) audit($pdo,$config,(int)$imp['tenant_id'],(int)$imp['actor_id'],'impersonation_action','target='.(int)$imp['target_id'].' role='.$imp['role'].' action='.$action);
    elseif($context && !empty($context['superadmin_context'])) audit($pdo,$config,(int)$context['tenant_id'],(int)$user['id'],'superadmin_context_action','role='.$context['role'].' action='.$action);
}
function tenant_status_label(string $status): string {
    return ['active'=>'Attiva','suspended'=>'Sospesa','archived'=>'Archiviata'][$status] ?? $status;
}

function login_page(string $error = '', bool $demoEnabled = false): void {
    $body = '<div class="auth-shell">'
        . '<aside class="auth-aside"><div class="brand"><span class="mark" aria-hidden="true">J</span><span>Jisshi</span></div>'
        . '<div class="aside-copy"><div class="eyebrow">Accesso unico</div><h2>Scuole e ruoli, in un unico posto.</h2>'
        . '<p>Accedi una volta e passa da una scuola all’altra mantenendo separati permessi e contesto.</p></div>'
        . '<ul class="aside-points"><li>'.icon('shield-check').'<span>Contesto scuola e ruolo sempre visibile</span></li>'
        . '<li>'.icon('people').'<span>Un account per più istituzioni</span></li>'
        . '<li>'.icon('journal-text').'<span>Registro e comunicazioni essenziali</span></li></ul></aside>'
        . '<section class="auth-main"><div class="auth-panel"><div class="eyebrow">Jisshi</div><h1>Accedi</h1>'
        . '<p class="lead">Usa l’account collegato alla piattaforma o alla tua scuola.</p>'
        . '<section class="card" aria-label="Modulo di accesso">'
        . ($error ? '<div class="alert error" role="alert">'.h($error).'</div>' : '') . flash_html()
        . '<form method="post" class="auth-form">'.csrf_field().'<input type="hidden" name="action" value="login">'
        . '<label>Email<input name="email" type="email" required autocomplete="email" inputmode="email"></label>'
        .  '<label>Password<input id="login-password" name="password" type="password" required autocomplete="current-password"></label><label>Codice MFA o recupero se attivo<input name="mfa_code" autocomplete="one-time-code"></label>'
        . '<button class="btn secondary" type="button" data-password-toggle="login-password" aria-pressed="false">Mostra</button>'
        . '<button class="btn primary" type="submit">Accedi</button></form><button class="btn secondary mt-3" type="button" data-passkey-login data-csrf="'.h(csrf_token()).'">Accedi con passkey</button><p class="muted" data-passkey-status role="status" aria-live="polite"></p>'
        . ($demoEnabled ? '<div class="demo mt-4"><strong>Account demo — solo dati inventati</strong><br>admin@jisshi.local · docente@jisshi.local<br>genitore@jisshi.local · studente@jisshi.local<br>Password: <code>JisshiDemo2026!</code></div>' : '')
        . '</section></div></section></div>';
    layout('Accedi', $body);
}

function app_update_status(PDO $pdo,array $config): array { $d=json_decode((string)(setting($pdo,$config,'app_update_status')??''),true); return is_array($d)?$d:[]; }
function app_update_check(PDO $pdo,array $config,?int $actorId=null): array {
    $status=['checked_at'=>now(),'current_version'=>JISSHI_VERSION,'available'=>false,'error'=>null];
    try{
        $url='https://api.github.com/repos/SimoRNX/jisshi/releases/latest';
        $body=reference_http_get($url,1048576,8,['api.github.com']);
        $release=json_decode($body,true); if(!is_array($release)||empty($release['tag_name']))throw new RuntimeException('Risposta release non valida.');
        $version=ltrim((string)$release['tag_name'],'vV');
        $status+=['available_version'=>$version,'available'=>version_compare($version,JISSHI_VERSION,'>'),'name'=>(string)($release['name']??('Jisshi v'.$version)),'published_at'=>(string)($release['published_at']??''),'notes'=>mb_substr((string)($release['body']??''),0,12000),'url'=>(string)($release['html_url']??'')];
    }catch(Throwable $e){$status['error']=$e->getMessage();}
    $old=app_update_status($pdo,$config); if(!empty($old['snoozed_until']))$status['snoozed_until']=$old['snoozed_until'];
    setting($pdo,$config,'app_update_status',json_encode($status,JSON_UNESCAPED_UNICODE));
    audit($pdo,$config,null,$actorId,'app_update_checked',!empty($status['available'])?'available':'current');
    return $status;
}
function app_update_schedule(PDO $pdo,array $config): void {
    if(automation_settings($pdo,$config)['app_update_policy']==='off')return;
    $st=app_update_status($pdo,$config); $last=strtotime((string)($st['checked_at']??''))?:0;
    if($last>time()-86400)return;
    $exists=fetch_one($pdo,'SELECT id FROM '.table($config,'jobs').' WHERE type=? AND status IN ("pending","failed")',['app_update_check']);
    if(!$exists)execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',['app_update_check',null,now(),'pending',now()]);
}
function app_update_banner(PDO $pdo,array $config): string {
    if(automation_settings($pdo,$config)['app_update_policy']==='off')return '';
    $st=app_update_status($pdo,$config);
    if(empty($st['available'])||(!empty($st['snoozed_until'])&&strtotime((string)$st['snoozed_until'])>time()))return '';
    $date=!empty($st['published_at'])?date('d/m/Y',strtotime((string)$st['published_at'])):'—';
    return '<section class="update-banner" aria-label="Aggiornamento disponibile"><div class="eyebrow">Aggiornamento disponibile</div><h2>'.h($st['name']??'Nuova versione Jisshi').'</h2>'
      .'<p><strong>Versione attuale:</strong> '.h(JISSHI_VERSION).' · <strong>Disponibile:</strong> '.h($st['available_version']??'').' · <strong>Data:</strong> '.h($date).' · <strong>Ultimo controllo:</strong> '.h($st['checked_at']??'—').'</p>'
      .'<p>Prima dell’aggiornamento viene creato un backup dei file; configurazione, storage e database sono preservati. È disponibile rollback. Scarica anche il backup completo dalla sezione Sistema.</p>'
      .(!empty($st['notes'])?'<details><summary>Note di rilascio</summary><div class="update-notes">'.h($st['notes']).'</div></details>':'')
      .'<div class="action-row"><form method="post" action="index.php">'.csrf_field().'<input type="hidden" name="action" value="bootstrap_update"><button class="btn primary" type="submit">Aggiorna ora</button></form>'
      .'<form method="post">'.csrf_field().'<input type="hidden" name="action" value="snooze_app_update"><button class="btn secondary" type="submit">Ricorda più tardi</button></form></div></section>';
}


function enqueue_job(PDO $pdo,array $config,string $type,array $payload,int $delaySeconds=0): int {
    execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',[$type,json_encode($payload,JSON_UNESCAPED_UNICODE),date('Y-m-d H:i:s',time()+max(0,$delaySeconds)),'pending',now()]);
    return (int)$pdo->lastInsertId();
}
function secret_encrypt(array $config,string $plain): string {
    $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($plain,'aes-256-gcm',integration_crypt_key($config),OPENSSL_RAW_DATA,$iv,$tag);
    if($cipher===false)throw new ValidationException('Cifratura segreto non riuscita.');
    return json_encode(['iv'=>base64_encode($iv),'tag'=>base64_encode($tag),'ciphertext'=>base64_encode($cipher)]);
}
function secret_decrypt(array $config,string $encoded): ?string {
    $data=json_decode($encoded,true);if(!is_array($data)||empty($data['ciphertext']))return null;
    $plain=openssl_decrypt(base64_decode((string)$data['ciphertext']),'aes-256-gcm',integration_crypt_key($config),OPENSSL_RAW_DATA,base64_decode((string)($data['iv']??'')),base64_decode((string)($data['tag']??'')));
    return $plain===false?null:$plain;
}
function api_authenticate(PDO $pdo,array $config,string $requiredScope): array {
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: private, no-store');
    $auth=(string)($_SERVER['HTTP_AUTHORIZATION']??'');$raw=str_starts_with($auth,'Bearer ')?trim(substr($auth,7)):'';
    $token=$raw!==''?fetch_one($pdo,'SELECT * FROM '.table($config,'api_tokens').' WHERE token_hash=? AND status="active"',[hash('sha256',$raw)]):null;
    if(!$token){http_response_code(401);echo json_encode(['ok'=>false,'error'=>'unauthorized']);exit;}
    if(!empty($token['expires_at'])&&strtotime((string)$token['expires_at'])<time()){http_response_code(401);echo json_encode(['ok'=>false,'error'=>'token_expired']);exit;}
    $scopes=array_filter(array_map('trim',explode(',',(string)$token['scopes'])));
    if(!in_array($requiredScope,$scopes,true)){http_response_code(403);echo json_encode(['ok'=>false,'error'=>'insufficient_scope','required_scope'=>$requiredScope]);exit;}
    $limit=max(1,min(1000,(int)($token['rate_limit_per_minute']??120)));$window=$token['window_started_at']??null;$count=(int)($token['request_count']??0);
    if(!$window||strtotime((string)$window)<time()-60){$window=now();$count=1;}else $count++;
    if($count>$limit){header('Retry-After: 60');http_response_code(429);echo json_encode(['ok'=>false,'error'=>'rate_limited']);exit;}
    execute_sql($pdo,'UPDATE '.table($config,'api_tokens').' SET last_used_at=?,request_count=?,window_started_at=? WHERE id=?',[now(),$count,$window,(int)$token['id']]);
    header('X-RateLimit-Limit: '.$limit);header('X-RateLimit-Remaining: '.max(0,$limit-$count));
    return $token;
}
function validate_webhook_url(string $url,bool $resolve=false): string {
    $url=trim($url);$parts=parse_url($url);
    if(!$parts||($parts['scheme']??'')!=='https'||empty($parts['host'])||isset($parts['user'])||isset($parts['pass']))throw new ValidationException('URL webhook non valido: usare HTTPS senza credenziali.');
    $host=strtolower((string)$parts['host']);
    if(in_array($host,['localhost','localhost.localdomain'],true)||str_ends_with($host,'.local')||str_ends_with($host,'.internal'))throw new ValidationException('URL webhook verso rete interna non consentito.');
    $ips=[];
    if(filter_var($host,FILTER_VALIDATE_IP))$ips=[$host];
    elseif($resolve){$ips=gethostbynamel($host)?:[];foreach((dns_get_record($host,DNS_AAAA)?:[]) as $r)if(!empty($r['ipv6']))$ips[]=$r['ipv6'];if(!$ips)throw new ValidationException('Host webhook non risolvibile.');}
    foreach($ips as $ip)if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))throw new ValidationException('URL webhook verso indirizzo privato o riservato non consentito.');
    if(strlen($url)>1000)throw new ValidationException('URL webhook troppo lungo.');
    return $url;
}
function webhook_queue_event(PDO $pdo,array $config,int $tenantId,string $event,array $data): int {
    $queued=0;
    try{$subs=fetch_all($pdo,'SELECT * FROM '.table($config,'webhook_subscriptions').' WHERE tenant_id=? AND status="active"',[$tenantId]);}catch(Throwable){return 0;}
    foreach($subs as $sub){
        $events=array_filter(array_map('trim',explode(',',(string)$sub['events'])));
        if(!in_array($event,$events,true)&&!in_array('*',$events,true))continue;
        $payload=['subscription_id'=>(int)$sub['id'],'tenant_id'=>$tenantId,'event'=>$event,'delivery_id'=>bin2hex(random_bytes(16)),'occurred_at'=>now(),'data'=>$data];
        enqueue_job($pdo,$config,'webhook_delivery',$payload);$queued++;
    }
    return $queued;
}
function webhook_process_delivery(PDO $pdo,array $config,array $payload): void {
    $sub=fetch_one($pdo,'SELECT * FROM '.table($config,'webhook_subscriptions').' WHERE id=? AND tenant_id=? AND status="active"',[(int)($payload['subscription_id']??0),(int)($payload['tenant_id']??0)]);
    if(!$sub)throw new ValidationException('Sottoscrizione webhook non attiva.');
    $url=validate_webhook_url((string)$sub['url'],true);$secret=secret_decrypt($config,(string)$sub['secret_encrypted']);
    if(!$secret)throw new ValidationException('Segreto webhook non disponibile.');
    $body=json_encode(['event'=>$payload['event']??'','delivery_id'=>$payload['delivery_id']??'','occurred_at'=>$payload['occurred_at']??now(),'tenant_id'=>(int)$sub['tenant_id'],'data'=>$payload['data']??[]],JSON_UNESCAPED_UNICODE);
    $headers=['Content-Type: application/json','X-Jisshi-Event: '.($payload['event']??''),'X-Jisshi-Delivery: '.($payload['delivery_id']??''),'X-Jisshi-Signature: sha256='.hash_hmac('sha256',$body,$secret)];
    $status=0;
    if(function_exists('curl_init')){
        $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);
        curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$error=curl_error($ch);curl_close($ch);
        if($status<200||$status>=300)throw new ValidationException('Webhook HTTP '.($status?:0).($error?' '.$error:''));
    }else{
        $context=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>$body,'timeout'=>10,'ignore_errors'=>true,'follow_location'=>0],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $result=@file_get_contents($url,false,$context);$line=$http_response_header[0]??'';if(preg_match('/\s(\d{3})\s/',$line,$m))$status=(int)$m[1];
        if($result===false||$status<200||$status>=300)throw new ValidationException('Webhook HTTP '.($status?:0));
    }
    execute_sql($pdo,'UPDATE '.table($config,'webhook_subscriptions').' SET last_delivered_at=?,last_error=NULL WHERE id=?',[now(),(int)$sub['id']]);
    audit($pdo,$config,(int)$sub['tenant_id'],null,'webhook_delivered',(string)($payload['event']??''));
}
function backup_run_record(PDO $pdo,array $config,?int $tenantId,string $scope,string $action,array $payload,?int $actorId,bool $encrypted=false,string $status='completed'): void {
    try{execute_sql($pdo,'INSERT INTO '.table($config,'backup_runs').' (tenant_id,scope,action,status,checksum,counts_json,encrypted,actor_id,created_at) VALUES (?,?,?,?,?,?,?,?,?)',[$tenantId,$scope,$action,$status,$payload['checksum']??null,json_encode($payload['counts']??[],JSON_UNESCAPED_UNICODE),$encrypted?1:0,$actorId,now()]);}catch(Throwable){}
}
function backup_policy(PDO $pdo,array $config): array {
    return ['retention_days'=>max(1,min(3650,(int)(setting($pdo,$config,'backup_retention_days')?:30))),'rpo_hours'=>max(1,min(720,(int)(setting($pdo,$config,'backup_rpo_hours')?:24))),'rto_hours'=>max(1,min(720,(int)(setting($pdo,$config,'backup_rto_hours')?:8))),'verify_frequency_days'=>max(1,min(365,(int)(setting($pdo,$config,'backup_verify_frequency_days')?:30)))];
}
function report_aggregates(PDO $pdo,array $config,int $tenantId): array {
    return fetch_all($pdo,'SELECT module,status,COUNT(*) records,COALESCE(SUM(amount_cents),0) amount_cents,MIN(due_date) next_due FROM '.table($config,'module_records').' WHERE tenant_id=? GROUP BY module,status ORDER BY module,status',[$tenantId]);
}
function like_escape(string $value): string { return str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$value); }
function search_page(PDO $pdo,array $config,array $user,array $context): string {
    $tenant=(int)$context['tenant_id'];$q=trim((string)($_GET['q']??''));$body=page_header($context,'Ricerca','Solo risultati visibili nella scuola e con il ruolo attivo');
    $body.='<section class="section"><form method="get" class="toolbar" role="search"><input type="hidden" name="page" value="search"><label class="toolbar-search">Cerca studenti, classi, persone, gestioni e comunicazioni<input name="q" value="'.h($q).'" minlength="2" required autofocus></label><button class="btn primary">Cerca</button></form>';
    if(mb_strlen($q)<2)return $body.'<p class="muted">Inserisci almeno due caratteri.</p></section>';
    $like='%'.like_escape(normalize_search($q)).'%';$visibleStudents=visible_student_ids($pdo,$config,$user,$context);$visibleClasses=visible_class_ids($pdo,$config,$user,$context);
    $groups=[];
    $students=fetch_all($pdo,'SELECT id,first_name,last_name,class_id,status FROM '.table($config,'students').' WHERE tenant_id=? AND search_name LIKE ? ORDER BY last_name,first_name LIMIT 50',[$tenant,$like]);
    if($visibleStudents!==null)$students=array_values(array_filter($students,fn($r)=>in_array((int)$r['id'],$visibleStudents,true)));
    foreach($students as $r)$groups['Studenti'][]=['label'=>$r['last_name'].' '.$r['first_name'],'meta'=>status_label((string)$r['status']),'href'=>'?page=people&view=students&q='.urlencode($q)];
    $classes=fetch_all($pdo,'SELECT id,name,level,status FROM '.table($config,'classes').' WHERE tenant_id=? AND search_name LIKE ? ORDER BY name LIMIT 50',[$tenant,$like]);
    if($visibleClasses!==null)$classes=array_values(array_filter($classes,fn($r)=>in_array((int)$r['id'],$visibleClasses,true)));
    foreach($classes as $r)$groups['Classi'][]=['label'=>$r['name'],'meta'=>trim((string)$r['level'].' · '.status_label((string)$r['status'])),'href'=>'?page=classes&q='.urlencode($q)];
    if(can_manage($context)||is_teacher($context)){
        $people=fetch_all($pdo,'SELECT id,first_name,last_name,person_type,status FROM '.table($config,'people').' WHERE tenant_id=? AND search_name LIKE ? ORDER BY last_name,first_name LIMIT 50',[$tenant,$like]);
        foreach($people as $r)$groups['Persone'][]=['label'=>$r['last_name'].' '.$r['first_name'],'meta'=>trim((string)$r['person_type'].' · '.status_label((string)$r['status'])),'href'=>'?page=people&q='.urlencode($q)];
    }
    $records=fetch_all($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND search_name LIKE ? ORDER BY updated_at DESC,created_at DESC LIMIT 100',[$tenant,$like]);
    foreach($records as $r)if(module_can_view($pdo,$config,$user,$context,$r))$groups['Gestioni'][]=['label'=>$r['title'],'meta'=>(module_definitions()[$r['module']]['name']??$r['module']).' · '.module_status_label((string)$r['status']),'href'=>'?page=modules&module='.urlencode((string)$r['module']).'&record_id='.(int)$r['id']];
    $comms=fetch_all($pdo,'SELECT * FROM '.table($config,'communications').' WHERE tenant_id=? AND (LOWER(title) LIKE ? OR LOWER(body) LIKE ?) ORDER BY created_at DESC LIMIT 50',[$tenant,'%'.like_escape(mb_strtolower($q)).'%','%'.like_escape(mb_strtolower($q)).'%']);
    if($visibleClasses!==null)$comms=array_values(array_filter($comms,fn($c)=>empty($c['class_id'])||in_array((int)$c['class_id'],$visibleClasses,true)));
    foreach($comms as $r)$groups['Comunicazioni'][]=['label'=>$r['title'],'meta'=>date('d/m/Y',strtotime((string)$r['created_at'])),'href'=>'?page=communications'];
    if(!$groups)$body.='<p class="muted">Nessun risultato visibile per questa ricerca.</p>';
    foreach($groups as $label=>$items){$body.='<h2>'.h($label).'</h2><div class="list">';foreach(array_slice($items,0,25) as $item)$body.='<div class="row"><div><strong>'.h($item['label']).'</strong><br><span class="muted">'.h($item['meta']).'</span></div><a class="btn secondary" href="'.h($item['href']).'">Apri</a></div>';$body.='</div>';}
    return $body.'</section>';
}
function security_posture_html(PDO $pdo,array $config): string {
    $extensions=['pdo_mysql','mbstring','openssl','json','fileinfo','zip','curl'];$ext=[];foreach($extensions as $e)$ext[]=$e.': '.(extension_loaded($e)?'presente':'assente');
    $storage=JISSHI_ROOT.'/jisshi-storage';$lastRun=null;try{$lastRun=fetch_one($pdo,'SELECT * FROM '.table($config,'backup_runs').' ORDER BY created_at DESC,id DESC LIMIT 1');}catch(Throwable){}
    $mfa=0;$passkeys=0;try{$mfa=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'identity_mfa').' WHERE enabled=1')['c']??0);$passkeys=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'webauthn_credentials').' WHERE revoked_at IS NULL')['c']??0);}catch(Throwable){}
    $policy=backup_policy($pdo,$config);
    return '<h3>Postura di sicurezza e hosting</h3><p class="muted">Controlli tecnici osservabili dall’applicazione. Penetration test indipendente, prove su hosting reali, qualificazione cloud e certificazioni organizzative richiedono evidenze esterne e non sono dichiarate da questa schermata.</p><dl class="detail-grid">'
      .'<div><dt>PHP</dt><dd>'.h(PHP_VERSION).'</dd></div><div><dt>HTTPS richiesta corrente</dt><dd>'.(is_https()?'Sì':'No — usare HTTPS per dati reali').'</dd></div>'
      .'<div><dt>Estensioni</dt><dd>'.h(implode(' · ',$ext)).'</dd></div><div><dt>Storage protetto</dt><dd>'.(is_dir($storage)&&is_writable($storage)?'Presente e scrivibile':'Da verificare').'</dd></div>'
      .'<div><dt>Manutenzione</dt><dd>'.h((setting($pdo,$config,'cron_mode')?:($config['cron_mode']??'none')).' · ultima ' .(setting($pdo,$config,'last_maintenance')?:'mai')).'</dd></div>'
      .'<div><dt>Identità rafforzata</dt><dd>MFA TOTP: '.$mfa.' · Passkey attive: '.$passkeys.'</dd></div>'
      .'<div><dt>Librerie locali</dt><dd>Bootstrap 5.3.9 · Bootstrap Icons 1.13.2 · nessuna CDN</dd></div>'
      .'<div><dt>Backup / DR</dt><dd>Retention '.$policy['retention_days'].' giorni · RPO obiettivo '.$policy['rpo_hours'].' h · RTO obiettivo '.$policy['rto_hours'].' h · verifica ogni '.$policy['verify_frequency_days'].' giorni<br>Ultima operazione: '.h($lastRun?($lastRun['scope'].' '.$lastRun['action'].' · '.$lastRun['created_at']):'nessuna registrata').'</dd></div></dl>';
}

function process_jobs(PDO $pdo, array $config, int $limit = 20, int $budgetSeconds = 20, bool $viaCron = false): array {
    try{nightly_automation($pdo,$config,$viaCron);}catch(Throwable){}
    try{reference_schedule_check($pdo,$config);app_update_schedule($pdo,$config);}catch(Throwable){}
    $started = microtime(true);
    $processed = 0;
    $stmt = $pdo->prepare('SELECT * FROM ' . table($config, 'jobs') . ' WHERE status IN ("pending","failed") AND run_at<=? AND (locked_until IS NULL OR locked_until<?) ORDER BY run_at,id LIMIT ' . max(1, $limit));
    $stmt->execute([now(), now()]);
    foreach ($stmt->fetchAll() as $job) {
        if (microtime(true) - $started > $budgetSeconds) break;
        $lock = $pdo->prepare('UPDATE ' . table($config, 'jobs') . ' SET locked_until=?, attempts=attempts+1 WHERE id=? AND (locked_until IS NULL OR locked_until<?)');
        $lock->execute([date('Y-m-d H:i:s', time() + 120), $job['id'], now()]);
        if ($lock->rowCount() === 0) continue;
        try {
            if(($job['type']??'')==='reference_check')reference_check_updates($pdo,$config,null,false); if(($job['type']??'')==='reference_process'){$payload=json_decode((string)($job['payload']??'{}'),true);$meta=reference_process_loop($pdo,$config,(string)($payload['code']??''),null,12);if(($meta['phase']??'')==='ready'&&reference_update_mode($pdo,$config)==='auto')reference_apply_staged($pdo,$config,(string)$payload['code'],null);} if(($job['type']??'')==='reference_update_all')reference_update_all_loop($pdo,$config,null,12); if(($job['type']??'')==='app_update_check'){if(automation_settings($pdo,$config)['app_update_policy']!=='off')app_update_check($pdo,$config,null);} if(($job['type']??'')==='webhook_delivery'){ $payload=json_decode((string)($job['payload']??'{}'),true); webhook_process_delivery($pdo,$config,is_array($payload)?$payload:[]); } if(($job['type']??'')==='notification_delivery'){$payload=json_decode((string)($job['payload']??'{}'),true);audit($pdo,$config,isset($payload['tenant_id'])?(int)$payload['tenant_id']:null,null,'notification_queued_generic','push,email');} if(($job['type']??'')==='integration_delivery'){ $payload=json_decode((string)($job['payload']??'{}'),true); integration_process_delivery($pdo,$config,is_array($payload)?$payload:[]); }
            $done = $pdo->prepare('UPDATE ' . table($config, 'jobs') . ' SET status="done", locked_until=NULL, last_error=NULL WHERE id=?');
            $done->execute([$job['id']]);
            $processed++;
        } catch (Throwable $e) {
            $fail = $pdo->prepare('UPDATE ' . table($config, 'jobs') . ' SET status="failed", locked_until=NULL, last_error=?, run_at=? WHERE id=?');
            $fail->execute([$e->getMessage(), date('Y-m-d H:i:s', time() + 300), $job['id']]);
        }
    }
    setting($pdo, $config, 'last_maintenance', now());
    return ['processed'=>$processed, 'at'=>now()];
}

function opportunistic_maintenance(PDO $pdo, array $config): void {
    $referenceActive=false;
    try{reference_schedule_check($pdo,$config);app_update_schedule($pdo,$config);foreach(glob(reference_staging_dir().'/*.meta.json')?:[] as $metaFile){$meta=json_decode((string)file_get_contents($metaFile),true);if(is_array($meta)&&($meta['phase']??'')==='processing'){$referenceActive=true;reference_enqueue_process($pdo,$config,(string)$meta['code']);}}}catch(Throwable){}
    $last = setting($pdo, $config, 'last_maintenance');
    if (!$last || strtotime($last) < time() - ($referenceActive?15:300)) {
        try { process_jobs($pdo, $config, 10, $referenceActive?5:2); } catch (Throwable) {}
    }
}

function can_manage(array $context): bool { return !empty($context['superadmin_context']) || in_array($context['role'], ['admin','secretary'], true); }
function is_teacher(array $context): bool { return $context['role'] === 'teacher'; }
function is_parent(array $context): bool { return $context['role'] === 'parent'; }
function is_student(array $context): bool { return $context['role'] === 'student'; }

function fetch_all(PDO $pdo, string $sql, array $params = []): array {
    $stmt = $pdo->prepare($sql); $stmt->execute($params); return $stmt->fetchAll();
}
function fetch_one(PDO $pdo, string $sql, array $params = []): ?array {
    $stmt = $pdo->prepare($sql); $stmt->execute($params); return $stmt->fetch() ?: null;
}
function execute_sql(PDO $pdo, string $sql, array $params = []): void {
    $stmt = $pdo->prepare($sql); $stmt->execute($params);
}

function page_header(array $context, string $title, string $subtitle = ''): string {
    return flash_html() . '<header class="page-heading"><nav class="breadcrumb" aria-label="Percorso"><a href="?page=dashboard">Oggi</a> <span aria-hidden="true">/</span> <span aria-current="page">'.h($title).'</span></nav><div class="eyebrow">'.h($context['tenant_name']).'</div><h1>'.h($title).'</h1>'
        . '<p class="context-line">'.h(role_label($context['role'])) . ($subtitle ? ' · '.h($subtitle) : '') . '</p></header>';
}

function empty_state(string $title, string $text): string {
    return '<div class="list-empty"><strong>'.h($title).'</strong><br>'.h($text).'</div>';
}

function status_label(string $status): string {
    return ['active'=>'Attivo','invited'=>'Invitato','pending'=>'In attesa','suspended'=>'Sospeso','archived'=>'Archiviato','transferred'=>'Trasferito','withdrawn'=>'Ritirato','completed'=>'Completato','expired'=>'Scaduto','revoked'=>'Revocato','accepted'=>'Accettato'][$status] ?? $status;
}
function status_badge(string $status): string {
    $class=$status==='active'||$status==='accepted'?'badge':(in_array($status,['invited','pending','suspended'],true)?'badge warn':'badge bad');
    return '<span class="'.$class.'">'.h(status_label($status)).'</span>';
}
function optional_date(mixed $value,string $label): ?string {
    $value=trim((string)$value);
    return $value===''?null:valid_date($value,$label);
}
function date_range(array $data,string $fromKey='valid_from',string $toKey='valid_to'): array {
    $from=optional_date($data[$fromKey]??'','Data iniziale');
    $to=optional_date($data[$toKey]??'','Data finale');
    if($from && $to && $to<$from) throw new ValidationException('La data finale precede la data iniziale.');
    return [$from,$to];
}
function overlaps(?string $aFrom,?string $aTo,?string $bFrom,?string $bTo): bool {
    $aFrom=$aFrom?:'0001-01-01'; $aTo=$aTo?:'9999-12-31'; $bFrom=$bFrom?:'0001-01-01'; $bTo=$bTo?:'9999-12-31';
    return $aFrom<=$bTo && $bFrom<=$aTo;
}
function pagination_params(): array {
    $page=max(1,(int)($_GET['p']??1));
    $requestedPerPage=(int)($_GET['per_page']??25);$perPage=in_array($requestedPerPage,[25,50,100],true)?$requestedPerPage:25;
    return [$page,$perPage,($page-1)*$perPage];
}
function pagination_html(string $pageName,int $total,int $page,int $perPage,array $params=[]): string {
    $pages=max(1,(int)ceil($total/$perPage));
    if($pages<=1) return '<p class="muted">'.number_format($total,0,',','.').' risultati</p>';
    $html='<nav class="pagination" aria-label="Paginazione"><span>'.number_format($total,0,',','.').' risultati · Pagina '.$page.' di '.$pages.'</span><span class="action-row">';
    foreach([max(1,$page-1),$page,min($pages,$page+1)] as $n){
        if($n===$page){$html.='<span class="pill" aria-current="page">'.$n.'</span>';continue;}
        $query=array_merge($params,['page'=>$pageName,'p'=>$n,'per_page'=>$perPage]);
        $html.='<a class="btn secondary" href="?'.h(http_build_query($query)).'">'.$n.'</a>';
    }
    return $html.'</span></nav>';
}
function filter_toolbar(string $pageName,string $placeholder,array $hidden=[]): string {
    $q=(string)($_GET['q']??'');
    $html='<form method="get" class="toolbar" role="search"><input type="hidden" name="page" value="'.h($pageName).'">';
    foreach($hidden as $k=>$v)$html.='<input type="hidden" name="'.h($k).'" value="'.h($v).'">';
    $html.='<label class="toolbar-search"><span class="sr-only">Cerca</span><input name="q" value="'.h($q).'" placeholder="'.h($placeholder).'"></label>';
    return $html;
}
function select_options(array $rows,string $valueKey,string $labelKey,mixed $selected=null,string $empty='Tutti'): string {
    $html='<option value="">'.h($empty).'</option>';
    foreach($rows as $row)$html.='<option value="'.h($row[$valueKey]).'"'.((string)$row[$valueKey]===(string)$selected?' selected':'').'>'.h($row[$labelKey]).'</option>';
    return $html;
}
function tabs_html(string $pageName,string $current,array $tabs,string $param='view'): string {
    $html='<nav class="tabs" aria-label="Sezioni">';
    foreach($tabs as $key=>$label)$html.='<a href="?page='.h($pageName).'&'.h($param).'='.h($key).'"'.($key===$current?' class="active" aria-current="page"':'').'>'.h($label).'</a>';
    return $html.'</nav>';
}
function registry_counts(PDO $pdo,array $config,int $tenantId): array {
    $one=fn(string $sql)=> (int)(fetch_one($pdo,$sql,[$tenantId])['c']??0);
    return [
        'students_without_class'=>$one('SELECT COUNT(*) c FROM '.table($config,'students').' WHERE tenant_id=? AND status=\'active\' AND class_id IS NULL'),
        'students_without_guardian'=>$one('SELECT COUNT(*) c FROM '.table($config,'students').' s WHERE s.tenant_id=? AND s.status=\'active\' AND NOT EXISTS(SELECT 1 FROM '.table($config,'guardians').' g WHERE g.tenant_id=s.tenant_id AND g.student_id=s.id AND g.status=\'active\')'),
        'pending_invites'=>$one('SELECT COUNT(*) c FROM '.table($config,'invitations').' WHERE tenant_id=? AND status=\'pending\''),
        'expired_invites'=>$one('SELECT COUNT(*) c FROM '.table($config,'invitations').' WHERE tenant_id=? AND status=\'pending\' AND expires_at<NOW()'),
        'possible_duplicates'=>$one('SELECT COUNT(*) c FROM (SELECT search_name,birth_date FROM '.table($config,'people').' WHERE tenant_id=? AND status=\'active\' GROUP BY search_name,birth_date HAVING COUNT(*)>1) d'),
        'empty_classes'=>$one('SELECT COUNT(*) c FROM '.table($config,'classes').' c WHERE c.tenant_id=? AND c.status=\'active\' AND NOT EXISTS(SELECT 1 FROM '.table($config,'students').' s WHERE s.tenant_id=c.tenant_id AND s.class_id=c.id AND s.status=\'active\')'),
        'missing_levels'=>(tenant_level_codes($pdo,$config,$tenantId)?0:1),'missing_primary_campus'=>(primary_campus($pdo,$config,$tenantId)?0:1),'classes_without_teachers'=>$one('SELECT COUNT(*) c FROM '.table($config,'classes').' c WHERE c.tenant_id=? AND c.status=\'active\' AND NOT EXISTS(SELECT 1 FROM '.table($config,'assignments').' a WHERE a.tenant_id=c.tenant_id AND a.class_id=c.id AND a.status=\'active\')'),
    ];
}
function can_manage_campus(array $context,int $campusId): bool {
    if(!empty($context['superadmin_context'])||$context['role']==='admin') return true;
    $scope=(int)($context['campus_id']??0);
    return $scope===0 || $campusId===0 || $scope===$campusId;
}
function require_campus_scope(array $context,int $campusId): void {
    if(!can_manage_campus($context,$campusId)) throw new ValidationException('Plesso fuori dall’ambito assegnato.');
}
function create_invitation(PDO $pdo,array $config,int $tenantId,string $email,string $role,int $createdBy,?int $identityId=null,?int $personId=null,?int $studentId=null,int $campusId=0,?string $relationType=null): string {
    $raw=token(32);
    execute_sql($pdo,'UPDATE '.table($config,'invitations').' SET status=\'revoked\',updated_at=? WHERE tenant_id=? AND email=? AND role=? AND status=\'pending\'',[now(),$tenantId,$email,$role]);
    execute_sql($pdo,'INSERT INTO '.table($config,'invitations').' (tenant_id,identity_id,person_id,student_id,email,role,campus_id,relation_type,token_hash,status,expires_at,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$tenantId,$identityId,$personId,$studentId,$email,$role,$campusId,$relationType,hash('sha256',$raw),'pending',date('Y-m-d H:i:s',time()+7*86400),$createdBy,now(),now()]);
    audit($pdo,$config,$tenantId,$createdBy,'invitation_created',$role);
    return $raw;
}
function invite_link(string $raw): string {
    $host=(string)($_SERVER['HTTP_HOST']??'localhost');
    if(!preg_match('/^[A-Za-z0-9.-]+(?::[0-9]{1,5})?$/',$host))$host='localhost';
    return (is_https()?'https':'http').'://'.$host.($_SERVER['SCRIPT_NAME']??'/index.php').'?page=activate&token='.urlencode($raw);
}
function flash_invite(string $raw): void { $_SESSION['invite_link']=invite_link($raw); }
function invite_flash_html(): string {
    if(empty($_SESSION['invite_link']))return '';
    $link=(string)$_SESSION['invite_link']; unset($_SESSION['invite_link']);
    return '<div class="alert info"><strong>Link di invito monouso, valido 7 giorni.</strong><br><code>'.h($link).'</code><br>Consegnalo solo alla persona interessata. Non verrà mostrato di nuovo.</div>';
}

function activation_page(PDO $pdo,array $config,string $error=''): void {
    $token=(string)($_GET['token']??($_POST['token']??''));
    $invite=$token?fetch_one($pdo,'SELECT inv.*,t.name tenant_name FROM '.table($config,'invitations').' inv JOIN '.table($config,'tenants').' t ON t.id=inv.tenant_id WHERE inv.token_hash=?',[hash('sha256',$token)]):null;
    $valid=$invite && $invite['status']==='pending' && strtotime($invite['expires_at'])>=time();
    $body='<div class="auth-shell"><aside class="auth-aside"><a class="brand" href="?page=login"><span class="mark">J</span><span>Jisshi</span></a><div class="aside-copy"><p class="eyebrow">Attivazione account</p><h2>Un unico accesso per le tue scuole.</h2><p>Il link è monouso e scade dopo 7 giorni.</p></div></aside><main class="auth-main"><section class="auth-panel"><div class="card"><p class="eyebrow">Invito</p><h1>Attiva il tuo accesso</h1>';
    if($error)$body.='<div class="alert error" role="alert">'.h($error).'</div>';
    if(!$valid){
        $body.='<div class="alert error" role="alert">Link non valido, scaduto o già utilizzato. Chiedi alla segreteria un nuovo invito.</div><p><a class="btn secondary" href="?page=login">Vai all’accesso</a></p>';
    } else {
        $existing=fetch_one($pdo,'SELECT id,name FROM '.table($config,'identities').' WHERE email=?',[$invite['email']]);
        $body.='<p class="lead">Sei stato invitato in <strong>'.h($invite['tenant_name']).'</strong> come <strong>'.h(role_label($invite['role'])).'</strong> per l’email <strong>'.h($invite['email']).'</strong>.</p>';
        if($existing && empty($_SESSION['identity_id'])){
            $body.='<div class="alert info">Hai già un account Jisshi. Accedi con la tua password, poi riapri questo link per confermare il collegamento.</div><p><a class="btn primary" href="?page=login">Accedi</a></p>';
        } elseif($existing && (int)($_SESSION['identity_id']??0)!==(int)$existing['id']){
            $body.='<div class="alert error">Sei collegato con un account diverso da quello invitato. Esci e accedi con l’email dell’invito.</div>';
        } else {
            $body.='<form method="post" class="auth-form">'.csrf_field().'<input type="hidden" name="action" value="activate_invite"><input type="hidden" name="token" value="'.h($token).'">';
            if(!$existing)$body.='<label>Nome e cognome<input name="name" required autocomplete="name"></label><label>Password<input name="password" type="password" minlength="12" required autocomplete="new-password"><span class="field-help">Almeno 12 caratteri, con maiuscola, minuscola, numero e simbolo.</span></label><label>Conferma password<input name="password_confirm" type="password" minlength="12" required autocomplete="new-password"></label>';
            else $body.='<p>Confermando, il nuovo ruolo verrà collegato al tuo account esistente.</p>';
            $body.='<button class="btn primary">'.($existing?'Conferma collegamento':'Crea account e attiva').'</button></form>';
        }
    }
    $body.='</div></section></main></div>';
    layout('Attivazione account',$body);
}
function handle_activation(PDO $pdo,array $config): void {
    require_csrf();
    $token=(string)($_POST['token']??'');
    $invite=fetch_one($pdo,'SELECT * FROM '.table($config,'invitations').' WHERE token_hash=?',[hash('sha256',$token)]);
    if(!$invite||$invite['status']!=='pending'||strtotime($invite['expires_at'])<time()){activation_page($pdo,$config,'Link non valido, scaduto o già utilizzato.');exit;}
    try{
        $existing=fetch_one($pdo,'SELECT * FROM '.table($config,'identities').' WHERE email=?',[$invite['email']]);
        if($existing){
            if((int)($_SESSION['identity_id']??0)!==(int)$existing['id'])throw new ValidationException('Accedi con l’account invitato prima di confermare.');
            $identityId=(int)$existing['id'];
        } else {
            $name=clean_text($_POST['name']??'',190,'Nome e cognome');
            $password=(string)($_POST['password']??'');
            if(!hash_equals($password,(string)($_POST['password_confirm']??'')))throw new ValidationException('Le password non coincidono.');
            validate_password($password);
            $identityId=create_identity($pdo,$config,$invite['email'],$password,$name);
        }
        $tenantId=(int)$invite['tenant_id'];
        $pdo->beginTransaction();
        execute_sql($pdo,'INSERT INTO '.table($config,'memberships').' (identity_id,tenant_id,campus_id,role,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=\'active\',updated_at=VALUES(updated_at)',
            [$identityId,$tenantId,(int)$invite['campus_id'],$invite['role'],'active',now(),now()]);
        if(!empty($invite['person_id']))execute_sql($pdo,'UPDATE '.table($config,'people').' SET identity_id=?,status=\'active\',updated_at=? WHERE id=? AND tenant_id=?',[$identityId,now(),(int)$invite['person_id'],$tenantId]);
        if($invite['role']==='student' && !empty($invite['student_id']))execute_sql($pdo,'UPDATE '.table($config,'students').' SET identity_id=?,updated_at=? WHERE id=? AND tenant_id=?',[$identityId,now(),(int)$invite['student_id'],$tenantId]);
        if($invite['role']==='parent' && !empty($invite['student_id']))execute_sql($pdo,'UPDATE '.table($config,'guardians').' SET identity_id=?,status=\'active\',updated_at=? WHERE tenant_id=? AND student_id=? AND person_id=?',[$identityId,now(),$tenantId,(int)$invite['student_id'],(int)$invite['person_id']]);
        execute_sql($pdo,'UPDATE '.table($config,'invitations').' SET identity_id=?,status=\'accepted\',accepted_at=?,updated_at=? WHERE id=?',[$identityId,now(),now(),(int)$invite['id']]);
        audit($pdo,$config,$tenantId,$identityId,'invitation_accepted',$invite['role']);
        $pdo->commit();
        session_regenerate_id(true);rotate_csrf();
        $_SESSION['identity_id']=$identityId;$_SESSION['authenticated_at']=time();$_SESSION['last_activity']=time();$_SESSION['context_mode']='tenant';unset($_SESSION['membership_id']);
        flash('Account attivato. Benvenuto in Jisshi.');
        redirect('?page=dashboard');
    }catch(ValidationException $e){
        if($pdo->inTransaction())$pdo->rollBack();
        activation_page($pdo,$config,$e->getMessage());exit;
    }
}

function reference_catalog_definitions(): array {
    return [
        'SCUANAGRAFESTAT'=>['code'=>'SCUANAGRAFESTAT','name'=>'Informazioni anagrafiche scuole statali','purpose'=>'Codici meccanografici, istituti, plessi, percorsi, indirizzi e comuni per precompilazione e configurazione guidata','entry_type'=>'school','school_type'=>'statale','catalog_url'=>'https://dati.istruzione.it/opendata/opendata/catalog/SCUANAGRAFESTAT','license'=>'IODL 2.0','format'=>'JSON','fallback_formats'=>['CSV','XML']],
        'SCUANAGRAFEPAR'=>['code'=>'SCUANAGRAFEPAR','name'=>'Informazioni anagrafiche scuole paritarie','purpose'=>'Codici meccanografici, plessi, percorsi, indirizzi e comuni delle scuole paritarie','entry_type'=>'school','school_type'=>'paritaria','catalog_url'=>'https://dati.istruzione.it/opendata/opendata/catalog/SCUANAGRAFEPAR','license'=>'IODL 2.0','format'=>'JSON','fallback_formats'=>['CSV','XML']],
        'SCUANAAUTSTAT'=>['code'=>'SCUANAAUTSTAT','name'=>'Anagrafica scuole province autonome equiparate a statali','purpose'=>'Istituzioni e plessi di Aosta, Trento e Bolzano equiparati a scuole statali','entry_type'=>'school','school_type'=>'statale','catalog_url'=>'https://dati.istruzione.it/opendata/opendata/catalog/SCUANAAUTSTAT','license'=>'IODL 2.0','format'=>'JSON','fallback_formats'=>['CSV','XML']],
        'SCUANAAUTPAR'=>['code'=>'SCUANAAUTPAR','name'=>'Anagrafica scuole paritarie province autonome','purpose'=>'Scuole paritarie di Aosta, Trento e Bolzano','entry_type'=>'school','school_type'=>'paritaria','catalog_url'=>'https://dati.istruzione.it/opendata/opendata/catalog/SCUANAAUTPAR','license'=>'IODL 2.0','format'=>'JSON','fallback_formats'=>['CSV','XML']],
    ];
}
function reference_update_mode(PDO $pdo,array $config): string {
    $mode=(string)(setting($pdo,$config,'reference_update_mode')??'notify');
    return in_array($mode,['off','notify','auto'],true)?$mode:'notify';
}
function reference_update_status(PDO $pdo,array $config): array {
    $decoded=json_decode((string)(setting($pdo,$config,'reference_update_status')??'{}'),true);
    return is_array($decoded)?$decoded:[];
}
function save_reference_update_status(PDO $pdo,array $config,array $status): void {
    setting($pdo,$config,'reference_update_status',json_encode($status,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}
function reference_installed_source(PDO $pdo,array $config,string $code): ?array {
    return fetch_one($pdo,'SELECT s.*,COUNT(e.id) entries FROM '.table($config,'reference_sources').' s LEFT JOIN '.table($config,'reference_entries').' e ON e.source_id=s.id WHERE s.code=? AND s.status=\'active\' GROUP BY s.id ORDER BY s.created_at DESC LIMIT 1',[$code]);
}
function reference_http_get(string $url,int $maxBytes,int $timeoutSeconds,array $allowedHosts=['dati.istruzione.it']): string {
    for($redirect=0;$redirect<=3;$redirect++){
        $parts=parse_url($url);
        if(($parts['scheme']??'')!=='https' || !in_array(strtolower((string)($parts['host']??'')),$allowedHosts,true))throw new ValidationException('Origine di riferimento non consentita: è ammesso solo il catalogo ufficiale HTTPS.');
        $context=stream_context_create(['http'=>['method'=>'GET','timeout'=>$timeoutSeconds,'follow_location'=>0,'ignore_errors'=>true,'header'=>"Accept: application/json, text/csv, application/xml, text/html;q=0.5\r\nUser-Agent: Jisshi/".JISSHI_VERSION." reference updater\r\n"],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $stream=@fopen($url,'rb',false,$context);
        if(!$stream)throw new ValidationException('Download riferimento non riuscito: origine ufficiale non raggiungibile. Riprova più tardi o usa l’importazione manuale di eccezione.');
        $meta=stream_get_meta_data($stream);$headers=$meta['wrapper_data']??[];$status=0;$location=null;$contentLength=null;
        foreach((array)$headers as $header){
            if(preg_match('#^HTTP/\S+\s+(\d+)#',(string)$header,$m))$status=(int)$m[1];
            if(stripos((string)$header,'Location:')===0)$location=trim(substr((string)$header,9));
            if(stripos((string)$header,'Content-Length:')===0)$contentLength=(int)trim(substr((string)$header,15));
        }
        if($status>=300 && $status<400 && $location){fclose($stream);$url=str_starts_with($location,'https://')?$location:'https://'.($parts['host']??'dati.istruzione.it').'/'.ltrim($location,'/');continue;}
        if($status!==200){fclose($stream);throw new ValidationException('Download riferimento non riuscito (HTTP '.$status.'). '.($status===403?'L’origine ufficiale ha rifiutato la richiesta automatica; riprova più tardi o usa l’importazione manuale.':'Riprova più tardi.'));}
        if($contentLength!==null && $contentLength>$maxBytes){fclose($stream);throw new ValidationException('File di riferimento troppo grande: massimo '.round($maxBytes/1048576).' MB per questo formato.');}
        $data='';while(!feof($stream)){$chunk=fread($stream,65536);if($chunk===false)break;$data.=$chunk;if(strlen($data)>$maxBytes){fclose($stream);throw new ValidationException('File di riferimento troppo grande: massimo '.round($maxBytes/1048576).' MB per questo formato.');}}
        fclose($stream);return $data;
    }
    throw new ValidationException('Troppi reindirizzamenti dal catalogo ufficiale.');
}
function reference_discover_candidates(array $definition): array {
    $html=reference_http_get($definition['catalog_url'],2*1024*1024,15);
    if(!preg_match('/IODL\s*2\.0/i',$html))throw new ValidationException('Licenza IODL 2.0 non verificata nel catalogo ufficiale.');
    if(!preg_match_all('/href=["\']([^"\']*'.preg_quote($definition['code'],'/').'(\d{6})(\d{8})\.(json|csv|xml))["\']/i',$html,$matches,PREG_SET_ORDER))throw new ValidationException('Distribuzioni JSON/CSV/XML non trovate nel catalogo ufficiale.');
    $byFormat=[];
    foreach($matches as $match){
        $format=strtoupper($match[4]);$key=$match[2].$match[3];
        if(!isset($byFormat[$format])||strcmp($key,$byFormat[$format]['key'])>0)$byFormat[$format]=['key'=>$key,'school_year'=>$match[2],'date'=>$match[3],'filename'=>basename(html_entity_decode($match[1],ENT_QUOTES,'UTF-8'))];
    }
    $candidates=[];
    foreach(['JSON','CSV','XML'] as $format){
        if(!isset($byFormat[$format]))continue;
        $item=$byFormat[$format];$schoolYear=$item['school_year'];
        $candidates[]=['version'=>substr($schoolYear,0,4).'/'.substr($schoolYear,4,2),'data_date'=>substr($item['date'],0,4).'-'.substr($item['date'],4,2).'-'.substr($item['date'],6,2),'download_url'=>'https://dati.istruzione.it/opendata/opendata/catalogo/elements1/'.$item['filename'],'format'=>$format,'license'=>'IODL 2.0'];
    }
    if(!$candidates)throw new ValidationException('Nessuna distribuzione utilizzabile nel catalogo ufficiale.');
    return $candidates;
}
function reference_discover_latest(array $definition): array {
    $candidates=reference_discover_candidates($definition);
    $latest=$candidates[0];
    $latest['preferred_format']='JSON';
    $latest['fallback_reason']=$latest['format']==='JSON'?'JSON ufficiale disponibile e preferito.':'JSON ufficiale non disponibile: fallback '.$latest['format'].'.';
    return $latest;
}
function reference_normalize_encoding(string $raw): string {
    if(str_starts_with($raw,"\xFF\xFE"))$raw=mb_convert_encoding(substr($raw,2),'UTF-8','UTF-16LE');
    elseif(str_starts_with($raw,"\xFE\xFF"))$raw=mb_convert_encoding(substr($raw,2),'UTF-8','UTF-16BE');
    if(str_starts_with($raw,"\xEF\xBB\xBF"))$raw=substr($raw,3);
    if(!mb_check_encoding($raw,'UTF-8'))$raw=mb_convert_encoding($raw,'UTF-8','Windows-1252');
    return $raw;
}
function reference_key(string $key): string {
    $key=strtolower(trim($key));
    if(str_contains($key,':'))$key=substr($key,strrpos($key,':')+1);
    if(str_contains($key,'#'))$key=substr($key,strrpos($key,'#')+1);
    return preg_replace('/[^a-z0-9]/','',$key)??$key;
}
function reference_flatten_row(array $row): array {
    $flat=[];
    foreach($row as $key=>$value){
        if(is_array($value)){
            if(array_is_list($value)&&$value&&is_scalar($value[0]))$flat[reference_key((string)$key)]=trim((string)$value[0]);
            else foreach(reference_flatten_row($value) as $childKey=>$childValue)if(!isset($flat[$childKey]))$flat[$childKey]=$childValue;
        }elseif(is_scalar($value)||$value===null)$flat[reference_key((string)$key)]=trim((string)$value);
    }
    return $flat;
}
function reference_row_is_entry(array $row): bool {
    $flat=reference_flatten_row($row);
    return (($flat['codicescuola']??$flat['codice']??$flat['code']??'')!=='')&&(($flat['denominazionescuola']??$flat['denominazione']??$flat['name']??'')!=='');
}
function reference_find_json_rows(mixed $node,array &$rows,int $depth=0): void {
    if($depth>12||count($rows)>100000)return;
    if(is_array($node)){
        if(!array_is_list($node)&&reference_row_is_entry($node)){$rows[]=$node;return;}
        foreach($node as $child)reference_find_json_rows($child,$rows,$depth+1);
    }
}
function reference_parse_json_rows(string $raw): array {
    $rows=[];
    $graphPos=strpos($raw,'"@graph"');
    if($graphPos!==false){
        $pos=strpos($raw,'[',$graphPos);
        if($pos!==false){
            $length=strlen($raw);$i=$pos+1;
            while($i<$length&&count($rows)<=100000){
                while($i<$length&&str_contains(" \t\r\n,",$raw[$i]))$i++;
                if($i>=$length||$raw[$i]===']')break;
                if($raw[$i]!=='{')break;
                $start=$i;$depth=0;$inString=false;$escaped=false;
                for(;$i<$length;$i++){
                    $char=$raw[$i];
                    if($inString){if($escaped)$escaped=false;elseif($char==='\\')$escaped=true;elseif($char==='"')$inString=false;continue;}
                    if($char==='"')$inString=true;
                    elseif($char==='{')$depth++;
                    elseif($char==='}'){ $depth--;if($depth===0){$i++;break;} }
                }
                $decoded=json_decode(substr($raw,$start,$i-$start),true);
                if(is_array($decoded)&&reference_row_is_entry($decoded))$rows[]=$decoded;
            }
            if($rows)return $rows;
        }
    }
    $decoded=json_decode($raw,true);
    if(!is_array($decoded))throw new ValidationException('JSON di riferimento non valido: '.json_last_error_msg().'. Verifica che il file sia la distribuzione JSON ufficiale completa.');
    reference_find_json_rows($decoded,$rows);
    if(!$rows)throw new ValidationException('Schema JSON non valido: nessuna voce con codice e denominazione riconosciuta.');
    return $rows;
}
function reference_parse_xml_rows(string $raw): array {
    if(preg_match('/<!DOCTYPE[^>]*<!ENTITY/i',$raw))throw new ValidationException('XML di riferimento rifiutato: entità esterne o personalizzate non consentite.');
    $previous=libxml_use_internal_errors(true);libxml_clear_errors();
    $reader=new XMLReader();
    if(!$reader->XML($raw,null,LIBXML_NONET|LIBXML_COMPACT)){$errors=libxml_get_errors();libxml_use_internal_errors($previous);throw new ValidationException('XML di riferimento non valido'.($errors?' alla riga '.$errors[0]->line.': '.trim($errors[0]->message):'').'. Verifica che il file sia la distribuzione XML ufficiale completa.');}
    $rows=[];$stack=[];
    while($reader->read()){
        if($reader->nodeType===XMLReader::ELEMENT){
            $frame=['name'=>reference_key($reader->localName),'children'=>[],'text'=>''];
            if($reader->hasAttributes){while($reader->moveToNextAttribute())$frame['children'][reference_key($reader->localName)]=trim($reader->value);$reader->moveToElement();}
            if($reader->isEmptyElement){
                if($stack)$stack[count($stack)-1]['children'][$frame['name']]='';
            }else $stack[]=$frame;
        }elseif($reader->nodeType===XMLReader::TEXT||$reader->nodeType===XMLReader::CDATA){
            if($stack)$stack[count($stack)-1]['text'].=$reader->value;
        }elseif($reader->nodeType===XMLReader::END_ELEMENT){
            $frame=array_pop($stack);if(!$frame)continue;
            $row=$frame['children'];
            if(reference_row_is_entry($row))$rows[]=$row;
            if(count($rows)>100000){$reader->close();libxml_use_internal_errors($previous);throw new ValidationException('Snapshot troppo grande: massimo 100.000 voci.');}
            if($stack)$stack[count($stack)-1]['children'][$frame['name']]=trim($frame['text']);
        }
    }
    $errors=libxml_get_errors();$reader->close();libxml_use_internal_errors($previous);
    if($errors&&!$rows)throw new ValidationException('XML di riferimento non valido alla riga '.$errors[0]->line.': '.trim($errors[0]->message).'. Verifica che il file sia la distribuzione XML ufficiale completa.');
    if(!$rows)throw new ValidationException('Schema XML non valido: nessuna voce con codice e denominazione riconosciuta. Verifica dataset e formato selezionati.');
    return $rows;
}
function reference_parse_csv_rows(string $raw): array {
    $stream=fopen('php://temp','r+');fwrite($stream,$raw);rewind($stream);
    $firstLine=fgets($stream);if($firstLine===false)throw new ValidationException('CSV di riferimento vuoto.');
    $delimiter=substr_count($firstLine,';')>substr_count($firstLine,',')?';':',';
    rewind($stream);$headers=null;$rows=[];
    while(($cells=fgetcsv($stream,0,$delimiter,'"','\\'))!==false){
        if($cells===[null]||implode('',array_map(fn($v)=>(string)$v,$cells))==='')continue;
        if($headers===null){$headers=array_map(fn($v)=>reference_key((string)$v),$cells);continue;}
        $row=[];foreach($headers as $i=>$header)if($header!=='')$row[$header]=trim((string)($cells[$i]??''));
        if(reference_row_is_entry($row))$rows[]=$row;
        if(count($rows)>100000){fclose($stream);throw new ValidationException('Snapshot troppo grande: massimo 100.000 voci.');}
    }
    fclose($stream);
    foreach(['codicescuola','denominazionescuola'] as $field)if(!in_array($field,$headers??[],true))throw new ValidationException('Schema CSV non valido: campo '.$field.' assente. Verifica dataset e formato selezionati.');
    if(!$rows)throw new ValidationException('Schema CSV non valido: nessuna voce con codice e denominazione riconosciuta.');
    return $rows;
}
function reference_parse_rows(string $raw): array {
    $raw=reference_normalize_encoding($raw);$trimmed=ltrim($raw);
    if($trimmed==='')throw new ValidationException('File di riferimento vuoto: riprova l’aggiornamento o usa l’importazione manuale.');
    if(preg_match('/^(<!DOCTYPE\s+html|<html\b)/i',$trimmed))throw new ValidationException('L’origine ha restituito una pagina HTML invece del dataset atteso. Nessun dato è stato applicato: riprova più tardi o usa l’importazione manuale del file ufficiale.');
    if(str_starts_with($trimmed,'{')||str_starts_with($trimmed,'['))return reference_parse_json_rows($raw);
    if(str_starts_with($trimmed,'<'))return reference_parse_xml_rows($raw);
    return reference_parse_csv_rows($raw);
}
function reference_entries_from_rows(array $rows,array $definition): array {
    $entries=[];$seen=[];
    foreach($rows as $row){
        if(!is_array($row))continue;$n=reference_flatten_row($row);
        $code=strtoupper($n['codicescuola']??$n['codicescuola']??$n['code']??$n['codice']??'');
        $name=$n['denominazionescuola']??$n['denominazione']??$n['name']??'';
        if($code===''||$name===''||isset($seen[$code]))continue;$seen[$code]=true;
        $levelText=normalize_search(($n['descrizionetipologiagradoistruzionescuola']??'').' '.($n['tipologia']??'').' '.$name);
        $level=str_contains($levelText,'infanzia')?'infanzia':(str_contains($levelText,'primaria')?'primaria':(str_contains($levelText,'primo grado')?'secondaria_1':(str_contains($levelText,'secondo grado')||str_contains($levelText,'liceo')||str_contains($levelText,'tecnico')||str_contains($levelText,'professionale')?'secondaria_2':(str_contains($levelText,'cpia')?'cpia':null))));
        $entries[]=['code'=>substr($code,0,80),'name'=>substr($name,0,255),'parent_code'=>strtoupper($n['codiceistitutoriferimento']??$n['codiceistituto']??$n['parentcode']??'')?:null,'level_code'=>$level,'school_type'=>$definition['school_type']??null,'municipality'=>$n['descrizionecomune']??$n['comune']??$n['municipality']??null,'province'=>$n['provincia']??$n['province']??null,'region'=>$n['regione']??$n['region']??null,'address'=>$n['indirizzoscuola']??$n['indirizzo']??null,'postal_code'=>$n['capscuola']??$n['cap']??null,'municipality_code'=>$n['codicecomunescuola']??$n['codicecomune']??null,'study_track'=>$n['descrizionetipologiagradoistruzionescuola']??$n['indirizzoopzione']??null,'is_primary_site'=>in_array(strtoupper((string)($n['indicazionesededirettivo']??'')),['SI','SÌ','1','TRUE'],true)?1:0,'metadata'=>array_intersect_key($n,array_flip(['annoscolastico','areageografica','descrizionecaratteristicascuola','descrizionetipologiagradoistruzionescuola','indicazionesededirettivo','indicazionesedeomnicomprensivo','sedescolastica']))];
    }
    if(count($entries)<1)throw new ValidationException('Nessuna voce valida nello snapshot: verifica dataset, formato e schema.');
    return $entries;
}
function reference_parse_snapshot(string $raw,array $definition): array {
    if(strlen($raw)>90*1024*1024)throw new ValidationException('Snapshot troppo grande: massimo 90 MB. Usa il formato JSON precompilato o l’importazione manuale di un dataset ridotto.');
    return reference_entries_from_rows(reference_parse_rows($raw),$definition);
}
function reference_diff(PDO $pdo,array $config,array $definition,array $entries): array {
    $installed=reference_installed_source($pdo,$config,$definition['code']);
    $current=[];
    if($installed)foreach(fetch_all($pdo,'SELECT code,name,parent_code,level_code,municipality,province,region FROM '.table($config,'reference_entries').' WHERE source_id=?',[(int)$installed['id']]) as $row)$current[$row['code']]=hash('sha256',json_encode($row));
    $new=0;$changed=0;$seen=[];
    foreach($entries as $entry){$seen[$entry['code']]=true;$hash=hash('sha256',json_encode(['code'=>$entry['code'],'name'=>$entry['name'],'parent_code'=>$entry['parent_code'],'level_code'=>$entry['level_code'],'municipality'=>$entry['municipality'],'province'=>$entry['province'],'region'=>$entry['region']]));
        if(!isset($current[$entry['code']]))$new++;elseif($current[$entry['code']]!==$hash)$changed++;}
    $removed=count(array_diff_key($current,$seen));
    return ['installed_version'=>$installed['version']??null,'entries'=>count($entries),'new'=>$new,'changed'=>$changed,'removed'=>$removed];
}
function reference_staging_dir(): string {
    $dir=JISSHI_ROOT.'/jisshi-storage/reference-staging';
    if(!is_dir($dir))mkdir($dir,0770,true);
    if(!is_file($dir.'/.htaccess'))file_put_contents($dir.'/.htaccess',"Require all denied\nDeny from all\n");
    return $dir;
}
function reference_entry_hash(array $entry): string {
    return hash('sha256',json_encode([$entry['code']??'',$entry['name']??'',$entry['parent_code']??null,$entry['level_code']??null,$entry['school_type']??null,$entry['municipality']??null,$entry['municipality_code']??null,$entry['province']??null,$entry['region']??null,$entry['address']??null,$entry['postal_code']??null,$entry['study_track']??null,(int)($entry['is_primary_site']??0)],JSON_UNESCAPED_UNICODE));
}
function reference_download_to_file(string $url,string $path,int $maxBytes,?string $etag=null,?string $lastModified=null): array {
    $part=$path.'.part';$existing=is_file($part)?filesize($part):0;$started=microtime(true);
    for($redirect=0;$redirect<=3;$redirect++){
        $parts=parse_url($url);
        if(($parts['scheme']??'')!=='https'||strtolower((string)($parts['host']??''))!=='dati.istruzione.it')throw new ValidationException('Origine di riferimento non consentita.');
        $headers="Accept: application/json, text/csv, application/xml\r\nAccept-Encoding: gzip\r\nUser-Agent: Jisshi/".JISSHI_VERSION." reference updater\r\n";
        if($etag)$headers.='If-None-Match: '.$etag."\r\n";
        if($lastModified)$headers.='If-Modified-Since: '.$lastModified."\r\n";
        if($existing>0&&!$etag)$headers.='Range: bytes='.$existing."-\r\n";
        $context=stream_context_create(['http'=>['method'=>'GET','timeout'=>60,'follow_location'=>0,'ignore_errors'=>true,'header'=>$headers],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $stream=@fopen($url,'rb',false,$context);
        if(!$stream)throw new ValidationException('Download riferimento non riuscito: origine ufficiale non raggiungibile. La ripresa sarà tentata al prossimo aggiornamento.');
        $meta=stream_get_meta_data($stream);$status=0;$location=null;$responseHeaders=[];
        foreach((array)($meta['wrapper_data']??[]) as $header){
            if(preg_match('#^HTTP/\S+\s+(\d+)#',(string)$header,$m))$status=(int)$m[1];
            elseif(str_contains((string)$header,':')){$pair=explode(':',(string)$header,2);$responseHeaders[strtolower(trim($pair[0]))]=trim($pair[1]);}
        }
        if($status>=300&&$status<400&&!empty($responseHeaders['location'])){fclose($stream);$location=$responseHeaders['location'];$url=str_starts_with($location,'https://')?$location:'https://dati.istruzione.it/'.ltrim($location,'/');continue;}
        if($status===304){fclose($stream);return ['not_modified'=>true,'etag'=>$etag,'last_modified'=>$lastModified,'size'=>0,'transfer_size'=>0,'seconds'=>round(microtime(true)-$started,3)];}
        if($status!==200&&$status!==206){fclose($stream);throw new ValidationException('Download riferimento non riuscito (HTTP '.$status.'). Nessun dato è stato applicato; riprova più tardi.');}
        $append=$status===206&&$existing>0;
        $out=fopen($part,$append?'ab':'wb');$size=$append?$existing:0;$transfer=0;$hash=hash_init('sha256');
        if($append){$old=fopen($part,'rb');while(!feof($old))hash_update($hash,(string)fread($old,65536));fclose($old);}
        $gzip=str_contains(strtolower($responseHeaders['content-encoding']??''),'gzip');
        if($gzip&&function_exists('stream_filter_append'))stream_filter_append($stream,'zlib.inflate',STREAM_FILTER_READ);
        $first=true;
        while(!feof($stream)){
            $chunk=fread($stream,65536);if($chunk===false)break;if($chunk==='')continue;
            if($first&&preg_match('/^(<!DOCTYPE\s+html|<html\b)/i',ltrim($chunk))){fclose($stream);fclose($out);@unlink($part);throw new ValidationException('L’origine ha restituito una pagina HTML invece del dataset atteso. Nessun dato è stato applicato.');}
            $first=false;$transfer+=strlen($chunk);$size+=strlen($chunk);
            if($size>$maxBytes){fclose($stream);fclose($out);@unlink($part);throw new ValidationException('File di riferimento troppo grande: massimo '.round($maxBytes/1048576).' MB per questo formato.');}
            hash_update($hash,$chunk);fwrite($out,$chunk);
        }
        fclose($stream);fclose($out);rename($part,$path);
        return ['not_modified'=>false,'etag'=>$responseHeaders['etag']??null,'last_modified'=>$responseHeaders['last-modified']??null,'size'=>$size,'transfer_size'=>$transfer,'compressed'=>$gzip,'resumed'=>$append,'checksum'=>hash_final($hash),'seconds'=>round(microtime(true)-$started,3)];
    }
    throw new ValidationException('Troppi reindirizzamenti dal catalogo ufficiale.');
}
function reference_iterate_file(string $path,string $format,array $definition,int $offset=0): Generator {
    if($format==='JSON'){
        $handle=fopen($path,'rb');$buffer='';$pos=$offset;
        if($offset===0){
            $head=(string)fread($handle,1048576);$graph=strpos($head,'"@graph"');$bracket=$graph===false?strpos($head,'['):strpos($head,'[',$graph);
            if($bracket===false){fclose($handle);foreach(reference_parse_json_rows((string)file_get_contents($path)) as $row){$entries=reference_entries_from_rows([$row],$definition);if($entries)yield [$entries[0],0];}return;}
            $pos=$bracket+1;
        }
        fseek($handle,$pos);$buffer=(string)fread($handle,262144);$bufferStart=$pos;$eof=feof($handle);
        while(true){
            $i=0;$length=strlen($buffer);
            while($i<$length&&str_contains(" \t\r\n,",$buffer[$i]))$i++;
            if($i>=$length){if($eof)break;$buffer='';$bufferStart=ftell($handle);$buffer=(string)fread($handle,262144);$eof=feof($handle);continue;}
            if($buffer[$i]===']')break;
            if($buffer[$i]!=='{')throw new ValidationException('Schema JSON non valido: atteso elenco di voci ufficiali.');
            $depth=0;$inString=false;$escaped=false;$end=null;
            for($j=$i;$j<$length;$j++){$char=$buffer[$j];if($inString){if($escaped)$escaped=false;elseif($char==='\\')$escaped=true;elseif($char==='"')$inString=false;continue;}if($char==='"')$inString=true;elseif($char==='{')$depth++;elseif($char==='}'){ $depth--;if($depth===0){$end=$j;break;} }}
            if($end===null){
                if($eof)throw new ValidationException('JSON di riferimento troncato o non valido.');
                $buffer=substr($buffer,$i);$bufferStart+=$i;$more=(string)fread($handle,262144);$eof=feof($handle);$buffer.=$more;continue;
            }
            $decoded=json_decode(substr($buffer,$i,$end-$i+1),true);
            $nextOffset=$bufferStart+$end+1;$buffer=substr($buffer,$end+1);$bufferStart=$nextOffset;
            if(is_array($decoded)&&reference_row_is_entry($decoded)){$entries=reference_entries_from_rows([$decoded],$definition);if($entries)yield [$entries[0],$nextOffset];}
            if(strlen($buffer)<65536&&!$eof){$more=(string)fread($handle,262144);$eof=feof($handle);$buffer.=$more;}
        }
        fclose($handle);return;
    }
    if($format==='CSV'){
        $handle=fopen($path,'rb');$first=(string)fgets($handle);$delimiter=substr_count($first,';')>substr_count($first,',')?';':',';
        rewind($handle);$headers=array_map(fn($v)=>reference_key((string)$v),fgetcsv($handle,0,$delimiter,'"','\\')?:[]);
        foreach(['codicescuola','denominazionescuola'] as $field)if(!in_array($field,$headers,true)){fclose($handle);throw new ValidationException('Schema CSV non valido: campo '.$field.' assente.');}
        if($offset>0)fseek($handle,$offset);
        while(($cells=fgetcsv($handle,0,$delimiter,'"','\\'))!==false){
            $nextOffset=ftell($handle);if($cells===[null]||implode('',array_map(fn($v)=>(string)$v,$cells))==='')continue;
            $row=[];foreach($headers as $i=>$header)if($header!=='')$row[$header]=trim((string)($cells[$i]??''));
            if(reference_row_is_entry($row)){$entries=reference_entries_from_rows([$row],$definition);if($entries)yield [$entries[0],$nextOffset];}
        }
        fclose($handle);return;
    }
    $raw=(string)file_get_contents($path);
    foreach(reference_parse_xml_rows($raw) as $row){$entries=reference_entries_from_rows([$row],$definition);if($entries)yield [$entries[0],0];}
}
function reference_cleanup_staging(): void {
    $dir=reference_staging_dir();
    foreach(glob($dir.'/*')?:[] as $file)if(is_file($file)&&filemtime($file)<time()-7*86400)@unlink($file);
}
function reference_meta(string $code): ?array {
    $metaFile=reference_staging_dir().'/'.$code.'.meta.json';
    if(!is_file($metaFile))return null;
    $meta=json_decode((string)file_get_contents($metaFile),true);
    return is_array($meta)?$meta:null;
}
function reference_save_meta(PDO $pdo,array $config,array $meta,string $state): void {
    $meta['updated_at']=now();
    file_put_contents(reference_staging_dir().'/'.$meta['code'].'.meta.json',json_encode($meta,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX);
    $status=reference_update_status($pdo,$config);
    $status[$meta['code']]=array_merge($status[$meta['code']]??[],$meta,['state'=>$state,'last_checked_at'=>now()]);
    save_reference_update_status($pdo,$config,$status);
}
function reference_enqueue_process(PDO $pdo,array $config,string $code): void {
    $payload=json_encode(['code'=>$code]);
    $existing=fetch_one($pdo,'SELECT id FROM '.table($config,'jobs').' WHERE type=\'reference_process\' AND payload=? AND status IN (\'pending\',\'failed\') LIMIT 1',[$payload]);
    if(!$existing)execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',['reference_process',$payload,now(),'pending',now()]);
}
function reference_progress_payload(array $meta): array {
    $phase=(string)($meta['phase']??'');
    $percent=$meta['progress_percent']??null;
    return ['ok'=>true,'code'=>$meta['code']??null,'state'=>$phase==='ready'?'staged':$phase,'phase'=>$phase,
        'processed_records'=>(int)($meta['processed_records']??0),'progress_percent'=>$percent===null?null:(float)$percent,
        'elapsed_seconds'=>round((float)($meta['parse_seconds']??0),1),'updated_at'=>$meta['updated_at']??null,
        'error'=>$meta['error']??null,'locked'=>!empty($meta['locked']),
        'message'=>match($phase){'processing'=>'Elaborazione automatica in corso: nessun ulteriore click necessario.','paused'=>'Elaborazione in pausa.','error'=>'Elaborazione interrotta da un errore: è possibile riprovare.','ready'=>'Anteprima pronta.','cancelled'=>'Elaborazione annullata.',default=>'Stato aggiornamento disponibile.'}];
}
function reference_process_staging_chunk(PDO $pdo,array $config,string $code,?int $actorId=null,int $maxRecords=10000,float $budgetSeconds=8): array {
    $meta=reference_meta($code);
    if($meta&&in_array($meta['phase']??'',['ready','paused','error','cancelled'],true))return $meta;
    $lockHandle=fopen(reference_staging_dir().'/'.$code.'.lock','c');
    if($lockHandle===false||!flock($lockHandle,LOCK_EX|LOCK_NB)){
        if($lockHandle!==false)fclose($lockHandle);
        if($meta){$meta['locked']=true;return $meta;}
        throw new ValidationException('Elaborazione già in corso in un altro processo.');
    }
    try{return reference_process_staging_chunk_locked($pdo,$config,$code,$actorId,$maxRecords,$budgetSeconds);}
    finally{flock($lockHandle,LOCK_UN);fclose($lockHandle);}
}
function reference_process_loop(PDO $pdo,array $config,string $code,?int $actorId=null,float $budgetSeconds=18): array {
    $budgetSeconds=max(1.0,min(25.0,$budgetSeconds));$deadline=microtime(true)+$budgetSeconds;$meta=reference_meta($code);
    if(!$meta)throw new ValidationException('Nessun aggiornamento in elaborazione. Seleziona Aggiorna.');
    while(($meta['phase']??'')==='processing'){
        $remaining=$deadline-microtime(true);
        if($remaining<=0.5)break;
        $before=(int)($meta['processed_records']??0);
        try{$meta=reference_process_staging_chunk($pdo,$config,$code,$actorId,10000,min(6.0,$remaining));}
        catch(Throwable $e){
            $meta=reference_meta($code)??$meta;$meta['phase']='error';$meta['error']=$e->getMessage();
            reference_save_meta($pdo,$config,$meta,'error');
            audit($pdo,$config,null,$actorId,'reference_update_error',$code);
            return $meta;
        }
        if(!empty($meta['locked']))break;
        if(($meta['phase']??'')==='processing'&&(int)($meta['processed_records']??0)<=$before&&(float)($meta['progress_percent']??0)<=0)break;
    }
    if(($meta['phase']??'')==='processing')reference_enqueue_process($pdo,$config,$code);
    return $meta;
}
function reference_pause(PDO $pdo,array $config,string $code,?int $actorId=null): array {
    $meta=reference_meta($code);if(!$meta)throw new ValidationException('Nessun aggiornamento in elaborazione.');
    if(($meta['phase']??'')==='processing'){$meta['phase']='paused';reference_save_meta($pdo,$config,$meta,'paused');audit($pdo,$config,null,$actorId,'reference_update_paused',$code);}
    return $meta;
}
function reference_cancel(PDO $pdo,array $config,string $code,?int $actorId=null): array {
    $meta=reference_meta($code);if(!$meta)throw new ValidationException('Nessun aggiornamento da annullare.');
    $dir=reference_staging_dir();$lockHandle=fopen($dir.'/'.$code.'.lock','c');
    if($lockHandle!==false&&flock($lockHandle,LOCK_EX|LOCK_NB)){
        foreach(['.source','.source.part','.entries.ndjson','.meta.json'] as $suffix)@unlink($dir.'/'.$code.$suffix);
        flock($lockHandle,LOCK_UN);fclose($lockHandle);
    }else{
        if($lockHandle!==false)fclose($lockHandle);
        $meta['cancel_requested']=true;reference_save_meta($pdo,$config,$meta,'processing');
        return $meta+['cancel_pending'=>true];
    }
    $status=reference_update_status($pdo,$config);
    $status[$code]=array_merge($status[$code]??[],['state'=>'cancelled','phase'=>'cancelled','error'=>null,'last_checked_at'=>now()]);
    save_reference_update_status($pdo,$config,$status);
    audit($pdo,$config,null,$actorId,'reference_update_cancelled',$code);
    return ['code'=>$code,'phase'=>'cancelled'];
}
function reference_retry(PDO $pdo,array $config,string $code,?int $actorId=null): array {
    $meta=reference_meta($code);
    if(!$meta||!is_file(reference_staging_dir().'/'.$code.'.source'))return reference_stage_update($pdo,$config,$code,$actorId);
    if(in_array($meta['phase']??'',['error','paused'],true)){$meta['phase']='processing';unset($meta['error'],$meta['cancel_requested']);reference_save_meta($pdo,$config,$meta,'processing');}
    return reference_process_loop($pdo,$config,$code,$actorId,18);
}

function reference_update_all_state(PDO $pdo,array $config): array {
    $d=json_decode((string)(setting($pdo,$config,'reference_update_all')??''),true);
    return is_array($d)?$d:[];
}
function reference_update_all_save(PDO $pdo,array $config,array $state): array {
    $state['updated_at']=now();
    setting($pdo,$config,'reference_update_all',json_encode($state,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    return $state;
}
function reference_update_all_enqueue(PDO $pdo,array $config): void {
    $existing=fetch_one($pdo,'SELECT id FROM '.table($config,'jobs').' WHERE type=\'reference_update_all\' AND status IN (\'pending\',\'failed\') LIMIT 1');
    if(!$existing)execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',['reference_update_all',null,now(),'pending',now()]);
}
function reference_update_all_start(PDO $pdo,array $config,?int $actorId=null,string $source='manual'): array {
    $state=reference_update_all_state($pdo,$config);
    if(($state['status']??'')==='running')return $state;
    if(($state['status']??'')==='paused'&&!empty($state['queue'])){
        $state['status']='running';$state=reference_update_all_save($pdo,$config,$state);
        if(!empty($state['current'])){ $meta=reference_meta((string)$state['current']); if($meta&&in_array($meta['phase']??'',['paused','error'],true))reference_retry($pdo,$config,(string)$state['current'],$actorId); }
        reference_update_all_enqueue($pdo,$config);
        return reference_update_all_loop($pdo,$config,$actorId,18);
    }
    $state=['status'=>'running','source'=>$source,'queue'=>array_keys(reference_catalog_definitions()),'current'=>null,'results'=>[],'started_at'=>now(),'finished_at'=>null];
    $state=reference_update_all_save($pdo,$config,$state);
    audit($pdo,$config,null,$actorId,'reference_update_all_started',$source);
    reference_update_all_enqueue($pdo,$config);
    return reference_update_all_loop($pdo,$config,$actorId,18);
}
function reference_update_all_loop(PDO $pdo,array $config,?int $actorId=null,float $budgetSeconds=18): array {
    $state=reference_update_all_state($pdo,$config);
    if(($state['status']??'')!=='running')return $state;
    $deadline=microtime(true)+max(1.0,min(25.0,$budgetSeconds));
    while(($state['status']??'')==='running'){
        if(empty($state['current'])){
            $next=null;
            foreach((array)($state['queue']??[]) as $code)if(!isset($state['results'][$code])){$next=$code;break;}
            if($next===null){
                $state['status']='done';$state['finished_at']=now();
                $state=reference_update_all_save($pdo,$config,$state);
                audit($pdo,$config,null,$actorId,'reference_update_all_done',json_encode(array_count_values(array_column((array)$state['results'],'status'))));
                return $state;
            }
            $state['current']=$next;$state=reference_update_all_save($pdo,$config,$state);
        }
        $code=(string)$state['current'];$remaining=$deadline-microtime(true);
        if($remaining<=0.5)break;
        try{
            $meta=reference_meta($code);
            if($meta&&in_array($meta['phase']??'',['paused','error'],true))$meta=reference_retry($pdo,$config,$code,$actorId);
            elseif($meta&&($meta['phase']??'')==='processing')$meta=reference_process_loop($pdo,$config,$code,$actorId,$remaining);
            elseif($meta&&($meta['phase']??'')==='ready')$meta=$meta;
            else $meta=reference_stage_update($pdo,$config,$code,$actorId);
            if(($meta['phase']??'')==='processing'){ if(microtime(true)>=$deadline-0.5)break; else continue; }
            if(($meta['phase']??'')==='paused'){$state['status']='paused';$state=reference_update_all_save($pdo,$config,$state);return $state;}
            if(($meta['phase']??'')==='error')throw new ValidationException((string)($meta['error']??'Errore elaborazione.'));
            if(($meta['phase']??'')==='ready'){
                $diff=$meta['diff']??[];
                $applied=reference_apply_staged($pdo,$config,$code,$actorId);
                $state['results'][$code]=['status'=>'applied','version'=>$applied['version']??($meta['version']??null),'entries'=>(int)($diff['entries']??$applied['entries']??0),'new'=>(int)($diff['new']??0),'changed'=>(int)($diff['changed']??0),'removed'=>(int)($diff['removed']??0),'at'=>now()];
            }else{
                $state['results'][$code]=['status'=>'error','error'=>'Stato non atteso: '.($meta['phase']??''),'at'=>now()];
            }
        }catch(Throwable $e){
            $msg=$e->getMessage();
            $state['results'][$code]=str_contains($msg,'già aggiornato')
                ?['status'=>'skipped','error'=>null,'note'=>'Invariato secondo metadati/ETag ufficiali','at'=>now()]
                :['status'=>'error','error'=>$msg,'at'=>now()];
        }
        $state['current']=null;$state=reference_update_all_save($pdo,$config,$state);
        if(microtime(true)>=$deadline-0.5)break;
    }
    if(($state['status']??'')==='running')reference_update_all_enqueue($pdo,$config);
    return $state;
}
function reference_update_all_pause(PDO $pdo,array $config,?int $actorId=null): array {
    $state=reference_update_all_state($pdo,$config);
    if(($state['status']??'')==='running'){
        if(!empty($state['current']))try{reference_pause($pdo,$config,(string)$state['current'],$actorId);}catch(Throwable){}
        $state['status']='paused';$state=reference_update_all_save($pdo,$config,$state);
        audit($pdo,$config,null,$actorId,'reference_update_all_paused','');
    }
    return $state;
}
function reference_update_all_cancel(PDO $pdo,array $config,?int $actorId=null): array {
    $state=reference_update_all_state($pdo,$config);
    if(in_array($state['status']??'',['running','paused'],true)){
        if(!empty($state['current']))try{reference_cancel($pdo,$config,(string)$state['current'],$actorId);}catch(Throwable){}
        $state['status']='cancelled';$state['current']=null;$state['finished_at']=now();
        $state=reference_update_all_save($pdo,$config,$state);
        audit($pdo,$config,null,$actorId,'reference_update_all_cancelled','');
    }
    return $state;
}
function reference_update_all_payload(array $state): array {
    $total=max(1,count((array)($state['queue']??[])));$done=count((array)($state['results']??[]));
    $current=null;$currentFraction=0.0;
    if(!empty($state['current'])){
        $current=(string)$state['current'];
        $meta=reference_meta($current);
        if($meta&&isset($meta['progress_percent'])&&$meta['progress_percent']!==null)$currentFraction=max(0.0,min(1.0,(float)$meta['progress_percent']/100));
    }
    $percent=round(min(100,(($done+$currentFraction)/$total)*100),1);
    if(($state['status']??'')==='done')$percent=100.0;
    return ['status'=>$state['status']??'idle','source'=>$state['source']??null,'current'=>$current,'done'=>$done,'total'=>$total,
        'progress_percent'=>$percent,'results'=>$state['results']??[],'started_at'=>$state['started_at']??null,'finished_at'=>$state['finished_at']??null,'updated_at'=>$state['updated_at']??null];
}
function automation_settings(PDO $pdo,array $config): array {
    return [
        'nightly_enabled'=>setting($pdo,$config,'nightly_enabled')!=='0',
        'nightly_start'=>preg_match('/^\d{2}:\d{2}$/',(string)setting($pdo,$config,'nightly_start'))?setting($pdo,$config,'nightly_start'):'02:00',
        'nightly_end'=>preg_match('/^\d{2}:\d{2}$/',(string)setting($pdo,$config,'nightly_end'))?setting($pdo,$config,'nightly_end'):'05:00',
        'app_update_policy'=>in_array(setting($pdo,$config,'app_update_policy'),['notify','auto','off'],true)?setting($pdo,$config,'app_update_policy'):'notify',
        'cron_mode'=>setting($pdo,$config,'cron_mode')?:($config['cron_mode']??'none'),
    ];
}
function in_nightly_window(array $auto,?int $ts=null): bool {
    $now=date('H:i',$ts??time());$start=$auto['nightly_start'];$end=$auto['nightly_end'];
    if($start===$end)return true;
    return $start<$end?($now>=$start&&$now<$end):($now>=$start||$now<$end);
}
function nightly_automation(PDO $pdo,array $config,bool $viaCron): void {
    $auto=automation_settings($pdo,$config);
    if(!$viaCron||$auto['cron_mode']==='none'||!in_nightly_window($auto))return;
    $today=date('Y-m-d');
    if($auto['app_update_policy']!=='off'&&setting($pdo,$config,'nightly_app_check_date')!==$today){
        setting($pdo,$config,'nightly_app_check_date',$today);
        $exists=fetch_one($pdo,'SELECT id FROM '.table($config,'jobs').' WHERE type=\'app_update_check\' AND status IN (\'pending\',\'failed\') LIMIT 1');
        if(!$exists)execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',['app_update_check',null,now(),'pending',now()]);
    }
    if($auto['nightly_enabled']&&setting($pdo,$config,'nightly_reference_date')!==$today){
        setting($pdo,$config,'nightly_reference_date',$today);
        reference_update_all_start($pdo,$config,null,'nightly');
    }
}
function reference_process_staging_chunk_locked(PDO $pdo,array $config,string $code,?int $actorId=null,int $maxRecords=10000,float $budgetSeconds=8): array {
    $definitions=reference_catalog_definitions();$definition=$definitions[$code]??null;if(!$definition)throw new ValidationException('Dataset di riferimento non riconosciuto.');
    $dir=reference_staging_dir();$metaFile=$dir.'/'.$code.'.meta.json';
    if(!is_file($metaFile))throw new ValidationException('Nessun aggiornamento in elaborazione. Seleziona Aggiorna.');
    $meta=json_decode((string)file_get_contents($metaFile),true);if(!is_array($meta))throw new ValidationException('Stato aggiornamento non valido. Seleziona Aggiorna per ripartire.');
    if(in_array($meta['phase']??'',['ready','paused','error','cancelled'],true))return $meta;
    $sourceFile=$dir.'/'.$code.'.source';$entriesFile=$dir.'/'.$code.'.entries.ndjson';
    if(!is_file($sourceFile))throw new ValidationException('Archivio temporaneo non disponibile. Seleziona Aggiorna per scaricarlo di nuovo.');
    $started=microtime(true);$count=(int)($meta['processed_records']??0);$offset=(int)($meta['source_offset']??0);$seen=[];
    if(is_file($entriesFile)){$existing=fopen($entriesFile,'rb');while(($line=fgets($existing))!==false){$entry=json_decode($line,true);if(!empty($entry['code']))$seen[$entry['code']]=true;}fclose($existing);}
    $out=fopen($entriesFile,'ab');$processedNow=0;$complete=true;
    foreach(reference_iterate_file($sourceFile,(string)$meta['chosen_format'],$definition,$offset) as [$entry,$nextOffset]){
        $offset=$nextOffset;
        if(!isset($seen[$entry['code']])){$seen[$entry['code']]=true;$entry['entry_hash']=reference_entry_hash($entry);fwrite($out,json_encode($entry,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n");$count++;}
        $processedNow++;
        if($processedNow>=$maxRecords||microtime(true)-$started>$budgetSeconds){$complete=false;break;}
        if($count>100000){fclose($out);throw new ValidationException('Snapshot troppo grande: massimo 100.000 voci.');}
    }
    fclose($out);
    $meta['processed_records']=$count;$meta['source_offset']=$offset;$meta['parse_seconds']=round((float)($meta['parse_seconds']??0)+microtime(true)-$started,3);
    $meta['started_at']=$meta['started_at']??now();$meta['updated_at']=now();
    $meta['progress_percent']=!empty($meta['size'])&&$offset>0?min(99.0,round($offset/(int)$meta['size']*100,1)):null;
    $current=reference_meta($code);
    if(!empty($current['cancel_requested'])){
        foreach(['.source','.source.part','.entries.ndjson','.meta.json'] as $suffix)@unlink($dir.'/'.$code.$suffix);
        $status=reference_update_status($pdo,$config);$status[$code]=array_merge($status[$code]??[],['state'=>'cancelled','phase'=>'cancelled','error'=>null,'last_checked_at'=>now()]);save_reference_update_status($pdo,$config,$status);
        return ['code'=>$code,'phase'=>'cancelled','processed_records'=>$count];
    }
    if(!$complete){
        $meta['phase']=(($current['phase']??'')==='paused')?'paused':'processing';
        reference_save_meta($pdo,$config,$meta,$meta['phase']);
        return $meta;
    }
    $meta['progress_percent']=100.0;
    if($count<1)throw new ValidationException('Nessuna voce valida nello snapshot: verifica dataset, formato e schema.');
    $installed=reference_installed_source($pdo,$config,$code);$current=[];
    if($installed)foreach(fetch_all($pdo,'SELECT code,entry_hash,name,parent_code,level_code,school_type,municipality,municipality_code,province,region,address,postal_code,study_track,is_primary_site FROM '.table($config,'reference_entries').' WHERE source_id=?',[(int)$installed['id']]) as $row)$current[$row['code']]=$row['entry_hash']?:reference_entry_hash($row);
    $new=0;$changed=0;$unchanged=0;$handle=fopen($entriesFile,'rb');
    while(($line=fgets($handle))!==false){$entry=json_decode($line,true);if(!isset($current[$entry['code']]))$new++;elseif($current[$entry['code']]!==$entry['entry_hash'])$changed++;else $unchanged++;}
    fclose($handle);
    $meta['phase']='ready';$meta['diff']=['installed_version'=>$installed['version']??null,'entries'=>$count,'new'=>$new,'changed'=>$changed,'unchanged'=>$unchanged,'removed'=>count(array_diff_key($current,$seen))];
    $meta['compact_size']=filesize($entriesFile);$meta['staged_at']=now();
    $meta['verification']='Formato '.$meta['chosen_format'].' scelto; download streaming'.(!empty($meta['compressed'])?' compresso':'').', origine HTTPS, licenza IODL 2.0, schema e checksum verificati. '.$meta['fallback_reason'];
    reference_save_meta($pdo,$config,$meta,'staged');
    audit($pdo,$config,null,$actorId,'reference_update_staged',$code.':'.$meta['version'].':'.$meta['chosen_format'].':'.$count);
    return $meta;
}
function reference_stage_update(PDO $pdo,array $config,string $code,?int $actorId=null): array {
    $definitions=reference_catalog_definitions();if(!isset($definitions[$code]))throw new ValidationException('Dataset di riferimento non riconosciuto.');
    $definition=$definitions[$code];reference_cleanup_staging();
    $dir=reference_staging_dir();$metaFile=$dir.'/'.$code.'.meta.json';
    if(is_file($metaFile)){
        $existing=json_decode((string)file_get_contents($metaFile),true);
        if(is_array($existing)&&($existing['phase']??'')==='processing')return reference_process_loop($pdo,$config,$code,$actorId,18);
        if(is_array($existing)&&in_array($existing['phase']??'',['ready','paused','error'],true))return $existing;
    }
    $candidates=reference_discover_candidates($definition);$errors=[];$status=reference_update_status($pdo,$config);$previous=$status[$code]??[];
    foreach($candidates as $candidate){
        try{
            $limit=$candidate['format']==='JSON'?90*1024*1024:($candidate['format']==='XML'?130*1024*1024:30*1024*1024);
            $sameVersion=($previous['version']??null)===$candidate['version']&&($previous['chosen_format']??$previous['format']??null)===$candidate['format'];
            $download=reference_download_to_file($candidate['download_url'],$dir.'/'.$code.'.source',$limit,$sameVersion?($previous['etag']??null):null,$sameVersion?($previous['last_modified']??null):null);
            if(!empty($download['not_modified']))throw new ValidationException('Dataset già aggiornato secondo ETag/Last-Modified ufficiali.');
            $fallbackReason=$candidate['format']==='JSON'?'JSON ufficiale disponibile e preferito.':'Fallback '.$candidate['format'].' perché JSON non disponibile o non valido'.($errors?' ('.implode(' ',$errors).')':'.');
            $meta=array_merge($candidate,['code'=>$code,'name'=>$definition['name'],'purpose'=>$definition['purpose'],'catalog_url'=>$definition['catalog_url'],'preferred_format'=>'JSON','chosen_format'=>$candidate['format'],'fallback_reason'=>$fallbackReason,'checksum'=>$download['checksum'],'etag'=>$download['etag'],'last_modified'=>$download['last_modified'],'size'=>$download['size'],'transfer_size'=>$download['transfer_size'],'compressed'=>$download['compressed'],'resumed'=>$download['resumed'],'download_seconds'=>$download['seconds'],'phase'=>'processing','processed_records'=>0,'source_offset'=>0,'parse_seconds'=>0]);
            @unlink($dir.'/'.$code.'.entries.ndjson');
            $meta['started_at']=now();$meta['updated_at']=now();$meta['progress_percent']=0.0;
            file_put_contents($metaFile,json_encode($meta,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX);
            $first=reference_process_staging_chunk($pdo,$config,$code,$actorId);
            return ($first['phase']??'')==='processing'?reference_process_loop($pdo,$config,$code,$actorId,18):$first;
        }catch(Throwable $e){$errors[]=$candidate['format'].': '.$e->getMessage();@unlink($dir.'/'.$code.'.source');@unlink($metaFile);}
    }
    throw new ValidationException('Aggiornamento '.$definition['name'].' non riuscito. '.implode(' ',$errors).' Nessun dato è stato applicato.');
}
function reference_apply_staged(PDO $pdo,array $config,string $code,?int $actorId=null): array {
    $definitions=reference_catalog_definitions();if(!isset($definitions[$code]))throw new ValidationException('Dataset di riferimento non riconosciuto.');
    $definition=$definitions[$code];$dir=reference_staging_dir();$metaFile=$dir.'/'.$code.'.meta.json';$entriesFile=$dir.'/'.$code.'.entries.ndjson';
    if(!is_file($metaFile)||!is_file($entriesFile))throw new ValidationException('Nessun aggiornamento preparato. Seleziona Aggiorna.');
    $meta=json_decode((string)file_get_contents($metaFile),true);
    if(!is_array($meta)||($meta['phase']??'')!=='ready')throw new ValidationException('Elaborazione non completata: attendi il completamento automatico oppure usa Pausa, Annulla o Riprova.');
    $installed=reference_installed_source($pdo,$config,$code);$current=[];
    if($installed)foreach(fetch_all($pdo,'SELECT code,entry_hash FROM '.table($config,'reference_entries').' WHERE source_id=?',[(int)$installed['id']]) as $row)$current[$row['code']]=$row['entry_hash'];
    $pdo->beginTransaction();
    try{
        execute_sql($pdo,'INSERT INTO '.table($config,'reference_sources').' (code,name,source_url,license,version,data_date,checksum,status,format,etag,last_modified,record_count,imported_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),source_url=VALUES(source_url),license=VALUES(license),data_date=VALUES(data_date),checksum=VALUES(checksum),status=\'staging\',format=VALUES(format),etag=VALUES(etag),last_modified=VALUES(last_modified),record_count=VALUES(record_count),imported_by=VALUES(imported_by)',
            [$code,$definition['name'],$meta['download_url'],$meta['license'],$meta['version'],$meta['data_date'],$meta['checksum'],'staging',$meta['chosen_format'],$meta['etag']??null,$meta['last_modified']??null,(int)$meta['diff']['entries'],$actorId,now()]);
        $source=fetch_one($pdo,'SELECT id FROM '.table($config,'reference_sources').' WHERE code=? AND version=?',[$code,$meta['version']]);$sourceId=(int)$source['id'];
        if($installed&&(int)$installed['id']!==$sourceId){
            execute_sql($pdo,'DELETE FROM '.table($config,'reference_entries').' WHERE source_id=?',[$sourceId]);
            execute_sql($pdo,'INSERT INTO '.table($config,'reference_entries').' (source_id,entry_type,code,name,parent_code,level_code,school_type,municipality,municipality_code,province,region,address,postal_code,study_track,is_primary_site,entry_hash,metadata,search_name,status) SELECT ?,entry_type,code,name,parent_code,level_code,school_type,municipality,municipality_code,province,region,address,postal_code,study_track,is_primary_site,entry_hash,metadata,search_name,status FROM '.table($config,'reference_entries').' WHERE source_id=?',[$sourceId,(int)$installed['id']]);
        }
        $stmt=$pdo->prepare('INSERT INTO '.table($config,'reference_entries').' (source_id,entry_type,code,name,parent_code,level_code,school_type,municipality,municipality_code,province,region,address,postal_code,study_track,is_primary_site,entry_hash,metadata,search_name,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),parent_code=VALUES(parent_code),level_code=VALUES(level_code),school_type=VALUES(school_type),municipality=VALUES(municipality),municipality_code=VALUES(municipality_code),province=VALUES(province),region=VALUES(region),address=VALUES(address),postal_code=VALUES(postal_code),study_track=VALUES(study_track),is_primary_site=VALUES(is_primary_site),entry_hash=VALUES(entry_hash),metadata=VALUES(metadata),search_name=VALUES(search_name),status=\'active\'');
        $seen=[];$handle=fopen($entriesFile,'rb');$applied=0;
        while(($line=fgets($handle))!==false){
            $entry=json_decode($line,true);if(!is_array($entry))continue;$seen[$entry['code']]=true;
            if(isset($current[$entry['code']])&&$current[$entry['code']]===$entry['entry_hash']&&$installed&&(int)$installed['id']!==$sourceId)continue;
            $stmt->execute([$sourceId,$definition['entry_type'],$entry['code'],$entry['name'],$entry['parent_code'],$entry['level_code'],$entry['school_type'],$entry['municipality'],$entry['municipality_code']??null,$entry['province'],$entry['region'],$entry['address']??null,$entry['postal_code']??null,$entry['study_track']??null,(int)($entry['is_primary_site']??0),$entry['entry_hash'],json_encode($entry['metadata'],JSON_UNESCAPED_UNICODE),normalize_search($entry['code'].' '.$entry['name'].' '.$entry['municipality'].' '.$entry['province'].' '.$entry['region']),'active']);$applied++;
        }
        fclose($handle);
        $removed=array_diff_key($current,$seen);
        foreach(array_chunk(array_keys($removed),500) as $chunk){$placeholders=implode(',',array_fill(0,count($chunk),'?'));execute_sql($pdo,'DELETE FROM '.table($config,'reference_entries').' WHERE source_id=? AND code IN ('.$placeholders.')',array_merge([$sourceId],$chunk));}
        execute_sql($pdo,'UPDATE '.table($config,'reference_sources').' SET status=\'archived\' WHERE code=? AND status=\'active\' AND id<>?',[$code,$sourceId]);
        execute_sql($pdo,'UPDATE '.table($config,'reference_sources').' SET status=\'active\' WHERE id=?',[$sourceId]);
        audit($pdo,$config,null,$actorId,'reference_update_applied',$code.':'.$meta['version'].':'.$meta['diff']['entries'].':delta'.$applied);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    @unlink($dir.'/'.$code.'.source');@unlink($entriesFile);@unlink($metaFile);
    $status=reference_update_status($pdo,$config);$status[$code]=array_merge($status[$code]??[],$meta,['state'=>'current','installed_version'=>$meta['version'],'installed_at'=>now(),'last_checked_at'=>now()]);save_reference_update_status($pdo,$config,$status);
    return $meta+['entries'=>(int)$meta['diff']['entries']];
}
function reference_rollback(PDO $pdo,array $config,string $code,?int $actorId=null): array {
    $previous=fetch_one($pdo,'SELECT * FROM '.table($config,'reference_sources').' WHERE code=? AND status=\'archived\' ORDER BY created_at DESC,id DESC LIMIT 1',[$code]);
    if(!$previous)throw new ValidationException('Nessuna versione precedente disponibile per il rollback.');
    $pdo->beginTransaction();
    execute_sql($pdo,'UPDATE '.table($config,'reference_sources').' SET status=\'archived\' WHERE code=? AND status=\'active\'',[$code]);
    execute_sql($pdo,'UPDATE '.table($config,'reference_sources').' SET status=\'active\' WHERE id=?',[(int)$previous['id']]);
    audit($pdo,$config,null,$actorId,'reference_update_rollback',$code.':'.$previous['version']);$pdo->commit();
    $status=reference_update_status($pdo,$config);$status[$code]=array_merge($status[$code]??[],['state'=>'rolled_back','installed_version'=>$previous['version'],'installed_at'=>now()]);save_reference_update_status($pdo,$config,$status);
    return $previous;
}
function reference_check_updates(PDO $pdo,array $config,?int $actorId=null,bool $applyAuto=false): array {
    $mode=reference_update_mode($pdo,$config);if($mode==='off')return ['checked'=>0,'available'=>0,'applied'=>0,'errors'=>[]];
    $status=reference_update_status($pdo,$config);$available=0;$applied=0;$errors=[];
    foreach(reference_catalog_definitions() as $code=>$definition){
        try{
            $latest=reference_discover_latest($definition);$installed=reference_installed_source($pdo,$config,$code);
            $isAvailable=!$installed||version_compare((string)$latest['version'],(string)$installed['version'],'>')||($latest['data_date']??'')>($installed['data_date']??'');
            $status[$code]=array_merge($status[$code]??[],$latest,['name'=>$definition['name'],'purpose'=>$definition['purpose'],'catalog_url'=>$definition['catalog_url'],'installed_version'=>$installed['version']??null,'installed_data_date'=>$installed['data_date']??null,'state'=>$isAvailable?'available':'current','last_checked_at'=>now(),'verification'=>'Catalogo ufficiale e licenza IODL 2.0 verificati; JSON preferito, fallback CSV/XML se JSON assente o non valido']);
            if($isAvailable)$available++;
            save_reference_update_status($pdo,$config,$status);
            if($isAvailable && ($mode==='auto'||$applyAuto)){$meta=reference_stage_update($pdo,$config,$code,$actorId);if(($meta['phase']??'')==='ready'){reference_apply_staged($pdo,$config,$code,$actorId);$applied++;}else reference_enqueue_process($pdo,$config,$code);$status=reference_update_status($pdo,$config);}
        }catch(Throwable $e){$errors[$code]=$e->getMessage();$status[$code]=array_merge($status[$code]??[],['state'=>'error','error'=>$e->getMessage(),'last_checked_at'=>now()]);save_reference_update_status($pdo,$config,$status);}
    }
    setting($pdo,$config,'reference_last_check',now());
    audit($pdo,$config,null,$actorId,'reference_updates_checked',$available.'/'.$applied);
    return ['checked'=>count(reference_catalog_definitions()),'available'=>$available,'applied'=>$applied,'errors'=>$errors];
}
function reference_schedule_check(PDO $pdo,array $config): void {
    if(reference_update_mode($pdo,$config)==='off')return;
    $last=setting($pdo,$config,'reference_last_check');
    if($last && strtotime($last)>time()-7*86400)return;
    $existing=fetch_one($pdo,'SELECT id FROM '.table($config,'jobs').' WHERE type=\'reference_check\' AND status IN (\'pending\',\'failed\') AND run_at<=? LIMIT 1',[now()]);
    if(!$existing)execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',['reference_check',json_encode(['source'=>'maintenance']),now(),'pending',now()]);
}

function school_presets(): array {
    return [
        'nido'=>['label'=>'Nido / sezione primavera','years'=>3,'sections'=>['A'],'subjects'=>['Attività educative'],'workflow'=>'early_childhood'],
        'infanzia'=>['label'=>'Scuola dell’infanzia','years'=>3,'sections'=>['A'],'subjects'=>['Campi di esperienza'],'workflow'=>'early_childhood'],
        'primaria'=>['label'=>'Scuola primaria','years'=>5,'sections'=>['A','B'],'subjects'=>['Italiano','Matematica','Inglese','Storia','Geografia','Scienze','Tecnologia','Arte e immagine','Musica','Educazione fisica','Educazione civica'],'workflow'=>'primary'],
        'secondaria_1'=>['label'=>'Secondaria di primo grado','years'=>3,'sections'=>['A','B'],'subjects'=>['Italiano','Matematica','Inglese','Seconda lingua','Storia','Geografia','Scienze','Tecnologia','Arte e immagine','Musica','Educazione fisica','Educazione civica'],'workflow'=>'lower_secondary'],
        'secondaria_2'=>['label'=>'Secondaria di secondo grado','years'=>5,'sections'=>['A','B'],'subjects'=>['Italiano','Matematica','Inglese','Storia','Scienze','Educazione civica'],'workflow'=>'upper_secondary'],
        'cpia'=>['label'=>'CPIA / educazione adulti','years'=>3,'sections'=>['A'],'subjects'=>['Italiano','Matematica','Inglese','Cittadinanza'],'workflow'=>'adult'],
        'iefp'=>['label'=>'IeFP','years'=>4,'sections'=>['A'],'subjects'=>['Italiano','Matematica','Inglese','Competenze professionali'],'workflow'=>'vocational'],
        'afam'=>['label'=>'AFAM','years'=>3,'sections'=>['A'],'subjects'=>['Discipline artistiche'],'workflow'=>'higher'],
        'altro'=>['label'=>'Altro percorso','years'=>5,'sections'=>['A'],'subjects'=>[],'workflow'=>'standard'],
    ];
}
function study_tracks(): array {
    return [
        ['code'=>'LI01','name'=>'Liceo classico','level_code'=>'secondaria_2'],['code'=>'LI02','name'=>'Liceo scientifico','level_code'=>'secondaria_2'],
        ['code'=>'LI03','name'=>'Liceo linguistico','level_code'=>'secondaria_2'],['code'=>'LI04','name'=>'Liceo delle scienze umane','level_code'=>'secondaria_2'],
        ['code'=>'LI05','name'=>'Liceo artistico','level_code'=>'secondaria_2'],['code'=>'LI06','name'=>'Liceo musicale e coreutico','level_code'=>'secondaria_2'],
        ['code'=>'IT01','name'=>'Istituto tecnico economico','level_code'=>'secondaria_2'],['code'=>'IT02','name'=>'Istituto tecnico tecnologico','level_code'=>'secondaria_2'],
        ['code'=>'IP01','name'=>'Istituto professionale','level_code'=>'secondaria_2'],['code'=>'IEFP','name'=>'Istruzione e formazione professionale','level_code'=>'iefp'],
        ['code'=>'CPIA1','name'=>'CPIA primo livello','level_code'=>'cpia'],['code'=>'CPIA2','name'=>'CPIA secondo livello','level_code'=>'cpia'],
    ];
}
function normalize_reference_code(string $code): string { return preg_replace('/[^A-Z0-9]/','',strtoupper(trim($code))); }
function reference_lookup(PDO $pdo,array $config,string $code,string $type='school'): ?array {
    $code=normalize_reference_code($code);if($code==='')return null;
    return fetch_one($pdo,'SELECT e.*,s.name source_name,s.version source_version,s.data_date,s.license,s.checksum FROM '.table($config,'reference_entries').' e JOIN '.table($config,'reference_sources').' s ON s.id=e.source_id WHERE e.entry_type=? AND (e.code=? OR e.parent_code=?) AND e.status=\'active\' AND s.status=\'active\' ORDER BY (e.code=?) DESC,e.is_primary_site DESC,s.created_at DESC LIMIT 1',[$type,$code,$code,$code]);
}
function reference_lookup_message(PDO $pdo,array $config,string $code,?array $lookup): string {
    if($lookup)return '';
    $active=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'reference_entries').' e JOIN '.table($config,'reference_sources').' s ON s.id=e.source_id WHERE e.entry_type=\'school\' AND e.status=\'active\' AND s.status=\'active\'')['c']??0);
    return $active===0?'Riferimenti ministeriali non ancora importati: aggiorna le fonti da Piattaforma → Riferimenti oppure prosegui con inserimento manuale.':'Codice '.normalize_reference_code($code).' non trovato nei riferimenti ministeriali importati: verifica il codice oppure prosegui con inserimento manuale.';
}
function level_from_reference(?array $entry,string $fallback='primaria'): string {
    if(!$entry)return $fallback;
    if(!empty($entry['level_code']) && isset(school_presets()[$entry['level_code']]))return $entry['level_code'];
    $text=normalize_search(($entry['name']??'').' '.($entry['metadata']??''));
    if(str_contains($text,'infanzia'))return 'infanzia';
    if(str_contains($text,'primaria'))return 'primaria';
    if(str_contains($text,'primo grado')||str_contains($text,'media'))return 'secondaria_1';
    if(str_contains($text,'secondo grado')||str_contains($text,'liceo')||str_contains($text,'tecnico')||str_contains($text,'professionale'))return 'secondaria_2';
    if(str_contains($text,'cpia'))return 'cpia';
    return $fallback;
}
function apply_school_preset(PDO $pdo,array $config,int $tenantId,int $campusId,int $yearId,string $levelCode,string $schoolType,array $sections,?string $trackCode,?string $trackName,?int $capacity,bool $generateClasses,bool $generateSubjects,?string $sourceCode=null): array {
    $presets=school_presets();if(!isset($presets[$levelCode]))throw new ValidationException('Ordine di scuola non valido.');
    $preset=$presets[$levelCode];
    $sections=array_values(array_unique(array_filter(array_map(fn($v)=>strtoupper(trim((string)$v)),$sections),fn($v)=>preg_match('/^[A-Z]$/',$v))));
    if(!$sections)$sections=$preset['sections'];
    execute_sql($pdo,'INSERT INTO '.table($config,'school_profiles').' (tenant_id,campus_id,level_code,school_type,years_count,sections,study_track_code,study_track_name,default_capacity,workflow,source_reference_code,inherited_from,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE school_type=VALUES(school_type),years_count=VALUES(years_count),sections=VALUES(sections),study_track_name=VALUES(study_track_name),default_capacity=VALUES(default_capacity),workflow=VALUES(workflow),source_reference_code=VALUES(source_reference_code),status=\'active\',updated_at=VALUES(updated_at)',
        [$tenantId,$campusId,$levelCode,$schoolType,$preset['years'],implode(',',$sections),$trackCode,$trackName,$capacity,$preset['workflow'],$sourceCode,'preset','active',now(),now()]);
    $createdClasses=0;$existingClasses=0;$createdSubjects=0;
    if($generateSubjects){
        foreach($preset['subjects'] as $subject){
            $code=strtoupper(substr(normalize_search($subject),0,12));
            if(!fetch_one($pdo,'SELECT id FROM '.table($config,'subjects').' WHERE tenant_id=? AND name=?',[$tenantId,$subject])){
                execute_sql($pdo,'INSERT INTO '.table($config,'subjects').' (tenant_id,code,name,level_code,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',[$tenantId,$code,$subject,$levelCode,'active',now(),now()]);$createdSubjects++;
            }
        }
    }
    if($generateClasses){
        for($grade=1;$grade<=$preset['years'];$grade++){
            foreach($sections as $section){
                $name=$grade.'ª '.$section;
                $existingClass=fetch_one($pdo,'SELECT id FROM '.table($config,'classes').' WHERE tenant_id=? AND name=? AND (academic_year_id=? OR academic_year_id IS NULL) AND (campus_id=? OR campus_id IS NULL) ORDER BY id LIMIT 1',[$tenantId,$name,$yearId,$campusId]);
                if($existingClass){execute_sql($pdo,'UPDATE '.table($config,'classes').' SET campus_id=?,academic_year_id=?,level=?,section=?,level_code=?,grade_year=?,study_track_code=?,study_track_name=?,capacity=COALESCE(capacity,?),search_name=?,updated_at=? WHERE tenant_id=? AND id=?',[$campusId,$yearId,$preset['label'],$section,$levelCode,$grade,$trackCode,$trackName,$capacity,normalize_search($name.' '.$preset['label'].' '.($trackName??'')),now(),$tenantId,(int)$existingClass['id']]);$existingClasses++;continue;}
                execute_sql($pdo,'INSERT INTO '.table($config,'classes').' (tenant_id,campus_id,academic_year_id,code,name,level,section,group_type,level_code,grade_year,study_track_code,study_track_name,status,capacity,search_name,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$tenantId,$campusId,$yearId,$grade.$section,$name,$preset['label'],$section,'class',$levelCode,$grade,$trackCode,$trackName,'active',$capacity,normalize_search($name.' '.$preset['label'].' '.($trackName??'')),now(),now()]);$createdClasses++;
            }
        }
    }
    return ['classes_created'=>$createdClasses,'classes_existing'=>$existingClasses,'subjects_created'=>$createdSubjects,'years'=>$preset['years'],'sections'=>$sections];
}
function section_toggles(array $selected=[]): string {
    $html='<fieldset class="full"><legend>Sezioni</legend><div class="section-toggles">';
    foreach(range('A','Z') as $letter)$html.='<label class="toggle-chip"><input type="checkbox" name="sections[]" value="'.$letter.'"'.(in_array($letter,$selected,true)?' checked':'').'><span>'.$letter.'</span></label>';
    return $html.'</div><span class="field-help">Seleziona una o più sezioni A–Z: le classi vengono generate per ogni anno del percorso, senza duplicati. Sezioni speciali o numeriche restano gestibili come eccezione dalla scheda classe.</span></fieldset>';
}
function track_options(string $selected=''): string {
    $html='<option value="">Nessun indirizzo specifico</option>';
    foreach(study_tracks() as $track)$html.='<option value="'.h($track['code']).'" data-level="'.h($track['level_code']).'"'.($track['code']===$selected?' selected':'').'>'.h($track['code'].' · '.$track['name']).'</option>';
    return $html;
}

function dashboard_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant = (int)$context['tenant_id'];
    $visibleStudents = visible_student_ids($pdo,$config,$user,$context);
    $visibleClassesForCounts = visible_class_ids($pdo,$config,$user,$context);
    $counts = [
        'Studenti' => $visibleStudents === null ? (int)(fetch_one($pdo, 'SELECT COUNT(*) c FROM '.table($config,'students').' WHERE tenant_id=?', [$tenant])['c'] ?? 0) : count($visibleStudents),
        'Classi' => $visibleClassesForCounts === null ? (int)(fetch_one($pdo, 'SELECT COUNT(*) c FROM '.table($config,'classes').' WHERE tenant_id=?', [$tenant])['c'] ?? 0) : count($visibleClassesForCounts),
        'Lezioni oggi' => (int)(fetch_one($pdo, 'SELECT COUNT(*) c FROM '.table($config,'lessons').' WHERE tenant_id=? AND lesson_date=?', [$tenant, date('Y-m-d')])['c'] ?? 0),
    ];
    $body = page_header($context, 'Buongiorno, ' . explode(' ', $user['name'])[0], 'Centro attività · '.role_label($context['role'])).'<section class="section" data-area="overview"><h2>Oggi e prossimi passi</h2><p class="muted">Lezioni, comunicazioni e attività da completare per il contesto selezionato.</p></section>';
    $body .= '<div class="grid" data-area="overview">';
    foreach ($counts as $label=>$value) $body .= '<article class="tile"><small>'.h($label).'</small><strong>'.$value.'</strong><p>Aggiornato in tempo reale.</p></article>';
    $lessons = fetch_all($pdo,
        'SELECT l.*, c.name class_name, s.name subject_name, i.name teacher_name FROM '.table($config,'lessons').' l '
        .'JOIN '.table($config,'classes').' c ON c.id=l.class_id AND c.tenant_id=l.tenant_id '
        .'JOIN '.table($config,'subjects').' s ON s.id=l.subject_id AND s.tenant_id=l.tenant_id '
        .'JOIN '.table($config,'identities').' i ON i.id=l.teacher_id '
        .'WHERE l.tenant_id=? AND l.lesson_date>=? ORDER BY l.lesson_date,l.starts_at LIMIT 6',
        [$tenant, date('Y-m-d')]);
    $visibleClasses=visible_class_ids($pdo,$config,$user,$context);
    if($visibleClasses!==null)$lessons=array_values(array_filter($lessons,fn($l)=>in_array((int)$l['class_id'],$visibleClasses,true)));
    $body .= '<article class="tile wide"><small>Prossime lezioni</small>';
    if (!$lessons) $body .= empty_state('Nessuna lezione programmata', 'Le prossime lezioni compariranno qui.');
    foreach ($lessons as $lesson) {
        $body .= '<div class="row"><div><strong>'.h(substr($lesson['starts_at'],0,5).' · '.$lesson['subject_name']).'</strong><br><span class="muted">'
            .h($lesson['class_name'].' · '.$lesson['teacher_name'].' · '.date('d/m/Y', strtotime($lesson['lesson_date']))).'</span></div>'
            .'<a class="btn secondary" href="?page=lessons&lesson='.(int)$lesson['id'].'">Apri</a></div>';
    }
    $last = setting($pdo, $config, 'last_maintenance') ?: 'mai';
    $mode = setting($pdo, $config, 'cron_mode') ?: ($config['cron_mode'] ?? 'none');
    $modeLabel = ['none'=>'Automatica senza cron','cronjob'=>'cron-job.org','hosting'=>'Cron hosting'][$mode] ?? $mode;
    $body .= '</article>';
    if (!in_array($context['role'], ['parent', 'student'], true)) {
        $body .= '<article class="tile"><small>Manutenzione</small><strong class="text-value">'.h($modeLabel).'</strong><p>Ultima esecuzione: '.h($last).'</p></article>';
    }
    $body .= '</div>';
    if(can_manage($context)){$qc=registry_counts($pdo,$config,$tenant);$body.='<section class="section"><div class="section-heading"><div><h2>Da completare</h2><p>Controlli anagrafici prioritari per la segreteria.</p></div><a class="btn secondary" href="?page=admin&view=quality">Qualità dati</a></div><div class="quality-grid"><a class="quality-card" href="?page=people&view=students&quality=without_class"><strong>'.$qc['students_without_class'].'</strong><span>Studenti senza classe</span></a><a class="quality-card" href="?page=people&view=students&quality=without_guardian"><strong>'.$qc['students_without_guardian'].'</strong><span>Studenti senza tutore</span></a><a class="quality-card" href="?page=people&view=access"><strong>'.$qc['pending_invites'].'</strong><span>Inviti in attesa</span></a><a class="quality-card" href="?page=admin&view=quality"><strong>'.$qc['possible_duplicates'].'</strong><span>Possibili duplicati</span></a></div></section>';}
    $deadlines=fetch_all($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND due_date IS NOT NULL AND due_date<=DATE_ADD(CURDATE(),INTERVAL 30 DAY) AND status NOT IN ("completed","archived","cancelled","paid","closed") ORDER BY due_date,module LIMIT 100',[$tenant]);
    $deadlines=array_values(array_filter($deadlines,fn($r)=>module_can_view($pdo,$config,$user,$context,$r)));
    $body.='<section class="section"><h2>Scadenze e attività</h2>';
    if(!$deadlines)$body.=empty_state('Nessuna scadenza imminente','Le attività con scadenza entro 30 giorni compariranno qui.');
    foreach(array_slice($deadlines,0,10) as $r)$body.='<div class="row"><div><strong>'.h($r['title']).'</strong><br><span class="muted">'.h((module_definitions()[$r['module']]['name']??$r['module']).' · '.module_status_label((string)$r['status']).' · scadenza '.date('d/m/Y',strtotime((string)$r['due_date']))).'</span></div><a class="btn secondary" href="?page=modules&module='.h($r['module']).'&record_id='.(int)$r['id'].'">Apri</a></div>';
    $body.='</section>';
    $comms = fetch_all($pdo, 'SELECT * FROM '.table($config,'communications').' WHERE tenant_id=? ORDER BY created_at DESC LIMIT 20', [$tenant]);
    if($visibleClasses!==null)$comms=array_slice(array_values(array_filter($comms,fn($c)=>empty($c['class_id'])||in_array((int)$c['class_id'],$visibleClasses,true))),0,3);
    $body .= '<section class="section"><h2>Ultime comunicazioni</h2>';
    if (!$comms) $body .= empty_state('Nessuna comunicazione', 'Le comunicazioni della scuola compariranno qui.');
    foreach ($comms as $comm) $body .= '<div class="row"><div><strong>'.h($comm['title']).'</strong><br><span class="muted">'.h(mb_strimwidth($comm['body'],0,140,'…')).'</span></div><span class="pill">'.h(date('d/m/Y', strtotime($comm['created_at']))).'</span></div>';
    return $body . '</section>';
}

function classes_page(PDO $pdo, array $config, array $context): string {
    if(!can_manage($context) && !is_teacher($context)) return page_header($context,'Classi e plessi').'<section class="section">'.empty_state('Area non disponibile','Le classi collegate al tuo account sono visibili da registro e comunicazioni.').'</section>';
    $tenant=(int)$context['tenant_id'];
    $view=(string)($_GET['view']??'classes');
    if(!in_array($view,['classes','config','campuses','years','subjects','assignments'],true))$view='classes';
    $body=page_header($context,'Classi e plessi','Organizzazione, anni scolastici e assegnazioni').invite_flash_html();
    $body.=tabs_html('classes',$view,['classes'=>'Classi e gruppi','config'=>'Configurazione guidata','campuses'=>'Plessi','years'=>'Anni scolastici','subjects'=>'Materie','assignments'=>'Assegnazioni']);
    $campuses=fetch_all($pdo,'SELECT * FROM '.table($config,'campuses').' WHERE tenant_id=? ORDER BY is_primary DESC,status,name',[$tenant]);
    foreach($campuses as &$campusOption)$campusOption['display_name']=$campusOption['name'].(!empty($campusOption['is_primary'])?' · principale':''); unset($campusOption);
    $primaryCampus=primary_campus($pdo,$config,$tenant);
    $years=fetch_all($pdo,'SELECT * FROM '.table($config,'academic_years').' WHERE tenant_id=? ORDER BY starts_on DESC',[$tenant]);
    $subjects=fetch_all($pdo,'SELECT * FROM '.table($config,'subjects').' WHERE tenant_id=? ORDER BY status,name',[$tenant]);
    $people=fetch_all($pdo,'SELECT p.*,i.email FROM '.table($config,'people').' p LEFT JOIN '.table($config,'identities').' i ON i.id=p.identity_id WHERE p.tenant_id=? AND p.status=\'active\' ORDER BY p.last_name,p.first_name LIMIT 500',[$tenant]);
    foreach($people as &$person)$person['full_name']=$person['last_name'].' '.$person['first_name'];
    unset($person);
    $q=normalize_search((string)($_GET['q']??''));
    [$page,$perPage,$offset]=pagination_params();
    if($view==='config'){
        $profiles=fetch_all($pdo,'SELECT sp.*,cp.name campus_name FROM '.table($config,'school_profiles').' sp LEFT JOIN '.table($config,'campuses').' cp ON cp.id=sp.campus_id AND cp.tenant_id=sp.tenant_id WHERE sp.tenant_id=? ORDER BY sp.level_code,cp.name',[$tenant]);
        $lookupCode=normalize_reference_code((string)($_GET['lookup_code']??''));
        $lookup=$lookupCode?reference_lookup($pdo,$config,$lookupCode):null;
        $level=(string)($_GET['level_code']??level_from_reference($lookup,'primaria'));
        if(!isset(school_presets()[$level]))$level='primaria';
        $preset=school_presets()[$level];
        $selectedSections=isset($_GET['sections'])?(array)$_GET['sections']:$preset['sections'];
        $previewClasses=[];
        for($grade=1;$grade<=$preset['years'];$grade++)foreach($selectedSections as $section)$previewClasses[]=$grade.'ª '.strtoupper((string)$section);
        $body.='<section class="section detail-card"><h2>Configurazione guidata</h2><p class="muted">Percorso, tipologia, sezioni A–Z e indirizzo vengono dichiarati una sola volta. Anni, classi e materie derivano dal preset e restano modificabili come eccezioni.</p>'
            .'<form method="get" class="toolbar lookup-form"><input type="hidden" name="page" value="classes"><input type="hidden" name="view" value="config"><label class="toolbar-search">Codice meccanografico / riferimento<input name="lookup_code" value="'.h($lookupCode).'" placeholder="Es. RMIC000001"></label><button class="btn secondary">Cerca e precompila</button></form>';
        if($lookupCode)$body.=$lookup?'<div class="alert success"><strong>'.h($lookup['name']).'</strong> · '.h(trim(($lookup['municipality']??'').' '.($lookup['province']??'').' '.($lookup['region']??''))).'<br><span class="muted">Fonte: '.h($lookup['source_name'].' '.$lookup['source_version'].' · '.($lookup['license']??'')).'</span></div>':'<div class="alert info" role="status">'.h(reference_lookup_message($pdo,$config,$lookupCode,$lookup)).'</div>';
        if(!$campuses)$body.='<div class="alert info"><strong>Nessun plesso collegato.</strong> Crea prima la sede principale, poi applica la configurazione. <a href="?page=classes&view=campuses">Crea il plesso principale</a></div>';
        $body.='<form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="apply_school_preset"><input type="hidden" name="source_reference_code" value="'.h($lookupCode).'">'
            .'<label>Ordine / percorso<select name="level_code">';
        $tenantLevels=tenant_level_codes($pdo,$config,$tenant); foreach(school_presets() as $code=>$item){if($tenantLevels && !in_array($code,$tenantLevels,true) && $code!==$level)continue;$body.='<option value="'.h($code).'"'.($code===$level?' selected':'').'>'.h($item['label'].' · '.$item['years'].' anni').'</option>';}
        $body.='</select></label><label>Tipologia<select name="school_type"><option value="statale"'.(($lookup['school_type']??'')==='statale'?' selected':'').'>Statale</option><option value="paritaria"'.(($lookup['school_type']??'')==='paritaria'?' selected':'').'>Paritaria</option><option value="privata"'.(($lookup['school_type']??'')==='privata'?' selected':'').'>Privata</option></select></label>'
            .'<label>Plesso collegato<select name="campus_id">'.select_options($campuses,'id','display_name',$primaryCampus['id']??null,'Seleziona').'</select><span class="field-help">Il plesso principale è preselezionato.</span></label>'
            .'<label>Anno scolastico<select name="academic_year_id">'.select_options($years,'id','label',null,'Seleziona').'</select></label>'
            .section_toggles($selectedSections)
            .'<label>Indirizzo / opzione di studio<select name="study_track_code">'.track_options().'</select></label>'
            .'<label>Capienza predefinita<input name="capacity" type="number" min="1" max="200" placeholder="Ereditata dalle classi generate"></label>'
            .'<label class="checkbox"><input type="checkbox" name="generate_classes" value="1" checked> Genera classi anno × sezione</label>'
            .'<label class="checkbox"><input type="checkbox" name="generate_subjects" value="1" checked> Crea materie del preset</label></div>'
            .'<div class="alert info"><strong>Anteprima:</strong> '.h(implode(', ',$previewClasses)).'<br>Materie: '.h(implode(', ',$preset['subjects'])).'</div>'
            .'<div class="actions"><span class="muted">Le classi esistenti non vengono duplicate.</span><button class="btn primary">Applica configurazione</button></div></form></section>';
        $body.='<section class="section"><h2>Profili configurati</h2><div class="table-wrap"><table><thead><tr><th scope="col">Ordine</th><th scope="col">Plesso</th><th scope="col">Anni</th><th scope="col">Sezioni</th><th scope="col">Indirizzo</th><th scope="col">Origine</th></tr></thead><tbody>';
        foreach($profiles as $profile)$body.='<tr><td><strong>'.h(school_presets()[$profile['level_code']]['label']??$profile['level_code']).'</strong></td><td>'.h($profile['campus_name']?:'Istituzione').'</td><td>'.(int)$profile['years_count'].'</td><td>'.h($profile['sections']).'</td><td>'.h($profile['study_track_name']?:'—').'</td><td>'.h($profile['source_reference_code']?:$profile['inherited_from']).'</td></tr>';
        return $body.'</tbody></table></div></section>';
    }
    if($view==='campuses'){
        if(!$campuses)$body.='<section class="section empty-state"><span class="pill">Primo passaggio</span><h2>Crea il plesso principale</h2><p>Questa istituzione non ha ancora sedi collegate. Definisci la prima sede: verrà marcata automaticamente come principale e potrà essere affiancata da altri plessi.</p></section>';
        if(can_manage($context))$body.='<section class="section"><h2>'.($campuses?'Nuovo plesso collegato':'Prima sede/plesso').'</h2><p class="muted">'.($campuses?'Aggiungi una sede collegata all’istituzione. Solo un plesso può essere principale.':'La prima sede creata sarà il plesso principale dell’istituzione.').'</p><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_campus"><label>Codice interno<input name="code" placeholder="SEDE"></label><label>Nome plesso<input name="name" required placeholder="Sede centrale"></label><label>Codice meccanografico / riferimento<input name="reference_code" placeholder="Es. RMEE000001"></label><label>Indirizzo<input name="address"></label><label>Comune<input name="city"></label><label>CAP<input name="postal_code" inputmode="numeric"></label><label>Provincia<input name="province"></label><label>Regione<input name="region"></label><label>Telefono<input name="phone" type="tel"></label><label>Email<input name="email" type="email"></label>'
            .($campuses?'<label class="checkbox full"><input type="checkbox" name="is_primary" value="1"> Imposta come plesso principale</label>':'<input type="hidden" name="is_primary" value="1"><p class="muted full"><strong>Plesso principale:</strong> sì, prima sede dell’istituzione.</p>')
            .'</div><div class="actions"><span></span><button class="btn primary">'.($campuses?'Aggiungi plesso':'Crea plesso principale').'</button></div></form></section>';
        $body.='<section class="section"><h2>Plessi collegati</h2>';
        if(!$campuses)$body.='<p class="muted">Nessun plesso collegato.</p>';
        else{
            $body.='<div class="table-wrap"><table><thead><tr><th scope="col">Plesso</th><th scope="col">Codici</th><th scope="col">Contatti</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';
            foreach($campuses as $c){
                $body.='<tr><td><strong>'.h($c['name']).'</strong>'.(!empty($c['is_primary'])?' <span class="badge">Principale</span>':'').'<br><span class="muted">'.h(trim(($c['address']??'').' '.($c['city']??'').' '.($c['province']??''))).'</span></td><td>'.h($c['code']).(!empty($c['reference_code'])?'<br><span class="muted">'.h($c['reference_code']).'</span>':'').'</td><td>'.h(trim(($c['email']??'').' '.($c['phone']??''))?:'—').'</td><td>'.status_badge($c['status']).'</td><td>';
                if(can_manage($context)){
                    if(empty($c['is_primary']) && $context['role']==='admin')$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="set_primary_campus"><input type="hidden" name="campus_id" value="'.(int)$c['id'].'"><button class="btn secondary">Rendi principale</button></form>';
                    $body.='<details><summary>Modifica</summary><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="update_campus"><input type="hidden" name="campus_id" value="'.(int)$c['id'].'"><label>Codice interno<input name="code" value="'.h($c['code']).'" required></label><label>Nome plesso<input name="name" value="'.h($c['name']).'" required></label><label>Codice meccanografico / riferimento<input name="reference_code" value="'.h($c['reference_code']??'').'"></label><label>Indirizzo<input name="address" value="'.h($c['address']).'"></label><label>Comune<input name="city" value="'.h($c['city']).'"></label><label>CAP<input name="postal_code" value="'.h($c['postal_code']??'').'"></label><label>Provincia<input name="province" value="'.h($c['province']??'').'"></label><label>Regione<input name="region" value="'.h($c['region']??'').'"></label><label>Telefono<input name="phone" type="tel" value="'.h($c['phone']??'').'"></label><label>Email<input name="email" type="email" value="'.h($c['email']??'').'"></label><label>Stato<select name="status"><option value="active"'.($c['status']==='active'?' selected':'').'>Attivo</option><option value="suspended"'.($c['status']==='suspended'?' selected':'').'>Sospeso</option><option value="archived"'.($c['status']==='archived'?' selected':'').'>Archiviato</option></select></label>'
                        .'<label class="checkbox"><input type="checkbox" name="is_primary" value="1"'.(!empty($c['is_primary'])?' checked':'').'> Plesso principale</label></div><div class="actions"><span class="muted">Il cambio principale è registrato.</span><button class="btn secondary">Salva</button></div></form></details>';
                }
                $body.='</td></tr>';
            }
            $body.='</tbody></table></div>';
        }
        return $body.'</section>';
    }
    if($view==='years'){
        if(can_manage($context))$body.='<section class="section"><h2>Nuovo anno scolastico</h2><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_year"><label>Etichetta<input name="label" required placeholder="2027/2028"></label><label>Stato<select name="status"><option value="planned">Pianificato</option><option value="active">Attivo</option><option value="archived">Archiviato</option></select></label><label>Inizio<input name="starts_on" type="date" required></label><label>Fine<input name="ends_on" type="date" required></label><label class="checkbox full"><input type="checkbox" name="is_current" value="1"> Anno corrente</label></div><div class="actions"><span></span><button class="btn primary">Aggiungi anno</button></div></form></section>';
        $body.='<section class="section"><h2>Anni scolastici</h2><div class="table-wrap"><table><thead><tr><th scope="col">Anno</th><th scope="col">Periodo</th><th scope="col">Corrente</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';
        foreach($years as $y){
            $body.='<tr><td><strong>'.h($y['label']).'</strong></td><td>'.h(date('d/m/Y',strtotime($y['starts_on'])).' – '.date('d/m/Y',strtotime($y['ends_on']))).'</td><td>'.((int)$y['is_current']?'<span class="badge">Corrente</span>':'—').'</td><td>'.status_badge($y['status']==='planned'?'pending':$y['status']).'</td><td>';
            if(can_manage($context))$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="update_year"><input type="hidden" name="year_id" value="'.(int)$y['id'].'"><label>Stato<select name="status"><option value="planned"'.($y['status']==='planned'?' selected':'').'>Pianificato</option><option value="active"'.($y['status']==='active'?' selected':'').'>Attivo</option><option value="archived"'.($y['status']==='archived'?' selected':'').'>Archiviato</option></select></label><label class="checkbox"><input type="checkbox" name="is_current" value="1"'.((int)$y['is_current']?' checked':'').'> Corrente</label><button class="btn secondary">Salva</button></form>';
            $body.='</td></tr>';
        }
        return $body.'</tbody></table></div></section>';
    }
    if($view==='subjects'){
        if(can_manage($context))$body.='<section class="section"><h2>Nuova materia</h2><form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="create_subject"><label>Codice<input name="code" placeholder="MAT"></label><label>Materia<input name="name" placeholder="Matematica" required></label><button class="btn primary">Aggiungi materia</button></form></section>';
        $body.='<section class="section"><h2>Materie</h2><div class="table-wrap"><table><thead><tr><th scope="col">Materia</th><th scope="col">Codice</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';
        foreach($subjects as $sub){
            $body.='<tr><td><strong>'.h($sub['name']).'</strong></td><td>'.h($sub['code']?:'—').'</td><td>'.status_badge($sub['status']).'</td><td>';
            if(can_manage($context))$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="update_subject"><input type="hidden" name="subject_id" value="'.(int)$sub['id'].'"><label>Codice<input name="code" value="'.h($sub['code']).'"></label><label>Nome<input name="name" value="'.h($sub['name']).'" required></label><label>Stato<select name="status"><option value="active"'.($sub['status']==='active'?' selected':'').'>Attiva</option><option value="archived"'.($sub['status']==='archived'?' selected':'').'>Archiviata</option></select></label><button class="btn secondary">Salva</button></form>';
            $body.='</td></tr>';
        }
        return $body.'</tbody></table></div></section>';
    }
    $classesAll=fetch_all($pdo,'SELECT c.*,cp.name campus_name,y.label year_label,COUNT(DISTINCT s.id) students,COUNT(DISTINCT a.id) assignments FROM '.table($config,'classes').' c LEFT JOIN '.table($config,'campuses').' cp ON cp.id=c.campus_id AND cp.tenant_id=c.tenant_id LEFT JOIN '.table($config,'academic_years').' y ON y.id=c.academic_year_id AND y.tenant_id=c.tenant_id LEFT JOIN '.table($config,'students').' s ON s.class_id=c.id AND s.tenant_id=c.tenant_id AND s.status=\'active\' LEFT JOIN '.table($config,'assignments').' a ON a.class_id=c.id AND a.tenant_id=c.tenant_id AND a.status=\'active\' WHERE c.tenant_id=? GROUP BY c.id ORDER BY y.starts_on DESC,cp.name,c.name',[$tenant]);
    if($view==='assignments'){
        $teachers=fetch_all($pdo,'SELECT i.id,i.name,i.email,p.id person_id FROM '.table($config,'memberships').' m JOIN '.table($config,'identities').' i ON i.id=m.identity_id LEFT JOIN '.table($config,'people').' p ON p.tenant_id=m.tenant_id AND p.identity_id=i.id WHERE m.tenant_id=? AND m.role=\'teacher\' AND m.status=\'active\' ORDER BY i.name',[$tenant]);
        if(can_manage($context)){
            $body.='<section class="section"><h2>Nuova assegnazione</h2><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_assignment">'
                .'<label>Docente/personale<select name="identity_id" required>'.select_options($teachers,'id','name',null,'Seleziona').'</select></label>'
                .'<label>Classe/gruppo<select name="class_id" required>'.select_options($classesAll,'id','name',null,'Seleziona').'</select></label>'
                .'<label>Materia<select name="subject_id" required>'.select_options($subjects,'id','name',null,'Seleziona').'</select></label>'
                .'<label>Plesso<select name="campus_id">'.select_options($campuses,'id','name',null,'Come classe').'</select></label>'
                .'<label>Anno scolastico<select name="academic_year_id">'.select_options($years,'id','label',null,'Come classe').'</select></label>'
                .'<label>Incarico<select name="assignment_role"><option value="teacher">Docente</option><option value="coordinator">Coordinatore</option><option value="support">Sostegno</option><option value="tutor">Tutor</option><option value="referent">Referente</option></select></label>'
                .'<label>Dal<input name="valid_from" type="date"></label><label>Al<input name="valid_to" type="date"></label><label>Ore settimanali<input name="weekly_hours" type="number" min="0" max="60" step="0.5"></label></div><div class="actions"><span class="muted">I conflitti temporali identici vengono rifiutati.</span><button class="btn primary">Assegna</button></div></form></section>';
        }
        $where='a.tenant_id=?';$params=[$tenant];
        if($q!==''){$where.=' AND (LOWER(i.name) LIKE ? OR LOWER(c.name) LIKE ? OR LOWER(s.name) LIKE ?)';$like='%'.$q.'%';array_push($params,$like,$like,$like);}
        $total=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'assignments').' a JOIN '.table($config,'identities').' i ON i.id=a.identity_id JOIN '.table($config,'classes').' c ON c.id=a.class_id AND c.tenant_id=a.tenant_id JOIN '.table($config,'subjects').' s ON s.id=a.subject_id AND s.tenant_id=a.tenant_id WHERE '.$where,$params)['c']??0);
        $rows=fetch_all($pdo,'SELECT a.*,i.name teacher_name,c.name class_name,s.name subject_name,cp.name campus_name,y.label year_label FROM '.table($config,'assignments').' a JOIN '.table($config,'identities').' i ON i.id=a.identity_id JOIN '.table($config,'classes').' c ON c.id=a.class_id AND c.tenant_id=a.tenant_id JOIN '.table($config,'subjects').' s ON s.id=a.subject_id AND s.tenant_id=a.tenant_id LEFT JOIN '.table($config,'campuses').' cp ON cp.id=a.campus_id AND cp.tenant_id=a.tenant_id LEFT JOIN '.table($config,'academic_years').' y ON y.id=a.academic_year_id AND y.tenant_id=a.tenant_id WHERE '.$where.' ORDER BY i.name,c.name,s.name LIMIT '.$perPage.' OFFSET '.$offset,$params);
        $body.='<section class="section"><h2>Assegnazioni</h2>'.filter_toolbar('classes','Cerca docente, classe o materia',['view'=>'assignments']).'<button class="btn secondary">Cerca</button><a class="btn ghost" href="?page=classes&view=assignments">Azzera</a></form><div class="table-wrap"><table><thead><tr><th scope="col">Docente</th><th scope="col">Classe</th><th scope="col">Materia</th><th scope="col">Plesso/anno</th><th scope="col">Periodo</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';
        foreach($rows as $a){
            $body.='<tr><td><strong>'.h($a['teacher_name']).'</strong><br><span class="muted">'.h($a['assignment_role']).'</span></td><td>'.h($a['class_name']).'</td><td>'.h($a['subject_name']).'</td><td>'.h(trim(($a['campus_name']??'').' · '.($a['year_label']??''))).'</td><td>'.h(trim(($a['valid_from']??'').' – '.($a['valid_to']??''))?:'—').'</td><td>'.status_badge($a['status']).'</td><td>';
            if(can_manage($context))$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="update_assignment_status"><input type="hidden" name="assignment_id" value="'.(int)$a['id'].'"><label>Stato<select name="status"><option value="active"'.($a['status']==='active'?' selected':'').'>Attiva</option><option value="suspended"'.($a['status']==='suspended'?' selected':'').'>Sospesa</option><option value="archived"'.($a['status']==='archived'?' selected':'').'>Archiviata</option></select></label><button class="btn secondary">Salva</button></form>';
            $body.='</td></tr>';
        }
        return $body.'</tbody></table></div>'.pagination_html('classes',$total,$page,$perPage,['view'=>'assignments','q'=>(string)($_GET['q']??'')]).'</section>';
    }
    $campusFilter=(int)($_GET['campus_id']??0);$yearFilter=(int)($_GET['year_id']??0);$statusFilter=(string)($_GET['status']??'active');
    $classes=array_values(array_filter($classesAll,function($c)use($q,$campusFilter,$yearFilter,$statusFilter){
        if($campusFilter && (int)$c['campus_id']!==$campusFilter)return false;
        if($yearFilter && (int)$c['academic_year_id']!==$yearFilter)return false;
        if($statusFilter!=='' && $c['status']!==$statusFilter)return false;
        if($q!=='' && !str_contains(normalize_search($c['name'].' '.$c['level'].' '.$c['campus_name'].' '.$c['year_label']),$q))return false;
        return true;
    }));
    $total=count($classes);$classes=array_slice($classes,$offset,$perPage);
    if(can_manage($context)){
        $body.='<section class="section"><h2>Nuova classe o gruppo</h2><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_class">'
            .'<label>Nome<input name="name" placeholder="2ª B" required></label><label>Codice<input name="code" placeholder="2B"></label>'
            .'<label>Ordine / livello<input name="level" placeholder="Secondaria I grado"></label><label>Sezione<input name="section" placeholder="B"></label>'
            .'<label>Plesso<select name="campus_id">'.select_options($campuses,'id','name',null,'Seleziona').'</select></label>'
            .'<label>Anno scolastico<select name="academic_year_id">'.select_options($years,'id','label',null,'Seleziona').'</select></label>'
            .'<label>Tipo<select name="group_type"><option value="class">Classe</option><option value="group">Gruppo</option><option value="course">Corso</option><option value="lab">Laboratorio</option></select></label>'
            .'<label>Capienza<input name="capacity" type="number" min="1" max="200"></label>'
            .'<label class="full">Coordinatore/referente<select name="coordinator_person_id">'.select_options($people,'id','full_name',null,'Nessuno').'</select></label></div>'
            .'<div class="actions"><span></span><button class="btn primary">Aggiungi classe</button></div></form></section>';
    }
    $body.='<section class="section"><h2>Classi e gruppi</h2>'.filter_toolbar('classes','Cerca classe, livello, plesso o anno')
        .'<label>Plesso<select name="campus_id">'.select_options($campuses,'id','name',$campusFilter?:null).'</select></label>'
        .'<label>Anno<select name="year_id">'.select_options($years,'id','label',$yearFilter?:null).'</select></label>'
        .'<label>Stato<select name="status"><option value="">Tutti</option><option value="active"'.($statusFilter==='active'?' selected':'').'>Attive</option><option value="archived"'.($statusFilter==='archived'?' selected':'').'>Archiviate</option></select></label>'
        .'<button class="btn secondary">Filtra</button><a class="btn ghost" href="?page=classes">Azzera</a></form>';
    $selectedClassId=(int)($_GET['class_id']??0);
    $body.='<div class="table-wrap"><table><thead><tr><th scope="col">Classe</th><th scope="col">Plesso</th><th scope="col">Anno</th><th scope="col">Studenti</th><th scope="col">Assegnazioni</th><th scope="col">Stato</th><th scope="col">Scheda</th></tr></thead><tbody>';
    foreach($classes as $c){
        $capacity=$c['capacity']?' / '.(int)$c['capacity']:'';
        $body.='<tr><td><strong>'.h($c['name']).'</strong><br><span class="muted">'.h(trim(($c['level']??'').' · '.($c['group_type']??''))).'</span></td><td>'.h($c['campus_name']?:'—').'</td><td>'.h($c['year_label']?:'—').'</td><td>'.(int)$c['students'].$capacity.'</td><td>'.(int)$c['assignments'].'</td><td>'.status_badge($c['status']).'</td><td><a class="btn secondary" href="?page=classes&class_id='.(int)$c['id'].'">Apri</a></td></tr>';
    }
    $body.='</tbody></table></div>'.pagination_html('classes',$total,$page,$perPage,['q'=>(string)($_GET['q']??''),'campus_id'=>$campusFilter,'year_id'=>$yearFilter,'status'=>$statusFilter]).'</section>';
    if($selectedClassId){
        $class=fetch_one($pdo,'SELECT c.*,cp.name campus_name,y.label year_label FROM '.table($config,'classes').' c LEFT JOIN '.table($config,'campuses').' cp ON cp.id=c.campus_id AND cp.tenant_id=c.tenant_id LEFT JOIN '.table($config,'academic_years').' y ON y.id=c.academic_year_id AND y.tenant_id=c.tenant_id WHERE c.id=? AND c.tenant_id=?',[$selectedClassId,$tenant]);
        if($class){
            $students=fetch_all($pdo,'SELECT s.* FROM '.table($config,'students').' s WHERE s.tenant_id=? AND s.class_id=? ORDER BY s.status,s.last_name,s.first_name',[$tenant,$selectedClassId]);
            $assignments=fetch_all($pdo,'SELECT a.*,i.name teacher_name,s.name subject_name FROM '.table($config,'assignments').' a JOIN '.table($config,'identities').' i ON i.id=a.identity_id JOIN '.table($config,'subjects').' s ON s.id=a.subject_id AND s.tenant_id=a.tenant_id WHERE a.tenant_id=? AND a.class_id=? ORDER BY a.status,i.name,s.name',[$tenant,$selectedClassId]);
            $body.='<section class="section detail-card"><div class="section-heading"><div><h2>Scheda '.h($class['name']).'</h2><p>'.h(trim(($class['campus_name']??'').' · '.($class['year_label']??'').' · '.($class['level']??''))).'</p></div>'.status_badge($class['status']).'</div>';
            if(can_manage($context)){
                $body.='<form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="update_class"><input type="hidden" name="class_id" value="'.(int)$class['id'].'">'
                    .'<label>Nome<input name="name" value="'.h($class['name']).'" required></label><label>Codice<input name="code" value="'.h($class['code']).'"></label><label>Livello<input name="level" value="'.h($class['level']).'"></label><label>Sezione<input name="section" value="'.h($class['section']).'"></label>'
                    .'<label>Plesso<select name="campus_id">'.select_options($campuses,'id','name',(int)$class['campus_id'],'Seleziona').'</select></label><label>Anno<select name="academic_year_id">'.select_options($years,'id','label',(int)$class['academic_year_id'],'Seleziona').'</select></label>'
                    .'<label>Capienza<input name="capacity" type="number" min="1" max="200" value="'.h($class['capacity']).'"></label><label>Stato<select name="status"><option value="active"'.($class['status']==='active'?' selected':'').'>Attiva</option><option value="suspended"'.($class['status']==='suspended'?' selected':'').'>Sospesa</option><option value="archived"'.($class['status']==='archived'?' selected':'').'>Archiviata</option></select></label>'
                    .'<label class="full">Coordinatore/referente<select name="coordinator_person_id">'.select_options($people,'id','full_name',$class['coordinator_person_id'],'Nessuno').'</select></label></div><div class="actions"><span></span><button class="btn primary">Salva scheda</button></div></form>';
                $body.='<h3>Promozione / trasferimento classe</h3><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="promote_class"><input type="hidden" name="source_class_id" value="'.(int)$class['id'].'"><label>Classe di destinazione<select name="target_class_id" required>'.select_options($classesAll,'id','name',null,'Seleziona').'</select></label><label>Data decorrenza<input name="valid_from" type="date" value="'.date('Y-m-d').'" required></label><label class="checkbox full"><input type="checkbox" name="confirm" value="1" required> Confermo lo spostamento degli studenti attivi e la chiusura delle iscrizioni precedenti</label></div><div class="actions"><span class="muted">Lo storico resta consultabile.</span><button class="btn secondary">Promuovi / trasferisci</button></div></form>';
            }
            $body.='<h3>Studenti</h3><div class="table-wrap"><table><thead><tr><th scope="col">Studente</th><th scope="col">Codice</th><th scope="col">Stato</th><th scope="col">Scheda</th></tr></thead><tbody>';
            foreach($students as $st)$body.='<tr><td><strong>'.h($st['first_name'].' '.$st['last_name']).'</strong></td><td>'.h($st['code']?:'—').'</td><td>'.status_badge($st['status']).'</td><td><a class="btn secondary" href="?page=people&view=students&student_id='.(int)$st['id'].'">Apri</a></td></tr>';
            $body.='</tbody></table></div><h3>Docenti e materie</h3><div class="table-wrap"><table><thead><tr><th scope="col">Docente</th><th scope="col">Materia</th><th scope="col">Incarico</th><th scope="col">Stato</th></tr></thead><tbody>';
            foreach($assignments as $a)$body.='<tr><td>'.h($a['teacher_name']).'</td><td>'.h($a['subject_name']).'</td><td>'.h($a['assignment_role']).'</td><td>'.status_badge($a['status']).'</td></tr>';
            $body.='</tbody></table></div></section>';
        }
    }
    return $body;
}

function people_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $view=(string)($_GET['view']??'students');
    if(!in_array($view,['students','guardians','staff','access','users'],true))$view='students';
    $body=page_header($context,'Anagrafiche','Persone, relazioni, accessi e qualità dei dati').invite_flash_html();
    if(can_manage($context)){
        $counts=registry_counts($pdo,$config,$tenant);
        $body.='<div class="quality-grid">'
            .'<a class="quality-card" href="?page=people&view=students&quality=without_class"><strong>'.$counts['students_without_class'].'</strong><span>Studenti senza classe</span></a>'
            .'<a class="quality-card" href="?page=people&view=students&quality=without_guardian"><strong>'.$counts['students_without_guardian'].'</strong><span>Studenti senza tutore</span></a>'
            .'<a class="quality-card" href="?page=people&view=access"><strong>'.$counts['pending_invites'].'</strong><span>Inviti in attesa</span></a>'
            .'<a class="quality-card" href="?page=admin&view=quality"><strong>'.$counts['possible_duplicates'].'</strong><span>Possibili duplicati</span></a></div>';
        $body.=tabs_html('people',$view,['students'=>'Studenti','guardians'=>'Famiglie e tutori','staff'=>'Docenti e personale','users'=>'Utenti','access'=>'Accessi e inviti']);
        if($view==='users') return $body.users_management_html($pdo,$config,$user,$context);
    }
    $classes=fetch_all($pdo,'SELECT c.*,cp.name campus_name,y.label year_label FROM '.table($config,'classes').' c LEFT JOIN '.table($config,'campuses').' cp ON cp.id=c.campus_id AND cp.tenant_id=c.tenant_id LEFT JOIN '.table($config,'academic_years').' y ON y.id=c.academic_year_id AND y.tenant_id=c.tenant_id WHERE c.tenant_id=? ORDER BY c.status,y.starts_on DESC,c.name',[$tenant]);
    foreach($classes as &$c)$c['label']=$c['name'].' · '.($c['year_label']?:'').' · '.($c['campus_name']?:'');
    unset($c);
    $campuses=fetch_all($pdo,'SELECT * FROM '.table($config,'campuses').' WHERE tenant_id=? ORDER BY is_primary DESC,name',[$tenant]);
    $q=normalize_search((string)($_GET['q']??''));
    [$page,$perPage,$offset]=pagination_params();
    if($view==='students' || !can_manage($context)){
        if(can_manage($context)){
            $body.='<section class="section"><h2>Nuovo studente</h2><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_student">'
                .'<label>Nome<input name="first_name" required></label><label>Cognome<input name="last_name" required></label>'
                .'<label>Data di nascita<input name="birth_date" type="date"></label><label>Luogo di nascita<input name="birth_place"></label>'
                .'<label>Codice studente<input name="code" placeholder="Facoltativo"></label><label>Codice fiscale<input name="fiscal_code" autocomplete="off" placeholder="Salvato solo come hash"></label>'
                .'<label>Classe<select name="class_id">'.select_options($classes,'id','label',null,'Nessuna classe').'</select></label>'
                .'<label>Decorrenza iscrizione<input name="valid_from" type="date" value="'.date('Y-m-d').'"></label>'
                .'<label>Email studente per invito<input name="email" type="email" placeholder="Facoltativa"></label>'
                .'<label>Stato<select name="status"><option value="active">Attivo</option><option value="suspended">Sospeso</option><option value="transferred">Trasferito</option><option value="withdrawn">Ritirato</option><option value="archived">Archiviato</option></select></label></div>'
                .'<div class="actions"><span class="muted">Se inserisci email, viene creato un invito monouso.</span><button class="btn primary">Aggiungi studente</button></div></form></section>';
        }
        $where='s.tenant_id=?';$params=[$tenant];
        $visible=visible_student_ids($pdo,$config,$user,$context);
        if($visible!==null){if(!$visible)$visible=[0];$where.=' AND s.id IN ('.implode(',',array_fill(0,count($visible),'?')).')';$params=array_merge($params,$visible);}
        $status=(string)($_GET['status']??'active');$classFilter=(int)($_GET['class_id']??0);$quality=(string)($_GET['quality']??'');
        if(can_manage($context) && (int)($context['campus_id']??0)>0){$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'classes').' cx WHERE cx.id=s.class_id AND cx.tenant_id=s.tenant_id AND cx.campus_id=?)';$params[]=(int)$context['campus_id'];}
        if(can_manage($context)){
            if($status!==''){$where.=' AND s.status=?';$params[]=$status;}
            if($classFilter){$where.=' AND s.class_id=?';$params[]=$classFilter;}
            if($quality==='without_class')$where.=' AND s.class_id IS NULL';
            if($quality==='without_guardian')$where.=' AND NOT EXISTS(SELECT 1 FROM '.table($config,'guardians').' g WHERE g.tenant_id=s.tenant_id AND g.student_id=s.id AND g.status=\'active\')';
            if($q!==''){$where.=' AND (s.search_name LIKE ? OR LOWER(s.code) LIKE ?)';$like='%'.$q.'%';array_push($params,$like,$like);}
        }
        $total=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'students').' s WHERE '.$where,$params)['c']??0);
        $students=fetch_all($pdo,'SELECT s.*,c.name class_name,cp.name campus_name,(SELECT COUNT(*) FROM '.table($config,'guardians').' g WHERE g.tenant_id=s.tenant_id AND g.student_id=s.id AND g.status=\'active\') guardians FROM '.table($config,'students').' s LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id LEFT JOIN '.table($config,'campuses').' cp ON cp.id=c.campus_id AND cp.tenant_id=c.tenant_id WHERE '.$where.' ORDER BY s.last_name,s.first_name LIMIT '.$perPage.' OFFSET '.$offset,$params);
        $body.='<section class="section"><h2>Studenti</h2>';
        if(can_manage($context))$body.=filter_toolbar('people','Cerca cognome, nome o codice',['view'=>'students'])
            .'<label>Classe<select name="class_id">'.select_options($classes,'id','label',$classFilter?:null).'</select></label>'
            .'<label>Stato<select name="status"><option value="">Tutti</option><option value="active"'.($status==='active'?' selected':'').'>Attivi</option><option value="suspended"'.($status==='suspended'?' selected':'').'>Sospesi</option><option value="transferred"'.($status==='transferred'?' selected':'').'>Trasferiti</option><option value="withdrawn"'.($status==='withdrawn'?' selected':'').'>Ritirati</option><option value="archived"'.($status==='archived'?' selected':'').'>Archiviati</option></select></label>'
            .'<button class="btn secondary">Filtra</button><a class="btn ghost" href="?page=people&view=students">Azzera</a></form>';
        if(can_manage($context))$body.='<form method="post" id="bulk-students">'.csrf_field().'<input type="hidden" name="action" value="bulk_students">';
        $body.='<div class="table-wrap"><table><thead><tr>'.(can_manage($context)?'<th scope="col">Seleziona</th>':'').'<th scope="col">Studente</th><th scope="col">Classe</th><th scope="col">Tutori</th><th scope="col">Account</th><th scope="col">Stato</th><th scope="col">Scheda</th></tr></thead><tbody>';
        foreach($students as $st){
            $body.='<tr>'.(can_manage($context)?'<td><label class="sr-only" for="student-'.(int)$st['id'].'">Seleziona '.h($st['first_name'].' '.$st['last_name']).'</label><input id="student-'.(int)$st['id'].'" type="checkbox" name="student_ids[]" value="'.(int)$st['id'].'"></td>':'')
                .'<td><strong>'.h($st['first_name'].' '.$st['last_name']).'</strong><br><span class="muted">'.h($st['code']?:'').'</span></td><td>'.h(trim(($st['class_name']??'—').' · '.($st['campus_name']??''))).'</td><td>'.(int)$st['guardians'].'</td><td>'.(!empty($st['identity_id'])?'<span class="badge">Collegato</span>':'<span class="pill">Non collegato</span>').'</td><td>'.status_badge($st['status']).'</td><td><a class="btn secondary" href="?page=people&view=students&student_id='.(int)$st['id'].'">Apri</a></td></tr>';
        }
        if(!$students)$body.='<tr><td colspan="7">'.empty_state('Nessuno studente trovato','Modifica ricerca o filtri, oppure aggiungi un nuovo studente.').'</td></tr>';
        $body.='</tbody></table></div>';
        if(can_manage($context))$body.='<div class="bulk-bar"><strong>Azioni sui selezionati</strong><label>Azione<select name="bulk_action"><option value="transfer">Trasferisci in classe</option><option value="activate">Riattiva</option><option value="suspend">Sospendi</option><option value="archive">Archivia</option></select></label><label>Classe destinazione<select name="target_class_id">'.select_options($classes,'id','label',null,'Seleziona').'</select></label><label>Decorrenza<input name="valid_from" type="date" value="'.date('Y-m-d').'"></label><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo</label><button class="btn secondary">Applica</button></div></form>';
        $body.=pagination_html('people',$total,$page,$perPage,['view'=>'students','q'=>(string)($_GET['q']??''),'status'=>$status,'class_id'=>$classFilter,'quality'=>$quality]).'</section>';
        $studentId=(int)($_GET['student_id']??0);
        if($studentId){
            $visibleCheck=visible_student_ids($pdo,$config,$user,$context);
            if($visibleCheck===null || in_array($studentId,$visibleCheck,true)){
                $student=fetch_one($pdo,'SELECT s.*,p.birth_place,p.email person_email,p.phone,c.name class_name FROM '.table($config,'students').' s LEFT JOIN '.table($config,'people').' p ON p.id=s.person_id AND p.tenant_id=s.tenant_id LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id WHERE s.id=? AND s.tenant_id=?',[$studentId,$tenant]);
                if($student){
                    $guardians=fetch_all($pdo,'SELECT g.*,p.first_name,p.last_name,p.email,p.phone,i.email identity_email FROM '.table($config,'guardians').' g LEFT JOIN '.table($config,'people').' p ON p.id=g.person_id AND p.tenant_id=g.tenant_id LEFT JOIN '.table($config,'identities').' i ON i.id=g.identity_id WHERE g.tenant_id=? AND g.student_id=? ORDER BY g.status,g.is_primary DESC,p.last_name,p.first_name',[$tenant,$studentId]);
                    $enrollments=fetch_all($pdo,'SELECT e.*,c.name class_name,y.label year_label FROM '.table($config,'enrollments').' e LEFT JOIN '.table($config,'classes').' c ON c.id=e.class_id AND c.tenant_id=e.tenant_id LEFT JOIN '.table($config,'academic_years').' y ON y.id=e.academic_year_id AND y.tenant_id=e.tenant_id WHERE e.tenant_id=? AND e.student_id=? ORDER BY e.valid_from DESC,e.id DESC',[$tenant,$studentId]);
                    $history=fetch_all($pdo,'SELECT h.*,i.name actor_name FROM '.table($config,'entity_history').' h LEFT JOIN '.table($config,'identities').' i ON i.id=h.actor_id WHERE h.tenant_id=? AND h.entity_type=\'student\' AND h.entity_id=? ORDER BY h.created_at DESC LIMIT 30',[$tenant,$studentId]);
                    $body.='<section class="section detail-card"><div class="section-heading"><div><h2>Scheda '.h($student['first_name'].' '.$student['last_name']).'</h2><p>'.h(trim(($student['class_name']??'Senza classe').' · '.($student['code']??''))).'</p></div>'.status_badge($student['status']).'</div>';
                    if(can_manage($context)){
                        $body.='<form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="update_student"><input type="hidden" name="student_id" value="'.(int)$student['id'].'">'
                            .'<label>Nome<input name="first_name" value="'.h($student['first_name']).'" required></label><label>Cognome<input name="last_name" value="'.h($student['last_name']).'" required></label>'
                            .'<label>Data di nascita<input name="birth_date" type="date" value="'.h($student['birth_date']).'"></label><label>Luogo di nascita<input name="birth_place" value="'.h($student['birth_place']).'"></label>'
                            .'<label>Codice studente<input name="code" value="'.h($student['code']).'"></label><label>Stato<select name="status"><option value="active"'.($student['status']==='active'?' selected':'').'>Attivo</option><option value="suspended"'.($student['status']==='suspended'?' selected':'').'>Sospeso</option><option value="transferred"'.($student['status']==='transferred'?' selected':'').'>Trasferito</option><option value="withdrawn"'.($student['status']==='withdrawn'?' selected':'').'>Ritirato</option><option value="archived"'.($student['status']==='archived'?' selected':'').'>Archiviato</option></select></label></div>'
                            .'<div class="actions"><span></span><button class="btn primary">Salva scheda</button></div></form>';
                        $body.='<h3>Trasferimento / nuova iscrizione</h3><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="transfer_student"><input type="hidden" name="student_id" value="'.(int)$student['id'].'"><label>Nuova classe<select name="class_id" required>'.select_options($classes,'id','label',null,'Seleziona').'</select></label><label>Decorrenza<input name="valid_from" type="date" value="'.date('Y-m-d').'" required></label><label>Tipo<select name="enrollment_type"><option value="transfer">Trasferimento interno</option><option value="ordinary">Iscrizione ordinaria</option><option value="promotion">Promozione</option><option value="return">Rientro</option></select></label></div><div class="actions"><span class="muted">La precedente iscrizione viene chiusa, non cancellata.</span><button class="btn secondary">Registra trasferimento</button></div></form>';
                    }
                    $body.='<h3>Famiglia, tutori e deleghe</h3><div class="table-wrap"><table><thead><tr><th scope="col">Persona</th><th scope="col">Relazione</th><th scope="col">Permessi</th><th scope="col">Validità</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';
                    foreach($guardians as $g){
                        $perms=[];if($g['parental_responsibility'])$perms[]='Responsabilità';if($g['can_pickup'])$perms[]='Ritiro';if($g['can_view_grades'])$perms[]='Valutazioni';if($g['can_receive_communications'])$perms[]='Comunicazioni';
                        $body.='<tr><td><strong>'.h(trim(($g['first_name']??'').' '.($g['last_name']??''))?:'Delegato').'</strong><br><span class="muted">'.h($g['email']?:($g['identity_email']??'')).'</span></td><td>'.h($g['relation']).'</td><td>'.h(implode(', ',$perms)?:'—').'</td><td>'.h(trim(($g['valid_from']??'').' – '.($g['valid_to']??''))?:'—').'</td><td>'.status_badge($g['status']).'</td><td>';
                        if(can_manage($context))$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="update_guardian_status"><input type="hidden" name="guardian_id" value="'.(int)$g['id'].'"><input type="hidden" name="student_id" value="'.(int)$student['id'].'"><label>Stato<select name="status"><option value="active"'.($g['status']==='active'?' selected':'').'>Attiva</option><option value="suspended"'.($g['status']==='suspended'?' selected':'').'>Sospesa</option><option value="archived"'.($g['status']==='archived'?' selected':'').'>Archiviata</option></select></label><button class="btn secondary">Salva</button></form>';
                        $body.='</td></tr>';
                    }
                    $body.='</tbody></table></div>';
                    if(can_manage($context)){
                        $body.='<h3>Collega genitore, tutore o delegato</h3><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="link_guardian"><input type="hidden" name="student_id" value="'.(int)$student['id'].'">'
                            .'<label>Nome<input name="first_name" required></label><label>Cognome<input name="last_name" required></label><label>Email per invito<input name="email" type="email" placeholder="Facoltativa per delegato senza account"></label><label>Telefono<input name="phone" type="tel"></label>'
                            .'<label>Relazione<input name="relation" value="Genitore" required></label><label>Tipo<select name="relation_type"><option value="parent">Genitore</option><option value="guardian">Tutore</option><option value="delegate">Delegato</option><option value="emergency">Contatto emergenza</option><option value="other">Altro</option></select></label>'
                            .'<label>Dal<input name="valid_from" type="date"></label><label>Al<input name="valid_to" type="date"></label>'
                            .'<label class="checkbox"><input type="checkbox" name="is_primary" value="1"> Referente principale</label><label class="checkbox"><input type="checkbox" name="parental_responsibility" value="1" checked> Responsabilità genitoriale</label>'
                            .'<label class="checkbox"><input type="checkbox" name="can_pickup" value="1"> Può ritirare</label><label class="checkbox"><input type="checkbox" name="can_view_grades" value="1" checked> Vede valutazioni</label>'
                            .'<label class="checkbox"><input type="checkbox" name="can_receive_communications" value="1" checked> Riceve comunicazioni</label><label>Priorità emergenza<input name="emergency_priority" type="number" min="1" max="20"></label></div>'
                            .'<div class="actions"><span class="muted">Con email viene creato un invito; senza email resta solo anagrafica/delega.</span><button class="btn primary">Collega relazione</button></div></form>';
                    }
                    $body.='<h3>Storico iscrizioni</h3><div class="table-wrap"><table><thead><tr><th scope="col">Classe</th><th scope="col">Anno</th><th scope="col">Tipo</th><th scope="col">Periodo</th><th scope="col">Stato</th></tr></thead><tbody>';
                    foreach($enrollments as $e)$body.='<tr><td>'.h($e['class_name']?:'—').'</td><td>'.h($e['year_label']?:'—').'</td><td>'.h($e['enrollment_type']).'</td><td>'.h($e['valid_from'].' – '.($e['valid_to']?:'in corso')).'</td><td>'.status_badge($e['status']).'</td></tr>';
                    $body.='</tbody></table></div><h3>Attività</h3>';
                    if(!$history)$body.='<p class="muted">Nessuna attività registrata.</p>';
                    foreach($history as $h)$body.='<div class="row"><div><strong>'.h($h['event']).'</strong><br><span class="muted">'.h($h['created_at'].' · '.($h['actor_name']?:'Sistema')).'</span></div><span class="pill">'.h($h['details']?:'').'</span></div>';
                    $body.='</section>';
                }
            }
        }
        return $body;
    }
    if($view==='guardians'){
        $where='p.tenant_id=? AND p.person_type IN (\'guardian\',\'other\')';$params=[$tenant];
        if($q!==''){$where.=' AND (p.search_name LIKE ? OR LOWER(p.email) LIKE ?)';$like='%'.$q.'%';array_push($params,$like,$like);}
        $total=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'people').' p WHERE '.$where,$params)['c']??0);
        $rows=fetch_all($pdo,'SELECT p.*,COUNT(DISTINCT g.student_id) children FROM '.table($config,'people').' p LEFT JOIN '.table($config,'guardians').' g ON g.person_id=p.id AND g.tenant_id=p.tenant_id AND g.status=\'active\' WHERE '.$where.' GROUP BY p.id ORDER BY p.last_name,p.first_name LIMIT '.$perPage.' OFFSET '.$offset,$params);
        $body.='<section class="section"><h2>Famiglie e tutori</h2>'.filter_toolbar('people','Cerca cognome, nome o email',['view'=>'guardians']).'<button class="btn secondary">Cerca</button><a class="btn ghost" href="?page=people&view=guardians">Azzera</a></form><div class="table-wrap"><table><thead><tr><th scope="col">Persona</th><th scope="col">Contatti</th><th scope="col">Studenti collegati</th><th scope="col">Account</th><th scope="col">Stato</th><th scope="col">Scheda</th></tr></thead><tbody>';
        foreach($rows as $r)$body.='<tr><td><strong>'.h($r['first_name'].' '.$r['last_name']).'</strong></td><td>'.h(trim(($r['email']??'').' '.($r['phone']??''))?:'—').'</td><td>'.(int)$r['children'].'</td><td>'.(!empty($r['identity_id'])?'<span class="badge">Collegato</span>':'<span class="pill">Solo anagrafica</span>').'</td><td>'.status_badge($r['status']).'</td><td><a class="btn secondary" href="?page=people&view=guardians&person_id='.(int)$r['id'].'">Apri</a></td></tr>';
        $body.='</tbody></table></div>'.pagination_html('people',$total,$page,$perPage,['view'=>'guardians','q'=>(string)($_GET['q']??'')]).'</section>';
    } elseif($view==='staff'){
        $where='m.tenant_id=? AND m.role IN (\'admin\',\'secretary\',\'teacher\')';$params=[$tenant];
        $role=(string)($_GET['role']??'');if($role!==''){$where.=' AND m.role=?';$params[]=$role;}
        if($q!==''){$where.=' AND (LOWER(i.name) LIKE ? OR LOWER(i.email) LIKE ?)';$like='%'.$q.'%';array_push($params,$like,$like);}
        $total=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'memberships').' m JOIN '.table($config,'identities').' i ON i.id=m.identity_id WHERE '.$where,$params)['c']??0);
        $rows=fetch_all($pdo,'SELECT m.*,i.name,i.email,i.status identity_status,cp.name campus_name,p.id person_id FROM '.table($config,'memberships').' m JOIN '.table($config,'identities').' i ON i.id=m.identity_id LEFT JOIN '.table($config,'campuses').' cp ON cp.id=m.campus_id AND cp.tenant_id=m.tenant_id LEFT JOIN '.table($config,'people').' p ON p.tenant_id=m.tenant_id AND p.identity_id=i.id WHERE '.$where.' ORDER BY i.name,m.role LIMIT '.$perPage.' OFFSET '.$offset,$params);
        $body.='<section class="section"><h2>Docenti e personale</h2>'.filter_toolbar('people','Cerca nome o email',['view'=>'staff']).'<label>Ruolo<select name="role"><option value="">Tutti</option><option value="admin"'.($role==='admin'?' selected':'').'>Amministratore</option><option value="secretary"'.($role==='secretary'?' selected':'').'>Segreteria</option><option value="teacher"'.($role==='teacher'?' selected':'').'>Docente</option></select></label><button class="btn secondary">Filtra</button></form><div class="table-wrap"><table><thead><tr><th scope="col">Persona</th><th scope="col">Ruolo</th><th scope="col">Ambito</th><th scope="col">Validità</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';
        foreach($rows as $r){
            $body.='<tr><td><strong>'.h($r['name']).'</strong><br><span class="muted">'.h($r['email']).'</span></td><td><span class="pill">'.h(role_label($r['role'])).'</span></td><td>'.h($r['campus_name']?:'Tutta la scuola').'</td><td>'.h(trim(($r['valid_from']??'').' – '.($r['valid_to']??''))?:'—').'</td><td>'.status_badge($r['status']).'</td><td>';
            if(can_manage($context))$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="update_membership_status"><input type="hidden" name="confirm_sensitive" value="1"><input type="hidden" name="membership_id" value="'.(int)$r['id'].'"><label>Stato<select name="status"><option value="active"'.($r['status']==='active'?' selected':'').'>Attivo</option><option value="suspended"'.($r['status']==='suspended'?' selected':'').'>Sospeso</option><option value="archived"'.($r['status']==='archived'?' selected':'').'>Archiviato</option></select></label><button class="btn secondary">Salva</button></form>';
            $body.='</td></tr>';
        }
        $body.='</tbody></table></div>'.pagination_html('people',$total,$page,$perPage,['view'=>'staff','q'=>(string)($_GET['q']??''),'role'=>$role]).'</section>';
    } else {
        if(can_manage($context)){
            $body.='<section class="section"><h2>Invita utente</h2><p class="muted">La persona sceglie la propria password dal link monouso. La segreteria non conosce né imposta password temporanee.</p><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_user">'
                .'<label>Nome<input name="first_name" required></label><label>Cognome<input name="last_name" required></label><label>Email<input name="email" type="email" required></label>'
                .'<label>Ruolo<select name="role"><option value="teacher">Docente</option><option value="secretary">Segreteria</option><option value="parent">Genitore/tutore</option><option value="student">Studente</option><option value="admin">Amministratore</option></select></label>'
                .'<label>Ambito plesso<select name="campus_id">'.select_options($campuses,'id','name',null,'Tutta la scuola').'</select></label>'
                .'<label>Dal<input name="valid_from" type="date"></label><label>Al<input name="valid_to" type="date"></label></div>'
                .'<div class="actions"><span></span><button class="btn primary">Crea invito</button></div></form></section>';
        }
        $invites=fetch_all($pdo,'SELECT inv.*,cp.name campus_name FROM '.table($config,'invitations').' inv LEFT JOIN '.table($config,'campuses').' cp ON cp.id=inv.campus_id AND cp.tenant_id=inv.tenant_id WHERE inv.tenant_id=? ORDER BY inv.created_at DESC LIMIT 100',[$tenant]);
        $body.='<section class="section"><h2>Inviti</h2><div class="table-wrap"><table><thead><tr><th scope="col">Email</th><th scope="col">Ruolo</th><th scope="col">Ambito</th><th scope="col">Scadenza</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';
        foreach($invites as $inv){
            $expired=$inv['status']==='pending' && strtotime($inv['expires_at'])<time();
            $body.='<tr><td>'.h($inv['email']).'</td><td>'.h(role_label($inv['role'])).'</td><td>'.h($inv['campus_name']?:'Tutta la scuola').'</td><td>'.h(date('d/m/Y H:i',strtotime($inv['expires_at']))).'</td><td>'.status_badge($expired?'expired':$inv['status']).'</td><td>';
            if(can_manage($context)&&$inv['status']==='pending')$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="invitation_id" value="'.(int)$inv['id'].'"><button class="btn secondary" name="action" value="resend_invite">Nuovo link</button><button class="btn danger" name="action" value="revoke_invite">Revoca</button></form>';
            $body.='</td></tr>';
        }
        $body.='</tbody></table></div></section>';
    }
    $personId=(int)($_GET['person_id']??0);
    if($personId && can_manage($context)){
        $person=fetch_one($pdo,'SELECT p.*,i.email identity_email FROM '.table($config,'people').' p LEFT JOIN '.table($config,'identities').' i ON i.id=p.identity_id WHERE p.id=? AND p.tenant_id=?',[$personId,$tenant]);
        if($person){
            $children=fetch_all($pdo,'SELECT g.*,s.first_name,s.last_name,s.id student_id,c.name class_name FROM '.table($config,'guardians').' g JOIN '.table($config,'students').' s ON s.id=g.student_id AND s.tenant_id=g.tenant_id LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id WHERE g.tenant_id=? AND g.person_id=? ORDER BY g.status,s.last_name,s.first_name',[$tenant,$personId]);
            $membershipsPerson=!empty($person['identity_id'])?fetch_all($pdo,'SELECT m.*,cp.name campus_name FROM '.table($config,'memberships').' m LEFT JOIN '.table($config,'campuses').' cp ON cp.id=m.campus_id AND cp.tenant_id=m.tenant_id WHERE m.tenant_id=? AND m.identity_id=? ORDER BY m.role',[$tenant,(int)$person['identity_id']]):[];
            $body.='<section class="section detail-card"><div class="section-heading"><div><h2>Scheda '.h($person['first_name'].' '.$person['last_name']).'</h2><p>'.h(trim(($person['email']??'').' '.($person['phone']??''))).'</p></div>'.status_badge($person['status']).'</div>'
                .'<form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="update_person"><input type="hidden" name="person_id" value="'.(int)$person['id'].'">'
                .'<label>Nome<input name="first_name" value="'.h($person['first_name']).'" required></label><label>Cognome<input name="last_name" value="'.h($person['last_name']).'" required></label>'
                .'<label>Email<input name="email" type="email" value="'.h($person['email']).'"></label><label>Telefono<input name="phone" type="tel" value="'.h($person['phone']).'"></label>'
                .'<label>Data di nascita<input name="birth_date" type="date" value="'.h($person['birth_date']).'"></label><label>Luogo di nascita<input name="birth_place" value="'.h($person['birth_place']).'"></label>'
                .'<label>Indirizzo<input name="address" value="'.h($person['address']).'"></label><label>Città<input name="city" value="'.h($person['city']).'"></label><label>CAP<input name="postal_code" value="'.h($person['postal_code']).'"></label>'
                .'<label>Stato<select name="status"><option value="active"'.($person['status']==='active'?' selected':'').'>Attiva</option><option value="suspended"'.($person['status']==='suspended'?' selected':'').'>Sospesa</option><option value="archived"'.($person['status']==='archived'?' selected':'').'>Archiviata</option></select></label></div>'
                .'<div class="actions"><span></span><button class="btn primary">Salva scheda</button></div></form>';
            $body.='<h3>Studenti collegati in questa scuola</h3>';
            if(!$children)$body.='<p class="muted">Nessuna relazione attiva o storica.</p>';
            foreach($children as $child)$body.='<div class="row"><div><strong>'.h($child['first_name'].' '.$child['last_name']).'</strong><br><span class="muted">'.h(trim(($child['relation']??'').' · '.($child['class_name']??''))).'</span></div><a class="btn secondary" href="?page=people&view=students&student_id='.(int)$child['student_id'].'">Scheda studente</a></div>';
            $body.='<h3>Ruoli in questa scuola</h3>';
            if(!$membershipsPerson)$body.='<p class="muted">Nessun account/ruolo collegato.</p>';
            foreach($membershipsPerson as $m)$body.='<div class="row"><div><strong>'.h(role_label($m['role'])).'</strong><br><span class="muted">'.h($m['campus_name']?:'Tutta la scuola').'</span></div>'.status_badge($m['status']).'</div>';
            $body.='</section>';
        }
    }
    return $body;
}

function visible_student_ids(PDO $pdo, array $config, array $user, array $context): ?array {
    $tenant=(int)$context['tenant_id'];
    if (can_manage($context)) return null;
    if (is_teacher($context)) {
        $rows=fetch_all($pdo,'SELECT DISTINCT s.id FROM '.table($config,'students').' s JOIN '.table($config,'assignments').' a ON a.tenant_id=s.tenant_id AND a.class_id=s.class_id WHERE s.tenant_id=? AND s.status=\'active\' AND a.identity_id=? AND a.status=\'active\' AND (a.valid_from IS NULL OR a.valid_from<=CURDATE()) AND (a.valid_to IS NULL OR a.valid_to>=CURDATE())',[$tenant,(int)$user['id']]);
        return array_map(fn($r)=>(int)$r['id'],$rows);
    }
    if (is_parent($context)) {
        $rows=fetch_all($pdo,'SELECT student_id FROM '.table($config,'guardians').' WHERE tenant_id=? AND identity_id=? AND status=\'active\' AND (valid_from IS NULL OR valid_from<=CURDATE()) AND (valid_to IS NULL OR valid_to>=CURDATE())',[$tenant,(int)$user['id']]);
        return array_map(fn($r)=>(int)$r['student_id'],$rows);
    }
    if (is_student($context)) {
        $rows=fetch_all($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND identity_id=? AND status=\'active\'',[$tenant,(int)$user['id']]);
        return array_map(fn($r)=>(int)$r['id'],$rows);
    }
    return [];
}

function visible_class_ids(PDO $pdo, array $config, array $user, array $context): ?array {
    if (can_manage($context)) return null;
    $tenant=(int)$context['tenant_id'];
    if (is_teacher($context)) {
        $rows=fetch_all($pdo,'SELECT DISTINCT class_id FROM '.table($config,'assignments').' WHERE tenant_id=? AND identity_id=? AND status=\'active\' AND (valid_from IS NULL OR valid_from<=CURDATE()) AND (valid_to IS NULL OR valid_to>=CURDATE())',[$tenant,(int)$user['id']]);
        return array_map(fn($r)=>(int)$r['class_id'],$rows);
    }
    $ids=visible_student_ids($pdo,$config,$user,$context) ?? [];
    if (!$ids) return [];
    $rows=fetch_all($pdo,'SELECT DISTINCT class_id FROM '.table($config,'students').' WHERE tenant_id=? AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')',array_merge([$tenant],$ids));
    return array_values(array_filter(array_map(fn($r)=>(int)$r['class_id'],$rows)));
}

function lessons_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $classes=fetch_all($pdo,'SELECT * FROM '.table($config,'classes').' WHERE tenant_id=? ORDER BY name',[$tenant]);
    $subjects=fetch_all($pdo,'SELECT * FROM '.table($config,'subjects').' WHERE tenant_id=? ORDER BY name',[$tenant]);
    $teachers=fetch_all($pdo,'SELECT i.id,i.name FROM '.table($config,'memberships').' m JOIN '.table($config,'identities').' i ON i.id=m.identity_id WHERE m.tenant_id=? AND m.role="teacher" ORDER BY i.name',[$tenant]);
    $lessons=fetch_all($pdo,'SELECT l.*,c.name class_name,s.name subject_name,i.name teacher_name FROM '.table($config,'lessons').' l JOIN '.table($config,'classes').' c ON c.id=l.class_id AND c.tenant_id=l.tenant_id JOIN '.table($config,'subjects').' s ON s.id=l.subject_id AND s.tenant_id=l.tenant_id JOIN '.table($config,'identities').' i ON i.id=l.teacher_id WHERE l.tenant_id=? ORDER BY l.lesson_date DESC,l.starts_at DESC LIMIT 50',[$tenant]);
    $visibleClasses=visible_class_ids($pdo,$config,$user,$context);
    if($visibleClasses!==null)$lessons=array_values(array_filter($lessons,fn($l)=>in_array((int)$l['class_id'],$visibleClasses,true)));
    $body=page_header($context,'Registro elettronico');
    if (can_manage($context) || is_teacher($context)) {
        $co='';foreach($classes as $c)$co.='<option value="'.(int)$c['id'].'">'.h($c['name']).'</option>';
        $so='';foreach($subjects as $s)$so.='<option value="'.(int)$s['id'].'">'.h($s['name']).'</option>';
        $to='';foreach($teachers as $t)$to.='<option value="'.(int)$t['id'].'"'.((int)$t['id']===(int)$user['id']?' selected':'').'>'.h($t['name']).'</option>';
        $body.='<section class="section"><h2>Nuova lezione</h2><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_lesson">'
            .'<label>Classe<select name="class_id">'.$co.'</select></label><label>Materia<select name="subject_id">'.$so.'</select></label>'
            .'<label>Docente<select name="teacher_id">'.$to.'</select></label><label>Data<input name="lesson_date" type="date" value="'.date('Y-m-d').'" required></label>'
            .'<label>Inizio<input name="starts_at" type="time" value="09:00" required></label><label>Fine<input name="ends_at" type="time" value="10:00" required></label>'
            .'<label class="full">Argomento<input name="topic"></label><label class="full">Compiti<textarea name="homework"></textarea></label></div>'
            .'<div class="actions"><span></span><button class="btn primary">Crea lezione</button></div></form></section>';
    }
    $selectedId=(int)($_GET['lesson'] ?? ($lessons[0]['id'] ?? 0));
    $body.='<section class="section"><div class="section-heading"><div><h2>Lezioni</h2><p>Seleziona una lezione per aprire appello e firma.</p></div></div><div class="lesson-list">';
    foreach($lessons as $l){
        $body.='<article class="lesson-row'.((int)$l['id']===$selectedId?' is-selected':'').'"><div><strong>'.h(date('d/m/Y',strtotime($l['lesson_date'])).' · '.substr($l['starts_at'],0,5).' · '.$l['subject_name']).'</strong><br><span class="muted">'
            .h($l['class_name'].' · '.$l['teacher_name']).($l['topic']?' · '.h($l['topic']):'').'</span>'
            .($l['homework']?'<br>Compiti: '.h($l['homework']):'').'</div><a class="btn secondary" href="?page=lessons&lesson='.(int)$l['id'].'">Apri registro</a></article>';
    }
    if(!$lessons)$body.=empty_state('Nessuna lezione', 'Crea la prima lezione per iniziare il registro.');
    $body.='</div></section>';
    $lesson=null;foreach($lessons as $l)if((int)$l['id']===$selectedId)$lesson=$l;
    if($lesson){
        $students=fetch_all($pdo,'SELECT s.*,a.status,a.note FROM '.table($config,'students').' s LEFT JOIN '.table($config,'attendance').' a ON a.student_id=s.id AND a.lesson_id=? AND a.tenant_id=s.tenant_id WHERE s.tenant_id=? AND s.class_id=? ORDER BY s.last_name,s.first_name',[(int)$lesson['id'],$tenant,(int)$lesson['class_id']]);
        $visible=visible_student_ids($pdo,$config,$user,$context);
        if($visible!==null)$students=array_values(array_filter($students,fn($s)=>in_array((int)$s['id'],$visible,true)));
        $body.='<section class="section"><h2>Appello · '.h($lesson['class_name'].' · '.$lesson['subject_name']).'</h2>';
        if(can_manage($context)||is_teacher($context)){
            $body.='<form method="post">'.csrf_field().'<input type="hidden" name="action" value="save_register"><input type="hidden" name="lesson_id" value="'.(int)$lesson['id'].'">'
                .'<div class="form"><label class="full">Argomento svolto<input name="topic" value="'.h($lesson['topic']).'"></label><label class="full">Compiti<textarea name="homework">'.h($lesson['homework']).'</textarea></label><label class="full">Note<textarea name="notes">'.h($lesson['notes']).'</textarea></label></div>'
                .'<div class="table-wrap"><table class="attendance-table"><thead><tr><th scope="col">Studente</th><th scope="col">Presenza</th><th scope="col">Nota</th></tr></thead><tbody>';
            foreach($students as $s){
                $status=$s['status']?:'present';
                $options='';
                foreach(['present'=>'Presente','absent'=>'Assente','late'=>'Ritardo','early_exit'=>'Uscita'] as $value=>$label){
                    $options.='<label><input type="radio" name="attendance['.(int)$s['id'].']" value="'.$value.'"'.($status===$value?' checked':'').'><span>'.h($label).'</span></label>';
                }
                $body.='<tr data-attendance="'.h($status).'"><td><strong>'.h($s['first_name'].' '.$s['last_name']).'</strong></td>'
                    .'<td><div class="attendance-options" role="radiogroup" aria-label="Presenza di '.h($s['first_name'].' '.$s['last_name']).'">'.$options.'</div></td>'
                    .'<td><label class="sr-only" for="attendance-note-'.(int)$s['id'].'">Nota per '.h($s['first_name'].' '.$s['last_name']).'</label><input id="attendance-note-'.(int)$s['id'].'" name="attendance_note['.(int)$s['id'].']" value="'.h($s['note']).'"></td></tr>';
            }
            $body.='</tbody>';
            $body.='</tbody></table></div><div class="actions"><span class="muted">Il salvataggio firma la lezione e aggiorna l’audit.</span><button class="btn primary">Salva registro</button></div></form>';
        } else {
            $body.='<div class="table-wrap"><table><thead><tr><th scope="col">Studente</th><th scope="col">Presenza</th><th scope="col">Nota</th></tr></thead><tbody>';
            foreach($students as $s)$body.='<tr><td>'.h($s['first_name'].' '.$s['last_name']).'</td><td>'.h($s['status']?:'Non registrato').'</td><td>'.h($s['note']).'</td></tr>';
            $body.='</tbody></table></div>';
        }
        $body.='</section>';
    }
    return $body;
}

function grades_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $students=fetch_all($pdo,'SELECT s.*,c.name class_name FROM '.table($config,'students').' s LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id WHERE s.tenant_id=? ORDER BY s.last_name,s.first_name',[$tenant]);
    $visible=visible_student_ids($pdo,$config,$user,$context);
    if($visible!==null)$students=array_values(array_filter($students,fn($s)=>in_array((int)$s['id'],$visible,true)));
    $subjects=fetch_all($pdo,'SELECT * FROM '.table($config,'subjects').' WHERE tenant_id=? ORDER BY name',[$tenant]);
    $gradesView=(string)($_GET['view']??'valutazioni');if(!in_array($gradesView,['valutazioni','scrutini'],true))$gradesView='valutazioni';$body=page_header($context,'Valutazioni e scrutini','Area: '.($gradesView==='scrutini'?'Scrutini e pagelle':'Valutazioni')).tabs_html('grades',$gradesView,['valutazioni'=>'Valutazioni','scrutini'=>'Scrutini e pagelle']);
    if(can_manage($context)||is_teacher($context)){
        $so='';foreach($students as $s)$so.='<option value="'.(int)$s['id'].'">'.h($s['first_name'].' '.$s['last_name'].' · '.$s['class_name']).'</option>';
        $sub='';foreach($subjects as $s)$sub.='<option value="'.(int)$s['id'].'">'.h($s['name']).'</option>';
        $body.='<section class="section" data-area="valutazioni"><h2>Nuova valutazione</h2><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_grade">'
            .'<label>Studente<select name="student_id">'.$so.'</select></label><label>Materia<select name="subject_id">'.$sub.'</select></label>'
            .'<label>Data<input name="grade_date" type="date" value="'.date('Y-m-d').'"></label><label>Voto / giudizio<input name="value" placeholder="8 oppure Ottimo" required></label>'
            .'<label class="full">Descrizione<input name="description"></label><label class="checkbox full"><input type="checkbox" name="published" value="1" checked> Pubblica subito a studente e famiglia</label></div>'
            .'<div class="actions"><span></span><button class="btn primary">Registra valutazione</button></div></form></section>';
    }
    $sql='SELECT g.*,s.first_name,s.last_name,sub.name subject_name FROM '.table($config,'grades').' g JOIN '.table($config,'students').' s ON s.id=g.student_id AND s.tenant_id=g.tenant_id JOIN '.table($config,'subjects').' sub ON sub.id=g.subject_id AND sub.tenant_id=g.tenant_id WHERE g.tenant_id=?';
    $params=[$tenant];
    if($visible!==null){ if(!$visible)$visible=[0]; $sql.=' AND g.student_id IN ('.implode(',',array_fill(0,count($visible),'?')).')'; if(is_parent($context)||is_student($context))$sql.=' AND g.published=1'; $params=array_merge($params,$visible); }
    $sql.=' ORDER BY g.grade_date DESC,g.id DESC LIMIT 100';
    $grades=fetch_all($pdo,$sql,$params);
    $body.='<section class="section" data-area="valutazioni"><h2>Valutazioni registrate</h2><div class="table-wrap"><table><thead><tr><th scope="col">Data</th><th scope="col">Studente</th><th scope="col">Materia</th><th scope="col">Valutazione</th><th scope="col">Descrizione</th></tr></thead><tbody>';
    foreach($grades as $g)$body.='<tr><td>'.h(date('d/m/Y',strtotime($g['grade_date']))).'</td><td><strong>'.h($g['first_name'].' '.$g['last_name']).'</strong></td><td>'.h($g['subject_name']).'</td><td><span class="pill">'.h($g['value']).'</span></td><td>'.h($g['description']).'</td></tr>';
    $body.='</tbody></table></div></section>';
    // Scrutini e pagelle
    $periods=fetch_all($pdo,'SELECT * FROM '.table($config,'assessment_periods').' WHERE tenant_id=? ORDER BY ends_on DESC',[$tenant]);
    $classes=fetch_all($pdo,'SELECT * FROM '.table($config,'classes').' WHERE tenant_id=? AND status="active" ORDER BY name',[$tenant]);
    $body.='<section class="section" id="scrutini" data-area="scrutini"><h2>Scrutini e pagelle</h2><p class="muted">Periodi di valutazione, proposte dalle valutazioni pubblicate, revisione collegiale, approvazione e pubblicazione controllata a studente e famiglia.</p>';
    if(can_manage($context)){
        $body.='<form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_assessment_period"><label>Nome periodo<input name="name" placeholder="Primo quadrimestre" required></label><label>Tipo<select name="period_type"><option value="quadrimestre">Quadrimestre</option><option value="trimestre">Trimestre</option><option value="finale">Finale</option><option value="intermedio">Intermedio</option></select></label><label>Dal<input type="date" name="starts_on" required></label><label>Al<input type="date" name="ends_on" required></label></div><div class="actions"><span></span><button class="btn secondary">Crea periodo</button></div></form>';
        if($periods&&$classes){$po='';foreach($periods as $x)$po.='<option value="'.(int)$x['id'].'">'.h($x['name'].' · '.$x['status']).'</option>';$co='';foreach($classes as $x)$co.='<option value="'.(int)$x['id'].'">'.h($x['name']).'</option>';
        $body.='<form method="post" class="inline-form mt-3">'.csrf_field().'<input type="hidden" name="action" value="generate_report_cards"><label>Periodo<select name="period_id">'.$po.'</select></label><label>Classe<select name="class_id">'.$co.'</select></label><button class="btn primary">Genera bozze pagelle</button></form>';}
    }
    $cards=fetch_all($pdo,'SELECT rc.*,p.name period_name,s.first_name,s.last_name,c.name class_name FROM '.table($config,'report_cards').' rc JOIN '.table($config,'assessment_periods').' p ON p.id=rc.period_id AND p.tenant_id=rc.tenant_id JOIN '.table($config,'students').' s ON s.id=rc.student_id AND s.tenant_id=rc.tenant_id LEFT JOIN '.table($config,'classes').' c ON c.id=rc.class_id AND c.tenant_id=rc.tenant_id WHERE rc.tenant_id=? ORDER BY p.ends_on DESC,s.last_name,s.first_name',[$tenant]);
    if($visible!==null)$cards=array_values(array_filter($cards,fn($x)=>in_array((int)$x['student_id'],$visible,true)&&(can_manage($context)||is_teacher($context)||$x['status']==='published')));
    if(!$cards)$body.=empty_state('Nessuna pagella','Crea un periodo e genera le bozze per una classe.');
    foreach($cards as $card){
        $items=fetch_all($pdo,'SELECT i.*,sub.name subject_name FROM '.table($config,'report_card_items').' i JOIN '.table($config,'subjects').' sub ON sub.id=i.subject_id AND sub.tenant_id=i.tenant_id WHERE i.tenant_id=? AND i.report_card_id=? ORDER BY sub.name',[$tenant,(int)$card['id']]);
        $body.='<article class="school-card"><div class="school-head"><div><h3>'.h($card['first_name'].' '.$card['last_name']).'</h3><span class="muted">'.h($card['period_name'].' · '.($card['class_name']??'')).'</span></div><span class="pill">'.h(['draft'=>'Bozza','approved'=>'Approvata','published'=>'Pubblicata'][$card['status']]??$card['status']).'</span></div>';
        if(can_manage($context)||is_teacher($context)){
            $body.='<form method="post">'.csrf_field().'<input type="hidden" name="action" value="save_report_card"><input type="hidden" name="report_card_id" value="'.(int)$card['id'].'"><div class="table-wrap"><table><thead><tr><th>Materia</th><th>Proposta</th><th>Valutazione finale</th><th>Competenze / note</th></tr></thead><tbody>';
            foreach($items as $it)$body.='<tr><td>'.h($it['subject_name']).'</td><td>'.h($it['proposed_value']?:'—').'</td><td><input name="final_value['.(int)$it['id'].']" value="'.h($it['final_value']?:$it['proposed_value']).'" aria-label="Valutazione finale '.h($it['subject_name']).'"></td><td><input name="competency['.(int)$it['id'].']" value="'.h($it['competency']).'" aria-label="Competenze '.h($it['subject_name']).'"></td></tr>';
            $body.='</tbody></table></div><div class="form mt-3"><label>Esito<input name="outcome" value="'.h($card['outcome']).'" placeholder="Ammesso / Non ammesso / Sospensione giudizio"></label><label>Comportamento<input name="behavior" value="'.h($card['behavior']).'"></label><label>Assenze<input type="number" min="0" name="absences" value="'.(int)$card['absences'].'"></label><label class="full">Giudizio globale<textarea name="general_judgment" rows="2">'.h($card['general_judgment']).'</textarea></label></div><div class="actions"><span class="muted">Pubblicazione solo dopo approvazione.</span><span class="action-row"><button class="btn secondary" name="report_action" value="draft">Salva bozza</button><button class="btn secondary" name="report_action" value="approved">Approva</button><button class="btn primary" name="report_action" value="published">Pubblica pagella</button></span></div></form>';
        }else{
            $body.='<div class="table-wrap"><table><thead><tr><th>Materia</th><th>Valutazione</th><th>Competenze</th></tr></thead><tbody>';
            foreach($items as $it)$body.='<tr><td>'.h($it['subject_name']).'</td><td><strong>'.h($it['final_value']?:$it['proposed_value']).'</strong></td><td>'.h($it['competency']).'</td></tr>';
            $body.='</tbody></table></div><p><strong>Esito:</strong> '.h($card['outcome']?:'—').' · <strong>Comportamento:</strong> '.h($card['behavior']?:'—').' · <strong>Assenze:</strong> '.(int)$card['absences'].'</p>'.($card['general_judgment']?'<p>'.nl2br(h($card['general_judgment'])).'</p>':'');
        }
        $body.='</article>';
    }
    return '<div class="area-view area-'.$gradesView.'">'.$body.'</section></div>';
}

function communications_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $classes=fetch_all($pdo,'SELECT * FROM '.table($config,'classes').' WHERE tenant_id=? ORDER BY name',[$tenant]);
    $body=page_header($context,'Comunicazioni');
    if(can_manage($context)||is_teacher($context)){
        $options='<option value="">Tutta la scuola</option>';foreach($classes as $c)$options.='<option value="'.(int)$c['id'].'">'.h($c['name']).'</option>';
        $body.='<section class="section"><h2>Nuova comunicazione</h2><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_communication">'
            .'<label>Destinatari<select name="class_id">'.$options.'</select></label><label>Titolo<input name="title" required></label><label class="full">Messaggio<textarea name="body" required></textarea></label></div>'
            .'<div class="actions"><span></span><button class="btn primary">Pubblica</button></div></form></section>';
    }
    $comms=fetch_all($pdo,'SELECT c.*,i.name author_name,cl.name class_name,EXISTS(SELECT 1 FROM '.table($config,'communication_reads').' r WHERE r.communication_id=c.id AND r.identity_id=?) is_read FROM '.table($config,'communications').' c JOIN '.table($config,'identities').' i ON i.id=c.author_id LEFT JOIN '.table($config,'classes').' cl ON cl.id=c.class_id AND cl.tenant_id=c.tenant_id WHERE c.tenant_id=? ORDER BY c.created_at DESC LIMIT 50',[(int)$user['id'],$tenant]);
    $visibleClasses=visible_class_ids($pdo,$config,$user,$context);
    if($visibleClasses!==null)$comms=array_values(array_filter($comms,fn($c)=>empty($c['class_id'])||in_array((int)$c['class_id'],$visibleClasses,true)));
    $body.='<section class="section"><h2>Bacheca</h2>';
    foreach($comms as $c){
        $body.='<article class="row"><div><strong>'.h($c['title']).'</strong><br><span class="muted">'.h($c['author_name'].' · '.($c['class_name']?:'Tutta la scuola').' · '.date('d/m/Y H:i',strtotime($c['created_at']))).'</span><p>'.nl2br(h($c['body'])).'</p></div>';
        if($c['is_read'])$body.='<span class="badge">Letta</span>';
        else $body.='<form method="post">'.csrf_field().'<input type="hidden" name="action" value="read_communication"><input type="hidden" name="communication_id" value="'.(int)$c['id'].'"><button class="btn secondary">Segna come letta</button></form>';
        $body.='</article>';
    }
    // Justifications for families and secretary.
    $visible=visible_student_ids($pdo,$config,$user,$context);
    $students=fetch_all($pdo,'SELECT * FROM '.table($config,'students').' WHERE tenant_id=? ORDER BY last_name,first_name',[$tenant]);
    if($visible!==null)$students=array_values(array_filter($students,fn($s)=>in_array((int)$s['id'],$visible,true)));
    if(is_parent($context)){
        $options='';foreach($students as $s)$options.='<option value="'.(int)$s['id'].'">'.h($s['first_name'].' '.$s['last_name']).'</option>';
        $body.='</section><section class="section"><h2>Giustifica un’assenza</h2><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_justification">'
            .'<label>Studente<select name="student_id">'.$options.'</select></label><label>Dal<input name="date_from" type="date" required></label><label>Al<input name="date_to" type="date" required></label><label>Motivo<input name="reason" required></label></div>'
            .'<div class="actions"><span></span><button class="btn primary">Invia giustificazione</button></div></form>';
    }
    $just=fetch_all($pdo,'SELECT j.*,s.first_name,s.last_name FROM '.table($config,'justifications').' j JOIN '.table($config,'students').' s ON s.id=j.student_id AND s.tenant_id=j.tenant_id WHERE j.tenant_id=? ORDER BY j.created_at DESC LIMIT 30',[$tenant]);
    if($visible!==null)$just=array_values(array_filter($just,fn($j)=>in_array((int)$j['student_id'],$visible,true)));
    $body.='<h2 class="mt-5">Giustificazioni</h2>';
    if(!$just)$body.='<p class="muted">Nessuna giustificazione.</p>';
    foreach($just as $j)$body.='<div class="row"><div><strong>'.h($j['first_name'].' '.$j['last_name']).'</strong><br><span class="muted">'.h($j['date_from'].' → '.$j['date_to'].' · '.$j['reason']).'</span></div><span class="pill">'.h($j['status']).'</span></div>';
    return $body.'</section>';
}

function colloqui_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $body=page_header($context,'Colloqui');
    if(can_manage($context)||is_teacher($context)){
        $body.='<section class="section"><h2>Nuova disponibilità</h2><form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="create_slot">'
            .'<label>Data e ora<input name="starts_at" type="datetime-local" required></label><label>Luogo / link<input name="location" value="Videocall"></label><button class="btn primary">Pubblica disponibilità</button></form></section>';
    }
    $slots=fetch_all($pdo,'SELECT s.*,i.name teacher_name,b.id booking_id FROM '.table($config,'colloqui_slots').' s JOIN '.table($config,'identities').' i ON i.id=s.teacher_id LEFT JOIN '.table($config,'colloqui_bookings').' b ON b.slot_id=s.id AND b.tenant_id=s.tenant_id WHERE s.tenant_id=? ORDER BY s.starts_at',[$tenant]);
    $visible=visible_student_ids($pdo,$config,$user,$context);
    $students=fetch_all($pdo,'SELECT * FROM '.table($config,'students').' WHERE tenant_id=? ORDER BY last_name,first_name',[$tenant]);
    if($visible!==null)$students=array_values(array_filter($students,fn($s)=>in_array((int)$s['id'],$visible,true)));
    $body.='<section class="section"><h2>Disponibilità</h2>';
    foreach($slots as $slot){
        $body.='<div class="row"><div><strong>'.h(date('d/m/Y H:i',strtotime($slot['starts_at'])).' · '.$slot['teacher_name']).'</strong><br><span class="muted">'.h($slot['location']).'</span></div>';
        if($slot['booking_id'])$body.='<span class="badge warn">Prenotato</span>';
        elseif(is_parent($context)){
            $options='';foreach($students as $s)$options.='<option value="'.(int)$s['id'].'">'.h($s['first_name'].' '.$s['last_name']).'</option>';
            $body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="book_slot"><input type="hidden" name="slot_id" value="'.(int)$slot['id'].'"><label>Studente<select name="student_id">'.$options.'</select></label><button class="btn primary">Prenota</button></form>';
        } else $body.='<span class="badge">Libero</span>';
        $body.='</div>';
    }
    return $body.'</section>';
}

function module_definitions(): array { return [
 'segreteria'=>['name'=>'Segreteria e fascicoli','types'=>['iscrizione','trasferimento','fascicolo','certificato','nulla_osta'],'statuses'=>['draft','in_review','approved','published','archived'],'roles'=>['admin','secretary'],'note'=>'Workflow con evidenze, scadenze, audit e pubblicazione controllata.'],
 'esami'=>['name'=>'Scrutini, esami e certificazioni','types'=>['scrutinio','esame','certificazione','verbale','diploma'],'statuses'=>['draft','in_review','approved','published','archived'],'roles'=>['admin','secretary','teacher'],'note'=>'Verbali, esiti e certificazioni con approvazione collegiale e pubblicazione controllata.'],
 'inclusione'=>['name'=>'Inclusione PEI/PDP/GLO','types'=>['pei','pdp','glo','sostegno','osservazione'],'statuses'=>['draft','in_review','approved','archived'],'roles'=>['admin','teacher'],'note'=>'Accesso ristretto, minimizzazione e condivisione solo con soggetti autorizzati.'],
 'comunicazioni'=>['name'=>'Comunicazioni avanzate','types'=>['circolare','bacheca','questionario','avviso','presa_visione'],'statuses'=>['draft','scheduled','published','archived'],'roles'=>['admin','secretary','teacher'],'note'=>'Destinatari, presa visione, scadenze e audit.'],
 'didattica'=>['name'=>'Didattica digitale','types'=>['materiale','consegna','programmazione','curricolo','quiz'],'statuses'=>['draft','published','closed','archived'],'roles'=>['admin','teacher'],'note'=>'Materiali, consegne e programmazione collegati a classe e materia.'],
 'pcto'=>['name'=>'PCTO e orientamento','types'=>['percorso','convenzione','tutor','valutazione','orientamento'],'statuses'=>['draft','active','completed','archived'],'roles'=>['admin','secretary','teacher'],'note'=>'Ore, tutor, convenzioni, sicurezza e valutazione finale.'],
 'servizi'=>['name'=>'Servizi scolastici','types'=>['mensa','trasporto','pre_post_scuola','uscita','convitto','borsellino'],'statuses'=>['draft','active','completed','cancelled','archived'],'roles'=>['admin','secretary'],'note'=>'Prenotazioni, presenze, quote e comunicazioni alle famiglie.'],
 'pagamenti'=>['name'=>'Pagamenti e rette','types'=>['retta','quota','avviso','ricevuta','rimborso','sollecito'],'statuses'=>['draft','issued','paid','overdue','cancelled','archived'],'roles'=>['admin','secretary'],'note'=>'Pago in Rete/pagoPA predisposto; attivazione solo dopo adesione e verifiche.'],
 'protocollo'=>['name'=>'Protocollo e documenti','types'=>['protocollo','pec','firma','conservazione','albo','trasparenza','accesso_civico','whistleblowing'],'statuses'=>['draft','registered','sent','archived'],'roles'=>['admin','secretary'],'note'=>'Numerazione, classificazione, retention, firma e conservazione predisposte.'],
 'organi'=>['name'=>'Organi collegiali','types'=>['seduta','delibera','verbale','elezione','votazione','ptof'],'statuses'=>['draft','scheduled','approved','published','archived'],'roles'=>['admin','secretary','teacher'],'note'=>'Convocazioni, presenze, delibere, verbali e pubblicazione controllata.'],
 'personale'=>['name'=>'Personale','types'=>['presenza','assenza','supplenza','interpello','graduatoria','compenso','sicurezza'],'statuses'=>['draft','in_review','approved','completed','archived'],'roles'=>['admin','secretary'],'note'=>'Dati personali minimizzati, ruoli ristretti e audit.'],
 'contabilita'=>['name'=>'Contabilità e inventario','types'=>['bilancio','fattura','acquisto','inventario','magazzino','mandato'],'statuses'=>['draft','in_review','approved','paid','archived'],'roles'=>['admin','secretary'],'note'=>'SdI e conservazione predisposti; controlli contabili e separazione compiti.'],
 'libri'=>['name'=>'Libri, biblioteca e comodato','types'=>['adozione','elenco_classe','prestito','comodato','restituzione','inventario'],'statuses'=>['draft','in_review','approved','published','completed','archived'],'roles'=>['admin','secretary','teacher'],'note'=>'Adozioni, elenchi, prestiti e comodato con scadenze, responsabilità e restituzioni tracciate.'],
 'report'=>['name'=>'Report e API','types'=>['report','statistica','export','api_token','webhook'],'statuses'=>['draft','active','published','archived'],'roles'=>['admin','secretary'],'note'=>'Report aggregati, export controllati e API con token hashati e scope.'],
];}
function can_manage_module(array $context,string $module): bool { $def=module_definitions()[$module]??null;return $def&&(!empty($context['superadmin_context'])||in_array($context['role'],$def['roles'],true)); }
function module_groups(): array { return [
 'Didattica e studenti'=>['esami','inclusione','comunicazioni','didattica','pcto','libri'],
 'Servizi e famiglie'=>['servizi','pagamenti'],
 'Amministrazione'=>['segreteria','protocollo','organi','personale','contabilita','report'],
];}
function module_field_definitions(string $module): array {
 $f=[
  'segreteria'=>[['outcome','Esito','text'],['channel','Canale','select',['sportello','online','pec','telefono']],['document_ref','Riferimento fascicolo','text']],
  'esami'=>[['session','Sessione','text'],['outcome','Esito','select',['ammesso','non_ammesso','promosso','sospeso','diplomato','certificato']],['commission','Commissione/consiglio','text'],['credits','Crediti o punteggio','text']],
  'inclusione'=>[['school_year','Anno scolastico','text'],['review_date','Data revisione','date'],['measures','Misure e obiettivi concordati','textarea'],['sharing_basis','Soggetti autorizzati alla condivisione','text']],
  'comunicazioni'=>[['audience','Destinatari','text'],['channel','Canale','select',['bacheca','email','push','pec','cartaceo']],['acknowledgement_required','Presa visione richiesta','select',['no','si']]],
  'didattica'=>[['learning_objective','Obiettivo di apprendimento','textarea'],['delivery_mode','Modalità','select',['presenza','online','mista','asincrona']],['feedback_due','Scadenza feedback','date']],
  'pcto'=>[['host_organization','Soggetto ospitante','text'],['tutor','Tutor','text'],['planned_hours','Ore previste','number'],['completed_hours','Ore svolte','number'],['safety_training','Formazione sicurezza','select',['da_completare','completata','non_applicabile']]],
  'servizi'=>[['service_point','Punto servizio/linea','text'],['diet_profile','Profilo dieta codificato','text'],['capacity','Capacità massima','number'],['authorization','Autorizzazione/delega','select',['da_richiedere','richiesta','concessa','negata']]],
  'pagamenti'=>[['payer_ref','Riferimento pagatore','text'],['instalment','Rata','text'],['payment_channel','Canale','select',['pago_in_rete','pagopa','carta','bonifico','contanti']],['reconciliation_ref','Riferimento riconciliazione','text']],
  'protocollo'=>[['direction','Direzione','select',['entrata','uscita','interno']],['classification','Classificazione/titolario','text'],['counterparty','Mittente/destinatario','text'],['pec_receipt','Ricevuta PEC','select',['non_applicabile','accettazione','consegna','mancata_consegna']],['conservation_class','Classe conservazione','text']],
  'organi'=>[['body','Organo','text'],['meeting_place','Luogo/modalità','text'],['quorum','Quorum/presenze','text'],['eligible_voters','Aventi diritto','number'],['present_voters','Presenti/votanti','number'],['decision','Delibera/decisione','textarea']],
  'personale'=>[['contract_type','Tipologia rapporto','text'],['absence_code','Codice assenza/permesso','text'],['score','Punteggio graduatoria','number'],['replacement','Supplente/interpello','text'],['safety_course','Formazione sicurezza','select',['da_completare','completata','scaduta']]],
  'contabilita'=>[['budget_chapter','Capitolo/aggregato','text'],['supplier_ref','Fornitore','text'],['cig','CIG/CUP','text'],['invoice_ref','Fattura/documento','text'],['inventory_code','Codice inventario','text']],
  'libri'=>[['isbn','ISBN','text'],['publisher','Editore','text'],['adoption_year','Anno adozione','text'],['copy_code','Codice copia','text'],['condition','Stato copia','select',['nuovo','buono','usurato','danneggiato','smarrito']]],
  'report'=>[['period','Periodo','text'],['aggregation','Aggregazione','select',['scuola','plesso','classe','materia','servizio']],['format','Formato','select',['csv','json','pdf','api']]],
 ];
 return $f[$module]??[];
}
function module_item_definitions(string $module): array { return [
 'segreteria'=>['documento'=>'Documento fascicolo','verifica'=>'Verifica','scadenza'=>'Scadenza','certificato'=>'Certificato emesso'],
 'esami'=>['prova'=>'Prova','esito'=>'Esito','ammissione'=>'Ammissione','debito'=>'Debito/recupero','verbale'=>'Voce verbale','certificazione'=>'Certificazione'],
 'inclusione'=>['obiettivo'=>'Obiettivo','misura'=>'Misura/strumento','incontro'=>'Incontro GLO','verifica'=>'Verifica','firma'=>'Firma/presa visione'],
 'comunicazioni'=>['destinatario'=>'Destinatario','invio'=>'Invio','sollecito'=>'Sollecito','risposta'=>'Risposta/questionario'],
 'didattica'=>['materiale'=>'Materiale','consegna'=>'Consegna studente','feedback'=>'Feedback','quiz'=>'Quiz/verifica','programmazione'=>'Unità programmazione'],
 'pcto'=>['ore'=>'Ore svolte','formazione_sicurezza'=>'Formazione sicurezza','convenzione'=>'Convenzione','valutazione'=>'Valutazione','orientamento'=>'Attività orientamento'],
 'servizi'=>['iscrizione'=>'Iscrizione','presenza'=>'Presenza','autorizzazione'=>'Autorizzazione/delega','elenco'=>'Voce elenco','rendicontazione'=>'Rendicontazione'],
 'pagamenti'=>['rata'=>'Rata','pagamento'=>'Pagamento','ricevuta'=>'Ricevuta','sollecito'=>'Sollecito','rimborso'=>'Rimborso'],
 'protocollo'=>['documento'=>'Documento','pec'=>'Evento PEC','firma'=>'Firma','conservazione'=>'Versamento conservazione','pubblicazione'=>'Pubblicazione albo/trasparenza','accesso'=>'Accesso civico','segnalazione'=>'Segnalazione riservata','istruttoria'=>'Istruttoria riservata'],
 'organi'=>['convocazione'=>'Convocazione','presenza'=>'Presenza','delibera'=>'Delibera','votazione'=>'Votazione','verbale'=>'Voce verbale'],
 'personale'=>['presenza'=>'Presenza','assenza'=>'Assenza/permesso','supplenza'=>'Supplenza','graduatoria'=>'Posizione graduatoria','compenso'=>'Compenso','sicurezza'=>'Formazione sicurezza'],
 'contabilita'=>['impegno'=>'Impegno','fattura'=>'Fattura','mandato'=>'Mandato','acquisto'=>'Acquisto','inventario'=>'Bene inventario','riconciliazione'=>'Riconciliazione'],
 'libri'=>['copia'=>'Copia','adozione'=>'Adozione','prestito'=>'Prestito','restituzione'=>'Restituzione'],
 'report'=>['estrazione'=>'Estrazione','controllo'=>'Controllo qualità','integrazione'=>'Flusso integrazione'],
][$module]??['elemento'=>'Elemento']; }
function module_item_status_label(string $status): string { return ['planned'=>'Pianificato','active'=>'In corso','completed'=>'Completato','cancelled'=>'Annullato'][$status]??ucfirst($status); }
function module_items_summary(PDO $pdo,array $config,int $tenant,int $recordId): array { return fetch_one($pdo,'SELECT COUNT(*) total,SUM(status="completed") completed,COALESCE(SUM(CASE WHEN status="completed" THEN amount_cents ELSE 0 END),0) amount_cents,COALESCE(SUM(CASE WHEN status="completed" THEN quantity ELSE 0 END),0) quantity FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=?',[$tenant,$recordId])?:[]; }

function module_required_items(string $module,string $type): array {
 $map=[
  'segreteria'=>['documento','verifica'],
  'esami'=>['prova','esito','verbale'],
  'inclusione'=>['obiettivo','misura','incontro','firma'],
  'comunicazioni'=>['destinatario','invio'],
  'didattica'=>['materiale','consegna','feedback'],
  'pcto'=>['formazione_sicurezza','convenzione','ore','valutazione'],
  'servizi'=>['iscrizione','autorizzazione','elenco'],
  'pagamenti'=>['rata','pagamento','ricevuta'],
  'protocollo'=>['documento'],
  'organi'=>['convocazione','presenza','delibera','verbale'],
  'personale'=>['presenza'],
  'contabilita'=>['impegno','fattura','mandato','riconciliazione'],
  'libri'=>['copia'],
  'report'=>['estrazione','controllo'],
 ];
 if($module==='personale')return ['assenza'=>['assenza','supplenza'],'supplenza'=>['supplenza'],'graduatoria'=>['graduatoria'],'compenso'=>['compenso'],'sicurezza'=>['sicurezza'],'interpello'=>['supplenza']][$type]??$map[$module];
 if($module==='protocollo')return ['pec'=>['documento','pec'],'firma'=>['documento','firma'],'conservazione'=>['documento','conservazione'],'albo'=>['documento','pubblicazione'],'trasparenza'=>['documento','pubblicazione'],'accesso_civico'=>['documento','accesso'],'whistleblowing'=>['segnalazione','istruttoria']][$type]??$map[$module];
 if($module==='organi'&&in_array($type,['elezione','votazione'],true))return ['convocazione','presenza','votazione','verbale'];
 if($module==='esami'&&$type==='certificazione')return ['esito','certificazione'];
 if($module==='pagamenti'&&$type==='rimborso')return ['pagamento','rimborso','ricevuta'];
 return $map[$module]??[];
}
function module_completion(PDO $pdo,array $config,array $record): array {
 $required=module_required_items((string)$record['module'],(string)$record['record_type']);
 $rows=fetch_all($pdo,'SELECT item_type,COUNT(*) total,SUM(status="completed") completed FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? GROUP BY item_type',[(int)$record['tenant_id'],(int)$record['id']]);
 $by=[];foreach($rows as $r)$by[$r['item_type']]=$r;
 $done=0;$missing=[];$planned=[];
 foreach($required as $type){if((int)($by[$type]['completed']??0)>0)$done++;else{$missing[]=$type;if((int)($by[$type]['total']??0)>0)$planned[]=$type;}}
 return ['required'=>$required,'done'=>$done,'total'=>count($required),'percent'=>count($required)?(int)round($done*100/count($required)):100,'missing'=>$missing,'planned'=>$planned];
}
function module_completion_guard(PDO $pdo,array $config,array $record,string $status): void {
 $final=['approved','published','completed','paid','registered','sent','closed','active'];
 if(!in_array($status,$final,true)||$status===(string)$record['status'])return;
 // Active is an operational start for PCTO/services; final evidence is required at completion.
 if($status==='active'&&in_array((string)$record['module'],['pcto','servizi','report'],true))return;
 $c=module_completion($pdo,$config,$record);
 if($c['missing']){$defs=module_item_definitions((string)$record['module']);$labels=array_map(fn($t)=>$defs[$t]??$t,$c['missing']);throw new ValidationException('Checklist incompleta ('.$c['percent'].'%): completare '.implode(', ',$labels).'.');}
}
function module_apply_template(PDO $pdo,array $config,array $record,int $actorId): int {
 $defs=module_item_definitions((string)$record['module']);$created=0;
 foreach(module_required_items((string)$record['module'],(string)$record['record_type']) as $type){
  if(fetch_one($pdo,'SELECT id FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type=?',[(int)$record['tenant_id'],(int)$record['id'],$type]))continue;
  execute_sql($pdo,'INSERT INTO '.table($config,'module_items').' (tenant_id,record_id,item_type,title,status,student_id,person_id,due_date,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',[(int)$record['tenant_id'],(int)$record['id'],$type,$defs[$type]??$type,'planned',$record['student_id']?:null,$record['person_id']?:null,$record['due_date']?:null,$actorId,now(),now()]);$created++;
 }
 if($created)module_event($pdo,$config,(int)$record['tenant_id'],(int)$record['id'],'template_applied',(string)$record['status'],(string)$record['status'],$actorId,$created.' elementi checklist creati');
 return $created;
}
function module_snapshot_recipients(PDO $pdo,array $config,array $record,int $actorId): int {
 if((string)$record['module']!=='comunicazioni')throw new ValidationException('Snapshot destinatari disponibile solo per le comunicazioni.');
 $tenant=(int)$record['tenant_id'];$students=[];
 if(!empty($record['student_id']))$students=fetch_all($pdo,'SELECT id,first_name,last_name FROM '.table($config,'students').' WHERE tenant_id=? AND id=?',[$tenant,(int)$record['student_id']]);
 elseif(!empty($record['class_id']))$students=fetch_all($pdo,'SELECT id,first_name,last_name FROM '.table($config,'students').' WHERE tenant_id=? AND class_id=? ORDER BY last_name,first_name LIMIT 1000',[$tenant,(int)$record['class_id']]);
 $created=0;
 foreach($students as $st){
  if(fetch_one($pdo,'SELECT id FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="destinatario" AND student_id=?',[$tenant,(int)$record['id'],(int)$st['id']]))continue;
  execute_sql($pdo,'INSERT INTO '.table($config,'module_items').' (tenant_id,record_id,item_type,title,status,student_id,due_date,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)',[$tenant,(int)$record['id'],'destinatario','Destinatario: '.$st['first_name'].' '.$st['last_name'],'planned',(int)$st['id'],$record['due_date']?:null,$actorId,now(),now()]);$created++;
 }
 if($created)module_event($pdo,$config,$tenant,(int)$record['id'],'recipients_snapshot',(string)$record['status'],(string)$record['status'],$actorId,$created.' destinatari registrati');
 return $created;
}
function module_generate_instalments(PDO $pdo,array $config,array $record,int $actorId,int $count): int {
 if((string)$record['module']!=='pagamenti'||$record['amount_cents']===null)throw new ValidationException('Piano rate disponibile solo per pagamenti con importo.');
 if($count<1||$count>24)throw new ValidationException('Numero rate tra 1 e 24.');
 if(fetch_one($pdo,'SELECT id FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="rata"',[(int)$record['tenant_id'],(int)$record['id']]))throw new ValidationException('Piano rate già presente.');
 $total=(int)$record['amount_cents'];$base=intdiv($total,$count);$rest=$total-($base*$count);$start=$record['due_date']?strtotime((string)$record['due_date']):time();
 for($i=1;$i<=$count;$i++)execute_sql($pdo,'INSERT INTO '.table($config,'module_items').' (tenant_id,record_id,item_type,title,status,student_id,person_id,due_date,amount_cents,reference_code,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',[(int)$record['tenant_id'],(int)$record['id'],'rata','Rata '.$i.' di '.$count,'planned',$record['student_id']?:null,$record['person_id']?:null,date('Y-m-d',strtotime('+'.($i-1).' months',$start)),$base+($i===$count?$rest:0),'RATA-'.$i,$actorId,now(),now()]);
 module_event($pdo,$config,(int)$record['tenant_id'],(int)$record['id'],'instalments_generated',(string)$record['status'],(string)$record['status'],$actorId,$count.' rate generate');
 return $count;
}
function module_status_label(string $status): string { return ['draft'=>'Bozza','in_review'=>'In revisione','approved'=>'Approvato','published'=>'Pubblicato','archived'=>'Archiviato','scheduled'=>'Programmato','closed'=>'Chiuso','active'=>'Attivo','completed'=>'Completato','cancelled'=>'Annullato','issued'=>'Emesso','paid'=>'Pagato','overdue'=>'Scaduto','registered'=>'Registrato','sent'=>'Inviato'][$status]??ucfirst(str_replace('_',' ',$status)); }
function module_allowed_transitions(array $def,string $current): array {
 $statuses=$def['statuses'];$idx=array_search($current,$statuses,true);$allowed=[$current];
 if($idx!==false&&isset($statuses[$idx+1]))$allowed[]=$statuses[$idx+1];
 if(in_array('archived',$statuses,true)&&$current!=='archived')$allowed[]='archived';
 if(in_array('cancelled',$statuses,true)&&!in_array($current,['completed','cancelled','archived'],true))$allowed[]='cancelled';
 if($current==='archived'&&in_array('draft',$statuses,true))$allowed[]='draft';
 return array_values(array_unique($allowed));
}
function module_metadata_from_post(string $module): array {
 $meta=[];foreach(module_field_definitions($module) as $field){[$key,$label,$type]=$field;$value=trim((string)($_POST['meta_'.$key]??''));if($value==='')continue;
  if($type==='select'&&!in_array($value,$field[3]??[],true))throw new ValidationException('Valore non valido per '.$label.'.');
  if($type==='date')$value=valid_date($value,$label);
  if($type==='number'&&!is_numeric(str_replace(',','.',$value)))throw new ValidationException('Valore numerico non valido per '.$label.'.');
  $meta[$key]=mb_substr($value,0,$type==='textarea'?3000:255);}
 return $meta;
}
function module_validate_link(PDO $pdo,array $config,int $tenant,string $tableName,mixed $value,string $label): ?int {
 $id=(int)$value;if($id<=0)return null;
 if(!fetch_one($pdo,'SELECT id FROM '.table($config,$tableName).' WHERE id=? AND tenant_id=?',[$id,$tenant]))throw new ValidationException($label.' non appartenente alla scuola attiva.');
 return $id;
}
function module_event(PDO $pdo,array $config,int $tenant,int $recordId,string $type,?string $from,?string $to,int $actorId,string $note=''): void {
 execute_sql($pdo,'INSERT INTO '.table($config,'module_events').' (tenant_id,record_id,event_type,status_from,status_to,actor_id,note,created_at) VALUES (?,?,?,?,?,?,?,?)',[$tenant,$recordId,$type,$from,$to,$actorId,mb_substr(trim($note),0,2000)?:null,now()]);
}
function module_create_guard(string $module,string $type,array $meta,?int $cents,?string $starts,?string $ends,?string $due): void {
 if($module==='pcto'&&isset($meta['planned_hours'],$meta['completed_hours'])&&(float)str_replace(',','.',$meta['completed_hours'])>(float)str_replace(',','.',$meta['planned_hours']))throw new ValidationException('Le ore svolte PCTO non possono superare le ore previste.');
 if($module==='pagamenti'&&in_array($type,['retta','quota','avviso'],true)&&($cents===null||$cents<=0))throw new ValidationException('Importo obbligatorio per rette, quote e avvisi di pagamento.');
 if($module==='protocollo'&&$type==='protocollo'&&(empty($meta['direction'])||empty($meta['classification'])))throw new ValidationException('Direzione e classificazione obbligatorie per la registrazione di protocollo.');
 if($module==='inclusione'&&in_array($type,['pei','pdp','glo'],true)&&empty($meta['review_date']))throw new ValidationException('Data di revisione obbligatoria per PEI, PDP e GLO.');
 if($module==='didattica'&&$type==='consegna'&&!$due)throw new ValidationException('Scadenza obbligatoria per le consegne didattiche.');
 if($module==='comunicazioni'&&empty($meta['audience']))throw new ValidationException('Destinatari obbligatori per le comunicazioni.');
 if($module==='contabilita'&&!empty($meta['cig'])&&!preg_match('/^[A-Za-z0-9]{10}$|^\d{15}$/',trim((string)$meta['cig'])))throw new ValidationException('CIG/CUP non valido: usare CIG di 10 caratteri o CUP di 15 cifre.');
}
function module_transition_guard(PDO $pdo,array $config,int $tenant,array $record,string $status,int $actorId): array {
 module_completion_guard($pdo,$config,$record,$status);
 $module=(string)$record['module'];$type=(string)$record['record_type'];$meta=json_decode((string)($record['metadata']??''),true);if(!is_array($meta))$meta=[];
 if(in_array($module,['contabilita','organi','esami'],true)&&$status==='approved'&&(int)($record['created_by']??0)===$actorId)throw new ValidationException('Separazione dei compiti: chi ha creato il record non può approvarlo.');

 if($module==='organi'&&in_array($status,['approved','published'],true)&&isset($meta['eligible_voters'],$meta['present_voters'])){
  $eligible=(int)$meta['eligible_voters'];$present=(int)$meta['present_voters'];
  if($eligible<=0||$present<0||$present>$eligible)throw new ValidationException('Aventi diritto e presenti/votanti non coerenti.');
  if($present*2<=$eligible)throw new ValidationException('Quorum non raggiunto: presenti/votanti non superiori alla metà degli aventi diritto.');
 }
 if($module==='contabilita'&&$status==='paid'){
  $sum=(int)(fetch_one($pdo,'SELECT COALESCE(SUM(amount_cents),0) s FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="mandato" AND status="completed"',[$tenant,(int)$record['id']])['s']??0);
  $cap=(int)(fetch_one($pdo,'SELECT COALESCE(SUM(amount_cents),0) s FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type IN ("impegno","fattura") AND status="completed"',[$tenant,(int)$record['id']])['s']??0);
  if($cap>0&&$sum>$cap)throw new ValidationException('Mandati completati superiori a impegni/fatture completati.');
 }
 if($module==='servizi'&&$status==='completed'&&!empty($meta['capacity'])){
  $enrolled=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="iscrizione" AND status="completed"',[$tenant,(int)$record['id']])['c']??0);
  if($enrolled>(int)$meta['capacity'])throw new ValidationException('Iscrizioni completate superiori alla capacità massima.');
 }
 if($module==='didattica'&&$status==='closed'){
  $sub=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="consegna" AND status="completed"',[$tenant,(int)$record['id']])['c']??0);
  $fb=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="feedback" AND status="completed"',[$tenant,(int)$record['id']])['c']??0);
  if($fb<$sub)throw new ValidationException('Feedback completati inferiori alle consegne completate.');
 }
 if($module==='pcto'&&$status==='active'&&($meta['safety_training']??'')==='da_completare')throw new ValidationException('Formazione sicurezza PCTO da completare prima dell’attivazione.');
 if($module==='pcto'&&$status==='completed'&&isset($meta['planned_hours'],$meta['completed_hours'])&&(float)str_replace(',','.',$meta['completed_hours'])<(float)str_replace(',','.',$meta['planned_hours']))throw new ValidationException('Percorso PCTO non completabile: ore svolte inferiori alle ore previste.');
 if($module==='servizi'&&$type==='uscita'&&$status==='active'&&($meta['authorization']??'')!=='concessa')throw new ValidationException('Autorizzazione/delega concessa obbligatoria prima di attivare un’uscita.');
 if($module==='organi'&&$status==='approved'&&(empty($meta['quorum'])||empty($meta['decision'])))throw new ValidationException('Quorum/presenze e delibera obbligatori per l’approvazione collegiale.');
 if($module==='esami'&&$status==='published'&&empty($meta['outcome'])&&$type!=='verbale')throw new ValidationException('Esito obbligatorio prima della pubblicazione di scrutini, esami e certificazioni.');
 if($module==='inclusione'&&$status==='approved'&&empty($meta['sharing_basis']))throw new ValidationException('Soggetti autorizzati alla condivisione obbligatori prima dell’approvazione inclusione.');
 if($module==='comunicazioni'&&$status==='scheduled'&&empty($record['starts_at']))throw new ValidationException('Data di inizio obbligatoria per programmare una comunicazione.');
 if($module==='contabilita'&&$status==='paid'&&empty($meta['invoice_ref']))throw new ValidationException('Riferimento fattura/documento obbligatorio prima del pagamento contabile.');
 if($module==='pagamenti'&&$status==='paid'&&empty($meta['reconciliation_ref'])&&empty($meta['payment_channel']))throw new ValidationException('Canale o riferimento di riconciliazione obbligatorio per registrare il pagamento.');
 if($module==='protocollo'&&$status==='registered'&&empty($record['reference_code'])){
   $year=date('Y');$dir=strtoupper(substr((string)($meta['direction']??'interno'),0,1));
   $count=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'module_records').' WHERE tenant_id=? AND module="protocollo" AND reference_code LIKE ?',[$tenant,'PROT-'.$year.'-'.$dir.'-%'])['c']??0);
   $record['reference_code']='PROT-'.$year.'-'.$dir.'-'.str_pad((string)($count+1),6,'0',STR_PAD_LEFT);
 }
 if($module==='pagamenti'&&$status==='paid'&&empty($meta['receipt_number'])){
   $year=date('Y');$count=0;
   foreach(fetch_all($pdo,'SELECT metadata FROM '.table($config,'module_records').' WHERE tenant_id=? AND module="pagamenti" AND status IN ("paid","archived")',[$tenant]) as $row){$m=json_decode((string)$row['metadata'],true);if(is_array($m)&&str_starts_with((string)($m['receipt_number']??''),'RIC-'.$year.'-'))$count++;}
   $meta['receipt_number']='RIC-'.$year.'-'.str_pad((string)($count+1),6,'0',STR_PAD_LEFT);$record['metadata']=json_encode($meta,JSON_UNESCAPED_UNICODE);
 }
 return $record;
}
function module_can_view(PDO $pdo,array $config,array $user,array $context,array $record): bool {
 if((int)$record['tenant_id']!==(int)$context['tenant_id'])return false;
 if(can_manage_module($context,(string)$record['module']))return true;
 $participant=fetch_one($pdo,'SELECT id FROM '.table($config,'module_participants').' WHERE tenant_id=? AND record_id=? AND identity_id=? AND can_view=1',[(int)$context['tenant_id'],(int)$record['id'],(int)$user['id']]);
 if($participant)return true;
 if($record['visibility']!=='published')return false;
 if(!in_array($record['status'],['published','active','approved','completed','issued','paid','registered','sent'],true))return false;
 if(empty($record['student_id'])&&empty($record['class_id']))return in_array($context['role'],['parent','student','teacher','secretary','admin'],true);
 $visible=visible_student_ids($pdo,$config,$user,$context);
 if(!empty($record['student_id']))return $visible===null||in_array((int)$record['student_id'],$visible,true);
 if(!empty($record['class_id'])){
   if($context['role']==='teacher')return (bool)fetch_one($pdo,'SELECT id FROM '.table($config,'assignments').' WHERE tenant_id=? AND class_id=? AND identity_id=? AND status=\'active\'',[(int)$context['tenant_id'],(int)$record['class_id'],(int)$user['id']]);
   if($visible===null)return true;
   if(!$visible)return false;
   $marks=implode(',',array_fill(0,count($visible),'?'));
   return (bool)fetch_one($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND class_id=? AND id IN ('.$marks.')',array_merge([(int)$context['tenant_id'],(int)$record['class_id']],$visible));
 }
 return false;
}
function module_record_for_user(PDO $pdo,array $config,array $user,array $context,int $recordId): ?array {
 $record=fetch_one($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND id=?',[(int)$context['tenant_id'],$recordId]);
 return $record&&module_can_view($pdo,$config,$user,$context,$record)?$record:null;
}
function module_attachment_dir(): string { $dir=JISSHI_ROOT.'/jisshi-storage/module-attachments';if(!is_dir($dir))mkdir($dir,0770,true);@file_put_contents($dir.'/.htaccess',"Require all denied\nDeny from all\n");@file_put_contents($dir.'/index.html','');return $dir; }
function module_select_options(PDO $pdo,array $config,string $tableName,int $tenant,string $labelSql,string $empty): string {
 $rows=fetch_all($pdo,'SELECT id,'.$labelSql.' label FROM '.table($config,$tableName).' WHERE tenant_id=? ORDER BY label LIMIT 500',[$tenant]);
 $html='<option value="">'.h($empty).'</option>';foreach($rows as $r)$html.='<option value="'.(int)$r['id'].'">'.h($r['label']).'</option>';return $html;
}
function modules_page(PDO $pdo,array $config,array $user,array $context): string {
 $defs=module_definitions();$module=(string)($_GET['module']??'segreteria');if(!isset($defs[$module]))$module='segreteria';$def=$defs[$module];$tenant=(int)$context['tenant_id'];$can=can_manage_module($context,$module);
 $groupTabs='';foreach(module_groups() as $group=>$keys){$groupTabs.='<div class="module-group"><strong>'.h($group).'</strong><nav class="tabs" aria-label="'.h($group).'">';foreach($keys as $k)$groupTabs.='<a href="?page=modules&module='.h($k).'"'.($k===$module?' class="active" aria-current="page"':'').'>'.h($defs[$k]['name']).'</a>';$groupTabs.='</nav></div>';}
 $body=page_header($context,'Gestioni scolastiche','Area: '.$def['name'].' · '.$context['tenant_name']).$groupTabs;
 $recordId=(int)($_GET['record_id']??0);
 if($recordId>0){
  $r=module_record_for_user($pdo,$config,$user,$context,$recordId);
  if(!$r)return $body.'<section class="section"><h2>Record non disponibile</h2><p>Il record non esiste o non è visibile con il ruolo attivo.</p><a class="btn secondary" href="?page=modules&module='.h($module).'">Torna all’elenco</a></section>';
  $module=(string)$r['module'];$def=$defs[$module];$can=can_manage_module($context,$module);$meta=json_decode((string)($r['metadata']??''),true);if(!is_array($meta))$meta=[];
  $links=[];foreach([['students','student_id',"CONCAT(first_name,' ',last_name)"],['classes','class_id','name'],['campuses','campus_id','name'],['subjects','subject_id','name'],['people','person_id',"CONCAT(first_name,' ',last_name)"]] as [$tn,$col,$expr])if(!empty($r[$col])){$row=fetch_one($pdo,'SELECT '.$expr.' label FROM '.table($config,$tn).' WHERE tenant_id=? AND id=?',[$tenant,(int)$r[$col]]);if($row)$links[]=$row['label'];}
  $body.='<section class="section print-area"><p><a href="?page=modules&module='.h($module).'">← '.h($def['name']).'</a></p><h2>'.h($r['title']).'</h2><p><span class="pill">'.h(module_status_label((string)$r['status'])).'</span> '.h(ucfirst(str_replace('_',' ',(string)$r['record_type']))).($links?' · '.h(implode(' · ',$links)):'').'</p>';
  if(!empty($r['details']))$body.='<p>'.nl2br(h($r['details'])).'</p>';
  $body.='<dl class="detail-grid"><div><dt>Periodo</dt><dd>'.h(trim((string)($r['starts_at']??'').' '.(string)($r['ends_at']??''))?:'—').'</dd></div><div><dt>Scadenza</dt><dd>'.h($r['due_date']??'—').'</dd></div><div><dt>Importo</dt><dd>'.($r['amount_cents']!==null?number_format(((int)$r['amount_cents'])/100,2,',','.') . ' €':'—').'</dd></div><div><dt>Quantità</dt><dd>'.h(trim((string)($r['quantity']??'').' '.(string)($r['unit']??''))?:'—').'</dd></div><div><dt>Riferimento</dt><dd>'.h($r['reference_code']??'—').'</dd></div><div><dt>Conservazione fino a</dt><dd>'.h($r['retention_until']??'—').'</dd></div></dl>';
  if($meta){$body.='<h3>Dati strutturati</h3><dl class="detail-grid">';foreach(module_field_definitions($module) as $field)if(isset($meta[$field[0]]))$body.='<div><dt>'.h($field[1]).'</dt><dd>'.nl2br(h($meta[$field[0]])).'</dd></div>';$body.='</dl>';}
  $completion=module_completion($pdo,$config,$r);$itemLabels=module_item_definitions($module);
  $body.='<section class="completion-panel" aria-label="Completezza checklist"><h3>Checklist operativa: '.$completion['percent'].'%</h3><div class="progress-track" role="progressbar" aria-label="Completezza checklist" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'.$completion['percent'].'"><span style="width:'.$completion['percent'].'%"></span></div><p class="muted">'.$completion['done'].' elementi obbligatori completati su '.$completion['total'].($completion['missing']?' · Mancano: '.h(implode(', ',array_map(fn($t)=>$itemLabels[$t]??$t,$completion['missing']))):' · Checklist completa').'</p></section>';
  $body.='<div class="actions"><button class="btn secondary" type="button" data-print>Stampa / salva PDF</button> <a class="btn secondary" href="?route=export_module_record&record_id='.(int)$r['id'].'">Export CSV elementi</a></div>';
  if($can)$body.='<div class="actions"><form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="apply_module_template"><input type="hidden" name="record_id" value="'.(int)$r['id'].'"><button class="btn secondary">Applica modello checklist</button></form>'.($module==='comunicazioni'&&!empty($r['class_id'])?'<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="snapshot_module_recipients"><input type="hidden" name="record_id" value="'.(int)$r['id'].'"><button class="btn secondary">Registra destinatari classe</button></form>':'').($module==='pagamenti'&&$r['amount_cents']!==null?'<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="generate_module_instalments"><input type="hidden" name="record_id" value="'.(int)$r['id'].'"><label>Rate<input type="number" name="instalments" min="1" max="24" value="3"></label><button class="btn secondary">Genera piano rate</button></form>':'').'</div>';
  if($can){$opts='';foreach(module_allowed_transitions($def,(string)$r['status']) as $st)$opts.='<option value="'.h($st).'"'.($r['status']===$st?' selected':'').'>'.h(module_status_label($st)).'</option>';
   $body.='<form method="post" class="inline-form mt-4">'.csrf_field().'<input type="hidden" name="action" value="update_module_status"><input type="hidden" name="module" value="'.h($module).'"><input type="hidden" name="record_id" value="'.(int)$r['id'].'"><label>Nuovo stato<select name="status">'.$opts.'</select></label><label>Nota workflow<input name="note" maxlength="500"></label><button class="btn primary">Aggiorna stato</button></form>';}
  $items=fetch_all($pdo,'SELECT i.*,s.first_name,s.last_name,p.first_name person_first,p.last_name person_last FROM '.table($config,'module_items').' i LEFT JOIN '.table($config,'students').' s ON s.id=i.student_id AND s.tenant_id=i.tenant_id LEFT JOIN '.table($config,'people').' p ON p.id=i.person_id AND p.tenant_id=i.tenant_id WHERE i.tenant_id=? AND i.record_id=? ORDER BY CASE WHEN i.item_type="graduatoria" THEN i.quantity END DESC,COALESCE(i.due_date,"9999-12-31"),i.id',[$tenant,$recordId]);
  $summary=module_items_summary($pdo,$config,$tenant,$recordId);$itemDefs=module_item_definitions($module);
  $body.='<h3 class="mt-4">Elementi verticali</h3><p class="muted">'.(int)($summary['completed']??0).' completati su '.(int)($summary['total']??0).' · importo completato '.number_format(((int)($summary['amount_cents']??0))/100,2,',','.').' € · quantità completata '.h(rtrim(rtrim(number_format((float)($summary['quantity']??0),2,',','.'),'0'),',')).'</p><div class="table-wrap"><table><thead><tr><th scope="col">Tipo</th><th scope="col">Elemento</th><th scope="col">Soggetto</th><th scope="col">Stato</th><th scope="col">Scadenza</th><th scope="col">Importo/quantità</th><th scope="col">Azione</th></tr></thead><tbody>';
  foreach($items as $it){$subject=trim((string)($it['first_name']??'').' '.(string)($it['last_name']??''))?:trim((string)($it['person_first']??'').' '.(string)($it['person_last']??''));
   $body.='<tr><td>'.h($itemDefs[$it['item_type']]??$it['item_type']).'</td><td><strong>'.h($it['title']).'</strong>'.($it['details']?'<div class="meta">'.h(mb_substr((string)$it['details'],0,180)).'</div>':'').($it['reference_code']?'<div class="meta">Rif. '.h($it['reference_code']).'</div>':'').'</td><td>'.h($subject?:'—').'</td><td><span class="pill">'.h(module_item_status_label((string)$it['status'])).'</span></td><td>'.h($it['due_date']??'—').'</td><td>'.($it['amount_cents']!==null?number_format(((int)$it['amount_cents'])/100,2,',','.').' €':h(trim((string)($it['quantity']??'').' '.(string)($it['unit']??''))?:'—')).'</td><td>'.($can&&$it['status']!=='completed'&&$it['status']!=='cancelled'?'<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="update_module_item_status"><input type="hidden" name="record_id" value="'.$recordId.'"><input type="hidden" name="item_id" value="'.(int)$it['id'].'"><input type="hidden" name="item_status" value="completed"><button class="btn secondary">Completa</button></form>':'—').'</td></tr>';}
  if(!$items)$body.='<tr><td colspan="7">Nessun elemento verticale registrato.</td></tr>';
  $body.='</tbody></table></div>';
  if($can){$typeOpts='';foreach($itemDefs as $k=>$label)$typeOpts.='<option value="'.h($k).'">'.h($label).'</option>';
   $body.='<details class="mt-3"><summary><strong>Aggiungi elemento verticale</strong></summary><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="add_module_item"><input type="hidden" name="record_id" value="'.$recordId.'"><label>Tipo elemento<select name="item_type">'.$typeOpts.'</select></label><label>Titolo<input name="item_title" required maxlength="220"></label><label>Stato<select name="item_status"><option value="planned">Pianificato</option><option value="active">In corso</option><option value="completed">Completato</option></select></label><label>Studente<select name="item_student_id">'.module_select_options($pdo,$config,'students',$tenant,"CONCAT(last_name,' ',first_name)",'Nessuno').'</select></label><label>Persona<select name="item_person_id">'.module_select_options($pdo,$config,'people',$tenant,"CONCAT(last_name,' ',first_name)",'Nessuna').'</select></label><label>Inizio<input type="datetime-local" name="item_starts_at"></label><label>Fine<input type="datetime-local" name="item_ends_at"></label><label>Scadenza<input type="date" name="item_due_date"></label><label>Importo euro<input type="number" step="0.01" min="0" name="item_amount"></label><label>Quantità<input type="number" step="0.01" min="0" name="item_quantity"></label><label>Unità<input name="item_unit" maxlength="40" placeholder="ore, voti, presenze"></label><label>Riferimento<input name="item_reference" maxlength="120"></label><label>Dettagli<textarea name="item_details" rows="3"></textarea></label></div><div class="actions"><span class="muted">Solo dati necessari; elementi riservati restano visibili secondo record e ruolo.</span><button class="btn primary">Aggiungi elemento</button></div></form></details>';}
  $participants=fetch_all($pdo,'SELECT p.*,i.name identity_name,s.first_name,s.last_name FROM '.table($config,'module_participants').' p LEFT JOIN '.table($config,'identities').' i ON i.id=p.identity_id LEFT JOIN '.table($config,'students').' s ON s.id=p.student_id AND s.tenant_id=p.tenant_id WHERE p.tenant_id=? AND p.record_id=? ORDER BY p.id',[$tenant,$recordId]);
  $body.='<h3 class="mt-4">Partecipanti, presa visione e firme</h3><div class="table-wrap"><table><thead><tr><th>Soggetto</th><th>Ruolo</th><th>Presa visione</th><th>Firma</th><th>Azione</th></tr></thead><tbody>';
  foreach($participants as $pt){$name=$pt['identity_name']?:trim((string)$pt['first_name'].' '.(string)$pt['last_name']);$mine=(int)($pt['identity_id']??0)===(int)$user['id'];
   $body.='<tr><td>'.h($name?:'—').'</td><td>'.h($pt['participant_role']).'</td><td>'.h($pt['acknowledged_at']??'—').'</td><td>'.h(trim((string)($pt['signed_at']??'').' '.(string)($pt['signature_method']??''))?:'—').'</td><td>'.($mine?'<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="acknowledge_module"><input type="hidden" name="record_id" value="'.$recordId.'"><button class="btn secondary">Presa visione</button></form> <form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="sign_module"><input type="hidden" name="record_id" value="'.$recordId.'"><button class="btn secondary">Firma elettronica semplice</button></form>':'').'</td></tr>';}
  if(!$participants)$body.='<tr><td colspan="5">Nessun partecipante collegato.</td></tr>';
  $body.='</tbody></table></div>';
  if($can){$identities=fetch_all($pdo,'SELECT DISTINCT i.id,i.name,i.email FROM '.table($config,'identities').' i JOIN '.table($config,'memberships').' m ON m.identity_id=i.id AND m.tenant_id=? AND m.status=\'active\' ORDER BY i.name LIMIT 500',[$tenant]);$opts='<option value="">Seleziona utente</option>';foreach($identities as $i)$opts.='<option value="'.(int)$i['id'].'">'.h($i['name'].' · '.$i['email']).'</option>';
   $body.='<form method="post" class="inline-form mt-3">'.csrf_field().'<input type="hidden" name="action" value="add_module_participant"><input type="hidden" name="record_id" value="'.$recordId.'"><label>Utente<select name="identity_id" required>'.$opts.'</select></label><label>Ruolo nel procedimento<input name="participant_role" value="partecipante" maxlength="60" required></label><button class="btn secondary">Aggiungi partecipante</button></form>';}
  $attachments=fetch_all($pdo,'SELECT * FROM '.table($config,'module_attachments').' WHERE tenant_id=? AND record_id=? ORDER BY created_at DESC',[$tenant,$recordId]);
  $body.='<h3 class="mt-4">Documenti ed evidenze</h3><ul class="clean-list">';
  foreach($attachments as $a)$body.='<li><a href="?route=module_attachment&id='.(int)$a['id'].'">'.h($a['original_name']).'</a> <span class="muted">'.h($a['classification']).' · versione '.(int)($a['version_no']??1).' · '.number_format(((int)$a['size_bytes'])/1024,1,',','.').' KB · SHA-256 '.h(substr((string)$a['sha256'],0,12)).'…</span></li>';
  if(!$attachments)$body.='<li class="muted">Nessun documento allegato.</li>';
  $body.='</ul>';
  if($can)$body.='<form method="post" enctype="multipart/form-data" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="upload_module_attachment"><input type="hidden" name="record_id" value="'.$recordId.'"><label>Documento<input type="file" name="attachment" required accept=".pdf,.png,.jpg,.jpeg,.txt,.csv,.docx,.xlsx,.odt,.ods"></label><label>Classificazione<select name="classification"><option value="internal">Interno</option><option value="restricted">Riservato</option><option value="published">Pubblicabile</option></select></label><label>Conservazione fino a<input type="date" name="retention_until"></label><button class="btn secondary">Carica documento</button></form><p class="muted">Massimo 10 MB. I file sono conservati fuori dall’area pubblica e scaricabili solo dopo controllo permessi.</p>';
  $events=fetch_all($pdo,'SELECT e.*,i.name actor_name FROM '.table($config,'module_events').' e LEFT JOIN '.table($config,'identities').' i ON i.id=e.actor_id WHERE e.tenant_id=? AND e.record_id=? ORDER BY e.created_at DESC,e.id DESC LIMIT 100',[$tenant,$recordId]);
  $body.='<h3 class="mt-4">Storico workflow</h3><ol class="timeline">';
  foreach($events as $e)$body.='<li><strong>'.h($e['event_type']).'</strong> <span class="muted">'.h($e['created_at']).' · '.h($e['actor_name']??'Sistema').'</span>'.($e['status_from']||$e['status_to']?'<br>'.h(module_status_label((string)$e['status_from'])).' → '.h(module_status_label((string)$e['status_to'])):'').($e['note']?'<br>'.h($e['note']):'').'</li>';
  if(!$events)$body.='<li class="muted">Nessun evento registrato.</li>';
  return $body.'</ol></section>';
 }
 $body.='<section class="section"><h2>'.h($def['name']).'</h2><p class="muted">'.h($def['note']).' Record isolati per tenant, collegabili a studente/classe/plesso/materia, con workflow, partecipanti, documenti, storico ed export controllato.</p>';
 if($can){$types='';foreach($def['types'] as $t)$types.='<option value="'.h($t).'">'.h(ucfirst(str_replace('_',' ',$t))).'</option>';
  $body.='<details><summary><strong>Nuovo record</strong></summary><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_module_record"><input type="hidden" name="module" value="'.h($module).'"><label>Tipo<select name="record_type">'.$types.'</select></label><label>Titolo<input name="title" required maxlength="220"></label><label>Visibilità<select name="visibility"><option value="staff">Personale autorizzato</option><option value="published">Pubblicato a destinatari</option><option value="restricted"'.($module==='inclusione'?' selected':'').'>Riservato</option></select></label><label>Studente<select name="student_id">'.module_select_options($pdo,$config,'students',$tenant,"CONCAT(last_name,' ',first_name)",'Nessuno').'</select></label><label>Classe<select name="class_id">'.module_select_options($pdo,$config,'classes',$tenant,'name','Nessuna').'</select></label><label>Plesso<select name="campus_id">'.module_select_options($pdo,$config,'campuses',$tenant,'name','Nessuno').'</select></label><label>Materia<select name="subject_id">'.module_select_options($pdo,$config,'subjects',$tenant,'name','Nessuna').'</select></label><label>Persona<select name="person_id">'.module_select_options($pdo,$config,'people',$tenant,"CONCAT(last_name,' ',first_name)",'Nessuna').'</select></label><label>Inizio<input type="datetime-local" name="starts_at"></label><label>Fine<input type="datetime-local" name="ends_at"></label><label>Scadenza<input type="date" name="due_date"></label><label>Importo euro<input type="number" step="0.01" min="0" name="amount"></label><label>Quantità<input type="number" step="0.01" min="0" name="quantity"></label><label>Unità<input name="unit" maxlength="40" placeholder="ore, copie, pasti"></label><label>Riferimento<input name="reference_code" maxlength="120"></label><label>Conservazione fino a<input type="date" name="retention_until"></label>';
  foreach(module_field_definitions($module) as $field){[$key,$label,$type]=$field;if($type==='select'){$opts='';foreach($field[3] as $o)$opts.='<option value="'.h($o).'">'.h(ucfirst(str_replace('_',' ',$o))).'</option>';$body.='<label>'.h($label).'<select name="meta_'.h($key).'"><option value="">—</option>'.$opts.'</select></label>';}elseif($type==='textarea')$body.='<label>'.h($label).'<textarea name="meta_'.h($key).'" rows="3"></textarea></label>';else $body.='<label>'.h($label).'<input type="'.h($type).'" name="meta_'.h($key).'"></label>';}
  $body.='<label>Dettagli<textarea name="details" rows="3"></textarea></label></div><div class="actions"><span class="muted">Inserire solo dati necessari; per inclusione e salute usare codici e misure, non diagnosi non necessarie.</span><button class="btn primary">Crea record in bozza</button></div></form></details>';}
 if($module==='report'&&$can){
  $aggregates=report_aggregates($pdo,$config,$tenant);$body.='<h3>Report aggregati</h3>';
  if(!$aggregates)$body.='<p class="muted">Nessun record gestionale da aggregare.</p>';
  else{$body.='<div class="table-wrap"><table><thead><tr><th scope="col">Area</th><th scope="col">Stato</th><th scope="col">Record</th><th scope="col">Importo</th><th scope="col">Scadenza più vicina</th></tr></thead><tbody>';foreach($aggregates as $a)$body.='<tr><td>'.h($defs[$a['module']]['name']??$a['module']).'</td><td>'.h(module_status_label((string)$a['status'])).'</td><td>'.(int)$a['records'].'</td><td>'.number_format(((int)$a['amount_cents'])/100,2,',','.').' €</td><td>'.h($a['next_due']?:'—').'</td></tr>';$body.='</tbody></table></div>';}
  $body.='<h3>API sola lettura</h3><p class="muted">Contratto OpenAPI: <code>?route=api_openapi</code> · Gestioni: <code>?route=api_v1_modules</code> · Report: <code>?route=api_v1_reports</code> · Compatibilità: <code>?route=api_modules</code>. Autenticazione Bearer, scope, scadenza e limite richieste per token.</p>'
   .'<form method="post" class="inline-form mt-4">'.csrf_field().'<input type="hidden" name="action" value="create_api_token"><label class="checkbox"><input type="checkbox" name="confirm_sensitive" value="1" required> Confermo azione sensibile</label><label>Nome token API<input name="name" value="Reportistica"></label><label>Scope<select name="scopes"><option value="read">Lettura gestioni</option><option value="read,reports">Lettura e report aggregati</option><option value="reports">Solo report aggregati</option></select></label><label>Scadenza giorni<input name="expires_days" type="number" min="1" max="365" value="90"></label><label>Richieste/minuto<input name="rate_limit" type="number" min="1" max="1000" value="120"></label><button class="btn secondary">Crea token API sola lettura</button></form>';
  $tokens=fetch_all($pdo,'SELECT * FROM '.table($config,'api_tokens').' WHERE tenant_id=? ORDER BY created_at DESC,id DESC LIMIT 50',[$tenant]);
  if($tokens){$body.='<div class="table-wrap"><table><thead><tr><th scope="col">Token</th><th scope="col">Scope</th><th scope="col">Scadenza</th><th scope="col">Ultimo uso</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';foreach($tokens as $t)$body.='<tr><td><strong>'.h($t['name']).'</strong><br><span class="muted">'.(int)($t['rate_limit_per_minute']??120).' richieste/minuto</span></td><td>'.h($t['scopes']).'</td><td>'.h($t['expires_at']?:'—').'</td><td>'.h($t['last_used_at']?:'mai').'</td><td>'.status_badge((string)$t['status']).'</td><td>'.($t['status']==='active'?'<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="revoke_api_token"><input type="hidden" name="token_id" value="'.(int)$t['id'].'"><button class="btn secondary">Revoca</button></form>':'—').'</td></tr>';$body.='</tbody></table></div>';}
  $body.='<h3>Webhook firmati</h3><p class="muted">Eventi minimi senza titoli o dettagli sensibili. Consegna HTTPS in coda con retry, firma HMAC SHA-256 in <code>X-Jisshi-Signature</code> e protezione da indirizzi interni.</p>'
   .'<form method="post" class="inline-form mt-4">'.csrf_field().'<input type="hidden" name="action" value="create_webhook"><label class="checkbox"><input type="checkbox" name="confirm_sensitive" value="1" required> Confermo azione sensibile</label><label>Nome webhook<input name="name" value="Integrazione"></label><label>URL HTTPS<input name="url" type="url" required placeholder="https://example.org/jisshi"></label><button class="btn secondary">Crea webhook</button></form>';
  $hooks=fetch_all($pdo,'SELECT * FROM '.table($config,'webhook_subscriptions').' WHERE tenant_id=? ORDER BY created_at DESC,id DESC LIMIT 50',[$tenant]);
  if($hooks){$body.='<div class="table-wrap"><table><thead><tr><th scope="col">Webhook</th><th scope="col">Eventi</th><th scope="col">Ultima consegna</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';foreach($hooks as $w)$body.='<tr><td><strong>'.h($w['name']).'</strong><br><span class="muted">'.h($w['url']).'</span></td><td>'.h($w['events']).'</td><td>'.h($w['last_delivered_at']?:'mai').($w['last_error']?'<br><span class="muted">'.h($w['last_error']).'</span>':'').'</td><td>'.status_badge((string)$w['status']).'</td><td>'.($w['status']==='active'?'<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="revoke_webhook"><input type="hidden" name="webhook_id" value="'.(int)$w['id'].'"><button class="btn secondary">Revoca</button></form>':'—').'</td></tr>';$body.='</tbody></table></div>';}
 }
 $q=trim((string)($_GET['q']??''));$status=(string)($_GET['status']??'');$type=(string)($_GET['record_type']??'');
 $sql='SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND module=?';$params=[$tenant,$module];
 if(in_array($status,$def['statuses'],true)){$sql.=' AND status=?';$params[]=$status;}
 if(in_array($type,$def['types'],true)){$sql.=' AND record_type=?';$params[]=$type;}
 if($q!==''){$sql.=' AND search_name LIKE ?';$params[]='%'.normalize_search($q).'%';}
 $all=fetch_all($pdo,$sql.' ORDER BY COALESCE(due_date,"9999-12-31"),created_at DESC LIMIT 500',$params);
 $rows=array_values(array_filter($all,fn($r)=>module_can_view($pdo,$config,$user,$context,$r)));
 [$page,$perPage,$offset]=pagination_params();$total=count($rows);$rows=array_slice($rows,$offset,$perPage);
 $statusOpts='<option value="">Tutti gli stati</option>';foreach($def['statuses'] as $st)$statusOpts.='<option value="'.h($st).'"'.($status===$st?' selected':'').'>'.h(module_status_label($st)).'</option>';
 $typeOpts='<option value="">Tutti i tipi</option>';foreach($def['types'] as $t)$typeOpts.='<option value="'.h($t).'"'.($type===$t?' selected':'').'>'.h(ucfirst(str_replace('_',' ',$t))).'</option>';
 $body.='<form method="get" class="toolbar mt-4" role="search"><input type="hidden" name="page" value="modules"><input type="hidden" name="module" value="'.h($module).'"><label>Cerca<input name="q" value="'.h($q).'"></label><label>Stato<select name="status">'.$statusOpts.'</select></label><label>Tipo<select name="record_type">'.$typeOpts.'</select></label><button class="btn secondary">Filtra</button></form>'.pagination_html('modules',$total,$page,$perPage,['module'=>$module,'q'=>$q,'status'=>$status,'record_type'=>$type]);
 $body.='<div class="table-wrap mt-3"><table><thead><tr><th>Tipo</th><th>Titolo</th><th>Stato</th><th>Scadenza</th><th>Importo/quantità</th><th>Riferimento</th></tr></thead><tbody>';
 foreach($rows as $r)$body.='<tr><td>'.h(ucfirst(str_replace('_',' ',(string)$r['record_type']))).'</td><td><a href="?page=modules&module='.h($module).'&record_id='.(int)$r['id'].'"><strong>'.h($r['title']).'</strong></a><div class="meta">'.h(mb_substr((string)$r['details'],0,160)).'</div></td><td><span class="pill">'.h(module_status_label((string)$r['status'])).'</span></td><td>'.h($r['due_date']??'').'</td><td>'.($r['amount_cents']!==null?number_format(((int)$r['amount_cents'])/100,2,',','.') . ' €':h(trim((string)($r['quantity']??'').' '.(string)($r['unit']??'')))).'</td><td>'.h($r['reference_code']??'').'</td></tr>';
 if(!$rows)$body.='<tr><td colspan="6">Nessun record visibile in questa area.</td></tr>';
 return $body.'</tbody></table></div></section>';
}
function totp_code(string $secret,int $time): string { $key='';$alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$buffer=0;$bits=0;foreach(str_split(strtoupper($secret)) as $c){$pos=strpos($alphabet,$c);if($pos===false)continue;$buffer=($buffer<<5)|$pos;$bits+=5;if($bits>=8){$bits-=8;$key.=chr(($buffer>>$bits)&255);}}$counter=pack('J',intdiv($time,30));$hash=hash_hmac('sha1',$counter,$key,true);$offset=ord($hash[19])&15;$code=((ord($hash[$offset])&127)<<24)|((ord($hash[$offset+1])&255)<<16)|((ord($hash[$offset+2])&255)<<8)|(ord($hash[$offset+3])&255);return str_pad((string)($code%1000000),6,'0',STR_PAD_LEFT); }
function totp_verify_counter(string $secret,string $code): ?int { $code=trim($code);foreach([-30,0,30] as $d){$t=time()+$d;if(hash_equals(totp_code($secret,$t),$code))return intdiv($t,30);}return null; }
function totp_verify(string $secret,string $code): bool { return totp_verify_counter($secret,$code)!==null; }
function require_current_password(PDO $pdo,array $config,int $identityId): void {
    $identity=fetch_one($pdo,'SELECT password_hash FROM '.table($config,'identities').' WHERE id=?',[$identityId]);
    if(!$identity||!password_verify((string)($_POST['current_password']??''),(string)$identity['password_hash']))throw new ValidationException('Password attuale non corretta.');
}
function mfa_secret(PDO $pdo,array $config,int $identityId): ?array { $row=fetch_one($pdo,'SELECT * FROM '.table($config,'identity_mfa').' WHERE identity_id=?',[$identityId]);if(!$row)return null;$data=json_decode((string)$row['secret_encrypted'],true);$plain=is_array($data)?openssl_decrypt(base64_decode((string)$data['ciphertext']),'aes-256-gcm',integration_crypt_key($config),OPENSSL_RAW_DATA,base64_decode((string)$data['iv']),base64_decode((string)$data['tag'])):false;return ['secret'=>$plain===false?'':$plain,'enabled'=>(int)$row['enabled'],'last_counter'=>isset($row['last_counter'])&&$row['last_counter']!==null?(int)$row['last_counter']:null]; }
function b64url_encode(string $bin): string { return rtrim(strtr(base64_encode($bin),'+/','-_'),'='); }
function b64url_decode(string $value): string { $value=strtr($value,'-_','+/');$pad=strlen($value)%4;if($pad)$value.=str_repeat('=',4-$pad);$out=base64_decode($value,true);if($out===false)throw new ValidationException('Codifica non valida.');return $out; }
function request_origin(): string { $host=(string)($_SERVER['HTTP_HOST']??'localhost');return (is_https()?'https':'http').'://'.$host; }
function request_rp_id(): string { return preg_replace('/:\d+$/','',(string)($_SERVER['HTTP_HOST']??'localhost')); }
function cbor_decode(string $bin,int &$offset=0): mixed {
 if($offset>=strlen($bin))throw new ValidationException('CBOR non valido.');
 $first=ord($bin[$offset++]);$major=$first>>5;$minor=$first&31;
 $read=function(int $n)use($bin,&$offset): int { if($offset+$n>strlen($bin))throw new ValidationException('CBOR non valido.');$v=0;for($i=0;$i<$n;$i++)$v=($v<<8)|ord($bin[$offset++]);return $v; };
 $length=match(true){$minor<24=>$minor,$minor===24=>$read(1),$minor===25=>$read(2),$minor===26=>$read(4),$minor===27=>$read(8),default=>throw new ValidationException('CBOR non supportato.')};
 if($major===0)return $length;
 if($major===1)return -1-$length;
 if($major===2||$major===3){if($offset+$length>strlen($bin))throw new ValidationException('CBOR non valido.');$v=substr($bin,$offset,$length);$offset+=$length;return $v;}
 if($major===4){$a=[];for($i=0;$i<$length;$i++)$a[]=cbor_decode($bin,$offset);return $a;}
 if($major===5){$a=[];for($i=0;$i<$length;$i++){$k=cbor_decode($bin,$offset);$a[$k]=cbor_decode($bin,$offset);}return $a;}
 if($major===7){if($minor===20)return false;if($minor===21)return true;if($minor===22)return null;return $length;}
 throw new ValidationException('CBOR non supportato.');
}
function der_length(int $len): string { if($len<128)return chr($len);$b='';while($len>0){$b=chr($len&255).$b;$len>>=8;}return chr(128|strlen($b)).$b; }
function der_tlv(int $tag,string $value): string { return chr($tag).der_length(strlen($value)).$value; }
function der_integer(string $bin): string { $bin=ltrim($bin,"\0");if($bin===''||(ord($bin[0])&128))$bin="\0".$bin;return der_tlv(2,$bin); }
function cose_key_to_pem(array $key): string {
 $kty=(int)($key[1]??0);$alg=(int)($key[3]??0);
 if($kty===2&&$alg===-7){$x=(string)($key[-2]??'');$y=(string)($key[-3]??'');if(strlen($x)!==32||strlen($y)!==32)throw new ValidationException('Chiave passkey EC non valida.');
  $algId=der_tlv(0x30,der_tlv(6,"\x2a\x86\x48\xce\x3d\x02\x01").der_tlv(6,"\x2a\x86\x48\xce\x3d\x03\x01\x07"));
  $spki=der_tlv(0x30,$algId.der_tlv(3,"\0\x04".$x.$y));}
 elseif($kty===3&&$alg===-257){$n=(string)($key[-1]??'');$e=(string)($key[-2]??'');if($n===''||$e==='')throw new ValidationException('Chiave passkey RSA non valida.');
  $algId=der_tlv(0x30,der_tlv(6,"\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01").der_tlv(5,''));
  $rsa=der_tlv(0x30,der_integer($n).der_integer($e));$spki=der_tlv(0x30,$algId.der_tlv(3,"\0".$rsa));}
 else throw new ValidationException('Algoritmo passkey non supportato: usare ES256 o RS256.');
 return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki),64,"\n")."-----END PUBLIC KEY-----\n";
}
function webauthn_parse_auth_data(string $authData): array {
 if(strlen($authData)<37)throw new ValidationException('Dati autenticatore non validi.');
 $rpHash=substr($authData,0,32);$flags=ord($authData[32]);$signCount=unpack('N',substr($authData,33,4))[1];
 if(!hash_equals(hash('sha256',request_rp_id(),true),$rpHash))throw new ValidationException('Passkey non valida per questo dominio.');
 if(!($flags&1))throw new ValidationException('Presenza utente passkey non verificata.');
 $result=['flags'=>$flags,'sign_count'=>$signCount,'credential_id'=>null,'public_key_pem'=>null,'algorithm'=>null];
 if($flags&64){if(strlen($authData)<55)throw new ValidationException('Dati registrazione passkey non validi.');$credLen=unpack('n',substr($authData,53,2))[1];$offset=55;
  if($offset+$credLen>strlen($authData))throw new ValidationException('Credenziale passkey non valida.');
  $result['credential_id']=substr($authData,$offset,$credLen);$offset+=$credLen;$key=cbor_decode($authData,$offset);
  if(!is_array($key))throw new ValidationException('Chiave passkey non valida.');
  $result['public_key_pem']=cose_key_to_pem($key);$result['algorithm']=(int)($key[3]??0);}
 return $result;
}
function webauthn_verify_client_data(string $json,string $type,string $challenge): void {
 $data=json_decode($json,true);if(!is_array($data)||($data['type']??'')!==$type)throw new ValidationException('Risposta passkey non valida.');
 if(!hash_equals($challenge,(string)($data['challenge']??'')))throw new ValidationException('Sfida passkey scaduta o non valida.');
 if(($data['origin']??'')!==request_origin())throw new ValidationException('Origine passkey non valida.');
}
function identity_session_record(PDO $pdo,array $config,int $identityId): int {
 $ua=(string)($_SERVER['HTTP_USER_AGENT']??'');$label=preg_match('/iPhone|iPad/',$ua)?'Dispositivo Apple':(preg_match('/Android/',$ua)?'Dispositivo Android':(preg_match('/Windows/',$ua)?'Computer Windows':(preg_match('/Macintosh/',$ua)?'Computer Mac':'Browser')));
 execute_sql($pdo,'INSERT INTO '.table($config,'identity_sessions').' (identity_id,session_hash,device_label,ip_hash,user_agent_hash,created_at,last_seen_at) VALUES (?,?,?,?,?,?,?)',[$identityId,hash('sha256',session_id()),$label,hash('sha256',(string)($_SERVER['REMOTE_ADDR']??'')),hash('sha256',$ua),now(),now()]);
 return (int)$pdo->lastInsertId();
}
function recovery_code_consume(PDO $pdo,array $config,int $identityId,string $code): bool {
 $normalized=strtoupper(preg_replace('/[^A-Z0-9]/','',$code));if(strlen($normalized)<10)return false;
 $row=fetch_one($pdo,'SELECT id FROM '.table($config,'identity_recovery_codes').' WHERE identity_id=? AND code_hash=? AND used_at IS NULL',[$identityId,hash('sha256',$normalized)]);
 if(!$row)return false;execute_sql($pdo,'UPDATE '.table($config,'identity_recovery_codes').' SET used_at=? WHERE id=?',[now(),(int)$row['id']]);return true;
}
function vapid_public_key(PDO $pdo,array $config): string {
 $public=setting($pdo,$config,'vapid_public_key');if($public)return $public;
 $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);if(!$key)return '';
 $details=openssl_pkey_get_details($key);$x=str_pad($details['ec']['x'],32,"\0",STR_PAD_LEFT);$y=str_pad($details['ec']['y'],32,"\0",STR_PAD_LEFT);$public=b64url_encode("\x04".$x.$y);
 openssl_pkey_export($key,$private);$iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($private,'aes-256-gcm',integration_crypt_key($config),OPENSSL_RAW_DATA,$iv,$tag);
 setting($pdo,$config,'vapid_public_key',$public);setting($pdo,$config,'vapid_private_key_encrypted',json_encode(['iv'=>base64_encode($iv),'tag'=>base64_encode($tag),'ciphertext'=>base64_encode($cipher)]));
 return $public;
}
function security_page(PDO $pdo,array $config,array $user,array $context): string {
 $mfa=mfa_secret($pdo,$config,(int)$user['id']);$pending=(string)($_SESSION['mfa_pending_secret']??'');
 $body=page_header($context,'Sicurezza account','Identità, dispositivi e accessibilità · '.$context['tenant_name']);
 if(impersonation_state())$body.='<div class="alert error" role="alert"><strong>Impersonificazione attiva.</strong> Cambio password, MFA, passkey, codici di recupero e revoca sessioni sono bloccati.</div>';
 $body.='<nav class="subnav" aria-label="Sezioni sicurezza"><a href="#mfa">MFA</a><a href="#passkey">Passkey</a><a href="#recupero">Recupero</a><a href="#sessioni">Sessioni</a><a href="#notifiche">Notifiche</a><a href="#accessibilita">Accessibilità</a></nav>';
 $body.='<section class="section" id="mfa"><h2>Autenticazione a più fattori</h2><p>Stato: <strong>'.($mfa&&$mfa['enabled']?'MFA TOTP attiva':'MFA TOTP non attiva').'</strong>. Il segreto è cifrato e il codice è richiesto al login.</p>';
 if($pending)$body.='<div class="alert info">Segreto TOTP da inserire nell’app autenticatore: <code>'.h($pending).'</code><form method="post" class="inline-form mt-3">'.csrf_field().'<input type="hidden" name="action" value="enable_mfa"><label>Password attuale<input type="password" name="current_password" required autocomplete="current-password"></label><label>Codice a 6 cifre<input name="mfa_code" required pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code"></label><button class="btn primary">Attiva MFA</button></form></div>';
 $body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="setup_mfa"><label>Password attuale<input type="password" name="current_password" required autocomplete="current-password"></label><button class="btn secondary">Genera segreto MFA</button></form>';
 if($mfa&&$mfa['enabled'])$body.=' <form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="disable_mfa"><label>Password attuale<input type="password" name="current_password" required autocomplete="current-password"></label><label>Codice MFA<input name="mfa_code" required pattern="[0-9]{6}" autocomplete="one-time-code"></label><button class="btn danger">Disattiva MFA</button></form>';
 $body.='</section>';
 $passkeys=fetch_all($pdo,'SELECT * FROM '.table($config,'webauthn_credentials').' WHERE identity_id=? AND revoked_at IS NULL ORDER BY created_at DESC',[(int)$user['id']]);
 $body.='<section class="section" id="passkey"><h2>Passkey / WebAuthn</h2><p>Accesso con biometria o PIN del dispositivo, senza password. Richiede browser compatibile e contesto sicuro HTTPS, salvo ambiente locale di test. La chiave privata resta sul dispositivo.</p><div class="table-wrap"><table><thead><tr><th>Dispositivo</th><th>Creata</th><th>Ultimo uso</th><th>Azione</th></tr></thead><tbody>';
 foreach($passkeys as $pk)$body.='<tr><td>'.h($pk['device_label']).'</td><td>'.h($pk['created_at']).'</td><td>'.h($pk['last_used_at']??'—').'</td><td><form method="post">'.csrf_field().'<input type="hidden" name="action" value="revoke_passkey"><input type="hidden" name="credential_id" value="'.(int)$pk['id'].'"><button class="btn danger">Revoca</button></form></td></tr>';
 if(!$passkeys)$body.='<tr><td colspan="4">Nessuna passkey registrata.</td></tr>';
 $body.='</tbody></table></div><div class="inline-form mt-3"><label>Nome dispositivo<input id="passkey-label" value="Dispositivo personale" maxlength="120"></label><button class="btn primary" type="button" data-passkey-register data-csrf="'.h(csrf_token()).'">Registra passkey</button></div><p class="muted" data-passkey-status role="status" aria-live="polite"></p></section>';
 $recoveryCount=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'identity_recovery_codes').' WHERE identity_id=? AND used_at IS NULL',[(int)$user['id']])['c']??0);
 $body.='<section class="section" id="recupero"><h2>Codici di recupero</h2><p>Codici monouso disponibili: <strong>'.$recoveryCount.'</strong>. Conserva i codici fuori dal dispositivo. Generarne di nuovi invalida i precedenti.</p>';
 if(!empty($_SESSION['recovery_codes_once'])){$body.='<div class="alert info"><strong>Codici da conservare ora:</strong><br><code>'.h(implode(' · ',$_SESSION['recovery_codes_once'])).'</code></div>';unset($_SESSION['recovery_codes_once']);}
 $body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="generate_recovery_codes"><label>Password attuale<input type="password" name="current_password" required autocomplete="current-password"></label><button class="btn secondary">Genera 10 codici</button></form><p class="muted">Al login, se MFA è attiva, un codice di recupero può sostituire il codice TOTP una sola volta. Per password dimenticata senza codici, la segreteria può emettere un nuovo invito monouso dopo verifica identità.</p></section>';
 $sessions=fetch_all($pdo,'SELECT * FROM '.table($config,'identity_sessions').' WHERE identity_id=? AND revoked_at IS NULL ORDER BY last_seen_at DESC LIMIT 20',[(int)$user['id']]);
 $body.='<section class="section" id="sessioni"><h2>Sessioni e dispositivi</h2><div class="table-wrap"><table><thead><tr><th>Dispositivo</th><th>Accesso</th><th>Ultima attività</th><th>Azione</th></tr></thead><tbody>';
 foreach($sessions as $sess){$current=hash_equals((string)$sess['session_hash'],hash('sha256',session_id()));$body.='<tr><td>'.h($sess['device_label']).($current?' <span class="pill">Questa sessione</span>':'').'</td><td>'.h($sess['created_at']).'</td><td>'.h($sess['last_seen_at']).'</td><td>'.($current?'':'<form method="post">'.csrf_field().'<input type="hidden" name="action" value="revoke_session"><input type="hidden" name="session_id" value="'.(int)$sess['id'].'"><button class="btn danger">Revoca</button></form>').'</td></tr>';}
 if(!$sessions)$body.='<tr><td colspan="4">Nessuna sessione registrata.</td></tr>';
 $body.='</tbody></table></div><form method="post" class="mt-3">'.csrf_field().'<input type="hidden" name="action" value="revoke_other_sessions"><button class="btn secondary">Revoca tutte le altre sessioni</button></form></section>';
 $pushCount=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'push_subscriptions').' WHERE identity_id=? AND revoked_at IS NULL',[(int)$user['id']])['c']??0);
 $body.='<section class="section" id="notifiche"><h2>App installabile e notifiche</h2><p>Installa Jisshi dal browser per accesso rapido multi-scuola. Offline sono disponibili solo interfaccia e risorse locali: dati scolastici autenticati non vengono memorizzati nella cache. Notifiche predisposte su '.$pushCount.' dispositivo/i, con testi generici senza voti, note o dati sanitari in schermata di blocco.</p><div class="action-row"><button class="btn secondary" type="button" data-install-app hidden>Installa app</button><button class="btn secondary" type="button" data-push-subscribe data-csrf="'.h(csrf_token()).'" data-vapid="'.h(vapid_public_key($pdo,$config)).'">Attiva notifiche su questo dispositivo</button><button class="btn secondary" type="button" data-push-test>Prova notifica locale</button></div><p class="muted" data-pwa-status role="status" aria-live="polite"></p></section>';
 $body.='<section class="section" id="accessibilita"><h2>Accessibilità e tema</h2><p>Interfaccia progettata per tastiera, focus visibile, contrasto, riduzione movimento e target touch adeguati. La verifica con tecnologie assistive resta parte del processo di validazione.</p><div class="inline-form"><label>Tema<select data-theme-select><option value="auto">Sistema</option><option value="light">Chiaro</option><option value="dark">Scuro</option></select></label></div></section>';
 return $body;
}

function reference_record_filters(array $src): array {
    $f=[
        'q'=>trim((string)($src['ref_q']??'')),'source_id'=>(int)($src['ref_source_id']??0),
        'entry_type'=>in_array($src['ref_entry_type']??'',['school','study_track','subject','competition_class','municipality','province','region'],true)?$src['ref_entry_type']:'',
        'level_code'=>in_array($src['ref_level_code']??'',['infanzia','primaria','secondaria_1','secondaria_2','cpia','iefp','afam'],true)?$src['ref_level_code']:'',
        'school_type'=>in_array($src['ref_school_type']??'',['statale','paritaria','privata'],true)?$src['ref_school_type']:'',
        'region'=>trim((string)($src['ref_region']??'')),'province'=>trim((string)($src['ref_province']??'')),
        'study_track'=>trim((string)($src['ref_study_track']??'')),'primary'=>!empty($src['ref_primary'])?1:0,
        'page'=>max(1,(int)($src['ref_page']??1)),
    ];
    $where=['e.status=\'active\''];$params=[];
    if($f['source_id']>0){$where[]='e.source_id=?';$params[]=$f['source_id'];}
    else $where[]='s.status=\'active\'';
    if($f['entry_type']!==''){$where[]='e.entry_type=?';$params[]=$f['entry_type'];}
    if($f['level_code']!==''){$where[]='e.level_code=?';$params[]=$f['level_code'];}
    if($f['school_type']!==''){$where[]='e.school_type=?';$params[]=$f['school_type'];}
    if($f['region']!==''){$where[]='e.region LIKE ?';$params[]='%'.$f['region'].'%';}
    if($f['province']!==''){$where[]='e.province LIKE ?';$params[]='%'.$f['province'].'%';}
    if($f['study_track']!==''){$where[]='e.study_track LIKE ?';$params[]='%'.$f['study_track'].'%';}
    if($f['primary'])$where[]='e.is_primary_site=1';
    if($f['q']!==''){$where[]='(e.code LIKE ? OR e.search_name LIKE ?)';$params[]='%'.strtoupper($f['q']).'%';$params[]='%'.normalize_search($f['q']).'%';}
    return [$where,$params,$f];
}
function reference_browser_html(PDO $pdo,array $config): string {
    $tab=(string)($_GET['ref_tab']??'datasets');if(!in_array($tab,['datasets','records','history'],true))$tab='datasets';
    $html='<nav class="subnav" aria-label="Consultazione riferimenti">'
        .'<a href="?page=platform&view=references&ref_tab=datasets"'.($tab==='datasets'?' class="active" aria-current="page"':'').'>Dataset e importazioni</a>'
        .'<a href="?page=platform&view=references&ref_tab=records"'.($tab==='records'?' class="active" aria-current="page"':'').'>Record normalizzati</a>'
        .'<a href="?page=platform&view=references&ref_tab=history"'.($tab==='history'?' class="active" aria-current="page"':'').'>Storico e rollback</a></nav>';
    if($tab==='records'){
        [$where,$params,$f]=reference_record_filters($_GET);
        $from=' FROM '.table($config,'reference_entries').' e JOIN '.table($config,'reference_sources').' s ON s.id=e.source_id WHERE '.implode(' AND ',$where);
        $total=(int)(fetch_one($pdo,'SELECT COUNT(*) c'.$from,$params)['c']??0);
        $perPage=25;$pages=max(1,(int)ceil($total/$perPage));$page=min($f['page'],$pages);$offset=($page-1)*$perPage;
        $rows=fetch_all($pdo,'SELECT e.*,s.code source_code,s.version source_version,s.status source_status'.$from.' ORDER BY e.code,e.name LIMIT '.$perPage.' OFFSET '.$offset,$params);
        $sources=fetch_all($pdo,'SELECT id,code,version,status FROM '.table($config,'reference_sources').' ORDER BY created_at DESC LIMIT 100');
        $sourceOptions='<option value="0">Fonti attive</option>';
        foreach($sources as $src)$sourceOptions.='<option value="'.(int)$src['id'].'"'.($f['source_id']===(int)$src['id']?' selected':'').'>'.h($src['code'].' '.$src['version'].' · '.$src['status']).'</option>';
        $levelOptions='<option value="">Tutti gli ordini</option>';
        foreach(['infanzia'=>'Infanzia','primaria'=>'Primaria','secondaria_1'=>'Secondaria I grado','secondaria_2'=>'Secondaria II grado','cpia'=>'CPIA','iefp'=>'IeFP','afam'=>'AFAM'] as $k=>$v)$levelOptions.='<option value="'.$k.'"'.($f['level_code']===$k?' selected':'').'>'.$v.'</option>';
        $typeOptions='<option value="">Tutte le tipologie</option>';
        foreach(['statale'=>'Statale','paritaria'=>'Paritaria','privata'=>'Privata'] as $k=>$v)$typeOptions.='<option value="'.$k.'"'.($f['school_type']===$k?' selected':'').'>'.$v.'</option>';
        $entryOptions='<option value="">Tutti i record</option>';
        foreach(['school'=>'Istituzioni/plessi','study_track'=>'Indirizzi/opzioni','subject'=>'Materie','competition_class'=>'Classi di concorso','municipality'=>'Comuni','province'=>'Province','region'=>'Regioni'] as $k=>$v)$entryOptions.='<option value="'.$k.'"'.($f['entry_type']===$k?' selected':'').'>'.$v.'</option>';
        $html.='<h3>Record normalizzati</h3><p class="muted">Consultazione in sola lettura delle tabelle di riferimento. Nessun dato personale è presente in questi record.</p>'
            .'<form method="get"><input type="hidden" name="page" value="platform"><input type="hidden" name="view" value="references"><input type="hidden" name="ref_tab" value="records"><div class="form">'
            .'<label>Cerca codice meccanografico o denominazione<input name="ref_q" value="'.h($f['q']).'"></label>'
            .'<label>Fonte / versione<select name="ref_source_id">'.$sourceOptions.'</select></label>'
            .'<label>Tipo record<select name="ref_entry_type">'.$entryOptions.'</select></label>'
            .'<label>Ordine<select name="ref_level_code">'.$levelOptions.'</select></label>'
            .'<label>Tipologia scuola<select name="ref_school_type">'.$typeOptions.'</select></label>'
            .'<label>Regione<input name="ref_region" value="'.h($f['region']).'"></label>'
            .'<label>Provincia<input name="ref_province" value="'.h($f['province']).'"></label>'
            .'<label>Indirizzo / opzione<input name="ref_study_track" value="'.h($f['study_track']).'"></label>'
            .'<label class="checkbox"><input type="checkbox" name="ref_primary" value="1"'.($f['primary']?' checked':'').'> Solo sedi principali</label>'
            .'</div><div class="actions"><a class="btn ghost" href="?page=platform&view=references&ref_tab=records">Azzera filtri</a><button class="btn primary">Cerca</button></div></form>';
        $exportFields='';
        foreach(['ref_q','ref_source_id','ref_entry_type','ref_level_code','ref_school_type','ref_region','ref_province','ref_study_track','ref_primary'] as $k)$exportFields.='<input type="hidden" name="'.$k.'" value="'.h((string)($_GET[$k]??'')).'">';
        $html.='<form method="post" action="?route=reference_export" class="inline-form mt-3">'.csrf_field().$exportFields.'<button class="btn secondary">Export CSV controllato (max 5.000 record, senza dati personali)</button></form>'
            .'<p class="muted mt-3">'.$total.' record · pagina '.$page.' di '.$pages.'</p>'
            .'<div class="table-wrap"><table><thead><tr><th>Codice</th><th>Denominazione</th><th>Ordine / indirizzo</th><th>Comune</th><th>Istituto principale</th><th>Fonte</th><th>Dettaglio</th></tr></thead><tbody>';
        foreach($rows as $r){
            $html.='<tr><td><code>'.h($r['code']).'</code>'.((int)$r['is_primary_site']?' <span class="badge">Sede principale</span>':'').'</td><td><strong>'.h($r['name']).'</strong><br><span class="muted">'.h(trim(($r['entry_type']??'').' · '.($r['school_type']??''))).'</span></td>'
                .'<td>'.h(trim(($r['level_code']??'').' · '.($r['study_track']??''),' ·')).'</td><td>'.h(trim(($r['municipality']??'').' '.($r['province']??'').' '.($r['region']??''))).'</td>'
                .'<td>'.h($r['parent_code']?:'—').'</td><td>'.h($r['source_code'].' '.$r['source_version']).'</td>'
                .'<td><a class="btn secondary" href="?page=platform&view=references&ref_tab=records&entry_id='.(int)$r['id'].'">Apri</a></td></tr>';
        }
        if(!$rows)$html.='<tr><td colspan="7">Nessun record corrisponde ai filtri.</td></tr>';
        $html.='</tbody></table></div>';
        $query=$_GET;unset($query['entry_id']);
        $html.='<nav class="pagination" aria-label="Pagine record">';
        if($page>1){$query['ref_page']=$page-1;$html.='<a class="btn secondary" href="?'.h(http_build_query($query)).'">Precedente</a>';}
        if($page<$pages){$query['ref_page']=$page+1;$html.='<a class="btn secondary" href="?'.h(http_build_query($query)).'">Successiva</a>';}
        $html.='</nav>';
        $entryId=(int)($_GET['entry_id']??0);
        if($entryId>0){
            $entry=fetch_one($pdo,'SELECT e.*,s.code source_code,s.name source_name,s.version source_version,s.data_date,s.license,s.checksum,s.source_url,s.format,s.status source_status FROM '.table($config,'reference_entries').' e JOIN '.table($config,'reference_sources').' s ON s.id=e.source_id WHERE e.id=?',[$entryId]);
            if($entry){
                $parent=!empty($entry['parent_code'])?fetch_one($pdo,'SELECT id,code,name FROM '.table($config,'reference_entries').' WHERE source_id=? AND code=? LIMIT 1',[(int)$entry['source_id'],$entry['parent_code']]):null;
                $children=fetch_all($pdo,'SELECT id,code,name,level_code,municipality FROM '.table($config,'reference_entries').' WHERE source_id=? AND parent_code=? ORDER BY code LIMIT 100',[(int)$entry['source_id'],$entry['code']]);
                $versions=fetch_all($pdo,'SELECT e.id,s.code source_code,s.version,s.status,s.created_at FROM '.table($config,'reference_entries').' e JOIN '.table($config,'reference_sources').' s ON s.id=e.source_id WHERE e.entry_type=? AND e.code=? ORDER BY s.created_at DESC LIMIT 20',[$entry['entry_type'],$entry['code']]);
                $meta=json_decode((string)($entry['metadata']??''),true);$metaHtml='';
                if(is_array($meta))foreach(array_intersect_key($meta,array_flip(['annoscolastico','areageografica','descrizionecaratteristicascuola','descrizionetipologiagradoistruzionescuola','indicazionesededirettivo','indicazionesedeomnicomprensivo','sedescolastica'])) as $k=>$v)$metaHtml.='<li><strong>'.h($k).':</strong> '.h((string)$v).'</li>';
                $html.='<article class="card panel mt-4"><h3>'.h($entry['name']).'</h3><p><code>'.h($entry['code']).'</code> · '.h($entry['entry_type']).' · '.h($entry['school_type']?:'tipologia non indicata').'</p><dl class="detail-list">'
                    .'<dt>Ordine / indirizzo</dt><dd>'.h(trim(($entry['level_code']??'').' · '.($entry['study_track']??''),' ·')?:'—').'</dd>'
                    .'<dt>Sede</dt><dd>'.h(trim(($entry['address']??'').' '.($entry['postal_code']??'').' '.($entry['municipality']??'').' '.($entry['province']??'').' '.($entry['region']??''))?:'—').'</dd>'
                    .'<dt>Codice comune</dt><dd>'.h($entry['municipality_code']?:'—').'</dd>'
                    .'<dt>Sede principale</dt><dd>'.((int)$entry['is_primary_site']?'Sì':'No').'</dd>'
                    .'<dt>Istituto principale</dt><dd>'.($parent?'<a href="?page=platform&view=references&ref_tab=records&entry_id='.(int)$parent['id'].'">'.h($parent['code'].' · '.$parent['name']).'</a>':h($entry['parent_code']?:'—')).'</dd>'
                    .'<dt>Provenienza</dt><dd>'.h($entry['source_name'].' · '.$entry['source_code'].' '.$entry['source_version'].' · '.($entry['data_date']?:'data non indicata').' · formato '.($entry['format']?:'non indicato')).'</dd>'
                    .'<dt>Licenza / checksum</dt><dd>'.h($entry['license']?:'—').' · <code>'.h($entry['checksum']).'</code></dd>'
                    .'<dt>Hash record</dt><dd><code>'.h($entry['entry_hash']?:'—').'</code></dd></dl>'
                    .($metaHtml?'<h4>Metadati ufficiali</h4><ul>'.$metaHtml.'</ul>':'');
                if($children){$html.='<h4>Plessi / record collegati ('.count($children).')</h4><ul>';foreach($children as $c)$html.='<li><a href="?page=platform&view=references&ref_tab=records&entry_id='.(int)$c['id'].'"><code>'.h($c['code']).'</code> '.h($c['name']).'</a> <span class="muted">'.h(trim(($c['level_code']??'').' · '.($c['municipality']??''),' ·')).'</span></li>';$html.='</ul>';}
                if($versions){$html.='<h4>Versioni del record</h4><ul>';foreach($versions as $v)$html.='<li><a href="?page=platform&view=references&ref_tab=records&entry_id='.(int)$v['id'].'">'.h($v['source_code'].' '.$v['version'].' · '.$v['status'].' · '.$v['created_at']).'</a></li>';$html.='</ul>';}
                $html.='</article>';
            }
        }
    }
    if($tab==='history'){
        $sources=fetch_all($pdo,'SELECT s.*,COUNT(e.id) entries FROM '.table($config,'reference_sources').' s LEFT JOIN '.table($config,'reference_entries').' e ON e.source_id=s.id GROUP BY s.id ORDER BY s.created_at DESC LIMIT 100');
        $html.='<h3>Storico importazioni e versioni</h3><div class="table-wrap"><table><thead><tr><th>Dataset</th><th>Versione / data</th><th>Stato</th><th>Record</th><th>Provenienza e licenza</th><th>Checksum</th><th>Importata</th><th>Azione</th></tr></thead><tbody>';
        foreach($sources as $src){
            $html.='<tr><td><strong>'.h($src['name']).'</strong><br><span class="muted">'.h($src['code']).'</span></td><td>'.h($src['version'].' · '.($src['data_date']?:'data non indicata')).'</td><td><span class="badge">'.h($src['status']).'</span></td><td>'.(int)$src['entries'].'</td>'
                .'<td>'.h(($src['format']?:'formato non indicato').' · '.($src['license']?:'licenza non indicata')).($src['source_url']?'<br><a href="'.h($src['source_url']).'" rel="noopener noreferrer">Origine ufficiale</a>':'').'</td>'
                .'<td><code title="'.h($src['checksum']).'">'.h(substr($src['checksum'],0,16)).'…</code></td><td>'.h($src['created_at']).'</td><td>'
                .'<a class="btn secondary" href="?page=platform&view=references&ref_tab=records&ref_source_id='.(int)$src['id'].'">Record</a>';
            if($src['status']==='archived')$html.=' <form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="rollback_reference"><input type="hidden" name="dataset_code" value="'.h($src['code']).'"><button class="btn ghost">Rollback a questa linea</button></form>';
            $html.='</td></tr>';
        }
        if(!$sources)$html.='<tr><td colspan="8">Nessuna importazione registrata.</td></tr>';
        $html.='</tbody></table></div>';
        $events=fetch_all($pdo,'SELECT action,details,created_at FROM '.table($config,'audit').' WHERE action LIKE \'reference_%\' ORDER BY created_at DESC LIMIT 50');
        $html.='<h3>Eventi importazione</h3><div class="table-wrap"><table><thead><tr><th>Quando</th><th>Evento</th><th>Dettagli</th></tr></thead><tbody>';
        foreach($events as $e)$html.='<tr><td>'.h($e['created_at']).'</td><td>'.h($e['action']).'</td><td>'.h($e['details']).'</td></tr>';
        if(!$events)$html.='<tr><td colspan="3">Nessun evento registrato.</td></tr>';
        $html.='</tbody></table></div>';
    }
    return $html;
}

function user_security_summary(PDO $pdo,array $config,int $identityId): array {
    $mfa=fetch_one($pdo,'SELECT enabled FROM '.table($config,'identity_mfa').' WHERE identity_id=?',[$identityId]);
    $passkeys=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'webauthn_credentials').' WHERE identity_id=? AND revoked_at IS NULL',[$identityId])['c']??0);
    $sessions=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'identity_sessions').' WHERE identity_id=? AND revoked_at IS NULL',[$identityId])['c']??0);
    return ['mfa'=>!empty($mfa['enabled']),'passkeys'=>$passkeys,'sessions'=>$sessions];
}
function create_reset_link(PDO $pdo,array $config,int $identityId,int $createdBy,?int $tenantId=null): string {
    $raw=token(32);
    execute_sql($pdo,'UPDATE '.table($config,'identity_reset_tokens').' SET used_at=? WHERE identity_id=? AND used_at IS NULL',[now(),$identityId]);
    execute_sql($pdo,'INSERT INTO '.table($config,'identity_reset_tokens').' (identity_id,token_hash,created_by,expires_at,created_at) VALUES (?,?,?,?,?)',[$identityId,hash('sha256',$raw),$createdBy,date('Y-m-d H:i:s',time()+86400),now()]);
    execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[now(),$identityId]);
    audit($pdo,$config,$tenantId,$createdBy,'user_reset_link_created','target='.$identityId);
    $host=(string)($_SERVER['HTTP_HOST']??'localhost'); if(!preg_match('/^[A-Za-z0-9.-]+(?::[0-9]{1,5})?$/',$host))$host='localhost';
    return (is_https()?'https':'http').'://'.$host.($_SERVER['SCRIPT_NAME']??'/index.php').'?page=reset&token='.urlencode($raw);
}
function reset_flash_html(): string {
    if(empty($_SESSION['reset_link']))return ''; $link=(string)$_SESSION['reset_link']; unset($_SESSION['reset_link']);
    return '<div class="alert info"><strong>Link di reset sicuro monouso, valido 24 ore.</strong><br><code>'.h($link).'</code><br>Le sessioni esistenti sono state revocate. Consegnalo solo alla persona interessata; non verrà mostrato di nuovo.</div>';
}
function user_import_preview_from_upload(bool $global): array {
    if(empty($_FILES['csv']['tmp_name'])||!is_uploaded_file($_FILES['csv']['tmp_name']))throw new ValidationException('Seleziona un file CSV.');
    if((int)($_FILES['csv']['size']??0)>2*1024*1024)throw new ValidationException('File CSV troppo grande: massimo 2 MB.');
    $content=file_get_contents($_FILES['csv']['tmp_name']); if($content===false)throw new ValidationException('File CSV non leggibile.');
    $lines=preg_split('/\r\n|\r|\n/',trim($content))?:[]; if(count($lines)<2||count($lines)>1001)throw new ValidationException('CSV deve contenere intestazione e da 1 a 1.000 righe.');
    $delimiter=str_contains($lines[0],';')?';':','; $headers=array_map(fn($h)=>normalize_search(trim((string)$h)),str_getcsv($lines[0],$delimiter));
    $map=[]; foreach($headers as $i=>$h)$map[$h]=$i;
    foreach(['nome','cognome','email','ruolo'] as $required)if(!isset($map[$required]))throw new ValidationException('Intestazione CSV mancante: '.$required.'.');
    if($global&&!isset($map['codice_scuola']))throw new ValidationException('Intestazione CSV mancante: codice_scuola.');
    $rows=[];$seen=[];
    foreach(array_slice($lines,1) as $idx=>$line){if(trim($line)==='')continue;$cols=str_getcsv($line,$delimiter);$get=fn($k)=>trim((string)($cols[$map[$k]??-1]??''));
        $email=strtolower($get('email'));$role=strtolower($get('ruolo'));$role=['amministratore'=>'admin','segreteria'=>'secretary','docente'=>'teacher','genitore'=>'parent','tutore'=>'parent','studente'=>'student'][$role]??$role;
        $errors=[]; if(!filter_var($email,FILTER_VALIDATE_EMAIL))$errors[]='email non valida'; if(!in_array($role,['admin','secretary','teacher','parent','student'],true))$errors[]='ruolo non valido';
        $key=$email.'|'.$role.'|'.strtoupper($get('codice_scuola')); $duplicate=isset($seen[$key]); $seen[$key]=true;
        $rows[]=['line'=>$idx+2,'first_name'=>$get('nome'),'last_name'=>$get('cognome'),'email'=>$email,'role'=>$role,'tenant_code'=>strtoupper($get('codice_scuola')),'campus_code'=>strtoupper($get('codice_plesso')),'errors'=>$errors,'duplicate'=>$duplicate];
    }
    return $rows;
}
function users_management_html(PDO $pdo,array $config,array $user,?array $context=null): string {
    $global=$context===null; $tenant=$global?0:(int)$context['tenant_id'];
    $q=normalize_search((string)($_GET['q']??'')); $role=(string)($_GET['role']??''); $status=(string)($_GET['status']??''); $tenantFilter=$global?(int)($_GET['tenant_id']??0):$tenant; $campusFilter=(int)($_GET['campus_id']??0); $security=(string)($_GET['security']??'');
    [$page,$perPage,$offset]=pagination_params();
    $where='1=1';$params=[];
    if($tenantFilter){$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'memberships').' mf WHERE mf.identity_id=i.id AND mf.tenant_id=?)';$params[]=$tenantFilter;}
    if($role!==''){$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'memberships').' mf WHERE mf.identity_id=i.id AND mf.role=?'.($tenantFilter?' AND mf.tenant_id=?':'').')';$params[]=$role;if($tenantFilter)$params[]=$tenantFilter;}
    if($campusFilter){$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'memberships').' mf WHERE mf.identity_id=i.id AND mf.campus_id=?'.($tenantFilter?' AND mf.tenant_id=?':'').')';$params[]=$campusFilter;if($tenantFilter)$params[]=$tenantFilter;}
    if($status!==''){$where.=' AND i.status=?';$params[]=$status;}
    if($q!==''){$where.=' AND (LOWER(i.name) LIKE ? OR LOWER(i.email) LIKE ?)';$like='%'.$q.'%';array_push($params,$like,$like);}
    if($security==='mfa')$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'identity_mfa').' mf WHERE mf.identity_id=i.id AND mf.enabled=1)';
    if($security==='no_mfa')$where.=' AND NOT EXISTS(SELECT 1 FROM '.table($config,'identity_mfa').' mf WHERE mf.identity_id=i.id AND mf.enabled=1)';
    if($security==='passkey')$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'webauthn_credentials').' w WHERE w.identity_id=i.id AND w.revoked_at IS NULL)';
    $total=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'identities').' i WHERE '.$where,$params)['c']??0);
    $rows=fetch_all($pdo,'SELECT i.*,(SELECT COUNT(*) FROM '.table($config,'memberships').' m WHERE m.identity_id=i.id'.($tenantFilter?' AND m.tenant_id='.(int)$tenantFilter:'').') memberships,(SELECT GROUP_CONCAT(DISTINCT m.role ORDER BY m.role SEPARATOR \', \') FROM '.table($config,'memberships').' m WHERE m.identity_id=i.id'.($tenantFilter?' AND m.tenant_id='.(int)$tenantFilter:'').') roles,(SELECT COUNT(*) FROM '.table($config,'platform_roles').' pr WHERE pr.identity_id=i.id AND pr.role=\'superadmin\') is_superadmin FROM '.table($config,'identities').' i WHERE '.$where.' ORDER BY i.name,i.email LIMIT '.$perPage.' OFFSET '.$offset,$params);
    $tenants=platform_tenants($pdo,$config);
    $campuses=$tenant?fetch_all($pdo,'SELECT * FROM '.table($config,'campuses').' WHERE tenant_id=? ORDER BY is_primary DESC,name',[$tenant]):[];
    $basePage=$global?'platform':'people'; $baseView=$global?'users':'users';
    $body=reset_flash_html().invite_flash_html();
    $body.='<section class="section"><div class="section-heading"><div><h2>'.($global?'Utenti piattaforma':'Utenti della scuola').'</h2><p>Identità unica, membership, ruoli, plessi, sicurezza e qualità dati.</p></div><span class="pill">'.$total.' utenti</span></div>';
    $body.=filter_toolbar($basePage,'Cerca nome o email',['view'=>$baseView]);
    if($global)$body.='<label>Scuola<select name="tenant_id">'.select_options($tenants,'id','name',$tenantFilter?:null).'</select></label>';
    $body.='<label>Ruolo<select name="role"><option value="">Tutti</option>';foreach(['admin','secretary','teacher','parent','student'] as $r)$body.='<option value="'.$r.'"'.($role===$r?' selected':'').'>'.h(role_label($r)).'</option>';$body.='</select></label>';
    if(!$global)$body.='<label>Plesso<select name="campus_id">'.select_options($campuses,'id','name',$campusFilter?:null).'</select></label>';
    $body.='<label>Stato account<select name="status"><option value="">Tutti</option><option value="active"'.($status==='active'?' selected':'').'>Attivi</option><option value="suspended"'.($status==='suspended'?' selected':'').'>Sospesi</option></select></label>'
        .'<label>Sicurezza<select name="security"><option value="">Tutte</option><option value="mfa"'.($security==='mfa'?' selected':'').'>MFA attiva</option><option value="no_mfa"'.($security==='no_mfa'?' selected':'').'>Senza MFA</option><option value="passkey"'.($security==='passkey'?' selected':'').'>Con passkey</option></select></label>'
        .'<label>Per pagina<select name="per_page">';foreach([25,50,100] as $n)$body.='<option value="'.$n.'"'.($perPage===$n?' selected':'').'>'.$n.'</option>';$body.='</select></label><button class="btn secondary">Filtra</button><a class="btn ghost" href="?page='.$basePage.'&view=users">Azzera</a></form>';
    $bulkAction=$global?'bulk_users':'bulk_memberships';
    $body.='<form method="post">'.csrf_field().'<input type="hidden" name="action" value="'.$bulkAction.'"><div class="table-wrap"><table><thead><tr><th scope="col">Seleziona</th><th scope="col">Utente</th><th scope="col">Ruoli</th><th scope="col">Membership</th><th scope="col">Sicurezza</th><th scope="col">Stato</th><th scope="col">Dettaglio</th></tr></thead><tbody>';
    foreach($rows as $r){$sec=user_security_summary($pdo,$config,(int)$r['id']);$roles=array_filter(array_map('trim',explode(',',(string)($r['roles']??''))));
        $body.='<tr><td><label class="sr-only" for="user-'.(int)$r['id'].'">Seleziona '.h($r['name']).'</label><input id="user-'.(int)$r['id'].'" type="checkbox" name="identity_ids[]" value="'.(int)$r['id'].'"></td><td><strong>'.h($r['name']).'</strong><br><span class="muted">'.h($r['email']).'</span>'.(!empty($r['is_superadmin'])?' <span class="badge warn">Superadmin</span>':'').'</td><td>'.h(implode(', ',array_map(fn($x)=>role_label($x),$roles))?:'—').'</td><td>'.(int)$r['memberships'].'</td><td>'.($sec['mfa']?'<span class="badge">MFA</span> ':'<span class="pill">No MFA</span> ').'<span class="pill">'.$sec['passkeys'].' passkey</span> <span class="pill">'.$sec['sessions'].' sessioni</span></td><td>'.status_badge((string)($r['status']??'active')).'</td><td><a class="btn secondary" href="?page='.$basePage.'&view=users&user_id='.(int)$r['id'].'">Apri</a></td></tr>';}
    if(!$rows)$body.='<tr><td colspan="7">'.empty_state('Nessun utente trovato','Modifica ricerca o filtri.').'</td></tr>';
    $body.='</tbody></table></div><div class="bulk-bar"><strong>Azioni sui selezionati</strong><label>Azione<select name="bulk_action">';
    if($global)$body.='<option value="activate">Attiva account</option><option value="suspend">Sospendi account</option><option value="revoke_sessions">Revoca sessioni</option>';
    else $body.='<option value="activate">Attiva ruoli in questa scuola</option><option value="suspend">Sospendi ruoli in questa scuola</option><option value="archive">Archivia ruoli in questa scuola</option><option value="revoke_sessions">Revoca sessioni</option>';
    $body.='</select></label><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo</label><button class="btn secondary">Applica</button></div></form>';
    $body.=pagination_html($basePage,$total,$page,$perPage,['view'=>'users','q'=>(string)($_GET['q']??''),'tenant_id'=>$tenantFilter,'role'=>$role,'status'=>$status,'campus_id'=>$campusFilter,'security'=>$security]).'</section>';
    // Invite + import/export + quality
    $body.='<section class="section"><h2>Invita utente</h2><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="'.($global?'platform_invite_user':'create_user').'">';
    if($global)$body.='<label>Scuola<select name="tenant_id" required>'.select_options(array_values(array_filter($tenants,fn($t)=>$t['status']==='active')),'id','name',null,'Seleziona scuola').'</select></label>';
    $body.='<label>Nome<input name="first_name" required></label><label>Cognome<input name="last_name" required></label><label>Email<input name="email" type="email" required></label><label>Ruolo<select name="role">';foreach(['admin','secretary','teacher','parent','student'] as $r)$body.='<option value="'.$r.'">'.h(role_label($r)).'</option>';$body.='</select></label>';
    if(!$global)$body.='<label>Ambito plesso<select name="campus_id">'.select_options($campuses,'id','name',null,'Tutta la scuola').'</select></label><label>Dal<input name="valid_from" type="date"></label><label>Al<input name="valid_to" type="date"></label>';
    $body.='</div><div class="actions"><span class="muted">Link monouso: la persona sceglie la propria password.</span><button class="btn primary">Crea invito</button></div></form></section>';
    $preview=$_SESSION[$global?'user_import_preview_global':'user_import_preview_tenant']??null;
    $body.='<section class="section"><h2>Importazione ed esportazione controllata</h2><p class="muted">CSV utenti con intestazioni <code>nome;cognome;email;ruolo'.($global?';codice_scuola':'').';codice_plesso</code>. Anteprima obbligatoria, massimo 1.000 righe e 2 MB. Export con formule neutralizzate e audit.</p>'
        .'<form method="post" enctype="multipart/form-data">'.csrf_field().'<input type="hidden" name="action" value="import_users_preview"><label>File CSV<input type="file" name="csv" accept=".csv,text/csv" required></label><div class="actions"><span></span><button class="btn secondary">Verifica importazione</button></div></form>'
        .'<form method="post" action="?route=export_users">'.csrf_field().($global?'<input type="hidden" name="tenant_id" value="'.$tenantFilter.'">':'').'<input type="hidden" name="role" value="'.h($role).'"><button class="btn secondary">Esporta utenti CSV</button></form>';
    if(is_array($preview)&&($global||(int)($preview['tenant_id']??0)===$tenant)){$prows=$preview['rows']??[];$errors=array_filter($prows,fn($r)=>!empty($r['errors']));$dups=array_filter($prows,fn($r)=>!empty($r['duplicate']));
        $body.='<h3>Anteprima importazione utenti</h3><p>'.count($prows).' righe · '.count($errors).' con errori · '.count($dups).' duplicati nel file.</p><div class="table-wrap"><table><thead><tr><th scope="col">Riga</th><th scope="col">Utente</th><th scope="col">Ruolo</th><th scope="col">Scuola</th><th scope="col">Esito</th></tr></thead><tbody>';
        foreach(array_slice($prows,0,100) as $r)$body.='<tr><td>'.(int)$r['line'].'</td><td>'.h(trim($r['first_name'].' '.$r['last_name']).' · '.$r['email']).'</td><td>'.h(role_label($r['role'])).'</td><td>'.h($r['tenant_code']?:($context['tenant_code']??'')).'</td><td>'.($r['errors']?'<span class="badge bad">'.h(implode('; ',$r['errors'])).'</span>':(!empty($r['duplicate'])?'<span class="badge warn">Duplicato nel file</span>':'<span class="badge">Valida</span>')).'</td></tr>';
        $body.='</tbody></table></div><form method="post"><div class="form">'.csrf_field().'<label class="checkbox full"><input type="checkbox" name="confirm" value="1" required> Confermo l’importazione delle righe valide come inviti</label></div><div class="actions"><button class="btn ghost" name="action" value="import_users_cancel">Annulla anteprima</button><button class="btn primary" name="action" value="import_users_commit">Conferma importazione</button></div></form>';}
    $body.='</section>';
    // Quality duplicates
    $dupWhere=$global?'1=1':'tenant_id='.(int)$tenant;
    $dupPeople=fetch_all($pdo,'SELECT search_name,birth_date,COUNT(*) c,COUNT(DISTINCT tenant_id) tenants FROM '.table($config,'people').' WHERE '.$dupWhere.' AND status=\'active\' GROUP BY search_name,birth_date HAVING COUNT(*)>1 ORDER BY c DESC LIMIT 30');
    $dupIdentities=fetch_all($pdo,'SELECT LOWER(name) normalized_name,COUNT(*) c FROM '.table($config,'identities').' GROUP BY LOWER(name) HAVING COUNT(*)>1 ORDER BY c DESC LIMIT 30');
    $noMembership=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'identities').' i WHERE NOT EXISTS(SELECT 1 FROM '.table($config,'memberships').' m WHERE m.identity_id=i.id) AND NOT EXISTS(SELECT 1 FROM '.table($config,'platform_roles').' pr WHERE pr.identity_id=i.id)')['c']??0);
    $body.='<section class="section"><h2>Qualità dati e duplicati</h2><div class="quality-grid"><div class="quality-card"><strong>'.count($dupPeople).'</strong><span>Gruppi anagrafiche simili</span></div><div class="quality-card"><strong>'.count($dupIdentities).'</strong><span>Nomi identità ripetuti</span></div><div class="quality-card"><strong>'.$noMembership.'</strong><span>Identità senza membership</span></div></div>';
    if(!$dupPeople&&!$dupIdentities)$body.='<p class="muted">Nessun possibile duplicato rilevato con i controlli automatici.</p>';
    foreach($dupPeople as $d)$body.='<div class="row"><div><strong>'.h($d['search_name']).'</strong><br><span class="muted">Data nascita: '.h($d['birth_date']?:'non indicata').' · '.(int)$d['tenants'].' scuole</span></div><span class="badge warn">'.(int)$d['c'].' schede</span></div>';
    foreach($dupIdentities as $d)$body.='<div class="row"><div><strong>'.h($d['normalized_name']).'</strong><br><span class="muted">Verifica email e membership prima di eventuali unioni manuali.</span></div><span class="badge warn">'.(int)$d['c'].' identità</span></div>';
    $body.='</section>';
    $userId=(int)($_GET['user_id']??0);
    if($userId)$body.=user_detail_html($pdo,$config,$user,$context,$userId);
    return $body;
}
function user_detail_html(PDO $pdo,array $config,array $actor,?array $context,int $identityId): string {
    $global=$context===null;$tenant=$global?0:(int)$context['tenant_id'];
    $identity=fetch_one($pdo,'SELECT i.*,(SELECT COUNT(*) FROM '.table($config,'platform_roles').' pr WHERE pr.identity_id=i.id AND pr.role=\'superadmin\') is_superadmin FROM '.table($config,'identities').' i WHERE i.id=?',[$identityId]);
    if(!$identity)return '<section class="section">'.empty_state('Utente non trovato','Controlla filtri o identificativo.').'</section>';
    if(!$global&&!fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=?',[$tenant,$identityId]))return '<section class="section">'.empty_state('Utente non presente in questa scuola','Il dettaglio è limitato alla scuola selezionata.').'</section>';
    $memberships=fetch_all($pdo,'SELECT m.*,t.name tenant_name,t.code tenant_code,t.status tenant_status,cp.name campus_name FROM '.table($config,'memberships').' m JOIN '.table($config,'tenants').' t ON t.id=m.tenant_id LEFT JOIN '.table($config,'campuses').' cp ON cp.id=m.campus_id AND cp.tenant_id=m.tenant_id WHERE m.identity_id=?'.($global?'':' AND m.tenant_id='.(int)$tenant).' ORDER BY t.name,m.role',[$identityId]);
    $people=fetch_all($pdo,'SELECT p.*,t.name tenant_name FROM '.table($config,'people').' p JOIN '.table($config,'tenants').' t ON t.id=p.tenant_id WHERE p.identity_id=?'.($global?'':' AND p.tenant_id='.(int)$tenant).' ORDER BY t.name',[$identityId]);
    $classes=fetch_all($pdo,'SELECT DISTINCT c.name class_name,t.name tenant_name,a.assignment_role,s.name subject_name FROM '.table($config,'assignments').' a JOIN '.table($config,'classes').' c ON c.id=a.class_id AND c.tenant_id=a.tenant_id JOIN '.table($config,'tenants').' t ON t.id=a.tenant_id LEFT JOIN '.table($config,'subjects').' s ON s.id=a.subject_id AND s.tenant_id=a.tenant_id WHERE a.identity_id=?'.($global?'':' AND a.tenant_id='.(int)$tenant).' ORDER BY t.name,c.name',[$identityId]);
    $relations=fetch_all($pdo,'SELECT g.relation,g.status,s.first_name,s.last_name,c.name class_name,t.name tenant_name FROM '.table($config,'guardians').' g JOIN '.table($config,'students').' s ON s.id=g.student_id AND s.tenant_id=g.tenant_id JOIN '.table($config,'tenants').' t ON t.id=g.tenant_id LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id WHERE g.identity_id=?'.($global?'':' AND g.tenant_id='.(int)$tenant).' ORDER BY t.name,s.last_name,s.first_name',[$identityId]);
    $studentLinks=fetch_all($pdo,'SELECT s.first_name,s.last_name,c.name class_name,t.name tenant_name FROM '.table($config,'students').' s JOIN '.table($config,'tenants').' t ON t.id=s.tenant_id LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id WHERE s.identity_id=?'.($global?'':' AND s.tenant_id='.(int)$tenant),[$identityId]);
    $invites=fetch_all($pdo,'SELECT inv.*,t.name tenant_name FROM '.table($config,'invitations').' inv JOIN '.table($config,'tenants').' t ON t.id=inv.tenant_id WHERE (inv.identity_id=? OR inv.email=?)'.($global?'':' AND inv.tenant_id='.(int)$tenant).' ORDER BY inv.created_at DESC LIMIT 30',[$identityId,$identity['email']]);
    $sec=user_security_summary($pdo,$config,$identityId);
    $passkeys=fetch_all($pdo,'SELECT id,device_label,created_at,last_used_at FROM '.table($config,'webauthn_credentials').' WHERE identity_id=? AND revoked_at IS NULL ORDER BY created_at DESC',[$identityId]);
    $sessions=fetch_all($pdo,'SELECT id,device_label,created_at,last_seen_at FROM '.table($config,'identity_sessions').' WHERE identity_id=? AND revoked_at IS NULL ORDER BY last_seen_at DESC LIMIT 30',[$identityId]);
    $auditRows=fetch_all($pdo,'SELECT a.*,t.name tenant_name FROM '.table($config,'audit').' a LEFT JOIN '.table($config,'tenants').' t ON t.id=a.tenant_id WHERE a.identity_id=?'.($global?'':' AND a.tenant_id='.(int)$tenant).' ORDER BY a.created_at DESC LIMIT 50',[$identityId]);
    $body='<section class="section detail-card"><div class="section-heading"><div><h2>'.h($identity['name']).'</h2><p>'.h($identity['email']).(!empty($identity['is_superadmin'])?' · Superadmin':'').'</p></div>'.status_badge((string)($identity['status']??'active')).'</div>'
        .'<div class="quality-grid"><div class="quality-card"><strong>'.count($memberships).'</strong><span>Membership</span></div><div class="quality-card"><strong>'.($sec['mfa']?'Attiva':'No').'</strong><span>MFA</span></div><div class="quality-card"><strong>'.$sec['passkeys'].'</strong><span>Passkey</span></div><div class="quality-card"><strong>'.$sec['sessions'].'</strong><span>Sessioni attive</span></div></div>';
    // Actions
    $body.='<h3>Azioni account</h3><div class="action-row">';
    if($global&&empty($identity['is_superadmin'])&&(int)$identity['id']!==(int)$actor['id']){
        $next=($identity['status']??'active')==='active'?'suspended':'active';
        $body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="user_identity_status"><input type="hidden" name="identity_id" value="'.$identityId.'"><input type="hidden" name="status" value="'.$next.'"><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo</label><button class="btn secondary">'.($next==='active'?'Attiva account':'Sospendi account').'</button></form>';
    }
    $body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="user_reset_link"><input type="hidden" name="identity_id" value="'.$identityId.'"><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo reset e revoca sessioni</label><button class="btn secondary">Genera reset sicuro</button></form>'
        .'<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="user_revoke_sessions"><input type="hidden" name="identity_id" value="'.$identityId.'"><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo</label><button class="btn secondary">Revoca sessioni</button></form>';
    if($global&&$sec['mfa'])$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="user_disable_mfa"><input type="hidden" name="identity_id" value="'.$identityId.'"><label>Password superadmin<input type="password" name="current_password" required autocomplete="current-password"></label><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo disattivazione MFA</label><button class="btn danger">Disattiva MFA</button></form>';
    $body.='</div>';
    // Impersonation only superadmin global or superadmin context, never target superadmin/self
    $canImpersonate=($global||!empty($context['superadmin_context']))&&empty($identity['is_superadmin'])&&(int)$identity['id']!==(int)$actor['id'];
    if($canImpersonate){
        $activeMemberships=array_values(array_filter($memberships,fn($m)=>$m['status']==='active'&&$m['tenant_status']==='active'));
        if($activeMemberships){$body.='<h3>Impersonificazione sicura</h3><p class="muted">Durata limitata, banner persistente, audit completo. Password, MFA, passkey e azioni sensibili/distruttive restano bloccate.</p><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="start_impersonation"><label>Scuola e ruolo<select name="membership_id" required>';foreach($activeMemberships as $m)$body.='<option value="'.(int)$m['id'].'">'.h($m['tenant_name'].' · '.role_label($m['role']).' · '.($m['campus_name']?:'Tutta la scuola')).'</option>';$body.='</select></label><label>Durata<select name="duration_minutes"><option value="5">5 minuti</option><option value="15" selected>15 minuti</option><option value="30">30 minuti</option><option value="60">60 minuti</option></select></label><label class="full">Motivo obbligatorio<textarea name="reason" required minlength="10" maxlength="300" placeholder="Es. Verifica segnalazione su registro classe"></textarea></label><label>Password superadmin<input type="password" name="current_password" required autocomplete="current-password"></label><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo avvio impersonificazione auditata</label></div><div class="actions"><span></span><button class="btn primary">Avvia impersonificazione</button></div></form>';}
    }
    $body.='<h3>Membership, ruoli e plessi</h3><div class="table-wrap"><table><thead><tr><th scope="col">Scuola</th><th scope="col">Ruolo</th><th scope="col">Plesso</th><th scope="col">Validità</th><th scope="col">Stato</th><th scope="col">Azione</th></tr></thead><tbody>';
    foreach($memberships as $m){$body.='<tr><td><strong>'.h($m['tenant_name']).'</strong><br><span class="muted">'.h($m['tenant_code']).'</span></td><td>'.h(role_label($m['role'])).'</td><td>'.h($m['campus_name']?:'Tutta la scuola').'</td><td>'.h(trim(($m['valid_from']??'').' – '.($m['valid_to']??''))?:'—').'</td><td>'.status_badge($m['status']).'</td><td>';
        if($global)$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="platform_membership_status"><input type="hidden" name="membership_id" value="'.(int)$m['id'].'"><input type="hidden" name="identity_id" value="'.$identityId.'"><label>Stato<select name="status"><option value="active"'.($m['status']==='active'?' selected':'').'>Attivo</option><option value="suspended"'.($m['status']==='suspended'?' selected':'').'>Sospeso</option><option value="archived"'.($m['status']==='archived'?' selected':'').'>Archiviato</option></select></label><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo</label><button class="btn secondary">Salva</button></form>';
        else $body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="update_membership_status"><input type="hidden" name="membership_id" value="'.(int)$m['id'].'"><input type="hidden" name="confirm_sensitive" value="1"><label>Stato<select name="status"><option value="active"'.($m['status']==='active'?' selected':'').'>Attivo</option><option value="suspended"'.($m['status']==='suspended'?' selected':'').'>Sospeso</option><option value="archived"'.($m['status']==='archived'?' selected':'').'>Archiviato</option></select></label><button class="btn secondary">Salva</button></form>';
        $body.='</td></tr>';}
    $body.='</tbody></table></div>';
    $body.='<h3>Anagrafiche collegate</h3>'; if(!$people)$body.='<p class="muted">Nessuna anagrafica collegata.</p>'; foreach($people as $person)$body.='<div class="row"><div><strong>'.h($person['first_name'].' '.$person['last_name']).'</strong><br><span class="muted">'.h($person['tenant_name'].' · '.$person['person_type']).'</span></div>'.status_badge($person['status']).'</div>';
    $body.='<h3>Classi e assegnazioni</h3>'; if(!$classes)$body.='<p class="muted">Nessuna assegnazione classe.</p>'; foreach($classes as $c)$body.='<div class="row"><div><strong>'.h($c['class_name']).'</strong><br><span class="muted">'.h(trim($c['tenant_name'].' · '.($c['subject_name']??'').' · '.($c['assignment_role']??''))).'</span></div></div>';
    $body.='<h3>Relazioni famiglia/studente</h3>'; if(!$relations&&!$studentLinks)$body.='<p class="muted">Nessuna relazione collegata.</p>';
    foreach($relations as $r)$body.='<div class="row"><div><strong>'.h($r['first_name'].' '.$r['last_name']).'</strong><br><span class="muted">'.h(trim($r['tenant_name'].' · '.$r['relation'].' · '.($r['class_name']??''))).'</span></div>'.status_badge($r['status']).'</div>';
    foreach($studentLinks as $r)$body.='<div class="row"><div><strong>'.h($r['first_name'].' '.$r['last_name']).'</strong><br><span class="muted">'.h(trim($r['tenant_name'].' · Studente · '.($r['class_name']??''))).'</span></div></div>';
    $body.='<h3>Inviti</h3>'; if(!$invites)$body.='<p class="muted">Nessun invito registrato.</p>'; foreach($invites as $inv)$body.='<div class="row"><div><strong>'.h($inv['tenant_name'].' · '.role_label($inv['role'])).'</strong><br><span class="muted">Scadenza '.h($inv['expires_at']).'</span></div>'.status_badge($inv['status']).'</div>';
    $body.='<h3>Passkey e sessioni</h3>'; if(!$passkeys)$body.='<p class="muted">Nessuna passkey attiva.</p>';
    foreach($passkeys as $pk){$body.='<div class="row"><div><strong>'.h($pk['device_label']).'</strong><br><span class="muted">Creata '.h($pk['created_at']).' · Ultimo uso '.h($pk['last_used_at']?:'mai').'</span></div>';
        if($global)$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="user_revoke_passkey"><input type="hidden" name="identity_id" value="'.$identityId.'"><input type="hidden" name="credential_id" value="'.(int)$pk['id'].'"><label>Password superadmin<input type="password" name="current_password" required></label><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo</label><button class="btn danger">Revoca passkey</button></form>';
        $body.='</div>';}
    if(!$sessions)$body.='<p class="muted">Nessuna sessione attiva registrata.</p>'; foreach($sessions as $sess)$body.='<div class="row"><div><strong>'.h($sess['device_label']).'</strong><br><span class="muted">Creata '.h($sess['created_at']).' · Ultima attività '.h($sess['last_seen_at']).'</span></div></div>';
    $body.='<h3>Audit recente</h3><div class="table-wrap"><table><thead><tr><th scope="col">Quando</th><th scope="col">Scuola</th><th scope="col">Azione</th><th scope="col">Dettagli</th></tr></thead><tbody>';
    foreach($auditRows as $a)$body.='<tr><td>'.h($a['created_at']).'</td><td>'.h($a['tenant_name']?:'Piattaforma').'</td><td>'.h($a['action']).'</td><td>'.h($a['details']).'</td></tr>';
    if(!$auditRows)$body.='<tr><td colspan="4">Nessuna attività registrata.</td></tr>';
    return $body.'</tbody></table></div></section>';
}
function reset_password_page(PDO $pdo,array $config,string $error=''): void {
    $token=(string)($_GET['token']??($_POST['token']??''));
    $row=$token?fetch_one($pdo,'SELECT r.*,i.email,i.name FROM '.table($config,'identity_reset_tokens').' r JOIN '.table($config,'identities').' i ON i.id=r.identity_id WHERE r.token_hash=?',[hash('sha256',$token)]):null;
    $valid=$row&&empty($row['used_at'])&&strtotime($row['expires_at'])>=time();
    $body='<div class="auth-shell"><aside class="auth-aside"><a class="brand" href="?page=login"><span class="mark">J</span><span>Jisshi</span></a><div class="aside-copy"><p class="eyebrow">Reset sicuro</p><h2>Scegli una nuova password.</h2><p>Il link è monouso e scade dopo 24 ore.</p></div></aside><main class="auth-main"><section class="auth-panel"><div class="card"><p class="eyebrow">Account</p><h1>Reimposta password</h1>';
    if($error)$body.='<div class="alert error" role="alert">'.h($error).'</div>';
    if(!$valid)$body.='<div class="alert error">Link non valido, scaduto o già utilizzato.</div><a class="btn secondary" href="?page=login">Torna all’accesso</a>';
    else $body.='<p>Account: <strong>'.h($row['email']).'</strong></p><form method="post" class="auth-form">'.csrf_field().'<input type="hidden" name="action" value="reset_password"><input type="hidden" name="token" value="'.h($token).'"><label>Nuova password<input name="password" type="password" minlength="12" required autocomplete="new-password"><span class="field-help">Almeno 12 caratteri, con maiuscola, minuscola, numero e simbolo.</span></label><label>Conferma password<input name="password_confirm" type="password" minlength="12" required autocomplete="new-password"></label><button class="btn primary">Salva nuova password</button></form>';
    layout('Reset password',$body.'</div></section></main></div>');
}
function handle_reset_password(PDO $pdo,array $config): void {
    require_csrf(); $token=(string)($_POST['token']??'');
    $row=fetch_one($pdo,'SELECT * FROM '.table($config,'identity_reset_tokens').' WHERE token_hash=?',[hash('sha256',$token)]);
    if(!$row||!empty($row['used_at'])||strtotime($row['expires_at'])<time()){reset_password_page($pdo,$config,'Link non valido, scaduto o già utilizzato.');exit;}
    try{$password=(string)($_POST['password']??''); if(!hash_equals($password,(string)($_POST['password_confirm']??'')))throw new ValidationException('Le password non coincidono.'); validate_password($password);
        $pdo->beginTransaction();
        execute_sql($pdo,'UPDATE '.table($config,'identities').' SET password_hash=?,status=\'active\',updated_at=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),now(),(int)$row['identity_id']]);
        execute_sql($pdo,'UPDATE '.table($config,'identity_reset_tokens').' SET used_at=? WHERE id=?',[now(),(int)$row['id']]);
        execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[now(),(int)$row['identity_id']]);
        audit($pdo,$config,null,(int)$row['identity_id'],'password_reset_completed',''); $pdo->commit();
        flash('Password aggiornata. Accedi con la nuova password.'); redirect('?page=login');
    }catch(ValidationException $e){if($pdo->inTransaction())$pdo->rollBack();reset_password_page($pdo,$config,$e->getMessage());exit;}
}

function platform_page(PDO $pdo, array $config, array $user): string {
    require_superadmin($pdo,$config,$user);
    $platformView=(string)($_GET['view']??'overview'); if(!in_array($platformView,['overview','schools','users','references','demo','integrations','system'],true))$platformView='overview';
    $tenants=fetch_all($pdo,'SELECT t.*, COUNT(DISTINCT m.identity_id) users, COUNT(DISTINCT s.id) students FROM '.table($config,'tenants').' t LEFT JOIN '.table($config,'memberships').' m ON m.tenant_id=t.id LEFT JOIN '.table($config,'students').' s ON s.tenant_id=t.id GROUP BY t.id ORDER BY t.is_demo ASC,t.name');
    $demo=array_values(array_filter($tenants,fn($t)=>(int)$t['is_demo']===1));
    $tenantLevels=[];foreach(fetch_all($pdo,'SELECT tenant_id,level_code FROM '.table($config,'tenant_levels').' WHERE status=\'active\' ORDER BY tenant_id,level_code') as $row)$tenantLevels[(int)$row['tenant_id']][]=$row['level_code'];
    $tenantCampuses=[];foreach(fetch_all($pdo,'SELECT * FROM '.table($config,'campuses').' ORDER BY tenant_id,is_primary DESC,name') as $row)$tenantCampuses[(int)$row['tenant_id']][]=$row;
    $mode=setting($pdo,$config,'cron_mode')?:($config['cron_mode']??'none');
    $last=setting($pdo,$config,'last_maintenance')?:'mai';
    $body=flash_html().invite_flash_html().'<header class="page-heading"><div class="eyebrow">Area piattaforma</div><h1>Piattaforma</h1><p class="lead">Gestisci scuole, utenti, demo e sistema. L’accesso alle funzioni di una scuola richiede selezione esplicita di scuola e ruolo ed è auditato.</p><p class="context-line">Piattaforma · Superadmin · Area: '.h(['overview'=>'Panoramica','schools'=>'Scuole','users'=>'Utenti','references'=>'Riferimenti ministeriali','demo'=>'Demo','integrations'=>'Integrazioni','system'=>'Sistema e backup'][$platformView]).'</p></header>'.app_update_banner($pdo,$config).tabs_html('platform',$platformView,['overview'=>'Panoramica','schools'=>'Scuole','users'=>'Utenti','references'=>'Riferimenti','demo'=>'Demo','integrations'=>'Integrazioni','system'=>'Sistema e backup']);
    if (!$tenants) {
        $body.='<section class="empty-state" data-area="overview"><span class="pill">Primo avvio</span><h2 class="mt-3">Piattaforma vuota, pronta per la prima scuola.</h2><p>Nessun dato didattico è presente. Crea la prima istituzione oppure installa una demo separata con dati inventati.</p>'
            .'<div class="choice-grid"><article class="choice"><h3>Crea una scuola</h3><p>Configura istituzione, codice, tipologia, plessi e amministratore scolastico.</p><a class="btn primary" href="#schools">Crea scuola</a></article>'
            .'<article class="choice"><h3>Installa la demo</h3><p>Due scuole sintetiche collegate per provare ruoli, registro, famiglia e cambio contesto.</p><form method="post">'.csrf_field().'<input type="hidden" name="action" value="install_demo"><button class="btn secondary" type="submit">Installa scuola demo</button></form></article></div></section>';
    } else {
        $active=count(array_filter($tenants,fn($t)=>$t['status']==='active'));
        $body.='<div class="grid" data-area="overview"><article class="tile"><small>Scuole</small><strong>'.count($tenants).'</strong><p>'.$active.' attive</p></article>'
            .'<article class="tile"><small>Demo</small><strong class="text-value">'.($demo?'Installata':'Non installata').'</strong><p>Solo dati inventati.</p></article>'
            .'<article class="tile"><small>Manutenzione</small><strong class="text-value">'.h(['none'=>'Senza cron','cronjob'=>'cron-job.org','hosting'=>'Cron hosting'][$mode]??$mode).'</strong><p>Ultima: '.h($last).'</p></article></div>';
    }
    $body.='<section class="section" data-area="overview"><h2>Stato scuole e prossimi passi</h2><p class="muted">Checklist di avvio per ogni istituzione: percorsi, plesso principale, amministratore, classi e studenti.</p>';
    if(!$tenants)$body.=empty_state('Nessuna scuola','Crea la prima scuola dall’area Scuole oppure installa la demo separata.');
    foreach($tenants as $t){$tid=(int)$t['id'];$checks=['Percorsi'=>count(tenant_level_codes($pdo,$config,$tid))>0,'Plesso principale'=>primary_campus($pdo,$config,$tid)!==null,'Amministratore'=>(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'memberships').' WHERE tenant_id=? AND role="admin" AND status="active"',[$tid])['c']??0)>0,'Classi'=>(int)$t['students']>=0&&(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'classes').' WHERE tenant_id=?',[$tid])['c']??0)>0,'Studenti'=>(int)$t['students']>0];
      $body.='<div class="row"><div><strong>'.h($t['name']).'</strong><br><span class="muted">'.h(((int)$t['is_demo']?'Demo':'Scuola').' · '.tenant_status_label($t['status'])).'</span><div class="meta">';
      foreach($checks as $label=>$ok)$body.='<span class="'.($ok?'badge':'badge warn').'">'.($ok?'✓ ':'○ ').h($label).'</span>';
      $body.='</div></div><a class="btn secondary" href="?page=platform&view=schools#school-'.$tid.'">Apri scuola</a></div>';}
    $body.='</section>';
    $body.='<section class="section" id="schools" data-area="schools"><h2>Scuole</h2>';
    if (!$tenants) $body.='<p class="muted">Nessuna scuola presente.</p>';
    foreach ($tenants as $t) {
        $statusBadge=$t['status']==='active'?'badge':($t['status']==='suspended'?'badge warn':'badge bad');
        $body.='<article class="school-card" id="school-'.(int)$t['id'].'"><div class="school-head"><div><h3>'.h($t['name']).'</h3><span class="muted">'.h($t['code']).'</span></div><div class="action-row"><span class="'.$statusBadge.'">'.h(tenant_status_label($t['status'])).'</span>'.((int)$t['is_demo']?'<span class="pill">Demo</span>':'').'</div></div>'
            .'<div class="meta"><span class="pill">'.h(ucfirst($t['type'])).'</span><span class="pill">'.(int)$t['users'].' utenti</span><span class="pill">'.(int)$t['students'].' studenti</span></div>'
            .'<form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="update_school"><input type="hidden" name="tenant_id" value="'.(int)$t['id'].'">'
            .'<label>Nome scuola<input name="name" value="'.h($t['name']).'" required></label>'
            .'<label>Tipologia<select name="type">'
            .'<option value="statale"'.($t['type']==='statale'?' selected':'').'>Statale</option><option value="paritaria"'.($t['type']==='paritaria'?' selected':'').'>Paritaria</option><option value="privata"'.($t['type']==='privata'?' selected':'').'>Privata</option></select></label>'
            .level_multiselect($tenantLevels[(int)$t['id']]??level_codes_from_text((string)($t['levels']??''))).'</div>'
            .'<div class="actions"><div class="action-row">';
        if ($t['status']==='active') $body.='<button class="btn secondary" name="status_action" value="suspend" type="submit">Sospendi</button>';
        if ($t['status']!=='active') $body.='<button class="btn secondary" name="status_action" value="activate" type="submit">Riattiva</button>';
        if ($t['status']!=='archived') $body.='<button class="btn danger" name="status_action" value="archive" type="submit">Archivia</button>';
        $body.='</div><button class="btn primary" type="submit">Salva modifiche</button></div></form>';
        $linkedCampuses=$tenantCampuses[(int)$t['id']]??[];
        $body.='<div class="linked-campuses"><h4>Plessi collegati</h4>';
        if(!$linkedCampuses){
            $body.='<div class="alert info"><strong>Nessun plesso collegato.</strong> Crea ora la prima sede: sarà marcata come principale.</div>'
                .'<form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_tenant_campus"><input type="hidden" name="tenant_id" value="'.(int)$t['id'].'"><input type="hidden" name="is_primary" value="1"><label>Nome prima sede/plesso<input name="name" required value="Sede centrale"></label><label>Codice interno<input name="code" value="SEDE"></label><label>Codice meccanografico / riferimento<input name="reference_code" value="'.h($t['code']).'"></label><label>Indirizzo<input name="address"></label><label>Comune<input name="city"></label><label>CAP<input name="postal_code"></label></div><div class="actions"><span></span><button class="btn primary">Crea plesso principale</button></div></form>';
        }else{
            $body.='<div class="campus-list">';
            foreach($linkedCampuses as $campus){
                $body.='<div class="row"><div><strong>'.h($campus['name']).'</strong>'.(!empty($campus['is_primary'])?' <span class="badge">Principale</span>':'').'<br><span class="muted">'.h(trim(($campus['reference_code']?:$campus['code']).' · '.($campus['address']??'').' '.($campus['city']??''))).'</span></div>';
                if(empty($campus['is_primary']))$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="set_tenant_primary_campus"><input type="hidden" name="tenant_id" value="'.(int)$t['id'].'"><input type="hidden" name="campus_id" value="'.(int)$campus['id'].'"><button class="btn secondary">Rendi principale</button></form>';
                $body.='</div>';
            }
            $body.='</div><details><summary>Aggiungi plesso collegato</summary><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_tenant_campus"><input type="hidden" name="tenant_id" value="'.(int)$t['id'].'"><label>Nome plesso<input name="name" required placeholder="Plesso Nord"></label><label>Codice interno<input name="code" placeholder="NORD"></label><label>Codice meccanografico / riferimento<input name="reference_code"></label><label>Indirizzo<input name="address"></label><label>Comune<input name="city"></label><label>CAP<input name="postal_code"></label><label class="checkbox full"><input type="checkbox" name="is_primary" value="1"> Imposta come plesso principale</label></div><div class="actions"><span></span><button class="btn secondary">Aggiungi plesso</button></div></form></details>';
        }
        $body.='</div></article>';
    }
    $lookupCode=normalize_reference_code((string)($_GET['lookup_code']??''));
    $lookup=$lookupCode?reference_lookup($pdo,$config,$lookupCode):null;
    $lookupLevel=level_from_reference($lookup,'primaria');
    $body.='<h3>Crea una nuova scuola</h3><form method="get" class="toolbar lookup-form"><input type="hidden" name="page" value="platform"><input type="hidden" name="view" value="schools"><label class="toolbar-search">Codice meccanografico<input name="lookup_code" autocomplete="off" autocapitalize="characters" spellcheck="false" value="'.h($lookupCode).'" placeholder="Cerca nello snapshot ministeriale locale"></label><button class="btn secondary">Cerca e precompila</button></form>';
    if($lookupCode)$body.=$lookup?'<div class="alert success"><strong>'.h($lookup['name']).'</strong> · '.h(trim(($lookup['municipality']??'').' '.($lookup['province']??'').' '.($lookup['region']??''))).'<br><span class="muted">Fonte locale: '.h($lookup['source_name'].' '.$lookup['source_version']).'</span></div>':'<div class="alert info" role="status">'.h(reference_lookup_message($pdo,$config,$lookupCode,$lookup)).'</div>';
    $body.='<form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_school">'
        .'<label>Nome scuola<input name="name" required value="'.h($lookup['name']??'').'" placeholder="Istituto Comprensivo…"></label>'
        .'<label>Codice meccanografico / codice pubblico<input name="code" required value="'.h($lookupCode).'" placeholder="RMIC000001"></label>'
        .'<label>Tipologia<select name="type"><option value="statale"'.(($lookup['school_type']??'')==='statale'?' selected':'').'>Statale</option><option value="paritaria"'.(($lookup['school_type']??'')==='paritaria'?' selected':'').'>Paritaria</option><option value="privata"'.(($lookup['school_type']??'')==='privata'?' selected':'').'>Privata</option></select></label>'
        .level_multiselect([$lookupLevel])
        .'<fieldset class="full campus-fieldset"><legend>Prima sede/plesso</legend><p class="muted">La sede creata con la scuola viene collegata all’istituzione e marcata come <strong>plesso principale</strong>. Altri plessi possono essere aggiunti subito dopo.</p><div class="form">'
        .'<label>Nome prima sede/plesso<input name="primary_campus_name" required value="'.h($lookup['name']??'Sede centrale').'" placeholder="Sede centrale"></label>'
        .'<label>Codice interno plesso<input name="primary_campus_code" value="SEDE"></label>'
        .'<label>Codice meccanografico / riferimento plesso<input name="primary_campus_reference_code" value="'.h($lookupCode).'" placeholder="Codice della sede, se diverso"></label>'
        .'<label>Indirizzo<input name="primary_campus_address" value="'.h($lookup['address']??(!empty($lookup['metadata']) ? (json_decode((string)$lookup['metadata'],true)['indirizzoscuola']??json_decode((string)$lookup['metadata'],true)['indirizzo']??'') : '')).'"></label>'
        .'<label>Comune<input name="primary_campus_city" value="'.h($lookup['municipality']??'').'"></label>'
        .'<label>CAP<input name="primary_campus_postal_code" value="'.h($lookup['postal_code']??(!empty($lookup['metadata']) ? (json_decode((string)$lookup['metadata'],true)['capscuola']??json_decode((string)$lookup['metadata'],true)['cap']??'') : '')).'"></label>'
        .'<label>Provincia<input name="primary_campus_province" value="'.h($lookup['province']??'').'"></label>'
        .'<label>Regione<input name="primary_campus_region" value="'.h($lookup['region']??'').'"></label>'
        .'</div></fieldset>'
        .section_toggles(school_presets()[$lookupLevel]['sections'])
        .'<label>Indirizzo / opzione<select name="study_track_code">'.track_options().'</select></label>'
        .'<label class="checkbox"><input type="checkbox" name="generate_preset" value="1" checked> Genera classi e materie dai preset dei percorsi selezionati</label>'
        .'<label>Nome amministratore scuola<input name="admin_name" required></label>'
        .'<label>Email amministratore scuola<input name="admin_email" type="email" required></label>'
        .'<p class="muted full">L’amministratore riceve un link di invito monouso e sceglie personalmente la password.</p>'
        .'</div><div class="actions"><span class="muted">Il superadmin accede alle funzioni della scuola solo con contesto esplicito scuola/ruolo e audit; non viene creata una membership permanente.</span><button class="btn primary" type="submit">Crea scuola</button></div></form></section>';

    $referenceSources=fetch_all($pdo,'SELECT s.*,COUNT(e.id) entries FROM '.table($config,'reference_sources').' s LEFT JOIN '.table($config,'reference_entries').' e ON e.source_id=s.id GROUP BY s.id ORDER BY s.created_at DESC LIMIT 20');
    $referenceMode=reference_update_mode($pdo,$config);$referenceStatus=reference_update_status($pdo,$config);$referenceLastCheck=setting($pdo,$config,'reference_last_check');
    $body.='<section class="section" id="references" data-area="references"><h2>Riferimenti ministeriali</h2><p class="muted">Dataset ufficiali già precompilati dal Portale unico dei dati della scuola. Con <strong>Aggiorna</strong> o <strong>Aggiorna tutto</strong> l’elaborazione a blocchi prosegue automaticamente fino a completamento, pausa, annullamento o errore: nessun click di continuazione è necessario. Origine, licenza, formato, schema e checksum vengono verificati prima dell’applicazione. Nessun dato personale viene inviato.</p>';
    $body.=reference_browser_html($pdo,$config);
    $updateAll=reference_update_all_state($pdo,$config);$updateAllPayload=reference_update_all_payload($updateAll);
    if(in_array($updateAll['status']??'',['running','paused'],true)||!empty($updateAll['results'])){
        $body.='<div class="alert info" data-reference-update-all data-csrf="'.h(csrf_token()).'"><strong>Aggiornamento completo fonti</strong> · stato: <span data-update-all-status>'.h($updateAll['status']??'').'</span>'
            .'<div class="progress-track" role="progressbar" aria-label="Avanzamento aggiornamento completo" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'.h((string)$updateAllPayload['progress_percent']).'"><span data-update-all-bar style="width:'.h((string)$updateAllPayload['progress_percent']).'%"></span></div>'
            .'<span data-update-all-text>'.h($updateAllPayload['done'].'/'.$updateAllPayload['total'].' dataset · '.$updateAllPayload['progress_percent'].'%'.($updateAllPayload['current']?' · in corso: '.$updateAllPayload['current']:'' )).'</span>';
        foreach((array)($updateAll['results']??[]) as $rc=>$rr){
            $body.='<br><span class="muted">'.h($rc).': '.h($rr['status']).(!empty($rr['version'])?' '.h($rr['version']):'').(isset($rr['entries'])?' · '.(int)$rr['entries'].' record · +'.(int)($rr['new']??0).' nuovi · '.(int)($rr['changed']??0).' modificati · '.(int)($rr['removed']??0).' rimossi':'').(!empty($rr['note'])?' · '.h($rr['note']):'').(!empty($rr['error'])?' · '.h($rr['error']):'').'</span>';
            if(($rr['status']??'')==='applied')$body.=' <form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="rollback_reference"><input type="hidden" name="dataset_code" value="'.h($rc).'"><button class="btn ghost">Rollback</button></form>';
        }
        $body.='<div class="action-row mt-3">';
        if(($updateAll['status']??'')==='running')$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="pause_all_references"><button class="btn secondary">Pausa globale</button></form><form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="cancel_all_references"><button class="btn danger">Annulla globale</button></form>';
        if(($updateAll['status']??'')==='paused')$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="update_all_references"><button class="btn primary">Riprendi aggiornamento completo</button></form><form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="cancel_all_references"><button class="btn danger">Annulla globale</button></form>';
        $body.='</div></div>';
        if(($updateAll['status']??'')==='running')$body.='<noscript><meta http-equiv="refresh" content="5"></noscript>';
    }
    $availableReferences=array_filter($referenceStatus,fn($row)=>($row['state']??'')==='available');
    if($availableReferences)$body.='<div class="alert info"><strong>Aggiornamento disponibile</strong> per '.count($availableReferences).' dataset ministeriali. Controlla versioni ed esiti nella tabella, poi seleziona Aggiorna.</div>';
    $body.='<form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="set_reference_update_mode"><label>Aggiornamento periodico<select name="reference_update_mode"><option value="notify"'.($referenceMode==='notify'?' selected':'').'>Solo avviso</option><option value="auto"'.($referenceMode==='auto'?' selected':'').'>Automatico controllato</option><option value="off"'.($referenceMode==='off'?' selected':'').'>Disattivato</option></select><span class="field-help">Controllo settimanale tramite cron hosting, cron-job.org, manutenzione manuale o visite alla piattaforma.</span></label>'
        .'<div><strong>Ultimo controllo</strong><br>'.h($referenceLastCheck?:'Mai eseguito').'<br><span class="muted">Modalità: '.h(['notify'=>'solo avviso','auto'=>'automatico','off'=>'disattivato'][$referenceMode]).'</span></div></div><div class="actions"><button class="btn secondary" name="action" value="check_reference_updates">Controlla ora</button><button class="btn secondary" name="action" value="update_all_references">Aggiorna tutto</button><button class="btn primary">Salva modalità</button></div></form>';
    $body.='<div class="table-wrap"><table><thead><tr><th scope="col">Elemento da aggiornare</th><th scope="col">Origine e scopo</th><th scope="col">Versione attuale</th><th scope="col">Versione disponibile</th><th scope="col">Verifica</th><th scope="col">Azione</th></tr></thead><tbody>';
    foreach(reference_catalog_definitions() as $code=>$definition){
        $installed=reference_installed_source($pdo,$config,$code);$state=$referenceStatus[$code]??[];
        $stateLabel=['available'=>'Aggiornamento disponibile','staged'=>'Preparato: anteprima pronta','processing'=>'Elaborazione automatica in corso','paused'=>'Elaborazione in pausa','cancelled'=>'Elaborazione annullata','current'=>'Aggiornato','rolled_back'=>'Rollback applicato','error'=>'Errore elaborazione'][$state['state']??'']??($installed?'Installato':'Non installato');
        $diff=$state['diff']??null;
        $body.='<tr><td><strong>'.h($definition['name']).'</strong><br><span class="muted">'.h($code).' · JSON preferito · fallback CSV/XML · IODL 2.0</span></td>'
            .'<td>Portale unico dei dati della scuola<br><span class="muted">'.h($definition['purpose']).'</span><br><a href="'.h($definition['catalog_url']).'" rel="noopener noreferrer">Catalogo ufficiale</a></td>'
            .'<td>'.h($installed?($installed['version'].' · '.($installed['data_date']?:'data non indicata').' · '.(int)$installed['entries'].' voci'):'Non installato').'</td>'
            .'<td>'.h(!empty($state['version'])?($state['version'].' · '.($state['data_date']??'').(!empty($state['size'])?' · '.number_format(((int)$state['size'])/1048576,1,',','.').' MB':'')):'Da verificare').'<br><span class="badge '.(($state['state']??'')==='available'||($state['state']??'')==='staged'?'warn':'').'">'.h($stateLabel).'</span></td>'
            .'<td>'.h($state['verification']??'JSON ufficiale preferito; fallback CSV/XML solo se JSON assente o non valido. Origine HTTPS, licenza, schema e SHA-256 verificati durante Aggiorna')
            .($diff?'<br><span class="muted">Anteprima: '.(int)$diff['entries'].' voci · '.(int)$diff['new'].' nuove · '.(int)$diff['changed'].' modificate · '.(int)$diff['removed'].' rimosse</span>':'')
            .(!empty($state['checksum'])?'<br><code>SHA-256 '.h(substr($state['checksum'],0,16)).'…</code>':'').(!empty($state['chosen_format'])?'<br><span class="muted">Formato scelto: '.h($state['chosen_format']).' · '.h($state['fallback_reason']??'').(!empty($state['processed_records'])?' · '.(int)$state['processed_records'].' record elaborati':'').(!empty($state['download_seconds'])?' · download '.h((string)$state['download_seconds']).' s':'').(!empty($state['parse_seconds'])?' · parsing '.h((string)$state['parse_seconds']).' s':'').'</span>':'')
            .(!empty($state['error'])?'<br><span class="muted">'.h($state['error']).'</span>':'');
        if(in_array($state['state']??'',['processing','paused','error'],true)){
            $pct=$state['progress_percent']??null;
            $body.='<div data-reference-progress="'.h($code).'" data-csrf="'.h(csrf_token()).'"><div class="progress-track" role="progressbar" aria-label="Avanzamento '.h($code).'" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'.h($pct===null?'0':(string)$pct).'"><span data-progress-bar style="width:'.h($pct===null?'5':(string)$pct).'%"></span></div>'
                .'<span class="muted" data-progress-text>'.h(($pct===null?'Avanzamento in corso':number_format((float)$pct,1,',','.').'%').' · '.(int)($state['processed_records']??0).' record · '.number_format((float)($state['parse_seconds']??0),1,',','.').' s'.(($state['state']??'')==='processing'?' · automatico, nessun click necessario':'')).'</span></div>';
            if(($state['state']??'')==='processing')$body.='<noscript><meta http-equiv="refresh" content="5"></noscript>';
        }
        $body.='</td><td><div class="action-row">';
        if(!in_array($state['state']??'',['processing','paused'],true))$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="update_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn primary">Aggiorna</button></form>';
        if(($state['state']??'')==='processing')$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="pause_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn secondary">Pausa</button></form><form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="cancel_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn danger">Annulla</button></form>';
        if(($state['state']??'')==='paused')$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="retry_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn primary">Riprendi</button></form><form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="cancel_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn danger">Annulla</button></form>';
        if(($state['state']??'')==='error')$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="retry_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn primary">Riprova</button></form><form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="cancel_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn danger">Annulla</button></form>';
        if(($state['state']??'')==='staged')$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="apply_reference_update"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn secondary">Applica anteprima</button></form>';
        $previous=fetch_one($pdo,'SELECT id FROM '.table($config,'reference_sources').' WHERE code=? AND status=\'archived\' LIMIT 1',[$code]);
        if($previous)$body.='<form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="rollback_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn ghost">Rollback</button></form>';
        $body.='</div></td></tr>';
    }
    $body.='</tbody></table></div>';
    $body.='<details><summary>Opzioni avanzate: importazione manuale di eccezione</summary><p class="muted">Usare solo se il download ufficiale non è raggiungibile dall’hosting o per dizionari ufficiali aggiuntivi. Il flusso ordinario non richiede URL o schema manuali.</p>'
        .'<form method="post" enctype="multipart/form-data"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="import_reference">'
        .'<label>Codice fonte<input name="source_code" required placeholder="MIM-SCUOLE-STATALI"></label><label>Nome fonte<input name="source_name" required placeholder="Anagrafe scuole statali"></label>'
        .'<label>Versione / anno<input name="version" required placeholder="2026/2027"></label><label>Data dati<input name="data_date" type="date"></label>'
        .'<label>URL ufficiale<input name="source_url" type="url" placeholder="https://dati.istruzione.it/..."></label><label>Licenza<input name="license" value="IODL 2.0"></label>'
        .'<label>Tipo voci<select name="entry_type"><option value="school">Istituzioni/plessi</option><option value="study_track">Indirizzi/opzioni</option><option value="subject">Materie</option><option value="competition_class">Classi di concorso</option><option value="municipality">Comuni</option><option value="province">Province</option><option value="region">Regioni</option></select></label>'
        .'<label>File JSON/XML/CSV<input type="file" name="reference_file" accept=".json,.xml,.csv,application/json,text/xml,text/csv" required></label></div>'
        .'<div class="actions"><span class="muted">Massimo 90 MB. JSON è il formato preferito; CSV/XML sono fallback. Il checksum viene calcolato e registrato.</span><button class="btn secondary">Importa snapshot manuale</button></div></form></details>';
    if($referenceSources){
        $body.='<h3>Snapshot installati</h3><div class="table-wrap"><table><thead><tr><th scope="col">Fonte</th><th scope="col">Versione</th><th scope="col">Voci</th><th scope="col">Licenza</th><th scope="col">SHA-256</th></tr></thead><tbody>';
        foreach($referenceSources as $source)$body.='<tr><td><strong>'.h($source['name']).'</strong><br><span class="muted">'.h($source['code'].' · '.$source['status']).'</span></td><td>'.h($source['version']).'</td><td>'.(int)$source['entries'].'</td><td>'.h($source['license']?:'—').'</td><td><code>'.h(substr($source['checksum'],0,16)).'…</code></td></tr>';
        $body.='</tbody></table></div>';
    }
    $body.='</section>';
    $body.='<section class="section" id="demo" data-area="demo"><h2>Scuola demo</h2>';
    if ($demo) {
        $body.='<p>Demo installata: <strong>'.h(implode(', ',array_map(fn($t)=>$t['name'],$demo))).'</strong>. Contiene solo dati inventati.</p>'
            .'<div class="demo"><strong>Account demo</strong><br>admin@jisshi.local · segreteria@jisshi.local · docente@jisshi.local<br>genitore@jisshi.local · studente@jisshi.local<br>Password: <code>JisshiDemo2026!</code></div>'
            .'<form method="post" class="mt-4"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="remove_demo"><label class="full">Per rimuovere la demo scrivi ELIMINA DEMO<input name="confirm" required autocomplete="off"></label></div><div class="actions"><span class="muted">Verranno rimossi solo tenant e account marcati demo.</span><button class="btn danger" type="submit">Rimuovi demo</button></div></form>';
    } else {
        $body.='<p class="muted">Nessuna demo installata. Puoi crearla ora con due scuole dimostrative collegate e dati inventati.</p><form method="post">'.csrf_field().'<input type="hidden" name="action" value="install_demo"><button class="btn primary" type="submit">Installa scuola demo</button></form>';
    }
    $body.='</section>';

    $host=(string)($_SERVER['HTTP_HOST']??'localhost');
    if(!preg_match('/^[A-Za-z0-9.-]+(?::[0-9]{1,5})?$/',$host))$host='localhost';
    $base=(is_https()?'https':'http').'://'.$host.($_SERVER['SCRIPT_NAME']??'/index.php');
    $installedManifest=is_file(JISSHI_ROOT.'/jisshi-storage/installed-release.json') ? json_decode((string)file_get_contents(JISSHI_ROOT.'/jisshi-storage/installed-release.json'),true) : null;
    $installedVersion=is_array($installedManifest) ? (string)($installedManifest['version']??JISSHI_VERSION) : JISSHI_VERSION;
    if($platformView==='integrations'){
        $body.='<section class="section" data-area="integrations"><h2>Integrazioni esterne</h2><p>Adapter predisposti con configurazione guidata, ambienti mock/sandbox, validazione tracciati, code, retry e audit. Nessuna integrazione è dichiarata conforme o accreditata: le funzioni restano non attive finché accreditamenti, contratti, credenziali e verifiche esterne non sono completati.</p><div class="alert info">Le credenziali sono cifrate in storage protetto e non vengono mostrate in chiaro né registrate in audit. In assenza dei requisiti esterni sono disponibili solo mock, validazione e fallback manuali/export.</div>';
        foreach(integration_definitions() as $code=>$def){
            $cfg=integration_config($pdo,$config,$code);$status=integration_status($cfg,$def);
            $body.='<article class="card panel mt-3"><h3>'.h($def['name']).'</h3><p>'.h($def['purpose']).'</p><p><span class="pill">'.h($status).'</span> <span class="pill">Tipologie: '.h(implode(', ',$def['school_types'])).'</span> <span class="pill">Fallback: '.h($def['fallback']).'</span></p><details><summary>Checklist accreditamento e documenti richiesti</summary><ul>';
            foreach($def['checklist'] as $i=>$item)$body.='<li><label class="checkbox"><input type="checkbox" disabled'.(!empty($cfg['checklist'][$i])?' checked':'').'> '.h($item).'</label></li>';
            $body.='</ul></details><form method="post" class="mt-3">'.csrf_field().'<input type="hidden" name="action" value="save_integration"><input type="hidden" name="integration" value="'.h($code).'"><div class="form"><label>Ambiente<select name="environment"><option value="mock"'.(($cfg['environment']??'mock')==='mock'?' selected':'').'>Mock locale</option><option value="sandbox"'.(($cfg['environment']??'')==='sandbox'?' selected':'').'>Sandbox/test esterno</option><option value="production"'.(($cfg['environment']??'')==='production'?' selected':'').'>Produzione (solo dopo accreditamento)</option></select></label><label>Feature flag tipologie scuola<input name="school_types" value="'.h(implode(',',(array)($cfg['school_types']??$def['school_types']))).'" placeholder="statale,paritaria,privata"></label>';
            foreach($def['fields'] as $field=>$label)$body.='<label>'.h($label).'<input name="field_'.h($field).'" type="'.(str_contains($field,'secret')||str_contains($field,'password')||str_contains($field,'key')?'password':'text').'" autocomplete="off" placeholder="'.(!empty($cfg['fields'][$field])?'Configurato (mascherato)':'Non configurato').'"></label>';
            $body.='</div><fieldset><legend>Checklist completata</legend>';
            foreach($def['checklist'] as $i=>$item)$body.='<label class="checkbox"><input type="checkbox" name="checklist[]" value="'.$i.'"'.(!empty($cfg['checklist'][$i])?' checked':'').'> '.h($item).'</label>';
            $body.='</fieldset><div class="actions"><span class="muted">Lascia vuoti i segreti per mantenerli invariati.</span><button class="btn secondary">Salva configurazione cifrata</button></div></form><form method="post" class="mt-3">'.csrf_field().'<input type="hidden" name="action" value="test_integration"><input type="hidden" name="integration" value="'.h($code).'"><label>Tracciato di prova JSON<textarea name="payload" rows="3">'.h(json_encode($def['sample'],JSON_UNESCAPED_UNICODE)).'</textarea></label><div class="actions"><span class="muted">Validazione locale e accodamento mock; nessun invio esterno senza requisiti completati.</span><button class="btn secondary">Valida e accoda mock</button></div></form></article>';
        }
        $body.='</section>';
    }
    $tenantOptions='';foreach($tenants as $t)$tenantOptions.='<option value="'.(int)$t['id'].'">'.h($t['name'].' · '.((int)$t['is_demo']?'Demo':'Scuola').' · '.tenant_status_label($t['status'])).'</option>';
    $platformBackupPreview='';$ppreview=$_SESSION['platform_backup_preview']??null;
    if($ppreview){$m=$ppreview['manifest'];$opts='';$rows='';foreach((array)($m['tenants']??[]) as $t){$opts.='<option value="'.h($t['code']??'').'">'.h(($t['code']??'').' · '.($t['name']??'')).'</option>';$rows.='<li><strong>'.h($t['code']??'').'</strong> · '.h($t['name']??'').' · '.h($t['type']??'').' · '.h($t['status']??'').'</li>';}
      $platformBackupPreview='<div class="alert info"><strong>Anteprima archivio unico</strong><br>Versione: '.h($m['version']??'').' · Creato: '.h($m['created_at']??'').' · Checksum: <code>'.h(substr((string)($m['checksum']??''),0,24)).'…</code><ul>'.$rows.'</ul><p>Indica il codice meccanografico del solo tenant da ripristinare. Gli altri tenant restano invariati; prima viene salvato uno snapshot pre-ripristino per rollback.</p><form method="post">'.csrf_field().'<input type="hidden" name="action" value="confirm_platform_tenant_restore"><div class="form"><label>Codice meccanografico tenant<select name="mechanographic_code" required>'.$opts.'</select></label><label>Conferma forte<input name="confirm_text" placeholder="RIPRISTINA CODICE" required autocomplete="off"></label></div><div class="actions"><span class="muted">Esempio: RIPRISTINA RMIC000001</span><button class="btn danger">Ripristina solo questo tenant</button></div></form></div>';}
    $tenantBackupPreview='';$preview=$_SESSION['tenant_backup_preview']??null;
    if($preview){$m=$preview['manifest'];$counts='';foreach((array)($m['counts']??[]) as $k=>$v)if($v)$counts.='<span class="pill">'.h($k).': '.(int)$v.'</span> ';
      $tenantBackupPreview='<div class="alert info"><strong>Anteprima ripristino tenant</strong><br>Origine: '.h(($m['tenant']['name']??'').' ('.($m['tenant']['code']??'').')').' · Versione: '.h($m['version']??'').' · Creato: '.h($m['created_at']??'').'<br>Checksum: <code>'.h(substr((string)($m['checksum']??''),0,24)).'…</code><div class="meta">'.$counts.'</div><p>Sarà sostituita solo la scuola di destinazione selezionata. Prima viene salvato uno snapshot pre-ripristino per rollback.</p><form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="confirm_tenant_backup"><label>Conferma forte<input name="confirm_text" placeholder="RIPRISTINA TENANT" required autocomplete="off"></label><button class="btn danger">Ripristina solo questa scuola</button></form></div>';}
    $body.='<section class="section" id="system" data-area="system"><h2>Sistema e aggiornamenti</h2><p><strong>Versione pacchetto:</strong> '.h($installedVersion).' · <strong>Migrazioni:</strong> applicate automaticamente e in modo idempotente all’avvio.</p>'
        .'<div class="alert info"><strong>Come aggiornare:</strong> scarica prima il backup completo. Poi usa il pulsante qui sotto: il bootstrap <code>index.php</code> scarica l’ultima release ufficiale da GitHub, verifica SHA-256 e manifest, crea staging e backup dei file, preserva <code>jisshi-config.php</code>, <code>jisshi-storage/</code> e database, sostituisce i file applicativi e consente rollback. Se l’hosting blocca il download HTTPS, carica manualmente lo ZIP ufficiale e il suo SHA-256.</div>'
        .'<div class="action-row"><form method="post" action="index.php">'.csrf_field().'<input type="hidden" name="action" value="bootstrap_update"><button class="btn primary" type="submit">Scarica e installa aggiornamento da GitHub</button></form><form method="post">'.csrf_field().'<input type="hidden" name="action" value="check_app_update"><button class="btn secondary" type="submit">Controlla aggiornamenti</button></form></div><p class="muted">Controllo automatico giornaliero tramite manutenzione/cron; ultimo controllo: '.h(app_update_status($pdo,$config)['checked_at']??'mai').'. Nessun dato personale viene inviato.</p>'
        .'<form method="post" action="index.php" enctype="multipart/form-data" class="mt-4"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="bootstrap_upload_update">'
        .'<label>ZIP release ufficiale<input type="file" name="package" accept=".zip,application/zip" required></label>'
        .'<label>SHA-256 atteso<input name="sha256" pattern="[A-Fa-f0-9]{64}" required autocomplete="off" placeholder="64 caratteri esadecimali"></label></div>'
        .'<div class="actions"><span class="muted">Fallback manuale: il pacchetto viene comunque verificato prima dell’estrazione.</span><button class="btn secondary" type="submit">Verifica e installa ZIP</button></div></form>'
        .'<p class="muted mt-3">Backup completo, ripristino, token cron e manutenzione globale sono riservati al superadmin. Guida: <code>docs/operations/updating.md</code>.</p>'
        .'<p><strong>URL manutenzione</strong><br><code>'.h($base.'?route=maintenance').'</code></p><p><strong>Header cron</strong><br><code>X-Jisshi-Cron: '.h($config['cron_token']).'</code></p>'
        .'<div class="action-row"><form method="post">'.csrf_field().'<input type="hidden" name="action" value="run_maintenance"><button class="btn primary">Esegui manutenzione ora</button></form>'
        .'<form method="post" action="?route=backup">'.csrf_field().'<button class="btn secondary">Scarica backup completo</button></form></div>'
        .'<form method="post" class="mt-4"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="set_cron_mode"><label>Modalità manutenzione<select name="cron_mode"><option value="none"'.($mode==='none'?' selected':'').'>Senza cron</option><option value="cronjob"'.($mode==='cronjob'?' selected':'').'>cron-job.org</option><option value="hosting"'.($mode==='hosting'?' selected':'').'>Cron hosting</option></select></label></div><div class="actions"><span></span><button class="btn secondary">Salva modalità</button></div></form>'
        .'<h3>Automazione notturna</h3><p class="muted">Con cron hosting o cron-job.org attivo, nella finestra configurata Jisshi controlla le nuove versioni e aggiorna automaticamente le fonti ministeriali in coda sequenziale, con riepilogo, errori isolati e rollback. Senza cron restano avviso e avvio manuale o automatico in sessione. L’aggiornamento applicativo automatico avviene solo con politica <strong>Automatico</strong> esplicitamente selezionata, con backup pre-update, verifica SHA-256/manifest, rollback e audit.</p>'
        .'<form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="set_automation">'
        .'<label>Politica aggiornamento Jisshi<select name="app_update_policy"><option value="notify"'.(automation_settings($pdo,$config)['app_update_policy']==='notify'?' selected':'').'>Solo avviso</option><option value="auto"'.(automation_settings($pdo,$config)['app_update_policy']==='auto'?' selected':'').'>Automatico notturno con cron</option><option value="off"'.(automation_settings($pdo,$config)['app_update_policy']==='off'?' selected':'').'>Disattivato</option></select></label>'
        .'<label>Inizio finestra notturna<input type="time" name="nightly_start" value="'.h(automation_settings($pdo,$config)['nightly_start']).'"></label>'
        .'<label>Fine finestra notturna<input type="time" name="nightly_end" value="'.h(automation_settings($pdo,$config)['nightly_end']).'"></label>'
        .'<label class="checkbox"><input type="checkbox" name="nightly_enabled" value="1"'.(automation_settings($pdo,$config)['nightly_enabled']?' checked':'').'> Aggiorna fonti ministeriali di notte se cron attivo</label>'
        .'</div><div class="actions"><span class="muted">Modalità cron attuale: '.h($mode).' · Ultima manutenzione: '.h($last).'</span><button class="btn primary">Salva automazione</button></div></form>'
        .security_posture_html($pdo,$config)
        .'<h3>Backup, verifica e disaster recovery</h3><p class="muted">Obiettivi operativi configurabili; non sostituiscono copie separate, prove di ripristino e procedure organizzative. L’archivio unico include metadati e contenuto degli allegati gestionali entro il limite di sicurezza di 20 MB.</p>'
        .'<form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="set_backup_policy"><label>Retention giorni<input name="retention_days" type="number" min="1" max="3650" value="'.backup_policy($pdo,$config)['retention_days'].'"></label><label>RPO obiettivo ore<input name="rpo_hours" type="number" min="1" max="720" value="'.backup_policy($pdo,$config)['rpo_hours'].'"></label><label>RTO obiettivo ore<input name="rto_hours" type="number" min="1" max="720" value="'.backup_policy($pdo,$config)['rto_hours'].'"></label><label>Verifica archivio ogni giorni<input name="verify_frequency_days" type="number" min="1" max="365" value="'.backup_policy($pdo,$config)['verify_frequency_days'].'"></label></div><div class="actions"><span></span><button class="btn secondary">Salva politica backup/DR</button></div></form>'
        .'<form method="post" enctype="multipart/form-data" class="mt-4"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="verify_backup"><label>Archivio da verificare senza ripristino<input type="file" name="backup" accept="application/json,.json" required></label><label>Passphrase se cifrato<input type="password" name="passphrase" autocomplete="current-password"></label></div><div class="actions"><span class="muted">Verifica struttura, checksum, conteggi e allegati; nessun dato sostituito.</span><button class="btn secondary">Verifica archivio</button></div></form>'
        .'<h3>Archivio unico piattaforma</h3><p>Il backup è sempre un unico archivio piattaforma con manifest tenant, conteggi e checksum. Dal medesimo archivio è possibile ripristinare l’intera piattaforma oppure un solo tenant indicando il codice meccanografico.</p>'
        .'<form method="post" action="?route=backup"><div class="form">'.csrf_field().'<label>Passphrase cifratura facoltativa<input type="password" name="passphrase" autocomplete="new-password" placeholder="Almeno 12 caratteri"></label></div><div class="actions"><span class="muted">Archivio unico; passphrase facoltativa AES-256-GCM.</span><button class="btn secondary">Scarica archivio unico piattaforma</button></div></form>'
        .'<form method="post" enctype="multipart/form-data" class="mt-4"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="preview_platform_backup"><label>Archivio unico piattaforma<input type="file" name="backup" accept="application/json,.json" required></label><label>Passphrase se cifrato<input type="password" name="passphrase" autocomplete="current-password"></label></div><div class="actions"><span class="muted">Anteprima tenant contenuti; nessun dato sostituito in questa fase.</span><button class="btn secondary">Anteprima archivio unico</button></div></form>'
        .$platformBackupPreview
        .'<details class="mt-4"><summary>Compatibilità: backup selettivi esistenti</summary><p>I backup tenant creati in precedenza restano leggibili per ripristino selettivo. Il flusso principale è archivio unico con ripristino per codice meccanografico.</p><form method="post" enctype="multipart/form-data"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="preview_tenant_backup"><label>Scuola di destinazione<select name="tenant_id">'.$tenantOptions.'</select></label><label>File backup tenant esistente<input type="file" name="backup" accept="application/json,.json" required></label><label>Passphrase se cifrato<input type="password" name="passphrase" autocomplete="current-password"></label></div><div class="actions"><span></span><button class="btn secondary">Anteprima backup selettivo esistente</button></div></form>'.$tenantBackupPreview.'</details>'
        .'<h3>Ripristino completo dall’archivio unico</h3><form method="post" enctype="multipart/form-data">'.csrf_field().'<input type="hidden" name="action" value="restore_backup"><label>Archivio unico JSON<input type="file" name="backup" accept="application/json,.json" required></label><label>Passphrase se cifrato<input type="password" name="passphrase" autocomplete="current-password"></label><label>Conferma forte<input name="confirm_text" placeholder="RIPRISTINA PIATTAFORMA" required autocomplete="off"></label><p class="muted">Prima del ripristino viene salvato uno snapshot piattaforma cifrato a riposo per rollback operativo.</p><div class="actions"><span></span><button class="btn danger">Ripristina intera piattaforma</button></div></form></section>';

    $backupRuns=[];try{$backupRuns=fetch_all($pdo,'SELECT * FROM '.table($config,'backup_runs').' ORDER BY created_at DESC,id DESC LIMIT 20');}catch(Throwable){}
    $body.='<section class="section" data-area="system"><h2>Operazioni backup e ripristino</h2>';
    if(!$backupRuns)$body.='<p class="muted">Nessuna operazione registrata.</p>';
    else{$body.='<div class="table-wrap"><table><thead><tr><th scope="col">Quando</th><th scope="col">Ambito</th><th scope="col">Operazione</th><th scope="col">Cifrato</th><th scope="col">Checksum</th></tr></thead><tbody>';foreach($backupRuns as $r)$body.='<tr><td>'.h($r['created_at']).'</td><td>'.h($r['scope']).'</td><td>'.h($r['action']).'</td><td>'.((int)$r['encrypted']?'Sì':'No').'</td><td><code>'.h(substr((string)($r['checksum']??''),0,16)).'…</code></td></tr>';$body.='</tbody></table></div>';}
    $body.='</section>';
    $audit=fetch_all($pdo,'SELECT a.*,i.name identity_name,t.name tenant_name FROM '.table($config,'audit').' a LEFT JOIN '.table($config,'identities').' i ON i.id=a.identity_id LEFT JOIN '.table($config,'tenants').' t ON t.id=a.tenant_id ORDER BY a.created_at DESC LIMIT 30');
    $body.='<section class="section" data-area="system"><h2>Audit piattaforma</h2><div class="table-wrap"><table><thead><tr><th scope="col">Quando</th><th scope="col">Utente</th><th scope="col">Scuola</th><th scope="col">Azione</th><th scope="col">Dettagli</th></tr></thead><tbody>';
    foreach($audit as $a)$body.='<tr><td>'.h($a['created_at']).'</td><td>'.h($a['identity_name']?:'Sistema').'</td><td>'.h($a['tenant_name']?:'Piattaforma').'</td><td>'.h($a['action']).'</td><td>'.h($a['details']).'</td></tr>';
    if($platformView==='users') $body.=users_management_html($pdo,$config,$user,null);
    return '<div class="area-view area-'.$platformView.'">'.$body.'</tbody></table></div></section></div>';
}

function handle_platform_action(PDO $pdo, array $config, array $user): void {
    require_csrf();
    $action=(string)($_POST['action']??'');
    try {
        if ($action==='logout') {
            if(impersonation_state())end_impersonation($pdo,$config,'logout'); $_SESSION=[]; if(ini_get('session.use_cookies')){ $cp=session_get_cookie_params(); setcookie(session_name(),'',time()-42000,$cp['path'],$cp['domain'],$cp['secure'],$cp['httponly']); } session_destroy(); redirect('?page=login');
        }
        if ($action==='switch_context') { $ok=switch_context_value($pdo,$config,$user,true); redirect($ok && (($_SESSION['context_mode']??'')==='superadmin_tenant') ? '?page=dashboard' : ($ok && !empty($_SESSION['platform_tenant_id']) ? '?page=platform&view=schools#school-'.(int)$_SESSION['platform_tenant_id'] : ($ok && (($_SESSION['context_mode']??'')==='tenant') ? '?page=dashboard' : '?page=platform'))); }
        require_superadmin($pdo,$config,$user);
        switch($action){
            case 'create_school':
                $name=clean_text($_POST['name']??'',190,'Nome scuola');
                $code=strtoupper(clean_text($_POST['code']??'',30,'Codice scuola'));
                if(!preg_match('/^[A-Z0-9_-]+$/',$code)) throw new ValidationException('Codice scuola non valido.');
                $type=(string)($_POST['type']??'statale');
                if(!in_array($type,['statale','paritaria','privata'],true)) throw new ValidationException('Tipologia scuola non valida.');
                $levelCodes=selected_level_codes($_POST['level_codes']??($_POST['levels']??[]),[level_from_reference(reference_lookup($pdo,$config,$code),'primaria')]);
                if(!$levelCodes)throw new ValidationException('Seleziona almeno un percorso presente nell’istituto.');
                $primaryCampusName=clean_text($_POST['primary_campus_name']??($_POST['campuses']??'Sede centrale'),190,'Nome prima sede/plesso');
                $adminName=clean_text($_POST['admin_name']??'',190,'Nome amministratore scuola');
                $adminEmail=valid_email((string)($_POST['admin_email']??''));
                if(fetch_one($pdo,'SELECT id FROM '.table($config,'tenants').' WHERE code=?',[$code])) throw new ValidationException('Esiste già una scuola con questo codice.');
                $existing=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$adminEmail]);
                $lookup=reference_lookup($pdo,$config,$code);
                $pdo->beginTransaction();
                execute_sql($pdo,'INSERT INTO '.table($config,'tenants').' (name,code,type,status,is_demo,levels,campuses,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)',[$name,$code,$type,'active',0,tenant_levels_label($levelCodes),$primaryCampusName,now(),now()]);
                $tenantId=(int)$pdo->lastInsertId();
                sync_tenant_levels($pdo,$config,$tenantId,$levelCodes,$lookup?'reference':'manual');
                $campusCode=campus_code_candidate($pdo,$config,$tenantId,$primaryCampusName,strtoupper(clean_text($_POST['primary_campus_code']??'SEDE',40,'Codice plesso',false)));
                execute_sql($pdo,'INSERT INTO '.table($config,'campuses').' (tenant_id,code,name,address,city,postal_code,reference_code,province,region,is_primary,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$tenantId,$campusCode,$primaryCampusName,clean_text($_POST['primary_campus_address']??'',255,'Indirizzo plesso',false)?:null,clean_text($_POST['primary_campus_city']??($lookup['municipality']??''),120,'Comune plesso',false)?:null,clean_text($_POST['primary_campus_postal_code']??'',20,'CAP plesso',false)?:null,strtoupper(clean_text($_POST['primary_campus_reference_code']??$code,80,'Codice meccanografico plesso',false))?:null,clean_text($_POST['primary_campus_province']??($lookup['province']??''),160,'Provincia plesso',false)?:null,clean_text($_POST['primary_campus_region']??($lookup['region']??''),160,'Regione plesso',false)?:null,1,'active',now(),now()]);
                $primaryCampusId=(int)$pdo->lastInsertId();
                record_history($pdo,$config,$tenantId,'campus',$primaryCampusId,'created_primary',(int)$user['id']);
                backfill_registry($pdo,$config);
                if(!empty($_POST['generate_preset'])){
                    $yearRow=fetch_one($pdo,'SELECT id FROM '.table($config,'academic_years').' WHERE tenant_id=? ORDER BY is_current DESC,starts_on DESC LIMIT 1',[$tenantId]);
                    $trackCode=trim((string)($_POST['study_track_code']??''))?:null;$trackName=null;$trackLevel=null;
                    foreach(study_tracks() as $track)if($track['code']===$trackCode){$trackName=$track['name'];$trackLevel=$track['level_code'];}
                    foreach($levelCodes as $levelCode){
                        apply_school_preset($pdo,$config,$tenantId,$primaryCampusId,(int)($yearRow['id']??0),$levelCode,$type,(array)($_POST['sections']??[]),$trackLevel===$levelCode?$trackCode:null,$trackLevel===$levelCode?$trackName:null,null,true,true,$code);
                    }
                }
                [$adminFirst,$adminLast]=split_name($adminName);
                $personId=ensure_person($pdo,$config,$tenantId,$existing?(int)$existing['id']:null,$adminFirst,$adminLast,'staff',$adminEmail);
                if($existing)execute_sql($pdo,'INSERT INTO '.table($config,'memberships').' (identity_id,tenant_id,campus_id,role,label,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
                    [(int)$existing['id'],$tenantId,0,'admin','Amministratore scuola','invited',now(),now()]);
                $rawInvite=create_invitation($pdo,$config,$tenantId,$adminEmail,'admin',(int)$user['id'],$existing?(int)$existing['id']:null,$personId);
                audit($pdo,$config,$tenantId,(int)$user['id'],'school_created',$code);
                $pdo->commit();
                flash_invite($rawInvite);
                flash('Scuola creata: '.$name.' · plesso principale: '.$primaryCampusName.'. Puoi aggiungere altri plessi collegati qui sotto e consegnare il link di invito all’amministratore.'); redirect('?page=platform&view=schools#school-'.$tenantId);
            case 'check_app_update': $st=app_update_check($pdo,$config,(int)$user['id']); flash(!empty($st['available'])?'È disponibile Jisshi '.$st['available_version'].'.':'Jisshi è aggiornato. Ultimo controllo registrato.'); redirect('?page=platform&view=system');
            case 'snooze_app_update': $st=app_update_status($pdo,$config); $st['snoozed_until']=date('Y-m-d H:i:s',time()+7*86400); setting($pdo,$config,'app_update_status',json_encode($st,JSON_UNESCAPED_UNICODE)); audit($pdo,$config,null,(int)$user['id'],'app_update_snoozed','7_days'); flash('Avviso aggiornamento rimandato di 7 giorni.'); redirect('?page=platform');
            case 'set_reference_update_mode':
                $mode=in_array($_POST['reference_update_mode']??'',['off','notify','auto'],true)?$_POST['reference_update_mode']:'notify';
                setting($pdo,$config,'reference_update_mode',$mode);
                audit($pdo,$config,null,(int)$user['id'],'reference_update_mode',$mode);
                flash('Modalità aggiornamento riferimenti ministeriali salvata.');redirect('?page=platform&view=references');
            case 'check_reference_updates':
                $result=reference_check_updates($pdo,$config,(int)$user['id'],false);
                flash('Controllo riferimenti completato: '.$result['available'].' aggiornamenti disponibili, '.$result['applied'].' applicati'.($result['errors']?', '.count($result['errors']).' errori':'').'.');
                redirect('?page=platform&view=references');
            case 'update_reference':
                $datasetCode=strtoupper(clean_text($_POST['dataset_code']??'',80,'Dataset'));
                $meta=reference_stage_update($pdo,$config,$datasetCode,(int)$user['id']);
                if(reference_update_mode($pdo,$config)==='auto'&&($meta['phase']??'')==='ready'){
                    $applied=reference_apply_staged($pdo,$config,$datasetCode,(int)$user['id']);
                    flash('Riferimento aggiornato: '.$applied['name'].' '.$applied['version'].' · '.$applied['entries'].' voci.');
                }elseif(($meta['phase']??'')==='processing'){
                    flash('Elaborazione automatica in corso: '.$meta['processed_records'].' record normalizzati. Avanza da sola, senza ulteriori click.');
                }elseif(($meta['phase']??'')==='paused'){
                    flash('Elaborazione in pausa: usa Riprendi o Annulla.','error');
                }elseif(($meta['phase']??'')==='error'){
                    flash('Elaborazione interrotta: '.($meta['error']??'errore non specificato').' Usa Riprova o Annulla.','error');
                }else{
                    flash('Anteprima pronta: '.$meta['name'].' '.$meta['version'].' · formato '.$meta['chosen_format'].' · '.$meta['diff']['entries'].' voci, '.$meta['diff']['new'].' nuove, '.$meta['diff']['changed'].' modificate, '.$meta['diff']['removed'].' rimosse. Seleziona Applica anteprima per completare.');
                }
                redirect('?page=platform&view=references');
            case 'pause_reference':
                $datasetCode=strtoupper(clean_text($_POST['dataset_code']??'',80,'Dataset'));
                reference_pause($pdo,$config,$datasetCode,(int)$user['id']);
                flash('Elaborazione in pausa.');redirect('?page=platform&view=references');
            case 'cancel_reference':
                $datasetCode=strtoupper(clean_text($_POST['dataset_code']??'',80,'Dataset'));
                $cancelled=reference_cancel($pdo,$config,$datasetCode,(int)$user['id']);
                flash(!empty($cancelled['cancel_pending'])?'Annullamento richiesto: sarà completato al termine del blocco corrente.':'Elaborazione annullata. I dati installati non sono stati modificati.');
                redirect('?page=platform&view=references');
            case 'retry_reference':
                $datasetCode=strtoupper(clean_text($_POST['dataset_code']??'',80,'Dataset'));
                $meta=reference_retry($pdo,$config,$datasetCode,(int)$user['id']);
                flash(($meta['phase']??'')==='ready'?'Anteprima pronta. Seleziona Applica anteprima per completare.':(($meta['phase']??'')==='error'?'Elaborazione interrotta: '.($meta['error']??'errore non specificato'):'Elaborazione automatica ripresa: avanza da sola, senza ulteriori click.'),($meta['phase']??'')==='error'?'error':'success');
                redirect('?page=platform&view=references');
            case 'update_all_references':
                $state=reference_update_all_start($pdo,$config,(int)$user['id'],'manual');
                $payload=reference_update_all_payload($state);
                flash(($state['status']??'')==='done'?'Aggiornamento completo terminato: '.$payload['done'].'/'.$payload['total'].' dataset elaborati. Controlla riepilogo, delta ed errori.':'Aggiornamento completo automatico in corso: '.$payload['done'].'/'.$payload['total'].' dataset. Avanza da solo, senza ulteriori click.');
                redirect('?page=platform&view=references');
            case 'pause_all_references':
                reference_update_all_pause($pdo,$config,(int)$user['id']);
                flash('Aggiornamento completo in pausa.');redirect('?page=platform&view=references');
            case 'cancel_all_references':
                reference_update_all_cancel($pdo,$config,(int)$user['id']);
                flash('Aggiornamento completo annullato. I dataset già applicati restano disponibili con rollback.');redirect('?page=platform&view=references');
            case 'apply_reference_update':
                $datasetCode=strtoupper(clean_text($_POST['dataset_code']??'',80,'Dataset'));
                $applied=reference_apply_staged($pdo,$config,$datasetCode,(int)$user['id']);
                flash('Riferimento aggiornato: '.$applied['name'].' '.$applied['version'].' · '.$applied['entries'].' voci.');redirect('?page=platform&view=references');
            case 'rollback_reference':
                $datasetCode=strtoupper(clean_text($_POST['dataset_code']??'',80,'Dataset'));
                $previous=reference_rollback($pdo,$config,$datasetCode,(int)$user['id']);
                flash('Rollback completato: '.$datasetCode.' '.$previous['version'].'.');redirect('?page=platform&view=references');
            case 'import_reference':
                if(empty($_FILES['reference_file']['tmp_name'])||!is_uploaded_file($_FILES['reference_file']['tmp_name'])||($_FILES['reference_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new ValidationException('File di riferimento non ricevuto.');
                if((int)($_FILES['reference_file']['size']??0)>90*1024*1024)throw new ValidationException('File di riferimento troppo grande: massimo 90 MB. Per dataset più grandi usa Aggiorna, che seleziona JSON ufficiale o fallback CSV/XML.');
                $raw=(string)file_get_contents($_FILES['reference_file']['tmp_name']);
                $checksum=hash('sha256',$raw);
                $entryType=in_array($_POST['entry_type']??'',['school','study_track','subject','competition_class','municipality','province','region'],true)?$_POST['entry_type']:'school';
                $entries=reference_entries_from_rows(reference_parse_rows($raw),['school_type'=>null]);
                $sourceCode=strtoupper(clean_text($_POST['source_code']??'',80,'Codice fonte'));
                $version=clean_text($_POST['version']??'',80,'Versione fonte');
                $pdo->beginTransaction();
                execute_sql($pdo,'INSERT INTO '.table($config,'reference_sources').' (code,name,source_url,license,version,data_date,checksum,status,imported_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),source_url=VALUES(source_url),license=VALUES(license),data_date=VALUES(data_date),checksum=VALUES(checksum),status=\'active\',imported_by=VALUES(imported_by)',
                    [$sourceCode,clean_text($_POST['source_name']??'',190,'Nome fonte'),clean_text($_POST['source_url']??'',500,'URL fonte',false)?:null,clean_text($_POST['license']??'',120,'Licenza',false)?:null,$version,optional_date($_POST['data_date']??'','Data dati'),$checksum,'active',(int)$user['id'],now()]);
                $source=fetch_one($pdo,'SELECT id FROM '.table($config,'reference_sources').' WHERE code=? AND version=?',[$sourceCode,$version]);
                $sourceId=(int)$source['id'];$imported=0;
                foreach($entries as $entry){
                execute_sql($pdo,'INSERT INTO '.table($config,'reference_entries').' (source_id,entry_type,code,name,parent_code,level_code,school_type,municipality,municipality_code,province,region,address,postal_code,study_track,is_primary_site,entry_hash,metadata,search_name,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),parent_code=VALUES(parent_code),level_code=VALUES(level_code),municipality=VALUES(municipality),municipality_code=VALUES(municipality_code),province=VALUES(province),region=VALUES(region),address=VALUES(address),postal_code=VALUES(postal_code),study_track=VALUES(study_track),is_primary_site=VALUES(is_primary_site),entry_hash=VALUES(entry_hash),metadata=VALUES(metadata),search_name=VALUES(search_name),status=\'active\'',
                        [$sourceId,$entryType,$entry['code'],$entry['name'],$entry['parent_code'],$entry['level_code'],null,$entry['municipality'],$entry['municipality_code']??null,$entry['province'],$entry['region'],$entry['address']??null,$entry['postal_code']??null,$entry['study_track']??null,(int)($entry['is_primary_site']??0),reference_entry_hash($entry),json_encode($entry['metadata'],JSON_UNESCAPED_UNICODE),normalize_search($entry['code'].' '.$entry['name'].' '.$entry['municipality'].' '.$entry['province'].' '.$entry['region']),'active']);
                    $imported++;
                }
                if($imported===0)throw new ValidationException('Nessuna voce con codice e denominazione riconosciuta.');
                $pdo->commit();
                audit($pdo,$config,null,(int)$user['id'],'reference_imported',$sourceCode.':'.$version.':'.$imported);
                flash('Snapshot importato: '.$imported.' voci, SHA-256 '.substr($checksum,0,16).'…');
                redirect('?page=platform&view=references');
            case 'update_school':
                $tenantId=(int)($_POST['tenant_id']??0);
                $tenant=fetch_one($pdo,'SELECT * FROM '.table($config,'tenants').' WHERE id=?',[$tenantId]);
                if(!$tenant) throw new ValidationException('Scuola non trovata.');
                $name=clean_text($_POST['name']??'',190,'Nome scuola');
                $type=(string)($_POST['type']??'statale');
                if(!in_array($type,['statale','paritaria','privata'],true)) throw new ValidationException('Tipologia scuola non valida.');
                $levelCodes=selected_level_codes($_POST['level_codes']??($_POST['levels']??[]));
                if(!$levelCodes)throw new ValidationException('Seleziona almeno un percorso presente nell’istituto.');
                $status=(string)$tenant['status'];
                $statusAction=(string)($_POST['status_action']??'');
                if($statusAction==='suspend')$status='suspended';
                elseif($statusAction==='activate')$status='active';
                elseif($statusAction==='archive')$status='archived';
                elseif($statusAction!=='') throw new ValidationException('Azione stato non valida.');
                $pdo->beginTransaction();
                execute_sql($pdo,'UPDATE '.table($config,'tenants').' SET name=?,type=?,status=?,updated_at=? WHERE id=?',[$name,$type,$status,now(),$tenantId]);
                sync_tenant_levels($pdo,$config,$tenantId,$levelCodes,'manual');
                audit($pdo,$config,$tenantId,(int)$user['id'],'school_updated',tenant_status_label($status));
                $pdo->commit();
                flash('Scuola aggiornata: '.$name.' · '.tenant_status_label($status).'.'); redirect('?page=platform&view=schools#school-'.$tenantId);
            case 'create_tenant_campus':
                $tenantId=(int)($_POST['tenant_id']??0);
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'tenants').' WHERE id=?',[$tenantId]))throw new ValidationException('Scuola non trovata.');
                $campusName=clean_text($_POST['name']??'',190,'Nome plesso');
                $existingCampuses=fetch_all($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=?',[$tenantId]);
                $makePrimary=!empty($_POST['is_primary'])||!$existingCampuses;
                $campusCode=campus_code_candidate($pdo,$config,$tenantId,$campusName,strtoupper(clean_text($_POST['code']??'',40,'Codice plesso',false)));
                $pdo->beginTransaction();
                execute_sql($pdo,'INSERT INTO '.table($config,'campuses').' (tenant_id,code,name,address,city,postal_code,reference_code,is_primary,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                    [$tenantId,$campusCode,$campusName,clean_text($_POST['address']??'',255,'Indirizzo',false)?:null,clean_text($_POST['city']??'',120,'Comune',false)?:null,clean_text($_POST['postal_code']??'',20,'CAP',false)?:null,strtoupper(clean_text($_POST['reference_code']??'',80,'Codice meccanografico plesso',false))?:null,0,'active',now(),now()]);
                $campusId=(int)$pdo->lastInsertId();
                if($makePrimary)set_primary_campus($pdo,$config,$tenantId,$campusId,(int)$user['id']);
                record_history($pdo,$config,$tenantId,'campus',$campusId,$makePrimary?'created_primary':'created',(int)$user['id']);
                audit($pdo,$config,$tenantId,(int)$user['id'],'campus_created',(string)$campusId);
                $pdo->commit();
                flash($makePrimary?'Plesso principale creato e collegato.':'Plesso collegato creato.');redirect('?page=platform&view=schools#school-'.$tenantId);
            case 'set_tenant_primary_campus':
                $tenantId=(int)($_POST['tenant_id']??0);$campusId=(int)($_POST['campus_id']??0);
                $pdo->beginTransaction();set_primary_campus($pdo,$config,$tenantId,$campusId,(int)$user['id']);$pdo->commit();
                flash('Plesso principale aggiornato.');redirect('?page=platform&view=schools#school-'.$tenantId);
            case 'install_demo':
                $created=seed_demo($pdo,$config);
                audit($pdo,$config,null,(int)$user['id'],'demo_installed',$created?'create':'reactivated');
                flash($created?'Scuola demo installata con dati inventati.':'Scuola demo già presente e riattivata.'); redirect('?page=platform&view=demo');
            case 'remove_demo':
                if(trim((string)($_POST['confirm']??''))!=='ELIMINA DEMO') throw new ValidationException('Scrivi ELIMINA DEMO per confermare.');
                $removed=remove_demo($pdo,$config);
                audit($pdo,$config,null,(int)$user['id'],'demo_removed',(string)$removed);
                flash($removed?'Demo rimossa. Le scuole reali non sono state toccate.':'Nessuna demo da rimuovere.'); redirect('?page=platform&view=demo');
            case 'run_maintenance':
                $result=process_jobs($pdo,$config,50,20);
                audit($pdo,$config,null,(int)$user['id'],'maintenance_run',(string)$result['processed']);
                flash('Manutenzione completata: '.$result['processed'].' lavori elaborati.'); redirect('?page=platform&view=system');
            case 'set_cron_mode':
                $mode=in_array($_POST['cron_mode']??'', ['none','cronjob','hosting'], true)?$_POST['cron_mode']:'none';
                setting($pdo,$config,'cron_mode',$mode);
                audit($pdo,$config,null,(int)$user['id'],'cron_mode_updated',$mode);
                flash('Modalità manutenzione aggiornata.'); redirect('?page=platform&view=system');
            case 'set_automation':
                $policy=in_array($_POST['app_update_policy']??'',['notify','auto','off'],true)?$_POST['app_update_policy']:'notify';
                $start=preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',(string)($_POST['nightly_start']??''))?$_POST['nightly_start']:'02:00';
                $end=preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',(string)($_POST['nightly_end']??''))?$_POST['nightly_end']:'05:00';
                setting($pdo,$config,'app_update_policy',$policy);
                setting($pdo,$config,'nightly_enabled',!empty($_POST['nightly_enabled'])?'1':'0');
                setting($pdo,$config,'nightly_start',$start);setting($pdo,$config,'nightly_end',$end);
                audit($pdo,$config,null,(int)$user['id'],'automation_updated',$policy.':'.$start.'-'.$end);
                flash('Automazione notturna salvata. L’aggiornamento applicativo automatico richiede cron attivo e politica Automatico.');redirect('?page=platform&view=system');
            case 'save_integration':{
                $code=(string)($_POST['integration']??'');$defs=integration_definitions();if(!isset($defs[$code]))throw new ValidationException('Integrazione non riconosciuta.');
                $cfg=integration_config($pdo,$config,$code);$cfg['environment']=in_array($_POST['environment']??'',['mock','sandbox','production'],true)?$_POST['environment']:'mock';
                $cfg['school_types']=array_values(array_intersect(['statale','paritaria','privata'],array_map('trim',explode(',',(string)($_POST['school_types']??'')))));
                foreach($defs[$code]['fields'] as $field=>$label){$v=trim((string)($_POST['field_'.$field]??''));if($v!=='')$cfg['fields'][$field]=$v;}
                $cfg['checklist']=[];foreach((array)($_POST['checklist']??[]) as $i)$cfg['checklist'][(int)$i]=true;
                integration_save_config($pdo,$config,$code,$cfg);audit($pdo,$config,null,(int)$user['id'],'integration_config_saved',$code.':'.$cfg['environment']);
                flash('Configurazione integrazione salvata cifrata. Stato: '.integration_status($cfg,$defs[$code]));redirect('?page=platform&view=integrations');}
            case 'test_integration':{
                $code=(string)($_POST['integration']??'');$payload=json_decode((string)($_POST['payload']??''),true);if(!is_array($payload))throw new ValidationException('Tracciato JSON non valido.');
                $errors=integration_validate_payload($code,$payload);if($errors)throw new ValidationException('Tracciato non valido: '.implode('; ',$errors));
                integration_queue($pdo,$config,$code,null,'mock_validation',$payload);audit($pdo,$config,null,(int)$user['id'],'integration_mock_queued',$code);
                flash('Tracciato valido e lavoro mock accodato. Nessun invio esterno eseguito.');redirect('?page=platform&view=integrations');}
            case 'set_backup_policy':{
                setting($pdo,$config,'backup_retention_days',(string)max(1,min(3650,(int)($_POST['retention_days']??30))));
                setting($pdo,$config,'backup_rpo_hours',(string)max(1,min(720,(int)($_POST['rpo_hours']??24))));
                setting($pdo,$config,'backup_rto_hours',(string)max(1,min(720,(int)($_POST['rto_hours']??8))));
                setting($pdo,$config,'backup_verify_frequency_days',(string)max(1,min(365,(int)($_POST['verify_frequency_days']??30))));
                audit($pdo,$config,null,(int)$user['id'],'backup_policy_saved','');flash('Politica backup/DR salvata.');redirect('?page=platform&view=system');}
            case 'verify_backup':{
                if(($_FILES['backup']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new ValidationException('Carica un archivio da verificare.');
                if((int)($_FILES['backup']['size']??0)>50*1024*1024)throw new ValidationException('Archivio troppo grande: massimo 50 MB.');
                try{$raw=json_decode((string)file_get_contents($_FILES['backup']['tmp_name']),true,512,JSON_THROW_ON_ERROR);}catch(JsonException){throw new ValidationException('Archivio backup non valido.');}
                $payload=tenant_backup_decrypt($raw,(string)($_POST['passphrase']??''));
                $payload=(($payload['scope']??'')==='tenant')?validate_tenant_backup($payload):validate_platform_backup($payload);
                backup_run_record($pdo,$config,isset($payload['tenant']['id'])?(int)$payload['tenant']['id']:null,(string)($payload['scope']??'platform'),'verify',$payload,(int)$user['id'],!empty($raw['encrypted']));
                audit($pdo,$config,null,(int)$user['id'],'backup_verified',(string)($payload['scope']??'platform'));
                flash('Archivio verificato: struttura, checksum, conteggi e allegati coerenti. Nessun dato ripristinato.');redirect('?page=platform&view=system');}
            case 'preview_platform_backup':{
                if(($_FILES['backup']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new ValidationException('Carica l’archivio unico piattaforma.');
                if((int)($_FILES['backup']['size']??0)>50*1024*1024)throw new ValidationException('Archivio troppo grande: massimo 50 MB.');
                try{$raw=json_decode((string)file_get_contents($_FILES['backup']['tmp_name']),true,512,JSON_THROW_ON_ERROR);}catch(JsonException){throw new ValidationException('Archivio backup non valido.');}
                $payload=validate_platform_backup(tenant_backup_decrypt($raw,(string)($_POST['passphrase']??'')));
                $dir=JISSHI_ROOT.'/jisshi-storage/backup-staging';if(!is_dir($dir))mkdir($dir,0770,true);@file_put_contents($dir.'/.htaccess',"Require all denied\nDeny from all\n");
                $token=bin2hex(random_bytes(16));backup_staging_write($config,$dir.'/'.$token.'.json',$payload);
                $_SESSION['platform_backup_preview']=['token'=>$token,'manifest'=>['version'=>$payload['version']??'','created_at'=>$payload['created_at']??'','tenants'=>$payload['tenants']??[],'counts'=>$payload['counts']??[],'checksum'=>$payload['checksum']??'']];
                audit($pdo,$config,null,(int)$user['id'],'platform_backup_preview',count($payload['tenants']??[]).' tenant');flash('Anteprima archivio unico pronta: seleziona il codice meccanografico da ripristinare.');redirect('?page=platform&view=system');}
            case 'confirm_platform_tenant_restore':{
                $preview=$_SESSION['platform_backup_preview']??null;if(!$preview)throw new ValidationException('Nessuna anteprima archivio unico attiva.');
                $code=strtoupper(trim((string)($_POST['mechanographic_code']??'')));if($code==='')throw new ValidationException('Indica il codice meccanografico del tenant da ripristinare.');
                if(trim((string)($_POST['confirm_text']??''))!=='RIPRISTINA '.$code)throw new ValidationException('Scrivi RIPRISTINA '.$code.' per confermare.');
                $file=JISSHI_ROOT.'/jisshi-storage/backup-staging/'.preg_replace('/[^a-f0-9]/','',(string)$preview['token']).'.json';
                $payload=backup_staging_read($config,$file);if(!is_array($payload))throw new ValidationException('Anteprima archivio non più disponibile.');
                $result=restore_platform_tenant_by_code($pdo,$config,$payload,$code,(int)$user['id']);@unlink($file);unset($_SESSION['platform_backup_preview']);
                flash('Tenant '.$code.' ripristinato dall’archivio unico; altri tenant preservati. Snapshot pre-ripristino: '.$result['rollback']);redirect('?page=platform&view=schools#school-'.$result['tenant_id']);}
            case 'preview_tenant_backup':
                $tenantId=(int)($_POST['tenant_id']??0); if(!fetch_one($pdo,'SELECT id FROM '.table($config,'tenants').' WHERE id=?',[$tenantId]))throw new ValidationException('Scuola non trovata.');
                if(($_FILES['backup']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new ValidationException('Carica un file backup tenant.');
                if((int)($_FILES['backup']['size']??0)>25*1024*1024)throw new ValidationException('Backup tenant troppo grande: massimo 25 MB.');
                try{$raw=json_decode((string)file_get_contents($_FILES['backup']['tmp_name']),true,512,JSON_THROW_ON_ERROR);}catch(JsonException){throw new ValidationException('Backup tenant non valido.');}
                $payload=validate_tenant_backup(tenant_backup_decrypt($raw,(string)($_POST['passphrase']??'')));
                $dir=JISSHI_ROOT.'/jisshi-storage/backup-staging';if(!is_dir($dir))mkdir($dir,0770,true);@file_put_contents($dir.'/.htaccess',"Require all denied\nDeny from all\n");
                $token=bin2hex(random_bytes(16));backup_staging_write($config,$dir.'/'.$token.'.json',$payload);
                $_SESSION['tenant_backup_preview']=['token'=>$token,'tenant_id'=>$tenantId,'manifest'=>['version'=>$payload['version']??'','created_at'=>$payload['created_at']??'','tenant'=>$payload['tenant']??[],'counts'=>$payload['counts']??[],'checksum'=>$payload['checksum']??'']];
                audit($pdo,$config,$tenantId,(int)$user['id'],'tenant_backup_preview','');flash('Anteprima backup tenant pronta: verifica contenuto e conferma forte.');redirect('?page=platform&view=system');
            case 'confirm_tenant_backup':
                $preview=$_SESSION['tenant_backup_preview']??null;if(!$preview)throw new ValidationException('Nessuna anteprima backup tenant attiva.');
                if(trim((string)($_POST['confirm_text']??''))!=='RIPRISTINA TENANT')throw new ValidationException('Scrivi RIPRISTINA TENANT per confermare.');
                $file=JISSHI_ROOT.'/jisshi-storage/backup-staging/'.preg_replace('/[^a-f0-9]/','',(string)$preview['token']).'.json';
                $payload=backup_staging_read($config,$file);if(!is_array($payload))throw new ValidationException('Anteprima backup non più disponibile.');
                $rollback=restore_tenant_backup($pdo,$config,$payload,(int)$preview['tenant_id'],(int)$user['id']);@unlink($file);unset($_SESSION['tenant_backup_preview']);
                flash('Backup tenant ripristinato in isolamento. Snapshot pre-ripristino: '.$rollback);redirect('?page=platform&view=schools#school-'.(int)$preview['tenant_id']);
            case 'restore_backup':
                if(trim((string)($_POST['confirm_text']??''))!=='RIPRISTINA PIATTAFORMA') throw new ValidationException('Scrivi RIPRISTINA PIATTAFORMA per confermare.');
                if(empty($_FILES['backup']['tmp_name'])||!is_uploaded_file($_FILES['backup']['tmp_name'])||($_FILES['backup']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new ValidationException('File backup non ricevuto.');
                if((int)($_FILES['backup']['size']??0)>50*1024*1024) throw new ValidationException('Archivio troppo grande: massimo 50 MB.');
                try { $data=json_decode((string)file_get_contents($_FILES['backup']['tmp_name']),true,64,JSON_THROW_ON_ERROR); }
                catch(JsonException) { throw new ValidationException('Backup non valido.'); }
                if(!is_array($data))throw new ValidationException('Archivio non valido.');$data=validate_platform_backup(tenant_backup_decrypt($data,(string)($_POST['passphrase']??'')));
                $rollbackDir=JISSHI_ROOT.'/jisshi-storage/backup-rollback';$rollbackFile=$rollbackDir.'/platform-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json';
                backup_staging_write($config,$rollbackFile,platform_backup_data($pdo,$config));
                restore_backup($pdo,$config,$data);backup_run_record($pdo,$config,null,'platform','restore',$data,(int)$user['id'],false);
                create_schema($pdo,$config);
                audit($pdo,$config,null,(int)$user['id'],'backup_restored','');
                flash('Backup completo ripristinato. Snapshot pre-ripristino cifrato: '.basename($rollbackFile)); redirect('?page=platform&view=system');
            case 'platform_invite_user': {
                $tenantId=(int)($_POST['tenant_id']??0);$tenantRow=fetch_one($pdo,'SELECT * FROM '.table($config,'tenants').' WHERE id=? AND status=\'active\'',[$tenantId]);if(!$tenantRow)throw new ValidationException('Scuola non trovata o non attiva.');
                $role=(string)($_POST['role']??'teacher');if(!in_array($role,['admin','secretary','teacher','parent','student'],true))throw new ValidationException('Ruolo non valido.');
                $first=clean_text($_POST['first_name']??'',100,'Nome');$last=clean_text($_POST['last_name']??'',100,'Cognome');$email=valid_email((string)($_POST['email']??''));
                $identity=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$email]);
                $type=in_array($role,['admin','secretary','teacher'],true)?'staff':($role==='parent'?'guardian':'student');
                $personId=ensure_person($pdo,$config,$tenantId,$identity?(int)$identity['id']:null,$first,$last,$type,$email);
                if($identity)execute_sql($pdo,'INSERT INTO '.table($config,'memberships').' (identity_id,tenant_id,campus_id,role,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=IF(status=\'active\',status,\'invited\'),updated_at=VALUES(updated_at)',[(int)$identity['id'],$tenantId,0,$role,'invited',now(),now()]);
                flash_invite(create_invitation($pdo,$config,$tenantId,$email,$role,(int)$user['id'],$identity?(int)$identity['id']:null,$personId));
                audit($pdo,$config,$tenantId,(int)$user['id'],'platform_user_invited',$role);flash('Invito utente creato.');redirect('?page=platform&view=users');}
            case 'user_identity_status': {
                if(empty($_POST['confirm']))throw new ValidationException('Conferma necessaria.');
                $identityId=(int)($_POST['identity_id']??0);$status=in_array($_POST['status']??'',['active','suspended'],true)?$_POST['status']:'active';
                if($identityId===(int)$user['id'])throw new ValidationException('Non puoi modificare lo stato del tuo account superadmin.');
                if(is_superadmin($pdo,$config,$identityId))throw new ValidationException('Lo stato di un altro superadmin non è modificabile da questa funzione.');
                execute_sql($pdo,'UPDATE '.table($config,'identities').' SET status=?,updated_at=? WHERE id=?',[$status,now(),$identityId]);
                if($status!=='active')execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[now(),$identityId]);
                audit($pdo,$config,null,(int)$user['id'],'user_identity_status','target='.$identityId.' status='.$status);flash('Stato account aggiornato.');redirect('?page=platform&view=users&user_id='.$identityId);}
            case 'platform_membership_status': {
                if(empty($_POST['confirm']))throw new ValidationException('Conferma necessaria.');
                $membership=fetch_one($pdo,'SELECT * FROM '.table($config,'memberships').' WHERE id=?',[(int)($_POST['membership_id']??0)]);if(!$membership)throw new ValidationException('Membership non trovata.');
                $status=in_array($_POST['status']??'',['active','suspended','archived'],true)?$_POST['status']:'active';
                if($membership['role']==='admin'&&$status!=='active'){ $admins=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'memberships').' WHERE tenant_id=? AND role=\'admin\' AND status=\'active\'',[(int)$membership['tenant_id']])['c']??0); if($admins<=1)throw new ValidationException('Non è possibile sospendere o archiviare l’ultimo amministratore attivo.');}
                execute_sql($pdo,'UPDATE '.table($config,'memberships').' SET status=?,updated_at=? WHERE id=?',[$status,now(),(int)$membership['id']]);
                audit($pdo,$config,(int)$membership['tenant_id'],(int)$user['id'],'platform_membership_status','membership='.(int)$membership['id'].' status='.$status);flash('Membership aggiornata.');redirect('?page=platform&view=users&user_id='.(int)$membership['identity_id']);}
            case 'user_reset_link': case 'user_revoke_sessions': case 'user_disable_mfa': case 'user_revoke_passkey': {
                if(empty($_POST['confirm']))throw new ValidationException('Conferma necessaria.');
                $identityId=(int)($_POST['identity_id']??0);$identity=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE id=?',[$identityId]);if(!$identity)throw new ValidationException('Utente non trovato.');
                if($action==='user_reset_link'){if(is_superadmin($pdo,$config,$identityId)&&$identityId!==(int)$user['id'])throw new ValidationException('Reset di un altro superadmin non consentito da questa funzione.');$_SESSION['reset_link']=create_reset_link($pdo,$config,$identityId,(int)$user['id']);flash('Link di reset sicuro generato.');}
                elseif($action==='user_revoke_sessions'){execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[now(),$identityId]);audit($pdo,$config,null,(int)$user['id'],'user_sessions_revoked','target='.$identityId);flash('Sessioni utente revocate.');}
                elseif($action==='user_disable_mfa'){require_current_password($pdo,$config,(int)$user['id']);execute_sql($pdo,'UPDATE '.table($config,'identity_mfa').' SET enabled=0,updated_at=? WHERE identity_id=?',[now(),$identityId]);audit($pdo,$config,null,(int)$user['id'],'user_mfa_disabled_by_superadmin','target='.$identityId);flash('MFA utente disattivata.');}
                else{require_current_password($pdo,$config,(int)$user['id']);execute_sql($pdo,'UPDATE '.table($config,'webauthn_credentials').' SET revoked_at=? WHERE id=? AND identity_id=?',[now(),(int)($_POST['credential_id']??0),$identityId]);audit($pdo,$config,null,(int)$user['id'],'user_passkey_revoked_by_superadmin','target='.$identityId);flash('Passkey utente revocata.');}
                redirect('?page=platform&view=users&user_id='.$identityId);}
            case 'bulk_users': {
                if(empty($_POST['confirm']))throw new ValidationException('Conferma necessaria per azione multipla.');
                $ids=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['identity_ids']??[])))));if(!$ids||count($ids)>500)throw new ValidationException('Seleziona da 1 a 500 utenti.');
                $bulk=(string)($_POST['bulk_action']??'');$done=0;
                foreach($ids as $identityId){if($identityId===(int)$user['id']||is_superadmin($pdo,$config,$identityId))continue;
                    if($bulk==='activate')execute_sql($pdo,'UPDATE '.table($config,'identities').' SET status=\'active\',updated_at=? WHERE id=?',[now(),$identityId]);
                    elseif($bulk==='suspend'){execute_sql($pdo,'UPDATE '.table($config,'identities').' SET status=\'suspended\',updated_at=? WHERE id=?',[now(),$identityId]);execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[now(),$identityId]);}
                    elseif($bulk==='revoke_sessions')execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[now(),$identityId]);
                    else throw new ValidationException('Azione multipla non valida.');
                    $done++;}
                audit($pdo,$config,null,(int)$user['id'],'users_bulk',$bulk.':'.$done);flash($done.' utenti aggiornati.');redirect('?page=platform&view=users');}
            case 'import_users_preview': {
                $_SESSION['user_import_preview_global']=['rows'=>user_import_preview_from_upload(true)];flash('Anteprima importazione utenti pronta.');redirect('?page=platform&view=users');}
            case 'import_users_cancel': unset($_SESSION['user_import_preview_global']);flash('Anteprima importazione annullata.');redirect('?page=platform&view=users');
            case 'import_users_commit': {
                if(empty($_POST['confirm']))throw new ValidationException('Conferma necessaria.');
                $preview=$_SESSION['user_import_preview_global']??null;if(!is_array($preview))throw new ValidationException('Anteprima importazione non disponibile.');
                $created=0;$skipped=0;$pdo->beginTransaction();
                foreach($preview['rows']??[] as $row){if(!empty($row['errors'])||!empty($row['duplicate'])){$skipped++;continue;}
                    $tenantRow=fetch_one($pdo,'SELECT id FROM '.table($config,'tenants').' WHERE code=? AND status=\'active\'',[$row['tenant_code']]);if(!$tenantRow){$skipped++;continue;}
                    $tenantId=(int)$tenantRow['id'];$campusId=0;if(!empty($row['campus_code'])){$campus=fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=? AND code=?',[$tenantId,$row['campus_code']]);$campusId=(int)($campus['id']??0);}
                    $identity=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$row['email']]);
                    $type=in_array($row['role'],['admin','secretary','teacher'],true)?'staff':($row['role']==='parent'?'guardian':'student');
                    $personId=ensure_person($pdo,$config,$tenantId,$identity?(int)$identity['id']:null,$row['first_name'],$row['last_name'],$type,$row['email']);
                    if($identity)execute_sql($pdo,'INSERT INTO '.table($config,'memberships').' (identity_id,tenant_id,campus_id,role,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=IF(status=\'active\',status,\'invited\'),updated_at=VALUES(updated_at)',[(int)$identity['id'],$tenantId,$campusId,$row['role'],'invited',now(),now()]);
                    create_invitation($pdo,$config,$tenantId,$row['email'],$row['role'],(int)$user['id'],$identity?(int)$identity['id']:null,$personId,null,$campusId);$created++;}
                $pdo->commit();unset($_SESSION['user_import_preview_global']);audit($pdo,$config,null,(int)$user['id'],'users_imported','created='.$created.' skipped='.$skipped);flash('Importazione utenti completata: '.$created.' inviti creati, '.$skipped.' righe saltate.');redirect('?page=platform&view=users');}
            case 'start_impersonation': {
                if(empty($_POST['confirm']))throw new ValidationException('Conferma necessaria.');
                require_current_password($pdo,$config,(int)$user['id']);
                $reason=clean_text($_POST['reason']??'',300,'Motivo impersonificazione');if(mb_strlen($reason)<10)throw new ValidationException('Il motivo deve contenere almeno 10 caratteri.');
                $duration=max(5,min(60,(int)($_POST['duration_minutes']??15)));if(!in_array($duration,[5,15,30,60],true))$duration=15;
                $membership=fetch_one($pdo,'SELECT m.*,t.name tenant_name,t.status tenant_status,i.name target_name,i.email target_email,i.status identity_status FROM '.table($config,'memberships').' m JOIN '.table($config,'tenants').' t ON t.id=m.tenant_id JOIN '.table($config,'identities').' i ON i.id=m.identity_id WHERE m.id=?',[(int)($_POST['membership_id']??0)]);
                if(!$membership||$membership['status']!=='active'||$membership['tenant_status']!=='active'||($membership['identity_status']??'active')!=='active')throw new ValidationException('Utente, scuola o ruolo non disponibili per impersonificazione.');
                if((int)$membership['identity_id']===(int)$user['id'])throw new ValidationException('Non puoi impersonare te stesso.');
                if(is_superadmin($pdo,$config,(int)$membership['identity_id']))throw new ValidationException('Impersonificazione di altri superadmin non consentita.');
                $today=date('Y-m-d');if((!empty($membership['valid_from'])&&$membership['valid_from']>$today)||(!empty($membership['valid_to'])&&$membership['valid_to']<$today))throw new ValidationException('Membership non valida nella data corrente.');
                $_SESSION['impersonation']=['actor_id'=>(int)$user['id'],'actor_name'=>$user['name'],'target_id'=>(int)$membership['identity_id'],'target_name'=>$membership['target_name'],'tenant_id'=>(int)$membership['tenant_id'],'membership_id'=>(int)$membership['id'],'role'=>$membership['role'],'reason'=>$reason,'started_at'=>time(),'expires_at'=>time()+$duration*60];
                $_SESSION['membership_id']=(int)$membership['id'];$_SESSION['context_mode']='tenant';unset($_SESSION['superadmin_context'],$_SESSION['platform_tenant_id']);
                audit($pdo,$config,(int)$membership['tenant_id'],(int)$user['id'],'impersonation_started','target='.(int)$membership['identity_id'].' role='.$membership['role'].' duration='.$duration.' reason='.$reason);
                session_regenerate_id(true);rotate_csrf();flash('Impersonificazione avviata per '.$duration.' minuti.');redirect('?page=dashboard');}
            case 'stop_impersonation': {
                $imp=end_impersonation($pdo,$config,'manual');flash($imp?'Impersonificazione terminata.':'Nessuna impersonificazione attiva.');redirect('?page=platform&view=users'.($imp?'&user_id='.(int)$imp['target_id']:''));}
            default:
                throw new ValidationException('Azione piattaforma non riconosciuta.');
        }
    } catch(ValidationException $e){
        if($pdo->inTransaction())$pdo->rollBack();
        flash($e->getMessage(),'error'); redirect(str_contains($action,'user')||str_contains($action,'impersonation')||str_contains($action,'membership')?'?page=platform&view=users':'?page=platform');
        if($pdo->inTransaction())$pdo->rollBack();
        flash($e->getMessage(),'error'); redirect(str_contains($action,'module')?'?page=modules&module='.urlencode((string)($_POST['module']??'segreteria')):'?page=dashboard');
    } catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        error_log('Jisshi platform action failed: '.get_class($e));
        flash('Operazione non riuscita. Riprova o controlla i dati inseriti.','error'); redirect('?page=platform');
    }
}

function admin_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $view=(string)($_GET['view']??'overview');
    if(!in_array($view,['overview','imports','quality','audit'],true))$view='overview';
    $body=page_header($context,'Gestione scuola','Importazioni, qualità dati, esportazioni e audit').invite_flash_html();
    $body.='<div class="grid" data-area="overview"><article class="tile"><small>Scuola</small><strong class="text-value">'.h($context['tenant_name']).'</strong><p>'.h($context['tenant_code']).'</p></article>'
        .'<article class="tile"><small>Ruolo</small><strong class="text-value">'.h(role_label($context['role'])).'</strong><p>Permessi limitati a questa scuola.</p></article>'
        .'<article class="tile"><small>Versione</small><strong>'.JISSHI_VERSION.'</strong><p>Backup completo e sistema: solo superadmin.</p></article></div>';
    if(can_manage($context))$body.=tabs_html('admin',$view,['overview'=>'Panoramica','imports'=>'Importazioni','quality'=>'Qualità dati','audit'=>'Registro attività']);
    if(!can_manage($context)) return $body;
    if($view==='overview'&&$context['role']==='admin')$body.='<section class="section"><h2>Backup</h2><p>Il backup è un unico archivio piattaforma gestito dal superadmin. In caso di necessità il superadmin può ripristinare questa sola scuola indicando il suo codice meccanografico, preservando gli altri tenant.</p></section>';
    if($view==='imports'){
        $preview=$_SESSION['import_preview']??null;
        $body.='<section class="section"><h2>Importazione CSV studenti</h2><p class="muted">Intestazioni supportate: <code>nome;cognome;classe;data_nascita;codice;email</code>. Separatore punto e virgola o virgola. Prima della conferma viene mostrata un’anteprima con errori e duplicati; nessuna scrittura avviene durante la verifica.</p>'
            .'<form method="post" enctype="multipart/form-data">'.csrf_field().'<input type="hidden" name="action" value="import_preview"><label>File CSV<input type="file" name="csv" accept=".csv,text/csv" required></label><div class="actions"><span class="muted">Massimo 1.000 righe e 2 MB.</span><button class="btn primary">Verifica file</button></div></form></section>';
        if(is_array($preview) && (int)($preview['tenant_id']??0)===$tenant){
            $rows=$preview['rows']??[];$errors=array_filter($rows,fn($r)=>!empty($r['errors']));$dups=array_filter($rows,fn($r)=>!empty($r['duplicate']));
            $body.='<section class="section detail-card"><h2>Anteprima importazione</h2><div class="quality-grid"><div class="quality-card"><strong>'.count($rows).'</strong><span>Righe lette</span></div><div class="quality-card"><strong>'.count($errors).'</strong><span>Righe con errori</span></div><div class="quality-card"><strong>'.count($dups).'</strong><span>Duplicati</span></div><div class="quality-card"><strong>'.count($preview['missing_classes']??[]).'</strong><span>Classi mancanti</span></div></div>';
            if(!empty($preview['missing_classes']))$body.='<p><strong>Classi mancanti:</strong> '.h(implode(', ',$preview['missing_classes'])).'</p>';
            $body.='<div class="table-wrap"><table><thead><tr><th scope="col">Riga</th><th scope="col">Studente</th><th scope="col">Classe</th><th scope="col">Esito verifica</th></tr></thead><tbody>';
            foreach(array_slice($rows,0,100) as $r){
                $issues=array_merge($r['errors']??[],!empty($r['duplicate'])?['Duplicato: '.$r['duplicate']]:[]);
                $body.='<tr><td>'.(int)$r['line'].'</td><td>'.h(trim(($r['first_name']??'').' '.($r['last_name']??''))).'</td><td>'.h($r['class_name']?:'—').'</td><td>'.($issues?'<span class="badge bad">'.h(implode('; ',$issues)).'</span>':'<span class="badge">Valida</span>').'</td></tr>';
            }
            $body.='</tbody></table></div><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="import_commit">'
                .'<label class="checkbox"><input type="checkbox" name="create_classes" value="1"> Crea le classi mancanti elencate</label>'
                .'<label>Duplicati<select name="duplicate_mode"><option value="skip">Salta duplicati</option><option value="update_missing">Aggiorna solo campi mancanti</option></select></label>'
                .'<label class="checkbox full"><input type="checkbox" name="confirm" value="1" required> Confermo l’importazione delle righe valide</label></div>'
                .'<div class="actions"><button class="btn ghost" name="action" value="import_cancel">Annulla anteprima</button><button class="btn primary">Conferma importazione</button></div></form></section>';
        }
        $report=$_SESSION['import_report']??null;
        if(is_array($report))$body.='<section class="section"><h2>Ultimo report importazione</h2><p>Creati: <strong>'.(int)$report['created'].'</strong> · Aggiornati: <strong>'.(int)$report['updated'].'</strong> · Saltati: <strong>'.(int)$report['skipped'].'</strong> · Errori: <strong>'.(int)$report['errors'].'</strong></p></section>';
        return $body;
    }
    if($view==='quality'){
        $counts=registry_counts($pdo,$config,$tenant);
        $labels=['missing_levels'=>'Percorsi istituto non configurati','missing_primary_campus'=>'Plesso principale mancante','students_without_class'=>'Studenti senza classe','students_without_guardian'=>'Studenti senza tutore attivo','pending_invites'=>'Inviti in attesa','expired_invites'=>'Inviti scaduti','possible_duplicates'=>'Gruppi di possibili duplicati','empty_classes'=>'Classi vuote','classes_without_teachers'=>'Classi senza docenti assegnati'];
        $body.='<section class="section"><h2>Qualità dati</h2><div class="table-wrap"><table><thead><tr><th scope="col">Controllo</th><th scope="col">Elementi</th><th scope="col">Azione</th></tr></thead><tbody>';
        foreach($labels as $key=>$label){
            $href=$key==='missing_primary_campus'?'?page=classes&view=campuses':($key==='missing_levels'?'?page=classes&view=config':($key==='students_without_class'?'?page=people&view=students&quality=without_class':($key==='students_without_guardian'?'?page=people&view=students&quality=without_guardian':($key==='empty_classes'||$key==='classes_without_teachers'?'?page=classes':'?page=people&view=access'))));
            $body.='<tr><td>'.h($label).'</td><td><strong>'.$counts[$key].'</strong></td><td><a class="btn secondary" href="'.$href.'">Apri elenco</a></td></tr>';
        }
        $dups=fetch_all($pdo,'SELECT search_name,birth_date,COUNT(*) c FROM '.table($config,'people').' WHERE tenant_id=? AND status=\'active\' GROUP BY search_name,birth_date HAVING COUNT(*)>1 ORDER BY c DESC LIMIT 50',[$tenant]);
        $body.='</tbody></table></div><h3>Possibili duplicati</h3>';
        if(!$dups)$body.='<p class="muted">Nessun possibile duplicato rilevato con nome normalizzato e data di nascita.</p>';
        foreach($dups as $d)$body.='<div class="row"><div><strong>'.h($d['search_name']).'</strong><br><span class="muted">Data nascita: '.h($d['birth_date']?:'non indicata').'</span></div><span class="badge warn">'.(int)$d['c'].' schede</span></div>';
        return $body.'</section>';
    }
    if($view==='audit'){
        if($module==='report'&&$can)$body.='<form method="post" class="inline-form mt-4">'.csrf_field().'<input type="hidden" name="action" value="create_api_token"><label class="checkbox"><input type="checkbox" name="confirm_sensitive" value="1" required> Confermo azione sensibile</label><label>Nome token API<input name="name" value="Reportistica"></label><button class="btn secondary">Crea token API sola lettura</button></form><p class="muted">Endpoint: <code>?route=api_modules</code> con header Authorization Bearer. Export CSV gestioni: <code>?route=export_modules</code>.</p>';
 $q=trim((string)($_GET['q']??''));
        $where='a.tenant_id=?';$params=[$tenant];
        if($q!==''){$where.=' AND (a.action LIKE ? OR a.details LIKE ?)';$like='%'.$q.'%';array_push($params,$like,$like);}
        $audit=fetch_all($pdo,'SELECT a.*,i.name identity_name FROM '.table($config,'audit').' a LEFT JOIN '.table($config,'identities').' i ON i.id=a.identity_id WHERE '.$where.' ORDER BY a.created_at DESC LIMIT 100',$params);
        $body.='<section class="section"><h2>Registro attività</h2>'.filter_toolbar('admin','Cerca azione o dettaglio tecnico',['view'=>'audit']).'<button class="btn secondary">Cerca</button><a class="btn ghost" href="?page=admin&view=audit">Azzera</a></form><div class="table-wrap"><table><thead><tr><th scope="col">Quando</th><th scope="col">Utente</th><th scope="col">Azione</th><th scope="col">Dettagli</th></tr></thead><tbody>';
        foreach($audit as $a)$body.='<tr><td>'.h($a['created_at']).'</td><td>'.h($a['identity_name']?:'Sistema').'</td><td>'.h($a['action']).'</td><td>'.h($a['details']).'</td></tr>';
        return $body.'</tbody></table></div></section>';
    }
    $body.='<section class="section"><h2>Operazioni frequenti</h2><div class="action-row"><a class="btn primary" href="?page=admin&view=imports">Importa studenti</a><a class="btn secondary" href="?page=people&view=access">Gestisci inviti</a><a class="btn secondary" href="?page=admin&view=quality">Controlla qualità dati</a></div></section>';
    $body.='<section class="section"><h2>Esportazione scuola</h2><p class="muted">Esporta solo gli studenti di questa scuola. Le celle che iniziano con caratteri di formula vengono neutralizzate.</p>'
        .'<form method="post" action="?route=export_students">'.csrf_field().'<button class="btn secondary" type="submit">Esporta studenti CSV</button></form></section>';
    return $body;
}

function require_admin(array $context): void { if(empty($context['superadmin_context'])&&$context['role']!=='admin'){http_response_code(403);exit('Permesso negato.');} }
function require_manage(array $context): void { if(!can_manage($context)){http_response_code(403);exit('Permesso negato.');} }
function require_teacher_or_manage(array $context): void { if(empty($context['superadmin_context'])&&!can_manage($context)&&!is_teacher($context)){http_response_code(403);exit('Permesso negato.');} }

function handle_action(PDO $pdo, array $config, array $user, array $context): void {
    require_csrf();
    $action=(string)($_POST['action']??'');
    $tenant=(int)$context['tenant_id'];
    try {
        if(impersonation_state() && $action!=='stop_impersonation' && $action!=='logout' && impersonation_blocked_action($action)) throw new ValidationException('Azione sensibile o distruttiva non consentita durante l’impersonificazione. Termina l’impersonificazione e operala con il tuo account superadmin.');
        if($action!=='logout') audit_context_action($pdo,$config,$user,$context,$action);
        if(!empty($context['superadmin_context']) && in_array($action,['bulk_students','bulk_memberships','import_commit','import_users_commit','create_api_token','create_webhook','update_membership_status'],true) && empty($_POST['confirm']) && empty($_POST['confirm_sensitive'])) {
            // Le azioni massive/import hanno già conferme dedicate; token/webhook/ruoli richiedono conferma esplicita nel contesto superadmin.
            if(in_array($action,['create_api_token','create_webhook','update_membership_status'],true)) throw new ValidationException('Conferma esplicita necessaria per questa azione sensibile nel contesto superadmin.');
        }
        switch($action){
            case 'logout': if(impersonation_state())end_impersonation($pdo,$config,'logout'); $_SESSION=[]; if(ini_get('session.use_cookies')){ $cp=session_get_cookie_params(); setcookie(session_name(),'',time()-42000,$cp['path'],$cp['domain'],$cp['secure'],$cp['httponly']); } session_destroy(); redirect('?page=login');
            case 'switch_context': $ok=switch_context_value($pdo,$config,$user,is_superadmin($pdo,$config,(int)$user['id'])); if(!$ok) throw new ValidationException('Scuola o ruolo non disponibile per il tuo account.'); session_regenerate_id(true); rotate_csrf(); redirect((($_SESSION['context_mode']??'')==='superadmin_tenant')?'?page=dashboard':(!empty($_SESSION['platform_tenant_id'])?'?page=platform&view=schools#school-'.(int)$_SESSION['platform_tenant_id']:((($_SESSION['context_mode']??'')==='platform')?'?page=platform':'?page=dashboard')));
            case 'apply_school_preset':
                require_manage($context);
                $campusId=(int)($_POST['campus_id']??0);$yearId=(int)($_POST['academic_year_id']??0);
                if(!$campusId){$r=fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=? AND status=\'active\' ORDER BY is_primary DESC,id LIMIT 1',[$tenant]);$campusId=(int)($r['id']??0);}
                if(!$yearId){$r=fetch_one($pdo,'SELECT id FROM '.table($config,'academic_years').' WHERE tenant_id=? ORDER BY is_current DESC,starts_on DESC LIMIT 1',[$tenant]);$yearId=(int)($r['id']??0);}
                require_campus_scope($context,$campusId);
                $trackCode=trim((string)($_POST['study_track_code']??''))?:null;$trackName=null;
                foreach(study_tracks() as $track)if($track['code']===$trackCode)$trackName=$track['name'];
                $result=apply_school_preset($pdo,$config,$tenant,$campusId,$yearId,(string)($_POST['level_code']??'primaria'),in_array($_POST['school_type']??'',['statale','paritaria','privata'],true)?$_POST['school_type']:'statale',(array)($_POST['sections']??[]),$trackCode,$trackName,trim((string)($_POST['capacity']??''))===''?null:max(1,min(200,(int)$_POST['capacity'])),!empty($_POST['generate_classes']),!empty($_POST['generate_subjects']),trim((string)($_POST['source_reference_code']??''))?:null);
                audit($pdo,$config,$tenant,(int)$user['id'],'school_preset_applied',(string)($_POST['level_code']??''));
                flash('Configurazione applicata: '.$result['classes_created'].' classi create, '.$result['classes_existing'].' già presenti, '.$result['subjects_created'].' materie create.');
                redirect('?page=classes&view=config');
            case 'set_primary_campus':
                require_admin($context);
                $campusId=(int)($_POST['campus_id']??0);require_campus_scope($context,$campusId);
                $pdo->beginTransaction();set_primary_campus($pdo,$config,$tenant,$campusId,(int)$user['id']);$pdo->commit();
                flash('Plesso principale aggiornato.');redirect('?page=classes&view=campuses');
            case 'create_campus': case 'update_campus':
                require_manage($context);
                $name=clean_text($_POST['name']??'',190,'Nome plesso');
                $existingCampuses=fetch_all($pdo,'SELECT * FROM '.table($config,'campuses').' WHERE tenant_id=? ORDER BY is_primary DESC,id',[$tenant]);
                $currentPrimary=primary_campus($pdo,$config,$tenant);
                $requestedPrimary=!empty($_POST['is_primary']);
                if($action==='create_campus'){
                    $code=campus_code_candidate($pdo,$config,$tenant,$name,strtoupper(clean_text($_POST['code']??'',40,'Codice plesso',false)));
                    $makePrimary=$requestedPrimary||!$existingCampuses;
                    if($makePrimary && $currentPrimary && empty($context['superadmin_context']) && $context['role']!=='admin')throw new ValidationException('Solo l’amministratore scuola può cambiare il plesso principale.');
                    $pdo->beginTransaction();
                    execute_sql($pdo,'INSERT INTO '.table($config,'campuses').' (tenant_id,code,name,address,city,postal_code,phone,email,reference_code,province,region,is_primary,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                        [$tenant,$code,$name,clean_text($_POST['address']??'',255,'Indirizzo',false)?:null,clean_text($_POST['city']??'',120,'Comune',false)?:null,clean_text($_POST['postal_code']??'',20,'CAP',false)?:null,clean_text($_POST['phone']??'',60,'Telefono',false)?:null,trim((string)($_POST['email']??''))?valid_email((string)$_POST['email']):null,strtoupper(clean_text($_POST['reference_code']??'',80,'Codice meccanografico plesso',false))?:null,clean_text($_POST['province']??'',160,'Provincia',false)?:null,clean_text($_POST['region']??'',160,'Regione',false)?:null,0,'active',now(),now()]);
                    $id=(int)$pdo->lastInsertId();
                    if($makePrimary)set_primary_campus($pdo,$config,$tenant,$id,(int)$user['id']);
                    record_history($pdo,$config,$tenant,'campus',$id,$makePrimary?'created_primary':'created',(int)$user['id']);
                    audit($pdo,$config,$tenant,(int)$user['id'],'campus_saved',(string)$id);$pdo->commit();
                    flash($makePrimary?'Plesso principale creato e collegato.':'Plesso collegato creato.');
                } else {
                    $id=(int)($_POST['campus_id']??0);require_campus_scope($context,$id);
                    $existing=fetch_one($pdo,'SELECT * FROM '.table($config,'campuses').' WHERE id=? AND tenant_id=?',[$id,$tenant]);
                    if(!$existing)throw new ValidationException('Plesso non trovato.');
                    $code=strtoupper(clean_text($_POST['code']??'',40,'Codice plesso'));
                    if(fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=? AND code=? AND id<>?',[$tenant,$code,$id]))throw new ValidationException('Codice plesso già presente.');
                    $status=in_array($_POST['status']??'',['active','suspended','archived'],true)?$_POST['status']:'active';
                    $wasPrimary=!empty($existing['is_primary']);
                    if($requestedPrimary && !$wasPrimary && $context['role']!=='admin')throw new ValidationException('Solo l’amministratore scuola può cambiare il plesso principale.');
                    if(!$requestedPrimary && $wasPrimary && count($existingCampuses)>1 && $status!=='archived')throw new ValidationException('Designa prima un altro plesso come principale.');
                    $pdo->beginTransaction();
                    execute_sql($pdo,'UPDATE '.table($config,'campuses').' SET code=?,name=?,address=?,city=?,postal_code=?,phone=?,email=?,reference_code=?,province=?,region=?,status=?,updated_at=? WHERE id=? AND tenant_id=?',
                        [$code,$name,clean_text($_POST['address']??'',255,'Indirizzo',false)?:null,clean_text($_POST['city']??'',120,'Comune',false)?:null,clean_text($_POST['postal_code']??'',20,'CAP',false)?:null,clean_text($_POST['phone']??'',60,'Telefono',false)?:null,trim((string)($_POST['email']??''))?valid_email((string)$_POST['email']):null,strtoupper(clean_text($_POST['reference_code']??'',80,'Codice meccanografico plesso',false))?:null,clean_text($_POST['province']??'',160,'Provincia',false)?:null,clean_text($_POST['region']??'',160,'Regione',false)?:null,$status,now(),$id,$tenant]);
                    if($requestedPrimary)set_primary_campus($pdo,$config,$tenant,$id,(int)$user['id']);
                    elseif($wasPrimary && $status==='archived')ensure_primary_campus($pdo,$config,$tenant);
                    record_history($pdo,$config,$tenant,'campus',$id,'updated',(int)$user['id'],$status);
                    audit($pdo,$config,$tenant,(int)$user['id'],'campus_saved',(string)$id);$pdo->commit();
                    flash('Plesso aggiornato.');
                }
                redirect('?page=classes&view=campuses');
            case 'create_year': case 'update_year':
                require_manage($context);
                if($action==='create_year'){
                    $label=clean_text($_POST['label']??'',30,'Etichetta anno');
                    $starts=valid_date((string)($_POST['starts_on']??''),'Inizio anno');$ends=valid_date((string)($_POST['ends_on']??''),'Fine anno');
                    if($ends<=$starts)throw new ValidationException('La fine anno deve seguire l’inizio.');
                    $status=in_array($_POST['status']??'',['planned','active','archived'],true)?$_POST['status']:'planned';
                    if(!empty($_POST['is_current']))execute_sql($pdo,'UPDATE '.table($config,'academic_years').' SET is_current=0 WHERE tenant_id=?',[$tenant]);
                    execute_sql($pdo,'INSERT INTO '.table($config,'academic_years').' (tenant_id,label,starts_on,ends_on,status,is_current,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
                        [$tenant,$label,$starts,$ends,$status,empty($_POST['is_current'])?0:1,now(),now()]);
                    flash('Anno scolastico creato.');
                } else {
                    $id=(int)($_POST['year_id']??0);$status=in_array($_POST['status']??'',['planned','active','archived'],true)?$_POST['status']:'active';
                    if(!empty($_POST['is_current']))execute_sql($pdo,'UPDATE '.table($config,'academic_years').' SET is_current=0 WHERE tenant_id=?',[$tenant]);
                    execute_sql($pdo,'UPDATE '.table($config,'academic_years').' SET status=?,is_current=?,updated_at=? WHERE id=? AND tenant_id=?',[$status,empty($_POST['is_current'])?0:1,now(),$id,$tenant]);
                    flash('Anno scolastico aggiornato.');
                }
                redirect('?page=classes&view=years');
            case 'create_class': case 'update_class':
                require_manage($context);
                $name=clean_text($_POST['name']??'',80,'Nome classe');
                $campusId=(int)($_POST['campus_id']??0);$yearId=(int)($_POST['academic_year_id']??0);
                if(!$campusId){$r=fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=? AND status=\'active\' ORDER BY is_primary DESC,id LIMIT 1',[$tenant]);$campusId=(int)($r['id']??0);}
                if(!$yearId){$r=fetch_one($pdo,'SELECT id FROM '.table($config,'academic_years').' WHERE tenant_id=? ORDER BY is_current DESC,starts_on DESC LIMIT 1',[$tenant]);$yearId=(int)($r['id']??0);}
                if($campusId && !fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE id=? AND tenant_id=?',[$campusId,$tenant]))throw new ValidationException('Plesso non trovato.');
                if($yearId && !fetch_one($pdo,'SELECT id FROM '.table($config,'academic_years').' WHERE id=? AND tenant_id=?',[$yearId,$tenant]))throw new ValidationException('Anno scolastico non trovato.');
                require_campus_scope($context,$campusId);
                $capacity=trim((string)($_POST['capacity']??''))===''?null:max(1,min(200,(int)$_POST['capacity']));
                $coordinator=empty($_POST['coordinator_person_id'])?null:(int)$_POST['coordinator_person_id'];
                if($coordinator && !fetch_one($pdo,'SELECT id FROM '.table($config,'people').' WHERE id=? AND tenant_id=?',[$coordinator,$tenant]))throw new ValidationException('Coordinatore non trovato.');
                $values=[$campusId,$yearId,clean_text($_POST['code']??'',40,'Codice classe',false)?:null,$name,clean_text($_POST['level']??'',80,'Livello',false)?:null,clean_text($_POST['section']??'',40,'Sezione',false)?:null,
                    in_array($_POST['group_type']??'',['class','group','course','lab'],true)?$_POST['group_type']:'class',$capacity,$coordinator,normalize_search($name.' '.($_POST['level']??''))];
                if($action==='create_class'){
                    if(fetch_one($pdo,'SELECT id FROM '.table($config,'classes').' WHERE tenant_id=? AND academic_year_id=? AND campus_id=? AND name=?',[$tenant,$yearId,$campusId,$name]))throw new ValidationException('Classe già presente per plesso e anno selezionati.');
                    execute_sql($pdo,'INSERT INTO '.table($config,'classes').' (tenant_id,campus_id,academic_year_id,code,name,level,section,group_type,status,capacity,coordinator_person_id,search_name,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                        [$tenant,$campusId,$yearId,$values[2],$name,$values[4],$values[5],$values[6],'active',$capacity,$coordinator,$values[9],now(),now()]);
                    $classId=(int)$pdo->lastInsertId();
                    record_history($pdo,$config,$tenant,'class',$classId,'created',(int)$user['id']);flash('Classe creata.');
                } else {
                    $classId=(int)($_POST['class_id']??0);
                    $status=in_array($_POST['status']??'',['active','suspended','archived'],true)?$_POST['status']:'active';
                    execute_sql($pdo,'UPDATE '.table($config,'classes').' SET campus_id=?,academic_year_id=?,code=?,name=?,level=?,section=?,group_type=?,capacity=?,coordinator_person_id=?,search_name=?,status=?,updated_at=? WHERE id=? AND tenant_id=?',
                        [$campusId,$yearId,$values[2],$name,$values[4],$values[5],$values[6],$capacity,$coordinator,$values[9],$status,now(),$classId,$tenant]);
                    record_history($pdo,$config,$tenant,'class',$classId,'updated',(int)$user['id'],$status);flash('Scheda classe aggiornata.');
                }
                audit($pdo,$config,$tenant,(int)$user['id'],'class_saved',(string)$classId);redirect('?page=classes&class_id='.$classId);
            case 'promote_class':
                require_manage($context);
                if(empty($_POST['confirm']))throw new ValidationException('Conferma necessaria.');
                $sourceId=(int)($_POST['source_class_id']??0);$targetId=(int)($_POST['target_class_id']??0);
                if($sourceId===$targetId)throw new ValidationException('Classe di destinazione uguale alla classe di origine.');
                $source=fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$sourceId,$tenant]);
                $target=fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$targetId,$tenant]);
                if(!$source||!$target)throw new ValidationException('Classe non trovata.');
                require_campus_scope($context,(int)$source['campus_id']);require_campus_scope($context,(int)$target['campus_id']);
                $from=valid_date((string)($_POST['valid_from']??date('Y-m-d')),'Decorrenza');
                $students=fetch_all($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND class_id=? AND status=\'active\'',[$tenant,$sourceId]);
                if(!empty($target['capacity'])){
                    $current=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'students').' WHERE tenant_id=? AND class_id=? AND status=\'active\'',[$tenant,$targetId])['c']??0);
                    if($current+count($students)>(int)$target['capacity'])throw new ValidationException('Capienza della classe di destinazione insufficiente.');
                }
                $pdo->beginTransaction();
                foreach($students as $st){
                    execute_sql($pdo,'UPDATE '.table($config,'enrollments').' SET status=\'completed\',valid_to=?,updated_at=? WHERE tenant_id=? AND student_id=? AND status=\'active\'',[date('Y-m-d',strtotime($from.' -1 day')),now(),$tenant,(int)$st['id']]);
                    execute_sql($pdo,'INSERT INTO '.table($config,'enrollments').' (tenant_id,student_id,class_id,campus_id,academic_year_id,status,enrollment_type,valid_from,previous_class_id,source,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                        [$tenant,(int)$st['id'],$targetId,(int)$target['campus_id'],(int)$target['academic_year_id'],'active','promotion',$from,$sourceId,'bulk',(int)$user['id'],now(),now()]);
                    execute_sql($pdo,'UPDATE '.table($config,'students').' SET class_id=?,updated_at=? WHERE id=? AND tenant_id=?',[$targetId,now(),(int)$st['id'],$tenant]);
                    record_history($pdo,$config,$tenant,'student',(int)$st['id'],'promoted',(int)$user['id'],'class:'.$sourceId.'->'.$targetId,$from);
                }
                $pdo->commit();audit($pdo,$config,$tenant,(int)$user['id'],'class_promoted',$sourceId.'->'.$targetId.':'.count($students));
                flash(count($students).' studenti promossi/trasferiti.');redirect('?page=classes&class_id='.$targetId);
            case 'create_subject': case 'update_subject':
                require_manage($context);
                $name=clean_text($_POST['name']??'',120,'Materia');$code=strtoupper(clean_text($_POST['code']??'',40,'Codice materia',false));
                if($action==='create_subject'){
                    if(fetch_one($pdo,'SELECT id FROM '.table($config,'subjects').' WHERE tenant_id=? AND name=?',[$tenant,$name]))throw new ValidationException('Materia già presente.');
                    execute_sql($pdo,'INSERT INTO '.table($config,'subjects').' (tenant_id,code,name,status,created_at,updated_at) VALUES (?,?,?,?,?,?)',[$tenant,$code?:null,$name,'active',now(),now()]);
                    flash('Materia creata.');
                } else {
                    $id=(int)($_POST['subject_id']??0);$status=in_array($_POST['status']??'',['active','archived'],true)?$_POST['status']:'active';
                    execute_sql($pdo,'UPDATE '.table($config,'subjects').' SET code=?,name=?,status=?,updated_at=? WHERE id=? AND tenant_id=?',[$code?:null,$name,$status,now(),$id,$tenant]);flash('Materia aggiornata.');
                }
                redirect('?page=classes&view=subjects');
            case 'create_assignment': case 'update_assignment_status':
                require_manage($context);
                if($action==='update_assignment_status'){
                    $id=(int)($_POST['assignment_id']??0);$status=in_array($_POST['status']??'',['active','suspended','archived'],true)?$_POST['status']:'active';
                    execute_sql($pdo,'UPDATE '.table($config,'assignments').' SET status=?,updated_at=? WHERE id=? AND tenant_id=?',[$status,now(),$id,$tenant]);
                    audit($pdo,$config,$tenant,(int)$user['id'],'assignment_status',$id.':'.$status);flash('Assegnazione aggiornata.');redirect('?page=classes&view=assignments');
                }
                $identityId=(int)($_POST['identity_id']??0);$classId=(int)($_POST['class_id']??0);$subjectId=(int)($_POST['subject_id']??0);
                $class=fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$classId,$tenant]);
                if(!$class||!fetch_one($pdo,'SELECT id FROM '.table($config,'subjects').' WHERE id=? AND tenant_id=?',[$subjectId,$tenant]))throw new ValidationException('Classe o materia non trovata.');
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=? AND role=\'teacher\' AND status=\'active\'',[$tenant,$identityId]))throw new ValidationException('Docente non attivo in questa scuola.');
                $campusId=(int)($_POST['campus_id']??0)?:(int)$class['campus_id'];$yearId=(int)($_POST['academic_year_id']??0)?:(int)$class['academic_year_id'];
                require_campus_scope($context,$campusId);
                [$from,$to]=date_range($_POST);
                $role=in_array($_POST['assignment_role']??'',['teacher','coordinator','support','tutor','referent'],true)?$_POST['assignment_role']:'teacher';
                $existing=fetch_all($pdo,'SELECT * FROM '.table($config,'assignments').' WHERE tenant_id=? AND identity_id=? AND class_id=? AND subject_id=? AND assignment_role=? AND status=\'active\'',[$tenant,$identityId,$classId,$subjectId,$role]);
                foreach($existing as $e)if(overlaps($from,$to,$e['valid_from'],$e['valid_to']))throw new ValidationException('Assegnazione già attiva nel periodo selezionato.');
                $person=fetch_one($pdo,'SELECT id FROM '.table($config,'people').' WHERE tenant_id=? AND identity_id=?',[$tenant,$identityId]);
                execute_sql($pdo,'INSERT INTO '.table($config,'assignments').' (tenant_id,identity_id,person_id,campus_id,academic_year_id,class_id,subject_id,assignment_role,status,valid_from,valid_to,weekly_hours,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$tenant,$identityId,$person?(int)$person['id']:null,$campusId,$yearId,$classId,$subjectId,$role,'active',$from,$to,trim((string)($_POST['weekly_hours']??''))===''?null:max(0,min(60,(float)$_POST['weekly_hours'])),now(),now()]);
                audit($pdo,$config,$tenant,(int)$user['id'],'assignment_created',(string)$pdo->lastInsertId());flash('Assegnazione creata.');redirect('?page=classes&view=assignments');
            case 'create_student': case 'update_student':
                require_manage($context);
                $first=clean_text($_POST['first_name']??'',100,'Nome studente');$last=clean_text($_POST['last_name']??'',100,'Cognome studente');
                $birth=optional_date($_POST['birth_date']??'','Data di nascita');
                $status=in_array($_POST['status']??'',['active','suspended','transferred','withdrawn','archived'],true)?$_POST['status']:'active';
                $code=clean_text($_POST['code']??'',60,'Codice studente',false)?:null;
                if($action==='create_student'){
                    $classId=empty($_POST['class_id'])?null:(int)$_POST['class_id'];
                    $class=$classId?fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$classId,$tenant]):null;
                    if($classId&&!$class)throw new ValidationException('Classe non trovata.');
                    if($class)require_campus_scope($context,(int)$class['campus_id']);
                    $search=normalize_search($last.' '.$first);
                    $duplicate=fetch_one($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND search_name=? AND ((birth_date IS NULL AND ? IS NULL) OR birth_date=?) AND status!=\'archived\'',[$tenant,$search,$birth,$birth]);
                    if($duplicate)throw new ValidationException('Possibile studente duplicato già presente. Apri la scheda esistente o verifica i dati.');
                    if($code && fetch_one($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND code=?',[$tenant,$code]))throw new ValidationException('Codice studente già presente.');
                    $pdo->beginTransaction();
                    $personId=ensure_person($pdo,$config,$tenant,null,$first,$last,'student',trim((string)($_POST['email']??''))?valid_email((string)$_POST['email']):null,$birth);
                    execute_sql($pdo,'UPDATE '.table($config,'people').' SET birth_place=?,fiscal_code_hash=? WHERE id=? AND tenant_id=?',
                        [clean_text($_POST['birth_place']??'',160,'Luogo di nascita',false)?:null,fiscal_hash($config,$tenant,(string)($_POST['fiscal_code']??'')),$personId,$tenant]);
                    execute_sql($pdo,'INSERT INTO '.table($config,'students').' (tenant_id,person_id,class_id,code,first_name,last_name,birth_date,status,search_name,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                        [$tenant,$personId,$classId,$code,$first,$last,$birth,$status,$search,now(),now()]);
                    $studentId=(int)$pdo->lastInsertId();
                    if(!$code)execute_sql($pdo,'UPDATE '.table($config,'students').' SET code=? WHERE id=? AND tenant_id=?',['STU-'.$studentId,$studentId,$tenant]);
                    if($class){
                        $from=optional_date($_POST['valid_from']??'','Decorrenza')?:date('Y-m-d');
                        execute_sql($pdo,'INSERT INTO '.table($config,'enrollments').' (tenant_id,student_id,class_id,campus_id,academic_year_id,status,enrollment_type,valid_from,source,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                            [$tenant,$studentId,$classId,(int)$class['campus_id'],(int)$class['academic_year_id'],'active','ordinary',$from,'manual',(int)$user['id'],now(),now()]);
                    }
                    record_history($pdo,$config,$tenant,'student',$studentId,'created',(int)$user['id'],$status);
                    $pdo->commit();
                    if(trim((string)($_POST['email']??''))!==''){
                        $email=valid_email((string)$_POST['email']);
                        $identity=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$email]);
                        flash_invite(create_invitation($pdo,$config,$tenant,$email,'student',(int)$user['id'],$identity?(int)$identity['id']:null,$personId,$studentId,$class?(int)$class['campus_id']:0));
                    }
                    audit($pdo,$config,$tenant,(int)$user['id'],'student_created',(string)$studentId);flash('Studente creato.');redirect('?page=people&view=students&student_id='.$studentId);
                }
                $studentId=(int)($_POST['student_id']??0);
                $student=fetch_one($pdo,'SELECT * FROM '.table($config,'students').' WHERE id=? AND tenant_id=?',[$studentId,$tenant]);
                if(!$student)throw new ValidationException('Studente non trovato.');
                if($code && fetch_one($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND code=? AND id<>?',[$tenant,$code,$studentId]))throw new ValidationException('Codice studente già presente.');
                execute_sql($pdo,'UPDATE '.table($config,'students').' SET first_name=?,last_name=?,birth_date=?,code=?,status=?,search_name=?,updated_at=? WHERE id=? AND tenant_id=?',
                    [$first,$last,$birth,$code,$status,normalize_search($last.' '.$first),now(),$studentId,$tenant]);
                if(!empty($student['person_id']))execute_sql($pdo,'UPDATE '.table($config,'people').' SET first_name=?,last_name=?,birth_date=?,birth_place=?,status=?,search_name=?,updated_at=? WHERE id=? AND tenant_id=?',
                    [$first,$last,$birth,clean_text($_POST['birth_place']??'',160,'Luogo di nascita',false)?:null,$status==='archived'?'archived':'active',normalize_search($last.' '.$first),now(),(int)$student['person_id'],$tenant]);
                if($status!=='active')execute_sql($pdo,'UPDATE '.table($config,'enrollments').' SET status=?,valid_to=COALESCE(valid_to,CURDATE()),updated_at=? WHERE tenant_id=? AND student_id=? AND status=\'active\'',[$status==='transferred'?'transferred':'completed',now(),$tenant,$studentId]);
                record_history($pdo,$config,$tenant,'student',$studentId,'updated',(int)$user['id'],$status);
                audit($pdo,$config,$tenant,(int)$user['id'],'student_updated',(string)$studentId);flash('Scheda studente aggiornata.');redirect('?page=people&view=students&student_id='.$studentId);
            case 'transfer_student': case 'bulk_students':
                require_manage($context);
                if($action==='bulk_students' && empty($_POST['confirm']))throw new ValidationException('Conferma necessaria per azione multipla.');
                $ids=$action==='transfer_student'?[(int)($_POST['student_id']??0)]:array_values(array_unique(array_map('intval',(array)($_POST['student_ids']??[]))));
                if(!$ids||count($ids)>500)throw new ValidationException('Seleziona da 1 a 500 studenti.');
                $bulkAction=$action==='transfer_student'?'transfer':(string)($_POST['bulk_action']??'transfer');
                $targetId=(int)($_POST['target_class_id']??($_POST['class_id']??0));
                $target=$bulkAction==='transfer'?fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$targetId,$tenant]):null;
                if($bulkAction==='transfer'&&!$target)throw new ValidationException('Classe di destinazione non trovata.');
                if($target)require_campus_scope($context,(int)$target['campus_id']);
                $from=optional_date($_POST['valid_from']??'','Decorrenza')?:date('Y-m-d');
                if($target && !empty($target['capacity'])){
                    $current=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'students').' WHERE tenant_id=? AND class_id=? AND status=\'active\' AND id NOT IN ('.implode(',',array_fill(0,count($ids),'?')).')',array_merge([$tenant,$targetId],$ids))['c']??0);
                    if($current+count($ids)>(int)$target['capacity'])throw new ValidationException('Capienza della classe di destinazione insufficiente.');
                }
                $pdo->beginTransaction();$done=0;
                foreach($ids as $studentId){
                    $student=fetch_one($pdo,'SELECT * FROM '.table($config,'students').' WHERE id=? AND tenant_id=?',[$studentId,$tenant]);
                    if(!$student)continue;
                    if($bulkAction==='transfer'){
                        execute_sql($pdo,'UPDATE '.table($config,'enrollments').' SET status=\'completed\',valid_to=?,updated_at=? WHERE tenant_id=? AND student_id=? AND status=\'active\'',[date('Y-m-d',strtotime($from.' -1 day')),now(),$tenant,$studentId]);
                        execute_sql($pdo,'INSERT INTO '.table($config,'enrollments').' (tenant_id,student_id,class_id,campus_id,academic_year_id,status,enrollment_type,valid_from,previous_class_id,source,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                            [$tenant,$studentId,$targetId,(int)$target['campus_id'],(int)$target['academic_year_id'],'active',in_array($_POST['enrollment_type']??'',['transfer','ordinary','promotion','return'],true)?$_POST['enrollment_type']:'transfer',$from,$student['class_id'],'manual',(int)$user['id'],now(),now()]);
                        execute_sql($pdo,'UPDATE '.table($config,'students').' SET class_id=?,status=\'active\',updated_at=? WHERE id=? AND tenant_id=?',[$targetId,now(),$studentId,$tenant]);
                        record_history($pdo,$config,$tenant,'student',$studentId,'transferred',(int)$user['id'],'class:'.($student['class_id']??0).'->'.$targetId,$from);
                    } else {
                        $status=['activate'=>'active','suspend'=>'suspended','archive'=>'archived'][$bulkAction]??'active';
                        execute_sql($pdo,'UPDATE '.table($config,'students').' SET status=?,updated_at=? WHERE id=? AND tenant_id=?',[$status,now(),$studentId,$tenant]);
                        if($status!=='active')execute_sql($pdo,'UPDATE '.table($config,'enrollments').' SET status=\'completed\',valid_to=COALESCE(valid_to,CURDATE()),updated_at=? WHERE tenant_id=? AND student_id=? AND status=\'active\'',[now(),$tenant,$studentId]);
                        record_history($pdo,$config,$tenant,'student',$studentId,'status_changed',(int)$user['id'],$status);
                    }
                    $done++;
                }
                $pdo->commit();audit($pdo,$config,$tenant,(int)$user['id'],'students_bulk',$bulkAction.':'.$done);
                flash($done.' studenti aggiornati.');redirect('?page=people&view=students'.($action==='transfer_student'?'&student_id='.$ids[0]:''));
            case 'link_guardian': case 'update_guardian_status':
                require_manage($context);
                if($action==='update_guardian_status'){
                    $id=(int)($_POST['guardian_id']??0);$status=in_array($_POST['status']??'',['active','suspended','archived'],true)?$_POST['status']:'active';
                    execute_sql($pdo,'UPDATE '.table($config,'guardians').' SET status=?,valid_to=CASE WHEN ?=\'active\' THEN valid_to ELSE COALESCE(valid_to,CURDATE()) END,updated_at=? WHERE id=? AND tenant_id=?',[$status,$status,now(),$id,$tenant]);
                    audit($pdo,$config,$tenant,(int)$user['id'],'guardian_status',$id.':'.$status);flash('Relazione aggiornata.');redirect('?page=people&view=students&student_id='.(int)($_POST['student_id']??0));
                }
                $studentId=(int)($_POST['student_id']??0);
                $student=fetch_one($pdo,'SELECT s.*,c.campus_id FROM '.table($config,'students').' s LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id WHERE s.id=? AND s.tenant_id=?',[$studentId,$tenant]);
                if(!$student)throw new ValidationException('Studente non trovato.');
                $first=clean_text($_POST['first_name']??'',100,'Nome');$last=clean_text($_POST['last_name']??'',100,'Cognome');
                $email=trim((string)($_POST['email']??''))?valid_email((string)$_POST['email']):null;
                [$from,$to]=date_range($_POST);
                $identity=$email?fetch_one($pdo,'SELECT id,name FROM '.table($config,'identities').' WHERE email=?',[$email]):null;
                $personId=ensure_person($pdo,$config,$tenant,$identity?(int)$identity['id']:null,$first,$last,'guardian',$email);
                execute_sql($pdo,'UPDATE '.table($config,'people').' SET phone=COALESCE(?,phone),email=COALESCE(?,email),updated_at=? WHERE id=? AND tenant_id=?',
                    [clean_text($_POST['phone']??'',60,'Telefono',false)?:null,$email,now(),$personId,$tenant]);
                $relationType=in_array($_POST['relation_type']??'',['parent','guardian','delegate','emergency','other'],true)?$_POST['relation_type']:'parent';
                $existing=fetch_one($pdo,'SELECT id FROM '.table($config,'guardians').' WHERE tenant_id=? AND student_id=? AND person_id=? AND status=\'active\'',[$tenant,$studentId,$personId]);
                if($existing)throw new ValidationException('Relazione già attiva per questa persona e studente.');
                execute_sql($pdo,'INSERT INTO '.table($config,'guardians').' (tenant_id,person_id,identity_id,student_id,relation,relation_type,is_primary,parental_responsibility,can_pickup,can_view_grades,can_receive_communications,emergency_priority,status,valid_from,valid_to,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$tenant,$personId,$identity?(int)$identity['id']:null,$studentId,clean_text($_POST['relation']??'Genitore',80,'Relazione'),$relationType,empty($_POST['is_primary'])?0:1,empty($_POST['parental_responsibility'])?0:1,empty($_POST['can_pickup'])?0:1,empty($_POST['can_view_grades'])?0:1,empty($_POST['can_receive_communications'])?0:1,trim((string)($_POST['emergency_priority']??''))===''?null:max(1,min(20,(int)$_POST['emergency_priority'])),$email?'invited':'active',$from,$to,now(),now()]);
                $guardianId=(int)$pdo->lastInsertId();
                if($email){
                    if($identity){
                        execute_sql($pdo,'INSERT INTO '.table($config,'memberships').' (identity_id,tenant_id,campus_id,role,status,valid_from,valid_to,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=IF(status=\'active\',status,\'invited\'),updated_at=VALUES(updated_at)',
                            [(int)$identity['id'],$tenant,(int)($student['campus_id']??0),'parent','invited',$from,$to,now(),now()]);
                    }
                    flash_invite(create_invitation($pdo,$config,$tenant,$email,'parent',(int)$user['id'],$identity?(int)$identity['id']:null,$personId,$studentId,(int)($student['campus_id']??0),$relationType));
                }
                record_history($pdo,$config,$tenant,'student',$studentId,'guardian_linked',(int)$user['id'],'guardian:'.$guardianId,$from,$to);
                audit($pdo,$config,$tenant,(int)$user['id'],'guardian_linked',(string)$guardianId);flash('Relazione collegata.');redirect('?page=people&view=students&student_id='.$studentId);
            case 'update_person':
                require_manage($context);
                $personId=(int)($_POST['person_id']??0);
                $first=clean_text($_POST['first_name']??'',100,'Nome');$last=clean_text($_POST['last_name']??'',100,'Cognome');
                $email=trim((string)($_POST['email']??''))?valid_email((string)$_POST['email']):null;
                $status=in_array($_POST['status']??'',['active','suspended','archived'],true)?$_POST['status']:'active';
                execute_sql($pdo,'UPDATE '.table($config,'people').' SET first_name=?,last_name=?,email=?,phone=?,birth_date=?,birth_place=?,address=?,city=?,postal_code=?,status=?,search_name=?,updated_at=? WHERE id=? AND tenant_id=?',
                    [$first,$last,$email,clean_text($_POST['phone']??'',60,'Telefono',false)?:null,optional_date($_POST['birth_date']??'','Data di nascita'),clean_text($_POST['birth_place']??'',160,'Luogo di nascita',false)?:null,clean_text($_POST['address']??'',255,'Indirizzo',false)?:null,clean_text($_POST['city']??'',120,'Città',false)?:null,clean_text($_POST['postal_code']??'',20,'CAP',false)?:null,$status,normalize_search($last.' '.$first.' '.($email??'')),now(),$personId,$tenant]);
                audit($pdo,$config,$tenant,(int)$user['id'],'person_updated',(string)$personId);flash('Scheda persona aggiornata.');redirect('?page=people&view=guardians&person_id='.$personId);
            case 'create_user':
                require_manage($context);
                $role=(string)($_POST['role']??'teacher');
                if(!in_array($role,['admin','secretary','teacher','parent','student'],true))throw new ValidationException('Ruolo non valido.');
                if(empty($context['superadmin_context'])&&$context['role']!=='admin' && in_array($role,['admin','secretary'],true)){http_response_code(403);exit('Solo l’amministratore può invitare amministratori o segreteria.');}
                $first=clean_text($_POST['first_name']??($_POST['name']??''),100,'Nome');$last=clean_text($_POST['last_name']??'',100,'Cognome',false);
                if($last==='' && str_contains($first,' '))[$first,$last]=split_name($first);
                $email=valid_email((string)($_POST['email']??''));
                $campusId=(int)($_POST['campus_id']??0);require_campus_scope($context,$campusId);
                [$from,$to]=date_range($_POST);
                $identity=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$email]);
                $type=in_array($role,['admin','secretary','teacher'],true)?'staff':($role==='parent'?'guardian':'student');
                $personId=ensure_person($pdo,$config,$tenant,$identity?(int)$identity['id']:null,$first,$last,$type,$email);
                if($identity){
                    execute_sql($pdo,'INSERT INTO '.table($config,'memberships').' (identity_id,tenant_id,campus_id,role,status,valid_from,valid_to,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=IF(status=\'active\',status,\'invited\'),valid_from=VALUES(valid_from),valid_to=VALUES(valid_to),updated_at=VALUES(updated_at)',
                        [(int)$identity['id'],$tenant,$campusId,$role,'invited',$from,$to,now(),now()]);
                }
                flash_invite(create_invitation($pdo,$config,$tenant,$email,$role,(int)$user['id'],$identity?(int)$identity['id']:null,$personId,null,$campusId));
                audit($pdo,$config,$tenant,(int)$user['id'],'user_invited',$role);flash('Invito creato.');redirect('?page=people&view=access');
            case 'resend_invite': case 'revoke_invite':
                require_manage($context);
                $invite=fetch_one($pdo,'SELECT * FROM '.table($config,'invitations').' WHERE id=? AND tenant_id=?',[(int)($_POST['invitation_id']??0),$tenant]);
                if(!$invite)throw new ValidationException('Invito non trovato.');
                if($action==='revoke_invite'){
                    execute_sql($pdo,'UPDATE '.table($config,'invitations').' SET status=\'revoked\',updated_at=? WHERE id=? AND tenant_id=?',[now(),(int)$invite['id'],$tenant]);
                    flash('Invito revocato.');
                } else {
                    flash_invite(create_invitation($pdo,$config,$tenant,$invite['email'],$invite['role'],(int)$user['id'],$invite['identity_id']?(int)$invite['identity_id']:null,$invite['person_id']?(int)$invite['person_id']:null,$invite['student_id']?(int)$invite['student_id']:null,(int)$invite['campus_id'],$invite['relation_type']));
                    flash('Nuovo link di invito creato.');
                }
                redirect('?page=people&view=access');
            case 'update_membership_status':
                require_manage($context);
                $membership=fetch_one($pdo,'SELECT * FROM '.table($config,'memberships').' WHERE id=? AND tenant_id=?',[(int)($_POST['membership_id']??0),$tenant]);
                if(!$membership)throw new ValidationException('Ruolo non trovato.');
                if(empty($context['superadmin_context'])&&$context['role']!=='admin' && in_array($membership['role'],['admin','secretary'],true)){http_response_code(403);exit('Permesso negato.');}
                $status=in_array($_POST['status']??'',['active','suspended','archived'],true)?$_POST['status']:'active';
                if($membership['role']==='admin' && $status!=='active'){
                    $admins=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'memberships').' WHERE tenant_id=? AND role=\'admin\' AND status=\'active\'',[$tenant])['c']??0);
                    if($admins<=1)throw new ValidationException('Non è possibile sospendere o archiviare l’ultimo amministratore attivo.');
                }
                if((int)$membership['identity_id']===(int)$user['id'] && $status!=='active')throw new ValidationException('Non puoi sospendere il tuo ruolo corrente.');
                execute_sql($pdo,'UPDATE '.table($config,'memberships').' SET status=?,updated_at=? WHERE id=? AND tenant_id=?',[$status,now(),(int)$membership['id'],$tenant]);
                audit($pdo,$config,$tenant,(int)$user['id'],'membership_status',$membership['id'].':'.$status);flash('Ruolo aggiornato.');redirect('?page=people&view=staff');
            case 'create_lesson':
                require_teacher_or_manage($context);
                $teacherId=(!empty($context['superadmin_context'])?((int)($_POST['teacher_id']??0)?:(int)$user['id']):(is_teacher($context)?(int)$user['id']:(int)($_POST['teacher_id']??0)));
                $classId=(int)($_POST['class_id']??0); $subjectId=(int)($_POST['subject_id']??0);
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$classId,$tenant])) throw new ValidationException('Classe non trovata in questa scuola.');
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'subjects').' WHERE id=? AND tenant_id=?',[$subjectId,$tenant])) throw new ValidationException('Materia non trovata in questa scuola.');
                if(empty($context['superadmin_context'])&&!fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=? AND role="teacher"',[$tenant,$teacherId])) throw new ValidationException('Docente non trovato in questa scuola.');
                if(empty($context['superadmin_context'])&&is_teacher($context) && !fetch_one($pdo,'SELECT id FROM '.table($config,'assignments').' WHERE tenant_id=? AND identity_id=? AND class_id=? AND subject_id=?',[$tenant,$teacherId,$classId,$subjectId])) throw new ValidationException('Non sei assegnato a questa classe e materia.');
                $lessonDate=valid_date((string)($_POST['lesson_date']??''),'Data lezione');
                $starts=(string)($_POST['starts_at']??''); $ends=(string)($_POST['ends_at']??'');
                if(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$starts)||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$ends)||$ends<=$starts) throw new ValidationException('Orario lezione non valido.');
                execute_sql($pdo,'INSERT INTO '.table($config,'lessons').' (tenant_id,class_id,subject_id,teacher_id,lesson_date,starts_at,ends_at,topic,homework) VALUES (?,?,?,?,?,?,?,?,?)',
                    [$tenant,$classId,$subjectId,$teacherId,$lessonDate,$starts,$ends,clean_text($_POST['topic']??'',500,'Argomento',false),clean_text($_POST['homework']??'',5000,'Compiti',false)]);
                flash('Lezione creata.'); redirect('?page=lessons&lesson='.(int)$pdo->lastInsertId());
            case 'save_register':
                require_teacher_or_manage($context);
                $lessonId=(int)$_POST['lesson_id'];
                $lesson=fetch_one($pdo,'SELECT * FROM '.table($config,'lessons').' WHERE id=? AND tenant_id=?',[$lessonId,$tenant]);
                if(!$lesson) throw new ValidationException('Lezione non trovata in questa scuola.');
                if(empty($context['superadmin_context'])&&is_teacher($context)&&(int)$lesson['teacher_id']!==(int)$user['id']) throw new ValidationException('Puoi compilare solo le tue lezioni.');
                $pdo->beginTransaction();
                execute_sql($pdo,'UPDATE '.table($config,'lessons').' SET topic=?,homework=?,notes=?,signed_at=? WHERE id=? AND tenant_id=?',[clean_text($_POST['topic']??'',500,'Argomento',false),clean_text($_POST['homework']??'',5000,'Compiti',false),clean_text($_POST['notes']??'',5000,'Note',false),now(),$lessonId,$tenant]);
                foreach((array)($_POST['attendance']??[]) as $studentId=>$status){
                    $student=fetch_one($pdo,'SELECT id FROM '.table($config,'students').' WHERE id=? AND tenant_id=? AND class_id=?',[(int)$studentId,$tenant,(int)$lesson['class_id']]);
                    if(!$student) continue;
                    if(!in_array($status,['present','absent','late','early_exit'],true)) $status='present';
                    execute_sql($pdo,'INSERT INTO '.table($config,'attendance').' (tenant_id,lesson_id,student_id,status,note) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),note=VALUES(note)',
                        [$tenant,$lessonId,(int)$studentId,$status,clean_text($_POST['attendance_note'][$studentId]??'',255,'Nota presenza',false)]);
                }
                $pdo->commit();
                audit($pdo,$config,$tenant,(int)$user['id'],'register_saved','Lezione '.$lessonId);
                flash('Registro salvato e lezione firmata.'); redirect('?page=lessons&lesson='.$lessonId);
            case 'create_grade':
                require_teacher_or_manage($context);
                $student=fetch_one($pdo,'SELECT id,class_id FROM '.table($config,'students').' WHERE id=? AND tenant_id=?',[(int)($_POST['student_id']??0),$tenant]);
                if(!$student) throw new ValidationException('Studente non trovato in questa scuola.');
                $subjectId=(int)($_POST['subject_id']??0);
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'subjects').' WHERE id=? AND tenant_id=?',[$subjectId,$tenant])) throw new ValidationException('Materia non trovata in questa scuola.');
                if(empty($context['superadmin_context'])&&is_teacher($context) && !fetch_one($pdo,'SELECT id FROM '.table($config,'assignments').' WHERE tenant_id=? AND identity_id=? AND class_id=? AND subject_id=?',[$tenant,(int)$user['id'],(int)$student['class_id'],$subjectId])) throw new ValidationException('Non sei assegnato a questo studente e materia.');
                $gradeDate=valid_date((string)($_POST['grade_date']??date('Y-m-d')),'Data valutazione');
                execute_sql($pdo,'INSERT INTO '.table($config,'grades').' (tenant_id,student_id,subject_id,teacher_id,grade_date,value,description,published) VALUES (?,?,?,?,?,?,?,?)',
                    [$tenant,(int)$student['id'],$subjectId,(int)$user['id'],$gradeDate,clean_text($_POST['value']??'',20,'Valutazione'),clean_text($_POST['description']??'',255,'Descrizione',false),empty($_POST['published'])?0:1]);
                flash('Valutazione registrata.'); redirect('?page=grades');
            case 'create_assessment_period':
                require_manage($context);
                $starts=valid_date((string)($_POST['starts_on']??''),'Inizio periodo');$ends=valid_date((string)($_POST['ends_on']??''),'Fine periodo');
                if($ends<$starts)throw new ValidationException('La fine del periodo deve seguire l’inizio.');
                $year=fetch_one($pdo,'SELECT id FROM '.table($config,'academic_years').' WHERE tenant_id=? ORDER BY is_current DESC,starts_on DESC LIMIT 1',[$tenant]);
                execute_sql($pdo,'INSERT INTO '.table($config,'assessment_periods').' (tenant_id,academic_year_id,name,period_type,starts_on,ends_on,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)',[$tenant,(int)($year['id']??0),clean_text($_POST['name']??'',120,'Nome periodo'),in_array($_POST['period_type']??'',['quadrimestre','trimestre','finale','intermedio'],true)?$_POST['period_type']:'quadrimestre',$starts,$ends,'open',now(),now()]);
                audit($pdo,$config,$tenant,(int)$user['id'],'assessment_period_created',(string)($_POST['name']??''));flash('Periodo di valutazione creato.');redirect('?page=grades&view=scrutini');
            case 'generate_report_cards':
                require_manage($context);
                $period=fetch_one($pdo,'SELECT * FROM '.table($config,'assessment_periods').' WHERE id=? AND tenant_id=?',[(int)($_POST['period_id']??0),$tenant]);
                $class=fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[(int)($_POST['class_id']??0),$tenant]);
                if(!$period||!$class)throw new ValidationException('Periodo o classe non trovati in questa scuola.');
                $students=fetch_all($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND class_id=? AND status="active"',[$tenant,(int)$class['id']]);
                $subjects=fetch_all($pdo,'SELECT id FROM '.table($config,'subjects').' WHERE tenant_id=? AND status="active"',[$tenant]);
                $pdo->beginTransaction();try{
                foreach($students as $st){
                    execute_sql($pdo,'INSERT IGNORE INTO '.table($config,'report_cards').' (tenant_id,period_id,class_id,student_id,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',[$tenant,(int)$period['id'],(int)$class['id'],(int)$st['id'],'draft',now(),now()]);
                    $card=fetch_one($pdo,'SELECT id FROM '.table($config,'report_cards').' WHERE tenant_id=? AND period_id=? AND student_id=?',[$tenant,(int)$period['id'],(int)$st['id']]);
                    $abs=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'attendance').' a JOIN '.table($config,'lessons').' l ON l.id=a.lesson_id AND l.tenant_id=a.tenant_id WHERE a.tenant_id=? AND a.student_id=? AND a.status="absent" AND l.lesson_date BETWEEN ? AND ?',[$tenant,(int)$st['id'],$period['starts_on'],$period['ends_on']])['c']??0);
                    execute_sql($pdo,'UPDATE '.table($config,'report_cards').' SET absences=?,updated_at=? WHERE id=? AND tenant_id=?',[$abs,now(),(int)$card['id'],$tenant]);
                    foreach($subjects as $sub){
                        $vals=array_column(fetch_all($pdo,'SELECT value FROM '.table($config,'grades').' WHERE tenant_id=? AND student_id=? AND subject_id=? AND published=1 AND grade_date BETWEEN ? AND ?',[$tenant,(int)$st['id'],(int)$sub['id'],$period['starts_on'],$period['ends_on']]),'value');
                        $nums=[];foreach($vals as $v){$n=str_replace(',','.',trim((string)$v));if(is_numeric($n))$nums[]=(float)$n;}
                        $proposal=$nums?number_format(array_sum($nums)/count($nums),2,',',''):($vals?end($vals):null);
                        execute_sql($pdo,'INSERT INTO '.table($config,'report_card_items').' (tenant_id,report_card_id,subject_id,proposed_value,created_at,updated_at) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE proposed_value=VALUES(proposed_value),updated_at=VALUES(updated_at)',[$tenant,(int)$card['id'],(int)$sub['id'],$proposal,now(),now()]);
                    }
                }$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
                audit($pdo,$config,$tenant,(int)$user['id'],'report_cards_generated',(string)$class['name']);flash('Bozze pagelle generate per '.count($students).' studenti.');redirect('?page=grades&view=scrutini');
            case 'save_report_card':
                require_teacher_or_manage($context);
                $card=fetch_one($pdo,'SELECT * FROM '.table($config,'report_cards').' WHERE id=? AND tenant_id=?',[(int)($_POST['report_card_id']??0),$tenant]);
                if(!$card)throw new ValidationException('Pagella non trovata in questa scuola.');
                if(is_teacher($context)&&!fetch_one($pdo,'SELECT id FROM '.table($config,'assignments').' WHERE tenant_id=? AND identity_id=? AND class_id=?',[$tenant,(int)$user['id'],(int)$card['class_id']]))throw new ValidationException('Non sei assegnato a questa classe.');
                $status=in_array($_POST['report_action']??'',['draft','approved','published'],true)?$_POST['report_action']:'draft';
                if($status==='published'&&!can_manage($context))throw new ValidationException('La pubblicazione richiede segreteria o amministratore scuola.');
                $pdo->beginTransaction();try{
                foreach((array)($_POST['final_value']??[]) as $itemId=>$value)execute_sql($pdo,'UPDATE '.table($config,'report_card_items').' SET final_value=?,competency=?,updated_at=? WHERE id=? AND tenant_id=? AND report_card_id=?',[clean_text($value,40,'Valutazione finale',false),clean_text($_POST['competency'][$itemId]??'',1000,'Competenze',false),now(),(int)$itemId,$tenant,(int)$card['id']]);
                execute_sql($pdo,'UPDATE '.table($config,'report_cards').' SET status=?,outcome=?,behavior=?,absences=?,general_judgment=?,published_at=?,approved_by=?,updated_at=? WHERE id=? AND tenant_id=?',[$status,clean_text($_POST['outcome']??'',60,'Esito',false),clean_text($_POST['behavior']??'',80,'Comportamento',false),max(0,(int)($_POST['absences']??0)),clean_text($_POST['general_judgment']??'',5000,'Giudizio globale',false),$status==='published'?now():$card['published_at'],$status!=='draft'?(int)$user['id']:$card['approved_by'],now(),(int)$card['id'],$tenant]);
                $pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
                audit($pdo,$config,$tenant,(int)$user['id'],'report_card_'.$status,(string)$card['id']);flash($status==='published'?'Pagella pubblicata a studente e famiglia.':($status==='approved'?'Pagella approvata.':'Bozza pagella salvata.'));redirect('?page=grades&view=scrutini');
            case 'create_communication':
                require_teacher_or_manage($context);
                $commClassId=empty($_POST['class_id'])?null:(int)$_POST['class_id'];
                if($commClassId!==null && !fetch_one($pdo,'SELECT id FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$commClassId,$tenant])) throw new ValidationException('Classe non trovata in questa scuola.');
                if(is_teacher($context) && $commClassId!==null && !in_array($commClassId,visible_class_ids($pdo,$config,$user,$context)??[],true)) throw new ValidationException('Non sei assegnato a questa classe.');
                execute_sql($pdo,'INSERT INTO '.table($config,'communications').' (tenant_id,class_id,author_id,title,body,created_at) VALUES (?,?,?,?,?,?)',
                    [$tenant,$commClassId,(int)$user['id'],clean_text($_POST['title']??'',190,'Titolo'),clean_text($_POST['body']??'',10000,'Messaggio'),now()]);
                execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',['notification',json_encode(['tenant_id'=>$tenant]),now(),'pending',now()]);
                flash('Comunicazione pubblicata.'); redirect('?page=communications');
            case 'read_communication':
                $comm=fetch_one($pdo,'SELECT id,class_id FROM '.table($config,'communications').' WHERE id=? AND tenant_id=?',[(int)($_POST['communication_id']??0),$tenant]);
                if(!$comm) throw new ValidationException('Comunicazione non trovata.');
                $vc=visible_class_ids($pdo,$config,$user,$context);
                if($vc!==null && !empty($comm['class_id']) && !in_array((int)$comm['class_id'],$vc,true)) throw new ValidationException('Comunicazione non disponibile.');
                execute_sql($pdo,'INSERT IGNORE INTO '.table($config,'communication_reads').' (communication_id,identity_id,read_at) VALUES (?,?,?)',[(int)$comm['id'],(int)$user['id'],now()]);
                flash('Presa visione registrata.'); redirect('?page=communications');
            case 'create_justification':
                if(!is_parent($context)) throw new ValidationException('Solo un genitore/tutore può inviare la giustificazione.');
                $visible=visible_student_ids($pdo,$config,$user,$context);
                if(!in_array((int)$_POST['student_id'],$visible??[],true)) throw new ValidationException('Studente non collegato al tuo account.');
                $from=valid_date((string)($_POST['date_from']??''),'Data iniziale'); $to=valid_date((string)($_POST['date_to']??''),'Data finale');
                if($to<$from || strtotime($to)-strtotime($from)>366*86400) throw new ValidationException('Intervallo giustificazione non valido.');
                execute_sql($pdo,'INSERT INTO '.table($config,'justifications').' (tenant_id,student_id,guardian_id,date_from,date_to,reason,status,created_at) VALUES (?,?,?,?,?,?,?,?)',
                    [$tenant,(int)$_POST['student_id'],(int)$user['id'],$from,$to,clean_text($_POST['reason']??'',2000,'Motivo'),'pending',now()]);
                flash('Giustificazione inviata.'); redirect('?page=communications');
            case 'create_slot':
                require_teacher_or_manage($context);
                $slotStart=DateTimeImmutable::createFromFormat('Y-m-d\TH:i',(string)($_POST['starts_at']??''));
                if(!$slotStart) throw new ValidationException('Data e ora colloquio non valide.');
                execute_sql($pdo,'INSERT INTO '.table($config,'colloqui_slots').' (tenant_id,teacher_id,starts_at,location) VALUES (?,?,?,?)',
                    [$tenant,(int)$user['id'],$slotStart->format('Y-m-d H:i:s'),clean_text($_POST['location']??'Online',190,'Luogo',false)?:'Online']);
                flash('Disponibilità colloquio pubblicata.'); redirect('?page=colloqui');
            case 'book_slot':
                if(!is_parent($context)) throw new ValidationException('Solo un genitore/tutore può prenotare.');
                $visible=visible_student_ids($pdo,$config,$user,$context);
                if(!in_array((int)$_POST['student_id'],$visible??[],true)) throw new ValidationException('Studente non collegato al tuo account.');
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'colloqui_slots').' WHERE id=? AND tenant_id=?',[(int)($_POST['slot_id']??0),$tenant])) throw new ValidationException('Disponibilità non trovata in questa scuola.');
                execute_sql($pdo,'INSERT INTO '.table($config,'colloqui_bookings').' (tenant_id,slot_id,guardian_id,student_id) VALUES (?,?,?,?)',
                    [$tenant,(int)$_POST['slot_id'],(int)$user['id'],(int)$_POST['student_id']]);
                flash('Colloquio prenotato.'); redirect('?page=colloqui');
            case 'import_preview': case 'import_cancel': case 'import_commit':
                require_manage($context);
                if($action==='import_cancel'){unset($_SESSION['import_preview']);flash('Anteprima importazione annullata.');redirect('?page=admin&view=imports');}
                if($action==='import_preview'){
                    if(empty($_FILES['csv']['tmp_name'])||!is_uploaded_file($_FILES['csv']['tmp_name'])||($_FILES['csv']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new ValidationException('File CSV non ricevuto.');
                    if((int)($_FILES['csv']['size']??0)>2*1024*1024)throw new ValidationException('File CSV troppo grande: massimo 2 MB.');
                    $raw=(string)file_get_contents($_FILES['csv']['tmp_name']);
                    if(str_starts_with($raw,"\xEF\xBB\xBF"))$raw=substr($raw,3);
                    $lines=preg_split('/\r\n|\r|\n/',$raw)?:[];
                    $firstLine='';foreach($lines as $line)if(trim($line)!==''){$firstLine=$line;break;}
                    $delimiter=substr_count($firstLine,';')>=substr_count($firstLine,',')?';':',';
                    $headers=null;$rows=[];$seen=[];$missingClasses=[];
                    $classRows=fetch_all($pdo,'SELECT id,name FROM '.table($config,'classes').' WHERE tenant_id=?',[$tenant]);
                    $classByName=[];foreach($classRows as $c)$classByName[normalize_search($c['name'])]=(int)$c['id'];
                    foreach($lines as $index=>$line){
                        if(trim($line)==='')continue;
                        $cells=str_getcsv($line,$delimiter);
                        $normalized=array_map(fn($v)=>normalize_search((string)$v),$cells);
                        if($headers===null && (in_array('nome',$normalized,true)||in_array('cognome',$normalized,true))){
                            $headers=[];
                            foreach($normalized as $pos=>$header){
                                $map=['nome'=>'first_name','name'=>'first_name','cognome'=>'last_name','classe'=>'class_name','class'=>'class_name','data nascita'=>'birth_date','data_nascita'=>'birth_date','codice'=>'code','email'=>'email'];
                                if(isset($map[$header]))$headers[$map[$header]]=$pos;
                            }
                            continue;
                        }
                        if(count($rows)>=1000)throw new ValidationException('File CSV troppo grande: massimo 1.000 righe.');
                        if($headers){
                            $get=fn($key)=>isset($headers[$key])?trim((string)($cells[$headers[$key]]??'')):'';
                            $row=['line'=>$index+1,'first_name'=>$get('first_name'),'last_name'=>$get('last_name'),'class_name'=>$get('class_name'),'birth_date'=>$get('birth_date'),'code'=>$get('code'),'email'=>$get('email'),'errors'=>[],'duplicate'=>''];
                        } else {
                            $cells=array_pad(array_map('trim',$cells),6,'');
                            $row=['line'=>$index+1,'first_name'=>$cells[0],'last_name'=>$cells[1],'class_name'=>$cells[2],'birth_date'=>$cells[3],'code'=>$cells[4],'email'=>$cells[5],'errors'=>[],'duplicate'=>''];
                        }
                        if($row['first_name']===''||$row['last_name']==='')$row['errors'][]='Nome o cognome mancante';
                        if($row['birth_date']!==''){
                            $d=DateTimeImmutable::createFromFormat('Y-m-d',$row['birth_date'])?:DateTimeImmutable::createFromFormat('d/m/Y',$row['birth_date']);
                            if(!$d)$row['errors'][]='Data di nascita non valida';else $row['birth_date']=$d->format('Y-m-d');
                        }
                        if($row['email']!=='' && !filter_var($row['email'],FILTER_VALIDATE_EMAIL))$row['errors'][]='Email non valida';
                        $key=normalize_search($row['last_name'].' '.$row['first_name']).'|'.$row['birth_date'].'|'.strtolower($row['code']);
                        if(isset($seen[$key]))$row['duplicate']='riga '.$seen[$key].' dello stesso file';else $seen[$key]=$row['line'];
                        if(!$row['duplicate']){
                            $existing=fetch_one($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND (search_name=? AND ((birth_date IS NULL AND ?=\'\') OR birth_date=?) OR (?<>\'\' AND code=?)) LIMIT 1',
                                [$tenant,normalize_search($row['last_name'].' '.$row['first_name']),$row['birth_date'],$row['birth_date'],$row['code'],$row['code']]);
                            if($existing)$row['duplicate']='scheda esistente #'.(int)$existing['id'];
                        }
                        if($row['class_name']!=='' && !isset($classByName[normalize_search($row['class_name'])]))$missingClasses[$row['class_name']]=$row['class_name'];
                        $rows[]=$row;
                    }
                    $_SESSION['import_preview']=['tenant_id'=>$tenant,'created_at'=>time(),'rows'=>$rows,'missing_classes'=>array_values($missingClasses)];
                    flash('Verifica completata: '.count($rows).' righe. Controlla anteprima prima di confermare.');
                    redirect('?page=admin&view=imports');
                }
                $preview=$_SESSION['import_preview']??null;
                if(!is_array($preview)||(int)($preview['tenant_id']??0)!==$tenant)throw new ValidationException('Anteprima importazione non disponibile. Carica nuovamente il file.');
                if(empty($_POST['confirm']))throw new ValidationException('Conferma necessaria.');
                $createClasses=!empty($_POST['create_classes']);$duplicateMode=(string)($_POST['duplicate_mode']??'skip');
                $campus=fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=? AND status=\'active\' ORDER BY is_primary DESC,id LIMIT 1',[$tenant]);
                $year=fetch_one($pdo,'SELECT id,starts_on FROM '.table($config,'academic_years').' WHERE tenant_id=? ORDER BY is_current DESC,starts_on DESC LIMIT 1',[$tenant]);
                $created=0;$updated=0;$skipped=0;$errors=0;
                $pdo->beginTransaction();
                foreach($preview['rows'] as $row){
                    if(!empty($row['errors'])){$errors++;continue;}
                    $classId=null;
                    if($row['class_name']!==''){
                        $class=fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE tenant_id=? AND name=? ORDER BY academic_year_id DESC LIMIT 1',[$tenant,$row['class_name']]);
                        if(!$class && $createClasses){
                            execute_sql($pdo,'INSERT INTO '.table($config,'classes').' (tenant_id,campus_id,academic_year_id,name,status,search_name,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
                                [$tenant,(int)($campus['id']??0),(int)($year['id']??0),$row['class_name'],'active',normalize_search($row['class_name']),now(),now()]);
                            $classId=(int)$pdo->lastInsertId();$class=fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$classId,$tenant]);
                        } elseif($class)$classId=(int)$class['id'];
                        else{$skipped++;continue;}
                    }
                    $existing=fetch_one($pdo,'SELECT * FROM '.table($config,'students').' WHERE tenant_id=? AND (search_name=? AND ((birth_date IS NULL AND ?=\'\') OR birth_date=?) OR (?<>\'\' AND code=?)) LIMIT 1',
                        [$tenant,normalize_search($row['last_name'].' '.$row['first_name']),$row['birth_date'],$row['birth_date'],$row['code'],$row['code']]);
                    if($existing){
                        if($duplicateMode==='update_missing'){
                            execute_sql($pdo,'UPDATE '.table($config,'students').' SET birth_date=COALESCE(birth_date,?),code=COALESCE(NULLIF(code,\'\'),?),class_id=COALESCE(class_id,?),updated_at=? WHERE id=? AND tenant_id=?',
                                [$row['birth_date']?:null,$row['code']?:null,$classId,now(),(int)$existing['id'],$tenant]);$updated++;
                        } else $skipped++;
                        continue;
                    }
                    $personId=ensure_person($pdo,$config,$tenant,null,$row['first_name'],$row['last_name'],'student',$row['email']?:null,$row['birth_date']?:null);
                    execute_sql($pdo,'INSERT INTO '.table($config,'students').' (tenant_id,person_id,class_id,code,first_name,last_name,birth_date,status,search_name,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                        [$tenant,$personId,$classId,$row['code']?:null,$row['first_name'],$row['last_name'],$row['birth_date']?:null,'active',normalize_search($row['last_name'].' '.$row['first_name']),now(),now()]);
                    $studentId=(int)$pdo->lastInsertId();
                    if(!$row['code'])execute_sql($pdo,'UPDATE '.table($config,'students').' SET code=? WHERE id=? AND tenant_id=?',['STU-'.$studentId,$studentId,$tenant]);
                    if($classId){
                        $class=fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$classId,$tenant]);
                        execute_sql($pdo,'INSERT INTO '.table($config,'enrollments').' (tenant_id,student_id,class_id,campus_id,academic_year_id,status,enrollment_type,valid_from,source,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                            [$tenant,$studentId,$classId,(int)($class['campus_id']??0),(int)($class['academic_year_id']??0),'active','ordinary',$year['starts_on']??date('Y-m-d'),'import',(int)$user['id'],now(),now()]);
                    }
                    record_history($pdo,$config,$tenant,'student',$studentId,'imported',(int)$user['id']);
                    $created++;
                }
                $pdo->commit();
                unset($_SESSION['import_preview']);
                $_SESSION['import_report']=['created'=>$created,'updated'=>$updated,'skipped'=>$skipped,'errors'=>$errors];
                audit($pdo,$config,$tenant,(int)$user['id'],'students_imported',$created.'/'.$updated.'/'.$skipped.'/'.$errors);
                flash('Importati '.$created.' studenti. Aggiornati '.$updated.', saltati '.$skipped.', errori '.$errors.'.');
                redirect('?page=admin&view=imports');
            case 'setup_mfa':{ require_current_password($pdo,$config,(int)$user['id']);$alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$secret='';for($i=0;$i<32;$i++)$secret.=$alphabet[random_int(0,31)];$_SESSION['mfa_pending_secret']=$secret;flash('Segreto MFA generato: inseriscilo nell’app autenticatore e conferma con il codice.');redirect('?page=security');}
            case 'enable_mfa':{ require_current_password($pdo,$config,(int)$user['id']);$secret=(string)($_SESSION['mfa_pending_secret']??'');$counter=$secret!==''?totp_verify_counter($secret,(string)($_POST['mfa_code']??'')):null;if($counter===null)throw new ValidationException('Codice MFA non valido.');
                $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($secret,'aes-256-gcm',integration_crypt_key($config),OPENSSL_RAW_DATA,$iv,$tag);
                execute_sql($pdo,'INSERT INTO '.table($config,'identity_mfa').' (identity_id,secret_encrypted,enabled,last_counter,created_at,updated_at) VALUES (?,?,1,?,?,?) ON DUPLICATE KEY UPDATE secret_encrypted=VALUES(secret_encrypted),enabled=1,last_counter=VALUES(last_counter),updated_at=VALUES(updated_at)',[(int)$user['id'],json_encode(['iv'=>base64_encode($iv),'tag'=>base64_encode($tag),'ciphertext'=>base64_encode($cipher)]),$counter,now(),now()]);
                unset($_SESSION['mfa_pending_secret']);audit($pdo,$config,$tenant,(int)$user['id'],'mfa_enabled','');flash('MFA attiva.');redirect('?page=security');}
            case 'disable_mfa':{ require_current_password($pdo,$config,(int)$user['id']);$mfa=mfa_secret($pdo,$config,(int)$user['id']);$counter=$mfa?totp_verify_counter($mfa['secret'],(string)($_POST['mfa_code']??'')):null;if($counter===null||($mfa['last_counter']!==null&&$counter<=$mfa['last_counter']))throw new ValidationException('Codice MFA non valido o già utilizzato.');
                execute_sql($pdo,'UPDATE '.table($config,'identity_mfa').' SET enabled=0,last_counter=?,updated_at=? WHERE identity_id=?',[$counter,now(),(int)$user['id']]);audit($pdo,$config,$tenant,(int)$user['id'],'mfa_disabled','');flash('MFA disattivata.');redirect('?page=security');}
            case 'generate_recovery_codes':{
                $identity=fetch_one($pdo,'SELECT password_hash FROM '.table($config,'identities').' WHERE id=?',[(int)$user['id']]);
                if(!$identity||!password_verify((string)($_POST['current_password']??''),(string)$identity['password_hash']))throw new ValidationException('Password attuale non corretta.');
                $codes=[];$pdo->beginTransaction();execute_sql($pdo,'DELETE FROM '.table($config,'identity_recovery_codes').' WHERE identity_id=?',[(int)$user['id']]);
                for($i=0;$i<10;$i++){$raw=strtoupper(bin2hex(random_bytes(5)));$code=substr($raw,0,5).'-'.substr($raw,5,5);$codes[]=$code;execute_sql($pdo,'INSERT INTO '.table($config,'identity_recovery_codes').' (identity_id,code_hash,created_at) VALUES (?,?,?)',[(int)$user['id'],hash('sha256',$raw),now()]);}
                $pdo->commit();$_SESSION['recovery_codes_once']=$codes;audit($pdo,$config,$tenant,(int)$user['id'],'recovery_codes_generated','');flash('Codici di recupero generati.');redirect('?page=security#recupero');}
            case 'revoke_session':{
                execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE id=? AND identity_id=? AND session_hash<>?',[now(),(int)($_POST['session_id']??0),(int)$user['id'],hash('sha256',session_id())]);
                audit($pdo,$config,$tenant,(int)$user['id'],'session_revoked','');flash('Sessione revocata.');redirect('?page=security#sessioni');}
            case 'revoke_other_sessions':{
                execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL AND session_hash<>?',[now(),(int)$user['id'],hash('sha256',session_id())]);
                audit($pdo,$config,$tenant,(int)$user['id'],'other_sessions_revoked','');flash('Altre sessioni revocate.');redirect('?page=security#sessioni');}
            case 'revoke_passkey':{
                execute_sql($pdo,'UPDATE '.table($config,'webauthn_credentials').' SET revoked_at=? WHERE id=? AND identity_id=?',[now(),(int)($_POST['credential_id']??0),(int)$user['id']]);
                audit($pdo,$config,$tenant,(int)$user['id'],'passkey_revoked','');flash('Passkey revocata.');redirect('?page=security#passkey');}
            case 'create_api_token':{ if(empty($context['superadmin_context'])&&!in_array($context['role'],['admin','secretary'],true))throw new ValidationException('Token API riservati ad amministrazione e segreteria.');
                $raw=bin2hex(random_bytes(32));$days=max(1,min(365,(int)($_POST['expires_days']??90)));$rate=max(1,min(1000,(int)($_POST['rate_limit']??120)));
                execute_sql($pdo,'INSERT INTO '.table($config,'api_tokens').' (tenant_id,name,token_hash,scopes,status,expires_at,rate_limit_per_minute,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?)',[$tenant,trim((string)($_POST['name']??'API'))?:'API',hash('sha256',$raw),in_array($_POST['scopes']??'',['read','read,reports','reports'],true)?$_POST['scopes']:'read','active',date('Y-m-d H:i:s',time()+$days*86400),$rate,(int)$user['id'],now()]);
                audit($pdo,$config,$tenant,(int)$user['id'],'api_token_created','');flash('Token API creato: copialo ora, non verrà mostrato di nuovo: '.$raw);redirect('?page=modules&module=report');}
            case 'revoke_api_token':{ if(empty($context['superadmin_context'])&&!in_array($context['role'],['admin','secretary'],true))throw new ValidationException('Token API riservati ad amministrazione e segreteria.');
                execute_sql($pdo,'UPDATE '.table($config,'api_tokens').' SET status="revoked" WHERE tenant_id=? AND id=?',[$tenant,(int)($_POST['token_id']??0)]);
                audit($pdo,$config,$tenant,(int)$user['id'],'api_token_revoked','');flash('Token API revocato.');redirect('?page=modules&module=report');}
            case 'create_webhook':{ if(empty($context['superadmin_context'])&&!in_array($context['role'],['admin','secretary'],true))throw new ValidationException('Webhook riservati ad amministrazione e segreteria.');
                $url=validate_webhook_url((string)($_POST['url']??''));$secret=bin2hex(random_bytes(32));
                execute_sql($pdo,'INSERT INTO '.table($config,'webhook_subscriptions').' (tenant_id,name,url,secret_encrypted,events,status,created_by,created_at) VALUES (?,?,?,?,?,?,?,?)',[$tenant,trim((string)($_POST['name']??'Webhook'))?:'Webhook',$url,secret_encrypt($config,$secret),'module.status_changed','active',(int)$user['id'],now()]);
                audit($pdo,$config,$tenant,(int)$user['id'],'webhook_created','');flash('Webhook creato: copia ora il segreto di firma, non verrà mostrato di nuovo: '.$secret);redirect('?page=modules&module=report');}
            case 'revoke_webhook':{ if(empty($context['superadmin_context'])&&!in_array($context['role'],['admin','secretary'],true))throw new ValidationException('Webhook riservati ad amministrazione e segreteria.');
                execute_sql($pdo,'UPDATE '.table($config,'webhook_subscriptions').' SET status="revoked" WHERE tenant_id=? AND id=?',[$tenant,(int)($_POST['webhook_id']??0)]);
                audit($pdo,$config,$tenant,(int)$user['id'],'webhook_revoked','');flash('Webhook revocato.');redirect('?page=modules&module=report');}
            case 'create_module_record':{
                $module=(string)($_POST['module']??'');$defs=module_definitions();if(!isset($defs[$module])||!can_manage_module($context,$module))throw new ValidationException('Modulo non autorizzato.');
                $type=(string)($_POST['record_type']??'');$title=clean_text($_POST['title']??'',220,'Titolo');
                if(!in_array($type,$defs[$module]['types'],true))throw new ValidationException('Tipo record non valido.');
                $amount=trim((string)($_POST['amount']??''));if($amount!==''&&!is_numeric(str_replace(',','.',$amount)))throw new ValidationException('Importo non valido.');$cents=$amount===''?null:(int)round(((float)str_replace(',','.',$amount))*100);if($cents!==null&&$cents<0)throw new ValidationException('Importo non valido.');
                $quantity=trim((string)($_POST['quantity']??''));if($quantity!==''&&!is_numeric(str_replace(',','.',$quantity)))throw new ValidationException('Quantità non valida.');
                $starts=trim((string)($_POST['starts_at']??''));$ends=trim((string)($_POST['ends_at']??''));
                $starts=$starts?date('Y-m-d H:i:s',strtotime($starts)?:throw new ValidationException('Data inizio non valida.')):null;
                $ends=$ends?date('Y-m-d H:i:s',strtotime($ends)?:throw new ValidationException('Data fine non valida.')):null;
                if($starts&&$ends&&$ends<$starts)throw new ValidationException('La fine precede l’inizio.');
                $visibility=in_array($_POST['visibility']??'',['staff','published','restricted'],true)?$_POST['visibility']:'staff';
                if($module==='inclusione'&&$visibility==='published')$visibility='restricted';
                $meta=module_metadata_from_post($module);module_create_guard($module,$type,$meta,$cents,$starts,$ends,optional_date($_POST['due_date']??'','Scadenza'));$personId=module_validate_link($pdo,$config,$tenant,'people',$_POST['person_id']??0,'Persona');if($module==='personale'&&$personId&&$starts&&$ends){$overlap=fetch_one($pdo,'SELECT id FROM '.table($config,'module_records').' WHERE tenant_id=? AND module="personale" AND person_id=? AND status NOT IN ("completed","archived","cancelled") AND starts_at IS NOT NULL AND ends_at IS NOT NULL AND starts_at<? AND ends_at>?',[$tenant,$personId,$ends,$starts]);if($overlap)throw new ValidationException('Sovrapposizione con un altro record personale attivo per la stessa persona.');}
                if($module==='libri'&&!empty($meta['isbn'])){
                    $isbn=strtoupper(preg_replace('/[^0-9X]/','',(string)$meta['isbn']));$valid=false;
                    if(strlen($isbn)===13&&ctype_digit($isbn)){$sum=0;for($i=0;$i<13;$i++)$sum+=(int)$isbn[$i]*($i%2?3:1);$valid=$sum%10===0;}
                    elseif(strlen($isbn)===10){$sum=0;for($i=0;$i<10;$i++)$sum+=(10-$i)*($isbn[$i]==='X'?10:(int)$isbn[$i]);$valid=$sum%11===0;}
                    if(!$valid)throw new ValidationException('ISBN non valido.');
                    $meta['isbn']=$isbn;
                }
                if($module==='libri'&&in_array($type,['prestito','comodato'],true)&&!empty($meta['copy_code'])){
                    $active=fetch_all($pdo,'SELECT metadata FROM '.table($config,'module_records').' WHERE tenant_id=? AND module="libri" AND record_type IN ("prestito","comodato") AND status NOT IN ("completed","archived","cancelled")',[$tenant]);
                    foreach($active as $row){$m=json_decode((string)$row['metadata'],true);if(is_array($m)&&strcasecmp((string)($m['copy_code']??''),(string)$meta['copy_code'])===0)throw new ValidationException('Copia già in prestito/comodato attivo.');}
                }
                $pdo->beginTransaction();
                execute_sql($pdo,'INSERT INTO '.table($config,'module_records').' (tenant_id,module,record_type,title,status,visibility,student_id,class_id,campus_id,subject_id,person_id,starts_at,ends_at,due_date,amount_cents,quantity,unit,reference_code,details,metadata,retention_until,search_name,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                 [$tenant,$module,$type,$title,'draft',$visibility,module_validate_link($pdo,$config,$tenant,'students',$_POST['student_id']??0,'Studente'),module_validate_link($pdo,$config,$tenant,'classes',$_POST['class_id']??0,'Classe'),module_validate_link($pdo,$config,$tenant,'campuses',$_POST['campus_id']??0,'Plesso'),module_validate_link($pdo,$config,$tenant,'subjects',$_POST['subject_id']??0,'Materia'),$personId,$starts,$ends,optional_date($_POST['due_date']??'','Scadenza'),$cents,$quantity===''?null:(float)str_replace(',','.',$quantity),clean_text($_POST['unit']??'',40,'Unità',false)?:null,clean_text($_POST['reference_code']??'',120,'Riferimento',false)?:null,clean_text($_POST['details']??'',5000,'Dettagli',false)?:null,json_encode($meta,JSON_UNESCAPED_UNICODE),optional_date($_POST['retention_until']??'','Conservazione'),normalize_search($title.' '.$type.' '.($_POST['reference_code']??'')), (int)$user['id'],now(),now()]);
                $recordId=(int)$pdo->lastInsertId();module_event($pdo,$config,$tenant,$recordId,'created',null,'draft',(int)$user['id']);
                audit($pdo,$config,$tenant,(int)$user['id'],'module_record_created',$module.':'.$type);$pdo->commit();flash('Record creato in bozza in '.$defs[$module]['name'].'.');redirect('?page=modules&module='.$module.'&record_id='.$recordId);}
            case 'update_module_status':{
                $recordId=(int)($_POST['record_id']??0);$record=fetch_one($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND id=?',[$tenant,$recordId]);
                if(!$record||!can_manage_module($context,(string)$record['module']))throw new ValidationException('Record non autorizzato.');
                $module=(string)$record['module'];$defs=module_definitions();$status=(string)($_POST['status']??'');
                if(!in_array($status,module_allowed_transitions($defs[$module],(string)$record['status']),true))throw new ValidationException('Transizione di stato non consentita da '.module_status_label((string)$record['status']).'.');
                $record=module_transition_guard($pdo,$config,$tenant,$record,$status,(int)$user['id']);$pdo->beginTransaction();execute_sql($pdo,'UPDATE '.table($config,'module_records').' SET status=?,reference_code=?,metadata=?,updated_at=? WHERE tenant_id=? AND id=?',[$status,$record['reference_code']??null,$record['metadata']??null,now(),$tenant,$recordId]);
                module_event($pdo,$config,$tenant,$recordId,'status_changed',(string)$record['status'],$status,(int)$user['id'],(string)($_POST['note']??''));
                audit($pdo,$config,$tenant,(int)$user['id'],'module_record_status',$module.':'.$status);$pdo->commit();webhook_queue_event($pdo,$config,$tenant,'module.status_changed',['module'=>$module,'record_id'=>$recordId,'status_from'=>(string)$record['status'],'status_to'=>$status]);if($module==='comunicazioni'&&$status==='published')enqueue_job($pdo,$config,'notification_delivery',['tenant_id'=>$tenant,'record_id'=>$recordId,'channels'=>['push','email'],'message'=>'Nuova comunicazione disponibile in Jisshi']);flash('Stato record aggiornato.');redirect('?page=modules&module='.$module.'&record_id='.$recordId);}
            case 'add_module_item':{
                $recordId=(int)($_POST['record_id']??0);$record=fetch_one($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND id=?',[$tenant,$recordId]);
                if(!$record||!can_manage_module($context,(string)$record['module']))throw new ValidationException('Record non autorizzato.');
                if($record['module']==='protocollo'&&in_array($record['status'],['registered','sent','archived'],true)&&!in_array((string)($_POST['item_type']??''),['pec','firma','conservazione','pubblicazione','accesso'],true))throw new ValidationException('Record di protocollo registrato: sono ammessi solo eventi PEC, firma, conservazione, pubblicazione o accesso.');
                $module=(string)$record['module'];$itemType=(string)($_POST['item_type']??'');if(!isset(module_item_definitions($module)[$itemType]))throw new ValidationException('Tipo elemento non valido per questa area.');
                $itemStatus=in_array($_POST['item_status']??'',['planned','active','completed'],true)?$_POST['item_status']:'planned';
                $amount=trim((string)($_POST['item_amount']??''));if($amount!==''&&!is_numeric(str_replace(',','.',$amount)))throw new ValidationException('Importo elemento non valido.');$cents=$amount===''?null:(int)round(((float)str_replace(',','.',$amount))*100);if($cents!==null&&$cents<0)throw new ValidationException('Importo elemento non valido.');
                $quantity=trim((string)($_POST['item_quantity']??''));if($quantity!==''&&!is_numeric(str_replace(',','.',$quantity)))throw new ValidationException('Quantità elemento non valida.');$qty=$quantity===''?null:(float)str_replace(',','.',$quantity);if($qty!==null&&$qty<0)throw new ValidationException('Quantità elemento non valida.');
                $starts=trim((string)($_POST['item_starts_at']??''));$ends=trim((string)($_POST['item_ends_at']??''));
                $starts=$starts?date('Y-m-d H:i:s',strtotime($starts)?:throw new ValidationException('Data inizio elemento non valida.')):null;
                $ends=$ends?date('Y-m-d H:i:s',strtotime($ends)?:throw new ValidationException('Data fine elemento non valida.')):null;
                if($starts&&$ends&&$ends<$starts)throw new ValidationException('La fine elemento precede l’inizio.');
                if($itemStatus==='completed'&&$module==='pagamenti'&&$itemType==='pagamento'&&$record['amount_cents']!==null){$sum=(int)(fetch_one($pdo,'SELECT COALESCE(SUM(amount_cents),0) s FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="pagamento" AND status="completed"',[$tenant,$recordId])['s']??0);if($sum+($cents??0)>(int)$record['amount_cents'])throw new ValidationException('Pagamenti completati superiori all’importo del record.');}
                if($itemStatus==='completed'&&$module==='pcto'&&$itemType==='ore'&&$record['quantity']!==null){$sum=(float)(fetch_one($pdo,'SELECT COALESCE(SUM(quantity),0) s FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="ore" AND status="completed"',[$tenant,$recordId])['s']??0);if($sum+($qty??0)>(float)$record['quantity'])throw new ValidationException('Ore completate superiori alle ore previste del percorso.');}
                execute_sql($pdo,'INSERT INTO '.table($config,'module_items').' (tenant_id,record_id,item_type,title,status,student_id,person_id,starts_at,ends_at,due_date,amount_cents,quantity,unit,reference_code,details,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                 [$tenant,$recordId,$itemType,clean_text($_POST['item_title']??'',220,'Titolo elemento'),$itemStatus,module_validate_link($pdo,$config,$tenant,'students',$_POST['item_student_id']??0,'Studente'),module_validate_link($pdo,$config,$tenant,'people',$_POST['item_person_id']??0,'Persona'),$starts,$ends,optional_date($_POST['item_due_date']??'','Scadenza elemento'),$cents,$qty,clean_text($_POST['item_unit']??'',40,'Unità elemento',false)?:null,clean_text($_POST['item_reference']??'',120,'Riferimento elemento',false)?:null,clean_text($_POST['item_details']??'',5000,'Dettagli elemento',false)?:null,(int)$user['id'],now(),now()]);
                module_event($pdo,$config,$tenant,$recordId,'item_added',(string)$record['status'],(string)$record['status'],(int)$user['id'],$itemType);
                audit($pdo,$config,$tenant,(int)$user['id'],'module_item_added',$module.':'.$itemType);flash('Elemento verticale aggiunto.');redirect('?page=modules&module='.$module.'&record_id='.$recordId);}
            case 'update_module_item_status':{
                $recordId=(int)($_POST['record_id']??0);$record=fetch_one($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND id=?',[$tenant,$recordId]);
                if(!$record||!can_manage_module($context,(string)$record['module']))throw new ValidationException('Record non autorizzato.');
                $status=in_array($_POST['item_status']??'',['planned','active','completed','cancelled'],true)?$_POST['item_status']:'completed';
                $item=fetch_one($pdo,'SELECT * FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND id=?',[$tenant,$recordId,(int)($_POST['item_id']??0)]);if(!$item)throw new ValidationException('Elemento non disponibile.');
                if($status==='completed'&&$record['module']==='pagamenti'&&$item['item_type']==='pagamento'&&$record['amount_cents']!==null&&$item['status']!=='completed'){$sum=(int)(fetch_one($pdo,'SELECT COALESCE(SUM(amount_cents),0) s FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="pagamento" AND status="completed"',[$tenant,$recordId])['s']??0);if($sum+(int)($item['amount_cents']??0)>(int)$record['amount_cents'])throw new ValidationException('Pagamenti completati superiori all’importo del record.');}
                if($status==='completed'&&$record['module']==='pcto'&&$item['item_type']==='ore'&&$record['quantity']!==null&&$item['status']!=='completed'){$sum=(float)(fetch_one($pdo,'SELECT COALESCE(SUM(quantity),0) s FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="ore" AND status="completed"',[$tenant,$recordId])['s']??0);if($sum+(float)($item['quantity']??0)>(float)$record['quantity'])throw new ValidationException('Ore completate superiori alle ore previste del percorso.');}
                execute_sql($pdo,'UPDATE '.table($config,'module_items').' SET status=?,updated_at=? WHERE tenant_id=? AND record_id=? AND id=?',[$status,now(),$tenant,$recordId,(int)$item['id']]);
                module_event($pdo,$config,$tenant,$recordId,'item_status_changed',(string)$record['status'],(string)$record['status'],(int)$user['id'],(string)$item['item_type'].':'.$status);
                audit($pdo,$config,$tenant,(int)$user['id'],'module_item_status',(string)$record['module']);flash('Elemento verticale aggiornato.');redirect('?page=modules&module='.$record['module'].'&record_id='.$recordId);}
            case 'apply_module_template': case 'snapshot_module_recipients': case 'generate_module_instalments':{
                $recordId=(int)($_POST['record_id']??0);$record=fetch_one($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND id=?',[$tenant,$recordId]);
                if(!$record||!can_manage_module($context,(string)$record['module']))throw new ValidationException('Record non disponibile per il ruolo attivo.');
                $created=$action==='apply_module_template'?module_apply_template($pdo,$config,$record,(int)$user['id']):($action==='snapshot_module_recipients'?module_snapshot_recipients($pdo,$config,$record,(int)$user['id']):module_generate_instalments($pdo,$config,$record,(int)$user['id'],(int)($_POST['instalments']??0)));
                audit($pdo,$config,$tenant,(int)$user['id'],$action,(string)$record['module'].':'.$created);
                flash($created.' elementi creati.');redirect('?page=modules&module='.$record['module'].'&record_id='.$recordId);}
            case 'add_module_participant':{
                $recordId=(int)($_POST['record_id']??0);$record=fetch_one($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND id=?',[$tenant,$recordId]);
                if(!$record||!can_manage_module($context,(string)$record['module']))throw new ValidationException('Record non autorizzato.');
                $identityId=(int)($_POST['identity_id']??0);
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=? AND status=\'active\'',[$tenant,$identityId]))throw new ValidationException('Utente non collegato alla scuola attiva.');
                $role=clean_text($_POST['participant_role']??'partecipante',60,'Ruolo partecipante');
                execute_sql($pdo,'INSERT INTO '.table($config,'module_participants').' (tenant_id,record_id,identity_id,participant_role,can_view,created_by,created_at) VALUES (?,?,?,?,1,?,?) ON DUPLICATE KEY UPDATE can_view=1',[$tenant,$recordId,$identityId,$role,(int)$user['id'],now()]);
                module_event($pdo,$config,$tenant,$recordId,'participant_added',(string)$record['status'],(string)$record['status'],(int)$user['id'],$role);
                audit($pdo,$config,$tenant,(int)$user['id'],'module_participant_added',(string)$record['module']);flash('Partecipante aggiunto.');redirect('?page=modules&module='.$record['module'].'&record_id='.$recordId);}
            case 'acknowledge_module': case 'sign_module':{
                $recordId=(int)($_POST['record_id']??0);$record=module_record_for_user($pdo,$config,$user,$context,$recordId);if(!$record)throw new ValidationException('Record non disponibile.');
                $participant=fetch_one($pdo,'SELECT * FROM '.table($config,'module_participants').' WHERE tenant_id=? AND record_id=? AND identity_id=?',[$tenant,$recordId,(int)$user['id']]);
                if(!$participant)throw new ValidationException('Presa visione/firma riservata ai partecipanti collegati.');
                if($action==='acknowledge_module')execute_sql($pdo,'UPDATE '.table($config,'module_participants').' SET acknowledged_at=COALESCE(acknowledged_at,?) WHERE id=? AND tenant_id=?',[now(),(int)$participant['id'],$tenant]);
                else execute_sql($pdo,'UPDATE '.table($config,'module_participants').' SET signed_at=COALESCE(signed_at,?),signature_method=\'firma_elettronica_semplice\' WHERE id=? AND tenant_id=?',[now(),(int)$participant['id'],$tenant]);
                module_event($pdo,$config,$tenant,$recordId,$action==='acknowledge_module'?'acknowledged':'signed',(string)$record['status'],(string)$record['status'],(int)$user['id']);
                audit($pdo,$config,$tenant,(int)$user['id'],$action,(string)$record['module']);flash($action==='acknowledge_module'?'Presa visione registrata.':'Firma elettronica semplice registrata.');redirect('?page=modules&module='.$record['module'].'&record_id='.$recordId);}
            case 'upload_module_attachment':{
                $recordId=(int)($_POST['record_id']??0);$record=fetch_one($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND id=?',[$tenant,$recordId]);
                if(!$record||!can_manage_module($context,(string)$record['module']))throw new ValidationException('Record non autorizzato.');
                if(empty($_FILES['attachment']['tmp_name'])||!is_uploaded_file($_FILES['attachment']['tmp_name'])||($_FILES['attachment']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new ValidationException('Documento non ricevuto.');
                $size=(int)($_FILES['attachment']['size']??0);if($size<=0||$size>10*1024*1024)throw new ValidationException('Documento troppo grande: massimo 10 MB.');
                $mime=(new finfo(FILEINFO_MIME_TYPE))->file($_FILES['attachment']['tmp_name'])?:'application/octet-stream';
                $allowed=['application/pdf','image/png','image/jpeg','text/plain','text/csv','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/vnd.oasis.opendocument.text','application/vnd.oasis.opendocument.spreadsheet'];
                if(!in_array($mime,$allowed,true))throw new ValidationException('Formato documento non consentito.');
                $original=mb_substr(basename((string)($_FILES['attachment']['name']??'documento')),0,255);$versionNo=1+(int)(fetch_one($pdo,'SELECT COALESCE(MAX(version_no),0) v FROM '.table($config,'module_attachments').' WHERE tenant_id=? AND record_id=? AND original_name=?',[$tenant,$recordId,$original])['v']??0);$stored=bin2hex(random_bytes(16)).'.bin';$dir=module_attachment_dir();
                if(!move_uploaded_file($_FILES['attachment']['tmp_name'],$dir.'/'.$stored))throw new ValidationException('Salvataggio documento non riuscito.');
                @chmod($dir.'/'.$stored,0600);$sha=hash_file('sha256',$dir.'/'.$stored);
                execute_sql($pdo,'INSERT INTO '.table($config,'module_attachments').' (tenant_id,record_id,original_name,stored_name,mime_type,size_bytes,sha256,classification,version_no,retention_until,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',[$tenant,$recordId,$original,$stored,$mime,$size,$sha,in_array($_POST['classification']??'',['internal','restricted','published'],true)?$_POST['classification']:'internal',$versionNo,optional_date($_POST['retention_until']??'','Conservazione'),(int)$user['id'],now()]);
                module_event($pdo,$config,$tenant,$recordId,'attachment_added',(string)$record['status'],(string)$record['status'],(int)$user['id'],$original);
                audit($pdo,$config,$tenant,(int)$user['id'],'module_attachment_added',(string)$record['module']);flash('Documento caricato come versione '.$versionNo.' e verificato con checksum.');redirect('?page=modules&module='.$record['module'].'&record_id='.$recordId);}
            case 'bulk_memberships': {
                require_manage($context); if(empty($_POST['confirm']))throw new ValidationException('Conferma necessaria per azione multipla.');
                $ids=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['identity_ids']??[])))));if(!$ids||count($ids)>500)throw new ValidationException('Seleziona da 1 a 500 utenti.');
                $bulk=(string)($_POST['bulk_action']??'');$done=0;
                foreach($ids as $identityId){
                    if($bulk==='revoke_sessions'){if(fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=?',[$tenant,$identityId])){execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[now(),$identityId]);$done++;}continue;}
                    $status=['activate'=>'active','suspend'=>'suspended','archive'=>'archived'][$bulk]??null;if(!$status)throw new ValidationException('Azione multipla non valida.');
                    if($identityId===(int)$user['id']&&$status!=='active')continue; if(empty($context['superadmin_context'])&&$context['role']!=='admin'&&fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=? AND role IN (\'admin\',\'secretary\')',[$tenant,$identityId]))continue;
                    $stmt=$pdo->prepare('UPDATE '.table($config,'memberships').' SET status=?,updated_at=? WHERE tenant_id=? AND identity_id=?');$stmt->execute([$status,now(),$tenant,$identityId]);if($stmt->rowCount()>0)$done++;}
                audit($pdo,$config,$tenant,(int)$user['id'],'memberships_bulk',$bulk.':'.$done);flash($done.' utenti aggiornati in questa scuola.');redirect('?page=people&view=users');}
            case 'import_users_preview': {
                require_manage($context);$_SESSION['user_import_preview_tenant']=['tenant_id'=>$tenant,'rows'=>user_import_preview_from_upload(false)];flash('Anteprima importazione utenti pronta.');redirect('?page=people&view=users');}
            case 'import_users_cancel': require_manage($context);unset($_SESSION['user_import_preview_tenant']);flash('Anteprima importazione annullata.');redirect('?page=people&view=users');
            case 'import_users_commit': {
                require_manage($context);if(empty($_POST['confirm']))throw new ValidationException('Conferma necessaria.');
                $preview=$_SESSION['user_import_preview_tenant']??null;if(!is_array($preview)||(int)($preview['tenant_id']??0)!==$tenant)throw new ValidationException('Anteprima importazione non disponibile per questa scuola.');
                $created=0;$skipped=0;$pdo->beginTransaction();
                foreach($preview['rows']??[] as $row){if(!empty($row['errors'])||!empty($row['duplicate'])){$skipped++;continue;}
                    if(empty($context['superadmin_context'])&&$context['role']!=='admin'&&in_array($row['role'],['admin','secretary'],true)){$skipped++;continue;}
                    $campusId=0;if(!empty($row['campus_code'])){$campus=fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=? AND code=?',[$tenant,$row['campus_code']]);$campusId=(int)($campus['id']??0);require_campus_scope($context,$campusId);}
                    $identity=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$row['email']]);
                    $type=in_array($row['role'],['admin','secretary','teacher'],true)?'staff':($row['role']==='parent'?'guardian':'student');
                    $personId=ensure_person($pdo,$config,$tenant,$identity?(int)$identity['id']:null,$row['first_name'],$row['last_name'],$type,$row['email']);
                    if($identity)execute_sql($pdo,'INSERT INTO '.table($config,'memberships').' (identity_id,tenant_id,campus_id,role,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=IF(status=\'active\',status,\'invited\'),updated_at=VALUES(updated_at)',[(int)$identity['id'],$tenant,$campusId,$row['role'],'invited',now(),now()]);
                    create_invitation($pdo,$config,$tenant,$row['email'],$row['role'],(int)$user['id'],$identity?(int)$identity['id']:null,$personId,null,$campusId);$created++;}
                $pdo->commit();unset($_SESSION['user_import_preview_tenant']);audit($pdo,$config,$tenant,(int)$user['id'],'users_imported','created='.$created.' skipped='.$skipped);flash('Importazione utenti completata: '.$created.' inviti creati, '.$skipped.' righe saltate.');redirect('?page=people&view=users');}
            case 'user_reset_link': case 'user_revoke_sessions': {
                require_manage($context);if(empty($_POST['confirm']))throw new ValidationException('Conferma necessaria.');
                $identityId=(int)($_POST['identity_id']??0);if(!fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=?',[$tenant,$identityId]))throw new ValidationException('Utente non presente in questa scuola.'); if(empty($context['superadmin_context'])&&$context['role']!=='admin'&&fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=? AND role IN (\'admin\',\'secretary\')',[$tenant,$identityId]))throw new ValidationException('Solo l’amministratore può reimpostare o revocare sessioni di amministrazione/segreteria.');
                if($action==='user_reset_link'){if(is_superadmin($pdo,$config,$identityId)&&empty($context['superadmin_context']))throw new ValidationException('Reset superadmin non consentito.');$_SESSION['reset_link']=create_reset_link($pdo,$config,$identityId,(int)$user['id'],$tenant);flash('Link di reset sicuro generato.');}
                else{execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[now(),$identityId]);audit($pdo,$config,$tenant,(int)$user['id'],'user_sessions_revoked','target='.$identityId);flash('Sessioni utente revocate.');}
                redirect('?page=people&view=users&user_id='.$identityId);}
            case 'start_impersonation': {
                if(empty($context['superadmin_context']))throw new ValidationException('Impersonificazione riservata al superadmin.');
                if(empty($_POST['confirm']))throw new ValidationException('Conferma necessaria.');
                require_current_password($pdo,$config,(int)$user['id']);
                $reason=clean_text($_POST['reason']??'',300,'Motivo impersonificazione');if(mb_strlen($reason)<10)throw new ValidationException('Il motivo deve contenere almeno 10 caratteri.');
                $duration=max(5,min(60,(int)($_POST['duration_minutes']??15)));if(!in_array($duration,[5,15,30,60],true))$duration=15;
                $membership=fetch_one($pdo,'SELECT m.*,t.status tenant_status,i.name target_name,i.status identity_status FROM '.table($config,'memberships').' m JOIN '.table($config,'tenants').' t ON t.id=m.tenant_id JOIN '.table($config,'identities').' i ON i.id=m.identity_id WHERE m.id=? AND m.tenant_id=?',[(int)($_POST['membership_id']??0),$tenant]);
                if(!$membership||$membership['status']!=='active'||$membership['tenant_status']!=='active'||($membership['identity_status']??'active')!=='active')throw new ValidationException('Utente, scuola o ruolo non disponibili per impersonificazione.');
                if((int)$membership['identity_id']===(int)$user['id']||is_superadmin($pdo,$config,(int)$membership['identity_id']))throw new ValidationException('Impersonificazione non consentita per questo account.');
                $_SESSION['impersonation']=['actor_id'=>(int)$user['id'],'actor_name'=>$user['name'],'target_id'=>(int)$membership['identity_id'],'target_name'=>$membership['target_name'],'tenant_id'=>$tenant,'membership_id'=>(int)$membership['id'],'role'=>$membership['role'],'reason'=>$reason,'started_at'=>time(),'expires_at'=>time()+$duration*60];
                $_SESSION['membership_id']=(int)$membership['id'];$_SESSION['context_mode']='tenant';unset($_SESSION['superadmin_context'],$_SESSION['platform_tenant_id']);
                audit($pdo,$config,$tenant,(int)$user['id'],'impersonation_started','target='.(int)$membership['identity_id'].' role='.$membership['role'].' duration='.$duration.' reason='.$reason);
                session_regenerate_id(true);rotate_csrf();flash('Impersonificazione avviata per '.$duration.' minuti.');redirect('?page=dashboard');}
            case 'stop_impersonation': {
                $imp=end_impersonation($pdo,$config,'manual');flash($imp?'Impersonificazione terminata.':'Nessuna impersonificazione attiva.');redirect('?page=platform&view=users'.($imp?'&user_id='.(int)$imp['target_id']:''));}
            default:
                throw new ValidationException('Azione non riconosciuta.');
        }
    } catch(ValidationException $e){
        if($pdo->inTransaction())$pdo->rollBack();
        flash($e->getMessage(),'error'); redirect(str_contains($action,'module')?'?page=modules&module='.urlencode((string)($_POST['module']??'segreteria')):'?page=dashboard');
        if($pdo->inTransaction())$pdo->rollBack();
        flash($e->getMessage(),'error'); redirect('?page=platform');
    } catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        error_log('Jisshi tenant action failed: '.get_class($e));
        flash('Operazione non riuscita. Riprova o controlla i dati inseriti.','error'); redirect('?page=dashboard');
    }
}

function backup_tables(): array {
    return ['settings','identities','platform_roles','tenants','tenant_levels','campuses','academic_years','people','memberships','classes','subjects','students','guardians','assignments','enrollments','invitations','entity_history','school_profiles','reference_sources','reference_entries','lessons','attendance','grades','assessment_periods','report_cards','report_card_items','communications','communication_reads','justifications','colloqui_slots','colloqui_bookings','module_records','module_items','module_events','module_participants','module_attachments','jobs','audit'];
}
function backup_columns(): array {
    return [
        'settings'=>['k','v'], 'identities'=>['id','email','password_hash','name','status','is_demo','created_at','updated_at'], 'platform_roles'=>['identity_id','role','created_at'],
        'tenants'=>['id','name','code','type','status','is_demo','levels','campuses','created_at','updated_at'],
        'tenant_levels'=>['tenant_id','level_code','source','status','created_at','updated_at'],
        'campuses'=>['id','tenant_id','code','name','address','city','postal_code','phone','email','reference_code','municipality_code','province','region','is_primary','status','created_at','updated_at'],
        'academic_years'=>['id','tenant_id','label','starts_on','ends_on','status','is_current','created_at','updated_at'],
        'people'=>['id','tenant_id','identity_id','first_name','last_name','birth_date','birth_place','fiscal_code_hash','email','phone','address','city','postal_code','person_type','status','search_name','created_at','updated_at'],
        'memberships'=>['id','identity_id','tenant_id','campus_id','role','label','status','valid_from','valid_to','created_at','updated_at'],
        'classes'=>['id','tenant_id','campus_id','academic_year_id','code','name','level','section','group_type','level_code','grade_year','study_track_code','study_track_name','status','capacity','coordinator_person_id','search_name','created_at','updated_at'],
        'subjects'=>['id','tenant_id','code','name','level_code','competition_class','reference_code','status','created_at','updated_at'],
        'students'=>['id','tenant_id','person_id','class_id','identity_id','code','first_name','last_name','birth_date','status','search_name','created_at','updated_at'],
        'guardians'=>['id','tenant_id','person_id','identity_id','student_id','relation','relation_type','is_primary','parental_responsibility','can_pickup','can_view_grades','can_receive_communications','emergency_priority','status','valid_from','valid_to','created_at','updated_at'],
        'assignments'=>['id','tenant_id','identity_id','person_id','campus_id','academic_year_id','class_id','subject_id','assignment_role','status','valid_from','valid_to','weekly_hours','created_at','updated_at'],
        'enrollments'=>['id','tenant_id','student_id','class_id','campus_id','academic_year_id','status','enrollment_type','valid_from','valid_to','previous_class_id','source','created_by','created_at','updated_at'],
        'invitations'=>['id','tenant_id','identity_id','person_id','student_id','email','role','campus_id','relation_type','token_hash','status','expires_at','accepted_at','created_by','created_at','updated_at'],
        'entity_history'=>['id','tenant_id','entity_type','entity_id','event','valid_from','valid_to','actor_id','details','created_at'],
        'school_profiles'=>['id','tenant_id','campus_id','level_code','school_type','years_count','sections','study_track_code','study_track_name','default_capacity','workflow','source_reference_code','inherited_from','overrides','status','created_at','updated_at'],
        'reference_sources'=>['id','code','name','source_url','license','version','data_date','checksum','status','format','etag','last_modified','record_count','imported_by','created_at'],
        'reference_entries'=>['id','source_id','entry_type','code','name','parent_code','level_code','school_type','municipality','municipality_code','province','region','address','postal_code','study_track','is_primary_site','entry_hash','metadata','search_name','status'],
        'lessons'=>['id','tenant_id','class_id','subject_id','teacher_id','lesson_date','starts_at','ends_at','topic','homework','notes','signed_at'],
        'attendance'=>['id','tenant_id','lesson_id','student_id','status','note'],
        'grades'=>['id','tenant_id','student_id','subject_id','teacher_id','grade_date','value','description','published'],
        'assessment_periods'=>['id','tenant_id','academic_year_id','name','period_type','starts_on','ends_on','status','created_at','updated_at'],
        'report_cards'=>['id','tenant_id','period_id','class_id','student_id','status','outcome','general_judgment','behavior','absences','published_at','approved_by','created_at','updated_at'],
        'report_card_items'=>['id','tenant_id','report_card_id','subject_id','proposed_value','final_value','competency','notes','created_at','updated_at'],
        'communications'=>['id','tenant_id','class_id','author_id','title','body','created_at'],
        'communication_reads'=>['communication_id','identity_id','read_at'],
        'justifications'=>['id','tenant_id','student_id','guardian_id','date_from','date_to','reason','status','created_at'],
        'colloqui_slots'=>['id','tenant_id','teacher_id','starts_at','location'],
        'colloqui_bookings'=>['id','tenant_id','slot_id','guardian_id','student_id'],'communication_reads'=>['communication_id','identity_id','read_at'],
        'module_records'=>['id','tenant_id','module','record_type','title','status','visibility','student_id','class_id','campus_id','subject_id','person_id','owner_id','starts_at','ends_at','due_date','amount_cents','quantity','unit','reference_code','details','metadata','retention_until','search_name','created_by','created_at','updated_at'],
        'module_items'=>['id','tenant_id','record_id','item_type','title','status','student_id','person_id','starts_at','ends_at','due_date','amount_cents','quantity','unit','reference_code','details','created_by','created_at','updated_at'],
        'module_events'=>['id','tenant_id','record_id','event_type','status_from','status_to','actor_id','note','metadata','created_at'],
        'module_participants'=>['id','tenant_id','record_id','identity_id','person_id','student_id','participant_role','can_view','acknowledged_at','signed_at','signature_method','created_by','created_at'],
        'module_attachments'=>['id','tenant_id','record_id','original_name','stored_name','mime_type','size_bytes','sha256','classification','version_no','retention_until','created_by','created_at'],
        'jobs'=>['id','type','payload','run_at','status','attempts','locked_until','last_error','created_at'],
        'audit'=>['id','tenant_id','identity_id','action','details','created_at'],
    ];
}
function tenant_backup_tables(): array { return ['tenants','tenant_levels','campuses','academic_years','people','memberships','classes','subjects','students','guardians','assignments','enrollments','invitations','entity_history','school_profiles','lessons','attendance','grades','assessment_periods','report_cards','report_card_items','communications','communication_reads','justifications','colloqui_slots','colloqui_bookings','module_records','module_items','module_events','module_participants','module_attachments','audit']; }

function backup_checksum(array $tables,?array $files=null): string {
    return hash('sha256',json_encode($files===null?$tables:['tables'=>$tables,'attachments_files'=>$files],JSON_UNESCAPED_UNICODE));
}
function collect_attachment_files(array $rows): array {
    $files=[];$total=0;$dir=module_attachment_dir();
    foreach($rows as $row){
        $stored=basename((string)($row['stored_name']??''));$path=$dir.'/'.$stored;
        if(!preg_match('/^[a-f0-9]{32}\.bin$/',$stored)||!is_file($path))throw new ValidationException('Allegato gestionale mancante: backup non creato per evitare archivi incompleti.');
        $content=(string)file_get_contents($path);$size=strlen($content);$total+=$size;
        if($total>20*1024*1024)throw new ValidationException('Allegati gestionali oltre 20 MB: archivio unico non creato; ridurre o archiviare gli allegati prima del backup.');
        $sha=hash('sha256',$content);
        if(!hash_equals((string)($row['sha256']??''),$sha)||(int)($row['size_bytes']??-1)!==$size)throw new ValidationException('Checksum allegato gestionale non coerente: backup non creato.');
        $files[]=['stored_name'=>$stored,'sha256'=>$sha,'size_bytes'=>$size,'content_base64'=>base64_encode($content)];
    }
    return $files;
}
function validate_attachment_files(mixed $files,?array $rows=null): array {
    if($files===null)return [];
    if(!is_array($files)||count($files)>10000)throw new ValidationException('Allegati backup non validi.');
    $total=0;$seen=[];$out=[];
    foreach($files as $file){
        if(!is_array($file))throw new ValidationException('Allegati backup non validi.');
        foreach(array_keys($file) as $k)if(!in_array($k,['stored_name','sha256','size_bytes','content_base64'],true))throw new ValidationException('Allegati backup non validi.');
        $stored=(string)($file['stored_name']??'');
        if(!preg_match('/^[a-f0-9]{32}\.bin$/',$stored)||isset($seen[$stored]))throw new ValidationException('Allegati backup non validi.');
        $content=base64_decode((string)($file['content_base64']??''),true);
        if($content===false)throw new ValidationException('Allegati backup non validi.');
        $total+=strlen($content);if($total>20*1024*1024)throw new ValidationException('Allegati backup troppo grandi.');
        if((int)($file['size_bytes']??-1)!==strlen($content)||!hash_equals((string)($file['sha256']??''),hash('sha256',$content)))throw new ValidationException('Checksum allegato backup non valido.');
        $seen[$stored]=true;$out[]=['stored_name'=>$stored,'sha256'=>(string)$file['sha256'],'size_bytes'=>strlen($content),'content_base64'=>(string)$file['content_base64']];
    }
    if($rows!==null&&$out){
        $byStored=[];foreach($out as $f)$byStored[$f['stored_name']]=$f;
        foreach($rows as $row){
            $stored=(string)($row['stored_name']??'');if(!isset($byStored[$stored]))throw new ValidationException('Archivio allegati incompleto.');
            if(!hash_equals((string)($row['sha256']??''),$byStored[$stored]['sha256'])||(int)($row['size_bytes']??-1)!==$byStored[$stored]['size_bytes'])throw new ValidationException('Metadati allegato backup non coerenti.');
        }
        if(count($out)!==count($rows))throw new ValidationException('Archivio allegati non coerente.');
    }
    return $out;
}
function write_attachment_file(string $stored,string $content): void {
    if(!preg_match('/^[a-f0-9]{32}\.bin$/',$stored))throw new ValidationException('Nome allegato non valido.');
    $path=module_attachment_dir().'/'.$stored;
    if(file_put_contents($path,$content,LOCK_EX)===false)throw new ValidationException('Scrittura allegato ripristinato non riuscita.');
    @chmod($path,0600);
}

function backup_staging_write(array $config,string $path,array $payload): void {
    $dir=dirname($path);if(!is_dir($dir))mkdir($dir,0770,true);
    @file_put_contents($dir.'/.htaccess',"Require all denied\nDeny from all\n");@file_put_contents($dir.'/index.html','');
    $envelope=['app'=>'jisshi','encrypted_at_rest'=>true,'payload_encrypted'=>secret_encrypt($config,json_encode($payload,JSON_UNESCAPED_UNICODE))];
    if(file_put_contents($path,json_encode($envelope,JSON_UNESCAPED_UNICODE),LOCK_EX)===false)throw new ValidationException('Scrittura staging backup non riuscita.');
    @chmod($path,0600);
}
function backup_staging_read(array $config,string $path): ?array {
    $raw=json_decode((string)@file_get_contents($path),true);if(!is_array($raw))return null;
    if(!empty($raw['encrypted_at_rest'])&&!empty($raw['payload_encrypted'])){
        $plain=secret_decrypt($config,(string)$raw['payload_encrypted']);
        $payload=$plain===null?null:json_decode($plain,true);
        return is_array($payload)?$payload:null;
    }
    return $raw;
}
function tenant_backup_data(PDO $pdo,array $config,int $tenantId): array {
    $tenant=fetch_one($pdo,'SELECT * FROM '.table($config,'tenants').' WHERE id=?',[$tenantId]); if(!$tenant)throw new ValidationException('Scuola non trovata.');
    $tables=[];$counts=[];
    foreach(tenant_backup_tables() as $name){
        if($name==='tenants')$rows=[$tenant];
        elseif($name==='communication_reads')$rows=fetch_all($pdo,'SELECT r.* FROM '.table($config,'communication_reads').' r JOIN '.table($config,'communications').' c ON c.id=r.communication_id WHERE c.tenant_id=?',[$tenantId]);
        else $rows=fetch_all($pdo,'SELECT * FROM '.table($config,$name).' WHERE tenant_id=?',[$tenantId]);
        $allowed=backup_columns()[$name]??[];$rows=array_map(fn($r)=>array_intersect_key($r,array_flip($allowed)),$rows);
        $tables[$name]=$rows;$counts[$name]=count($rows);
    }
    $identityIds=[];foreach(['memberships','people','students','guardians','assignments','lessons','grades','communications','colloqui_slots'] as $name)foreach($tables[$name]??[] as $r)foreach(['identity_id','teacher_id','author_id'] as $col)if(!empty($r[$col]))$identityIds[(int)$r[$col]]=true;
    $identities=[];foreach(array_keys($identityIds) as $id){$row=fetch_one($pdo,'SELECT id,email,name,status,is_demo,created_at,updated_at FROM '.table($config,'identities').' WHERE id=?',[$id]);if($row)$identities[]=$row;}
    $tables['identities']=$identities;$counts['identities']=count($identities);
    $files=collect_attachment_files($tables['module_attachments']??[]);$counts['attachments_files']=count($files);
    $payload=['app'=>'jisshi','scope'=>'tenant','version'=>JISSHI_VERSION,'created_at'=>now(),'tenant'=>['id'=>$tenantId,'name'=>$tenant['name'],'code'=>$tenant['code'],'type'=>$tenant['type'],'status'=>$tenant['status'],'is_demo'=>(int)$tenant['is_demo']],'counts'=>$counts,'tables'=>$tables,'attachments_files'=>$files];
    $payload['checksum']=backup_checksum($tables,$files);
    return $payload;
}
function tenant_backup_encrypt(array $payload,string $passphrase): array {
    if(strlen($passphrase)<12)throw new ValidationException('La passphrase di backup deve avere almeno 12 caratteri.');
    $salt=random_bytes(16);$iv=random_bytes(12);$key=hash_pbkdf2('sha256',$passphrase,$salt,600000,32,true);$tag='';
    $cipher=openssl_encrypt(json_encode($payload,JSON_UNESCAPED_UNICODE),'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag);
    if($cipher===false)throw new ValidationException('Cifratura backup non riuscita.');
    return ['app'=>'jisshi','scope'=>$payload['scope']??'tenant','encrypted'=>true,'version'=>JISSHI_VERSION,'created_at'=>now(),'tenant'=>$payload['tenant']??null,'tenants'=>$payload['tenants']??[],'counts'=>$payload['counts'],'checksum'=>$payload['checksum'],'kdf'=>'pbkdf2-sha256-600000','salt'=>base64_encode($salt),'iv'=>base64_encode($iv),'tag'=>base64_encode($tag),'ciphertext'=>base64_encode($cipher)];
}
function tenant_backup_decrypt(array $data,string $passphrase): array {
    if(empty($data['encrypted']))return $data;
    $iterations=preg_match('/-(\d+)$/',(string)($data['kdf']??''),$km)?max(100000,min(2000000,(int)$km[1])):210000;
    $key=hash_pbkdf2('sha256',$passphrase,base64_decode((string)$data['salt']),$iterations,32,true);
    $plain=openssl_decrypt(base64_decode((string)$data['ciphertext']),'aes-256-gcm',$key,OPENSSL_RAW_DATA,base64_decode((string)$data['iv']),base64_decode((string)$data['tag']));
    $payload=$plain===false?null:json_decode($plain,true); if(!is_array($payload))throw new ValidationException('Passphrase errata o backup cifrato non valido.'); return $payload;
}
function validate_tenant_backup(array $data): array {
    if(($data['app']??'')!=='jisshi'||($data['scope']??'')!=='tenant'||empty($data['tables'])||!is_array($data['tables']))throw new ValidationException('Backup tenant non valido.');
    $files=validate_attachment_files($data['attachments_files']??null,$data['tables']['module_attachments']??[]);
    $expected=isset($data['attachments_files'])?backup_checksum($data['tables'],$files):backup_checksum($data['tables']);
    if(!hash_equals((string)($data['checksum']??''),$expected))throw new ValidationException('Checksum backup tenant non valido.');
    $data['attachments_files']=$files;
    $allowed=backup_columns();$total=0;
    foreach($data['tables'] as $name=>$rows){if(!in_array($name,array_merge(tenant_backup_tables(),['identities']),true)||!is_array($rows))throw new ValidationException('Backup tenant non valido.');$total+=count($rows);if($total>100000)throw new ValidationException('Backup tenant troppo grande.');
      foreach($rows as $row){if(!is_array($row))throw new ValidationException('Backup tenant non valido.');foreach($row as $col=>$v)if(!in_array($col,$allowed[$name]??[],true)||!(is_scalar($v)||$v===null))throw new ValidationException('Backup tenant non valido.');}}
    return $data;
}
function restore_tenant_backup(PDO $pdo,array $config,array $data,int $targetTenantId,int $actorId): string {
    $data=validate_tenant_backup($data);$target=fetch_one($pdo,'SELECT * FROM '.table($config,'tenants').' WHERE id=?',[$targetTenantId]);if(!$target)throw new ValidationException('Scuola di destinazione non trovata.');
    $dir=JISSHI_ROOT.'/jisshi-storage/backup-rollback';if(!is_dir($dir))mkdir($dir,0770,true);@file_put_contents($dir.'/.htaccess',"Require all denied\nDeny from all\n");
    $rollbackFile=$dir.'/tenant-'.$targetTenantId.'-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json';
    backup_staging_write($config,$rollbackFile,tenant_backup_data($pdo,$config,$targetTenantId));
    $tables=$data['tables'];$maps=[];$attachmentFiles=[];foreach($data['attachments_files']??[] as $f)$attachmentFiles[$f['stored_name']]=$f;$pendingFiles=[];
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    try{$pdo->beginTransaction();
      // Identità: riuso per email, altrimenti account invitato senza password nota.
      foreach($tables['identities']??[] as $row){$existing=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$row['email']]);
        if($existing)$maps['identities'][(int)$row['id']]=(int)$existing['id'];
        else{execute_sql($pdo,'INSERT INTO '.table($config,'identities').' (email,password_hash,name,status,is_demo,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',[$row['email'],password_hash(bin2hex(random_bytes(24)),PASSWORD_DEFAULT),$row['name'],'invited',(int)($row['is_demo']??0),now(),now()]);$maps['identities'][(int)$row['id']]=(int)$pdo->lastInsertId();}}
      execute_sql($pdo,'DELETE FROM '.table($config,'api_tokens').' WHERE tenant_id=?',[$targetTenantId]);
      execute_sql($pdo,'DELETE FROM '.table($config,'webhook_subscriptions').' WHERE tenant_id=?',[$targetTenantId]);
      foreach(array_reverse(tenant_backup_tables()) as $name){
        if($name==='tenants')continue;
        if($name==='communication_reads')execute_sql($pdo,'DELETE r FROM '.table($config,'communication_reads').' r JOIN '.table($config,'communications').' c ON c.id=r.communication_id WHERE c.tenant_id=?',[$targetTenantId]);
        else execute_sql($pdo,'DELETE FROM '.table($config,$name).' WHERE tenant_id=?',[$targetTenantId]);
      }
      $columnTable=['campus_id'=>'campuses','academic_year_id'=>'academic_years','person_id'=>'people','coordinator_person_id'=>'people','class_id'=>'classes','previous_class_id'=>'classes','subject_id'=>'subjects','student_id'=>'students','guardian_id'=>'guardians','lesson_id'=>'lessons','period_id'=>'assessment_periods','report_card_id'=>'report_cards','communication_id'=>'communications','slot_id'=>'colloqui_slots','identity_id'=>'identities','teacher_id'=>'identities','author_id'=>'identities','approved_by'=>'identities','created_by'=>'identities','actor_id'=>'identities','record_id'=>'module_records','campus_id'=>'campuses','subject_id'=>'subjects','person_id'=>'people'];
      foreach(tenant_backup_tables() as $name){
        if($name==='tenants'){ $row=$tables['tenants'][0]??[]; execute_sql($pdo,'UPDATE '.table($config,'tenants').' SET name=?,type=?,status=?,is_demo=?,levels=?,campuses=?,updated_at=? WHERE id=?',[$row['name']??$target['name'],$row['type']??$target['type'],$row['status']??$target['status'],(int)($row['is_demo']??$target['is_demo']),$row['levels']??null,$row['campuses']??null,now(),$targetTenantId]); continue; }
        foreach($tables[$name]??[] as $row){
          $oldId=isset($row['id'])?(int)$row['id']:null;
          foreach($row as $col=>$value){if($col==='tenant_id')$row[$col]=$targetTenantId;elseif(isset($columnTable[$col])&&$value!==null&&(int)$value!==0)$row[$col]=$maps[$columnTable[$col]][(int)$value]??$value;}
          if($name==='entity_history'&&!empty($row['entity_id'])){/* entity_id generico: preservato */ }
          if($name==='module_attachments'&&!empty($row['stored_name'])){
            $oldStored=(string)$row['stored_name'];
            if(isset($attachmentFiles[$oldStored])||fetch_one($pdo,'SELECT id FROM '.table($config,'module_attachments').' WHERE stored_name=?',[$oldStored])){
              $newStored=bin2hex(random_bytes(16)).'.bin';$row['stored_name']=$newStored;
              if(isset($attachmentFiles[$oldStored]))$pendingFiles[]=[$newStored,(string)base64_decode($attachmentFiles[$oldStored]['content_base64'],true)];
            }
          }
          if($oldId!==null){$collision=fetch_one($pdo,'SELECT id FROM '.table($config,$name).' WHERE id=?',[$oldId]);if($collision)unset($row['id']);}
          $cols=array_keys($row);execute_sql($pdo,'INSERT INTO '.table($config,$name).' (`'.implode('`,`',$cols).'`) VALUES ('.implode(',',array_fill(0,count($cols),'?')).')',array_values($row));
          if($oldId!==null)$maps[$name][$oldId]=isset($row['id'])?$oldId:(int)$pdo->lastInsertId();
        }
      }
      foreach($pendingFiles as [$stored,$content])write_attachment_file($stored,$content);
      audit($pdo,$config,$targetTenantId,$actorId,'tenant_backup_restored','rollback:'.basename($rollbackFile));
      $pdo->commit();backup_run_record($pdo,$config,$targetTenantId,'tenant','restore',$data,$actorId,false);
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();foreach($pendingFiles as [$stored,$content])@unlink(module_attachment_dir().'/'.$stored);throw $e;}finally{$pdo->exec('SET FOREIGN_KEY_CHECKS=1');}
    create_schema($pdo,$config);backfill_registry($pdo,$config);
    return basename($rollbackFile);
}

function integration_definitions(): array {
    $base=['statale','paritaria','privata'];
    return [
      'sidi_ans'=>['name'=>'SIDI / Anagrafe Nazionale Studenti','purpose'=>'Flussi anagrafe studenti, iscrizioni e trasferimenti verso sistemi ministeriali.','school_types'=>['statale','paritaria'],'fields'=>['endpoint'=>'Endpoint','client_id'=>'Client ID','client_secret'=>'Client secret','school_code'=>'Codice meccanografico'],'checklist'=>['Accreditamento/abilitazione ente','Credenziali ambiente test','Validazione tracciati ufficiali','Referente privacy e sicurezza','Procedura fallback manuale'],'fallback'=>'Export CSV/XML e caricamento manuale','sample'=>['school_code'=>'RMIC000001','student_ref'=>'STU-001','operation'=>'enrollment']],
      'identity_gateway'=>['name'=>'Gateway Identità SPID / CIE / eIDAS','purpose'=>'Accesso federato tramite gateway identità e provider accreditati.','school_types'=>$base,'fields'=>['issuer'=>'Issuer','client_id'=>'Client ID','client_secret'=>'Client secret','redirect_uri'=>'Redirect URI'],'checklist'=>['Registrazione servizio','Metadata e certificati','Verifica SPID/CIE/eIDAS','Test attributi minimi','Informativa e registro trattamenti'],'fallback'=>'Account locale con invito monouso','sample'=>['subject_ref'=>'USER-001','assurance'=>'substantial']],
      'pago_in_rete_pagopa'=>['name'=>'Pago in Rete / pagoPA','purpose'=>'Avvisi di pagamento, riconciliazione e ricevute.','school_types'=>$base,'fields'=>['endpoint'=>'Endpoint','creditor_code'=>'Codice ente creditore','api_key'=>'API key','iban'=>'IBAN'],'checklist'=>['Adesione ente creditore','Configurazione tassonomie','Test avvisi e ricevute','Riconciliazione contabile','Procedura rimborsi'],'fallback'=>'Export avvisi e riconciliazione manuale','sample'=>['amount_cents'=>1000,'reason'=>'Quota','payer_ref'=>'STU-001']],
      'pec'=>['name'=>'PEC','purpose'=>'Invio e ricezione posta elettronica certificata con ricevute.','school_types'=>$base,'fields'=>['host'=>'Host PEC','username'=>'Utente PEC','password'=>'Password PEC','address'=>'Indirizzo PEC'],'checklist'=>['Casella PEC attiva','Credenziali e limiti invio','Conservazione ricevute','Protocollo collegato','Procedura emergenza'],'fallback'=>'Export messaggio e invio manuale da casella PEC','sample'=>['to'=>'destinatario@pec.example','subject'=>'Comunicazione','body'=>'Testo']],
      'firma'=>['name'=>'Firma elettronica','purpose'=>'Firma documenti e verbali tramite fornitore qualificato o firma locale.','school_types'=>$base,'fields'=>['endpoint'=>'Endpoint','client_id'=>'Client ID','client_secret'=>'Client secret'],'checklist'=>['Contratto fornitore','Identificazione firmatari','Test firma e verifica','Conservazione evidenze','Procedura revoca'],'fallback'=>'Firma autografa digitalizzata e caricamento documento','sample'=>['document_ref'=>'DOC-001','signer_ref'=>'USER-001']],
      'conservazione'=>['name'=>'Conservazione digitale','purpose'=>'Versamento pacchetti documentali a conservatore accreditato.','school_types'=>$base,'fields'=>['endpoint'=>'Endpoint','client_id'=>'Client ID','client_secret'=>'Client secret'],'checklist'=>['Contratto conservatore','Manuale conservazione','Classi documentali e retention','Test pacchetti versamento','Procedura esibizione'],'fallback'=>'Export pacchetto documentale con manifest e checksum','sample'=>['document_ref'=>'DOC-001','retention_years'=>10]],
      'sdi'=>['name'=>'Sistema di Interscambio (SdI)','purpose'=>'Fatturazione elettronica attiva/passiva e notifiche SdI.','school_types'=>['paritaria','privata'],'fields'=>['endpoint'=>'Endpoint','vat'=>'Partita IVA','api_key'=>'API key','recipient_code'=>'Codice destinatario'],'checklist'=>['Canale accreditato o intermediario','Validazione FatturaPA','Test notifiche','Conservazione fatture','Procedura scarti'],'fallback'=>'Export XML FatturaPA e invio manuale/intermediario','sample'=>['invoice_ref'=>'FT-001','amount_cents'=>10000,'vat'=>'01234567890']],
      'anpr_pdnd'=>['name'=>'ANPR / PDND','purpose'=>'Verifiche anagrafiche e servizi interoperabilità tramite PDND.','school_types'=>['statale','paritaria'],'fields'=>['endpoint'=>'Endpoint PDND','client_id'=>'Client ID','key_id'=>'Key ID','private_key'=>'Chiave privata'],'checklist'=>['Adesione PDND','Finalità e base giuridica','Chiavi e voucher','Test e-service','DPIA e minimizzazione'],'fallback'=>'Verifica documentale manuale','sample'=>['fiscal_code_hash'=>'hash','purpose'=>'enrollment']],
      'google_workspace'=>['name'=>'Google Workspace','purpose'=>'Provisioning account, gruppi e classi.','school_types'=>$base,'fields'=>['domain'=>'Dominio','client_id'=>'Client ID','client_secret'=>'Client secret','admin_email'=>'Admin delegato'],'checklist'=>['Console admin','OAuth e scope minimi','Test provisioning','Policy account minori','Procedura disattivazione'],'fallback'=>'Export CSV utenti/gruppi','sample'=>['email'=>'utente@scuola.example','group'=>'classe-1a']],
      'microsoft_365'=>['name'=>'Microsoft 365','purpose'=>'Provisioning account, gruppi e team classe.','school_types'=>$base,'fields'=>['tenant_id'=>'Tenant ID','client_id'=>'Client ID','client_secret'=>'Client secret'],'checklist'=>['App registration','Consenso admin','Scope minimi','Test provisioning','Procedura disattivazione'],'fallback'=>'Export CSV utenti/gruppi','sample'=>['email'=>'utente@scuola.example','group'=>'classe-1a']],
      'moodle'=>['name'=>'Moodle','purpose'=>'Sincronizzazione corsi, iscrizioni e ruoli didattici.','school_types'=>$base,'fields'=>['endpoint'=>'Endpoint Moodle','token'=>'Token web service'],'checklist'=>['Web service abilitato','Token con capability minime','Test corsi/iscrizioni','Mapping ruoli','Procedura disallineamento'],'fallback'=>'Export CSV corsi e iscrizioni','sample'=>['course_ref'=>'CORSO-001','user_ref'=>'USER-001','role'=>'student']],
    ];
}
function integration_crypt_key(array $config): string { return hash('sha256',(string)($config['app_key']??'jisshi'),true); }
function integration_config(PDO $pdo,array $config,string $code): array {
    $raw=setting($pdo,$config,'integration_config_'.$code);if(!$raw)return ['environment'=>'mock','school_types'=>integration_definitions()[$code]['school_types']??[],'fields'=>[],'checklist'=>[]];
    $data=json_decode($raw,true);if(!is_array($data)||empty($data['ciphertext']))return ['environment'=>'mock','fields'=>[],'checklist'=>[]];
    $plain=openssl_decrypt(base64_decode((string)$data['ciphertext']),'aes-256-gcm',integration_crypt_key($config),OPENSSL_RAW_DATA,base64_decode((string)$data['iv']),base64_decode((string)$data['tag']));
    $cfg=$plain===false?null:json_decode($plain,true);return is_array($cfg)?$cfg:['environment'=>'mock','fields'=>[],'checklist'=>[]];
}
function integration_save_config(PDO $pdo,array $config,string $code,array $cfg): void {
    $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt(json_encode($cfg,JSON_UNESCAPED_UNICODE),'aes-256-gcm',integration_crypt_key($config),OPENSSL_RAW_DATA,$iv,$tag);
    if($cipher===false)throw new ValidationException('Cifratura configurazione integrazione non riuscita.');
    setting($pdo,$config,'integration_config_'.$code,json_encode(['iv'=>base64_encode($iv),'tag'=>base64_encode($tag),'ciphertext'=>base64_encode($cipher)]));
}
function integration_status(array $cfg,array $def): string {
    $complete=count(array_filter((array)($cfg['checklist']??[])))>=count($def['checklist']);
    $configured=true;foreach($def['fields'] as $f=>$l)if(empty($cfg['fields'][$f]))$configured=false;
    if(($cfg['environment']??'mock')==='mock')return 'Mock disponibile · non attivo esternamente';
    if(!$complete)return 'In attesa accreditamento/documenti';
    if(!$configured)return 'Checklist completa · credenziali mancanti';
    if(($cfg['environment']??'')==='sandbox')return 'Sandbox configurata · verifica esterna richiesta';
    return 'Pronto per verifica finale · attivazione subordinata a evidenze esterne';
}
function integration_validate_payload(string $code,array $payload): array {
    $defs=integration_definitions();if(!isset($defs[$code]))return ['integrazione sconosciuta'];$errors=[];
    foreach($defs[$code]['sample'] as $k=>$v)if(!array_key_exists($k,$payload)||$payload[$k]===''||$payload[$k]===null)$errors[]='campo obbligatorio '.$k;
    if(isset($payload['amount_cents'])&&(!is_int($payload['amount_cents'])||$payload['amount_cents']<=0))$errors[]='amount_cents deve essere intero positivo';
    if(isset($payload['email'])&&!filter_var($payload['email'],FILTER_VALIDATE_EMAIL))$errors[]='email non valida';
    return $errors;
}
function integration_queue(PDO $pdo,array $config,string $code,?int $tenantId,string $operation,array $payload): int {
    $errors=integration_validate_payload($code,$payload);if($errors)throw new ValidationException(implode('; ',$errors));
    $safe=['integration'=>$code,'tenant_id'=>$tenantId,'operation'=>$operation,'payload_hash'=>hash('sha256',json_encode($payload,JSON_UNESCAPED_UNICODE)),'payload_encrypted'=>secret_encrypt($config,json_encode($payload,JSON_UNESCAPED_UNICODE)),'mode'=>'mock','attempt'=>0];
    execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',['integration_delivery',json_encode($safe),now(),'pending',now()]);
    return (int)$pdo->lastInsertId();
}
function integration_process_delivery(PDO $pdo,array $config,array $payload): void {
    $code=(string)($payload['integration']??'');$cfg=integration_config($pdo,$config,$code);$def=integration_definitions()[$code]??null;if(!$def)throw new ValidationException('Adapter integrazione sconosciuto.');
    if(!empty($payload['payload_encrypted'])){
        $plain=secret_decrypt($config,(string)$payload['payload_encrypted']);$inner=$plain===null?null:json_decode($plain,true);
        if(!is_array($inner)||integration_validate_payload($code,$inner))throw new ValidationException('Tracciato integrazione in coda non valido.');
    }
    if(($cfg['environment']??'mock')!=='mock'&&str_contains(integration_status($cfg,$def),'attesa'))throw new ValidationException('Integrazione non attiva: requisiti esterni incompleti.');
    audit($pdo,$config,isset($payload['tenant_id'])?(int)$payload['tenant_id']:null,null,'integration_mock_processed',$code.':'.($payload['operation']??''));
}
function platform_backup_data(PDO $pdo,array $config): array {
    $tables=[];$counts=[];foreach(backup_tables() as $name){$rows=fetch_all($pdo,'SELECT * FROM '.table($config,$name));$allowed=backup_columns()[$name]??[];$tables[$name]=array_map(fn($r)=>array_intersect_key($r,array_flip($allowed)),$rows);$counts[$name]=count($rows);}
    $tenants=[];foreach($tables['tenants']??[] as $t)$tenants[]=['id'=>(int)$t['id'],'code'=>$t['code'],'name'=>$t['name'],'type'=>$t['type'],'status'=>$t['status'],'is_demo'=>(int)$t['is_demo']];
    $files=collect_attachment_files($tables['module_attachments']??[]);$counts['attachments_files']=count($files);
    $payload=['app'=>'jisshi','scope'=>'platform','version'=>JISSHI_VERSION,'created_at'=>now(),'tenants'=>$tenants,'counts'=>$counts,'tables'=>$tables,'attachments_files'=>$files];
    $payload['checksum']=backup_checksum($tables,$files);return $payload;
}
function validate_platform_backup(array $data): array {
    if(($data['app']??'')!=='jisshi'||empty($data['tables'])||!is_array($data['tables']))throw new ValidationException('Archivio unico non valido.');
    $files=validate_attachment_files($data['attachments_files']??null,$data['tables']['module_attachments']??[]);
    if(isset($data['checksum'])){
        $expected=isset($data['attachments_files'])?backup_checksum($data['tables'],$files):backup_checksum($data['tables']);
        if(!hash_equals((string)$data['checksum'],$expected))throw new ValidationException('Checksum archivio unico non valido.');
    }
    $data['attachments_files']=$files;
    $allowed=backup_columns();$total=0;
    foreach($data['tables'] as $name=>$rows){
        if(!isset($allowed[$name])||!is_array($rows))throw new ValidationException('Archivio unico non valido.');
        $total+=count($rows);if($total>100000)throw new ValidationException('Archivio unico troppo grande.');
        foreach($rows as $row){if(!is_array($row))throw new ValidationException('Archivio unico non valido.');foreach($row as $col=>$v)if(!in_array($col,$allowed[$name],true)||!(is_scalar($v)||$v===null))throw new ValidationException('Archivio unico non valido.');}
    }
    if(empty($data['tenants'])&&!empty($data['tables']['tenants'])){$data['tenants']=array_map(fn($t)=>['id'=>(int)$t['id'],'code'=>$t['code'],'name'=>$t['name'],'type'=>$t['type'],'status'=>$t['status'],'is_demo'=>(int)($t['is_demo']??0)],$data['tables']['tenants']);}
    return $data;
}
function tenant_payload_from_platform(array $platform,string $code): array {
    $platform=validate_platform_backup($platform);$tenant=null;foreach($platform['tables']['tenants']??[] as $t)if(strtoupper((string)$t['code'])===strtoupper($code))$tenant=$t;
    if(!$tenant)throw new ValidationException('Codice meccanografico '.$code.' non presente nell’archivio unico.');
    $sourceId=(int)$tenant['id'];$tables=[];$counts=[];
    foreach(tenant_backup_tables() as $name){
        if($name==='tenants')$rows=[$tenant];
        elseif($name==='communication_reads'){ $ids=array_map(fn($c)=>(int)$c['id'],array_filter($platform['tables']['communications']??[],fn($c)=>(int)($c['tenant_id']??0)===$sourceId));$rows=array_values(array_filter($platform['tables']['communication_reads']??[],fn($r)=>in_array((int)$r['communication_id'],$ids,true))); }
        else $rows=array_values(array_filter($platform['tables'][$name]??[],fn($r)=>(int)($r['tenant_id']??0)===$sourceId));
        $tables[$name]=$rows;$counts[$name]=count($rows);
    }
    $identityIds=[];foreach($tables as $rows)foreach($rows as $r)foreach(['identity_id','teacher_id','author_id','approved_by','created_by','actor_id'] as $col)if(!empty($r[$col]))$identityIds[(int)$r[$col]]=true;
    $tables['identities']=array_values(array_filter($platform['tables']['identities']??[],fn($i)=>isset($identityIds[(int)$i['id']])));foreach($tables['identities'] as &$i)unset($i['password_hash']);unset($i);
    $counts['identities']=count($tables['identities']);
    $storedNames=array_map(fn($r)=>(string)$r['stored_name'],$tables['module_attachments']??[]);
    $files=array_values(array_filter($platform['attachments_files']??[],fn($f)=>in_array((string)($f['stored_name']??''),$storedNames,true)));
    $counts['attachments_files']=count($files);
    $payload=['app'=>'jisshi','scope'=>'tenant','version'=>$platform['version']??JISSHI_VERSION,'created_at'=>$platform['created_at']??now(),'tenant'=>['id'=>$sourceId,'name'=>$tenant['name'],'code'=>$tenant['code'],'type'=>$tenant['type'],'status'=>$tenant['status'],'is_demo'=>(int)$tenant['is_demo']],'counts'=>$counts,'tables'=>$tables,'attachments_files'=>$files];
    $payload['checksum']=backup_checksum($tables,$files);return $payload;
}
function restore_platform_tenant_by_code(PDO $pdo,array $config,array $platform,string $code,int $actorId): array {
    $payload=tenant_payload_from_platform($platform,$code);
    $target=fetch_one($pdo,'SELECT * FROM '.table($config,'tenants').' WHERE UPPER(code)=?', [strtoupper($code)]);
    if(!$target){execute_sql($pdo,'INSERT INTO '.table($config,'tenants').' (code,name,type,status,is_demo,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',[$code,$payload['tenant']['name'],$payload['tenant']['type'],$payload['tenant']['status'],(int)$payload['tenant']['is_demo'],now(),now()]);$targetId=(int)$pdo->lastInsertId();}
    else $targetId=(int)$target['id'];
    $rollback=restore_tenant_backup($pdo,$config,$payload,$targetId,$actorId);
    audit($pdo,$config,$targetId,$actorId,'platform_tenant_restored_by_code',$code);
    return ['tenant_id'=>$targetId,'rollback'=>$rollback];
}


function restore_backup(PDO $pdo,array $config,array $data): void {
    $files=[];if(isset($data['tables'])&&is_array($data['tables'])){$data=validate_platform_backup($data);$files=$data['attachments_files']??[];$tables=$data['tables'];}else $tables=$data;
    $allowed=backup_columns(); $total=0;
    foreach($tables as $name=>$rows){
        if(!isset($allowed[$name])||!is_array($rows)) throw new ValidationException('Backup non valido.');
        $total+=count($rows); if($total>100000) throw new ValidationException('Backup troppo grande.');
        foreach($rows as $row){
            if(!is_array($row)||!$row) throw new ValidationException('Backup non valido.');
            foreach($row as $col=>$value){
                if(!in_array($col,$allowed[$name],true)||!(is_scalar($value)||$value===null)) throw new ValidationException('Backup non valido.');
            }
        }
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    try{
        $pdo->beginTransaction();
        foreach(['api_tokens','webhook_subscriptions','identity_sessions','identity_recovery_codes','push_subscriptions'] as $extra)try{$pdo->exec('DELETE FROM '.table($config,$extra));}catch(Throwable){}
        foreach(array_reverse(backup_tables()) as $name) $pdo->exec('DELETE FROM '.table($config,$name));
        foreach(backup_tables() as $name){
            foreach((array)($tables[$name]??[]) as $row){
                $cols=array_keys($row);
                $sql='INSERT INTO '.table($config,$name).' (`'.implode('`,`',$cols).'`) VALUES ('.implode(',',array_fill(0,count($cols),'?')).')';
                execute_sql($pdo,$sql,array_values($row));
            }
        }
        $pdo->commit();
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        throw $e;
    }finally{$pdo->exec('SET FOREIGN_KEY_CHECKS=1');}
    foreach($files as $file)write_attachment_file((string)$file['stored_name'],(string)base64_decode($file['content_base64'],true));
}

ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
ini_set('session.cookie_httponly','1');
session_start([
    'cookie_httponly'=>true,
    'cookie_samesite'=>'Lax',
    'cookie_secure'=>is_https(),
    'use_strict_mode'=>true,
    'use_only_cookies'=>true,
]);
security_headers();
if(!empty($_SESSION['identity_id'])){
    $nowTs=time();
    if((isset($_SESSION['last_activity']) && $nowTs-(int)$_SESSION['last_activity']>1800)
        || (isset($_SESSION['authenticated_at']) && $nowTs-(int)$_SESSION['authenticated_at']>43200)){
        $_SESSION=[]; session_destroy(); session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','cookie_secure'=>is_https(),'use_strict_mode'=>true,'use_only_cookies'=>true]);
        flash('Sessione scaduta. Accedi di nuovo.','error');
    } else {
        $_SESSION['last_activity']=$nowTs;
        if(empty($_SESSION['authenticated_at']))$_SESSION['authenticated_at']=$nowTs;
    }
}


function pwa_png(int $size,bool $maskable): string {
    $raw='';$pad=(int)($size*($maskable?0.2:0.1));
    for($y=0;$y<$size;$y++){$raw.="\0";for($x=0;$x<$size;$x++){
        $inSquare=$x>=$pad&&$x<$size-$pad&&$y>=$pad&&$y<$size-$pad;
        $u=$x/$size;$v=$y/$size;
        $isJ=($u>=0.58&&$u<=0.72&&$v>=0.28&&$v<=0.68)||($u>=0.36&&$u<=0.72&&$v>=0.62&&$v<=0.76)||($u>=0.36&&$u<=0.5&&$v>=0.5&&$v<=0.76);
        $raw.=$isJ?"\xff\xff\xff":($inSquare?"\x25\x63\xeb":"\x10\x1c\x2e");
    }}
    $chunk=function(string $type,string $data): string { return pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data)); };
    return "\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',$size,$size,8,2,0,0,0)).$chunk('IDAT',gzcompress($raw,9)).$chunk('IEND','');
}
$route=(string)($_GET['route']??'');
if($route==='manifest'){
    header('Content-Type: application/manifest+json; charset=utf-8');header('Cache-Control: public, max-age=3600');
    echo json_encode(['name'=>'Jisshi','short_name'=>'Jisshi','description'=>'Registro elettronico e servizi scolastici multi-scuola','id'=>'./?page=dashboard','start_url'=>'./?page=dashboard','scope'=>'./','display'=>'standalone','orientation'=>'any','background_color'=>'#f3f5f8','theme_color'=>'#101c2e','lang'=>'it','icons'=>[
      ['src'=>'?route=pwa_icon&size=192','sizes'=>'192x192','type'=>'image/png','purpose'=>'any'],
      ['src'=>'?route=pwa_icon&size=512','sizes'=>'512x512','type'=>'image/png','purpose'=>'any'],
      ['src'=>'?route=pwa_icon&size=512&maskable=1','sizes'=>'512x512','type'=>'image/png','purpose'=>'maskable'],
      ['src'=>'public/assets/icons/icon.svg','sizes'=>'any','type'=>'image/svg+xml','purpose'=>'any'],
    ],'shortcuts'=>[
      ['name'=>'Oggi','url'=>'./?page=dashboard','icons'=>[['src'=>'?route=pwa_icon&size=192','sizes'=>'192x192']]],
      ['name'=>'Gestioni','url'=>'./?page=modules','icons'=>[['src'=>'?route=pwa_icon&size=192','sizes'=>'192x192']]],
      ['name'=>'Sicurezza','url'=>'./?page=security','icons'=>[['src'=>'?route=pwa_icon&size=192','sizes'=>'192x192']]],
    ]],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}
if($route==='pwa_icon'){
    $size=in_array((int)($_GET['size']??192),[180,192,512],true)?(int)$_GET['size']:192;$maskable=!empty($_GET['maskable']);
    header('Content-Type: image/png');header('Cache-Control: public, max-age=604800, immutable');echo pwa_png($size,$maskable);exit;
}
if($route==='offline'){
    header('Content-Type: text/html; charset=utf-8');header('Cache-Control: public, max-age=3600');
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline · Jisshi</title><link href="public/assets/css/jisshi.css?v='.JISSHI_VERSION.'" rel="stylesheet"></head><body><main class="install-wrap" id="contenuto"><section class="card panel"><div class="brand"><span class="mark" aria-hidden="true">J</span><span>Jisshi</span></div><h1>Sei offline</h1><p class="lead">Per proteggere i dati scolastici, Jisshi non memorizza pagine autenticate nella cache. Controlla la connessione e riprova.</p><p><a class="btn primary" href="?page=dashboard">Riprova</a></p></section></main></body></html>';exit;
}
if($route==='sw.js'){
    header('Content-Type: application/javascript; charset=utf-8');header('Cache-Control: no-cache');header('Service-Worker-Allowed: ./');
    $assets=['?route=offline','public/assets/css/jisshi.css?v='.JISSHI_VERSION,'public/assets/js/jisshi.js?v='.JISSHI_VERSION,'public/assets/vendor/bootstrap/css/bootstrap.min.css?v='.JISSHI_VERSION,'public/assets/vendor/bootstrap/js/bootstrap.bundle.min.js?v='.JISSHI_VERSION,'public/assets/vendor/bootstrap-icons/bootstrap-icons.svg?v='.JISSHI_VERSION,'public/assets/icons/icon.svg'];
    echo 'const VERSION='.json_encode(JISSHI_VERSION).';const CACHE="jisshi-static-"+VERSION;const ASSETS='.json_encode($assets).';'
      .'self.addEventListener("install",e=>{e.waitUntil(caches.open(CACHE).then(c=>c.addAll(ASSETS)).then(()=>self.skipWaiting()))});'
      .'self.addEventListener("activate",e=>{e.waitUntil(caches.keys().then(keys=>Promise.all(keys.filter(k=>k.startsWith("jisshi-static-")&&k!==CACHE).map(k=>caches.delete(k)))).then(()=>self.clients.claim()))});'
      .'self.addEventListener("message",e=>{if(e.data&&e.data.type==="SKIP_WAITING")self.skipWaiting()});'
      .'self.addEventListener("fetch",e=>{const req=e.request;if(req.method!=="GET")return;const url=new URL(req.url);if(url.origin!==self.location.origin)return;'
      .'if(req.mode==="navigate"){e.respondWith(fetch(req).catch(()=>caches.match("?route=offline")));return;}'
      .'const isStatic=url.pathname.includes("/public/assets/")||url.searchParams.get("route")==="offline";if(!isStatic)return;'
      .'e.respondWith(caches.match(req).then(hit=>hit||fetch(req).then(res=>{if(res.ok){const copy=res.clone();caches.open(CACHE).then(c=>c.put(req,copy));}return res;})))});'
      .'self.addEventListener("push",e=>{let title="Jisshi";let body="Hai un aggiornamento da verificare.";try{const data=e.data?e.data.json():{};if(data.title)title=String(data.title).slice(0,80);if(data.body)body=String(data.body).slice(0,160);}catch(_){}e.waitUntil(self.registration.showNotification(title,{body,icon:"?route=pwa_icon&size=192",badge:"?route=pwa_icon&size=192",data:{url:"?page=dashboard"}}))});'
      .'self.addEventListener("notificationclick",e=>{e.notification.close();e.waitUntil(clients.matchAll({type:"window",includeUncontrolled:true}).then(list=>{for(const c of list){if("focus" in c)return c.focus();}return clients.openWindow("?page=dashboard");}))});';
    exit;
}

$config=config();
if(!$config){
    if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='install') handle_install();
    installer_page(); exit;
}

try{$pdo=db($config);}catch(Throwable $e){
    http_response_code(503);
    layout('Database non raggiungibile','<div class="install-wrap"><section class="card panel"><h2>Database non raggiungibile</h2><p class="lead">Controlla i dati MySQL nel pannello del tuo hosting e riprova.</p></section></div>');
    exit;
}
create_schema($pdo,$config);

if(in_array($route,['webauthn_register_options','webauthn_register_verify','webauthn_login_options','webauthn_login_verify','push_subscribe'],true)){
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');
    try{
        if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')throw new ValidationException('Metodo non consentito.');
        if(!hash_equals(csrf_token(),(string)($_SERVER['HTTP_X_CSRF_TOKEN']??''))){http_response_code(419);echo json_encode(['ok'=>false,'error'=>'Sessione scaduta.']);exit;}
        $input=json_decode((string)file_get_contents('php://input'),true);if(!is_array($input))$input=[];
        if(impersonation_state()&&in_array($route,['webauthn_register_options','webauthn_register_verify','push_subscribe'],true))throw new ValidationException('Operazione account bloccata durante l’impersonificazione.');
        if($route==='webauthn_register_options'){
            if(empty($_SESSION['identity_id'])){http_response_code(401);echo json_encode(['ok'=>false,'error'=>'Accesso richiesto.']);exit;}
            $identity=fetch_one($pdo,'SELECT id,email,name,status FROM '.table($config,'identities').' WHERE id=?',[(int)$_SESSION['identity_id']]);if(!$identity)throw new ValidationException('Account non trovato.');
            $existing=fetch_all($pdo,'SELECT credential_id,user_handle FROM '.table($config,'webauthn_credentials').' WHERE identity_id=? AND revoked_at IS NULL',[(int)$identity['id']]);
            $handle=$existing[0]['user_handle']??b64url_encode(random_bytes(32));$_SESSION['webauthn_user_handle']=$handle;
            $challenge=b64url_encode(random_bytes(32));$_SESSION['webauthn_challenge']=$challenge;$_SESSION['webauthn_challenge_at']=time();
            echo json_encode(['ok'=>true,'challenge'=>$challenge,'rp'=>['name'=>'Jisshi','id'=>request_rp_id()],'user'=>['id'=>$handle,'name'=>$identity['email'],'displayName'=>$identity['name']],'pubKeyCredParams'=>[['type'=>'public-key','alg'=>-7],['type'=>'public-key','alg'=>-257]],'timeout'=>120000,'attestation'=>'none','authenticatorSelection'=>['residentKey'=>'preferred','requireResidentKey'=>false,'userVerification'=>'preferred'],'excludeCredentials'=>array_map(fn($r)=>['type'=>'public-key','id'=>$r['credential_id']],$existing)]);exit;
        }
        if($route==='webauthn_register_verify'){
            if(empty($_SESSION['identity_id'])||empty($_SESSION['webauthn_challenge'])||time()-(int)($_SESSION['webauthn_challenge_at']??0)>300)throw new ValidationException('Registrazione passkey scaduta.');
            $clientData=b64url_decode((string)($input['clientDataJSON']??''));webauthn_verify_client_data($clientData,'webauthn.create',(string)$_SESSION['webauthn_challenge']);
            $attestation=cbor_decode(b64url_decode((string)($input['attestationObject']??'')));
            if(!is_array($attestation)||($attestation['fmt']??'')!=='none'||empty($attestation['authData']))throw new ValidationException('Attestazione passkey non supportata.');
            $parsed=webauthn_parse_auth_data((string)$attestation['authData']);if(empty($parsed['credential_id'])||empty($parsed['public_key_pem']))throw new ValidationException('Credenziale passkey incompleta.');
            $credentialId=b64url_encode((string)$parsed['credential_id']);
            execute_sql($pdo,'INSERT INTO '.table($config,'webauthn_credentials').' (identity_id,credential_id,user_handle,public_key_pem,algorithm,sign_count,device_label,created_at) VALUES (?,?,?,?,?,?,?,?)',[(int)$_SESSION['identity_id'],$credentialId,(string)($_SESSION['webauthn_user_handle']??b64url_encode(random_bytes(32))),$parsed['public_key_pem'],$parsed['algorithm'],$parsed['sign_count'],mb_substr(trim((string)($input['label']??'Passkey'))?:'Passkey',0,120),now()]);
            unset($_SESSION['webauthn_challenge'],$_SESSION['webauthn_challenge_at'],$_SESSION['webauthn_user_handle']);
            audit($pdo,$config,null,(int)$_SESSION['identity_id'],'passkey_registered','');echo json_encode(['ok'=>true]);exit;
        }
        if($route==='webauthn_login_options'){
            $challenge=b64url_encode(random_bytes(32));$_SESSION['webauthn_challenge']=$challenge;$_SESSION['webauthn_challenge_at']=time();
            echo json_encode(['ok'=>true,'challenge'=>$challenge,'rpId'=>request_rp_id(),'timeout'=>120000,'userVerification'=>'preferred','allowCredentials'=>[]]);exit;
        }
        if($route==='webauthn_login_verify'){
            if(empty($_SESSION['webauthn_challenge'])||time()-(int)($_SESSION['webauthn_challenge_at']??0)>300)throw new ValidationException('Accesso passkey scaduto.');
            $credentialId=(string)($input['credentialId']??'');
            $credential=fetch_one($pdo,'SELECT * FROM '.table($config,'webauthn_credentials').' WHERE credential_id=? AND revoked_at IS NULL',[$credentialId]);
            if(!$credential)throw new ValidationException('Passkey non riconosciuta.');
            $clientData=b64url_decode((string)($input['clientDataJSON']??''));webauthn_verify_client_data($clientData,'webauthn.get',(string)$_SESSION['webauthn_challenge']);
            $authData=b64url_decode((string)($input['authenticatorData']??''));$parsed=webauthn_parse_auth_data($authData);
            $signature=b64url_decode((string)($input['signature']??''));
            if(openssl_verify($authData.hash('sha256',$clientData,true),$signature,(string)$credential['public_key_pem'],OPENSSL_ALGO_SHA256)!==1)throw new ValidationException('Firma passkey non valida.');
            if((int)$parsed['sign_count']>0&&(int)$credential['sign_count']>0&&(int)$parsed['sign_count']<=(int)$credential['sign_count'])throw new ValidationException('Contatore passkey non valido.');
            $identity=fetch_one($pdo,'SELECT * FROM '.table($config,'identities').' WHERE id=? AND status=\'active\'',[(int)$credential['identity_id']]);if(!$identity)throw new ValidationException('Account non attivo.');
            execute_sql($pdo,'UPDATE '.table($config,'webauthn_credentials').' SET sign_count=?,last_used_at=? WHERE id=?',[(int)$parsed['sign_count'],now(),(int)$credential['id']]);
            unset($_SESSION['webauthn_challenge'],$_SESSION['webauthn_challenge_at']);
            session_regenerate_id(true);rotate_csrf();$_SESSION['identity_id']=(int)$identity['id'];$_SESSION['authenticated_at']=time();$_SESSION['last_activity']=time();$_SESSION['session_record_id']=identity_session_record($pdo,$config,(int)$identity['id']);
            unset($_SESSION['membership_id'],$_SESSION['platform_tenant_id'],$_SESSION['impersonation'],$_SESSION['superadmin_context']);$isSuper=is_superadmin($pdo,$config,(int)$identity['id']);$_SESSION['context_mode']=$isSuper?'platform':'tenant';
            audit($pdo,$config,null,(int)$identity['id'],'passkey_login','');echo json_encode(['ok'=>true,'redirect'=>$isSuper?'?page=platform':'?page=dashboard']);exit;
        }
        if($route==='push_subscribe'){
            if(empty($_SESSION['identity_id'])){http_response_code(401);echo json_encode(['ok'=>false,'error'=>'Accesso richiesto.']);exit;}
            $endpoint=trim((string)($input['endpoint']??''));$p256dh=trim((string)($input['p256dh']??''));$auth=trim((string)($input['auth']??''));
            if(!str_starts_with($endpoint,'https://')||strlen($endpoint)>2000||$p256dh===''||$auth==='')throw new ValidationException('Sottoscrizione push non valida.');
            execute_sql($pdo,'INSERT INTO '.table($config,'push_subscriptions').' (identity_id,endpoint_hash,endpoint,p256dh,auth,device_label,created_at,last_seen_at) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE identity_id=VALUES(identity_id),p256dh=VALUES(p256dh),auth=VALUES(auth),last_seen_at=VALUES(last_seen_at),revoked_at=NULL',[(int)$_SESSION['identity_id'],hash('sha256',$endpoint),$endpoint,mb_substr($p256dh,0,255),mb_substr($auth,0,255),mb_substr(trim((string)($input['label']??'Dispositivo'))?:'Dispositivo',0,120),now(),now()]);
            audit($pdo,$config,null,(int)$_SESSION['identity_id'],'push_subscribed','');echo json_encode(['ok'=>true]);exit;
        }
    }catch(ValidationException $e){http_response_code(422);echo json_encode(['ok'=>false,'error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);exit;}
    catch(Throwable $e){error_log('Jisshi identity route failed: '.get_class($e));http_response_code(500);echo json_encode(['ok'=>false,'error'=>'Operazione non riuscita.']);exit;}
}
if($route==='api_openapi'){
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: public, max-age=3600');
    echo json_encode(['openapi'=>'3.1.0','info'=>['title'=>'Jisshi API','version'=>'1.0.0','description'=>'API sola lettura vincolata al tenant del token.'],'servers'=>[['url'=>'./']],'paths'=>[
      '/?route=api_v1_modules'=>['get'=>['summary'=>'Elenca record gestionali','parameters'=>[['name'=>'route','in'=>'query','required'=>true,'schema'=>['const'=>'api_v1_modules']],['name'=>'module','in'=>'query','schema'=>['type'=>'string']],['name'=>'status','in'=>'query','schema'=>['type'=>'string']],['name'=>'record_type','in'=>'query','schema'=>['type'=>'string']],['name'=>'q','in'=>'query','schema'=>['type'=>'string']],['name'=>'page','in'=>'query','schema'=>['type'=>'integer','minimum'=>1]],['name'=>'per_page','in'=>'query','schema'=>['type'=>'integer','minimum'=>1,'maximum'=>100]]],'security'=>[['bearerAuth'=>['read']]],'responses'=>['200'=>['description'=>'Record e paginazione'],'401'=>['description'=>'Token assente, scaduto o revocato'],'403'=>['description'=>'Scope insufficiente'],'429'=>['description'=>'Limite richieste superato']]]],
      '/?route=api_v1_reports'=>['get'=>['summary'=>'Report aggregati per area e stato','parameters'=>[['name'=>'route','in'=>'query','required'=>true,'schema'=>['const'=>'api_v1_reports']]],'security'=>[['bearerAuth'=>['reports']]],'responses'=>['200'=>['description'=>'Aggregati'],'401'=>['description'=>'Token assente, scaduto o revocato'],'403'=>['description'=>'Scope insufficiente'],'429'=>['description'=>'Limite richieste superato']]]],
    ],'components'=>['securitySchemes'=>['bearerAuth'=>['type'=>'http','scheme'=>'bearer']]]],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);exit;
}
if(in_array($route,['api_modules','api_v1_modules','api_v1_reports'],true)){
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){header('Content-Type: application/json; charset=utf-8');http_response_code(405);header('Allow: GET');echo json_encode(['ok'=>false,'error'=>'method_not_allowed']);exit;}
    $token=api_authenticate($pdo,$config,$route==='api_v1_reports'?'reports':'read');$tenantId=(int)$token['tenant_id'];
    if($route==='api_v1_reports'){
        $rows=array_map(fn($r)=>['module'=>$r['module'],'status'=>$r['status'],'records'=>(int)$r['records'],'amount_cents'=>(int)$r['amount_cents'],'next_due'=>$r['next_due']],report_aggregates($pdo,$config,$tenantId));
        echo json_encode(['ok'=>true,'api_version'=>'v1','tenant_id'=>$tenantId,'aggregates'=>$rows],JSON_UNESCAPED_UNICODE);exit;
    }
    $page=max(1,(int)($_GET['page']??1));$perPage=max(1,min(100,(int)($_GET['per_page']??50)));$offset=($page-1)*$perPage;
    $where='tenant_id=?';$params=[$tenantId];$defs=module_definitions();
    if(isset($defs[(string)($_GET['module']??'')])){$where.=' AND module=?';$params[]=(string)$_GET['module'];}
    if(trim((string)($_GET['status']??''))!==''){$where.=' AND status=?';$params[]=mb_substr(trim((string)$_GET['status']),0,40);}
    if(trim((string)($_GET['record_type']??''))!==''){$where.=' AND record_type=?';$params[]=mb_substr(trim((string)$_GET['record_type']),0,80);}
    if(trim((string)($_GET['q']??''))!==''){$where.=' AND search_name LIKE ?';$params[]='%'.like_escape(normalize_search((string)$_GET['q'])).'%';}
    $total=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'module_records').' WHERE '.$where,$params)['c']??0);
    $rows=fetch_all($pdo,'SELECT id,module,record_type,title,status,visibility,due_date,amount_cents,quantity,unit,reference_code,created_at,updated_at FROM '.table($config,'module_records').' WHERE '.$where.' ORDER BY created_at DESC,id DESC LIMIT '.$perPage.' OFFSET '.$offset,$params);
    foreach($rows as &$r){$r['id']=(int)$r['id'];$r['amount_cents']=$r['amount_cents']===null?null:(int)$r['amount_cents'];}unset($r);
    echo json_encode(['ok'=>true,'api_version'=>'v1','tenant_id'=>$tenantId,'records'=>$rows,'pagination'=>['page'=>$page,'per_page'=>$perPage,'total'=>$total,'pages'=>max(1,(int)ceil($total/$perPage))]],JSON_UNESCAPED_UNICODE);exit;
}
if($route==='maintenance'){
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');header('Content-Type: application/json');echo json_encode(['ok'=>false,'error'=>'method_not_allowed']);exit;}
    $provided=(string)($_SERVER['HTTP_X_JISSHI_CRON']??'');
    $expected=(string)($config['cron_token']??'');
    if(strlen($expected)<32||!hash_equals($expected,$provided)){http_response_code(403);header('Content-Type: application/json');echo json_encode(['ok'=>false,'error'=>'forbidden']);exit;}
    $result=process_jobs($pdo,$config,50,20,true);
    header('Content-Type: application/json');echo json_encode(['ok'=>true]+$result);exit;
}

$demoEnabled=false;
try{
    $demoEnabled=setting($pdo,$config,'demo_enabled')==='1'
        && (int)$pdo->query('SELECT COUNT(*) FROM '.table($config,'tenants')." WHERE is_demo=1 AND status='active'")->fetchColumn()>0;
}catch(Throwable){}
if((string)($_GET['page']??'')==='reset'){
    if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='reset_password')handle_reset_password($pdo,$config);
    reset_password_page($pdo,$config);exit;
}
if((string)($_GET['page']??'')==='activate'){
    if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='activate_invite')handle_activation($pdo,$config);
    activation_page($pdo,$config);exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='login'){
    require_csrf();
    $email=strtolower(trim((string)($_POST['email']??'')));
    $password=(string)($_POST['password']??'');
    $identifierHash=hash('sha256',$email);
    $ipHash=hash('sha256',(string)($_SERVER['REMOTE_ADDR']??'unknown'));
    $since=date('Y-m-d H:i:s',time()-900);
    $byId=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'login_attempts').' WHERE identifier_hash=? AND success=0 AND attempted_at>=?',[$identifierHash,$since])['c']??0);
    $byIp=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'login_attempts').' WHERE ip_hash=? AND success=0 AND attempted_at>=?',[$ipHash,$since])['c']??0);
    if($byId>=8||$byIp>=30){
        http_response_code(429); header('Retry-After: 900');
        login_page('Troppi tentativi. Riprova tra 15 minuti.',$demoEnabled); exit;
    }
    $identity=filter_var($email,FILTER_VALIDATE_EMAIL) ? fetch_one($pdo,'SELECT * FROM '.table($config,'identities').' WHERE email=?',[$email]) : null;
    $hash=$identity ? (string)$identity['password_hash'] : '$2y$10$0j2TUCvQO3HOb9v/ELkt/esZHPRjlyoyfezPq2K8oii6IV9BngUim';
    $ok=$identity && (($identity['status']??'active')==='active') && strlen($password)<=200 && password_verify($password,$hash);
    if($ok){
        $mfa=mfa_secret($pdo,$config,(int)$identity['id']);
        if($mfa&&$mfa['enabled']){
            $counter=totp_verify_counter($mfa['secret'],(string)($_POST['mfa_code']??''));
            $totpOk=$counter!==null&&($mfa['last_counter']===null||$counter>$mfa['last_counter']);
            if($totpOk)execute_sql($pdo,'UPDATE '.table($config,'identity_mfa').' SET last_counter=?,updated_at=? WHERE identity_id=?',[$counter,now(),(int)$identity['id']]);
            elseif(!recovery_code_consume($pdo,$config,(int)$identity['id'],(string)($_POST['mfa_code']??''))){
                execute_sql($pdo,'INSERT INTO '.table($config,'login_attempts').' (identifier_hash,ip_hash,success,attempted_at) VALUES (?,?,0,?)',[$identifierHash,$ipHash,now()]);
                audit($pdo,$config,null,(int)$identity['id'],'login_mfa_failed','');
                login_page('Codice MFA mancante o non valido.',$demoEnabled);exit;
            }
        }
    }
    execute_sql($pdo,'INSERT INTO '.table($config,'login_attempts').' (identifier_hash,ip_hash,success,attempted_at) VALUES (?,?,?,?)',[$identifierHash,$ipHash,$ok?1:0,now()]);
    execute_sql($pdo,'DELETE FROM '.table($config,'login_attempts').' WHERE attempted_at<?',[date('Y-m-d H:i:s',time()-86400)]);
    if($ok){
        if(password_needs_rehash((string)$identity['password_hash'],PASSWORD_DEFAULT)){
            execute_sql($pdo,'UPDATE '.table($config,'identities').' SET password_hash=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),(int)$identity['id']]);
        }
        session_regenerate_id(true); rotate_csrf();
        $_SESSION['identity_id']=(int)$identity['id'];
        $_SESSION['authenticated_at']=time(); $_SESSION['last_activity']=time(); $_SESSION['session_record_id']=identity_session_record($pdo,$config,(int)$identity['id']);
        unset($_SESSION['membership_id'],$_SESSION['platform_tenant_id'],$_SESSION['impersonation'],$_SESSION['superadmin_context']);
        $superadmin=is_superadmin($pdo,$config,(int)$identity['id']);
        $_SESSION['context_mode']=$superadmin?'platform':'tenant';
        audit($pdo,$config,null,(int)$identity['id'],'login','');
        redirect($superadmin?'?page=platform':'?page=dashboard');
    }
    audit($pdo,$config,null,null,'login_failed','');
    login_page('Email o password non corrette.',$demoEnabled);exit;
}

$actorUser=current_user($pdo,$config);
if(!$actorUser){login_page('',$demoEnabled);exit;}
$actorSuperadmin=is_superadmin($pdo,$config,(int)$actorUser['id']);
if(impersonation_state()&&impersonation_expired()){end_impersonation($pdo,$config,'expired');flash('Impersonificazione scaduta e terminata automaticamente.','error');redirect('?page=platform&view=users');}
if(impersonation_state()){
    $imp=impersonation_state();
    if(!$actorSuperadmin||(int)$imp['actor_id']!==(int)$actorUser['id']){unset($_SESSION['impersonation']);flash('Sessione di impersonificazione non valida.','error');redirect('?page=platform');}
    $targetUser=fetch_one($pdo,'SELECT id,email,name,status FROM '.table($config,'identities').' WHERE id=? AND status=\'active\'',[(int)$imp['target_id']]);
    if(!$targetUser){end_impersonation($pdo,$config,'target_unavailable');flash('Utente impersonato non più disponibile.','error');redirect('?page=platform&view=users');}
    $user=$targetUser;
} else $user=$actorUser;
$superadmin=$actorSuperadmin;
$memberships=memberships($pdo,$config,(int)$user['id']);
$context=null;
if(impersonation_state()){foreach($memberships as $m)if((int)$m['id']===(int)impersonation_state()['membership_id'])$context=$m; if(!$context){end_impersonation($pdo,$config,'membership_unavailable');flash('Membership impersonata non più disponibile.','error');redirect('?page=platform&view=users');}}
elseif($actorSuperadmin&&($_SESSION['context_mode']??'')==='superadmin_tenant')$context=superadmin_tenant_context($pdo,$config,$actorUser,true);
if(!$context&&!impersonation_state())$context=current_context($memberships);
$page=(string)($_GET['page']??(($actorSuperadmin&&!impersonation_state())?'platform':'dashboard'));
$platformMode=$actorSuperadmin && !impersonation_state() && (($_SESSION['context_mode']??'')==='platform' || $page==='platform' || !$context);
if($page==='platform' && (!$actorSuperadmin || impersonation_state())){
    http_response_code(403);
    layout('Permesso negato','<div class="install-wrap"><section class="card panel"><h2>Area riservata al superadmin</h2><p class="lead">Solo il superadmin può gestire scuole, demo e piattaforma. Durante l’impersonificazione l’area piattaforma è bloccata.</p></section></div>',$user,$memberships,$context,false,false);
    exit;
}
if($platformMode && ($_SESSION['context_mode']??'')!=='superadmin_tenant') $_SESSION['context_mode']='platform';

opportunistic_maintenance($pdo,$config);

if($route==='reference_progress'){
    require_superadmin($pdo,$config,$user);
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf();
    $datasetCode=strtoupper(trim((string)($_POST['dataset_code']??'')));
    $mode=(string)($_POST['mode']??'');
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');
    try{
        $updateAll=reference_update_all_state($pdo,$config);
        if($mode==='all'||($updateAll['status']??'')==='running'){
            $state=reference_update_all_loop($pdo,$config,(int)$user['id'],12);
            $payload=reference_update_all_payload($state);
            $currentMeta=!empty($state['current'])?reference_meta((string)$state['current']):null;
            echo json_encode(['ok'=>true,'update_all'=>$payload,'current'=>($currentMeta?reference_progress_payload($currentMeta):null)],JSON_UNESCAPED_UNICODE);exit;
        }
        if(!isset(reference_catalog_definitions()[$datasetCode]))throw new ValidationException('Dataset non riconosciuto.');
        $meta=reference_process_loop($pdo,$config,$datasetCode,(int)$user['id'],12);
        if(($meta['phase']??'')==='ready'&&reference_update_mode($pdo,$config)==='auto')reference_apply_staged($pdo,$config,$datasetCode,(int)$user['id']);
        echo json_encode(reference_progress_payload($meta),JSON_UNESCAPED_UNICODE);exit;
    }catch(Throwable $e){http_response_code(422);echo json_encode(['ok'=>false,'error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);exit;}
}
if($route==='reference_export'){
    require_superadmin($pdo,$config,$user);
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf();
    [$where,$params,$filters]=reference_record_filters($_POST);
    $rows=fetch_all($pdo,'SELECT e.code,e.name,e.parent_code,e.entry_type,e.level_code,e.school_type,e.municipality,e.municipality_code,e.province,e.region,e.address,e.postal_code,e.study_track,e.is_primary_site,s.code source_code,s.version source_version,s.license,s.checksum FROM '.table($config,'reference_entries').' e JOIN '.table($config,'reference_sources').' s ON s.id=e.source_id WHERE '.implode(' AND ',$where).' ORDER BY e.code LIMIT 5000',$params);
    audit($pdo,$config,null,(int)$user['id'],'reference_exported',(string)count($rows));
    header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="jisshi-riferimenti-ministeriali.csv"');
    $out=fopen('php://output','w');
    fputcsv($out,['codice','denominazione','codice_istituto_principale','tipo_record','ordine','tipologia','comune','codice_comune','provincia','regione','indirizzo','cap','indirizzo_opzione','sede_principale','fonte','versione_fonte','licenza','checksum_fonte'],';');
    foreach($rows as $r)fputcsv($out,array_map('csv_safe',[$r['code'],$r['name'],$r['parent_code'],$r['entry_type'],$r['level_code'],$r['school_type'],$r['municipality'],$r['municipality_code'],$r['province'],$r['region'],$r['address'],$r['postal_code'],$r['study_track'],$r['is_primary_site'],$r['source_code'],$r['source_version'],$r['license'],$r['checksum']]),';');
    fclose($out);exit;
}
if($route==='tenant_backup_export'){
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf();$tenantId=(int)($_POST['tenant_id']??0);
    $allowed=$superadmin||($context&&(int)$context['tenant_id']===$tenantId&&$context['role']==='admin');
    if(!$allowed){http_response_code(403);exit('Backup tenant non autorizzato.');}
    $payload=tenant_backup_data($pdo,$config,$tenantId);$pass=(string)($_POST['passphrase']??'');
    if($pass!=='')$payload=tenant_backup_encrypt($payload,$pass);
    backup_run_record($pdo,$config,$tenantId,'tenant','export',tenant_backup_decrypt($payload,$pass),(int)$user['id'],$pass!=='');audit($pdo,$config,$tenantId,(int)$user['id'],'tenant_backup_exported',$pass!==''?'encrypted':'plain');
    header('Content-Type: application/json; charset=utf-8');header('Content-Disposition: attachment; filename="jisshi-tenant-'.$tenantId.'-backup-'.date('Ymd-His').'.json"');
    echo json_encode($payload,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);exit;
}
if($route==='backup'){
    require_superadmin($pdo,$config,$user);
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf();$payload=platform_backup_data($pdo,$config);$pass=(string)($_POST['passphrase']??'');if($pass!=='')$payload=tenant_backup_encrypt($payload,$pass);
    backup_run_record($pdo,$config,null,'platform','export',tenant_backup_decrypt($payload,$pass),(int)$user['id'],$pass!=='');audit($pdo,$config,null,(int)$user['id'],'platform_backup_downloaded',$pass!==''?'encrypted':'plain');
    header('Content-Type: application/json; charset=utf-8');header('Content-Disposition: attachment; filename="jisshi-platform-backup-'.date('Ymd-His').'.json"');
    echo json_encode($payload,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);exit;
}

if($route==='export_students'){
    require_manage($context);
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf(); audit($pdo,$config,(int)$context['tenant_id'],(int)$user['id'],'students_exported',''); audit_context_action($pdo,$config,$user,$context,'export_students');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="jisshi-studenti.csv"');
    $out=fopen('php://output','w');fputcsv($out,['nome','cognome','classe','plesso','anno_scolastico','codice','data_nascita','stato'],';');
    foreach(fetch_all($pdo,'SELECT s.first_name,s.last_name,c.name class_name,cp.name campus_name,y.label year_label,s.code,s.birth_date,s.status FROM '.table($config,'students').' s LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id LEFT JOIN '.table($config,'campuses').' cp ON cp.id=c.campus_id AND cp.tenant_id=c.tenant_id LEFT JOIN '.table($config,'academic_years').' y ON y.id=c.academic_year_id AND y.tenant_id=c.tenant_id WHERE s.tenant_id=? ORDER BY s.last_name,s.first_name',[(int)$context['tenant_id']]) as $row)
        fputcsv($out,array_map('csv_safe',[$row['first_name'],$row['last_name'],$row['class_name'],$row['campus_name'],$row['year_label'],$row['code'],$row['birth_date'],$row['status']]),';');
    fclose($out);exit;
}

if($route==='export_users'){
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf(); if(impersonation_state()){http_response_code(403);exit('Export utenti bloccato durante l’impersonificazione.');}
    $global=$platformMode&&$actorSuperadmin; $tenantFilter=$global?(int)($_POST['tenant_id']??0):(int)($context['tenant_id']??0);
    if(!$global){if(!$context) {http_response_code(403);exit('Export non autorizzato.');} require_manage($context);}
    $role=(string)($_POST['role']??'');$where='1=1';$params=[];
    if($tenantFilter){$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'memberships').' mf WHERE mf.identity_id=i.id AND mf.tenant_id=?)';$params[]=$tenantFilter;}
    if(in_array($role,['admin','secretary','teacher','parent','student'],true)){$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'memberships').' mf WHERE mf.identity_id=i.id AND mf.role=?'.($tenantFilter?' AND mf.tenant_id=?':'').')';$params[]=$role;if($tenantFilter)$params[]=$tenantFilter;}
    $rows=fetch_all($pdo,'SELECT i.name,i.email,i.status,(SELECT GROUP_CONCAT(DISTINCT CONCAT(t.code,\':\',m.role) ORDER BY t.code,m.role SEPARATOR \'; \') FROM '.table($config,'memberships').' m JOIN '.table($config,'tenants').' t ON t.id=m.tenant_id WHERE m.identity_id=i.id'.($tenantFilter?' AND m.tenant_id='.(int)$tenantFilter:'').') memberships FROM '.table($config,'identities').' i WHERE '.$where.' ORDER BY i.name,i.email LIMIT 5000',$params);
    audit($pdo,$config,$tenantFilter?:null,(int)$actorUser['id'],'users_exported',(string)count($rows)); audit_context_action($pdo,$config,$actorUser,$context,'export_users');
    header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="jisshi-utenti.csv"');header('Cache-Control: private, no-store');
    $out=fopen('php://output','w');fputcsv($out,['nome','email','stato_account','scuole_ruoli'],';');
    foreach($rows as $r)fputcsv($out,array_map('csv_safe',[$r['name'],$r['email'],$r['status'],$r['memberships']]),';');
    fclose($out);exit;
}

if($route==='module_attachment'){
    if(!$context){http_response_code(403);exit('Documento non autorizzato.');}
    $a=fetch_one($pdo,'SELECT * FROM '.table($config,'module_attachments').' WHERE tenant_id=? AND id=?',[(int)$context['tenant_id'],(int)($_GET['id']??0)]);
    if(!$a){http_response_code(404);exit('Documento non trovato.');}
    $record=module_record_for_user($pdo,$config,$user,$context,(int)$a['record_id']);
    if(!$record||($a['classification']==='restricted'&&!can_manage_module($context,(string)$record['module']))){http_response_code(403);exit('Documento non autorizzato.');}
    $path=module_attachment_dir().'/'.basename((string)$a['stored_name']);
    if(!is_file($path)||!hash_equals((string)$a['sha256'],hash_file('sha256',$path))){http_response_code(410);exit('Documento non disponibile o checksum non valido.');}
    audit($pdo,$config,(int)$context['tenant_id'],(int)$user['id'],'module_attachment_downloaded',(string)$record['module']);
    header('Content-Type: '.$a['mime_type']);header('Content-Length: '.filesize($path));header('Content-Disposition: attachment; filename="'.str_replace('"','',basename((string)$a['original_name'])).'"');header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');readfile($path);exit;
}

if($route==='export_module_record'){
    if(!$context){http_response_code(403);exit('Export non autorizzato.');}
    $record=module_record_for_user($pdo,$config,$user,$context,(int)($_GET['record_id']??0));
    if(!$record){http_response_code(404);exit('Record non disponibile.');}
    $rows=fetch_all($pdo,'SELECT * FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? ORDER BY COALESCE(due_date,"9999-12-31"),id',[(int)$context['tenant_id'],(int)$record['id']]);
    audit($pdo,$config,(int)$context['tenant_id'],(int)$user['id'],'module_record_exported',(string)$record['module'].':'.count($rows));
    header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="jisshi-gestione-'.(int)$record['id'].'-elementi.csv"');header('Cache-Control: private, no-store');
    $out=fopen('php://output','w');fputcsv($out,['modulo','tipo_record','titolo_record','stato_record','tipo_elemento','titolo_elemento','stato_elemento','inizio','fine','scadenza','importo_euro','quantita','unita','riferimento'],';');
    foreach($rows as $r)fputcsv($out,array_map('csv_safe',[$record['module'],$record['record_type'],$record['title'],$record['status'],$r['item_type'],$r['title'],$r['status'],$r['starts_at'],$r['ends_at'],$r['due_date'],$r['amount_cents']!==null?number_format(((int)$r['amount_cents'])/100,2,'.',''):'',$r['quantity'],$r['unit'],$r['reference_code']]),';');
    fclose($out);exit;
}
if($route==='diagnostics'){
    require_superadmin($pdo,$config,$user);
    $extensions=[];foreach(['pdo_mysql','mbstring','openssl','json','fileinfo','zip','curl'] as $e)$extensions[$e]=extension_loaded($e);
    $storage=JISSHI_ROOT.'/jisshi-storage';
    $data=['generated_at'=>now(),'version'=>JISSHI_VERSION,'php_version'=>PHP_VERSION,'https'=>is_https(),'extensions'=>$extensions,'storage_writable'=>is_dir($storage)&&is_writable($storage),'cron_mode'=>setting($pdo,$config,'cron_mode')?:($config['cron_mode']??'none'),'last_maintenance'=>setting($pdo,$config,'last_maintenance'),'libraries'=>['bootstrap'=>'5.3.9','bootstrap_icons'=>'1.13.2','external_assets'=>false],'limits'=>['penetration_test'=>'external_evidence_required','real_hosting'=>'external_evidence_required','accreditations'=>'external_evidence_required']];
    audit($pdo,$config,null,(int)$user['id'],'diagnostics_exported',JISSHI_VERSION);
    header('Content-Type: application/json; charset=utf-8');header('Content-Disposition: attachment; filename="jisshi-diagnostica.json"');header('Cache-Control: private, no-store');
    echo json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);exit;
}
if($route==='export_modules'){
    if(!$context||!in_array($context['role'],['admin','secretary','teacher'],true)){http_response_code(403);exit('Export non autorizzato.');}
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf();$module=(string)($_POST['module']??'');$defs=module_definitions();
    $rows=fetch_all($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=?'.(isset($defs[$module])?' AND module=?':'').' ORDER BY module,created_at DESC LIMIT 5000',isset($defs[$module])?[(int)$context['tenant_id'],$module]:[(int)$context['tenant_id']]);
    $rows=array_values(array_filter($rows,fn($r)=>can_manage_module($context,(string)$r['module'])));
    audit($pdo,$config,(int)$context['tenant_id'],(int)$user['id'],'modules_exported',(string)count($rows));
    header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="jisshi-gestioni.csv"');
    $out=fopen('php://output','w');fputcsv($out,['modulo','tipo','titolo','stato','visibilita','inizio','fine','scadenza','importo_euro','quantita','unita','riferimento','conservazione_fino_a','creato'],';');
    foreach($rows as $r)fputcsv($out,array_map('csv_safe',[$r['module'],$r['record_type'],$r['title'],$r['status'],$r['visibility'],$r['starts_at'],$r['ends_at'],$r['due_date'],$r['amount_cents']!==null?number_format(((int)$r['amount_cents'])/100,2,'.',''):'',$r['quantity'],$r['unit'],$r['reference_code'],$r['retention_until'],$r['created_at']]),';');
    fclose($out);exit;
}


if($_SERVER['REQUEST_METHOD']==='POST'){
    $postedAction=(string)($_POST['action']??'');
    $platformActions=['create_school','update_school','create_tenant_campus','set_tenant_primary_campus','check_app_update','snooze_app_update','set_reference_update_mode','check_reference_updates','update_reference','pause_reference','cancel_reference','retry_reference','update_all_references','pause_all_references','cancel_all_references','apply_reference_update','rollback_reference','install_demo','remove_demo','run_maintenance','set_cron_mode','set_automation','save_integration','test_integration','set_backup_policy','verify_backup','preview_platform_backup','confirm_platform_tenant_restore','preview_tenant_backup','confirm_tenant_backup','restore_backup','import_reference','platform_invite_user','user_identity_status','platform_membership_status','user_disable_mfa','user_revoke_passkey','bulk_users','start_impersonation'];
    if(impersonation_state() && in_array($postedAction,$platformActions,true) && $postedAction!=='stop_impersonation'){http_response_code(403);exit('Azione piattaforma bloccata durante l’impersonificazione.');}
    if(in_array($postedAction,$platformActions,true) || $platformMode){
        handle_platform_action($pdo,$config,$actorUser);
    }
    if(!$context){
        require_csrf();
        if($postedAction==='logout') handle_platform_action($pdo,$config,$actorUser);
        http_response_code(403); exit('Nessuna scuola attiva collegata al tuo account.');
    }
    handle_action($pdo,$config,$user,$context);
}

if($platformMode){
    layout('Piattaforma',platform_page($pdo,$config,$actorUser),$actorUser,memberships($pdo,$config,(int)$actorUser['id']),null,true,true,platform_tenants($pdo,$config));
    exit;
}
if(!$context){
    $hasMemberships=count($memberships)>0;
    $title=$hasMemberships?'Scuola non attiva':'Nessuna scuola collegata';
    $text=$hasMemberships?'La scuola collegata al tuo account è sospesa o archiviata. Contatta l’amministratore della scuola.':'Chiedi alla segreteria di collegare il tuo account.';
    layout($title,'<div class="install-wrap"><section class="card panel"><h2>'.h($title).'</h2><p class="lead">'.h($text).'</p><form method="post">'.csrf_field().'<input type="hidden" name="action" value="logout"><button class="btn secondary">Esci</button></form></section></div>',$user,$memberships,null,false,$superadmin);
    exit;
}

if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&(impersonation_state()||!empty($context['superadmin_context'])))audit_context_action($pdo,$config,$actorUser,$context,'view:'.$page);
$body=match($page){
    'classes'=>classes_page($pdo,$config,$context),
    'people'=>people_page($pdo,$config,$user,$context),
    'lessons'=>lessons_page($pdo,$config,$user,$context),
    'grades'=>grades_page($pdo,$config,$user,$context),
    'communications'=>communications_page($pdo,$config,$user,$context),
    'colloqui'=>colloqui_page($pdo,$config,$user,$context),
    'modules'=>modules_page($pdo,$config,$user,$context),
    'search'=>search_page($pdo,$config,$user,$context),
    'security'=>security_page($pdo,$config,$user,$context),
    'admin'=>admin_page($pdo,$config,$user,$context),
    default=>dashboard_page($pdo,$config,$user,$context),
};
$pageTitles=['dashboard'=>'Oggi','classes'=>'Classi e plessi','people'=>'Anagrafiche','lessons'=>'Registro elettronico','grades'=>'Valutazioni','communications'=>'Comunicazioni','colloqui'=>'Colloqui','modules'=>'Gestioni scolastiche','search'=>'Ricerca','security'=>'Sicurezza account','admin'=>'Gestione scuola'];
layout($pageTitles[$page]??'Oggi',$body,$user,$memberships,$context,false,$superadmin&&!impersonation_state(),($superadmin&&!impersonation_state())?platform_tenants($pdo,$config):[]);

