<?php
// config/app.php — cấu hình chung của website (tự nhận base_url theo thư mục chạy thực tế)
$docRoot = str_replace('\\', '/', rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\'));
$appRoot = str_replace('\\', '/', dirname(__DIR__));

$baseUrl = '/milk_tea_shop';
if ($docRoot !== '' && stripos($appRoot, $docRoot) === 0) {
    $relative = substr($appRoot, strlen($docRoot));
    $baseUrl = ($relative === false || $relative === '') ? '' : ('/' . ltrim($relative, '/'));
}

return array(
    'name'     => 'VAA THE TEA & COFFEE',
    'base_url' => $baseUrl,
);
