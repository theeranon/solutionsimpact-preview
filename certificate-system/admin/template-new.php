<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$user = App\Permissions::require('templates.manage');
$certificateTypes = setting_list('certificate_types', ['e-learning', 'workshop', 'skill qualification', 'certified rank']);
$fieldTypes = setting_list('template_field_types', ['learner_full_name', 'course_name', 'instructor_name', 'issue_date', 'cert_no', 'project_name', 'custom']);

if (request_method('POST')) {
    App\Csrf::verify();
    $pdo = db();
    $storedTarget = null;
    try {
        if (!isset($_FILES['background']) || $_FILES['background']['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Select a PNG or JPG file.');
        }
        $maxBytes = max(1024, (int) config('uploads.max_bytes', 10 * 1024 * 1024));
        if ((int) $_FILES['background']['size'] < 1 || (int) $_FILES['background']['size'] > $maxBytes) {
            throw new RuntimeException('Template file size is invalid.');
        }

        $tmpPath = (string) $_FILES['background']['tmp_name'];
        $imageInfo = @getimagesize($tmpPath);
        if (!is_array($imageInfo) || empty($imageInfo[0]) || empty($imageInfo[1])) {
            throw new RuntimeException('Template image cannot be decoded.');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpPath);
        $allowedMime = ['image/png' => 'png', 'image/jpeg' => 'jpg'];
        if (!isset($allowedMime[$mime]) || ($imageInfo['mime'] ?? '') !== $mime) {
            throw new RuntimeException('Only valid PNG and JPG templates are allowed.');
        }
        $pixelWidth = (int) $imageInfo[0];
        $pixelHeight = (int) $imageInfo[1];
        $maxDimension = max(1000, (int) config('uploads.max_dimension', 10000));
        $maxPixels = max(1000000, (int) config('uploads.max_pixels', 20000000));
        if ($pixelWidth > $maxDimension || $pixelHeight > $maxDimension || $pixelWidth * $pixelHeight > $maxPixels) {
            throw new RuntimeException('Template image dimensions are too large.');
        }

        $name = trim((string) input('name'));
        if ($name === '' || mb_strlen($name) > 190) {
            throw new RuntimeException('Template name is required and must not exceed 190 characters.');
        }
        $certificateType = (string) input('certificate_type');
        if (!in_array($certificateType, $certificateTypes, true)) {
            throw new RuntimeException('Certificate type is invalid.');
        }
        $orientation = (string) input('orientation', 'landscape');
        if (!in_array($orientation, ['landscape', 'portrait'], true)) {
            throw new RuntimeException('Orientation is invalid.');
        }
        [$pageWidth, $pageHeight] = $orientation === 'portrait' ? [210.0, 297.0] : [297.0, 210.0];
        $expectedRatio = $pageWidth / $pageHeight;
        $actualRatio = $pixelWidth / $pixelHeight;
        if (abs($actualRatio - $expectedRatio) / $expectedRatio > 0.025) {
            throw new RuntimeException('Image ratio does not match A4 ' . $orientation . '. Export the template at the correct orientation.');
        }

        $defaultFields = $orientation === 'portrait' ? [
            ['key' => 'learner_full_name', 'label' => 'Learner Full Name', 'x_mm' => 25, 'y_mm' => 142, 'width_mm' => 160, 'font_size_pt' => 28, 'align' => 'center'],
            ['key' => 'course_name', 'label' => 'Course Name', 'x_mm' => 25, 'y_mm' => 104, 'width_mm' => 160, 'font_size_pt' => 16, 'align' => 'center'],
            ['key' => 'issue_date', 'label' => 'Issue Date', 'x_mm' => 50, 'y_mm' => 176, 'width_mm' => 110, 'font_size_pt' => 13, 'align' => 'center'],
            ['key' => 'cert_no', 'label' => 'CERT000913', 'x_mm' => 15, 'y_mm' => 270, 'width_mm' => 55, 'font_size_pt' => 11, 'align' => 'left'],
        ] : [
            ['key' => 'learner_full_name', 'label' => 'Learner Full Name', 'x_mm' => 60, 'y_mm' => 112, 'width_mm' => 177, 'font_size_pt' => 30, 'align' => 'center'],
            ['key' => 'course_name', 'label' => 'Course Name', 'x_mm' => 58, 'y_mm' => 72, 'width_mm' => 181, 'font_size_pt' => 16, 'align' => 'center'],
            ['key' => 'issue_date', 'label' => 'Issue Date', 'x_mm' => 96, 'y_mm' => 144, 'width_mm' => 105, 'font_size_pt' => 13, 'align' => 'center'],
            ['key' => 'cert_no', 'label' => 'CERT000913', 'x_mm' => 20, 'y_mm' => 183, 'width_mm' => 55, 'font_size_pt' => 11, 'align' => 'left'],
        ];
        $fields = App\TemplateFields::normalize($defaultFields, $pageWidth, $pageHeight, $fieldTypes);

        $uploadDirectory = rtrim((string) config('uploads.directory'), '/');
        if (!is_dir($uploadDirectory) || !is_writable($uploadDirectory)) {
            throw new RuntimeException('Template upload directory is not writable.');
        }
        $filename = bin2hex(random_bytes(16)) . '.' . $allowedMime[$mime];
        $target = $uploadDirectory . '/' . $filename;
        if (!move_uploaded_file($tmpPath, $target)) {
            throw new RuntimeException('Unable to store template file.');
        }
        $storedTarget = $target;
        @chmod($target, 0640);

        if (App\Database::driver() === 'sqlite') {
            $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
        } else {
            $pdo->beginTransaction();
        }
        $statement = $pdo->prepare('INSERT INTO templates (name,certificate_type,orientation,page_width_mm,page_height_mm,background_path,background_mime,fields_json,version,status,created_by,created_at,updated_at) VALUES (:name,:type,:orientation,:width,:height,:path,:mime,:fields,1,:status,:user,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)');
        $statement->execute([
            'name' => $name,
            'type' => $certificateType,
            'orientation' => $orientation,
            'width' => $pageWidth,
            'height' => $pageHeight,
            'path' => $filename,
            'mime' => $mime,
            'fields' => json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'status' => 'active',
            'user' => $user['id'],
        ]);
        $id = (int) $pdo->lastInsertId();
        App\Audit::required($pdo, 'create_template', 'template', $id);
        $pdo->commit();
        redirect('admin/template-edit.php?id=' . $id);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (is_string($storedTarget) && is_file($storedTarget)) {
            @unlink($storedTarget);
        }
        if (!$exception instanceof RuntimeException) {
            error_log('Template upload failed: ' . $exception->getMessage());
        }
        flash('error', $exception instanceof RuntimeException ? $exception->getMessage() : 'Unable to upload the template.');
        redirect('admin/template-new.php');
    }
}

render('admin/template-new', compact('certificateTypes') + ['title' => 'Upload Template']);
