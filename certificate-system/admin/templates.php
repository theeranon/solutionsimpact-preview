<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';App\Permissions::require('templates.view');
$templates=current_template_library_rows();
render('admin/templates',compact('templates')+['title'=>'Templates']);
