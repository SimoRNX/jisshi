<?php
declare(strict_types=1);

/*
 * Jisshi application package.
 * Questo file fa parte del pacchetto scaricato dal bootstrap index.php:
 * l'applicazione non vive più in un unico file. Template/componenti sono
 * funzioni PHP modulari e CSS/JS/Bootstrap sono asset separati in public/.
 */

const JISSHI_VERSION = '0.1.2';
const JISSHI_ROOT = __DIR__ . '/..';
const CONFIG_FILE = JISSHI_ROOT . '/jisshi-config.php';

function h(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function redirect(string $url): never { header('Location: ' . $url); exit; }
function now(): string { return date('Y-m-d H:i:s'); }
function token(int $bytes = 32): string { return bin2hex(random_bytes($bytes)); }
function starts_with(string $haystack, string $needle): bool { return str_starts_with($haystack, $needle); }
function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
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
        "CREATE TABLE IF NOT EXISTS {$t('identities')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, name VARCHAR(190) NOT NULL, is_demo TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('platform_roles')} (identity_id BIGINT UNSIGNED NOT NULL, role VARCHAR(40) NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (identity_id, role), KEY idx_platform_role (role)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('tenants')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL, code VARCHAR(30) NOT NULL UNIQUE, type VARCHAR(40) NOT NULL DEFAULT 'statale', status VARCHAR(30) NOT NULL DEFAULT 'active', is_demo TINYINT(1) NOT NULL DEFAULT 0, levels VARCHAR(500) NULL, campuses VARCHAR(500) NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL, KEY idx_tenant_status (status), KEY idx_tenant_demo (is_demo)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('memberships')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identity_id BIGINT UNSIGNED NOT NULL, tenant_id BIGINT UNSIGNED NOT NULL, role VARCHAR(40) NOT NULL, label VARCHAR(190) NULL, UNIQUE KEY uq_membership (identity_id, tenant_id, role), KEY idx_membership_tenant (tenant_id), KEY idx_membership_identity (identity_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('classes')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, name VARCHAR(80) NOT NULL, level VARCHAR(80) NULL, UNIQUE KEY uq_class (tenant_id, name), KEY idx_class_tenant (tenant_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('subjects')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL, UNIQUE KEY uq_subject (tenant_id, name), KEY idx_subject_tenant (tenant_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('students')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, class_id BIGINT UNSIGNED NULL, identity_id BIGINT UNSIGNED NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, birth_date DATE NULL, KEY idx_student_tenant_class (tenant_id, class_id), KEY idx_student_identity (identity_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('guardians')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, identity_id BIGINT UNSIGNED NOT NULL, student_id BIGINT UNSIGNED NOT NULL, relation VARCHAR(80) NOT NULL DEFAULT 'Genitore', UNIQUE KEY uq_guardian (tenant_id, identity_id, student_id), KEY idx_guardian_identity (identity_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('assignments')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, identity_id BIGINT UNSIGNED NOT NULL, class_id BIGINT UNSIGNED NOT NULL, subject_id BIGINT UNSIGNED NOT NULL, UNIQUE KEY uq_assignment (tenant_id, identity_id, class_id, subject_id), KEY idx_assignment_teacher (tenant_id, identity_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('lessons')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, class_id BIGINT UNSIGNED NOT NULL, subject_id BIGINT UNSIGNED NOT NULL, teacher_id BIGINT UNSIGNED NOT NULL, lesson_date DATE NOT NULL, starts_at TIME NOT NULL, ends_at TIME NOT NULL, topic TEXT NULL, homework TEXT NULL, notes TEXT NULL, signed_at DATETIME NULL, KEY idx_lesson_tenant_date (tenant_id, lesson_date), KEY idx_lesson_teacher (tenant_id, teacher_id, lesson_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('attendance')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, lesson_id BIGINT UNSIGNED NOT NULL, student_id BIGINT UNSIGNED NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'present', note VARCHAR(255) NULL, UNIQUE KEY uq_attendance (tenant_id, lesson_id, student_id), KEY idx_attendance_student (tenant_id, student_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('grades')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, student_id BIGINT UNSIGNED NOT NULL, subject_id BIGINT UNSIGNED NOT NULL, teacher_id BIGINT UNSIGNED NOT NULL, grade_date DATE NOT NULL, value VARCHAR(20) NOT NULL, description VARCHAR(255) NULL, published TINYINT(1) NOT NULL DEFAULT 1, KEY idx_grade_student (tenant_id, student_id), KEY idx_grade_teacher (tenant_id, teacher_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('communications')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, class_id BIGINT UNSIGNED NULL, author_id BIGINT UNSIGNED NOT NULL, title VARCHAR(190) NOT NULL, body TEXT NOT NULL, created_at DATETIME NOT NULL, KEY idx_comm_tenant (tenant_id, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('communication_reads')} (communication_id BIGINT UNSIGNED NOT NULL, identity_id BIGINT UNSIGNED NOT NULL, read_at DATETIME NOT NULL, PRIMARY KEY (communication_id, identity_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('justifications')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, student_id BIGINT UNSIGNED NOT NULL, guardian_id BIGINT UNSIGNED NOT NULL, date_from DATE NOT NULL, date_to DATE NOT NULL, reason TEXT NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'pending', created_at DATETIME NOT NULL, KEY idx_just_tenant (tenant_id, status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('colloqui_slots')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, teacher_id BIGINT UNSIGNED NOT NULL, starts_at DATETIME NOT NULL, location VARCHAR(190) NOT NULL DEFAULT 'Online', KEY idx_slot_tenant (tenant_id, starts_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('colloqui_bookings')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, slot_id BIGINT UNSIGNED NOT NULL, guardian_id BIGINT UNSIGNED NOT NULL, student_id BIGINT UNSIGNED NOT NULL, UNIQUE KEY uq_booking_slot (tenant_id, slot_id), KEY idx_booking_guardian (guardian_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('jobs')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, type VARCHAR(80) NOT NULL, payload TEXT NULL, run_at DATETIME NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'pending', attempts INT NOT NULL DEFAULT 0, locked_until DATETIME NULL, last_error TEXT NULL, created_at DATETIME NOT NULL, KEY idx_jobs_due (status, run_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('login_attempts')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identifier_hash CHAR(64) NOT NULL, ip_hash CHAR(64) NOT NULL, success TINYINT(1) NOT NULL DEFAULT 0, attempted_at DATETIME NOT NULL, KEY idx_login_identifier (identifier_hash, attempted_at), KEY idx_login_ip (ip_hash, attempted_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$t('audit')} (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NULL, identity_id BIGINT UNSIGNED NULL, action VARCHAR(120) NOT NULL, details TEXT NULL, created_at DATETIME NOT NULL, KEY idx_audit_tenant (tenant_id, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
}

function create_schema(PDO $pdo, array $config): void {
    foreach (schema_sql($config) as $sql) $pdo->exec($sql);
    migrate_schema($pdo, $config);
}

function column_exists(PDO $pdo, array $config, string $tableName, string $column): bool {
    $prefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($config['db_prefix'] ?? 'jisshi_'));
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $stmt->execute([$prefix . $tableName, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function migrate_schema(PDO $pdo, array $config): void {
    // Migrazione idempotente dello schema precedente: aggiunge solo ciò che manca.
    $columns = [
        ['identities','is_demo',"ALTER TABLE " . table($config,'identities') . " ADD COLUMN is_demo TINYINT(1) NOT NULL DEFAULT 0"],
        ['tenants','status',"ALTER TABLE " . table($config,'tenants') . " ADD COLUMN status VARCHAR(30) NOT NULL DEFAULT 'active'"],
        ['tenants','is_demo',"ALTER TABLE " . table($config,'tenants') . " ADD COLUMN is_demo TINYINT(1) NOT NULL DEFAULT 0"],
        ['tenants','levels',"ALTER TABLE " . table($config,'tenants') . " ADD COLUMN levels VARCHAR(500) NULL"],
        ['tenants','campuses',"ALTER TABLE " . table($config,'tenants') . " ADD COLUMN campuses VARCHAR(500) NULL"],
        ['tenants','updated_at',"ALTER TABLE " . table($config,'tenants') . " ADD COLUMN updated_at DATETIME NULL"],
    ];
    foreach ($columns as [$tableName,$column,$sql]) {
        if (!column_exists($pdo,$config,$tableName,$column)) $pdo->exec($sql);
    }
    // Le scuole demo create da uno schema precedente vengono marcate come demo solo se
    // la demo era attiva e nome/codice corrispondono esattamente.
    if (setting($pdo,$config,'demo_enabled') === '1') {
        $stmt=$pdo->prepare('UPDATE '.table($config,'tenants').' SET is_demo=1 WHERE (code=? AND name=?) OR (code=? AND name=?)');
        $stmt->execute(['RMIC000001','Istituto Comprensivo Aurora','RM1A000002','Scuola Paritaria Lumen']);
        $pdo->exec('UPDATE '.table($config,'identities')." SET is_demo=1 WHERE email LIKE '%@jisshi.local'");
    }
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
        $aurora = $mkTenant('Istituto Comprensivo Aurora', 'RMIC000001', 'statale');
        $lumen = $mkTenant('Scuola Paritaria Lumen', 'RM1A000002', 'paritaria');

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
        foreach (['attendance','grades','justifications','colloqui_bookings','colloqui_slots','communications','lessons','assignments','guardians','students','subjects','classes','memberships'] as $name) {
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

function layout(string $title, string $body, ?array $user = null, ?array $memberships = null, ?array $context = null, bool $platform = false, bool $superadmin = false): void {
    $shell = '';
    $bodyClass = $user ? 'app-page' : 'public-page';
    if ($user) {
        $page = (string)($_GET['page'] ?? ($platform ? 'platform' : 'dashboard'));
        $links = $platform
            ? [
                'platform' => ['Panoramica', 'house', '?page=platform'],
                'platform-schools' => ['Scuole', 'building', '?page=platform#schools'],
                'platform-demo' => ['Demo', 'people', '?page=platform#demo'],
                'platform-system' => ['Sistema', 'gear', '?page=platform#system'],
            ]
            : [
                'dashboard' => ['Oggi', 'house', '?page=dashboard'],
                'lessons' => ['Registro', 'journal-text', '?page=lessons'],
                'classes' => ['Classi', 'building', '?page=classes'],
                'people' => ['Persone', 'people', '?page=people'],
                'grades' => ['Valutazioni', 'check-circle', '?page=grades'],
                'communications' => ['Avvisi', 'journal-text', '?page=communications'],
                'colloqui' => ['Colloqui', 'people', '?page=colloqui'],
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
            foreach ($hiddenByRole[$role] ?? [] as $hiddenKey) unset($links[$hiddenKey]);
        }
        $navLinks = '';
        foreach ($links as $key => [$label, $icon, $href]) {
            $active = ($platform && $key === 'platform') || (!$platform && $page === $key);
            $navLinks .= '<a'.($active ? ' class="active" aria-current="page"' : '').' href="'.h($href).'">'.icon($icon).'<span>'.h($label).'</span></a>';
        }
        $options = '';
        if ($superadmin) $options .= '<option value="0"'.($platform ? ' selected' : '').'>Piattaforma · Superadmin</option>';
        foreach ($memberships ?? [] as $m) {
            if (($m['tenant_status'] ?? 'active') !== 'active') continue;
            $selected = !$platform && $context && (int)$context['id'] === (int)$m['id'] ? ' selected' : '';
            $options .= '<option value="'.(int)$m['id'].'"'.$selected.'>'.h($m['tenant_name'].' · '.role_label($m['role'])).'</option>';
        }
        $contextName = $platform ? 'Piattaforma Jisshi' : ($context['tenant_name'] ?? 'Scuola');
        $contextRole = $platform ? 'Gestione scuole e sistema' : role_label($context['role'] ?? '');
        $contextInitial = mb_strtoupper(mb_substr(trim((string)$contextName), 0, 1) ?: 'J');
        $sectionLabel = $platform ? 'Piattaforma' : 'Scuola';
        $logout = '<form method="post">'.csrf_field().'<input type="hidden" name="action" value="logout"><button class="btn ghost" type="submit">'.icon('box-arrow-right').'<span>Esci</span></button></form>';
        $shell = '<div class="app-shell">'
            . '<aside class="sidebar"><a class="brand" href="'.($platform ? '?page=platform' : '?page=dashboard').'"><span class="mark" aria-hidden="true">J</span><span>Jisshi</span></a>'
            . '<div class="sidebar-section">'.h($sectionLabel).'</div>'
            . '<nav class="main-nav" aria-label="Navigazione principale">'.$navLinks.'</nav>'
            . '<div class="sidebar-account"><strong>'.h($user['name']).'</strong><span>'.h($contextRole).'</span>'.$logout.'</div></aside>'
            . '<div class="app-main"><header class="topbar-app">'
            . '<div class="mobile-brand"><a class="brand" href="'.($platform ? '?page=platform' : '?page=dashboard').'"><span class="mark" aria-hidden="true">J</span><span>Jisshi</span></a></div>'
            . '<div class="context-summary"><span class="context-avatar" aria-hidden="true">'.h($contextInitial).'</span><div><strong>'.h($contextName).'</strong><span>'.h($contextRole).'</span></div></div>'
            . '<form method="post" class="context-form">'.csrf_field().'<input type="hidden" name="action" value="switch_context"><label class="sr-only" for="context-select">Scuola e ruolo</label><select id="context-select" name="membership_id" data-autosubmit aria-label="Scuola e ruolo">'.$options.'</select></form>'
            . '<div class="mobile-logout">'.$logout.'</div></header>'
            . '<main class="content" id="contenuto" tabindex="-1">'.$body.'</main></div>'
            . '<nav class="mobile-nav" aria-label="Navigazione mobile">'.$navLinks.'</nav></div>';
    }
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
        . '<title>'.h($title).' · Jisshi</title><meta name="description" content="Piattaforma scolastica open source per registro elettronico e servizi per istituzioni scolastiche.">'
        . '<link rel="manifest" href="?route=manifest"><meta name="theme-color" content="#101c2e">'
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
        . '<div class="form-section"><h2>Superadmin</h2><p>Questo account gestisce scuole, demo, backup e aggiornamenti. Non accede automaticamente ai dati didattici.</p><div class="form">'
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
    $stmt = $pdo->prepare('SELECT id,email,name FROM ' . table($config, 'identities') . ' WHERE id=?');
    $stmt->execute([(int)$_SESSION['identity_id']]);
    return $stmt->fetch() ?: null;
}

function memberships(PDO $pdo, array $config, int $identityId): array {
    $stmt = $pdo->prepare('SELECT m.*, t.name AS tenant_name, t.code AS tenant_code, t.type AS tenant_type, t.status AS tenant_status, t.is_demo AS tenant_is_demo FROM ' . table($config, 'memberships') . ' m JOIN ' . table($config, 'tenants') . ' t ON t.id=m.tenant_id WHERE m.identity_id=? ORDER BY t.name, m.role');
    $stmt->execute([$identityId]);
    return $stmt->fetchAll();
}

function current_context(array $memberships): ?array {
    $active=array_values(array_filter($memberships,fn($m)=>(($m['tenant_status'] ?? 'active')==='active')));
    if (!$active) return null;
    $selected = (int)($_SESSION['membership_id'] ?? 0);
    foreach ($active as $m) if ((int)$m['id'] === $selected) return $m;
    $_SESSION['membership_id'] = (int)$active[0]['id'];
    return $active[0];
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
        . '<label>Password<input id="login-password" name="password" type="password" required autocomplete="current-password"></label>'
        . '<button class="btn secondary" type="button" data-password-toggle="login-password" aria-pressed="false">Mostra</button>'
        . '<button class="btn primary" type="submit">Accedi</button></form>'
        . ($demoEnabled ? '<div class="demo mt-4"><strong>Account demo — solo dati inventati</strong><br>admin@jisshi.local · docente@jisshi.local<br>genitore@jisshi.local · studente@jisshi.local<br>Password: <code>JisshiDemo2026!</code></div>' : '')
        . '</section></div></section></div>';
    layout('Accedi', $body);
}

function process_jobs(PDO $pdo, array $config, int $limit = 20, int $budgetSeconds = 20): array {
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
            // Nella versione 0.1.2 i job registrano manutenzione e notifiche interne.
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
    $last = setting($pdo, $config, 'last_maintenance');
    if (!$last || strtotime($last) < time() - 300) {
        try { process_jobs($pdo, $config, 10, 2); } catch (Throwable) {}
    }
}

function can_manage(array $context): bool { return in_array($context['role'], ['admin','secretary'], true); }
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
    return flash_html() . '<header class="page-heading"><div class="eyebrow">'.h($context['tenant_name']).'</div><h1>'.h($title).'</h1>'
        . '<p class="context-line">'.h(role_label($context['role'])) . ($subtitle ? ' · '.h($subtitle) : '') . '</p></header>';
}

function empty_state(string $title, string $text): string {
    return '<div class="list-empty"><strong>'.h($title).'</strong><br>'.h($text).'</div>';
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
    $body = page_header($context, 'Buongiorno, ' . explode(' ', $user['name'])[0]);
    $body .= '<div class="grid">';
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
    $comms = fetch_all($pdo, 'SELECT * FROM '.table($config,'communications').' WHERE tenant_id=? ORDER BY created_at DESC LIMIT 20', [$tenant]);
    if($visibleClasses!==null)$comms=array_slice(array_values(array_filter($comms,fn($c)=>empty($c['class_id'])||in_array((int)$c['class_id'],$visibleClasses,true))),0,3);
    $body .= '<section class="section"><h2>Ultime comunicazioni</h2>';
    if (!$comms) $body .= empty_state('Nessuna comunicazione', 'Le comunicazioni della scuola compariranno qui.');
    foreach ($comms as $comm) $body .= '<div class="row"><div><strong>'.h($comm['title']).'</strong><br><span class="muted">'.h(mb_strimwidth($comm['body'],0,140,'…')).'</span></div><span class="pill">'.h(date('d/m/Y', strtotime($comm['created_at']))).'</span></div>';
    return $body . '</section>';
}

function classes_page(PDO $pdo, array $config, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $classes=fetch_all($pdo,'SELECT c.*, COUNT(s.id) students FROM '.table($config,'classes').' c LEFT JOIN '.table($config,'students').' s ON s.class_id=c.id AND s.tenant_id=c.tenant_id WHERE c.tenant_id=? GROUP BY c.id ORDER BY c.name',[$tenant]);
    $subjects=fetch_all($pdo,'SELECT * FROM '.table($config,'subjects').' WHERE tenant_id=? ORDER BY name',[$tenant]);
    $body=page_header($context,'Classi e materie');
    if (can_manage($context)) {
        $body.='<section class="section"><h2>Nuova classe</h2><form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="create_class"><label>Nome<input name="name" placeholder="2ª B" required></label><label>Ordine / livello<input name="level" placeholder="Secondaria I grado"></label><button class="btn primary">Aggiungi classe</button></form>'
            .'<h2 class="mt-5">Nuova materia</h2><form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="create_subject"><label>Materia<input name="name" placeholder="Matematica" required></label><button class="btn primary">Aggiungi materia</button></form></section>';
    }
    $body.='<section class="section"><h2>Classi</h2><div class="table-wrap"><table><thead><tr><th scope="col">Classe</th><th scope="col">Livello</th><th scope="col">Studenti</th></tr></thead><tbody>';
    foreach($classes as $c) $body.='<tr><td><strong>'.h($c['name']).'</strong></td><td>'.h($c['level']).'</td><td>'.(int)$c['students'].'</td></tr>';
    $body.='</tbody></table></div><h2 class="mt-5">Materie</h2><div class="tag-list">';
    foreach($subjects as $s) $body.='<span class="pill">'.h($s['name']).'</span>';
    return $body.'</div></section>';
}

function people_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $students=fetch_all($pdo,'SELECT s.*, c.name class_name FROM '.table($config,'students').' s LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id WHERE s.tenant_id=? ORDER BY s.last_name,s.first_name',[$tenant]);
    $visible=visible_student_ids($pdo,$config,$user,$context);
    if($visible!==null)$students=array_values(array_filter($students,fn($s)=>in_array((int)$s['id'],$visible,true)));
    $members=fetch_all($pdo,'SELECT m.role,i.name,i.email FROM '.table($config,'memberships').' m JOIN '.table($config,'identities').' i ON i.id=m.identity_id WHERE m.tenant_id=? ORDER BY i.name',[$tenant]);
    $classes=fetch_all($pdo,'SELECT * FROM '.table($config,'classes').' WHERE tenant_id=? ORDER BY name',[$tenant]);
    $body=page_header($context,'Persone');
    if (can_manage($context)) {
        $options=''; foreach($classes as $c) $options.='<option value="'.(int)$c['id'].'">'.h($c['name']).'</option>';
        $body.='<section class="section"><h2>Nuovo studente</h2><form method="post" class="inline-form">'.csrf_field().'<input type="hidden" name="action" value="create_student"><label>Nome<input name="first_name" required></label><label>Cognome<input name="last_name" required></label><label>Classe<select name="class_id">'.$options.'</select></label><button class="btn primary">Aggiungi</button></form>'
            .'<h2 class="mt-5">Nuovo utente e ruolo</h2><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_user"><label>Nome completo<input name="name" required></label><label>Email<input name="email" type="email" required></label><label>Password temporanea<input name="password" type="password" minlength="12" required></label><label>Ruolo<select name="role"><option value="teacher">Docente</option><option value="secretary">Segreteria</option><option value="parent">Genitore/tutore</option><option value="student">Studente</option><option value="admin">Amministratore</option></select></label></div><div class="actions"><span></span><button class="btn primary">Crea utente</button></div></form></section>';
    }
    $body.='<section class="section"><h2>Studenti</h2><div class="table-wrap"><table><thead><tr><th scope="col">Studente</th><th scope="col">Classe</th></tr></thead><tbody>';
    foreach($students as $s) $body.='<tr><td><strong>'.h($s['first_name'].' '.$s['last_name']).'</strong></td><td>'.h($s['class_name'] ?: '—').'</td></tr>';
    if(is_teacher($context))$members=array_values(array_filter($members,fn($m)=>in_array($m['role'],['admin','secretary','teacher'],true)));
    elseif(!can_manage($context))$members=array_values(array_filter($members,fn($m)=>$m['email']===$user['email']));
    $body.='</tbody></table></div></section><section class="section"><h2>Utenti e ruoli in questa scuola</h2><div class="table-wrap"><table><thead><tr><th scope="col">Nome</th><th scope="col">Email</th><th scope="col">Ruolo</th></tr></thead><tbody>';
    foreach($members as $m) $body.='<tr><td><strong>'.h($m['name']).'</strong></td><td>'.h($m['email']).'</td><td><span class="pill">'.h(role_label($m['role'])).'</span></td></tr>';
    return $body.'</tbody></table></div></section>';
}

function visible_student_ids(PDO $pdo, array $config, array $user, array $context): ?array {
    $tenant=(int)$context['tenant_id'];
    if (can_manage($context)) return null;
    if (is_teacher($context)) {
        $rows=fetch_all($pdo,'SELECT DISTINCT s.id FROM '.table($config,'students').' s JOIN '.table($config,'assignments').' a ON a.tenant_id=s.tenant_id AND a.class_id=s.class_id WHERE s.tenant_id=? AND a.identity_id=?',[$tenant,(int)$user['id']]);
        return array_map(fn($r)=>(int)$r['id'],$rows);
    }
    if (is_parent($context)) {
        $rows=fetch_all($pdo,'SELECT student_id FROM '.table($config,'guardians').' WHERE tenant_id=? AND identity_id=?',[$tenant,(int)$user['id']]);
        return array_map(fn($r)=>(int)$r['student_id'],$rows);
    }
    if (is_student($context)) {
        $rows=fetch_all($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND identity_id=?',[$tenant,(int)$user['id']]);
        return array_map(fn($r)=>(int)$r['id'],$rows);
    }
    return [];
}

function visible_class_ids(PDO $pdo, array $config, array $user, array $context): ?array {
    if (can_manage($context)) return null;
    $tenant=(int)$context['tenant_id'];
    if (is_teacher($context)) {
        $rows=fetch_all($pdo,'SELECT DISTINCT class_id FROM '.table($config,'assignments').' WHERE tenant_id=? AND identity_id=?',[$tenant,(int)$user['id']]);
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
    $body=page_header($context,'Valutazioni');
    if(can_manage($context)||is_teacher($context)){
        $so='';foreach($students as $s)$so.='<option value="'.(int)$s['id'].'">'.h($s['first_name'].' '.$s['last_name'].' · '.$s['class_name']).'</option>';
        $sub='';foreach($subjects as $s)$sub.='<option value="'.(int)$s['id'].'">'.h($s['name']).'</option>';
        $body.='<section class="section"><h2>Nuova valutazione</h2><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_grade">'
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
    $body.='<section class="section"><h2>Valutazioni registrate</h2><div class="table-wrap"><table><thead><tr><th scope="col">Data</th><th scope="col">Studente</th><th scope="col">Materia</th><th scope="col">Valutazione</th><th scope="col">Descrizione</th></tr></thead><tbody>';
    foreach($grades as $g)$body.='<tr><td>'.h(date('d/m/Y',strtotime($g['grade_date']))).'</td><td><strong>'.h($g['first_name'].' '.$g['last_name']).'</strong></td><td>'.h($g['subject_name']).'</td><td><span class="pill">'.h($g['value']).'</span></td><td>'.h($g['description']).'</td></tr>';
    return $body.'</tbody></table></div></section>';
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

function platform_page(PDO $pdo, array $config, array $user): string {
    require_superadmin($pdo,$config,$user);
    $tenants=fetch_all($pdo,'SELECT t.*, COUNT(DISTINCT m.identity_id) users, COUNT(DISTINCT s.id) students FROM '.table($config,'tenants').' t LEFT JOIN '.table($config,'memberships').' m ON m.tenant_id=t.id LEFT JOIN '.table($config,'students').' s ON s.tenant_id=t.id GROUP BY t.id ORDER BY t.is_demo ASC,t.name');
    $demo=array_values(array_filter($tenants,fn($t)=>(int)$t['is_demo']===1));
    $mode=setting($pdo,$config,'cron_mode')?:($config['cron_mode']??'none');
    $last=setting($pdo,$config,'last_maintenance')?:'mai';
    $body=flash_html().'<header class="page-heading"><div class="eyebrow">Area piattaforma</div><h1>Piattaforma</h1><p class="lead">Gestisci scuole, demo e sistema. Il superadmin non entra automaticamente nei dati didattici delle scuole.</p></header>';
    if (!$tenants) {
        $body.='<section class="empty-state"><span class="pill">Primo avvio</span><h2 class="mt-3">Piattaforma vuota, pronta per la prima scuola.</h2><p>Nessun dato didattico è presente. Crea la prima istituzione oppure installa una demo separata con dati inventati.</p>'
            .'<div class="choice-grid"><article class="choice"><h3>Crea una scuola</h3><p>Configura istituzione, codice, tipologia, plessi e amministratore scolastico.</p><a class="btn primary" href="#schools">Crea scuola</a></article>'
            .'<article class="choice"><h3>Installa la demo</h3><p>Due scuole sintetiche collegate per provare ruoli, registro, famiglia e cambio contesto.</p><form method="post">'.csrf_field().'<input type="hidden" name="action" value="install_demo"><button class="btn secondary" type="submit">Installa scuola demo</button></form></article></div></section>';
    } else {
        $active=count(array_filter($tenants,fn($t)=>$t['status']==='active'));
        $body.='<div class="grid"><article class="tile"><small>Scuole</small><strong>'.count($tenants).'</strong><p>'.$active.' attive</p></article>'
            .'<article class="tile"><small>Demo</small><strong class="text-value">'.($demo?'Installata':'Non installata').'</strong><p>Solo dati inventati.</p></article>'
            .'<article class="tile"><small>Manutenzione</small><strong class="text-value">'.h(['none'=>'Senza cron','cronjob'=>'cron-job.org','hosting'=>'Cron hosting'][$mode]??$mode).'</strong><p>Ultima: '.h($last).'</p></article></div>';
    }
    $body.='<section class="section" id="schools"><h2>Scuole</h2>';
    if (!$tenants) $body.='<p class="muted">Nessuna scuola presente.</p>';
    foreach ($tenants as $t) {
        $statusBadge=$t['status']==='active'?'badge':($t['status']==='suspended'?'badge warn':'badge bad');
        $body.='<article class="school-card"><div class="school-head"><div><h3>'.h($t['name']).'</h3><span class="muted">'.h($t['code']).'</span></div><div class="action-row"><span class="'.$statusBadge.'">'.h(tenant_status_label($t['status'])).'</span>'.((int)$t['is_demo']?'<span class="pill">Demo</span>':'').'</div></div>'
            .'<div class="meta"><span class="pill">'.h(ucfirst($t['type'])).'</span><span class="pill">'.(int)$t['users'].' utenti</span><span class="pill">'.(int)$t['students'].' studenti</span></div>'
            .'<form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="update_school"><input type="hidden" name="tenant_id" value="'.(int)$t['id'].'">'
            .'<label>Nome scuola<input name="name" value="'.h($t['name']).'" required></label>'
            .'<label>Tipologia<select name="type">'
            .'<option value="statale"'.($t['type']==='statale'?' selected':'').'>Statale</option><option value="paritaria"'.($t['type']==='paritaria'?' selected':'').'>Paritaria</option><option value="privata"'.($t['type']==='privata'?' selected':'').'>Privata</option></select></label>'
            .'<label>Ordini di scuola<input name="levels" value="'.h($t['levels']??'').'" placeholder="Infanzia, Primaria, Secondaria"></label>'
            .'<label>Plessi<input name="campuses" value="'.h($t['campuses']??'').'" placeholder="Sede centrale, Plesso Nord"></label></div>'
            .'<div class="actions"><div class="action-row">';
        if ($t['status']==='active') $body.='<button class="btn secondary" name="status_action" value="suspend" type="submit">Sospendi</button>';
        if ($t['status']!=='active') $body.='<button class="btn secondary" name="status_action" value="activate" type="submit">Riattiva</button>';
        if ($t['status']!=='archived') $body.='<button class="btn danger" name="status_action" value="archive" type="submit">Archivia</button>';
        $body.='</div><button class="btn primary" type="submit">Salva modifiche</button></div></form></article>';
    }
    $body.='<h3>Crea una nuova scuola</h3><form method="post"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="create_school">'
        .'<label>Nome scuola<input name="name" required placeholder="Istituto Comprensivo…"></label>'
        .'<label>Codice meccanografico / codice pubblico<input name="code" required placeholder="RMIC000001"></label>'
        .'<label>Tipologia<select name="type"><option value="statale">Statale</option><option value="paritaria">Paritaria</option><option value="privata">Privata</option></select></label>'
        .'<label>Ordini di scuola<input name="levels" placeholder="Infanzia, Primaria, Secondaria"></label>'
        .'<label>Plessi<input name="campuses" placeholder="Sede centrale"></label>'
        .'<label>Nome amministratore scuola<input name="admin_name" required></label>'
        .'<label>Email amministratore scuola<input name="admin_email" type="email" required></label>'
        .'<label>Password amministratore scuola<input name="admin_password" type="password" minlength="12" autocomplete="new-password"><span class="muted">Obbligatoria se l’account non esiste già.</span></label>'
        .'</div><div class="actions"><span class="muted">Il superadmin non diventa amministratore della scuola.</span><button class="btn primary" type="submit">Crea scuola</button></div></form></section>';

    $body.='<section class="section" id="demo"><h2>Scuola demo</h2>';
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
    $body.='<section class="section" id="system"><h2>Sistema e aggiornamenti</h2><p><strong>Versione pacchetto:</strong> '.h($installedVersion).' · <strong>Migrazioni:</strong> applicate automaticamente e in modo idempotente all’avvio.</p>'
        .'<div class="alert info"><strong>Come aggiornare:</strong> scarica prima il backup completo. Poi usa il pulsante qui sotto: il bootstrap <code>index.php</code> scarica l’ultima release ufficiale da GitHub, verifica SHA-256 e manifest, crea staging e backup dei file, preserva <code>jisshi-config.php</code>, <code>jisshi-storage/</code> e database, sostituisce i file applicativi e consente rollback. Se l’hosting blocca il download HTTPS, carica manualmente lo ZIP ufficiale e il suo SHA-256.</div>'
        .'<div class="action-row"><form method="post" action="index.php">'.csrf_field().'<input type="hidden" name="action" value="bootstrap_update"><button class="btn primary" type="submit">Scarica e installa aggiornamento da GitHub</button></form></div>'
        .'<form method="post" action="index.php" enctype="multipart/form-data" class="mt-4"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="bootstrap_upload_update">'
        .'<label>ZIP release ufficiale<input type="file" name="package" accept=".zip,application/zip" required></label>'
        .'<label>SHA-256 atteso<input name="sha256" pattern="[A-Fa-f0-9]{64}" required autocomplete="off" placeholder="64 caratteri esadecimali"></label></div>'
        .'<div class="actions"><span class="muted">Fallback manuale: il pacchetto viene comunque verificato prima dell’estrazione.</span><button class="btn secondary" type="submit">Verifica e installa ZIP</button></div></form>'
        .'<p class="muted mt-3">Backup completo, ripristino, token cron e manutenzione globale sono riservati al superadmin. Guida: <code>docs/operations/updating.md</code>.</p>'
        .'<p><strong>URL manutenzione</strong><br><code>'.h($base.'?route=maintenance').'</code></p><p><strong>Header cron</strong><br><code>X-Jisshi-Cron: '.h($config['cron_token']).'</code></p>'
        .'<div class="action-row"><form method="post">'.csrf_field().'<input type="hidden" name="action" value="run_maintenance"><button class="btn primary">Esegui manutenzione ora</button></form>'
        .'<form method="post" action="?route=backup">'.csrf_field().'<button class="btn secondary">Scarica backup completo</button></form></div>'
        .'<form method="post" class="mt-4"><div class="form">'.csrf_field().'<input type="hidden" name="action" value="set_cron_mode"><label>Modalità manutenzione<select name="cron_mode"><option value="none"'.($mode==='none'?' selected':'').'>Senza cron</option><option value="cronjob"'.($mode==='cronjob'?' selected':'').'>cron-job.org</option><option value="hosting"'.($mode==='hosting'?' selected':'').'>Cron hosting</option></select></label></div><div class="actions"><span></span><button class="btn secondary">Salva modalità</button></div></form>'
        .'<h3>Ripristino backup completo</h3><form method="post" enctype="multipart/form-data">'.csrf_field().'<input type="hidden" name="action" value="restore_backup"><label>File backup JSON<input type="file" name="backup" accept="application/json,.json" required></label><label class="checkbox mt-3"><input type="checkbox" name="confirm" value="1" required> Confermo: i dati attuali verranno sostituiti</label><div class="actions"><span></span><button class="btn danger">Ripristina backup</button></div></form></section>';

    $audit=fetch_all($pdo,'SELECT a.*,i.name identity_name,t.name tenant_name FROM '.table($config,'audit').' a LEFT JOIN '.table($config,'identities').' i ON i.id=a.identity_id LEFT JOIN '.table($config,'tenants').' t ON t.id=a.tenant_id ORDER BY a.created_at DESC LIMIT 30');
    $body.='<section class="section"><h2>Audit piattaforma</h2><div class="table-wrap"><table><thead><tr><th scope="col">Quando</th><th scope="col">Utente</th><th scope="col">Scuola</th><th scope="col">Azione</th><th scope="col">Dettagli</th></tr></thead><tbody>';
    foreach($audit as $a)$body.='<tr><td>'.h($a['created_at']).'</td><td>'.h($a['identity_name']?:'Sistema').'</td><td>'.h($a['tenant_name']?:'Piattaforma').'</td><td>'.h($a['action']).'</td><td>'.h($a['details']).'</td></tr>';
    return $body.'</tbody></table></div></section>';
}

function handle_platform_action(PDO $pdo, array $config, array $user): void {
    require_csrf();
    $action=(string)($_POST['action']??'');
    try {
        if ($action==='logout') {
            $_SESSION=[]; if(ini_get('session.use_cookies')){ $cp=session_get_cookie_params(); setcookie(session_name(),'',time()-42000,$cp['path'],$cp['domain'],$cp['secure'],$cp['httponly']); } session_destroy(); redirect('?page=login');
        }
        if ($action==='switch_context') {
            $id=(int)($_POST['membership_id']??-1);
            if ($id===0) {
                require_superadmin($pdo,$config,$user);
                $_SESSION['context_mode']='platform'; unset($_SESSION['membership_id']);
                session_regenerate_id(true); rotate_csrf(); redirect('?page=platform');
            }
            $allowed=false;
            foreach(memberships($pdo,$config,(int)$user['id']) as $m) {
                if((int)$m['id']===$id && ($m['tenant_status']??'active')==='active'){$_SESSION['membership_id']=$id;$_SESSION['context_mode']='tenant';$allowed=true;}
            }
            if(!$allowed) throw new ValidationException('Scuola o ruolo non disponibile per il tuo account.');
            session_regenerate_id(true); rotate_csrf(); redirect('?page=dashboard');
        }
        require_superadmin($pdo,$config,$user);
        switch($action){
            case 'create_school':
                $name=clean_text($_POST['name']??'',190,'Nome scuola');
                $code=strtoupper(clean_text($_POST['code']??'',30,'Codice scuola'));
                if(!preg_match('/^[A-Z0-9_-]+$/',$code)) throw new ValidationException('Codice scuola non valido.');
                $type=(string)($_POST['type']??'statale');
                if(!in_array($type,['statale','paritaria','privata'],true)) throw new ValidationException('Tipologia scuola non valida.');
                $levels=clean_text($_POST['levels']??'',500,'Ordini di scuola',false);
                $campuses=clean_text($_POST['campuses']??'',500,'Plessi',false);
                $adminName=clean_text($_POST['admin_name']??'',190,'Nome amministratore scuola');
                $adminEmail=valid_email((string)($_POST['admin_email']??''));
                if(fetch_one($pdo,'SELECT id FROM '.table($config,'tenants').' WHERE code=?',[$code])) throw new ValidationException('Esiste già una scuola con questo codice.');
                $existing=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$adminEmail]);
                if(!$existing) validate_password((string)($_POST['admin_password']??''));
                $pdo->beginTransaction();
                execute_sql($pdo,'INSERT INTO '.table($config,'tenants').' (name,code,type,status,is_demo,levels,campuses,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)',[$name,$code,$type,'active',0,$levels,$campuses,now(),now()]);
                $tenantId=(int)$pdo->lastInsertId();
                $adminId=$existing?(int)$existing['id']:create_identity($pdo,$config,$adminEmail,(string)$_POST['admin_password'],$adminName);
                add_membership($pdo,$config,$adminId,$tenantId,'admin','Amministratore scuola');
                audit($pdo,$config,$tenantId,(int)$user['id'],'school_created',$code);
                $pdo->commit();
                flash('Scuola creata: '.$name.'.'); redirect('?page=platform#schools');
            case 'update_school':
                $tenantId=(int)($_POST['tenant_id']??0);
                $tenant=fetch_one($pdo,'SELECT * FROM '.table($config,'tenants').' WHERE id=?',[$tenantId]);
                if(!$tenant) throw new ValidationException('Scuola non trovata.');
                $name=clean_text($_POST['name']??'',190,'Nome scuola');
                $type=(string)($_POST['type']??'statale');
                if(!in_array($type,['statale','paritaria','privata'],true)) throw new ValidationException('Tipologia scuola non valida.');
                $levels=clean_text($_POST['levels']??'',500,'Ordini di scuola',false);
                $campuses=clean_text($_POST['campuses']??'',500,'Plessi',false);
                $status=(string)$tenant['status'];
                $statusAction=(string)($_POST['status_action']??'');
                if($statusAction==='suspend')$status='suspended';
                elseif($statusAction==='activate')$status='active';
                elseif($statusAction==='archive')$status='archived';
                elseif($statusAction!=='') throw new ValidationException('Azione stato non valida.');
                execute_sql($pdo,'UPDATE '.table($config,'tenants').' SET name=?,type=?,levels=?,campuses=?,status=?,updated_at=? WHERE id=?',[$name,$type,$levels,$campuses,$status,now(),$tenantId]);
                audit($pdo,$config,$tenantId,(int)$user['id'],'school_updated',tenant_status_label($status));
                flash('Scuola aggiornata: '.$name.' · '.tenant_status_label($status).'.'); redirect('?page=platform#schools');
            case 'install_demo':
                $created=seed_demo($pdo,$config);
                audit($pdo,$config,null,(int)$user['id'],'demo_installed',$created?'create':'reactivated');
                flash($created?'Scuola demo installata con dati inventati.':'Scuola demo già presente e riattivata.'); redirect('?page=platform#demo');
            case 'remove_demo':
                if(trim((string)($_POST['confirm']??''))!=='ELIMINA DEMO') throw new ValidationException('Scrivi ELIMINA DEMO per confermare.');
                $removed=remove_demo($pdo,$config);
                audit($pdo,$config,null,(int)$user['id'],'demo_removed',(string)$removed);
                flash($removed?'Demo rimossa. Le scuole reali non sono state toccate.':'Nessuna demo da rimuovere.'); redirect('?page=platform#demo');
            case 'run_maintenance':
                $result=process_jobs($pdo,$config,50,20);
                audit($pdo,$config,null,(int)$user['id'],'maintenance_run',(string)$result['processed']);
                flash('Manutenzione completata: '.$result['processed'].' lavori elaborati.'); redirect('?page=platform#system');
            case 'set_cron_mode':
                $mode=in_array($_POST['cron_mode']??'', ['none','cronjob','hosting'], true)?$_POST['cron_mode']:'none';
                setting($pdo,$config,'cron_mode',$mode);
                audit($pdo,$config,null,(int)$user['id'],'cron_mode_updated',$mode);
                flash('Modalità manutenzione aggiornata.'); redirect('?page=platform#system');
            case 'restore_backup':
                if(empty($_POST['confirm'])) throw new ValidationException('Conferma di ripristino mancante.');
                if(empty($_FILES['backup']['tmp_name'])||!is_uploaded_file($_FILES['backup']['tmp_name'])||($_FILES['backup']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new ValidationException('File backup non ricevuto.');
                if((int)($_FILES['backup']['size']??0)>10*1024*1024) throw new ValidationException('Backup troppo grande: massimo 10 MB.');
                try { $data=json_decode((string)file_get_contents($_FILES['backup']['tmp_name']),true,64,JSON_THROW_ON_ERROR); }
                catch(JsonException) { throw new ValidationException('Backup non valido.'); }
                if(!is_array($data)||($data['app']??'')!=='jisshi'||!isset($data['tables'])||!is_array($data['tables'])) throw new ValidationException('Backup non valido.');
                restore_backup($pdo,$config,$data['tables']);
                create_schema($pdo,$config);
                audit($pdo,$config,null,(int)$user['id'],'backup_restored','');
                flash('Backup completo ripristinato.'); redirect('?page=platform#system');
            default:
                throw new ValidationException('Azione piattaforma non riconosciuta.');
        }
    } catch(ValidationException $e){
        if($pdo->inTransaction())$pdo->rollBack();
        flash($e->getMessage(),'error'); redirect('?page=platform');
    } catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        error_log('Jisshi platform action failed: '.get_class($e));
        flash('Operazione non riuscita. Riprova o controlla i dati inseriti.','error'); redirect('?page=platform');
    }
}

function admin_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $body=page_header($context,'Gestione scuola');
    $body.='<div class="grid"><article class="tile"><small>Scuola</small><strong class="text-value">'.h($context['tenant_name']).'</strong><p>'.h($context['tenant_code']).'</p></article>'
        .'<article class="tile"><small>Ruolo</small><strong class="text-value">'.h(role_label($context['role'])).'</strong><p>Permessi limitati a questa scuola.</p></article>'
        .'<article class="tile"><small>Versione</small><strong>'.JISSHI_VERSION.'</strong><p>Backup completo e sistema: solo superadmin.</p></article></div>';
    if($context['role']==='admin'){
        $body.='<section class="section"><h2>Importazione CSV studenti</h2><p class="muted">Formato: <code>nome;cognome;classe</code>. La classe viene creata se non esiste.</p>'
            .'<form method="post" enctype="multipart/form-data">'.csrf_field().'<input type="hidden" name="action" value="import_students"><label>File CSV<input type="file" name="csv" accept=".csv,text/csv" required></label><div class="actions"><span></span><button class="btn primary">Importa studenti</button></div></form></section>';
        $body.='<section class="section"><h2>Esportazione scuola</h2><p class="muted">Esporta solo gli studenti di questa scuola. Il backup completo della piattaforma è riservato al superadmin.</p>'
            .'<form method="post" action="?route=export_students">'.csrf_field().'<button class="btn secondary" type="submit">Esporta studenti CSV</button></form></section>';
    }
    if($context['role']!=='admin') return $body;
    $audit=fetch_all($pdo,'SELECT a.*,i.name identity_name FROM '.table($config,'audit').' a LEFT JOIN '.table($config,'identities').' i ON i.id=a.identity_id WHERE a.tenant_id=? ORDER BY a.created_at DESC LIMIT 30',[$tenant]);
    $body.='<section class="section"><h2>Audit scuola</h2><div class="table-wrap"><table><thead><tr><th scope="col">Quando</th><th scope="col">Utente</th><th scope="col">Azione</th><th scope="col">Dettagli</th></tr></thead><tbody>';
    foreach($audit as $a)$body.='<tr><td>'.h($a['created_at']).'</td><td>'.h($a['identity_name']?:'Sistema').'</td><td>'.h($a['action']).'</td><td>'.h($a['details']).'</td></tr>';
    return $body.'</tbody></table></div></section>';
}

function require_admin(array $context): void { if($context['role']!=='admin'){http_response_code(403);exit('Permesso negato.');} }
function require_manage(array $context): void { if(!can_manage($context)){http_response_code(403);exit('Permesso negato.');} }
function require_teacher_or_manage(array $context): void { if(!can_manage($context)&&!is_teacher($context)){http_response_code(403);exit('Permesso negato.');} }

function handle_action(PDO $pdo, array $config, array $user, array $context): void {
    require_csrf();
    $action=(string)($_POST['action']??'');
    $tenant=(int)$context['tenant_id'];
    try {
        switch($action){
            case 'logout': $_SESSION=[]; if(ini_get('session.use_cookies')){ $cp=session_get_cookie_params(); setcookie(session_name(),'',time()-42000,$cp['path'],$cp['domain'],$cp['secure'],$cp['httponly']); } session_destroy(); redirect('?page=login');
            case 'switch_context':
                $id=(int)($_POST['membership_id']??0);
                if($id===0 && is_superadmin($pdo,$config,(int)$user['id'])){
                    $_SESSION['context_mode']='platform'; unset($_SESSION['membership_id']);
                    session_regenerate_id(true); rotate_csrf(); redirect('?page=platform');
                }
                $allowed=false; foreach(memberships($pdo,$config,(int)$user['id']) as $m) if((int)$m['id']===$id && ($m['tenant_status']??'active')==='active'){$_SESSION['membership_id']=$id;$_SESSION['context_mode']='tenant';$allowed=true;}
                if(!$allowed) throw new ValidationException('Scuola o ruolo non disponibile per il tuo account.');
                session_regenerate_id(true); rotate_csrf();
                redirect('?page=dashboard');
            case 'create_class':
                require_manage($context);
                execute_sql($pdo,'INSERT INTO '.table($config,'classes').' (tenant_id,name,level) VALUES (?,?,?)',[$tenant,clean_text($_POST['name']??'',80,'Nome classe'),clean_text($_POST['level']??'',80,'Livello',false)]);
                flash('Classe creata.'); redirect('?page=classes');
            case 'create_subject':
                require_manage($context);
                execute_sql($pdo,'INSERT INTO '.table($config,'subjects').' (tenant_id,name) VALUES (?,?)',[$tenant,clean_text($_POST['name']??'',120,'Materia')]);
                flash('Materia creata.'); redirect('?page=classes');
            case 'create_student':
                require_manage($context);
                $classId=(int)($_POST['class_id']??0);
                if($classId && !fetch_one($pdo,'SELECT id FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$classId,$tenant])) throw new ValidationException('Classe non trovata in questa scuola.');
                execute_sql($pdo,'INSERT INTO '.table($config,'students').' (tenant_id,class_id,first_name,last_name) VALUES (?,?,?,?)',[$tenant,$classId?:null,clean_text($_POST['first_name']??'',100,'Nome'),clean_text($_POST['last_name']??'',100,'Cognome')]);
                flash('Studente aggiunto.'); redirect('?page=people');
            case 'create_user':
                require_manage($context);
                $role=(string)($_POST['role']??'');
                if(!in_array($role,['admin','secretary','teacher','parent','student'],true)) throw new ValidationException('Ruolo non valido.');
                if(in_array($role,['admin','secretary'],true)) require_admin($context);
                $email=valid_email((string)($_POST['email']??''));
                $name=clean_text($_POST['name']??'',190,'Nome completo');
                $existing=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$email]);
                if($existing){ $id=(int)$existing['id']; }
                else { validate_password((string)($_POST['password']??'')); $id=create_identity($pdo,$config,$email,(string)$_POST['password'],$name); }
                add_membership($pdo,$config,$id,$tenant,$role,role_label($role));
                audit($pdo,$config,$tenant,(int)$user['id'],'user_role_assigned',$role);
                flash('Utente collegato con ruolo '.role_label($role).'.'); redirect('?page=people');
            case 'create_lesson':
                require_teacher_or_manage($context);
                $teacherId=is_teacher($context)?(int)$user['id']:(int)($_POST['teacher_id']??0);
                $classId=(int)($_POST['class_id']??0); $subjectId=(int)($_POST['subject_id']??0);
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$classId,$tenant])) throw new ValidationException('Classe non trovata in questa scuola.');
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'subjects').' WHERE id=? AND tenant_id=?',[$subjectId,$tenant])) throw new ValidationException('Materia non trovata in questa scuola.');
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=? AND role="teacher"',[$tenant,$teacherId])) throw new ValidationException('Docente non trovato in questa scuola.');
                if(is_teacher($context) && !fetch_one($pdo,'SELECT id FROM '.table($config,'assignments').' WHERE tenant_id=? AND identity_id=? AND class_id=? AND subject_id=?',[$tenant,$teacherId,$classId,$subjectId])) throw new ValidationException('Non sei assegnato a questa classe e materia.');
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
                if(is_teacher($context)&&(int)$lesson['teacher_id']!==(int)$user['id']) throw new ValidationException('Puoi compilare solo le tue lezioni.');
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
                if(is_teacher($context) && !fetch_one($pdo,'SELECT id FROM '.table($config,'assignments').' WHERE tenant_id=? AND identity_id=? AND class_id=? AND subject_id=?',[$tenant,(int)$user['id'],(int)$student['class_id'],$subjectId])) throw new ValidationException('Non sei assegnato a questo studente e materia.');
                $gradeDate=valid_date((string)($_POST['grade_date']??date('Y-m-d')),'Data valutazione');
                execute_sql($pdo,'INSERT INTO '.table($config,'grades').' (tenant_id,student_id,subject_id,teacher_id,grade_date,value,description,published) VALUES (?,?,?,?,?,?,?,?)',
                    [$tenant,(int)$student['id'],$subjectId,(int)$user['id'],$gradeDate,clean_text($_POST['value']??'',20,'Valutazione'),clean_text($_POST['description']??'',255,'Descrizione',false),empty($_POST['published'])?0:1]);
                flash('Valutazione registrata.'); redirect('?page=grades');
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
            case 'import_students':
                require_manage($context);
                if(empty($_FILES['csv']['tmp_name'])||!is_uploaded_file($_FILES['csv']['tmp_name'])||($_FILES['csv']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new ValidationException('File CSV non ricevuto.');
                if((int)($_FILES['csv']['size']??0)>2*1024*1024) throw new ValidationException('File CSV troppo grande: massimo 2 MB.');
                $handle=fopen($_FILES['csv']['tmp_name'],'r'); if(!$handle) throw new ValidationException('Impossibile leggere il CSV.');
                $imported=0; $rows=0;
                $pdo->beginTransaction();
                try {
                    while(($row=fgetcsv($handle,4096,';'))!==false){
                        if(++$rows>5001) throw new ValidationException('File CSV troppo grande: massimo 5000 studenti.');
                        if(count($row)<3) $row=str_getcsv(implode(';',$row),',');
                        if(count($row)<3) continue;
                        [$first,$last,$className]=array_map('trim',array_slice($row,0,3));
                        if(strtolower($first)==='nome') continue;
                        $first=clean_text($first,100,'Nome studente'); $last=clean_text($last,100,'Cognome studente'); $className=clean_text($className,80,'Classe');
                        execute_sql($pdo,'INSERT INTO '.table($config,'classes').' (tenant_id,name,level) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)',[$tenant,$className,'']);
                        $classId=(int)$pdo->lastInsertId();
                        execute_sql($pdo,'INSERT INTO '.table($config,'students').' (tenant_id,class_id,first_name,last_name) VALUES (?,?,?,?)',[$tenant,$classId,$first,$last]);
                        $imported++;
                    }
                    $pdo->commit();
                } finally { fclose($handle); }
                audit($pdo,$config,$tenant,(int)$user['id'],'students_imported',(string)$imported);
                flash('Importati '.$imported.' studenti.'); redirect('?page=admin');
            default:
                throw new ValidationException('Azione non riconosciuta.');
        }
    } catch(ValidationException $e){
        if($pdo->inTransaction()) $pdo->rollBack();
        flash($e->getMessage(),'error');
        redirect('?page='.urlencode((string)($_GET['page']??'dashboard')));
    } catch(Throwable $e){
        if($pdo->inTransaction()) $pdo->rollBack();
        error_log('Jisshi action failed: ' . get_class($e));
        flash('Operazione non riuscita. Riprova o contatta l’amministratore.','error');
        redirect('?page='.urlencode((string)($_GET['page']??'dashboard')));
    }
}

function backup_tables(): array {
    return ['settings','identities','platform_roles','tenants','memberships','classes','subjects','students','guardians','assignments','lessons','attendance','grades','communications','communication_reads','justifications','colloqui_slots','colloqui_bookings','jobs','audit'];
}
function backup_columns(): array {
    return [
        'settings'=>['k','v'], 'identities'=>['id','email','password_hash','name','is_demo','created_at'], 'platform_roles'=>['identity_id','role','created_at'],
        'tenants'=>['id','name','code','type','status','is_demo','levels','campuses','created_at','updated_at'], 'memberships'=>['id','identity_id','tenant_id','role','label'],
        'classes'=>['id','tenant_id','name','level'], 'subjects'=>['id','tenant_id','name'],
        'students'=>['id','tenant_id','class_id','identity_id','first_name','last_name','birth_date'],
        'guardians'=>['id','tenant_id','identity_id','student_id','relation'],
        'assignments'=>['id','tenant_id','identity_id','class_id','subject_id'],
        'lessons'=>['id','tenant_id','class_id','subject_id','teacher_id','lesson_date','starts_at','ends_at','topic','homework','notes','signed_at'],
        'attendance'=>['id','tenant_id','lesson_id','student_id','status','note'],
        'grades'=>['id','tenant_id','student_id','subject_id','teacher_id','grade_date','value','description','published'],
        'communications'=>['id','tenant_id','class_id','author_id','title','body','created_at'],
        'communication_reads'=>['communication_id','identity_id','read_at'],
        'justifications'=>['id','tenant_id','student_id','guardian_id','date_from','date_to','reason','status','created_at'],
        'colloqui_slots'=>['id','tenant_id','teacher_id','starts_at','location'],
        'colloqui_bookings'=>['id','tenant_id','slot_id','guardian_id','student_id'],
        'jobs'=>['id','type','payload','run_at','status','attempts','locked_until','last_error','created_at'],
        'audit'=>['id','tenant_id','identity_id','action','details','created_at'],
    ];
}
function restore_backup(PDO $pdo,array $config,array $tables): void {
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

$route=(string)($_GET['route']??'');
if($route==='manifest'){
    header('Content-Type: application/manifest+json; charset=utf-8');
    echo json_encode(['name'=>'Jisshi','short_name'=>'Jisshi','start_url'=>'?page=dashboard','display'=>'standalone','background_color'=>'#f3f5f8','theme_color'=>'#101c2e','icons'=>[]]);
    exit;
}
if($route==='sw.js'){
    header('Content-Type: application/javascript; charset=utf-8');
    echo "self.addEventListener('fetch',e=>{e.respondWith(fetch(e.request).catch(()=>new Response('Jisshi non è raggiungibile. Controlla la connessione.',{headers:{'Content-Type':'text/plain; charset=utf-8'}})))});";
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

if($route==='maintenance'){
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');header('Content-Type: application/json');echo json_encode(['ok'=>false,'error'=>'method_not_allowed']);exit;}
    $provided=(string)($_SERVER['HTTP_X_JISSHI_CRON']??'');
    $expected=(string)($config['cron_token']??'');
    if(strlen($expected)<32||!hash_equals($expected,$provided)){http_response_code(403);header('Content-Type: application/json');echo json_encode(['ok'=>false,'error'=>'forbidden']);exit;}
    $result=process_jobs($pdo,$config,50,20);
    header('Content-Type: application/json');echo json_encode(['ok'=>true]+$result);exit;
}

$demoEnabled=false;
try{
    $demoEnabled=setting($pdo,$config,'demo_enabled')==='1'
        && (int)$pdo->query('SELECT COUNT(*) FROM '.table($config,'tenants')." WHERE is_demo=1 AND status='active'")->fetchColumn()>0;
}catch(Throwable){}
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
    $ok=$identity && strlen($password)<=200 && password_verify($password,$hash);
    execute_sql($pdo,'INSERT INTO '.table($config,'login_attempts').' (identifier_hash,ip_hash,success,attempted_at) VALUES (?,?,?,?)',[$identifierHash,$ipHash,$ok?1:0,now()]);
    execute_sql($pdo,'DELETE FROM '.table($config,'login_attempts').' WHERE attempted_at<?',[date('Y-m-d H:i:s',time()-86400)]);
    if($ok){
        if(password_needs_rehash((string)$identity['password_hash'],PASSWORD_DEFAULT)){
            execute_sql($pdo,'UPDATE '.table($config,'identities').' SET password_hash=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),(int)$identity['id']]);
        }
        session_regenerate_id(true); rotate_csrf();
        $_SESSION['identity_id']=(int)$identity['id'];
        $_SESSION['authenticated_at']=time(); $_SESSION['last_activity']=time();
        unset($_SESSION['membership_id']);
        $superadmin=is_superadmin($pdo,$config,(int)$identity['id']);
        $_SESSION['context_mode']=$superadmin?'platform':'tenant';
        audit($pdo,$config,null,(int)$identity['id'],'login','');
        redirect($superadmin?'?page=platform':'?page=dashboard');
    }
    audit($pdo,$config,null,null,'login_failed','');
    login_page('Email o password non corrette.',$demoEnabled);exit;
}

$user=current_user($pdo,$config);
if(!$user){login_page('',$demoEnabled);exit;}
$superadmin=is_superadmin($pdo,$config,(int)$user['id']);
$memberships=memberships($pdo,$config,(int)$user['id']);
$context=current_context($memberships);
$page=(string)($_GET['page']??($superadmin?'platform':'dashboard'));
$platformMode=$superadmin && (($_SESSION['context_mode']??'')==='platform' || $page==='platform' || !$context);
if($page==='platform' && !$superadmin){
    http_response_code(403);
    layout('Permesso negato','<div class="install-wrap"><section class="card panel"><h2>Area riservata al superadmin</h2><p class="lead">Solo il superadmin può gestire scuole, demo e piattaforma.</p></section></div>',$user,$memberships,$context,false,false);
    exit;
}
if($platformMode) $_SESSION['context_mode']='platform';

opportunistic_maintenance($pdo,$config);

if($route==='backup'){
    require_superadmin($pdo,$config,$user);
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf(); audit($pdo,$config,null,(int)$user['id'],'backup_downloaded','');
    $tables=[];
    foreach(backup_tables() as $name)$tables[$name]=fetch_all($pdo,'SELECT * FROM '.table($config,$name));
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="jisshi-backup-'.date('Ymd-His').'.json"');
    echo json_encode(['app'=>'jisshi','version'=>JISSHI_VERSION,'created_at'=>now(),'tables'=>$tables],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
    exit;
}

if($route==='export_students'){
    require_admin($context);
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf(); audit($pdo,$config,(int)$context['tenant_id'],(int)$user['id'],'students_exported','');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="jisshi-studenti.csv"');
    $out=fopen('php://output','w');fputcsv($out,['nome','cognome','classe'],';');
    foreach(fetch_all($pdo,'SELECT s.first_name,s.last_name,c.name class_name FROM '.table($config,'students').' s LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id WHERE s.tenant_id=? ORDER BY s.last_name,s.first_name',[(int)$context['tenant_id']]) as $row)
        fputcsv($out,[csv_safe($row['first_name']),csv_safe($row['last_name']),csv_safe($row['class_name'])],';');
    fclose($out);exit;
}


if($_SERVER['REQUEST_METHOD']==='POST'){
    $postedAction=(string)($_POST['action']??'');
    $platformActions=['create_school','update_school','install_demo','remove_demo','run_maintenance','set_cron_mode','restore_backup'];
    if(in_array($postedAction,$platformActions,true) || $platformMode){
        handle_platform_action($pdo,$config,$user);
    }
    if(!$context){
        require_csrf();
        if($postedAction==='logout') handle_platform_action($pdo,$config,$user);
        http_response_code(403); exit('Nessuna scuola attiva collegata al tuo account.');
    }
    handle_action($pdo,$config,$user,$context);
}

if($platformMode){
    layout('Piattaforma',platform_page($pdo,$config,$user),$user,$memberships,null,true,true);
    exit;
}
if(!$context){
    $hasMemberships=count($memberships)>0;
    $title=$hasMemberships?'Scuola non attiva':'Nessuna scuola collegata';
    $text=$hasMemberships?'La scuola collegata al tuo account è sospesa o archiviata. Contatta l’amministratore della scuola.':'Chiedi alla segreteria di collegare il tuo account.';
    layout($title,'<div class="install-wrap"><section class="card panel"><h2>'.h($title).'</h2><p class="lead">'.h($text).'</p><form method="post">'.csrf_field().'<input type="hidden" name="action" value="logout"><button class="btn secondary">Esci</button></form></section></div>',$user,$memberships,null,false,$superadmin);
    exit;
}

$body=match($page){
    'classes'=>classes_page($pdo,$config,$context),
    'people'=>people_page($pdo,$config,$user,$context),
    'lessons'=>lessons_page($pdo,$config,$user,$context),
    'grades'=>grades_page($pdo,$config,$user,$context),
    'communications'=>communications_page($pdo,$config,$user,$context),
    'colloqui'=>colloqui_page($pdo,$config,$user,$context),
    'admin'=>admin_page($pdo,$config,$user,$context),
    default=>dashboard_page($pdo,$config,$user,$context),
};
$pageTitles=['dashboard'=>'Oggi','classes'=>'Classi e materie','people'=>'Persone','lessons'=>'Registro elettronico','grades'=>'Valutazioni','communications'=>'Comunicazioni','colloqui'=>'Colloqui','admin'=>'Gestione scuola'];
layout($pageTitles[$page]??'Oggi',$body,$user,$memberships,$context,false,$superadmin);
