<?php

namespace RRZE\MultisiteManager\Extension;

use RRZE\MultisiteManager\Support\WorkerBudget;

defined('ABSPATH') || exit;

/**
 * One slot of the shared worker budget, taken with Api::acquireWorker().
 * While held, the work counts towards the common limit of executing
 * background requests and appears in the monitoring of running workers.
 */
final class WorkerSlot {
    private WorkerBudget $budget;
    private bool $held = false;

    public function __construct() {
        $this->budget = new WorkerBudget();
    }

    /** @internal Called by Api::acquireWorker(). */
    public function acquire(int $siteId): bool {
        $this->held = $this->budget->acquire($siteId);

        return $this->held;
    }

    /** Names the website the worker is handling now (0: network-wide). */
    public function setSite(int $siteId): void {
        if ($this->held) {
            WorkerBudget::setCurrentSite($siteId);
        }
    }

    public function isHeld(): bool {
        return $this->held;
    }

    public function release(): void {
        if (!$this->held) {
            return;
        }

        $this->held = false;
        $this->budget->release();
    }
}
