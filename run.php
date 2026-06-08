<?php
session_start();

header('Content-Type: application/json');

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/imap_helpers.php';

set_time_limit(300);

if (empty($_SESSION['email']) || empty($_SESSION['password']) || empty($_SESSION['imap_host'])) {
    echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$email = $_SESSION['email'];
$password = $_SESSION['password'];
$imapHost = $_SESSION['imap_host'];
$smtpHost = getSmtpHost($email);

$rulesConfig = [
    'A' => ['enabled' => true, 'prefix' => 'rule_a'],
    'B' => ['enabled' => !empty($_POST['enable_rule_b']), 'prefix' => 'rule_b'],
    'C' => ['enabled' => !empty($_POST['enable_rule_c']), 'prefix' => 'rule_c'],
];

$connection = connectImap($email, $password, $imapHost);

if (!$connection) {
    echo json_encode(['success' => false, 'message' => 'Could not connect to IMAP server.']);
    exit;
}

$results = [];
$downloads = [];

try {
    foreach ($rulesConfig as $ruleLabel => $config) {
        if (!$config['enabled']) {
            continue;
        }

        $prefix = $config['prefix'];
        $condition = $_POST[$prefix . '_condition'] ?? '';
        $conditionValue = trim($_POST[$prefix . '_condition_value'] ?? '');
        $action = $_POST[$prefix . '_action'] ?? '';
        $actionValue = trim($_POST[$prefix . '_action_value'] ?? '');

        $conditions = getConditions();
        $actions = getActions();

        if (!isset($conditions[$condition]) || !isset($actions[$action])) {
            echo json_encode(['success' => false, 'message' => "Rule {$ruleLabel}: invalid condition or action."]);
            imap_close($connection);
            exit;
        }

        $conditionMeta = $conditions[$condition];
        if ($conditionMeta[1] !== 'none' && $conditionValue === '') {
            echo json_encode(['success' => false, 'message' => "Rule {$ruleLabel}: please provide a condition value."]);
            imap_close($connection);
            exit;
        }

        $actionMeta = $actions[$action];
        if ($actionMeta[1] !== 'none' && $actionValue === '') {
            echo json_encode(['success' => false, 'message' => "Rule {$ruleLabel}: please provide an action value."]);
            imap_close($connection);
            exit;
        }

        $inboxMessages = getInboxMessages($connection);

        $matched = 0;
        $downloadContent = [];
        $needsExpunge = false;
        $matchingMessages = [];

        foreach ($inboxMessages as $message) {
            if (matchesCondition($connection, $message['num'], $condition, $conditionValue)) {
                $matchingMessages[] = $message;
            }
        }

        foreach ($matchingMessages as $message) {
            if (applyAction(
                $connection,
                $message['uid'],
                $action,
                $actionValue,
                $email,
                $password,
                $smtpHost,
                $downloadContent,
                $message['num'],
                true,
                $imapHost
            )) {
                $matched++;

                if ($action === 'delete' || $action === 'move_folder') {
                    $needsExpunge = true;
                }
            }
        }

        if ($needsExpunge) {
            @imap_expunge($connection);
        }

        if ($action === 'download_txt' && !empty($downloadContent)) {
            $downloads[] = [
                'rule' => $ruleLabel,
                'filename' => 'emails_rule_' . strtolower($ruleLabel) . '.txt',
                'content' => base64_encode(implode('', $downloadContent)),
            ];
        }

        $actionLabel = getActionResultLabel($action);
        $results[] = [
            'rule' => $ruleLabel,
            'matched' => $matched,
            'action' => $actionLabel,
        ];
    }

    imap_close($connection);

    $response = [
        'success' => true,
        'results' => $results,
    ];

    if (!empty($downloads)) {
        $response['downloads'] = $downloads;
    }

    echo json_encode($response);
} catch (Throwable $e) {
    if ($connection) {
        imap_close($connection);
    }
    echo json_encode(['success' => false, 'message' => 'An error occurred while processing rules.']);
}
