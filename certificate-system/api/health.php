<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
try{$driver=App\Database::driver();db()->query('SELECT 1');App\ApiAuth::respond(200,['ok'=>true,'service'=>'solutionsimpact-certificate','database'=>$driver,'time'=>date(DATE_ATOM)]);}catch(Throwable $e){App\ApiAuth::respond(503,['ok'=>false,'service'=>'solutionsimpact-certificate','error'=>'database_unavailable']);}
