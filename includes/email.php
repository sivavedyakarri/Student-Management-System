<?php
// includes/email.php
// Simple email helper. Tries PHPMailer if available, otherwise falls back to PHP mail().
// Configure SMTP settings below if you want SMTP sending.

if (!function_exists('send_system_email')) {

    // Configure these
    define('USE_SMTP', false); // set true to use SMTP via PHPMailer
    define('SMTP_HOST', 'smtp.example.com');
    define('SMTP_PORT', 587);
    define('SMTP_USER', 'your@domain.com');
    define('SMTP_PASS', 'yourpassword');
    define('SMTP_SECURE', 'tls'); // 'tls' or 'ssl' or ''

    /**
     * send_system_email($to_email, $to_name, $subject, $html_body, $plain_body='')
     * returns true on success, false on failure
     */
    function send_system_email($to_email, $to_name, $subject, $html_body, $plain_body = '') {
        // Prefer PHPMailer if installed
        if (defined('USE_SMTP') && USE_SMTP && file_exists(__DIR__ . '/../vendor/autoload.php')) {
            require_once __DIR__ . '/../vendor/autoload.php';
            try {
                $mail = new PHPMailer\PHPMailer\PHPMailer(true);
                // SMTP config
                $mail->isSMTP();
                $mail->Host = SMTP_HOST;
                $mail->SMTPAuth = true;
                $mail->Username = SMTP_USER;
                $mail->Password = SMTP_PASS;
                $mail->SMTPSecure = SMTP_SECURE ?: PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port = SMTP_PORT;

                $mail->setFrom(SMTP_USER, 'Library System');
                $mail->addAddress($to_email, $to_name);
                $mail->isHTML(true);
                $mail->Subject = $subject;
                $mail->Body = $html_body;
                $mail->AltBody = $plain_body ?: strip_tags($html_body);

                return $mail->send();
            } catch (Exception $e) {
                error_log("PHPMailer error: " . $e->getMessage());
                return false;
            }
        }

        // Fallback to PHP mail()
        $headers = "From: Library System <no-reply@yourdomain.com>\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body = $html_body;
        // Note: mail() returns boolean but may be disabled on some dev environments.
        return @mail($to_email, $subject, $body, $headers);
    }
}
