<?php

require_once __DIR__ . '/helpers.php';

function clearImapErrors(): void
{
    @imap_errors();
    @imap_alerts();
}

function connectImap(string $email, string $password, string $host, string $folder = 'INBOX', ?string &$mailboxBase = null)
{
    clearImapErrors();

    foreach (getImapMailboxVariants($host) as $base) {
        $connection = @imap_open($base . $folder, $email, $password);
        if ($connection) {
            $mailboxBase = $base;
            return $connection;
        }
        clearImapErrors();
    }

    return false;
}

function discoverAndConnectImap(string $email, string $password, string $folder = 'INBOX'): ?array
{
    foreach (getImapHostCandidates($email) as $host) {
        $mailboxBase = null;
        $connection = connectImap($email, $password, $host, $folder, $mailboxBase);
        if ($connection) {
            return [
                'connection' => $connection,
                'host' => $host,
                'mailbox' => $mailboxBase,
            ];
        }
    }

    clearImapErrors();
    return null;
}

function isEmailUnread($header): bool
{
    return isset($header->Unseen) && $header->Unseen === 'U';
}

function getInboxMessages($connection): array
{
    $messages = [];
    $uids = @imap_search($connection, 'ALL', SE_UID);

    if (is_array($uids)) {
        foreach ($uids as $uid) {
            $msgNum = imap_msgno($connection, $uid);
            if ($msgNum) {
                $messages[] = ['uid' => (int) $uid, 'num' => (int) $msgNum];
            }
        }
        return $messages;
    }

    $nums = @imap_search($connection, 'ALL');
    if (!is_array($nums)) {
        return [];
    }

    foreach ($nums as $num) {
        $msgNum = (int) $num;
        $uid = imap_uid($connection, $msgNum);
        if ($uid) {
            $messages[] = ['uid' => (int) $uid, 'num' => $msgNum];
        }
    }

    return $messages;
}

function markEmailAsRead($connection, int $msgNum): bool
{
    $header = @imap_headerinfo($connection, $msgNum);
    if (!$header) {
        return false;
    }

    if (!isEmailUnread($header)) {
        return true;
    }

    return @imap_setflag_full($connection, (string) $msgNum, '\\Seen') !== false;
}

function markEmailAsUnread($connection, int $msgNum): bool
{
    $header = @imap_headerinfo($connection, $msgNum);
    if (!$header) {
        return false;
    }

    if (isEmailUnread($header)) {
        return true;
    }

    return @imap_clearflag_full($connection, (string) $msgNum, '\\Seen') !== false;
}

function getFolderList($connection, string $host, ?string $mailboxBase = null): array
{
    $mailbox = $mailboxBase ?? getImapMailbox($host);
    $folders = @imap_list($connection, $mailbox, '*');
    $clean = [];

    if ($folders) {
        foreach ($folders as $folder) {
            $name = str_replace($mailbox, '', imap_utf7_decode($folder));
            if ($name !== '') {
                $clean[] = $name;
            }
        }
    }

    sort($clean);
    return $clean;
}

function getPartCharset($part): string
{
    if (!empty($part->ifparameters) && isset($part->parameters) && is_iterable($part->parameters)) {
        foreach ($part->parameters as $param) {
            if (is_object($param) && isset($param->attribute, $param->value)
                && strcasecmp((string) $param->attribute, 'charset') === 0) {
                return (string) $param->value;
            }
        }
    }

    return 'UTF-8';
}

function decodeBodyPart(string $body, $part): string
{
    $decoded = $body;

    if (isset($part->encoding)) {
        switch ($part->encoding) {
            case ENCBASE64:
                $decoded = base64_decode($body) ?: '';
                break;
            case ENCQUOTEDPRINTABLE:
                $decoded = quoted_printable_decode($body);
                break;
        }
    }

    $charset = getPartCharset($part);
    if ($charset !== '' && strtoupper($charset) !== 'UTF-8') {
        $converted = @iconv($charset, 'UTF-8//IGNORE', $decoded);
        if ($converted !== false) {
            return $converted;
        }
    }

    return $decoded;
}

function htmlToPlainText(string $html): string
{
    $html = preg_replace('/<head\b[^>]*>.*?<\/head>/is', '', $html);
    $html = preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $html);
    $html = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $html);
    $html = preg_replace('/<!--.*?-->/s', '', $html);
    $html = preg_replace('/<br\s*\/?>/i', "\n", $html);
    $html = preg_replace('/<\/(p|div|tr|li|h[1-6])>/i', "\n", $html);
    $html = preg_replace('/<hr\b[^>]*>/i', "\n" . str_repeat('-', 40) . "\n", $html);

    $text = strip_tags($html);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace('/[ \t]+/', ' ', $text);
    $text = preg_replace("/\n /", "\n", $text);
    $text = preg_replace("/\n{3,}/", "\n\n", $text);

    return trim($text);
}

function normalizePlainText(string $text): string
{
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace("/\n{3,}/", "\n\n", $text);

    return trim($text);
}

function collectBodyParts($connection, int $msgId, $structure, string $prefix = ''): array
{
    $plain = '';
    $html = '';

    if (!$structure) {
        return ['plain' => '', 'html' => ''];
    }

    if (!isset($structure->parts)) {
        $body = @imap_body($connection, $msgId);
        if ($body === false) {
            return ['plain' => '', 'html' => ''];
        }

        $decoded = decodeBodyPart($body, $structure);
        $subtype = strtolower($structure->subtype ?? 'plain');

        if ($subtype === 'html') {
            $html = $decoded;
        } else {
            $plain = $decoded;
        }

        return ['plain' => $plain, 'html' => $html];
    }

    foreach ($structure->parts as $index => $part) {
        $partNum = $prefix === '' ? (string) ($index + 1) : $prefix . '.' . ($index + 1);

        if ($part->type === TYPEMULTIPART) {
            $nested = collectBodyParts($connection, $msgId, $part, $partNum);
            $plain .= $nested['plain'];
            $html .= $nested['html'];
            continue;
        }

        if ($part->type !== TYPETEXT) {
            continue;
        }

        $subtype = strtolower($part->subtype ?? '');
        if (!in_array($subtype, ['plain', 'html'], true)) {
            continue;
        }

        $body = @imap_fetchbody($connection, $msgId, $partNum);
        if ($body === false) {
            continue;
        }

        $decoded = decodeBodyPart($body, $part);
        if ($subtype === 'plain') {
            $plain .= $decoded;
        } else {
            $html .= $decoded;
        }
    }

    return ['plain' => $plain, 'html' => $html];
}

function getEmailBody($connection, int $msgId, $structure = null): string
{
    if ($structure === null) {
        $structure = @imap_fetchstructure($connection, $msgId);
    }

    if (!$structure) {
        return '';
    }

    $parts = collectBodyParts($connection, $msgId, $structure);
    $plain = trim($parts['plain']);

    if ($plain !== '') {
        return normalizePlainText($plain);
    }

    $html = trim($parts['html']);
    if ($html !== '') {
        return htmlToPlainText($html);
    }

    return '';
}

function hasAttachments($structure): bool
{
    if (!$structure || !is_object($structure)) {
        return false;
    }

    if (isset($structure->parts) && is_array($structure->parts)) {
        foreach ($structure->parts as $part) {
            if (partIsAttachment($part)) {
                return true;
            }
            if (isset($part->parts) && is_array($part->parts) && hasAttachments($part)) {
                return true;
            }
        }
        return false;
    }

    return partIsAttachment($structure);
}

function partIsAttachment($part): bool
{
    if (!$part || !is_object($part)) {
        return false;
    }

    $disposition = '';
    if (!empty($part->ifdisposition) && !empty($part->disposition)) {
        $disposition = strtolower((string) $part->disposition);
    }

    if ($disposition === 'attachment') {
        return true;
    }

    if ($disposition === 'inline') {
        return false;
    }

    if (!empty($part->ifdparameters) && isset($part->dparameters) && is_iterable($part->dparameters)) {
        foreach ($part->dparameters as $param) {
            if (!is_object($param)) {
                continue;
            }
            if (isset($param->attribute, $param->value)
                && strcasecmp((string) $param->attribute, 'filename') === 0
                && trim((string) $param->value) !== '') {
                return true;
            }
        }
    }

    if (isset($part->type) && $part->type !== TYPETEXT && $part->type !== TYPEMULTIPART) {
        if (!empty($part->ifparameters) && isset($part->parameters) && is_iterable($part->parameters)) {
            foreach ($part->parameters as $param) {
                if (!is_object($param)) {
                    continue;
                }
                if (isset($param->attribute, $param->value)
                    && strcasecmp((string) $param->attribute, 'name') === 0
                    && trim((string) $param->value) !== '') {
                    return true;
                }
            }
        }
    }

    return false;
}

function getSenderName($header): string
{
    if (!isset($header->from[0])) {
        return '';
    }

    $from = $header->from[0];
    if (!empty($from->personal)) {
        return imap_utf8($from->personal);
    }

    return $from->mailbox . '@' . ($from->host ?? '');
}

function getSenderEmail($header): string
{
    if (!isset($header->from[0])) {
        return '';
    }

    $from = $header->from[0];
    return $from->mailbox . '@' . ($from->host ?? '');
}

function matchesCondition($connection, int $msgId, string $condition, string $value): bool
{
    $header = @imap_headerinfo($connection, $msgId);
    if (!$header) {
        return false;
    }

    switch ($condition) {
        case 'sender_name':
            return $value !== '' && stripos(getSenderName($header), $value) !== false;

        case 'body_contains':
            $body = getEmailBody($connection, $msgId);
            return $value !== '' && stripos($body, $value) !== false;

        case 'subject_contains':
            $subject = isset($header->subject) ? imap_utf8($header->subject) : '';
            return $value !== '' && stripos($subject, $value) !== false;

        case 'received_before':
            $emailDate = strtotime($header->date ?? '');
            $targetDate = parseDateDDMMYYYY($value);
            return $emailDate !== false && $targetDate > 0 && $emailDate < $targetDate;

        case 'received_after':
            $emailDate = strtotime($header->date ?? '');
            $targetDate = parseDateDDMMYYYYStart($value);
            return $emailDate !== false && $targetDate > 0 && $emailDate > $targetDate;

        case 'has_attachments':
            $structure = @imap_fetchstructure($connection, $msgId);
            return $structure ? hasAttachments($structure) : false;

        case 'size_larger':
            $sizeMb = ($header->Size ?? 0) / (1024 * 1024);
            return $value !== '' && $sizeMb > (float) $value;

        default:
            return false;
    }
}

function getFullEmailText($connection, int $msgId): string
{
    $header = @imap_headerinfo($connection, $msgId);
    if (!$header) {
        return '';
    }

    $subject = isset($header->subject) ? imap_utf8($header->subject) : '(No subject)';
    $from = getSenderName($header);
    $date = $header->date ?? '';
    $body = getEmailBody($connection, $msgId);

    if ($body === '') {
        $body = '(No message body)';
    }

    return "---------- Forwarded message ---------\n"
        . "From: {$from}\n"
        . "Date: {$date}\n"
        . "Subject: {$subject}\n\n"
        . $body;
}

function applyAction(
    $connection,
    int $msgId,
    string $action,
    string $actionValue,
    string $userEmail,
    string $password,
    string $smtpHost,
    array &$downloadContent,
    int $msgNum = 0,
    bool $useUid = false,
    ?string $mailHost = null
): bool {
    $uidFlag = $useUid ? FT_UID : 0;
    $readNum = $msgNum > 0 ? $msgNum : $msgId;

    switch ($action) {
        case 'move_folder':
            if ($actionValue === '') {
                return false;
            }
            return @imap_mail_move($connection, (string) $msgId, $actionValue, $uidFlag) !== false;

        case 'delete':
            return @imap_delete($connection, (string) $msgId, $uidFlag) !== false;

        case 'forward':
            if ($actionValue === '' || !filter_var($actionValue, FILTER_VALIDATE_EMAIL)) {
                return false;
            }
            return sendEmailAction($userEmail, $password, $smtpHost, $actionValue, $connection, $readNum, 'forward', '', $mailHost);

        case 'auto_reply':
            if ($actionValue === '') {
                return false;
            }
            $header = @imap_headerinfo($connection, $readNum);
            $sender = $header ? getSenderEmail($header) : '';
            if ($sender === '') {
                return false;
            }
            return sendEmailAction($userEmail, $password, $smtpHost, $sender, $connection, $readNum, 'auto_reply', $actionValue, $mailHost);

        case 'mark_read':
            return markEmailAsRead($connection, $readNum);

        case 'mark_unread':
            return markEmailAsUnread($connection, $readNum);

        case 'download_txt':
            $downloadContent[] = getFullEmailText($connection, $readNum);
            return true;

        default:
            return false;
    }
}

function loadPhpMailer(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    require_once __DIR__ . '/../lib/Exception.php';
    require_once __DIR__ . '/../lib/PHPMailer.php';
    require_once __DIR__ . '/../lib/SMTP.php';
    $loaded = true;
}

function sendEmailAction(
    string $userEmail,
    string $password,
    string $smtpHost,
    string $to,
    $connection,
    int $msgId,
    string $type,
    string $customBody = '',
    ?string $mailHost = null
): bool {
    loadPhpMailer();

    $header = @imap_headerinfo($connection, $msgId);
    $subject = isset($header->subject) ? imap_utf8($header->subject) : '(No subject)';

    if ($type === 'forward') {
        $mailSubject = 'Fwd: ' . $subject;
        $body = getFullEmailText($connection, $msgId);
    } else {
        $mailSubject = 'Re: ' . $subject;
        $body = $customBody;
    }

    $smtpHosts = array_values(array_unique(array_filter(array_merge(
        $mailHost ? [$mailHost] : [],
        getSmtpHostCandidates($userEmail),
        [$smtpHost]
    ))));

    foreach ($smtpHosts as $host) {
        if (sendViaSmtp($userEmail, $password, $host, $to, $mailSubject, $body)) {
            return true;
        }
    }

    return false;
}

function getSmtpSslOptions(): array
{
    return [
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true,
        ],
    ];
}

function sendViaSmtp(
    string $userEmail,
    string $password,
    string $smtpHost,
    string $to,
    string $subject,
    string $body
): bool {
    loadPhpMailer();

    $configs = [
        ['secure' => PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS, 'port' => 587],
        ['secure' => PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS, 'port' => 465],
    ];

    foreach ($configs as $config) {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host = $smtpHost;
            $mail->SMTPAuth = true;
            $mail->Username = $userEmail;
            $mail->Password = $password;
            $mail->SMTPSecure = $config['secure'];
            $mail->Port = $config['port'];
            $mail->SMTPOptions = getSmtpSslOptions();
            $mail->Timeout = 30;
            $mail->CharSet = 'UTF-8';
            $mail->isHTML(false);
            $mail->setFrom($userEmail, $userEmail);
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->Body = $body;

            if ($mail->send()) {
                return true;
            }
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            continue;
        }
    }

    return false;
}
