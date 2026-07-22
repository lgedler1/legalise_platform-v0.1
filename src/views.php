<?php

declare(strict_types=1);

function render_app(): void
{
    $page = (string) ($_GET['page'] ?? (current_user() ? 'dashboard' : 'login'));

    if ($page === 'login') {
        render_login();
        return;
    }

    require_login();

    match ($page) {
        'clients' => render_clients(),
        'client' => render_client((int) ($_GET['id'] ?? 0)),
        'client_form' => render_client_form((int) ($_GET['id'] ?? 0)),
        'case' => render_case((int) ($_GET['id'] ?? 0)),
        'case_form' => render_case_form((int) ($_GET['id'] ?? 0), (int) ($_GET['client_id'] ?? 0)),
        'task_form' => render_task_form((int) ($_GET['id'] ?? 0)),
        'private_data_form' => render_private_data_form((int) ($_GET['id'] ?? 0)),
        'document_form' => render_document_form((int) ($_GET['id'] ?? 0)),
        'tasks' => render_tasks(),
        'documents' => render_documents(),
        default => render_dashboard(),
    };
}

function render_header(string $title): void
{
    $user = current_user();
    $flash = take_flash();
    ?>
    <!doctype html>
    <html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= e($title) ?> | Legalise</title>
        <link rel="stylesheet" href="<?= e(base_url()) ?>/assets/app.css">
    </head>
    <body>
        <div class="shell">
            <aside class="sidebar">
                <a class="brand" href="<?= e(route_path('dashboard')) ?>">
                    <span class="brand-mark">L</span>
                    <span>
                        <strong>Legalise</strong>
                        <small>Gestoria</small>
                    </span>
                </a>
                <nav>
                    <?= nav_link('dashboard', 'Panel') ?>
                    <?= nav_link('clients', 'Clientes') ?>
                    <?= nav_link('tasks', 'Tareas') ?>
                    <?= nav_link('documents', 'Documentos') ?>
                </nav>
                <form method="post" class="logout">
                    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="logout">
                    <button type="submit">Salir</button>
                </form>
            </aside>
            <main class="main">
                <header class="topbar">
                    <div>
                        <p class="eyebrow">Area privada</p>
                        <h1><?= e($title) ?></h1>
                    </div>
                    <div class="user-pill"><?= e($user['name'] ?? '') ?></div>
                </header>
                <?php if ($flash): ?>
                    <div class="flash <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
                <?php endif; ?>
    <?php
}

function render_footer(): void
{
    ?>
            </main>
        </div>
        <script src="<?= e(base_url()) ?>/assets/app.js"></script>
    </body>
    </html>
    <?php
}

function nav_link(string $page, string $label): string
{
    $current = (string) ($_GET['page'] ?? 'dashboard');
    $active = $current === $page ? 'active' : '';

    return '<a class="' . $active . '" href="' . e(route_path($page)) . '">' . e($label) . '</a>';
}

function render_login(): void
{
    $flash = take_flash();
    ?>
    <!doctype html>
    <html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Entrar | Legalise</title>
        <link rel="stylesheet" href="<?= e(base_url()) ?>/assets/app.css">
    </head>
    <body class="login-screen">
        <main class="login-panel">
            <div class="brand login-brand">
                <span class="brand-mark">L</span>
                <span>
                    <strong>Legalise</strong>
                    <small>Gestion de expedientes</small>
                </span>
            </div>
            <?php if ($flash): ?>
                <div class="flash <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>
            <form method="post" class="form-stack">
                <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="login">
                <label>Email
                    <input name="email" type="email" value="admin@legalise.local" required>
                </label>
                <label>Contrasena
                    <input name="password" type="password" value="admin123" required>
                </label>
                <button class="primary" type="submit">Entrar</button>
            </form>
            <p class="muted">Usuario inicial: admin@legalise.local / admin123</p>
        </main>
    </body>
    </html>
    <?php
}

function render_dashboard(): void
{
    render_header('Panel');

    $stats = [
        'Clientes' => db()->query('SELECT COUNT(*) FROM clients')->fetchColumn(),
        'Expedientes abiertos' => db()->query("SELECT COUNT(*) FROM cases WHERE status NOT IN ('completada', 'cancelada')")->fetchColumn(),
        'Tareas pendientes' => db()->query("SELECT COUNT(*) FROM case_tasks WHERE status NOT IN ('completada', 'cancelada')")->fetchColumn(),
        'Documentos' => db()->query('SELECT COUNT(*) FROM documents')->fetchColumn(),
    ];
    $tasks = db()->query("
        SELECT case_tasks.*, cases.title AS case_title, clients.first_name, clients.last_name
        FROM case_tasks
        JOIN cases ON cases.id = case_tasks.case_id
        JOIN clients ON clients.id = cases.client_id
        WHERE case_tasks.status NOT IN ('completada', 'cancelada')
        ORDER BY COALESCE(case_tasks.due_date, '9999-12-31'), case_tasks.priority DESC
        LIMIT 8
    ")->fetchAll();
    ?>
    <section class="stats-grid">
        <?php foreach ($stats as $label => $value): ?>
            <article class="stat">
                <span><?= e($label) ?></span>
                <strong><?= e((string) $value) ?></strong>
            </article>
        <?php endforeach; ?>
    </section>

    <section class="toolbar">
        <a class="primary" href="<?= e(route_path('client_form')) ?>">Nuevo cliente</a>
        <a class="secondary" href="<?= e(route_path('clients')) ?>">Ver clientes</a>
    </section>

    <section>
        <div class="section-title">
            <h2>Proximas tareas</h2>
            <a href="<?= e(route_path('tasks')) ?>">Ver todas</a>
        </div>
        <?= render_task_table($tasks) ?>
    </section>
    <?php
    render_footer();
}

function render_clients(): void
{
    render_header('Clientes');
    $q = trim((string) ($_GET['q'] ?? ''));
    $params = [];
    $where = '';

    if ($q !== '') {
        $where = "WHERE first_name LIKE ? OR last_name LIKE ? OR document_number LIKE ? OR email LIKE ?";
        $like = "%{$q}%";
        $params = [$like, $like, $like, $like];
    }

    $stmt = db()->prepare("SELECT * FROM clients {$where} ORDER BY created_at DESC");
    $stmt->execute($params);
    $clients = $stmt->fetchAll();
    ?>
    <section class="toolbar">
        <form class="search" method="get">
            <input name="q" placeholder="Buscar cliente, NIE, email..." value="<?= e($q) ?>">
            <button type="submit">Buscar</button>
        </form>
        <a class="primary" href="<?= e(route_path('client_form')) ?>">Nuevo cliente</a>
    </section>
    <section class="list">
        <?php foreach ($clients as $client): ?>
            <a class="row-card" href="<?= e(route_path('client', ['id' => (int) $client['id']])) ?>">
                <span>
                    <strong><?= e(trim($client['first_name'] . ' ' . ($client['last_name'] ?? ''))) ?></strong>
                    <small><?= e($client['document_number'] ?: 'Sin documento') ?></small>
                </span>
                <span><?= e($client['phone'] ?: $client['email'] ?: '') ?></span>
                <span class="badge"><?= e($client['status']) ?></span>
            </a>
        <?php endforeach; ?>
        <?php if (! $clients): ?>
            <div class="empty">No hay clientes todavia.</div>
        <?php endif; ?>
    </section>
    <?php
    render_footer();
}

function render_client(int $id): void
{
    $client = find_or_404('clients', $id);
    render_header(trim($client['first_name'] . ' ' . ($client['last_name'] ?? '')));

    $stmt = db()->prepare('SELECT * FROM cases WHERE client_id = ? ORDER BY created_at DESC');
    $stmt->execute([$id]);
    $cases = $stmt->fetchAll();

    $stmt = db()->prepare('SELECT * FROM notes WHERE client_id = ? AND case_id IS NULL ORDER BY created_at DESC');
    $stmt->execute([$id]);
    $notes = $stmt->fetchAll();
    ?>
    <section class="detail-grid">
        <article class="panel">
            <div class="section-title">
                <h2>Datos del cliente</h2>
                <span class="inline-actions">
                    <a href="<?= e(route_path('client_form', ['id' => $id])) ?>">Editar</a>
                    <?= delete_form_html('delete_client', $id, 'Eliminar cliente') ?>
                </span>
            </div>
            <dl class="details">
                <dt>Documento</dt><dd><?= e($client['document_number']) ?></dd>
                <dt>Telefono</dt><dd><?= e($client['phone']) ?></dd>
                <dt>Email</dt><dd><?= e($client['email']) ?></dd>
                <dt>Nacionalidad</dt><dd><?= e($client['nationality']) ?></dd>
                <dt>Carpeta</dt><dd><code><?= e('storage/uploads/' . client_folder_name($client)) ?></code></dd>
                <dt>Direccion</dt><dd><?= nl2br(e($client['address'])) ?></dd>
                <dt>Notas</dt><dd><?= nl2br(e($client['notes'])) ?></dd>
            </dl>
        </article>
        <article class="panel">
            <div class="section-title">
                <h2>Nuevo expediente</h2>
            </div>
            <?= case_form_html(null, $id) ?>
        </article>
    </section>

    <section>
        <div class="section-title">
            <h2>Expedientes</h2>
        </div>
        <div class="list">
            <?php foreach ($cases as $case): ?>
                <a class="row-card" href="<?= e(route_path('case', ['id' => (int) $case['id']])) ?>">
                    <span>
                        <strong><?= e($case['title']) ?></strong>
                        <small><?= e($case['case_type']) ?></small>
                    </span>
                    <span><?= e($case['deadline'] ? 'Limite ' . $case['deadline'] : '') ?></span>
                    <span class="badge"><?= e($case['status']) ?></span>
                </a>
            <?php endforeach; ?>
            <?php if (! $cases): ?>
                <div class="empty">Este cliente aun no tiene expedientes.</div>
            <?php endif; ?>
        </div>
    </section>

    <section class="detail-grid">
        <article class="panel">
            <div class="section-title"><h2>Nueva nota</h2></div>
            <?= note_form_html($id, null) ?>
        </article>
        <article class="panel">
            <div class="section-title"><h2>Notas</h2></div>
            <?= notes_html($notes) ?>
        </article>
    </section>
    <?php
    render_footer();
}

function render_client_form(int $id): void
{
    $client = $id ? find_or_404('clients', $id) : [];
    render_header($id ? 'Editar cliente' : 'Nuevo cliente');
    ?>
    <section class="panel narrow">
        <form method="post" class="form-grid">
            <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_client">
            <input type="hidden" name="id" value="<?= $id ?>">
            <?= input('Nombre', 'first_name', $client['first_name'] ?? '', true) ?>
            <?= input('Apellidos', 'last_name', $client['last_name'] ?? '') ?>
            <?= input('NIE / Pasaporte', 'document_number', $client['document_number'] ?? '') ?>
            <?= input('Telefono', 'phone', $client['phone'] ?? '') ?>
            <?= input('Email', 'email', $client['email'] ?? '', false, 'email') ?>
            <?= input('Nacionalidad', 'nationality', $client['nationality'] ?? '') ?>
            <?= input('Estado', 'status', $client['status'] ?? 'activo') ?>
            <?= textarea('Direccion', 'address', $client['address'] ?? '') ?>
            <?= textarea('Notas', 'notes', $client['notes'] ?? '') ?>
            <div class="form-actions">
                <button class="primary" type="submit">Guardar</button>
                <a class="secondary" href="<?= e($id ? route_path('client', ['id' => $id]) : route_path('clients')) ?>">Cancelar</a>
            </div>
        </form>
    </section>
    <?php
    render_footer();
}

function render_case(int $id): void
{
    $case = find_or_404('cases', $id);
    $client = find_or_404('clients', (int) $case['client_id']);
    render_header($case['title']);

    $stmt = db()->prepare('SELECT * FROM case_tasks WHERE case_id = ? ORDER BY status = "completada", COALESCE(due_date, "9999-12-31")');
    $stmt->execute([$id]);
    $tasks = $stmt->fetchAll();

    $stmt = db()->prepare('SELECT * FROM case_private_data WHERE case_id = ? ORDER BY created_at DESC');
    $stmt->execute([$id]);
    $privateData = $stmt->fetchAll();

    $stmt = db()->prepare('SELECT * FROM documents WHERE case_id = ? ORDER BY uploaded_at DESC');
    $stmt->execute([$id]);
    $documents = $stmt->fetchAll();

    $stmt = db()->prepare('SELECT * FROM notes WHERE case_id = ? ORDER BY created_at DESC');
    $stmt->execute([$id]);
    $notes = $stmt->fetchAll();
    ?>
    <section class="toolbar">
        <a class="secondary" href="<?= e(route_path('client', ['id' => (int) $client['id']])) ?>"><?= e($client['first_name'] . ' ' . ($client['last_name'] ?? '')) ?></a>
        <a class="secondary" href="<?= e(route_path('case_form', ['id' => $id])) ?>">Editar expediente</a>
        <?= delete_form_html('delete_case', $id, 'Eliminar expediente', ['client_id' => (int) $client['id']]) ?>
    </section>

    <section class="detail-grid">
        <article class="panel">
            <div class="section-title"><h2>Resumen</h2></div>
            <dl class="details">
                <dt>Tipo</dt><dd><?= e($case['case_type']) ?></dd>
                <dt>Estado</dt><dd><span class="badge"><?= e($case['status']) ?></span></dd>
                <dt>Inicio</dt><dd><?= e($case['start_date']) ?></dd>
                <dt>Limite</dt><dd><?= e($case['deadline']) ?></dd>
                <dt>Observaciones</dt><dd><?= nl2br(e($case['notes'])) ?></dd>
            </dl>
        </article>
        <article class="panel">
            <div class="section-title"><h2>Nueva tarea</h2></div>
            <?= task_form_html($id) ?>
        </article>
    </section>

    <section>
        <div class="section-title"><h2>Tareas</h2></div>
        <?= render_task_table($tasks, true) ?>
    </section>

    <section class="detail-grid">
        <article class="panel">
            <div class="section-title"><h2>Datos sensibles</h2></div>
            <?= private_data_html($privateData, $id) ?>
            <?= private_data_form_html($id) ?>
        </article>
        <article class="panel">
            <div class="section-title"><h2>Documentos</h2></div>
            <?= documents_html($documents) ?>
            <?= document_form_html($id, (int) $client['id']) ?>
        </article>
    </section>

    <section class="detail-grid">
        <article class="panel">
            <div class="section-title"><h2>Nueva nota</h2></div>
            <?= note_form_html((int) $client['id'], $id) ?>
        </article>
        <article class="panel">
            <div class="section-title"><h2>Notas</h2></div>
            <?= notes_html($notes) ?>
        </article>
    </section>
    <?php
    render_footer();
}

function render_case_form(int $id, int $clientId): void
{
    $case = $id ? find_or_404('cases', $id) : ['client_id' => $clientId];
    render_header($id ? 'Editar expediente' : 'Nuevo expediente');
    ?>
    <section class="panel narrow">
        <?= case_form_html($case, (int) $case['client_id']) ?>
    </section>
    <?php
    render_footer();
}

function render_task_form(int $id): void
{
    $task = find_or_404('case_tasks', $id);
    render_header('Editar tarea');
    ?>
    <section class="panel narrow">
        <?= task_form_html((int) $task['case_id'], $task) ?>
    </section>
    <?php
    render_footer();
}

function render_private_data_form(int $id): void
{
    $item = find_or_404('case_private_data', $id);
    render_header('Editar dato sensible');
    ?>
    <section class="panel narrow">
        <?= private_data_form_html((int) $item['case_id'], $item) ?>
    </section>
    <?php
    render_footer();
}

function render_document_form(int $id): void
{
    $document = find_or_404('documents', $id);
    render_header('Editar documento');
    ?>
    <section class="panel narrow">
        <?= document_form_html((int) ($document['case_id'] ?? 0), (int) ($document['client_id'] ?? 0), $document) ?>
    </section>
    <?php
    render_footer();
}

function render_tasks(): void
{
    render_header('Tareas');
    $tasks = db()->query("
        SELECT case_tasks.*, cases.title AS case_title, clients.first_name, clients.last_name
        FROM case_tasks
        JOIN cases ON cases.id = case_tasks.case_id
        JOIN clients ON clients.id = cases.client_id
        ORDER BY case_tasks.status = 'completada', COALESCE(case_tasks.due_date, '9999-12-31')
    ")->fetchAll();
    echo render_task_table($tasks, true);
    render_footer();
}

function render_documents(): void
{
    render_header('Documentos');
    $documents = db()->query('SELECT * FROM documents ORDER BY uploaded_at DESC')->fetchAll();
    echo documents_html($documents);
    render_footer();
}

function render_task_table(array $tasks, bool $showActions = false): string
{
    ob_start();
    ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Tarea</th>
                    <th>Estado</th>
                    <th>Prioridad</th>
                    <th>Vence</th>
                    <?php if ($showActions): ?><th></th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tasks as $task): ?>
                    <tr>
                        <td>
                            <strong><?= e($task['title']) ?></strong>
                            <small><?= e($task['case_title'] ?? $task['description'] ?? '') ?></small>
                        </td>
                        <td><span class="badge"><?= e($task['status']) ?></span></td>
                        <td><?= e($task['priority']) ?></td>
                        <td><?= e($task['due_date']) ?></td>
                        <?php if ($showActions): ?>
                            <td class="actions">
                                <a href="<?= e(route_path('task_form', ['id' => (int) $task['id']])) ?>">Editar</a>
                                <?php if ($task['status'] !== 'completada'): ?>
                                    <form method="post">
                                        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="complete_task">
                                        <input type="hidden" name="id" value="<?= (int) $task['id'] ?>">
                                        <input type="hidden" name="case_id" value="<?= (int) $task['case_id'] ?>">
                                        <button type="submit">Completar</button>
                                    </form>
                                <?php endif; ?>
                                <?= delete_form_html('delete_task', (int) $task['id'], 'Eliminar', ['case_id' => (int) $task['case_id']]) ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (! $tasks): ?>
                    <tr><td colspan="<?= $showActions ? 5 : 4 ?>" class="empty">No hay tareas.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    return (string) ob_get_clean();
}

function case_form_html(?array $case, int $clientId): string
{
    ob_start();
    ?>
    <form method="post" class="form-grid compact">
        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save_case">
        <input type="hidden" name="id" value="<?= (int) ($case['id'] ?? 0) ?>">
        <input type="hidden" name="client_id" value="<?= $clientId ?>">
        <?= input('Titulo', 'title', $case['title'] ?? '', true) ?>
        <?= input('Tipo', 'case_type', $case['case_type'] ?? '') ?>
        <?= select_input('Estado', 'status', statuses(), $case['status'] ?? 'pendiente') ?>
        <?= input('Inicio', 'start_date', $case['start_date'] ?? '', false, 'date') ?>
        <?= input('Limite', 'deadline', $case['deadline'] ?? '', false, 'date') ?>
        <?= textarea('Observaciones', 'notes', $case['notes'] ?? '') ?>
        <div class="form-actions"><button class="primary" type="submit">Guardar</button></div>
    </form>
    <?php
    return (string) ob_get_clean();
}

function task_form_html(int $caseId, ?array $task = null): string
{
    ob_start();
    ?>
    <form method="post" class="form-grid compact">
        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save_task">
        <input type="hidden" name="id" value="<?= (int) ($task['id'] ?? 0) ?>">
        <input type="hidden" name="case_id" value="<?= $caseId ?>">
        <?= input('Titulo', 'title', $task['title'] ?? '', true) ?>
        <?= textarea('Descripcion', 'description', $task['description'] ?? '') ?>
        <?= select_input('Estado', 'status', statuses(), $task['status'] ?? 'pendiente') ?>
        <?= select_input('Prioridad', 'priority', priorities(), $task['priority'] ?? 'media') ?>
        <?= input('Vencimiento', 'due_date', $task['due_date'] ?? '', false, 'date') ?>
        <div class="form-actions">
            <button class="primary" type="submit"><?= $task ? 'Guardar cambios' : 'Anadir tarea' ?></button>
            <?php if ($task): ?><a class="secondary" href="<?= e(route_path('case', ['id' => $caseId])) ?>">Cancelar</a><?php endif; ?>
        </div>
    </form>
    <?php
    return (string) ob_get_clean();
}

function private_data_html(array $items, int $caseId): string
{
    ob_start();
    ?>
    <div class="secret-list">
        <?php foreach ($items as $item): ?>
            <div class="secret-item">
                <span>
                    <strong><?= e($item['label']) ?></strong>
                    <small><?= e($item['data_type']) ?></small>
                </span>
                <code data-secret="<?= e(decrypt_value($item['value'])) ?>">********</code>
                <button type="button" data-toggle-secret>Mostrar</button>
                <a href="<?= e(route_path('private_data_form', ['id' => (int) $item['id']])) ?>">Editar</a>
                <?= delete_form_html('delete_private_data', (int) $item['id'], 'Eliminar', ['case_id' => $caseId]) ?>
            </div>
        <?php endforeach; ?>
        <?php if (! $items): ?><div class="empty">No hay datos sensibles guardados.</div><?php endif; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

function private_data_form_html(int $caseId, ?array $item = null): string
{
    ob_start();
    ?>
    <form method="post" class="form-grid compact">
        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save_private_data">
        <input type="hidden" name="id" value="<?= (int) ($item['id'] ?? 0) ?>">
        <input type="hidden" name="case_id" value="<?= $caseId ?>">
        <?= input('Nombre del dato', 'label', $item['label'] ?? '', true) ?>
        <?= input($item ? 'Nuevo valor si cambia' : 'Valor', 'value', '', ! $item) ?>
        <?= input('Tipo', 'data_type', $item['data_type'] ?? '') ?>
        <?= textarea('Notas', 'notes', $item['notes'] ?? '') ?>
        <div class="form-actions">
            <button class="primary" type="submit"><?= $item ? 'Guardar cambios' : 'Guardar dato' ?></button>
            <?php if ($item): ?><a class="secondary" href="<?= e(route_path('case', ['id' => $caseId])) ?>">Cancelar</a><?php endif; ?>
        </div>
    </form>
    <?php
    return (string) ob_get_clean();
}

function document_form_html(?int $caseId = null, ?int $clientId = null, ?array $document = null): string
{
    ob_start();
    ?>
    <form method="post" class="form-grid compact" enctype="multipart/form-data">
        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save_document">
        <input type="hidden" name="id" value="<?= (int) ($document['id'] ?? 0) ?>">
        <input type="hidden" name="case_id" value="<?= (int) $caseId ?>">
        <input type="hidden" name="client_id" value="<?= (int) $clientId ?>">
        <?= input('Titulo', 'title', $document['title'] ?? '', true) ?>
        <?= input('Tipo', 'document_type', $document['document_type'] ?? '') ?>
        <?= input('Estado', 'status', $document['status'] ?? 'entregado') ?>
        <label>Archivo<input type="file" name="document_file"></label>
        <?= textarea('Notas', 'notes', $document['notes'] ?? '') ?>
        <div class="form-actions">
            <button class="primary" type="submit"><?= $document ? 'Guardar cambios' : 'Guardar documento' ?></button>
            <?php if ($document): ?><a class="secondary" href="<?= e($caseId ? route_path('case', ['id' => $caseId]) : route_path('documents')) ?>">Cancelar</a><?php endif; ?>
        </div>
    </form>
    <?php
    return (string) ob_get_clean();
}

function documents_html(array $documents): string
{
    ob_start();
    ?>
    <div class="list tight">
        <?php foreach ($documents as $document): ?>
            <div class="row-card">
                <span>
                    <strong><?= e($document['title']) ?></strong>
                    <small><?= e($document['document_type'] ?: $document['original_name']) ?></small>
                </span>
                <span class="badge"><?= e($document['status']) ?></span>
                <?php if ($document['file_path']): ?>
                    <a href="<?= e(route_path('download_document', ['id' => (int) $document['id']])) ?>">Descargar</a>
                <?php endif; ?>
                <a href="<?= e(route_path('document_form', ['id' => (int) $document['id']])) ?>">Editar</a>
                <?= delete_form_html('delete_document', (int) $document['id'], 'Eliminar', ['case_id' => (int) ($document['case_id'] ?? 0)]) ?>
            </div>
        <?php endforeach; ?>
        <?php if (! $documents): ?><div class="empty">No hay documentos.</div><?php endif; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

function note_form_html(?int $clientId, ?int $caseId): string
{
    ob_start();
    ?>
    <form method="post" class="form-grid compact">
        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save_note">
        <input type="hidden" name="client_id" value="<?= (int) $clientId ?>">
        <input type="hidden" name="case_id" value="<?= (int) $caseId ?>">
        <?= textarea('Contenido', 'content', '', true) ?>
        <div class="form-actions"><button class="primary" type="submit">Guardar nota</button></div>
    </form>
    <?php
    return (string) ob_get_clean();
}

function notes_html(array $notes): string
{
    ob_start();
    ?>
    <div class="notes-list">
        <?php foreach ($notes as $note): ?>
            <article>
                <small><?= e($note['created_at']) ?></small>
                <p><?= nl2br(e($note['content'])) ?></p>
            </article>
        <?php endforeach; ?>
        <?php if (! $notes): ?><div class="empty">No hay notas.</div><?php endif; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

function input(string $label, string $name, ?string $value = '', bool $required = false, string $type = 'text'): string
{
    return '<label>' . e($label) . '<input name="' . e($name) . '" type="' . e($type) . '" value="' . e($value) . '"' . ($required ? ' required' : '') . '></label>';
}

function textarea(string $label, string $name, ?string $value = '', bool $required = false): string
{
    return '<label class="span-2">' . e($label) . '<textarea name="' . e($name) . '"' . ($required ? ' required' : '') . '>' . e($value) . '</textarea></label>';
}

function select_input(string $label, string $name, array $options, string $selected): string
{
    $html = '<label>' . e($label) . '<select name="' . e($name) . '">';

    foreach ($options as $option) {
        $html .= '<option value="' . e($option) . '"' . ($option === $selected ? ' selected' : '') . '>' . e(ucfirst($option)) . '</option>';
    }

    return $html . '</select></label>';
}

function delete_form_html(string $action, int $id, string $label, array $extra = []): string
{
    ob_start();
    ?>
    <form method="post" class="inline-delete" onsubmit="return confirm('Seguro que quieres eliminar este registro?');">
        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
        <?php foreach ($extra as $name => $value): ?>
            <input type="hidden" name="<?= e((string) $name) ?>" value="<?= e((string) $value) ?>">
        <?php endforeach; ?>
        <button type="submit" class="danger"><?= e($label) ?></button>
    </form>
    <?php
    return (string) ob_get_clean();
}
