<?php
/**
 * Temporary server diagnostic — upload, open in browser, then DELETE after fixing.
 */
header('Content-Type: text/plain; charset=utf-8');

echo "=== Email Rules Server Check ===\n\n";

echo "PHP version: " . PHP_VERSION . "\n";
echo "IMAP extension loaded: " . (extension_loaded('imap') ? 'YES' : 'NO — enable php-imap in cPanel') . "\n";
echo "OpenSSL loaded: " . (extension_loaded('openssl') ? 'YES' : 'NO') . "\n";
echo "imap_open available: " . (function_exists('imap_open') ? 'YES' : 'NO') . "\n";

$disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
if (in_array('imap_open', $disabled, true)) {
    echo "imap_open disabled: YES — contact host to remove from disable_functions\n";
} else {
    echo "imap_open disabled: NO\n";
}

echo "\n--- DNS ---\n";
$hosts = ['imap.teach4good.com', 'mail.teach4good.com', 'smtp.teach4good.com'];
foreach ($hosts as $host) {
    $ip = @gethostbyname($host);
    echo "$host => " . ($ip !== $host ? $ip : 'NOT FOUND') . "\n";
}

echo "\n--- Outbound port check (mail.teach4good.com) ---\n";
foreach ([993 => 'IMAP SSL', 143 => 'IMAP STARTTLS', 587 => 'SMTP TLS', 465 => 'SMTP SSL'] as $port => $label) {
    $fp = @fsockopen('mail.teach4good.com', $port, $errno, $errstr, 10);
    if ($fp) {
        echo "Port $port ($label) => REACHABLE\n";
        fclose($fp);
    } else {
        echo "Port $port ($label) => BLOCKED ($errno: $errstr)\n";
    }
}

$helpersPath = __DIR__ . '/includes/helpers.php';
$imapHelpersPath = __DIR__ . '/includes/imap_helpers.php';
echo "\n--- Deployed files ---\n";
echo "includes/helpers.php: " . (is_file($helpersPath) ? 'YES' : 'MISSING') . "\n";
echo "includes/imap_helpers.php: " . (is_file($imapHelpersPath) ? 'YES' : 'MISSING') . "\n";

if (is_file($helpersPath) && is_file($imapHelpersPath)) {
    require_once $helpersPath;
    require_once $imapHelpersPath;
    echo "discoverAndConnectImap: " . (function_exists('discoverAndConnectImap') ? 'YES' : 'NO — old file, re-upload') . "\n";
    echo "getImapHostCandidates: " . (function_exists('getImapHostCandidates') ? 'YES' : 'NO — old file, re-upload') . "\n";
}

if (extension_loaded('imap') && function_exists('imap_open') && function_exists('getImapHostCandidates')) {

    echo "\n--- IMAP login test (optional) ---\n";
    echo "Add ?test=1&email=...&pass=... to URL to test (remove this file after).\n";

    if (!empty($_GET['test']) && !empty($_GET['email']) && isset($_GET['pass'])) {
        $email = $_GET['email'];
        $pass = $_GET['pass'];
        echo "IMAP test for $email ...\n";
        foreach (getImapHostCandidates($email) as $host) {
            foreach (getImapMailboxVariants($host) as $mbox) {
                $conn = @imap_open($mbox . 'INBOX', $email, $pass);
                echo $mbox . ' => ' . ($conn ? 'OK' : 'FAIL') . "\n";
                if (!$conn) {
                    $errs = imap_errors();
                    if ($errs) {
                        echo '  Error: ' . implode(' | ', $errs) . "\n";
                    }
                    imap_errors();
                } else {
                    imap_close($conn);
                }
            }
        }

        echo "\nSMTP test (sends to same address) ...\n";
        foreach (getSmtpHostCandidates($email) as $host) {
            $ok = sendViaSmtp($email, $pass, $host, $email, 'SMTP Test', 'Test from server-check.php');
            echo "$host => " . ($ok ? 'OK' : 'FAIL') . "\n";
            if ($ok) {
                break;
            }
        }
    }
} else {
    echo "\nCannot run IMAP test — extension missing.\n";
}

echo "\n=== Done ===\n";
