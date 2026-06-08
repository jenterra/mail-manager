<?php

function getDomainFromEmail(string $email): string
{
    $parts = explode('@', trim($email));
    return isset($parts[1]) ? strtolower($parts[1]) : '';
}

function hostResolves(string $host): bool
{
    return $host !== '' && @gethostbyname($host) !== $host;
}

function getImapHostCandidates(string $email): array
{
    $domain = getDomainFromEmail($email);
    if ($domain === '') {
        return [];
    }

    $candidates = [];
    foreach (['imap', 'mail'] as $prefix) {
        $host = $prefix . '.' . $domain;
        if (hostResolves($host)) {
            $candidates[] = $host;
        }
    }

    if (hostResolves($domain)) {
        $candidates[] = $domain;
    }

    foreach (['imap.' . $domain, 'mail.' . $domain, $domain] as $host) {
        if (!in_array($host, $candidates, true)) {
            $candidates[] = $host;
        }
    }

    return array_values(array_unique($candidates));
}

function getSmtpHostCandidates(string $email): array
{
    $domain = getDomainFromEmail($email);
    if ($domain === '') {
        return [];
    }

    $candidates = [];
    foreach (['mail', 'smtp'] as $prefix) {
        $host = $prefix . '.' . $domain;
        if (hostResolves($host)) {
            $candidates[] = $host;
        }
    }

    if (hostResolves($domain)) {
        $candidates[] = $domain;
    }

    foreach (['mail.' . $domain, 'smtp.' . $domain, $domain] as $host) {
        if (!in_array($host, $candidates, true)) {
            $candidates[] = $host;
        }
    }

    return array_values(array_unique($candidates));
}

function getImapHost(string $email): string
{
    $candidates = getImapHostCandidates($email);
    return $candidates[0] ?? 'imap.' . getDomainFromEmail($email);
}

function getSmtpHost(string $email): string
{
    $candidates = getSmtpHostCandidates($email);
    return $candidates[0] ?? 'smtp.' . getDomainFromEmail($email);
}

function getImapMailbox(string $host): string
{
    return getImapMailboxVariants($host)[0];
}

function getImapMailboxVariants(string $host): array
{
    return [
        '{' . $host . ':993/imap/ssl}',
        '{' . $host . ':993/imap/ssl/novalidate-cert}',
        '{' . $host . ':143/imap/tls}',
        '{' . $host . ':143/imap/tls/novalidate-cert}',
    ];
}

function requireLogin(): void
{
    if (empty($_SESSION['email']) || empty($_SESSION['password']) || empty($_SESSION['imap_host'])) {
        header('Location: index.php');
        exit;
    }
}

function parseDateDDMMYYYY(string $dateStr): int
{
    $parts = explode('-', trim($dateStr));
    if (count($parts) !== 3) {
        return 0;
    }

    $day = (int) $parts[0];
    $month = (int) $parts[1];
    $year = (int) $parts[2];

    if (!checkdate($month, $day, $year)) {
        return 0;
    }

    return mktime(23, 59, 59, $month, $day, $year);
}

function parseDateDDMMYYYYStart(string $dateStr): int
{
    $parts = explode('-', trim($dateStr));
    if (count($parts) !== 3) {
        return 0;
    }

    $day = (int) $parts[0];
    $month = (int) $parts[1];
    $year = (int) $parts[2];

    if (!checkdate($month, $day, $year)) {
        return 0;
    }

    return mktime(0, 0, 0, $month, $day, $year);
}

function getConditions(): array
{
    return [
        'sender_name' => ["Sender's name contains", 'text'],
        'body_contains' => ['Email body contains', 'text'],
        'subject_contains' => ['Subject contains', 'text'],
        'received_before' => ['Received before date', 'date'],
        'received_after' => ['Received after date', 'date'],
        'has_attachments' => ['Email has attachments', 'none'],
        'size_larger' => ['Email size is larger than (MB)', 'number'],
    ];
}

function getActions(): array
{
    return [
        'move_folder' => ['Move to folder', 'folder'],
        'delete' => ['Delete the email', 'none'],
        'forward' => ['Forward to address', 'email'],
        'auto_reply' => ['Send auto-reply to sender', 'textarea'],
        'mark_read' => ['Mark as read', 'none'],
        'mark_unread' => ['Mark as unread', 'none'],
        'download_txt' => ['Download as .TXT file', 'none'],
    ];
}

function getActionResultLabel(string $action): string
{
    $labels = [
        'move_folder' => 'Moved',
        'delete' => 'Deleted',
        'forward' => 'Forwarded',
        'auto_reply' => 'Auto-replied',
        'mark_read' => 'Marked as read',
        'mark_unread' => 'Marked as unread',
        'download_txt' => 'Downloaded',
    ];

    return $labels[$action] ?? 'Processed';
}
