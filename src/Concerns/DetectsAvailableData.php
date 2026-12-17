<?php

namespace CXEngine\ExpertStatistics\Concerns;

use CXEngine\ExpertStatistics\Services\ExpertStatisticsService;

/**
 * For the pages fed by data that is only collected for some PBX hosts (live
 * agent statuses, status breakdown, queue connection). When the host has none,
 * $dataUnavailable makes the view show <x-expert-statistics::feature-unavailable>
 * ("contact your representative") instead of an empty report.
 *
 * Only an explicit `false` from the API hides the page: an error, or a field an
 * older API server does not send yet, leaves it as it was.
 */
trait DetectsAvailableData
{
    public bool $dataUnavailable = false;

    /**
     * @param  \Closure(ExpertStatisticsService): array<string, mixed>  $check
     */
    private function detectAvailableData(\Closure $check, string $field = 'exists'): void
    {
        try {
            $this->dataUnavailable = ($check(app(ExpertStatisticsService::class))[$field] ?? null) === false;
        } catch (\Throwable) {
            $this->dataUnavailable = false;
        }
    }
}
