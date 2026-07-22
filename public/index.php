<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/actions.php';
require __DIR__ . '/../src/views.php';

db();

$router = new Bramus\Router\Router();
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');

if ($basePath !== '') {
    $router->setBasePath($basePath);
}

function dispatch_page(string $page, array $params = []): void
{
    $_GET = array_merge($_GET, ['page' => $page], $params);
    handle_request();
    render_app();
}

$router->all('/', fn () => dispatch_page(current_user() ? 'dashboard' : 'login'));
$router->all('/login', fn () => dispatch_page('login'));
$router->post('/logout', fn () => dispatch_page('dashboard'));

$router->all('/panel', fn () => dispatch_page('dashboard'));
$router->all('/clientes', fn () => dispatch_page('clients'));
$router->all('/clientes/nuevo', fn () => dispatch_page('client_form'));
$router->all('/clientes/(\d+)', fn ($id) => dispatch_page('client', ['id' => (int) $id]));
$router->all('/clientes/(\d+)/editar', fn ($id) => dispatch_page('client_form', ['id' => (int) $id]));

$router->all('/clientes/(\d+)/expedientes/nuevo', fn ($clientId) => dispatch_page('case_form', ['client_id' => (int) $clientId]));
$router->all('/expedientes/(\d+)', fn ($id) => dispatch_page('case', ['id' => (int) $id]));
$router->all('/expedientes/(\d+)/editar', fn ($id) => dispatch_page('case_form', ['id' => (int) $id]));

$router->all('/tareas', fn () => dispatch_page('tasks'));
$router->all('/tareas/(\d+)/editar', fn ($id) => dispatch_page('task_form', ['id' => (int) $id]));

$router->all('/datos-sensibles/(\d+)/editar', fn ($id) => dispatch_page('private_data_form', ['id' => (int) $id]));

$router->all('/documentos', fn () => dispatch_page('documents'));
$router->all('/documentos/(\d+)/editar', fn ($id) => dispatch_page('document_form', ['id' => (int) $id]));
$router->get('/documentos/(\d+)/descargar', function ($id): void {
    $_GET['action'] = 'download_document';
    $_GET['id'] = (int) $id;
    handle_request();
});

$router->set404(fn () => dispatch_page('dashboard'));
$router->run();
