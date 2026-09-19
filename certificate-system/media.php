<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
App\Permissions::require('templates.view');
$id=(int)input('template');
$statement=db()->prepare('SELECT background_path,background_mime FROM templates WHERE id=:id');$statement->execute(['id'=>$id]);$template=$statement->fetch();
if(!$template){http_response_code(404);exit;}
$base=realpath((string)config('uploads.directory'));$file=realpath((string)config('uploads.directory').'/'.basename($template['background_path']));
if(!$base||!$file||!str_starts_with($file,$base.DIRECTORY_SEPARATOR)||!is_file($file)||!in_array($template['background_mime'],['image/png','image/jpeg'],true)){http_response_code(404);exit;}
header('Content-Type: '.$template['background_mime']);header('Content-Length: '.filesize($file));header('Cache-Control: private, max-age=3600');readfile($file);
