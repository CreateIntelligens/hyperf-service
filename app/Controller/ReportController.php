<?php

declare(strict_types=1);

namespace App\Controller;

use App\Services\ReportService;
use Hyperf\Coroutine\Parallel;
use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\AutoController;
use Hyperf\HttpServer\Contract\RequestInterface;
use Hyperf\HttpServer\Contract\ResponseInterface;

#[AutoController]
class ReportController
{
    #[Inject]
    protected ReportService $reportService;

    public function index(RequestInterface $request, ResponseInterface $response)
    {
        $start = $request->input('start_date', null);
        $end = $request->input('end_date', null);
        $site = $request->input('site', null);

        $rs = Parallel([
            // 新加入
            function () use ($start, $end, $site) {
                return $this->reportService->getNewFollow($start, $end, $site);
            },
            // 封鎖
            function () use ($start, $end, $site) {
                return $this->reportService->getBlock($start, $end, $site);
            },
            // 回鍋
            function () use ($start, $end, $site) {
                return $this->reportService->getUnblock($start, $end, $site);
            },
        ]);

        return $response->json([
            'new_follow' => $rs[0],
            'block' => $rs[1],
            'unblock' => $rs[2],
        ]);
    }
}
