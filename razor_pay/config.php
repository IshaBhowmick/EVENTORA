<?php
if (defined('EVENTORA_RAZORPAY_CONFIG_LOADED')) {
    return;
}
define('EVENTORA_RAZORPAY_CONFIG_LOADED', true);

$razorpay_config = [
    'key_id' => 'YOUR_RAZORPAY_TEST_KEY_ID',
    'key_secret' => 'YOUR_RAZORPAY_TEST_KEY_SECRET',
    'webhook_secret' => 'YOUR_RAZORPAY_WEBHOOK_SECRET',
    'currency' => 'INR',
    'brand_name' => 'EVENTORA',
    'theme_color' => '#8B5CF6'
];

$local_rzp = __DIR__ . '/config.local.php';
if (file_exists($local_rzp)) {
    include($local_rzp);
}

define('RAZORPAY_KEY_ID', $razorpay_config['key_id']);
define('RAZORPAY_KEY_SECRET', $razorpay_config['key_secret']);
define('RAZORPAY_WEBHOOK_SECRET', $razorpay_config['webhook_secret']);
define('RAZORPAY_CURRENCY', $razorpay_config['currency']);
define('RAZORPAY_BRAND_NAME', $razorpay_config['brand_name']);
define('RAZORPAY_THEME_COLOR', $razorpay_config['theme_color']);

function razorpay_is_configured()
{
    return is_value_configured(RAZORPAY_KEY_ID) && is_value_configured(RAZORPAY_KEY_SECRET);
}

function get_razorpay_api()
{
    if (!razorpay_is_configured() || !class_exists('Razorpay\Api\Api')) {
        return null;
    }
    return new Razorpay\Api\Api(RAZORPAY_KEY_ID, RAZORPAY_KEY_SECRET);
}

?>
