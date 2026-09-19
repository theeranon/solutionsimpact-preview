<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
App\RateLimiter::check('public_verify', 120, 1);
$certNo=strtoupper(trim((string)input('cert')));$certificate=null;
if($certNo!==''){$s=db()->prepare("SELECT c.*,p.name AS project_name,p.project_code,r.cert_no AS replacement_cert_no FROM certificates c JOIN projects p ON p.id=c.project_id LEFT JOIN certificates r ON r.id=c.replacement_certificate_id WHERE c.cert_no=:cert AND c.status IN ('issued','issued_imported','voided') LIMIT 1");$s->execute(['cert'=>$certNo]);$certificate=$s->fetch()?:null;App\Audit::write('public_verify','certificate',$certificate['id']??$certNo,['found'=>(bool)$certificate]);}
$publicFields=setting('public_fields',['full_name','course_name','issue_date','certificate_type','project','instructor_name']);
render('public/verify',compact('certificate','certNo','publicFields')+['title'=>$certificate&&$certificate['status']!=='voided'?$certificate['cert_no'].' Verified':'Certificate Verification'],'public');
