<?php
/**
 * Every Class::CONSTANT reference to a plugin class must name a constant that
 * exists in that class or one of its plugin parents and interfaces. Constants
 * are not read through an object ($object::CONSTANT), because that reference
 * cannot be checked here. Catches references left behind when a constant
 * moves, e.g. to Config.php (AnalysisStore::CHECKPOINT_BYTES, 1.4.19).
 * Run: php tests/Standalone/class-constant-references.php
 */
declare(strict_types=1);

// Standalone CLI code: no direct web access, never inside a WordPress request.
if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
} else {
    exit(1);
}

$root = dirname(__DIR__, 2);
$paths = [];
$classes = [];
$references = [];
$found = [];

foreach (['includes', 'templates'] as $directory) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if (str_ends_with((string)$file, '.php')) {
            $paths[] = (string)$file;
        }
    }
}

$paths[] = $root . '/rrze-multisite-manager.php';

/**
 * Resolves a class name as written in a file to its fully qualified name.
 *
 * @param string $name Name as written.
 * @param string $namespace Namespace of the file.
 * @param array<string, string> $imports Aliases from use statements.
 * @return string Fully qualified name without leading backslash.
 */
function rrzeMsmResolveClassName(string $name, string $namespace, array $imports): string {
    $first = '';

    if (str_starts_with($name, '\\')) {
        return ltrim($name, '\\');
    }

    $first = strtolower(explode('\\', $name)[0]);

    if (isset($imports[$first])) {
        return $imports[$first] . substr($name, strlen(explode('\\', $name)[0]));
    }

    return ($namespace !== '' ? $namespace . '\\' : '') . $name;
}

foreach ($paths as $path) {
    $tokens = token_get_all((string)file_get_contents($path));
    $count = count($tokens);
    $namespace = '';
    $imports = [];
    $currentClass = '';
    $braceDepth = 0;
    $classDepth = -1;
    $index = 0;

    for ($index = 0; $index < $count; $index++) {
        $token = $tokens[$index];
        $id = is_array($token) ? $token[0] : null;
        $text = is_array($token) ? $token[1] : $token;

        if ($text === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
            $braceDepth++;
            continue;
        }

        if ($text === '}') {
            $braceDepth--;

            if ($braceDepth === $classDepth) {
                $currentClass = '';
                $classDepth = -1;
            }

            continue;
        }

        if ($id === T_NAMESPACE) {
            $name = '';

            for ($index++; $index < $count && $tokens[$index] !== ';' && $tokens[$index] !== '{'; $index++) {
                $name .= is_array($tokens[$index]) ? trim($tokens[$index][1]) : '';
            }

            $namespace = $name;
            $imports = [];
            $index--;
            continue;
        }

        if ($id === T_USE && $braceDepth === 0) {
            $statement = '';

            for ($index++; $index < $count && $tokens[$index] !== ';'; $index++) {
                $statement .= is_array($tokens[$index]) ? $tokens[$index][1] : $tokens[$index];
            }

            if (preg_match('/^\s*(?:function|const)\s/', $statement) === 1 || str_contains($statement, '{')) {
                continue;
            }

            foreach (explode(',', $statement) as $part) {
                $part = trim($part);
                $alias = '';

                if (preg_match('/^(\S+)\s+as\s+(\w+)$/i', $part, $match) === 1) {
                    $part = $match[1];
                    $alias = $match[2];
                } else {
                    $alias = substr((string)strrchr('\\' . $part, '\\'), 1);
                }

                $imports[strtolower($alias)] = ltrim($part, '\\');
            }

            continue;
        }

        if (in_array($id, [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true)) {
            $previous = $index - 1;

            while ($previous >= 0 && is_array($tokens[$previous]) && $tokens[$previous][0] === T_WHITESPACE) {
                $previous--;
            }

            if ($previous >= 0 && is_array($tokens[$previous]) && $tokens[$previous][0] === T_DOUBLE_COLON) {
                continue;
            }

            $next = $index + 1;

            while ($next < $count && is_array($tokens[$next]) && $tokens[$next][0] === T_WHITESPACE) {
                $next++;
            }

            if (!is_array($tokens[$next]) || $tokens[$next][0] !== T_STRING) {
                continue;
            }

            $currentClass = ($namespace !== '' ? $namespace . '\\' : '') . $tokens[$next][1];
            $classes[$currentClass] = ['constants' => [], 'parents' => []];
            $classDepth = $braceDepth;

            for ($next++; $next < $count && $tokens[$next] !== '{'; $next++) {
                if (is_array($tokens[$next]) && in_array($tokens[$next][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                    $classes[$currentClass]['parents'][] = rrzeMsmResolveClassName($tokens[$next][1], $namespace, $imports);
                }
            }

            $index = $next - 1;
            continue;
        }

        if ($currentClass !== '' && ($id === T_CONST || $id === T_CASE)) {
            $next = $index + 1;

            while ($next < $count && $tokens[$next] !== ';') {
                if (is_array($tokens[$next]) && $tokens[$next][0] === T_STRING) {
                    $after = $next + 1;

                    while ($after < $count && is_array($tokens[$after]) && $tokens[$after][0] === T_WHITESPACE) {
                        $after++;
                    }

                    if ($tokens[$after] === '=' || $tokens[$after] === ';' || $tokens[$after] === ':') {
                        $classes[$currentClass]['constants'][$tokens[$next][1]] = true;
                    }
                }

                if ($tokens[$next] === '=') {
                    break;
                }

                $next++;
            }

            continue;
        }

        if ($id === T_DOUBLE_COLON) {
            $previous = $index - 1;
            $next = $index + 1;

            if ($next < $count && is_array($tokens[$next]) && $tokens[$next][0] === T_STRING && preg_match('/^[A-Z][A-Z0-9_]*$/', $tokens[$next][1]) === 1) {
                $after = $next + 1;

                while ($after < $count && is_array($tokens[$after]) && $tokens[$after][0] === T_WHITESPACE) {
                    $after++;
                }

                if ($tokens[$after] === '(') {
                    continue;
                }

                $relative = substr($path, strlen($root) + 1) . ':' . $tokens[$index][2];

                if (is_array($tokens[$previous]) && $tokens[$previous][0] === T_VARIABLE) {
                    $found[] = $relative . ': ' . $tokens[$previous][1] . '::' . $tokens[$next][1] . ' (constant read through an object)';
                    continue;
                }

                if (!is_array($tokens[$previous]) || !in_array($tokens[$previous][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STATIC], true)) {
                    continue;
                }

                $name = strtolower($tokens[$previous][1]);

                if ($name === 'self' || $name === 'static') {
                    $references[] = [$relative, $currentClass, $tokens[$next][1], $tokens[$previous][1]];
                    continue;
                }

                if ($name === 'parent') {
                    continue;
                }

                $references[] = [$relative, rrzeMsmResolveClassName($tokens[$previous][1], $namespace, $imports), $tokens[$next][1], $tokens[$previous][1]];
            }
        }
    }
}

/**
 * Checks whether a plugin class or one of its plugin ancestors defines a constant.
 *
 * @param array<string, array{constants: array<string, bool>, parents: list<string>}> $classes Plugin classes.
 * @param string $class Fully qualified class name.
 * @param string $constant Constant name.
 * @param array<string, bool> $seen Classes already visited.
 * @return bool|null Null when the class or an ancestor is not a plugin class.
 */
function rrzeMsmHasConstant(array $classes, string $class, string $constant, array $seen = []): ?bool {
    $parent = '';
    $result = null;
    $unknown = false;

    if (!isset($classes[$class]) || isset($seen[$class])) {
        return null;
    }

    if (isset($classes[$class]['constants'][$constant])) {
        return true;
    }

    $seen[$class] = true;

    foreach ($classes[$class]['parents'] as $parent) {
        $result = rrzeMsmHasConstant($classes, $parent, $constant, $seen);

        if ($result === true) {
            return true;
        }

        if ($result === null) {
            $unknown = true;
        }
    }

    return $unknown ? null : false;
}

foreach ($references as [$relative, $class, $constant, $written]) {
    if ($class === '' || !isset($classes[$class])) {
        continue;
    }

    if (rrzeMsmHasConstant($classes, $class, $constant) === false) {
        $found[] = $relative . ': ' . $written . '::' . $constant . ' (not defined in ' . $class . ')';
    }
}

if ($found !== []) {
    fwrite(STDERR, "FAIL: unresolved class constant references:\n  " . implode("\n  ", $found) . PHP_EOL);
    exit(1);
}

echo 'PASS: ' . count($references) . " class constant references resolve\n";
