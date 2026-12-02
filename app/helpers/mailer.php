<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| KSITM LOST AND FOUND
| MAIL HELPER
|--------------------------------------------------------------------------
*/

require_once APP_ROOT . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (!function_exists('send_password_reset_email')) {

    function send_password_reset_email(
        string $email,
        string $fullName,
        string $resetLink
    ): bool {

        $mail = new PHPMailer(true);

        try {

            $mail->isSMTP();

            $mail->Host = getenv('MAIL_HOST') ?: 'smtp.gmail.com';

            $mail->SMTPAuth = true;

            $mail->Username = getenv('MAIL_USERNAME') ?: '';

            $mail->Password = getenv('MAIL_PASSWORD') ?: '';

            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;

            $mail->Port = (int) (getenv('MAIL_PORT') ?: 587);

            $mail->CharSet = 'UTF-8';

            $mail->setFrom(
                getenv('MAIL_FROM_ADDRESS') ?: $mail->Username,
                getenv('MAIL_FROM_NAME') ?: APP_NAME
            );

            $mail->addAddress($email, $fullName);

            $mail->isHTML(true);

            $mail->Subject = 'Reset Your KSITM Lost and Found Password';

            $safeName = htmlspecialchars(
                $fullName,
                ENT_QUOTES,
                'UTF-8'
            );

            $safeLink = htmlspecialchars(
                $resetLink,
                ENT_QUOTES,
                'UTF-8'
            );

            $mail->Body = '
                <div style="font-family:Arial,sans-serif;
                            max-width:600px;margin:auto;
                            padding:25px;color:#222;">

                    <h2 style="color:#f97316;">
                        KSITM Lost and Found
                    </h2>

                    <p>Hello ' . $safeName . ',</p>

                    <p>
                        We received a request to reset your
                        KSITM Lost and Found account password.
                    </p>

                    <p>
                        Click the button below to set a new password.
                    </p>

                    <p style="margin:30px 0;">
                        <a href="' . $safeLink . '"
                           style="background:#f97316;
                                  color:white;
                                  padding:14px 22px;
                                  text-decoration:none;
                                  border-radius:6px;
                                  display:inline-block;">

                            Reset Password

                        </a>
                    </p>

                    <p>
                        This link expires in 30 minutes
                        and can only be used once.
                    </p>

                    <p>
                        If you did not request a password reset,
                        you can ignore this email.
                    </p>

                    <hr>

                    <p style="font-size:12px;color:#777;">
                        KSITM Lost and Found
                    </p>

                </div>
            ';

            $mail->AltBody =
                "Hello {$fullName},\n\n" .
                "Reset your password using this link:\n" .
                "{$resetLink}\n\n" .
                "This link expires in 30 minutes.";

            $mail->send();

            return true;

        } catch (Exception $e) {

            error_log(
                'Password reset email error: ' .
                $mail->ErrorInfo
            );

            return false;
        }
    }
}
