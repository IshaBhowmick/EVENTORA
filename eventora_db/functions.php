<?php
if (defined('EVENTORA_FUNCTIONS_LOADED')) {
    return;
}
define('EVENTORA_FUNCTIONS_LOADED', true);

include(__DIR__ . '/db.php');

$autoload_path = __DIR__ . '/../vendor/autoload.php';
if (file_exists($autoload_path)) {
    include_once($autoload_path);
}

date_default_timezone_set('Asia/Kolkata');

function e($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_check()
{
    $sent = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $stored = $_SESSION['csrf_token'] ?? '';
    if ($stored === '' || !hash_equals($stored, (string)$sent)) {
        return false;
    }
    return true;
}

function customer_logged_in()
{
    return isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] > 0;
}

function current_customer_id()
{
    return customer_logged_in() ? (int)$_SESSION['user_id'] : 0;
}

function require_customer($redirect_after = '')
{
    if (!customer_logged_in()) {
        if ($redirect_after !== '') {
            $_SESSION['redirect_after_login'] = $redirect_after;
        } else {
            $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? 'index.php';
        }
        set_flash('warning', 'Please log in to continue.');
        redirect_to('login.php');
    }
}

function admin_logged_in()
{
    return isset($_SESSION['admin_id']) && (int)$_SESSION['admin_id'] > 0;
}

function current_admin_id()
{
    return admin_logged_in() ? (int)$_SESSION['admin_id'] : 0;
}

function require_admin()
{
    if (!admin_logged_in()) {
        redirect_to('../INDEX/login.php?type=admin');
    }
}

function redirect_to($url)
{
    header('Location: ' . $url);
    exit;
}

function set_flash($type, $message)
{
    $_SESSION['flash_message'] = [
        'type' => $type,
        'message' => $message
    ];
}

function get_flash()
{
    if (!isset($_SESSION['flash_message'])) {
        return null;
    }
    $flash = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
    return $flash;
}

function money($amount)
{
    $num = (float)$amount;
    $negative = $num < 0;
    $num = abs($num);
    $formatted = number_format($num, 2, '.', '');
    $parts = explode('.', $formatted);
    $int_part = $parts[0];
    $dec_part = $parts[1];

    if (strlen($int_part) > 3) {
        $last3 = substr($int_part, -3);
        $rest = substr($int_part, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $int_part = $rest . ',' . $last3;
    }

    $result = '₹' . $int_part;
    if ($dec_part !== '00') {
        $result .= '.' . $dec_part;
    }
    return ($negative ? '-' : '') . $result;
}

function make_slug($text)
{
    $text = strtolower(trim((string)$text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim($text, '-');
    if ($text === '') {
        $text = 'event';
    }
    return $text;
}

function unique_event_slug($conn, $title, $ignore_id = 0)
{
    $base = make_slug($title);
    $slug = $base;
    $count = 1;

    while (true) {
        if ($ignore_id > 0) {
            $stmt = mysqli_prepare($conn, "SELECT id FROM events WHERE slug = ? AND id != ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, "si", $slug, $ignore_id);
        } else {
            $stmt = mysqli_prepare($conn, "SELECT id FROM events WHERE slug = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, "s", $slug);
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $exists = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if (!$exists) {
            return $slug;
        }
        $count++;
        $slug = $base . '-' . $count;
    }
}

function upload_image($file, $folder = 'events', $prefix = 'upload')
{
    if (!isset($file) || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => '', 'error' => ''];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => '', 'error' => 'File upload failed. Please try again.'];
    }

    $max_size = 5 * 1024 * 1024;
    if ($file['size'] > $max_size) {
        return ['ok' => false, 'path' => '', 'error' => 'Image size must be 5 MB or less.'];
    }

    $allowed_ext = ['jpg', 'jpeg', 'png', 'webp'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed_ext, true)) {
        return ['ok' => false, 'path' => '', 'error' => 'Only JPG, JPEG, PNG and WEBP images are allowed.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $allowed_mime = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mime, $allowed_mime, true)) {
        return ['ok' => false, 'path' => '', 'error' => 'Invalid image file type.'];
    }

    $image_info = @getimagesize($file['tmp_name']);
    if ($image_info === false) {
        return ['ok' => false, 'path' => '', 'error' => 'Uploaded file is not a valid image.'];
    }

    $safe_folder = ($folder === 'categories') ? 'categories' : 'events';
    $target_dir = __DIR__ . '/../image/' . $safe_folder;
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0755, true);
    }

    $safe_ext = ($ext === 'jpeg') ? 'jpg' : $ext;
    $filename = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $safe_ext;
    $target_file = $target_dir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $target_file)) {
        return ['ok' => false, 'path' => '', 'error' => 'Could not save uploaded image.'];
    }

    return ['ok' => true, 'path' => $safe_folder . '/' . $filename, 'error' => ''];
}

function image_url($stored_path, $default_path = 'events/default.jpg', $prefix = '../image/')
{
    $stored_path = trim((string)($stored_path ?? ''));
    if ($stored_path !== '') {
        $full = __DIR__ . '/../image/' . ltrim($stored_path, '/');
        if (is_file($full)) {
            return $prefix . ltrim($stored_path, '/');
        }
    }
    return $prefix . $default_path;
}

function category_icon($name)
{
    $n = strtolower((string)$name);
    if (strpos($n, 'music') !== false || strpos($n, 'concert') !== false) return 'fa-music';
    if (strpos($n, 'tech') !== false) return 'fa-microchip';
    if (strpos($n, 'business') !== false) return 'fa-briefcase';
    if (strpos($n, 'workshop') !== false) return 'fa-chalkboard-user';
    if (strpos($n, 'sport') !== false) return 'fa-trophy';
    if (strpos($n, 'art') !== false || strpos($n, 'culture') !== false) return 'fa-palette';
    if (strpos($n, 'food') !== false || strpos($n, 'lifestyle') !== false) return 'fa-utensils';
    if (strpos($n, 'festival') !== false) return 'fa-wand-magic-sparkles';
    return 'fa-calendar-days';
}

function generate_booking_code()
{
    return 'EVT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function generate_qr_token()
{
    return bin2hex(random_bytes(24));
}

function format_event_date($date)
{
    if (!$date) return '';
    return date('D, d M Y', strtotime($date));
}

function format_event_time($time)
{
    if (!$time) return '';
    return date('g:i A', strtotime($time));
}

function site_base_url()
{
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == '443');
    $scheme = $is_https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script_dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/EVENTORA/INDEX/index.php'));
    $base_dir = preg_replace('#/(INDEX|eventora_db|razor_pay|email)$#i', '', $script_dir);
    return rtrim($scheme . '://' . $host . $base_dir, '/');
}

function status_badge($status)
{
    $s = strtolower(trim((string)$status));
    $map = [
        'published' => ['Published', 'badge-success'],
        'active' => ['Active', 'badge-success'],
        'confirmed' => ['Confirmed', 'badge-success'],
        'paid' => ['Paid', 'badge-success'],
        'completed' => ['Completed', 'badge-info'],
        'replied' => ['Replied', 'badge-success'],
        'draft' => ['Draft', 'badge-muted'],
        'inactive' => ['Inactive', 'badge-muted'],
        'pending' => ['Pending', 'badge-warning'],
        'created' => ['Created', 'badge-warning'],
        'requested' => ['Requested', 'badge-warning'],
        'processing' => ['Processing', 'badge-info'],
        'read' => ['Read', 'badge-info'],
        'unread' => ['Unread', 'badge-warning'],
        'partially_refunded' => ['Partially Refunded', 'badge-info'],
        'refunded' => ['Refunded', 'badge-purple'],
        'cancelled' => ['Cancelled', 'badge-danger'],
        'failed' => ['Failed', 'badge-danger'],
        'rejected' => ['Rejected', 'badge-danger'],
    ];
    $info = $map[$s] ?? [ucfirst(str_replace('_', ' ', $s)), 'badge-muted'];
    return '<span class="ev-badge ' . $info[1] . '">' . e($info[0]) . '</span>';
}

function is_value_configured($value)
{
    $v = trim((string)($value ?? ''));
    if ($v === '') return false;
    if (stripos($v, 'YOUR_') === 0 || stripos($v, 'REPLACE_') === 0) return false;
    return true;
}

function get_user_by_id($conn, $user_id)
{
    $stmt = mysqli_prepare($conn, "SELECT id, name, email, google_id, profile_image, is_verified, created_at FROM users WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);
    return $user ?: null;
}

function generate_qr_data_uri($text)
{
    if (!class_exists('chillerlan\QRCode\QRCode')) {
        return '';
    }
    $options = new chillerlan\QRCode\QROptions([
        'outputType' => chillerlan\QRCode\Output\QROutputInterface::GDIMAGE_PNG,
        'eccLevel' => chillerlan\QRCode\Common\EccLevel::M,
        'scale' => 6,
        'imageBase64' => true,
        'bgColor' => [255, 255, 255],
    ]);
    $qrcode = new chillerlan\QRCode\QRCode($options);
    return $qrcode->render($text);
}

?>
