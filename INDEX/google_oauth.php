<?php
include_once(__DIR__ . '/../eventora_db/functions.php');
include_once(__DIR__ . '/google_oauth_config.php');
include_once(__DIR__ . '/../email/send_registration_email.php');

if (!google_oauth_is_configured()) {
    set_flash('warning', 'Google OAuth is not configured yet. Please add your Client ID and Client Secret in INDEX/google_oauth_config.local.php.');
    redirect_to('login.php');
}

$action = $_GET['action'] ?? '';

if ($action === 'login') {
    $state = bin2hex(random_bytes(24));
    $_SESSION['google_oauth_state'] = $state;

    $params = [
        'client_id' => $google_oauth_config['client_id'],
        'redirect_uri' => $google_oauth_config['redirect_uri'],
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => $state,
        'access_type' => 'online',
        'prompt' => 'select_account'
    ];
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
    exit;
}

if (isset($_GET['error'])) {
    set_flash('danger', 'Google sign-in was cancelled or denied.');
    redirect_to('login.php');
}

$code = trim((string)($_GET['code'] ?? ''));
$state = trim((string)($_GET['state'] ?? ''));
$saved_state = $_SESSION['google_oauth_state'] ?? '';
unset($_SESSION['google_oauth_state']);

if ($code === '' || $state === '' || $saved_state === '' || !hash_equals($saved_state, $state)) {
    set_flash('danger', 'Invalid Google OAuth state. Please try signing in again.');
    redirect_to('login.php');
}

$token_ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt_array($token_ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query([
        'code' => $code,
        'client_id' => $google_oauth_config['client_id'],
        'client_secret' => $google_oauth_config['client_secret'],
        'redirect_uri' => $google_oauth_config['redirect_uri'],
        'grant_type' => 'authorization_code'
    ]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_SSL_VERIFYPEER => true
]);
$token_raw = curl_exec($token_ch);
$token_err = curl_error($token_ch);
$token_http = curl_getinfo($token_ch, CURLINFO_HTTP_CODE);
curl_close($token_ch);

$token_data = json_decode((string)$token_raw, true);
if ($token_http !== 200 || empty($token_data['access_token'])) {
    $detail = $token_err !== ''
        ? $token_err
        : (string)($token_data['error_description'] ?? $token_data['error'] ?? ('HTTP ' . $token_http));
    error_log('EVENTORA Google OAuth token error: ' . $detail);
    set_flash('danger', 'Could not sign in with Google (' . $detail . ').');
    redirect_to('login.php?type=user');
}

$info_ch = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
curl_setopt_array($info_ch, [
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token_data['access_token']],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_SSL_VERIFYPEER => true
]);
$info_raw = curl_exec($info_ch);
$info_err = curl_error($info_ch);
$info_http = curl_getinfo($info_ch, CURLINFO_HTTP_CODE);
curl_close($info_ch);

$profile = json_decode((string)$info_raw, true);
if ($info_http !== 200 || empty($profile['sub']) || empty($profile['email']) || empty($profile['email_verified'])) {
    $detail = $info_err !== '' ? $info_err : ('HTTP ' . $info_http);
    error_log('EVENTORA Google OAuth userinfo error: ' . $detail);
    set_flash('danger', 'Google account email could not be verified.');
    redirect_to('login.php?type=user');
}

$google_id = (string)$profile['sub'];
$email = strtolower(trim((string)$profile['email']));
$name = trim((string)($profile['name'] ?? explode('@', $email)[0]));
$picture = trim((string)($profile['picture'] ?? ''));

$stmt = mysqli_prepare($conn, "SELECT id, name, email, google_id FROM users WHERE google_id = ? OR email = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "ss", $google_id, $email);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if ($user) {
    $user_id = (int)$user['id'];
    if (empty($user['google_id'])) {
        $upd = mysqli_prepare($conn, "UPDATE users SET google_id = ?, is_verified = 1 WHERE id = ?");
        mysqli_stmt_bind_param($upd, "si", $google_id, $user_id);
        mysqli_stmt_execute($upd);
        mysqli_stmt_close($upd);
    }
    $user_name = $user['name'];
    $user_email = $user['email'];
} else {
    $ins = mysqli_prepare($conn, "INSERT INTO users (name, email, google_id, profile_image, is_verified) VALUES (?, ?, ?, ?, 1)");
    mysqli_stmt_bind_param($ins, "ssss", $name, $email, $google_id, $picture);
    $ok = mysqli_stmt_execute($ins);
    if (!$ok) {
        mysqli_stmt_close($ins);
        set_flash('danger', 'Could not create your account from Google sign-in.');
        redirect_to('login.php');
    }
    $user_id = mysqli_insert_id($conn);
    mysqli_stmt_close($ins);
    $user_name = $name;
    $user_email = $email;
    send_registration_email($user_email, $user_name);
}

session_regenerate_id(true);
$_SESSION['user_id'] = $user_id;
$_SESSION['user_name'] = $user_name;
$_SESSION['user_email'] = $user_email;

$target = $_SESSION['redirect_after_login'] ?? 'index.php';
unset($_SESSION['redirect_after_login']);
if (stripos($target, 'http://') === 0 || stripos($target, 'https://') === 0 || strpos($target, '//') === 0) {
    $target = 'index.php';
}

set_flash('success', 'Signed in with Google as ' . $user_name . '.');
redirect_to($target);
?>
