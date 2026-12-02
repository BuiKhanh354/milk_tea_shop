<?php
// config/init.php — khởi tạo chung, index.php nạp file này đầu tiên
if (ob_get_level() === 0) {
    ob_start();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__));
}

date_default_timezone_set('Asia/Ho_Chi_Minh');

//require_once __DIR__ . '/../classes/Database.php';      // class Database (kết nối MySQL)
spl_autoload_register(function (string $class): void {
    $file = __DIR__ . '/../classes/' . $class . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
require_once __DIR__ . '/../helpers/database.php';      // hàm db(): lấy đối tượng Database
require_once __DIR__ . '/../helpers/router.php';        // hàm tạo URL: url(), asset()...
require_once __DIR__ . '/../helpers/common.php';        // hàm tiện ích: e(), money(), redirect()...

