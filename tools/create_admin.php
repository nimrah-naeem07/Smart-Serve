<?php
// Creates an admin, or resets the password of an existing one.
// Usage: php tools/create_admin.php [username]
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/config.php';

$username = trim($argv[1] ?? 'admin');
$hideInput = stream_isatty(STDIN) && DIRECTORY_SEPARATOR === '/';

fwrite(STDOUT, "New password for '{$username}' (min 12 characters): ");
if ($hideInput) shell_exec('stty -echo');
$password = rtrim((string)fgets(STDIN), "\r\n");
if ($hideInput) shell_exec('stty echo');
fwrite(STDOUT, PHP_EOL);

if ($username === '' || strlen($password) < 12) {
    fwrite(STDERR, "Nothing saved: a username and a password of at least 12 characters are required.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE password_hash = ?, session_version = session_version + 1')
    ->execute([$username, $hash, $hash]);
$pdo->prepare("DELETE FROM login_attempts WHERE scope = 'admin' AND account = ?")->execute([$username]);
fwrite(STDOUT, "Admin '{$username}' saved.\n");
