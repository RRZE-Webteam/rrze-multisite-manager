<?php
/**
 * Regression for the right to start a storage analysis now: it is the
 * capability Permissions::REQUEST_ANALYSIS_CAPABILITY, not a role name.
 * Dashboard::filterUserHasCap() grants it to super admins and the role
 * "websupport" (WordPress puts role names into $allcaps); any other role
 * may receive it directly, e.g. through a role editor.
 * Run: php tests/Standalone/request-analysis-capability.php
 */
declare(strict_types=1);

// Standalone CLI code: no direct web access, never inside a WordPress request.
if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
} else {
    throw new RuntimeException('Run this test in a separate PHP process, outside WordPress.');
}
define('ABSPATH', __DIR__ . '/');

spl_autoload_register(static function (string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
});

class WP_User {
    public int $ID = 0;
    public array $roles = [];
}

$GLOBALS['test_user'] = null;
$GLOBALS['test_super_admins'] = [];
$GLOBALS['test_direct_caps'] = [];

function is_super_admin($userId = null): bool {
    $id = $userId === null ? (int)($GLOBALS['test_user']->ID ?? 0) : (int)$userId;

    return in_array($id, $GLOBALS['test_super_admins'], true);
}

function wp_get_current_user(): WP_User {
    return $GLOBALS['test_user'];
}

/** Like WP_User::has_cap(): role names and direct caps, then the user_has_cap filter. */
function current_user_can($capability, ...$args): bool {
    $user = $GLOBALS['test_user'];
    $allcaps = [];
    $role = '';
    $dashboard = (new ReflectionClass(RRZE\MultisiteManager\Dashboard::class))->newInstanceWithoutConstructor();

    foreach ($user->roles as $role) {
        $allcaps[$role] = true;
    }

    foreach ($GLOBALS['test_direct_caps'] as $cap) {
        $allcaps[$cap] = true;
    }

    $allcaps = $dashboard->filterUserHasCap($allcaps, [(string)$capability], array_merge([(string)$capability, $user->ID], $args), $user);

    return !empty($allcaps[$capability]);
}

function assertSame($expected, $actual, string $message): void {
    if ($expected !== $actual) {
        fwrite(STDERR, 'FAIL: ' . $message . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ")\n");
        exit(1);
    }
}

function useUser(int $id, array $roles, array $directCaps = [], bool $superAdmin = false): void {
    $user = new WP_User();
    $user->ID = $id;
    $user->roles = $roles;
    $GLOBALS['test_user'] = $user;
    $GLOBALS['test_direct_caps'] = $directCaps;
    $GLOBALS['test_super_admins'] = $superAdmin ? [$id] : [];
}

$permissions = (new ReflectionClass(RRZE\MultisiteManager\StorageAnalysisPage\Permissions::class))->newInstanceWithoutConstructor();
$capability = RRZE\MultisiteManager\StorageAnalysisPage\Permissions::REQUEST_ANALYSIS_CAPABILITY;

useUser(1, [], [], true);
assertSame(true, $permissions->canRequestAnalysis(), 'A super admin may start an analysis');

useUser(2, ['websupport']);
assertSame(true, $permissions->canRequestAnalysis(), 'The role websupport keeps the right (default holder)');

useUser(3, ['administrator']);
assertSame(false, $permissions->canRequestAnalysis(), 'A local administrator may not start an analysis');

useUser(4, ['editor'], [$capability]);
assertSame(true, $permissions->canRequestAnalysis(), 'Any role with the capability may start an analysis');

useUser(5, ['rrze_websupport_read_multisite_manager'], ['rrze_websupport_read_multisite_manager']);
assertSame(false, $permissions->canRequestAnalysis(), 'Read access to the manager alone does not grant starting an analysis');

useUser(0, ['websupport']);
assertSame(false, $permissions->canRequestAnalysis(), 'No user, no right');

echo "OK request-analysis-capability\n";
