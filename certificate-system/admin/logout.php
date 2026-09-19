<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
if (!request_method('POST')) { http_response_code(405); exit('Method not allowed.'); }
App\Csrf::verify();
App\Auth::logout();
redirect('admin/index.php');
