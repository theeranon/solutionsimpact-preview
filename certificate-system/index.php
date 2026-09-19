<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
if(trim((string)input('cert'))!==''){redirect('verify.php?cert='.rawurlencode(trim((string)input('cert'))));}
render('public/home',['title'=>config('app.name')],'public');
