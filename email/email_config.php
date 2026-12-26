<?php
if (defined('EVENTORA_EMAIL_CONFIG_LOADED')) {
    return;
}
define('EVENTORA_EMAIL_CONFIG_LOADED', true);

include_once(__DIR__ . '/../eventora_db/functions.php');

$mail_config = [
    'smtp_host' => 'smtp.gmail.com',
    'smtp_port' => 587,
    'smtp_secure' => 'tls',
    'smtp_user' => 'YOUR_SMTP_EMAIL@gmail.com',
    'smtp_pass' => 'YOUR_SMTP_APP_PASSWORD',
    'from_email' => 'YOUR_SMTP_EMAIL@gmail.com',
    'from_name' => 'EVENTORA',
    'admin_email' => 'admin@eventora.local'
];

$local_mail = __DIR__ . '/email_config.local.php';
if (file_exists($local_mail)) {
    include($local_mail);
}

function mail_is_configured()
{
    global $mail_config;
    return is_value_configured($mail_config['smtp_user'])
        && is_value_configured($mail_config['smtp_pass'])
        && class_exists('PHPMailer\PHPMailer\PHPMailer');
}

function build_eventora_email($title, $body_html, $button_text = '', $button_url = '')
{
    $button_block = '';
    if ($button_text !== '' && $button_url !== '') {
        $button_block = '<div style="margin:28px 0 12px;text-align:center;">'
            . '<a href="' . e($button_url) . '" style="display:inline-block;padding:13px 28px;background:linear-gradient(135deg,#8B5CF6,#6D28D9);color:#F5F3FF;text-decoration:none;border-radius:10px;font-weight:600;font-size:15px;">'
            . e($button_text) . '</a></div>';
    }

    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . e($title) . '</title></head>'
        . '<body style="margin:0;padding:0;background-color:#09090F;font-family:Poppins,Arial,sans-serif;color:#F5F3FF;">'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="background-color:#09090F;padding:32px 16px;"><tr><td align="center">'
        . '<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background-color:#151520;border:1px solid #292538;border-radius:16px;overflow:hidden;">'
        . '<tr><td style="background:linear-gradient(135deg,#1A142D,#11111B);padding:26px 32px;border-bottom:1px solid #292538;">'
        . '<div style="font-size:22px;font-weight:700;letter-spacing:2px;color:#F5F3FF;">EVENTORA</div>'
        . '<div style="font-size:12px;color:#C4B5FD;margin-top:4px;">Book Experiences, Create Memories.</div>'
        . '</td></tr>'
        . '<tr><td style="padding:32px;color:#F5F3FF;font-size:14px;line-height:1.7;">'
        . '<h2 style="margin:0 0 18px;font-size:20px;color:#F5F3FF;">' . e($title) . '</h2>'
        . $body_html
        . $button_block
        . '</td></tr>'
        . '<tr><td style="padding:20px 32px;background-color:#11111B;border-top:1px solid #292538;font-size:12px;color:#A1A1AA;text-align:center;">'
        . '&copy; ' . date('Y') . ' EVENTORA. All rights reserved.<br>'
        . 'If you did not request this email, you can safely ignore it.'
        . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function send_eventora_mail($to_email, $to_name, $subject, $html_body, $alt_body = '')
{
    global $mail_config;

    if (!mail_is_configured()) {
        return ['ok' => false, 'error' => 'SMTP credentials are not configured in email/email_config.local.php.'];
    }

    if (!filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Invalid recipient email address.'];
    }

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = $mail_config['smtp_host'];
        $mail->SMTPAuth = true;
        $mail->Username = $mail_config['smtp_user'];
        $mail->Password = $mail_config['smtp_pass'];
        $mail->Port = (int)$mail_config['smtp_port'];
        $mail->CharSet = 'UTF-8';

        if (strtolower($mail_config['smtp_secure']) === 'ssl') {
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        }

        $mail->setFrom($mail_config['from_email'], $mail_config['from_name']);
        $mail->addAddress($to_email, $to_name);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html_body;
        $mail->AltBody = $alt_body !== '' ? $alt_body : strip_tags($html_body);

        $mail->send();
        return ['ok' => true, 'error' => ''];
    } catch (Exception $ex) {
        error_log('EVENTORA Mail Error: ' . $mail->ErrorInfo);
        return ['ok' => false, 'error' => 'Email could not be sent: ' . $mail->ErrorInfo];
    }
}

?>
