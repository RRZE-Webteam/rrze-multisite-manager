<?php
/**
 * Regression for the right to start a storage analysis now: it is the
 * capability Permissions::REQUEST_ANALYSIS_CAPABILITY, not a role name.
 * Dashboard::filterUserHasCap() grants it to super admins and the role
 * "websupport" (WordPress puts role names into $allcaps); any other role
 * may receive it directly, e.g. through a role editor.
 * Manager rights count only if the user holds them on the main site: a
 * capability given on a single website must not open the manager (and the
 * storage analysis of all websites) there.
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
$GLOBALS['test_blog_id'] = 1;
// Roles and direct caps of the test user on the main site (site 1), when
// the test runs on another website.
$GLOBALS['test_main_site_caps'] = null;

function is_multisite(): bool {
    return true;
}

function get_current_blog_id(): int {
    return (int)$GLOBALS['test_blog_id'];
}

function get_main_site_id(): int {
    return 1;
}

/** Like WordPress: switch to the site, evaluate there, switch back. */
function user_can_for_site($userId, $siteId, $capability): bool {
    $blogId = $GLOBALS['test_blog_id'];
    $directCaps = $GLOBALS['test_direct_caps'];
    $roles = $GLOBALS['test_user']->roles;
    $result = false;

    $GLOBALS['test_blog_id'] = (int)$siteId;
    $GLOBALS['test_user']->roles = $GLOBALS['test_main_site_caps']['roles'] ?? [];
    $GLOBALS['test_direct_caps'] = $GLOBALS['test_main_site_caps']['caps'] ?? [];
    $result = current_user_can($capability);
    $GLOBALS['test_blog_id'] = $blogId;
    $GLOBALS['test_user']->roles = $roles;
    $GLOBALS['test_direct_caps'] = $directCaps;

    return $result;
}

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
    $GLOBALS['test_blog_id'] = 1;
    $GLOBALS['test_main_site_caps'] = null;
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

// On another website: rights only if held on the main site.
useUser(6, ['editor'], ['rrze_multisite_manager_read']);
$GLOBALS['test_blog_id'] = 7;
$GLOBALS['test_main_site_caps'] = ['roles' => ['subscriber'], 'caps' => []];
assertSame(false, current_user_can('rrze_multisite_manager_access'), 'A manager capability given only on a single website does not open the manager');

useUser(7, ['websupport']);
$GLOBALS['test_blog_id'] = 7;
$GLOBALS['test_main_site_caps'] = ['roles' => ['websupport'], 'caps' => []];
assertSame(true, current_user_can('rrze_multisite_manager_access'), 'websupport of the main site keeps manager access on other websites');
assertSame(true, $permissions->canRequestAnalysis(), 'websupport of the main site may start an analysis on other websites');

useUser(8, ['websupport']);
$GLOBALS['test_blog_id'] = 7;
$GLOBALS['test_main_site_caps'] = ['roles' => [], 'caps' => []];
assertSame(false, $permissions->canRequestAnalysis(), 'websupport only on a single website may not start an analysis');

useUser(9, [], [], true);
$GLOBALS['test_blog_id'] = 7;
assertSame(true, current_user_can('rrze_multisite_manager_access'), 'A super admin has manager access on every website');

echo "OK request-analysis-capability\n";
