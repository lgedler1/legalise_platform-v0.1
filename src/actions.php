<?php

declare(strict_types=1);

function handle_request(): void
{
    $action = $_POST['action'] ?? $_GET['action'] ?? null;
    $page = (string) ($_GET['page'] ?? '');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
    }

    if ($action === 'login') {
        login_action();
    }

    if ($action === 'logout') {
        session_destroy();
        redirect('login');
    }

    if ($page === 'login' && $action === null) {
        return;
    }

    require_login();

    match ($action) {
        'save_client' => save_client(),
        'delete_client' => delete_client(),
        'save_case' => save_case(),
        'delete_case' => delete_case(),
        'save_task' => save_task(),
        'complete_task' => complete_task(),
        'delete_task' => delete_row('case_tasks', 'case', ['id' => (int) post('case_id')]),
        'save_private_data' => save_private_data(),
        'delete_private_data' => delete_row('case_private_data', 'case', ['id' => (int) post('case_id')]),
        'save_document' => save_document(),
        'delete_document' => delete_document(),
        'save_note' => save_note(),
        'delete_note' => delete_row('notes', 'notes'),
        'download_document' => download_document(),
        default => null,
    };
}

function delete_client(): void
{
    $id = (int) post('id', '0');
    $folder = client_folder_path($id);
    find_or_404('clients', $id);

    $stmt = db()->prepare('
        SELECT documents.file_path
        FROM documents
        LEFT JOIN cases ON cases.id = documents.case_id
        WHERE documents.client_id = ? OR cases.client_id = ?
    ');
    $stmt->execute([$id, $id]);

    foreach ($stmt->fetchAll() as $document) {
        delete_stored_file($document['file_path'] ?? null);
    }

    $stmt = db()->prepare('
        DELETE documents
        FROM documents
        LEFT JOIN cases ON cases.id = documents.case_id
        WHERE documents.client_id = ? OR cases.client_id = ?
    ');
    $stmt->execute([$id, $id]);

    $stmt = db()->prepare('DELETE FROM clients WHERE id = ?');
    $stmt->execute([$id]);
    delete_directory_tree($folder);

    flash('Cliente, expedientes y carpeta de documentos eliminados.');
    redirect('clients');
}

function login_action(): void
{
    $email = post('email', '');
    $password = post('password', '');
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify((string) $password, (string) $user['password_hash'])) {
        $_SESSION['user_id'] = $user['id'];
        redirect('dashboard');
    }

    flash('No se pudo iniciar sesion con esos datos.', 'error');
    redirect('login');
}

function save_client(): void
{
    $id = (int) post('id', '0');
    $data = [
        post('first_name', ''),
        post('last_name'),
        post('document_number'),
        post('phone'),
        post('email'),
        post('nationality'),
        post('address'),
        post('status', 'activo'),
        post('notes'),
    ];

    if ($data[0] === '') {
        flash('El nombre del cliente es obligatorio.', 'error');
        redirect('client_form', $id ? ['id' => $id] : []);
    }

    if ($id > 0) {
        $stmt = db()->prepare('
            UPDATE clients
            SET first_name = ?, last_name = ?, document_number = ?, phone = ?, email = ?,
                nationality = ?, address = ?, status = ?, notes = ?
            WHERE id = ?
        ');
        $stmt->execute([...$data, $id]);
        ensure_client_folder($id);
        flash('Cliente actualizado.');
        redirect('client', ['id' => $id]);
    }

    $stmt = db()->prepare('
        INSERT INTO clients
            (first_name, last_name, document_number, phone, email, nationality, address, status, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute($data);
    $clientId = (int) db()->lastInsertId();
    ensure_client_folder($clientId);
    flash('Cliente creado.');
    redirect('client', ['id' => $clientId]);
}

function save_case(): void
{
    $id = (int) post('id', '0');
    $clientId = (int) post('client_id', '0');
    $data = [
        $clientId,
        post('title', ''),
        post('case_type'),
        post('status', 'pendiente'),
        post('start_date') ?: null,
        post('deadline') ?: null,
        post('notes'),
    ];

    if ($clientId <= 0 || $data[1] === '') {
        flash('El expediente necesita cliente y titulo.', 'error');
        redirect('case_form', $id ? ['id' => $id] : ['client_id' => $clientId]);
    }

    if ($id > 0) {
        $stmt = db()->prepare('
            UPDATE cases
            SET client_id = ?, title = ?, case_type = ?, status = ?, start_date = ?, deadline = ?, notes = ?
            WHERE id = ?
        ');
        $stmt->execute([...$data, $id]);
        flash('Expediente actualizado.');
        redirect('case', ['id' => $id]);
    }

    $stmt = db()->prepare('
        INSERT INTO cases (client_id, title, case_type, status, start_date, deadline, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute($data);
    flash('Expediente creado.');
    redirect('case', ['id' => (int) db()->lastInsertId()]);
}

function delete_case(): void
{
    $id = (int) post('id', '0');
    $clientId = (int) post('client_id', '0');
    find_or_404('cases', $id);

    $stmt = db()->prepare('SELECT file_path FROM documents WHERE case_id = ?');
    $stmt->execute([$id]);

    foreach ($stmt->fetchAll() as $document) {
        delete_stored_file($document['file_path'] ?? null);
    }

    $stmt = db()->prepare('DELETE FROM documents WHERE case_id = ?');
    $stmt->execute([$id]);

    $stmt = db()->prepare('DELETE FROM cases WHERE id = ?');
    $stmt->execute([$id]);

    flash('Expediente eliminado con sus tareas, datos, notas y documentos.');
    redirect('client', ['id' => $clientId]);
}

function save_task(): void
{
    $id = (int) post('id', '0');
    $caseId = (int) post('case_id', '0');
    $status = post('status', 'pendiente');
    $completedAt = $status === 'completada' ? date('Y-m-d H:i:s') : null;
    $data = [
        $caseId,
        post('title', ''),
        post('description'),
        $status,
        post('priority', 'media'),
        post('due_date') ?: null,
        $completedAt,
    ];

    if ($caseId <= 0 || $data[1] === '') {
        flash('La tarea necesita expediente y titulo.', 'error');
        redirect('case', ['id' => $caseId]);
    }

    if ($id > 0) {
        $stmt = db()->prepare('
            UPDATE case_tasks
            SET case_id = ?, title = ?, description = ?, status = ?, priority = ?, due_date = ?,
                completed_at = CASE WHEN ? IS NULL THEN completed_at ELSE ? END
            WHERE id = ?
        ');
        $stmt->execute([...$data, $completedAt, $id]);
    } else {
        $stmt = db()->prepare('
            INSERT INTO case_tasks
                (case_id, title, description, status, priority, due_date, completed_at)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute($data);
    }

    flash('Tarea guardada.');
    redirect('case', ['id' => $caseId]);
}

function complete_task(): void
{
    $id = (int) post('id', '0');
    $caseId = (int) post('case_id', '0');
    $stmt = db()->prepare("UPDATE case_tasks SET status = 'completada', completed_at = CURRENT_TIMESTAMP WHERE id = ?");
    $stmt->execute([$id]);
    flash('Tarea completada.');
    redirect('case', ['id' => $caseId]);
}

function save_private_data(): void
{
    $id = (int) post('id', '0');
    $caseId = (int) post('case_id', '0');
    $value = post('value', '');
    $data = [
        $caseId,
        post('label', ''),
        $value === '' && $id > 0 ? null : encrypt_value((string) $value),
        post('data_type'),
        post('notes'),
    ];

    if ($caseId <= 0 || $data[1] === '') {
        flash('El dato sensible necesita expediente y nombre.', 'error');
        redirect('case', ['id' => $caseId]);
    }

    if ($id > 0) {
        if ($data[2] === null) {
            $stmt = db()->prepare('
                UPDATE case_private_data
                SET case_id = ?, label = ?, data_type = ?, notes = ?
                WHERE id = ?
            ');
            $stmt->execute([$caseId, $data[1], $data[3], $data[4], $id]);
        } else {
            $stmt = db()->prepare('
                UPDATE case_private_data
                SET case_id = ?, label = ?, value = ?, data_type = ?, notes = ?
                WHERE id = ?
            ');
            $stmt->execute([...$data, $id]);
        }
    } else {
        if ($value === '') {
            flash('El valor del dato sensible es obligatorio.', 'error');
            redirect('case', ['id' => $caseId]);
        }

        $stmt = db()->prepare('
            INSERT INTO case_private_data (case_id, label, value, data_type, notes)
            VALUES (?, ?, ?, ?, ?)
        ');
        $stmt->execute($data);
    }

    flash('Dato sensible guardado.');
    redirect('case', ['id' => $caseId]);
}

function save_document(): void
{
    $id = (int) post('id', '0');
    $caseId = (int) post('case_id', '0') ?: null;
    $clientId = (int) post('client_id', '0') ?: null;

    if (! $clientId && $caseId) {
        $case = find_or_404('cases', $caseId);
        $clientId = (int) $case['client_id'];
    }

    $uploaded = isset($_FILES['document_file']) && $clientId
        ? upload_document_file($_FILES['document_file'], $clientId)
        : null;
    $data = [
        $caseId,
        $clientId,
        post('title', ''),
        post('document_type'),
        post('status', 'entregado'),
        post('notes'),
    ];

    if ($data[2] === '') {
        flash('El documento necesita titulo.', 'error');
        redirect($caseId ? 'case' : 'documents', $caseId ? ['id' => $caseId] : []);
    }

    if ($id > 0) {
        $current = find_or_404('documents', $id);
        $stmt = db()->prepare('
            UPDATE documents
            SET case_id = ?, client_id = ?, title = ?, document_type = ?, status = ?, notes = ?,
                file_path = ?, original_name = ?
            WHERE id = ?
        ');
        $stmt->execute([
            ...$data,
            $uploaded['stored'] ?? $current['file_path'],
            $uploaded['original'] ?? $current['original_name'],
            $id,
        ]);

        if ($uploaded && ! empty($current['file_path'])) {
            delete_stored_file($current['file_path']);
        }
    } else {
        $stmt = db()->prepare('
            INSERT INTO documents
                (case_id, client_id, title, document_type, status, notes, file_path, original_name)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([...$data, $uploaded['stored'] ?? null, $uploaded['original'] ?? null]);
    }

    flash('Documento guardado.');
    redirect($caseId ? 'case' : 'documents', $caseId ? ['id' => $caseId] : []);
}

function delete_document(): void
{
    $id = (int) post('id', '0');
    $caseId = (int) post('case_id', '0') ?: null;
    $document = find_or_404('documents', $id);

    delete_stored_file($document['file_path'] ?? null);

    $stmt = db()->prepare('DELETE FROM documents WHERE id = ?');
    $stmt->execute([$id]);

    flash('Documento eliminado.');
    redirect($caseId ? 'case' : 'documents', $caseId ? ['id' => $caseId] : []);
}

function save_note(): void
{
    $clientId = (int) post('client_id', '0') ?: null;
    $caseId = (int) post('case_id', '0') ?: null;
    $content = post('content', '');

    if ($content === '') {
        flash('La nota no puede estar vacia.', 'error');
        redirect($caseId ? 'case' : 'client', ['id' => $caseId ?: $clientId]);
    }

    $stmt = db()->prepare('INSERT INTO notes (client_id, case_id, content) VALUES (?, ?, ?)');
    $stmt->execute([$clientId, $caseId, $content]);
    flash('Nota guardada.');
    redirect($caseId ? 'case' : 'client', ['id' => $caseId ?: $clientId]);
}

function delete_row(string $table, string $page, array $params = []): void
{
    $id = (int) post('id', '0');
    find_or_404($table, $id);
    $stmt = db()->prepare("DELETE FROM {$table} WHERE id = ?");
    $stmt->execute([$id]);
    flash('Registro eliminado.');
    redirect($page, $params);
}

function download_document(): void
{
    $id = (int) ($_GET['id'] ?? 0);
    $document = find_or_404('documents', $id);
    $stored = $document['file_path'] ?? null;
    $path = stored_file_path($stored);

    if (! $path || ! is_file($path)) {
        http_response_code(404);
        exit('Archivo no encontrado.');
    }

    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . addslashes((string) ($document['original_name'] ?: $document['title'])) . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}
