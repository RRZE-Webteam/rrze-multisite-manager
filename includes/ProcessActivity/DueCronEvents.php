<?php

namespace RRZE\MultisiteManager\ProcessActivity;

defined('ABSPATH') || exit;

/**
 * Events of the central network Cron (Cron option of the main site) that are
 * due and have not been run yet. The network processes of MSM, the shared
 * batches and the individual storage-analysis schedules are planned there.
 * Retries, continuations and the individual shortcode/block schedules run in
 * the Cron of each website and are not read here.
 */
class DueCronEvents {
    /** @var array<string, array<int, array<int|string, mixed>>> Hook => argument lists of due events. */
    protected array $events = [];

    /** @param array<int|string, mixed>|null $cron Cron array; null reads the main site. */
    public function __construct(?array $cron = null, ?int $now = null) {
        $timestamp = 0;
        $hooks = [];
        $hook = '';
        $instances = [];
        $event = [];

        $now = $now ?? time();
        $cron = $cron ?? get_blog_option((int)get_main_site_id(), 'cron', []);

        foreach ((array)$cron as $timestamp => $hooks) {
            if (!is_numeric($timestamp) || (int)$timestamp > $now || !is_array($hooks)) {
                continue;
            }

            foreach ($hooks as $hook => $instances) {
                foreach ((array)$instances as $event) {
                    $this->events[(string)$hook][] = array_values((array)($event['args'] ?? []));
                }
            }
        }
    }

    public function has(string $hook): bool {
        return !empty($this->events[$hook]);
    }

    /** @return array<int, array<int, mixed>> Argument lists of the due events of a hook. */
    public function getArgs(string $hook): array {
        return $this->events[$hook] ?? [];
    }

    /** True if an event of the hook is due whose first argument is the given value. */
    public function hasWithFirstArg(string $hook, string $firstArg): bool {
        $args = [];

        foreach ($this->getArgs($hook) as $args) {
            if ((string)($args[0] ?? '') === $firstArg) {
                return true;
            }
        }

        return false;
    }
}
