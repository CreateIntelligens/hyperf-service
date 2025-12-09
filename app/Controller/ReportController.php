<?php

declare(strict_types=1);

namespace App\Controller;

use App\Services\ReportService;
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
        return $this->reportService->getNewFollow(
            $request->input('start_date', null),
            $request->input('end_date', null)
        );
    }
}
