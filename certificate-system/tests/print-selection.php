<?php
declare(strict_types=1);

$databaseFile = sys_get_temp_dir() . '/cert-print-' . bin2hex(random_bytes(6)) . '.sqlite';
define('APP_ROOT', dirname(__DIR__));
$GLOBALS['config'] = [
    'app' => ['timezone' => 'Asia/Bangkok', 'session_name' => 'cert_print_test'],
    'database' => ['dsn' => 'sqlite:' . $databaseFile, 'username' => null, 'password' => null, 'options' => []],
    'printing' => ['max_pack_size' => 100],
];
require APP_ROOT . '/app/helpers.php';
date_default_timezone_set('Asia/Bangkok');
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require APP_ROOT . '/app/' . substr($class, 4) . '.php';
    }
});
session_name('cert_print_test');
session_start();

$expectFailure = static function (callable $callback, string $message): void {
    try {
        $callback();
    } catch (RuntimeException) {
        return;
    }
    throw new RuntimeException($message);
};

try {
    db()->exec((string) file_get_contents(APP_ROOT . '/database/schema.sqlite.sql'));
    db()->exec("INSERT INTO users (email,full_name,password_hash,role,status) VALUES ('print@example.com','Print User','x','super_admin','active')");
    $_SESSION['user_id'] = 1;
    db()->exec("INSERT INTO settings (setting_key,setting_value,value_type) VALUES ('print_pack_limit','2','string'),('print_margin','none','string')");
    db()->exec("INSERT INTO templates (name,certificate_type,orientation,page_width_mm,page_height_mm,background_path,background_mime,fields_json,status) VALUES ('Print','workshop','landscape',297,210,'test.png','image/png','[]','active')");
    db()->prepare('UPDATE templates SET fields_json=:fields WHERE id=1')->execute(['fields' => json_encode([
        ['key' => 'learner_full_name', 'label' => 'Name', 'x_mm' => 20, 'y_mm' => 80, 'width_mm' => 100, 'font_size_pt' => 30, 'align' => 'center'],
    ], JSON_THROW_ON_ERROR)]);
    db()->exec("INSERT INTO projects (project_code,name,certificate_type,course_name,default_template_id,status) VALUES ('PRINT-1','Project One','workshop','Course',1,'active'),('PRINT-2','Project Two','workshop','Course',1,'active')");
    db()->exec("INSERT INTO certificates (cert_no,sequence_value,project_id,template_id,learner_full_name,course_name,issue_date,certificate_type,status) VALUES ('CERT1',1,1,1,'One','Course','2026-01-01','workshop','issued'),('CERT2',2,1,1,'Two','Course','2026-01-01','workshop','issued'),('CERT3',3,2,1,'Three','Course','2026-01-01','workshop','issued')");

    if (print_pack_limit() !== 2) {
        throw new RuntimeException('Configured print pack limit was not applied.');
    }
    $token = store_print_selection(1, [1, 2]);
    if (strlen($token) !== 48 || read_print_selection($token, 1) !== [1, 2]) {
        throw new RuntimeException('Session print selection was not stored correctly.');
    }
    if (count(certificate_print_rows(1, [1, 2])) !== 2) {
        throw new RuntimeException('Bounded print row loading failed.');
    }
    $certificates = certificate_print_rows(1, [1, 2]);
    $projectId = 1;
    $selection = $token;
    ob_start();
    require APP_ROOT . '/app/views/admin/print-pack.php';
    $printHtml = (string) ob_get_clean();
    if (!str_contains($printHtml, '@page landscape { size: A4 landscape; margin: 0; }')
        || !str_contains($printHtml, 'data-max-font-size="30"')
        || !str_contains($printHtml, 'fitDynamicFields')) {
        throw new RuntimeException('Configured print margin or long-name auto-fit was not rendered.');
    }

    $expectFailure(static fn() => store_print_selection(1, [1, 2, 3]), 'Oversized print selection was accepted.');
    $expectFailure(static fn() => read_print_selection($token, 2), 'Cross-project print token was accepted.');
    $expectFailure(static fn() => certificate_print_rows(1, [1, 3]), 'Cross-project certificate rows were returned.');

    $expired = store_print_selection(1, [1]);
    $_SESSION['_print_selections'][$expired]['created_at'] = time() - 1900;
    $expectFailure(static fn() => read_print_selection($expired, 1), 'Expired print token was accepted.');

    echo "Print selection security tests passed.\n";
} finally {
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    @unlink($databaseFile);
}
