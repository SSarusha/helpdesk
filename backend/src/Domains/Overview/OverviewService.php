<?php

declare(strict_types=1);

namespace App\Domains\Overview;

class OverviewService
{
    private OverviewRepository $overviewRepository;

    public function __construct(OverviewRepository $overviewRepository)
    {
        $this->overviewRepository = $overviewRepository;
    }

    /**
     * Retrieve aggregated operational KPIs and analytical timeline metrics.
     */
    public function getOverview(): array
    {
        $metrics = $this->overviewRepository->getOverviewMetrics();
        $analytics = $this->overviewRepository->getOverviewAnalytics(14);
        $metrics['analytics'] = $analytics;

        return $metrics;
    }

    /**
     * Retrieve analytical breakdown for a custom day interval.
     */
    public function getOverviewAnalytics(int $days = 14): array
    {
        return $this->overviewRepository->getOverviewAnalytics($days);
    }
}

