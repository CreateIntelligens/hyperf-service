<?php

declare(strict_types=1);

namespace App\Services;

use App\Model\BotLog;
use Hyperf\DbConnection\Db;

class ReportService
{
    public function __construct()
    {
    }

    protected function getDateRange(?string $startDate, ?string $endDate): array
    {
        if (! $startDate || ! $endDate) {
            $endDt = new \DateTimeImmutable('today');
            $startDt = $endDt->sub(new \DateInterval('P6D'));
            $startDate = $startDate ?: $startDt->format('Y-m-d');
            $endDate = $endDate ?: $endDt->format('Y-m-d');
        }

        return [$startDate, $endDate];
    }

    public function getNewFollow(?string $startDate, ?string $endDate)
    {
        [$startDate, $endDate] = $this->getDateRange($startDate, $endDate);
        return $this->_newFollow(null, $startDate, $endDate);
    }

    public function _newFollow(?BotLog $botlog, string $startDate, string $endDate)
    {
        $dateExpr = "DATE_FORMAT(created_at, '%Y-%m-%d')";

        $rows = $botlog->newQuery()
            ->whereBetween('created_at', [
                $startDate . ' 00:00:00',
                $endDate . ' 23:59:59',
            ])
            ->where("input", 'like', '%"isUnblocked":false%')
            ->selectRaw("{$dateExpr} as date, COUNT(DISTINCT client_user) as cnt")
            ->groupBy(Db::raw("{$dateExpr}"))
            ->orderByRaw("{$dateExpr} asc")
            ->get();

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'data' => $rows->toArray(),
        ];
    }

    public function getBlock(?string $startDate, ?string $endDate)
    {
        [$startDate, $endDate] = $this->getDateRange($startDate, $endDate);
        return $this->_block(null, $startDate, $endDate);
    }

    public function _block(?BotLog $botlog, string $startDate, string $endDate)
    {
        // Single-site execution only; AOP will inject site loop and set connection on the provided model instance
        $dateExpr = "DATE_FORMAT(created_at, '%Y-%m-%d')";

        $rows = $botlog->newQuery()
            ->whereBetween('created_at', [
                $startDate . ' 00:00:00',
                $endDate . ' 23:59:59',
            ])
            ->where("input", 'like', '%unfollow%')
            ->selectRaw("{$dateExpr} as date, COUNT(DISTINCT client_user) as cnt")
            ->groupBy(Db::raw("{$dateExpr}"))
            ->orderByRaw("{$dateExpr} asc")
            ->get();

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'data' => $rows->toArray(),
        ];
    }

    public function getUnblock(?string $startDate, ?string $endDate)
    {
        [$startDate, $endDate] = $this->getDateRange($startDate, $endDate);
        return $this->_unblock(null, $startDate, $endDate);
    }

    public function _unblock(?BotLog $botlog, string $startDate, string $endDate)
    {
        $dateExpr = "DATE_FORMAT(created_at, '%Y-%m-%d')";

        $rows = $botlog->newQuery()
            ->whereBetween('created_at', [
                $startDate . ' 00:00:00',
                $endDate . ' 23:59:59',
            ])
            ->where("input", 'like', '%"isUnblocked":true%')
            ->selectRaw("{$dateExpr} as date, COUNT(DISTINCT client_user) as cnt")
            ->groupBy(Db::raw("{$dateExpr}"))
            ->orderByRaw("{$dateExpr} asc")
            ->get();

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'data' => $rows->toArray(),
        ];
    }
}
