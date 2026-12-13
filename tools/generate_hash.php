<?php
declare(strict_types=1);

/**
 * Command-line tool: generates a password hash for the admins table.
 * Usage (XAMPP, Windows):  C:\xampp\php\php.exe tools\generate_hash.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This tool can only be run from the command line.');
}

fwrite(STDOUT, 'Enter the new admin password (min 8 chars): ');
$password = trim((string) fgets(STDIN));

if (strlen($password) < 8) {
    fwrite(STDERR, "Password must be at least 8 characters.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
echo "\nCopy this hash into admins.password_hash:\n\n{$hash}\n\n";
echo "SQL:\nUPDATE admins SET password_hash = '{$hash}' WHERE admin_id = 1;\n";
