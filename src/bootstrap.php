<?php

declare(strict_types=1);

const BASE_PATH = __DIR__ . '/..';
const STORAGE_PATH = BASE_PATH . '/storage';
const UPLOAD_PATH = STORAGE_PATH . '/uploads';
const SESSION_PATH = STORAGE_PATH . '/sessions';
const DB_HOST = '127.0.0.1';
const DB_PORT = '3306';
const DB_NAME = 'legalise';
const DB_USER = 'root';
const DB_PASS = '';

if (! is_dir(STORAGE_PATH)) {
    mkdir(STORAGE_PATH, 0775, true);
}

if (! is_dir(SESSION_PATH)) {
    mkdir(SESSION_PATH, 0775, true);
}

if (! is_dir(UPLOAD_PATH)) {
    mkdir(UPLOAD_PATH, 0775, true);
}

session_save_path(SESSION_PATH);
session_start();

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    ensure_database_exists();

    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
        ]
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    migrate($pdo);

    return $pdo;
}

function ensure_database_exists(): void
{
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4',
        DB_USER,
        DB_PASS
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
}

function migrate(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            email VARCHAR(150) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS clients (
            id INT AUTO_INCREMENT PRIMARY KEY,
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(150),
            document_number VARCHAR(50),
            phone VARCHAR(30),
            email VARCHAR(150),
            nationality VARCHAR(100),
            address TEXT,
            status VARCHAR(30) NOT NULL DEFAULT 'activo',
            notes TEXT,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS cases (
            id INT AUTO_INCREMENT PRIMARY KEY,
            client_id INT NOT NULL,
            title VARCHAR(150) NOT NULL,
            case_type VARCHAR(100),
            status VARCHAR(50) NOT NULL DEFAULT 'pendiente',
            start_date DATE,
            deadline DATE,
            notes TEXT,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS case_tasks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            case_id INT NOT NULL,
            title VARCHAR(150) NOT NULL,
            description TEXT,
            status VARCHAR(50) NOT NULL DEFAULT 'pendiente',
            priority VARCHAR(30) NOT NULL DEFAULT 'media',
            due_date DATE,
            completed_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (case_id) REFERENCES cases(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS case_private_data (
            id INT AUTO_INCREMENT PRIMARY KEY,
            case_id INT NOT NULL,
            label VARCHAR(150) NOT NULL,
            value TEXT NOT NULL,
            data_type VARCHAR(50),
            notes TEXT,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (case_id) REFERENCES cases(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS documents (
            id INT AUTO_INCREMENT PRIMARY KEY,
            case_id INT NULL,
            client_id INT NULL,
            title VARCHAR(150) NOT NULL,
            document_type VARCHAR(100),
            file_path VARCHAR(255),
            original_name VARCHAR(255),
            status VARCHAR(50) NOT NULL DEFAULT 'entregado',
            notes TEXT,
            uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (case_id) REFERENCES cases(id) ON DELETE SET NULL,
            FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS notes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            client_id INT NULL,
            case_id INT NULL,
            content TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
            FOREIGN KEY (case_id) REFERENCES cases(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

    if ($count === 0) {
        $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
        $stmt->execute([
            'Administrador',
            'admin@legalise.local',
            password_hash('admin123', PASSWORD_DEFAULT),
        ]);
    }
}

function app_key(): string
{
    $path = STORAGE_PATH . '/app.key';

    if (! file_exists($path)) {
        file_put_contents($path, base64_encode(random_bytes(32)));
    }

    $key = base64_decode(trim((string) file_get_contents($path)), true);

    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException('La clave local de cifrado no es valida.');
    }

    return $key;
}

function encrypt_value(string $plain): string
{
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', app_key(), OPENSSL_RAW_DATA, $iv, $tag);

    if ($cipher === false) {
        throw new RuntimeException('No se pudo cifrar el dato sensible.');
    }

    return 'enc:' . base64_encode($iv . $tag . $cipher);
}

function decrypt_value(string $stored): string
{
    if (! str_starts_with($stored, 'enc:')) {
        return $stored;
    }

    $raw = base64_decode(substr($stored, 4), true);

    if ($raw === false || strlen($raw) < 29) {
        return '';
    }

    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', app_key(), OPENSSL_RAW_DATA, $iv, $tag);

    return $plain === false ? '' : $plain;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);

    return $stmt->fetch() ?: null;
}

function require_login(): void
{
    if (! current_user()) {
        redirect('login');
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = $_POST['_token'] ?? '';

    if (! is_string($token) || ! hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Formulario caducado. Vuelve atras e intentalo otra vez.');
    }
}

function redirect(string $page, array $params = []): never
{
    header('Location: ' . route_path($page, $params));
    exit;
}

function base_url(): string
{
    $script = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $base = rtrim($script, '/');

    return $base === '' ? '' : $base;
}

function route_path(string $page, array $params = []): string
{
    $id = (int) ($params['id'] ?? 0);

    $path = match ($page) {
        'login' => '/login',
        'dashboard' => '/panel',
        'clients' => '/clientes',
        'client_form' => $id > 0 ? "/clientes/{$id}/editar" : '/clientes/nuevo',
        'client' => "/clientes/{$id}",
        'case_form' => $id > 0
            ? "/expedientes/{$id}/editar"
            : '/clientes/' . (int) ($params['client_id'] ?? 0) . '/expedientes/nuevo',
        'case' => "/expedientes/{$id}",
        'task_form' => "/tareas/{$id}/editar",
        'tasks' => '/tareas',
        'private_data_form' => "/datos-sensibles/{$id}/editar",
        'document_form' => "/documentos/{$id}/editar",
        'documents' => '/documentos',
        'download_document' => "/documentos/{$id}/descargar",
        default => '/panel',
    };

    return base_url() . $path;
}

function flash(string $message, string $type = 'ok'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return $flash;
}

function post(string $key, ?string $default = null): ?string
{
    $value = $_POST[$key] ?? $default;

    if ($value === null) {
        return null;
    }

    return trim((string) $value);
}

function find_or_404(string $table, int $id): array
{
    $allowed = ['clients', 'cases', 'case_tasks', 'case_private_data', 'documents', 'notes'];

    if (! in_array($table, $allowed, true)) {
        http_response_code(404);
        exit('No encontrado.');
    }

    $stmt = db()->prepare("SELECT * FROM {$table} WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (! $row) {
        http_response_code(404);
        exit('No encontrado.');
    }

    return $row;
}

function statuses(): array
{
    return ['pendiente', 'en proceso', 'bloqueada', 'completada', 'cancelada'];
}

function priorities(): array
{
    return ['baja', 'media', 'alta', 'urgente'];
}

function client_folder_name(array $client): string
{
    $name = trim((string) $client['first_name'] . ' ' . (string) ($client['last_name'] ?? ''));
    $slug = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?: 'cliente';
    $slug = trim($slug, '-');

    return sprintf('cliente-%04d-%s', (int) $client['id'], $slug ?: 'cliente');
}

function ensure_client_folder(int $clientId): string
{
    $client = find_or_404('clients', $clientId);
    $folder = client_folder_name($client);
    $path = UPLOAD_PATH . '/' . $folder;

    if (! is_dir($path)) {
        mkdir($path, 0775, true);
    }

    return $folder;
}

function client_folder_path(int $clientId): string
{
    $client = find_or_404('clients', $clientId);

    return UPLOAD_PATH . '/' . client_folder_name($client);
}

function stored_file_path(?string $stored): ?string
{
    if (! $stored) {
        return null;
    }

    return STORAGE_PATH . '/' . ltrim($stored, '/\\');
}

function is_inside_uploads(string $path): bool
{
    $uploads = realpath(UPLOAD_PATH);
    $target = realpath($path);

    return $uploads !== false
        && $target !== false
        && str_starts_with($target, $uploads);
}

function delete_stored_file(?string $stored): void
{
    $path = stored_file_path($stored);

    if ($path && is_file($path) && is_inside_uploads($path)) {
        unlink($path);
    }
}

function delete_directory_tree(string $path): void
{
    if (! is_dir($path) || ! is_inside_uploads($path)) {
        return;
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($items as $item) {
        if ($item->isDir()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }

    rmdir($path);
}

function upload_document_file(array $file, int $clientId): ?array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('No se pudo subir el documento.');
    }

    $original = basename((string) $file['name']);
    $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $safeName = bin2hex(random_bytes(16)) . ($extension ? ".{$extension}" : '');
    $folder = ensure_client_folder($clientId);
    $relativePath = 'uploads/' . $folder . '/' . $safeName;
    $target = STORAGE_PATH . '/' . $relativePath;

    if (! move_uploaded_file((string) $file['tmp_name'], $target)) {
        throw new RuntimeException('No se pudo guardar el documento.');
    }

    return ['stored' => $relativePath, 'original' => $original];
}
