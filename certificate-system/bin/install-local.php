<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

if ((string) config('app.env') !== 'local' || App\Database::driver() !== 'sqlite') {
    fwrite(STDERR, "Local installer requires the local SQLite config.\n");
    exit(1);
}

$password = getenv('LOCAL_ADMIN_PASSWORD') ?: '';
if (strlen($password) < 12) {
    fwrite(STDERR, "Set LOCAL_ADMIN_PASSWORD to at least 12 characters.\n");
    exit(1);
}

db()->exec((string) file_get_contents(APP_ROOT . '/database/schema.sqlite.sql'));
$userCount = (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($userCount === 0) {
    $statement = db()->prepare('INSERT INTO users (email,full_name,password_hash,role,project_access_mode,status,created_at,updated_at) VALUES (:email,:name,:hash,:role,:access,:status,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)');
    $statement->execute(['email'=>'admin@solutionsimpact.com','name'=>'SolutionsIMPACT Admin','hash'=>password_hash($password,PASSWORD_DEFAULT),'role'=>'super_admin','access'=>'all','status'=>'active']);
}

$templateCount = (int) db()->query('SELECT COUNT(*) FROM templates')->fetchColumn();
if ($templateCount === 0) {
    $fields = [
        ['key'=>'learner_full_name','label'=>'Learner Full Name','x_mm'=>60,'y_mm'=>112,'width_mm'=>177,'font_size_pt'=>30,'align'=>'center'],
        ['key'=>'course_name','label'=>'AI FOR YOUTH (DSR)','x_mm'=>58,'y_mm'=>72,'width_mm'=>181,'font_size_pt'=>16,'align'=>'center'],
        ['key'=>'issue_date','label'=>'Issue Date','x_mm'=>96,'y_mm'=>144,'width_mm'=>105,'font_size_pt'=>13,'align'=>'center'],
        ['key'=>'cert_no','label'=>'CERT000913','x_mm'=>20,'y_mm'=>183,'width_mm'=>55,'font_size_pt'=>11,'align'=>'left'],
    ];
    db()->prepare('INSERT INTO templates (name,certificate_type,orientation,page_width_mm,page_height_mm,background_path,background_mime,fields_json,version,status,created_by,created_at,updated_at) VALUES (:name,:type,:orientation,297,210,:path,:mime,:fields,1,:status,1,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)')->execute(['name'=>'AI Youth Landscape','type'=>'e-learning','orientation'=>'landscape','path'=>'demo-ai-youth.png','mime'=>'image/png','fields'=>json_encode($fields,JSON_UNESCAPED_UNICODE),'status'=>'active']);
}

$projectCount = (int) db()->query('SELECT COUNT(*) FROM projects')->fetchColumn();
if ($projectCount === 0) {
    db()->prepare('INSERT INTO projects (project_code,name,certificate_type,course_name,instructor_name,issue_date,default_template_id,status,created_by,created_at,updated_at) VALUES (:code,:name,:type,:course,:instructor,:issue_date,1,:status,1,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)')->execute(['code'=>'PRJ-2026-0001','name'=>'AI Youth DSR','type'=>'e-learning','course'=>'AI FOR YOUTH (DSR) Foundation Level (4 Hours)','instructor'=>'SolutionsIMPACT Instructor','issue_date'=>'2026-07-30','status'=>'active']);
    $insert = db()->prepare('INSERT INTO participants (project_id,full_name,email,external_id,status,created_at,updated_at) VALUES (1,:name,:email,:external,:status,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)');
    foreach ([['Learner Full Name','learner@example.com','L001'],['Second Learner Name','second@example.com','L002'],['Pending Learner','pending@example.com','L003']] as [$name,$email,$external]) {
        $insert->execute(['name'=>$name,'email'=>$email,'external'=>$external,'status'=>'ready']);
    }
}

echo "Local database ready.\n";
