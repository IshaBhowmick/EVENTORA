<?php
include_once(__DIR__ . '/email_config.php');

function send_registration_email($to_email, $to_name)
{
    $login_url = site_base_url() . '/INDEX/login.php';
    $events_url = site_base_url() . '/INDEX/events.php';

    $body = '<p style="margin:0 0 14px;color:#F5F3FF;">Hi ' . e($to_name) . ',</p>'
        . '<p style="margin:0 0 14px;color:#A1A1AA;">Welcome to <strong style="color:#C4B5FD;">EVENTORA</strong>. Your account has been created successfully.</p>'
        . '<p style="margin:0 0 18px;color:#A1A1AA;">Explore upcoming concerts, technology summits, workshops, festivals, and curated experiences across India. Book effortlessly and receive instant digital QR tickets.</p>'
        . '<div style="background:#11111B;border:1px solid #292538;border-radius:12px;padding:16px 20px;margin:18px 0;">'
        . '<div style="color:#C4B5FD;font-weight:600;margin-bottom:6px;">Your Account Details</div>'
        . '<div style="color:#A1A1AA;font-size:13px;">Name: <span style="color:#F5F3FF;">' . e($to_name) . '</span></div>'
        . '<div style="color:#A1A1AA;font-size:13px;">Email: <span style="color:#F5F3FF;">' . e($to_email) . '</span></div>'
        . '<div style="color:#A1A1AA;font-size:13px;margin-top:8px;">Sign in anytime at <a href="' . e($login_url) . '" style="color:#C4B5FD;">' . e($login_url) . '</a>.</div>'
        . '</div>';

    $html = build_eventora_email('Welcome to EVENTORA', $body, 'Explore Events', $events_url);
    return send_eventora_mail($to_email, $to_name, 'Welcome to EVENTORA - Account Created', $html);
}

?>
