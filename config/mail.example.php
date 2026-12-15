<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';

/*
|--------------------------------------------------------------------------
| CONFIGURACIÓN SMTP DE GMAIL
|--------------------------------------------------------------------------
| Utiliza una contraseña de aplicación de Google.
| No utilices tu contraseña habitual de Gmail.
*/

const MAIL_HOST = 'smtp.gmail.com';
const MAIL_PORT = 587;

const MAIL_USERNAME = '';
const MAIL_PASSWORD = '';

const MAIL_FROM = '';
const MAIL_FROM_NAME = 'BOSSIFY';

function crearMailer(): PHPMailer
{
    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->Host       = MAIL_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = MAIL_USERNAME;
    $mail->Password   = MAIL_PASSWORD;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = MAIL_PORT;

    $mail->CharSet = 'UTF-8';

    $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);

    return $mail;
}