<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Splits the customer's email_ids field (comma, semicolon, space or new line separated)
// and keeps only valid, unique addresses.
function cms_parse_emails($email_ids)
{
    $valid = [];
    foreach (preg_split('/[\s,;]+/', (string) $email_ids, -1, PREG_SPLIT_NO_EMPTY) as $email) {
        if (PHPMailer::validateAddress($email)) {
            $valid[strtolower($email)] = $email;
        }
    }
    return array_values($valid);
}

// Sends the prepared $mail. The customer's own sender is tried first; if the SMTP server
// rejects it as not verified, the mail is sent again from the default sender.
// Throws PHPMailer's Exception when the mail could not be sent.
function cms_send_mail($mail, $sender, $default_sender, $from_name)
{
    $sender = trim((string) $sender);
    if (!PHPMailer::validateAddress($sender)) {
        $sender = $default_sender;
    }

    try {
        $mail->setFrom($sender, $from_name);
        $mail->send();
    } catch (Exception $e) {
        $unverified = stripos($mail->ErrorInfo . ' ' . $e->getMessage(), 'not verified') !== false;
        if (!$unverified || strcasecmp($sender, $default_sender) === 0) {
            throw $e;
        }
        error_log("CMS mail: sender $sender is not verified, using $default_sender. " . $mail->ErrorInfo);
        $mail->smtpClose();
        $mail->Sender = ''; // setFrom() only fills the envelope sender when it is empty
        $mail->setFrom($default_sender, $from_name);
        $mail->send();
    }
}
