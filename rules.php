<?php
session_start();

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/imap_helpers.php';

requireLogin();

$email = $_SESSION['email'];
$password = $_SESSION['password'];
$imapHost = $_SESSION['imap_host'];
$imapMailbox = $_SESSION['imap_mailbox'] ?? null;

$folders = [];
$folderError = '';

$mailboxBase = null;
$connection = connectImap($email, $password, $imapHost, 'INBOX', $mailboxBase);
if ($connection) {
    $folders = getFolderList($connection, $imapHost, $imapMailbox ?? $mailboxBase);
    imap_close($connection);
} else {
    $folderError = 'Could not load folder list. Move-to-folder may be unavailable.';
}

$conditions = getConditions();
$actions = getActions();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Rule Engine - Rules</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="header-bar">
                <div class="user-info">Logged in as <strong><?= htmlspecialchars($email) ?></strong></div>
                <a href="logout.php" class="logout-link">Logout</a>
            </div>

            <h1>Inbox Rules</h1>
            <p class="subtitle">Configure up to 3 rules. Rule A is required; Rules B and C are optional.</p>

            <?php if ($folderError !== ''): ?>
                <div class="alert alert-info"><?= htmlspecialchars($folderError) ?></div>
            <?php endif; ?>

            <form id="rulesForm">
                <?php
                $ruleSlots = [
                    'A' => ['required' => true, 'toggle' => false],
                    'B' => ['required' => false, 'toggle' => true],
                    'C' => ['required' => false, 'toggle' => true],
                ];

                foreach ($ruleSlots as $label => $slot):
                    $prefix = 'rule_' . strtolower($label);
                    $contentDisabledClass = $slot['toggle'] ? ' disabled' : '';
                    $toggleId = 'enable_rule_' . strtolower($label);
                ?>
                <div class="rule-slot" id="slot_<?= strtolower($label) ?>" data-rule="<?= $label ?>">
                    <div class="rule-header">
                        <h3>Rule <?= $label ?><?= $slot['required'] ? ' (required)' : '' ?></h3>
                        <?php if ($slot['toggle']): ?>
                        <label class="enable-toggle">
                            <input type="checkbox" id="<?= $toggleId ?>" name="<?= $toggleId ?>" value="1">
                            Enable rule <?= $label ?>
                        </label>
                        <?php endif; ?>
                    </div>

                    <div class="rule-content<?= $contentDisabledClass ?>" id="content_<?= strtolower($label) ?>">
                    <div class="rule-row">
                        <div class="form-group">
                            <label for="<?= $prefix ?>_condition">Condition</label>
                            <select id="<?= $prefix ?>_condition" name="<?= $prefix ?>_condition" class="condition-select"<?= $slot['required'] ? ' required' : '' ?>>
                                <option value="">-- Select condition --</option>
                                <?php foreach ($conditions as $key => $meta): ?>
                                <option value="<?= $key ?>" data-input="<?= $meta[1] ?>"><?= htmlspecialchars($meta[0]) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="dynamic-field hidden" id="<?= $prefix ?>_condition_field">
                                <input type="text" id="<?= $prefix ?>_condition_value" name="<?= $prefix ?>_condition_value" class="condition-input" placeholder="Enter value">
                                <p class="hint condition-hint"></p>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="<?= $prefix ?>_action">Action</label>
                            <select id="<?= $prefix ?>_action" name="<?= $prefix ?>_action" class="action-select"<?= $slot['required'] ? ' required' : '' ?>>
                                <option value="">-- Select action --</option>
                                <?php foreach ($actions as $key => $meta): ?>
                                <option value="<?= $key ?>" data-input="<?= $meta[1] ?>"><?= htmlspecialchars($meta[0]) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="dynamic-field hidden" id="<?= $prefix ?>_action_field">
                                <div class="action-input-wrapper"></div>
                            </div>
                        </div>
                    </div>
                    </div>
                </div>
                <?php endforeach; ?>

                <button type="submit" class="btn btn-block" id="runBtn">Run Rules Now</button>
            </form>

            <div class="loading-overlay" id="loading">
                <div class="spinner"></div>
                <span>Processing rules, please wait...</span>
            </div>

            <div id="results"></div>
        </div>
    </div>

    <script>
        const folders = <?= json_encode($folders) ?>;

        const conditionHints = {
            date: 'Format: DD-MM-YYYY',
            number: 'Enter size in megabytes (MB)',
            text: ''
        };

        function createActionInput(type, prefix) {
            const name = prefix + '_action_value';
            const id = prefix + '_action_value';

            if (type === 'folder') {
                let html = '<select id="' + id + '" name="' + name + '" class="action-input">';
                html += '<option value="">-- Select folder --</option>';
                folders.forEach(function(folder) {
                    html += '<option value="' + escapeHtml(folder) + '">' + escapeHtml(folder) + '</option>';
                });
                html += '</select>';
                return html;
            }
            if (type === 'email') {
                return '<input type="email" id="' + id + '" name="' + name + '" class="action-input" placeholder="recipient@example.com">';
            }
            if (type === 'textarea') {
                return '<textarea id="' + id + '" name="' + name + '" class="action-input" placeholder="Enter auto-reply message..."></textarea>';
            }
            return '';
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function updateConditionField(select) {
            const prefix = select.id.replace('_condition', '');
            const fieldWrap = document.getElementById(prefix + '_condition_field');
            const input = document.getElementById(prefix + '_condition_value');
            const hint = fieldWrap.querySelector('.condition-hint');
            const option = select.options[select.selectedIndex];
            const inputType = option ? option.getAttribute('data-input') : '';

            if (!inputType || inputType === 'none') {
                fieldWrap.classList.add('hidden');
                input.removeAttribute('required');
                input.value = '';
                return;
            }

            fieldWrap.classList.remove('hidden');
            input.setAttribute('required', 'required');

            input.type = inputType === 'number' ? 'number' : (inputType === 'date' ? 'text' : 'text');
            input.placeholder = inputType === 'date' ? 'DD-MM-YYYY' : (inputType === 'number' ? 'Size in MB' : 'Enter value');
            hint.textContent = conditionHints[inputType] || '';
        }

        function updateActionField(select) {
            const prefix = select.id.replace('_action', '');
            const fieldWrap = document.getElementById(prefix + '_action_field');
            const wrapper = fieldWrap.querySelector('.action-input-wrapper');
            const option = select.options[select.selectedIndex];
            const inputType = option ? option.getAttribute('data-input') : '';

            if (!inputType || inputType === 'none') {
                fieldWrap.classList.add('hidden');
                wrapper.innerHTML = '';
                return;
            }

            fieldWrap.classList.remove('hidden');
            wrapper.innerHTML = createActionInput(inputType, prefix);
            const input = wrapper.querySelector('.action-input');
            if (input) {
                input.setAttribute('required', 'required');
            }
        }

        document.querySelectorAll('.condition-select').forEach(function(select) {
            select.addEventListener('change', function() {
                updateConditionField(this);
            });
        });

        document.querySelectorAll('.action-select').forEach(function(select) {
            select.addEventListener('change', function() {
                updateActionField(this);
            });
        });

        function setRuleEnabled(label, enabled) {
            const content = document.getElementById('content_' + label);
            const prefix = 'rule_' + label;
            const fields = content.querySelectorAll('select, input, textarea');

            if (enabled) {
                content.classList.remove('disabled');
                fields.forEach(function(el) {
                    el.disabled = false;
                });
            } else {
                content.classList.add('disabled');
                fields.forEach(function(el) {
                    el.disabled = true;
                    if (el.tagName === 'SELECT') {
                        el.selectedIndex = 0;
                    } else {
                        el.value = '';
                    }
                });
                document.getElementById(prefix + '_condition_field').classList.add('hidden');
                document.getElementById(prefix + '_action_field').classList.add('hidden');
            }
        }

        ['b', 'c'].forEach(function(label) {
            const checkbox = document.getElementById('enable_rule_' + label);
            const content = document.getElementById('content_' + label);

            checkbox.addEventListener('change', function() {
                setRuleEnabled(label, this.checked);
            });

            content.querySelectorAll('select, input, textarea').forEach(function(el) {
                el.disabled = true;
            });
        });

        function triggerDownload(filename, base64Content) {
            const byteCharacters = atob(base64Content);
            const byteNumbers = new Array(byteCharacters.length);
            for (let i = 0; i < byteCharacters.length; i++) {
                byteNumbers[i] = byteCharacters.charCodeAt(i);
            }
            const blob = new Blob([new Uint8Array(byteNumbers)], { type: 'text/plain' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            URL.revokeObjectURL(link.href);
        }

        document.getElementById('rulesForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const runBtn = document.getElementById('runBtn');
            const loading = document.getElementById('loading');
            const resultsDiv = document.getElementById('results');

            runBtn.disabled = true;
            loading.classList.add('active');
            resultsDiv.innerHTML = '';

            const formData = new FormData(this);

            fetch('run.php', {
                method: 'POST',
                body: formData
            })
            .then(function(response) {
                return response.text().then(function(text) {
                    try {
                        return JSON.parse(text);
                    } catch (err) {
                        throw new Error('Server returned an invalid response. The request may have timed out.');
                    }
                });
            })
            .then(function(data) {
                loading.classList.remove('active');
                runBtn.disabled = false;

                if (!data.success) {
                    resultsDiv.innerHTML = '<div class="alert alert-error">' + escapeHtml(data.message || 'An error occurred.') + '</div>';
                    return;
                }

                let html = '<div class="alert alert-success">';
                data.results.forEach(function(result) {
                    html += '<p>Rule ' + escapeHtml(result.rule) + ': ' + result.matched + ' email' + (result.matched !== 1 ? 's' : '') + ' ' + escapeHtml(result.action.toLowerCase()) + '.</p>';
                });
                html += '</div>';
                resultsDiv.innerHTML = html;

                if (data.downloads) {
                    data.downloads.forEach(function(dl) {
                        triggerDownload(dl.filename, dl.content);
                    });
                }
            })
            .catch(function(err) {
                loading.classList.remove('active');
                runBtn.disabled = false;
                resultsDiv.innerHTML = '<div class="alert alert-error">' + escapeHtml(err.message || 'Request failed. Please try again.') + '</div>';
            });
        });
    </script>
</body>
</html>
