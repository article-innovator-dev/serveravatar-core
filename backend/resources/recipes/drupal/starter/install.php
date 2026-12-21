<?php

/**
 * Installs Drupal once, with the administrator from the environment, so its web installer is never public.
 * start.sh runs this as www-data before Apache starts. It does nothing once Drupal is installed.
 */

declare(strict_types=1);

$root = '/opt/drupal/web';
chdir($root);

/** After a reboot of the server this container is up a few seconds before the database is. */
function database(): PDO
{
    for ($try = 1; ; $try++) {
        try {
            return new PDO('mysql:host=db;dbname=drupal;charset=utf8mb4', 'drupal', (string) getenv('DRUPAL_DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (PDOException $error) {
            if ($try === 60) {
                throw $error;
            }
            sleep(1);
        }
    }
}

function drupal_is_installed(): bool
{
    $db = database();

    if ($db->query("SHOW TABLES LIKE 'key_value'")->fetchColumn() === false) {
        return false;
    }

    $task = $db->query("SELECT value FROM key_value WHERE collection = 'state' AND name = 'install_task'")->fetchColumn();

    return $task !== false && unserialize((string) $task, ['allowed_classes' => false]) === 'done';
}

try {
    if (drupal_is_installed()) {
        exit(0);
    }

    echo "Installing Drupal ...\n";
    $loader = require $root.'/autoload.php';
    require_once $root.'/core/includes/install.core.inc';

    $email = (string) getenv('DRUPAL_ADMIN_EMAIL');
    $password = (string) getenv('DRUPAL_ADMIN_PASSWORD');

    install_drupal($loader, [
        'interactive' => false,
        'site_path' => 'sites/default',
        'parameters' => ['profile' => '', 'recipe' => 'core/recipes/standard', 'langcode' => 'en'],
        'forms' => ['install_configure_form' => [
            'site_name' => 'Drupal',
            'site_mail' => $email,
            'account' => ['name' => 'admin', 'mail' => $email, 'pass' => ['pass1' => $password, 'pass2' => $password]],
            'enable_update_status_module' => true,
            'enable_update_status_emails' => null,
        ]],
    ]);

    if (! drupal_is_installed()) {
        throw new RuntimeException('the installer stopped before the end');
    }

    // Drupal's own recipes for the two content types most sites start with. Without them there is nothing to write in yet.
    foreach (['page_content_type', 'article_tags'] as $recipe) {
        passthru('/opt/drupal/vendor/bin/dr recipe core/recipes/'.$recipe.' --no-interaction --no-ansi --quiet', $code);

        if ($code !== 0) {
            fwrite(STDERR, 'The recipe '.$recipe." could not be applied. Drupal works without it.\n");
        }
    }

    echo "Drupal is installed.\n";
} catch (Throwable $error) {
    // The class only: a database error can name the password.
    fwrite(STDERR, 'Drupal could not be installed: '.$error::class."\n");
    exit(1);
}
