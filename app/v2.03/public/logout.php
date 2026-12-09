<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/auth.php';
web_start();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit; }
if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
end_session();
redirect('index.php');
