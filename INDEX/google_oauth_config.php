<?php
if (defined('EVENTORA_GOOGLE_OAUTH_CONFIG_LOADED')) {
    return;
}
define('EVENTORA_GOOGLE_OAUTH_CONFIG_LOADED', true);

$google_oauth_config = [
    'client_id' => 'YOUR_GOOGLE_CLIENT_ID',
    'client_secret' => 'YOUR_GOOGLE_CLIENT_SECRET',
    'redirect_uri' => 'http://localhost/EVENTORA/INDEX/google_oauth.php'
];

$local_google = __DIR__ . '/google_oauth_config.local.php';
if (file_exists($local_google)) {
    include($local_google);
}

if (trim((string)$google_oauth_config['redirect_uri']) === '') {
    $computed_redirect = site_base_url() . '/INDEX/google_oauth.php';
    $computed_redirect = preg_replace('#/eventora/index/google_oauth\.php$#i', '/EVENTORA/INDEX/google_oauth.php', $computed_redirect);
    $google_oauth_config['redirect_uri'] = $computed_redirect;
}

function google_oauth_is_configured()
{
    global $google_oauth_config;
    return is_value_configured($google_oauth_config['client_id'])
        && is_value_configured($google_oauth_config['client_secret']);
}

?>
